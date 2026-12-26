<?php

namespace App\Services;

use App\Http\Controllers\StoreAddonController;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StorePaymentReview;
use App\Models\User;
use App\Notifications\PlatformEvent;
use App\Notifications\StorePaymentDecision;
use App\Payments\IbanVerification;
use App\Payments\LfeenPayments\Payments as LfeenGateway;
use App\Platform\AdminAccess;
use App\Support\Addons;
use App\Support\SaudiId;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * الدفع الإلكتروني بحساب المنصة (TAS-2774، وTAS-3500): يعمل فور اكتمال بيانات المنشأة (الرقم الموحد أو وثيقة العمل الحر،
 * وحساب تسوية مرسل لم يُرفض)، بلا انتظار يدوي. المنصة تراجعه لاحقًا (active ← approved) ولها إيقافه بسبب، فيطلب التاجر
 * إعادة التشغيل بعد المعالجة (pending) ولا يعود إلا بقرارها. الدفع بحساب المتجر الخاص لا يحتاج شيئًا من ذلك.
 * المبالغ تبقى في محفظة المنشأة، ولا تُحوَّل إلا إلى حساب تسوية معتمد (آليًا بتحقق البنك، أو من المنصة).
 */
class StoreApproval
{
    /** الحالة => [الاسم، شارة] */
    public const STATUSES = [
        'active' => ['يعمل، بانتظار المراجعة اللاحقة', 'badge-good'],
        'pending' => ['طلب إعادة التشغيل', 'badge-warn'],
        'approved' => ['معتمد', 'badge-good'],
        'rejected' => ['مرفوض', 'badge-bad'],
        'suspended' => ['موقوف', 'badge-bad'],
    ];

    public const ACTIONS = ['activated' => 'تفعيل تلقائي باكتمال البيانات', 'requested' => 'طلب إعادة التشغيل', 'approved' => 'اعتماد', 'rejected' => 'رفض', 'suspended' => 'إيقاف'];

    /** الدفع بحساب المنصة يعمل: اعتمدته المنصة، أو اكتملت البيانات ولم توقفه (فيُفعَّل تلقائيًا أول مرة) */
    public static function approved(OnlineStore $store): bool
    {
        return self::lfeenSteps($store) === [] && ($store->payments_status === 'approved'
            || (in_array($store->payments_status, [null, 'active'], true) && self::missing($store) === [] && self::activate($store)));
    }

    /**
     * ما بقي لتفعيل المنشأة لدى بوابة دفع لفين حين يكون التحصيل عبرها مفعّلًا (BUG-4211): الدفع بحساب المنصة لا يعمل قبله،
     * فلا تمر البطاقات مباشرة بحساب المنصة لمنشأة لم تتحقق منها لفين. ما ينقص من بيانات التاجر في missing()، وهنا ما ينتظر غيره:
     * [النص، رابط الخطوة أو null إن كانت بيد المنصة أو لفين]. فارغة للمنشأة التجريبية، ولمن تمر عبر لفين، وحين لا تحصيل عبرها.
     *
     * @return list<array{0:string, 1:?string}>
     */
    public static function lfeenSteps(OnlineStore $store): array
    {
        $lfeen = app(LfeenGateway::class);
        if (StorePayments::demo($store) || ! $lfeen->routing() || $lfeen->merchant($store->establishment_id)) {
            return [];
        }
        $record = $lfeen->record($store->establishment_id);
        if ($record?->registered()) {
            return [[__('تفعيل LFEEN Pay لدى لفين: :status', ['status' => $record->statusLabel()]), null]];
        }
        if ($record?->last_error) {
            return [[__('رفضت لفين التسجيل، والمنصة تتابعه معها'), null]]; // التفاصيل الفنية للمنصة وحدها
        }
        $est = $store->establishment;
        $account = PayoutAccounts::for($store->establishment_id);
        $steps = array_values(array_filter([
            $account && $account->status === 'pending' ? [__('اعتماد المنصة لحساب التسوية (قيد المراجعة)'), null] : null,
            blank($est->users()->where('role', 'owner')->orderBy('id')->first()?->email) ? [__('بريد المالك'), route('me.account')] : null,
        ]));

        // اكتملت البيانات واعتُمد الحساب: تسجّلها المنصة لدى لفين آليًا كل ساعة (lfeen-pay:enroll)
        return $steps !== [] || self::missing($store) !== [] ? $steps : [[__('التسجيل في LFEEN Pay (تلقائي خلال ساعة)'), null]];
    }

