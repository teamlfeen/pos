<?php

namespace App\Platform;

use App\Models\Establishment;
use App\Models\Marketer;
use App\Models\MarketerCommission;
use App\Models\MarketerPayout;
use App\Models\PlatformSetting;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\OnlineOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * التسويق بالعمولة للمنصة (TAS-2975، طلب حسن #1–#4).
 * - المسوّق رمز ورابط ‎/r/{code}: يُحفظ في كوكي، ويُنسب المتجر له عند التسجيل أو بإدخال الرمز قبل أول دفعة.
 * - لكل باقة ومدة نسبة (أو مبلغ ثابت) للخصم وللعمولة، وكلاهما من سعر الباقة قبل الخصم.
 *   الافتراضي 3.3333% خصمًا و6.6667% عمولة: 1500 ← يدفع المشترك 1450 ويكسب المسوّق 100.
 * - العمولة عند تسجيل الدفعة (إلكترونية أو يدوية)، معلّقة hold_days ثم قابلة للسحب، وتُلغى إن استُرد الاشتراك
 *   (وإن كانت صُرفت تُخصم من رصيده القادم). التجديد: أول اشتراك فقط، أو كل دفعة خلال renewal_months من الأولى.
 */
class Marketing
{
    public const COOKIE = 'mref';

    public const DEFAULTS = [
        'on' => true,
        'discount_type' => 'pct', 'discount' => 3.3333,
        'commission_type' => 'pct', 'commission' => 6.6667,
        'renewals' => 'first',   // first | period
        'renewal_months' => 12,
        'hold_days' => 30,
        'cookie_days' => 60,
        'min_payout' => 100,
        'rates' => [],           // [plan_id][cycle] => {discount_type, discount, commission_type, commission}
        'auto_approve' => false, // التسجيل الذاتي يُعتمد فورًا ويأخذ رمزه
    ];

    public const TYPES = ['pct' => 'نسبة %', 'fixed' => 'مبلغ ثابت (ر.س)'];

    public const RENEWALS = ['first' => 'أول اشتراك فقط', 'period' => 'كل دفعة خلال مدة من أول اشتراك'];

    public static function settings(): array
    {
        $s = array_merge(self::DEFAULTS, PlatformSetting::get('marketing'));
        $s['on'] = (bool) $s['on'];
        $s['auto_approve'] = (bool) $s['auto_approve'];
        foreach (['discount', 'commission'] as $k) {
            $s[$k] = max(0.0, (float) $s[$k]);
        }
        foreach (['renewal_months', 'hold_days', 'cookie_days'] as $k) {
            $s[$k] = max(0, (int) $s[$k]);
        }
        $s['min_payout'] = max(0.0, (float) $s['min_payout']);
        $s['rates'] = is_array($s['rates']) ? $s['rates'] : [];

        return $s;
    }

    /** نسب باقة ومدة (أو الافتراضي) */
    public static function rate(int $planId, string $cycle): array
    {
        $s = self::settings();
        $r = $s['rates'][$planId][$cycle] ?? [];

        return [
            'discount_type' => ($r['discount_type'] ?? $s['discount_type']) === 'fixed' ? 'fixed' : 'pct',
            'discount' => (float) ($r['discount'] ?? $s['discount']),
            'commission_type' => ($r['commission_type'] ?? $s['commission_type']) === 'fixed' ? 'fixed' : 'pct',
            'commission' => (float) ($r['commission'] ?? $s['commission']),
            'custom' => $r !== [],
        ];
    }

    /** نسب المسوّق لباقة ومدة: عمولته وخصم من يستخدم رمزه إن خُصصت له، وإلا نسب المنصة */
    public static function rateFor(Marketer $m, int $planId, string $cycle): array
    {
        $r = self::rate($planId, $cycle);
        foreach (['commission', 'discount'] as $k) {
            if ($m->{$k.'_type'} && $m->{$k} !== null) {
                [$r[$k.'_type'], $r[$k]] = [$m->{$k.'_type'} === 'fixed' ? 'fixed' : 'pct', (float) $m->{$k}];
            }
        }

        return $r;
    }

    public static function normalize(?string $code): ?string
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));

        return $code !== '' && strlen($code) <= 20 ? $code : null;
    }

    /** الرمز صالح للاستعمال الآن (فعّال، لم تنته صلاحيته، ولم يبلغ حده) */
    public static function usable(Marketer $m): bool
    {
        return $m->is_active && $m->approved()
            && (! $m->expires_on || $m->expires_on->endOfDay()->isFuture())
            && ($m->max_uses === null || $m->stores()->count() < $m->max_uses);
    }

    public static function find(?string $code): ?Marketer
    {
        $code = self::normalize($code);

        return $code ? Marketer::where('code', $code)->first() : null;
    }

    // ───────────────────────── الإسناد ─────────────────────────

    /** زيارة الرابط: الرمز في كوكي لمدة cookie_days */
    public static function track(string $code): ?Marketer
    {
        $m = self::find($code);
        if ($m && self::settings()['on'] && self::usable($m)) {
            $day = now(config('app.display_timezone'))->toDateString();
            \App\Models\MarketerClick::firstOrCreate(['marketer_id' => $m->id, 'day' => $day]);
            \App\Models\MarketerClick::where('marketer_id', $m->id)->where('day', $day)->increment('clicks');
            Cookie::queue(self::COOKIE, $m->code, max(1, self::settings()['cookie_days']) * 24 * 60);

            return $m;
        }

        return null;
    }

    public static function fromCookie(Request $request): ?string
    {
        return self::normalize($request->cookie(self::COOKIE));
    }

    /** للمتجر الذي لم يدفع بعد ولا مسوّق له */
    public static function canAttach(Establishment $est): bool
    {
        return self::settings()['on'] && ! $est->marketer_id
            && ! SubscriptionPayment::where('establishment_id', $est->id)->where('method', '!=', 'free')->where('amount', '>', 0)->exists();
    }

    /** يربط المتجر بالمسوّق، أو يرفض بسبب واضح */
    public static function attach(Establishment $est, ?string $code, ?User $owner = null): Marketer
    {
        $fail = fn (string $m) => throw ValidationException::withMessages(['marketer_code' => $m]);
        if (! self::canAttach($est)) {
            $fail($est->marketer_id ? __('متجرك مرتبط برمز مسوّق من قبل.') : __('رمز المسوّق يُستخدم قبل أول اشتراك مدفوع فقط.'));
        }
        $m = self::find($code);
        if (! $m || ! self::usable($m)) {
            $fail(__('رمز المسوّق غير صحيح أو انتهت صلاحيته.'));
        }
        $phones = array_filter([$owner?->phone, $est->phone, ...User::where('establishment_id', $est->id)->pluck('phone')->all()]);
        if (self::ownStore($est, $m, $owner)) {
            $fail(__('لا يستخدم المسوّق رمزه لمتجره هو.'));
        }
        $est->forceFill(['marketer_id' => $m->id, 'marketer_at' => now()])->save();

        return $m;
    }

    /** متجر يملكه المسوّق نفسه: جوال المالك أو أحد مستخدميه أو المنشأة، أو بريد المالك، أو السجل التجاري */
    public static function ownStore(Establishment $est, Marketer $m, ?User $owner = null): bool
    {
        $users = User::where('establishment_id', $est->id)->get(['phone', 'email']);
        foreach (array_filter([$owner?->phone, $est->phone, ...$users->pluck('phone')->all()]) as $p) {
            if (OnlineOrderService::phone((string) $p) === $m->phone) {
                return true;
            }
        }
        $email = strtolower(trim((string) $m->email));
        if ($email !== '' && collect([$owner?->email, ...$users->pluck('email')->all()])->filter()->contains(fn ($e) => strtolower(trim($e)) === $email)) {
            return true;
        }
        $cr = preg_replace('/\D/', '', (string) $m->cr_number);

        return $cr !== '' && preg_replace('/\D/', '', (string) $est->cr_number) === $cr;
    }

    // ───────────────────────── التسجيل والاعتماد ─────────────────────────

    /** اعتماد طلب التسجيل: يُولَّد الرمز */
    public static function approve(Marketer $m): Marketer
    {
        $m->forceFill(['status' => 'approved', 'code' => $m->code ?? self::newCode($m->name), 'reject_reason' => null, 'decided_at' => now(), 'is_active' => true])->save();

        return $m;
    }

    public static function reject(Marketer $m, string $reason): Marketer
    {
        $m->forceFill(['status' => 'rejected', 'reject_reason' => $reason, 'decided_at' => now()])->save();

        return $m;
    }

    /** أرقام اللوحة: النقرات والتسجيلات والمشتركون ونسبة التحويل */
    public static function stats(Marketer $m): array
    {
        $clicks = (int) $m->clicks()->sum('clicks');
        $signups = $m->stores()->count();
        $paying = MarketerCommission::where('marketer_id', $m->id)->where('kind', '!=', 'reversal')->where('status', '!=', 'reversed')->distinct()->count('establishment_id');

        return ['clicks' => $clicks, 'signups' => $signups, 'paying' => $paying, 'conversion' => $clicks > 0 ? round($paying / $clicks * 100, 1) : null, 'signup_rate' => $signups > 0 ? round($paying / $signups * 100, 1) : null];
    }

    // ───────────────────────── الخصم والعمولة ─────────────────────────

    /**
     * خصم المشترك وعمولة المسوّق لدفعة باقة بسعر $price (قبل الخصم)، أو null إن لم تنطبق.
     *
     * @return array{marketer: Marketer, kind: string, discount: float, commission: float}|null
     */
    public static function quote(Establishment $est, int $planId, string $cycle, float $price, int $periods = 1): ?array
    {
        $s = self::settings();
        $m = $est->marketer_id ? Marketer::find($est->marketer_id) : null;
        if (! $s['on'] || ! $m || ! $m->is_active || $price <= 0) {
            return null;
        }
        $first = MarketerCommission::where('establishment_id', $est->id)->where('marketer_id', $m->id)->where('kind', 'first')->orderBy('id')->first();
        $kind = match (true) {
            ! $first => 'first',
            $s['renewals'] === 'period' && $first->created_at->copy()->addMonthsNoOverflow($s['renewal_months'])->isFuture() => 'renewal',
            default => null,
        };
        if (! $kind) {
            return null;
        }
        $r = self::rateFor($m, $planId, $cycle);
        $calc = fn (string $type, float $v) => round(min($price, $type === 'fixed' ? $v * max(1, $periods) : $price * $v / 100), 2);

        return ['marketer' => $m, 'kind' => $kind, 'discount' => $calc($r['discount_type'], $r['discount']), 'commission' => $calc($r['commission_type'], $r['commission'])];
    }

    /** عمولة دفعة اشتراك مسجّلة (داخل معاملة التسجيل). الدفعة الإلكترونية تحمل خصمها، واليدوية يُحسب لها من سعر الباقة */
    public static function recordCommission(SubscriptionPayment $p): ?MarketerCommission
    {
        if ($p->method === 'free' || (float) $p->amount <= 0) {
            return null;
        }
        $est = Establishment::find($p->establishment_id);
        $plan = Plan::find($p->plan_id);
        $list = (float) ($p->list_amount ?? (isset($p->breakdown['total']) ? $p->breakdown['total'] * max(1, (int) $p->periods) : ($plan ? $plan->price($p->cycle) * max(1, (int) $p->periods) : 0)));
        $q = $est && $plan ? self::quote($est, $plan->id, $p->cycle, $list, (int) $p->periods) : null;
        if (! $q || ($p->marketer_id && $p->marketer_id !== $q['marketer']->id) || self::ownStore($est, $q['marketer'])) {
            return null;
        }
        // الدفعة اليدوية: الخصم = الفرق عن سعر الباقة، بحد خصم المسوّق
        $discount = $p->marketer_id ? (float) $p->discount : round(max(0, min($q['discount'], $list - (float) $p->amount)), 2);
        $p->forceFill(['marketer_id' => $q['marketer']->id, 'list_amount' => $list, 'discount' => $discount])->save();

        return MarketerCommission::create([
            'marketer_id' => $q['marketer']->id, 'establishment_id' => $est->id, 'subscription_payment_id' => $p->id, 'kind' => $q['kind'],
            'base' => $list, 'discount' => (float) $p->discount, 'paid' => (float) $p->amount, 'amount' => $q['commission'],
            'status' => 'pending', 'available_at' => now()->addDays(self::settings()['hold_days']),
        ]);
    }

    /** استرداد الاشتراك: تُلغى العمولات غير المصروفة، والمصروفة تُخصم من رصيد المسوّق القادم */
    public static function reverseFor(Establishment $est): float
    {
        return DB::transaction(function () use ($est) {
            $rows = MarketerCommission::where('establishment_id', $est->id)->where('kind', '!=', 'reversal')->lockForUpdate()->get();
            $taken = 0.0;
            foreach ($rows->where('status', 'pending') as $c) {
                $payoutId = $c->marketer_payout_id;
                $c->update(['status' => 'reversed', 'reversed_at' => now(), 'marketer_payout_id' => null]);
                if ($payoutId) {
                    self::refreshPayout((int) $payoutId);
                }
                $taken += (float) $c->amount;
            }
            foreach ($rows->where('status', 'paid')->groupBy('marketer_id') as $marketerId => $paid) {
                $sum = round((float) $paid->sum('amount'), 2);
                MarketerCommission::create([
                    'marketer_id' => $marketerId, 'establishment_id' => $est->id, 'kind' => 'reversal', 'base' => 0, 'paid' => 0,
                    'amount' => -$sum, 'status' => 'pending', 'available_at' => now(),
                ]);
                $paid->each->update(['reversed_at' => now()]);
                $taken += $sum;
            }

            return round($taken, 2);
        });
    }

    // ───────────────────────── الرصيد والسحب ─────────────────────────

    /** @return array{pending: float, available: float, requested: float, paid: float, reversed: float, total: float} */
    public static function balances(Marketer $m): array
    {
        $rows = MarketerCommission::where('marketer_id', $m->id)->get(['status', 'amount', 'available_at', 'marketer_payout_id']);
        $sum = fn (string $state) => round((float) $rows->filter(fn ($c) => $c->state() === $state)->sum('amount'), 2);
        $b = ['pending' => $sum('pending'), 'available' => $sum('available'), 'requested' => $sum('requested'), 'paid' => $sum('paid'), 'reversed' => $sum('reversed')];
        $b['total'] = round($b['pending'] + $b['available'] + $b['requested'] + $b['paid'], 2);

        return $b;
    }

    public static function requestPayout(Marketer $m, ?string $iban = null, ?string $holder = null): MarketerPayout
    {
        return DB::transaction(function () use ($m, $iban, $holder) {
            $m = Marketer::lockForUpdate()->find($m->id);
            if (MarketerPayout::where('marketer_id', $m->id)->where('status', 'pending')->exists()) {
                throw ValidationException::withMessages(['payout' => __('لديك طلب سحب بانتظار التحويل.')]);
            }
            $rows = MarketerCommission::where('marketer_id', $m->id)->where('status', 'pending')->whereNull('marketer_payout_id')
                ->where('available_at', '<=', now())->lockForUpdate()->get();
            $amount = round((float) $rows->sum('amount'), 2);
            $min = self::settings()['min_payout'];
            if ($amount <= 0 || $amount < $min) {
                throw ValidationException::withMessages(['payout' => __('أقل مبلغ للسحب :min ريال، والمتاح الآن :amount ريال.', ['min' => number_format($min, 2), 'amount' => number_format(max(0, $amount), 2)])]);
            }
            $iban = $iban ? strtoupper(preg_replace('/\s+/', '', $iban)) : $m->iban;
            if (! $iban) {
                throw ValidationException::withMessages(['iban' => __('اكتب الآيبان الذي نحوّل إليه.')]);
            }
            if ($iban !== $m->iban || ($holder && $holder !== $m->holder)) {
                $m->update(['iban' => $iban, 'holder' => $holder ?: $m->holder ?: $m->name]);
            }
            $payout = MarketerPayout::create(['marketer_id' => $m->id, 'amount' => $amount, 'status' => 'pending', 'iban' => $iban, 'holder' => $holder ?: $m->holder ?: $m->name]);
            MarketerCommission::whereIn('id', $rows->pluck('id'))->update(['marketer_payout_id' => $payout->id]);

            return $payout;
        });
    }

    public static function payPayout(MarketerPayout $payout, string $reference, int $adminId): MarketerPayout
    {
        return DB::transaction(function () use ($payout, $reference, $adminId) {
            $payout = MarketerPayout::lockForUpdate()->findOrFail($payout->id);
            if ($payout->status !== 'pending') {
                throw ValidationException::withMessages(['payout' => __('هذا الطلب لم يعد بانتظار التحويل.')]);
            }
            $payout->update(['status' => 'paid', 'reference' => $reference, 'decided_by' => $adminId, 'decided_at' => now()]);
            MarketerCommission::where('marketer_payout_id', $payout->id)->where('status', 'pending')->update(['status' => 'paid']);

            return $payout;
        });
    }

    public static function rejectPayout(MarketerPayout $payout, string $reason, int $adminId): MarketerPayout
    {
        return DB::transaction(function () use ($payout, $reason, $adminId) {
            $payout = MarketerPayout::lockForUpdate()->findOrFail($payout->id);
            if ($payout->status !== 'pending') {
                throw ValidationException::withMessages(['payout' => __('هذا الطلب لم يعد بانتظار التحويل.')]);
            }
            $payout->update(['status' => 'rejected', 'reject_reason' => $reason, 'decided_by' => $adminId, 'decided_at' => now()]);
            MarketerCommission::where('marketer_payout_id', $payout->id)->where('status', 'pending')->update(['marketer_payout_id' => null]);

            return $payout;
        });
    }

    /** مبلغ الطلب = عمولاته التي لم تُلغَ (بعد استرداد اشتراك أثناء الطلب) */
    private static function refreshPayout(int $payoutId): void
    {
        $payout = MarketerPayout::find($payoutId);
        if ($payout && $payout->status === 'pending') {
            $payout->update(['amount' => round((float) MarketerCommission::where('marketer_payout_id', $payoutId)->where('status', 'pending')->sum('amount'), 2)]);
        }
    }

    // ───────────────────────── التقارير ─────────────────────────

    /** صف لكل مسوّق: المتاجر، والمشتركون الدافعون، والمبيعات، والعمولات المستحقة والمصروفة */
    public static function report()
    {
        $c = MarketerCommission::selectRaw("marketer_id,
                SUM(CASE WHEN kind <> 'reversal' AND status <> 'reversed' THEN paid ELSE 0 END) AS sales,
                SUM(CASE WHEN status <> 'reversed' THEN amount ELSE 0 END) AS earned,
                SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) AS paid_out,
                SUM(CASE WHEN status <> 'reversed' AND kind <> 'reversal' THEN discount ELSE 0 END) AS discounts,
                COUNT(DISTINCT CASE WHEN kind = 'first' AND status <> 'reversed' THEN establishment_id END) AS paying")
            ->groupBy('marketer_id')->get()->keyBy('marketer_id');

        return Marketer::where('status', 'approved')->withCount('stores')->orderByDesc('is_active')->orderBy('name')->get()->map(function (Marketer $m) use ($c) {
            $r = $c[$m->id] ?? null;
            $earned = round((float) ($r->earned ?? 0), 2);
            $paid = round((float) ($r->paid_out ?? 0), 2);

            return (object) [
                'marketer' => $m, 'stores' => $m->stores_count, 'paying' => (int) ($r->paying ?? 0),
                'sales' => round((float) ($r->sales ?? 0), 2), 'discounts' => round((float) ($r->discounts ?? 0), 2),
                'earned' => $earned, 'paid' => $paid, 'due' => round($earned - $paid, 2),
            ];
        });
    }

    /** إجماليات المنصة: المبيعات عبر المسوقين، والعمولات المستحقة والمصروفة، وصافي العائد بعد العمولات */
    public static function totals(): array
    {
        $rows = self::report();
        $sales = round($rows->sum('sales'), 2);
        $earned = round($rows->sum('earned'), 2);

        return [
            'marketers' => $rows->filter(fn ($r) => $r->marketer->is_active)->count(),
            'stores' => $rows->sum('stores'), 'paying' => $rows->sum('paying'),
            'sales' => $sales, 'discounts' => round($rows->sum('discounts'), 2), 'earned' => $earned,
            'paid' => round($rows->sum('paid'), 2), 'due' => round($rows->sum('due'), 2), 'net' => round($sales - $earned, 2),
            'payouts_pending' => MarketerPayout::where('status', 'pending')->count(),
        ];
    }

    /** رابط المسوّق، أو نص فارغ قبل اعتماده (لا رمز له بعد) */
    public static function link(Marketer $m): string
    {
        return $m->code ? route('marketer.ref', $m->code) : '';
    }

    /** رمز جديد من الاسم أو عشوائي (6–10 أحرف) */
    public static function newCode(?string $hint = null): string
    {
        $base = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $hint));
        $base = strlen($base) >= 3 ? substr($base, 0, 6) : '';
        do {
            $code = $base !== '' ? $base.random_int(10, 99) : strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 7));
            $base = Marketer::where('code', $code)->exists() ? '' : $base;
        } while (Marketer::where('code', $code)->exists());

        return $code;
    }
}
