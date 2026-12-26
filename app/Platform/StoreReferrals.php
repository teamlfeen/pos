<?php

namespace App\Platform;

use App\Models\Establishment;
use App\Models\StoreReferral;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Support\Brand;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

/**
 * إحالة التاجر (TAS-3951، طلب حسن 26/12): لكل منشأة رابط ‎/join/<رمز> يحفظ كوكي شارة «صُنع بحب في لفين» نفسها،
 * فمن يسجّل بعده يُنسب إليها (MadeWithLfeen::attach). تُحتسب الإحالة عند أول دفعة فعلية للمتجر الجديد، وتبقى معلّقة
 * مدة ضمان الاسترداد (فتُلغى إن استرد اشتراكه)، ثم تصير مستحقة: الشهر المجاني يُضاف إلى اشتراك المحيل تلقائيًا،
 * والمبلغ النقدي يصرفه الأدمن إلى حسابه البنكي. المكافأة بحسب اختيار المحيل لحظة الدفع.
 */
class StoreReferrals
{
    /** حروف الرمز بلا المتشابه (0/o و1/l/i) */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public static function cash(): float
    {
        return (float) config('platform.referral_cash', 50);
    }

    /** عدد الشهور بصيغة العدد الصحيحة (شهر واحد، شهران، 3 أشهر، 11 شهرًا) */
    public static function months(int $n): string
    {
        return match (true) {
            $n === 0 => __('لا شهور بعد'),
            $n === 1 => __('شهر واحد'),
            $n === 2 => __('شهران'),
            $n <= 10 => __(':n أشهر', ['n' => $n]),
            default => __(':n شهرًا', ['n' => $n]),
        };
    }