    /**
     * ما ينقص المنشأة ليعمل الدفع بحساب المنصة، كما يراه التاجر: [النص، الرابط]. هوية المالك (نفاذ أو أبشر) والتحقق من البنك
     * شرطان لإرسال حساب التسوية نفسه حين يكونان مفعّلين (PayoutAccounts::submit)، فلا تُكرَّر هنا.
     *
     * @return list<array{0:string, 1:string}>
     */
    public static function missing(OnlineStore $store): array
    {
        $est = $store->establishment;
        $account = PayoutAccounts::for($store->establishment_id);
        $structure = route('structure');

        return array_values(array_filter([
            $est->legal_type === 'freelance'
                ? (blank($est->freelance_number) ? [__('رقم وثيقة العمل الحر'), $structure] : null)
                : (! preg_match('/^\d{10}$/', SaudiId::normalize((string) $est->cr_number)) ? [__('الرقم الموحد للمنشأة (10 أرقام)'), $structure] : null),
            match (true) {
                ! $account => [__('حساب التسوية: الآيبان وشهادته'), $structure.'#payout-account'],
                $account->status === 'rejected' || $account->verify_status === IbanVerification::MISMATCH => [__('حساب تسوية صحيح بدل المرفوض'), $structure.'#payout-account'],
                default => null,
            },
        ]));
    }

    /** أول اكتمال للبيانات: يُسجَّل التفعيل، ويُبلَّغ قسم مدفوعات المتاجر للمراجعة اللاحقة */
    private static function activate(OnlineStore $store): bool
    {
        if ($store->payments_status === 'active') {
            return true;
        }
        $done = DB::transaction(function () use ($store) {
            // تحديث مشروط: طلبان متزامنان لا يسجلان التفعيل مرتين
            if (! OnlineStore::whereKey($store->id)->whereNull('payments_status')->update(['payments_status' => 'active', 'payments_reason' => null, 'payments_requested_at' => now()])) {
                return false;
            }
            StorePaymentReview::create(['online_store_id' => $store->id, 'action' => 'activated']);

            return true;
        });
        $store->refresh();
        if ($done) {
            self::notifyOwners($store, 'live'); // يُشعَر التاجر حين يبدأ الدفع يعمل لعملائه (TAS-3772)
            $admins = AdminAccess::recipients('store_payments');
            $admins->isNotEmpty() && rescue(fn () => Notification::send($admins, new PlatformEvent($store->establishment, 'دفع إلكتروني بحساب المنصة يعمل', [
                'المتجر: '.$store->name.'.',
                'الطرق: '.collect(self::platformMethods($store))->map(fn ($m) => StorePayments::METHODS[$m][0])->join('، ').'.',
                'اكتملت البيانات فعمل الدفع تلقائيًا. راجعه من «مدفوعات المتاجر» ← «الاعتماد»، واعتمده أو أوقفه بسبب.',
            ])));
        }

        return $store->payments_status === 'active';
    }

    /** الإضافة التي تتيح مدى وفيزا وماستركارد وApple Pay في المتجر */
    public const CARD_ADDON = 'store_online_payment';

    /**
     * اعتماد توثيق المنشأة يفعّل الدفع بالبطاقات بحساب المنصة في متاجرها تلقائيًا (TAS-3772): الإضافة وروابط LFEEN Pay،
     * مرة واحدة لكل متجر (card.auto_at). لا يُفعَّل شيء قبل الاعتماد، ولا يُعاد ما أوقفه التاجر (الإضافة أو «متاحة للعميل»)،
     * ولا يُمس متجر بحساب التاجر الخاص. يُشعَر المالك: «يعمل» إن اكتملت الخطوات، وإلا «فُعّل» وما بقي في صفحة الدفع.
     *
     * @return list<OnlineStore> المتاجر التي فُعّلت فيها الآن
     */
    public static function autoEnable(Establishment $est): array
    {
        if ($est->legal_status !== 'approved' || \App\Platform\DemoStores::is($est)) {
            return [];
        }
        $done = [];
        foreach (OnlineStore::query()->where('establishment_id', $est->id)->get() as $store) {
            if (self::autoEnableStore($store)) {
                $done[] = $store;
            }
        }

        return $done;
    }

