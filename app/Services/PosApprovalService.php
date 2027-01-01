<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\PosApproval;
use App\Models\User;
use App\Support\SalesPolicy;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * حد الخصم اليدوي في نقطة البيع: كل دور له نسبة قصوى على السطر، وفوقها يحتاج الكاشير
 * موافقة مدير (صلاحية approve) برمزه السري. الموافقة لفاتورة واحدة وتنتهي بعد 12 ساعة.
 */
class PosApprovalService
{
    public const TTL_HOURS = 12;

    /** أعلى نسبة خصم يعطيها المستخدم بنفسه (null = بدون حد) */
    public static function limit(User $user): ?float
    {
        if ($user->isOwner()) {
            return null;
        }
        if (! $user->hasPermission('discount')) {
            return 0.0;
        }
        $limit = $user->roleModel?->max_discount_percent;

        // حد المنشأة من «البيع والسياسات» سقف فوق حد الدور (TAS-2769)
        return SalesPolicy::discountLimit($user, $limit === null ? null : (float) $limit);
    }

    /** نسبة الخصم اليدوي لكل سطر من قيمته قبل الخصم (البنود بنفس ترتيب lines) */
    public static function percents(array $items, array $lines): array
    {
        $out = [];
        foreach ($lines as $i => $line) {
            $gross = (float) $line['quantity'] * (float) $line['list_price'];
            $manual = (float) ($items[$i]['discount'] ?? 0);
            $out[] = ['percent' => $gross > 0 ? round($manual / $gross * 100, 2) : 0.0, 'amount' => $manual];
        }

        return $out;
    }

    /** يرجّع الموافقة المطلوبة (أو null لو الخصم ضمن الحد)، ويرفض لو تتجاوز الحد بدون موافقة صالحة */
    public function check(CashRegister $register, User $user, array $items, array $lines, ?string $token): ?PosApproval
    {
        $limit = self::limit($user);
        $max = collect(self::percents($items, $lines))->max('percent') ?? 0;
        if ($limit === null || $max <= $limit + 0.005) {
            return null;
        }
        $approval = $token ? PosApproval::where('token_hash', hash('sha256', $token))
            ->where('cashier_id', $user->id)->where('cash_register_id', $register->id)
            ->whereNull('used_at')->where('expires_at', '>', now())->first() : null;
        if (! $approval) {
            throw ValidationException::withMessages(['approval_token' => __('الخصم :max% أعلى من حدك (:limit%) — يحتاج موافقة المدير.', ['max' => self::fmt($max), 'limit' => self::fmt($limit)])]);
        }
        if ($max > (float) $approval->percent + 0.005) {
            throw ValidationException::withMessages(['approval_token' => __('الخصم تغيّر بعد الموافقة: وافق المدير على :approved% والفاتورة فيها :max%.', ['approved' => self::fmt((float) $approval->percent), 'max' => self::fmt($max)])]);
        }

        return $approval;
    }

    /** داخل معاملة الفاتورة: الموافقة تنستخدم مرة وحدة */
    public function consume(PosApproval $approval, int $invoiceId): void
    {
        $done = PosApproval::whereKey($approval->id)->whereNull('used_at')->update(['used_at' => now(), 'invoice_id' => $invoiceId]);
        if (! $done) {
            throw ValidationException::withMessages(['approval_token' => __('موافقة المدير استُخدمت لفاتورة أخرى.')]);
        }
    }

    /** @return array{0: PosApproval, 1: string} الموافقة والرمز اللي يرسله الصندوق مع الفاتورة */
    public function authorize(CashRegister $register, User $cashier, string $pin, float $percent, float $amount, ?string $reason): array
    {
        $approver = self::byPin($cashier->establishment_id, $pin, $cashier->id);
        if (! $approver) {
            throw ValidationException::withMessages(['pin' => __('الرمز غير صحيح.')]);
        }
        if (! $approver->hasPermission('approve') || ! $approver->canAccessBranch($register->branch_id)) {
            throw ValidationException::withMessages(['pin' => __('«:name» ليست لديه صلاحية الموافقة في هذا الفرع.', ['name' => $approver->name])]);
        }
        $limit = self::limit($approver);
        if ($limit !== null && $percent > $limit + 0.005) {
            throw ValidationException::withMessages(['pin' => __('حد «:name» :limit% أقل من الخصم المطلوب (:percent%).', ['name' => $approver->name, 'limit' => self::fmt($limit), 'percent' => self::fmt($percent)])]);
        }
        $token = Str::random(40);
        $approval = PosApproval::create([
            'establishment_id' => $cashier->establishment_id,
            'cash_register_id' => $register->id,
            'cashier_id' => $cashier->id,
            'approver_id' => $approver->id,
            'action' => 'discount',
            'percent' => $percent,
            'amount' => $amount,
            'reason' => $reason,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(self::TTL_HOURS),
        ]);

        return [$approval->setRelation('approver', $approver), $token];
    }

    /** صاحب الرمز في المنشأة (الرموز مشفّرة، فالمقارنة على المستخدمين اللي عندهم رمز) */
    public static function byPin(int $establishmentId, string $pin, ?int $exceptId = null): ?User
    {
        return User::where('establishment_id', $establishmentId)->where('is_active', true)->whereNotNull('pos_pin')
            ->when($exceptId, fn ($q, $id) => $q->whereKeyNot($id))
            ->get()->first(fn (User $u) => Hash::check($pin, $u->pos_pin));
    }

    public static function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