    public static function code(Establishment $est): string
    {
        if ($est->referral_code) {
            return $est->referral_code;
        }
        do {
            $code = collect(range(1, 7))->map(fn () => self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)])->implode('');
        } while (Establishment::query()->where('referral_code', $code)->exists());
        $est->forceFill(['referral_code' => $code])->save();

        return $code;
    }

    public static function url(Establishment $est): string
    {
        return (Brand::root('pos') ?? rtrim((string) config('app.url'), '/')).'/join/'.self::code($est);
    }

    /** زيارة الرابط: يُحفظ المتجر المحيل في كوكي الشارة (60 يومًا). رمز غير معروف أو متجر معاينة لا يُحفظ */
    public static function visit(string $code): ?Establishment
    {
        $est = Establishment::query()->where('referral_code', strtolower($code))->where('is_demo', false)->first();
        if ($est) {
            Cookie::queue(MadeWithLfeen::COOKIE, (string) $est->id, MadeWithLfeen::DAYS * 24 * 60);
        }

        return $est;
    }

    /** العلامة التجارية للمحيل فقط (لا الاسم القانوني)، وإن لم تكن له علامة فلا يُذكر */
    public static function brand(?Establishment $est, ?string $locale = null): ?string
    {
        if (! $est) {
            return null;
        }
        $en = ($locale ?? app()->getLocale()) === 'en';

        return (trim((string) ($en ? $est->brand_name_en : $est->brand_name)) ?: trim((string) ($en ? $est->brand_name : $est->brand_name_en))) ?: null;
    }

    /** بعد التسجيل: متجر منسوب إلى محيل يظهر في سجله «سجّل ولم يدفع» */
    public static function signed(Establishment $new): ?StoreReferral
    {
        if (! $new->referred_by_establishment_id || $new->referred_by_establishment_id === $new->id) {
            return null;
        }

        return StoreReferral::firstOrCreate(['referred_id' => $new->id], ['referrer_id' => $new->referred_by_establishment_id, 'status' => 'signed']);
    }

    /** دفعة اشتراك مسجّلة (داخل معاملة التسجيل): أول دفعة فعلية للمتجر المُحال تحتسب الإحالة، ودفعة المحيل نفسه تضيف شهوره المستحقة */
    public static function recordPayment(SubscriptionPayment $p): void
    {
        if ($p->method === 'free' || (float) $p->amount <= 0) {
            return;
        }
        $est = Establishment::find($p->establishment_id);
        if ($est && ($ref = self::signed($est))) {
            $ref = StoreReferral::whereKey($ref->id)->lockForUpdate()->first();
            if ($ref->status === 'signed') {
                $reward = $ref->referrer?->referral_reward === 'cash' ? 'cash' : 'month';
                $ref->update([
                    'status' => 'pending', 'reward' => $reward, 'amount' => $reward === 'cash' ? self::cash() : 0, 'months' => $reward === 'month' ? 1 : 0,
                    'subscription_payment_id' => $p->id, 'earned_at' => now(), 'available_at' => now()->addDays((int) config('platform.guarantee_days', 30)),
                ]);
            }
        }
        self::grantDue($p->establishment_id);
    }

    /** استرداد اشتراك المتجر المُحال في مدة الضمان: تُلغى مكافأته التي لم تُضف أو تُصرف */
    public static function cancelFor(Establishment $referred): void
    {
        StoreReferral::where('referred_id', $referred->id)->where('status', 'pending')->update(['status' => 'cancelled', 'cancelled_at' => now()]);
    }

    /**
     * الشهور المستحقة تُضاف إلى اشتراك المحيل: إلى نهاية الفترة المدفوعة إن كان نشطًا، أو إلى التجربة.
     * ومن لا اشتراك نشطًا له تبقى مكافأته مستحقة حتى يدفع. $referrerId = محيل واحد، وإلا الكل (الأمر اليومي).
     */
    public static function grantDue(?int $referrerId = null): int
    {
        $ids = StoreReferral::where('status', 'pending')->where('reward', 'month')->where('available_at', '<=', now())
            ->when($referrerId, fn ($q) => $q->where('referrer_id', $referrerId))->pluck('referrer_id')->unique();
        $done = 0;
        foreach ($ids as $id) {
            $done += DB::transaction(function () use ($id) {
                $sub = Subscription::where('establishment_id', $id)->lockForUpdate()->first();
                $col = match (true) {
                    $sub?->status === 'active' && $sub->ends_at?->isFuture() => 'ends_at',
                    $sub?->status === 'trial' && $sub->trial_ends_at?->isFuture() => 'trial_ends_at',
                    default => null,
                };
                if (! $col) {
                    return 0;
                }
                $rows = StoreReferral::where('referrer_id', $id)->where('status', 'pending')->where('reward', 'month')->where('available_at', '<=', now())->lockForUpdate()->get();
                $until = $sub->{$col}->copy();
                foreach ($rows as $r) {
                    $until = $until->addMonthsNoOverflow(max(1, $r->months));
                    $r->update(['status' => 'granted', 'granted_at' => now(), 'granted_until' => $until->copy()]);
                }
                $sub->update([$col => $until]);

                return $rows->count();
            });
        }

        return $done;
    }

    /** صرف المكافأة النقدية المستحقة بتحويل بنكي */
    public static function pay(StoreReferral $r, string $reference, string $by): bool
    {
        return DB::transaction(function () use ($r, $reference, $by) {
            $r = StoreReferral::whereKey($r->id)->lockForUpdate()->first();
            if ($r->reward !== 'cash' || $r->state() !== 'due') {
                return false;
            }
            $r->update(['status' => 'paid', 'paid_at' => now(), 'paid_reference' => $reference, 'paid_by' => $by]);

            return true;
        });
    }

    /** @return array{signed:int, paid:int, pending:int, months:int, cash:float} أرقام صفحة التاجر */
    public static function stats(Establishment $est): array
    {
        $rows = StoreReferral::where('referrer_id', $est->id)->get();
        $states = $rows->groupBy(fn ($r) => $r->state());

        return [
            'signed' => $rows->count(),
            'paid' => $rows->whereNotIn('status', ['signed', 'cancelled'])->count(),
            'pending' => ($states['pending'] ?? collect())->count() + ($states['due'] ?? collect())->count(),
            'months' => (int) ($states['granted'] ?? collect())->sum('months'),
            'cash' => round((float) ($states['paid'] ?? collect())->sum('amount'), 2),
        ];
    }
}