    /** autoEnable لمتجر واحد، ومنه المتجر الذي يُنشأ بعد الاعتماد */
    public static function autoEnableStore(OnlineStore $store): bool
    {
        $est = $store->establishment;
        $raw = (array) (((array) ($store->payment_settings ?? []))['card'] ?? []);
        if (! $est || $est->legal_status !== 'approved' || \App\Platform\DemoStores::is($est) || ! empty($raw['auto_at']) || ! empty($raw['merchant_off'])
            || (array_key_exists('on', $raw) && ! $raw['on']) || ($raw['mode'] ?? 'platform') === 'own' || StoreAddonController::cannotEnable($store, self::CARD_ADDON)) {
            return false;
        }
        $store->update(['payment_settings' => ['card' => ['auto_at' => now()->toIso8601String()] + $raw + ['on' => true, 'mode' => 'platform']] + (array) ($store->payment_settings ?? [])]);
        $already = in_array(self::CARD_ADDON, Addons::storeEnabled($store), true);
        StoreAddonController::setAddon($store, self::CARD_ADDON, true);
        // روابط LFEEN Pay تتبع البطاقات (كما في تشغيلها من «الدفع الإلكتروني») إن أتاحتها المنصة
        StoreAddonController::cannotEnable($store, LfeenPay::ADDON) || StoreAddonController::setAddon($store, LfeenPay::ADDON, true);
        $store->refresh();
        // approved() يسجّل التفعيل ويُشعر بـ live إن اكتملت الخطوات، وإلا فإشعار بما فُعّل وما بقي
        if (! $already && ! self::approved($store)) {
            self::notifyOwners($store, 'enabled');
        }

        return ! $already;
    }

    private static function notifyOwners(OnlineStore $store, string $action): void
    {
        $owners = User::query()->where('establishment_id', $store->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
        $owners->isNotEmpty() && rescue(fn () => Notification::send($owners, new StorePaymentDecision($store, $action)));
    }

    /** طرق مفعّلة في المتجر بحساب المنصة (هي التي تحتاج الاعتماد) @return list<string> */
    public static function platformMethods(OnlineStore $store): array
    {
        return array_values(array_filter(array_keys(StorePayments::METHODS), function ($m) use ($store) {
            $s = StorePayments::setting($store, $m);

            return Addons::storeOn($store, StorePayments::METHODS[$m][1]) && ($s['on'] ?? true) && ($s['mode'] ?? 'platform') !== 'own';
        }));
    }

    /** للتاجر أن يطلب إعادة التشغيل بعد رفض أو إيقاف فقط، وما عداهما يعمل تلقائيًا باكتمال البيانات */
    public static function canRequest(OnlineStore $store): bool
    {
        return in_array($store->payments_status, ['rejected', 'suspended'], true);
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
            throw ValidationException::withMessages(['approval' => $store->payments_status === 'pending' ? __('طلب إعادة التشغيل مرسل من قبل.') : __('الدفع بحساب المنصة يعمل تلقائيًا حين تكتمل البيانات، فلا يحتاج طلبًا.')]);
        }
        if ($missing = self::missing($store)) {
            throw ValidationException::withMessages(['approval' => __('أكمل أولًا: :items.', ['items' => collect($missing)->pluck(0)->join(__('، '))])]);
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
        // active ← approved: اعتماد المراجعة اللاحقة. والإيقاف لما يعمل، معتمدًا أو تلقائيًا
        $allowed = ['approved' => ['active', 'pending', 'rejected', 'suspended'], 'rejected' => ['pending'], 'suspended' => ['active', 'approved']][$action] ?? [];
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

    /** بعد تغيّر حالة المنشأة لدى لفين أو اعتماد حساب تسويتها: يُسجَّل تفعيل ما اكتمل في متاجرها ويُشعَر المالك فورًا (TAS-3772) */
    public static function wake(Establishment $est): void
    {
        OnlineStore::query()->where('establishment_id', $est->id)->whereNull('payments_status')->get()
            ->each(fn (OnlineStore $s) => self::platformMethods($s) !== [] && rescue(fn () => self::approved($s), null, false));
    }
}
