<?php

namespace App\Services;

use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StorePaymentReview;
use App\Models\User;
use App\Notifications\StorePaymentDecision;
use App\Support\Addons;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * اعتماد المتجر من المنصة قبل الدفع الإلكتروني بحساب المنصة (TAS-2774). الدفع بحساب المتجر الخاص لا يحتاجه.
 * التاجر يطلب ← بانتظار الاعتماد ← تعتمده المنصة أو ترفضه بسبب (فيعيد الطلب بعد التعديل)، ولها إيقافه لاحقًا بسبب.
 */
class StoreApproval
{
    /** الحالة => [الاسم، شارة] */
    public const STATUSES = [
        'pending' => ['بانتظار اعتماد المنصة', 'badge-warn'],
        'approved' => ['معتمد', 'badge-good'],
        'rejected' => ['مرفوض', 'badge-bad'],
        'suspended' => ['موقوف', 'badge-bad'],
    ];

    public const ACTIONS = ['requested' => 'طلب الاعتماد', 'approved' => 'اعتماد', 'rejected' => 'رفض', 'suspended' => 'إيقاف'];

    public static function approved(OnlineStore $store): bool
    {
        return $store->payments_status === 'approved';
    }

    /** طرق مفعّلة في المتجر بحساب المنصة (هي التي تحتاج الاعتماد) @return list<string> */
    public static function platformMethods(OnlineStore $store): array
    {
        return array_values(array_filter(array_keys(StorePayments::METHODS), function ($m) use ($store) {
            $s = StorePayments::setting($store, $m);

            return Addons::storeOn($store, StorePayments::METHODS[$m][1]) && ($s['on'] ?? true) && ($s['mode'] ?? 'platform') !== 'own';
        }));
    }

    /** للتاجر أن يطلب: لم يطلب بعد، أو رُفض أو أُوقف */
    public static function canRequest(OnlineStore $store): bool
    {
        return in_array($store->payments_status, [null, 'rejected', 'suspended'], true);
    }

    /** ما تراجعه المنصة: الرابط والسجل التجاري والرقم الضريبي وحساب التسوية وعدد المنتجات */
    public static function profile(OnlineStore $store): array
    {
        $est = $store->establishment;
        $account = PayoutAccounts::for($est->id);

        return [
            'url' => $store->url(), 'cr' => $est->cr_number, 'vat' => $est->vat_number,
            'account' => $account ? ['name' => $account->holder, 'iban' => $account->ibanFormatted(), 'bank' => $account->bank_name, 'status' => $account->status] : null,
            'products' => Product::query()->where('establishment_id', $est->id)->where('is_sellable', true)->count(),
        ];
    }

    /** @throws ValidationException */
    public function request(OnlineStore $store, User $user): void
    {
        if (! self::canRequest($store)) {
            throw ValidationException::withMessages(['approval' => __('طلب الاعتماد مرسل من قبل.')]);
        }
        // يكفي حساب مرسل للمراجعة (تراجعه المنصة مع طلب الاعتماد)، والمرفوض يُصحَّح أولًا
        $account = PayoutAccounts::for($store->establishment_id);
        if (! $account || $account->status === 'rejected') {
            throw ValidationException::withMessages(['approval' => $account ? __('صحّح حساب التسوية المرفوض في «بيانات المنشأة» أولًا.') : __('حدّد حساب التسوية (الآيبان) في «بيانات المنشأة» أولًا.')]);
        }
        DB::transaction(function () use ($store, $user) {
            $store->update(['payments_status' => 'pending', 'payments_reason' => null, 'payments_requested_at' => now()]);
            StorePaymentReview::create(['online_store_id' => $store->id, 'action' => 'requested', 'user_id' => $user->id]);
        });
    }

    /**
     * قرار المنصة: approved | rejected | suspended. الرفض والإيقاف يحتاجان سببًا يراه التاجر.
     *
     * @throws ValidationException
     */
    public function decide(OnlineStore $store, string $action, ?string $reason, ?int $adminId): void
    {
        $allowed = ['approved' => ['pending', 'rejected', 'suspended'], 'rejected' => ['pending'], 'suspended' => ['approved']][$action] ?? [];
        if (! in_array($store->payments_status, $allowed, true)) {
            throw ValidationException::withMessages(['action' => __('لا يمكن هذا الإجراء على حالة المتجر الحالية.')]);
        }
        $reason = trim((string) $reason) ?: null;
        if ($action !== 'approved' && ! $reason) {
            throw ValidationException::withMessages(['reason' => __('اكتب السبب ليعرفه التاجر.')]);
        }
        DB::transaction(function () use ($store, $action, $reason, $adminId) {
            $store->update(['payments_status' => $action, 'payments_reason' => $action === 'approved' ? null : $reason, 'payments_reviewed_at' => now()]);
            StorePaymentReview::create(['online_store_id' => $store->id, 'action' => $action, 'reason' => $reason, 'platform_admin_id' => $adminId]);
        });
        $owners = User::query()->where('establishment_id', $store->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
        if ($owners->isNotEmpty()) {
            rescue(fn () => Notification::send($owners, new StorePaymentDecision($store, $action, $reason)));
        }
    }
}
