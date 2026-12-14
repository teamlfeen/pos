<?php

namespace App\Platform;

use App\Models\Activity;
use App\Models\Establishment;
use App\Models\Plan;
use App\Models\PlanPriceChange;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PriceChangeNotice;
use App\Support\ActivityCatalog;
use Illuminate\Support\Facades\Notification;

/**
 * سعر الاشتراك حسب فئة النشاط (TAS-3164): سعر الباقة الموحد هو الأساس، وللمنصة أن تحدد سعرًا خاصًا لكل فئة نشاط
 * (يُطبّق حسب فئة النشاط الرئيسي للمنشأة)، والنشاط الأول مشمول وكل نشاط فعّال بعده بسعر النشاط الإضافي.
 * المشترك الحالي يُجدَّد بشروطه المحفوظة حتى موعد التغيير المعلن له (NOTICE_DAYS بعد الإشعار، ولا قبل نهاية فترته).
 */
class PlanPricing
{
    public const NOTICE_DAYS = 14;

    /**
     * سعر المدة لفئة وعدد أنشطة.
     *
     * @return array{sector: ?string, special: bool, base: float, activities: int, extra_count: int, extra_unit: float, extra: float, total: float}
     */
    public static function quote(Plan $plan, string $cycle, ?string $sector = null, int $activities = 1): array
    {
        $special = self::sectorPrice($plan, $sector, $cycle);

        return self::build($sector, $special !== null, $special ?? $plan->price($cycle), self::extraUnit($plan, $cycle), $activities);
    }

    /** سعر المنشأة: فئة نشاطها الرئيسي وعدد أنشطتها الفعّالة */
    public static function forEstablishment(Plan $plan, string $cycle, Establishment $est): array
    {
        // التسعير حسب الخدمة (TAS-3498): الاشتراك الذي له خدمات يُسعّر بها لا بالباقة
        if ($keys = Subscription::query()->where('establishment_id', $est->id)->value('services')) {
            return ServicePricing::forEstablishment($est, $cycle, is_array($keys) ? $keys : json_decode($keys, true));
        }
        [$sector, $count] = self::profile($est);

        return self::quote($plan, $cycle, $sector, $count);
    }

    /**
     * ما يُدفع لتجديد الاشتراك أو دفعه: الشروط المحفوظة (السعر الأساسي وسعر النشاط الإضافي) لنفس الباقة والمدة
     * قبل موعد التغيير المعلن، والأقل منها ومن السعر الحالي إن نزل السعر. غير ذلك السعر الحالي.
     */
    public static function forSubscription(Subscription $sub, Plan $plan, string $cycle): array
    {
        if ($sub->services) {
            return ServicePricing::forSubscription($sub, $cycle);
        }
        $est = $sub->establishment ?? Establishment::query()->findOrFail($sub->establishment_id);
        $now = self::forEstablishment($plan, $cycle, $est);
        $terms = $sub->price_terms;
        if (! is_array($terms) || $sub->plan_id !== $plan->id || $sub->cycle !== $cycle || ! $sub->price_change_at?->isFuture()) {
            return $now;
        }
        $old = self::build($now['sector'], (bool) ($terms['special'] ?? false), (float) $terms['base'], (float) ($terms['extra_unit'] ?? 0), $now['activities']);

        return $old['total'] < $now['total'] ? $old + ['kept' => true] : $now;
    }

    /** الشروط التي تُحفظ على الاشتراك بعد الدفع */
    public static function terms(array $q): array
    {
        return ['base' => $q['base'], 'extra_unit' => $q['extra_unit'], 'sector' => $q['sector'], 'special' => $q['special']];
    }

    /** فئة النشاط الرئيسي وعدد الأنشطة الفعّالة */
    public static function profile(Establishment $est): array
    {
        $active = Activity::query()->where(['establishment_id' => $est->id, 'is_active' => true])->orderByDesc('is_primary')->orderBy('id')->get(['kind', 'is_primary']);

        return [ActivityCatalog::sectorOf($active->first()?->kind), max(1, $active->count())];
    }

    /** السعر الخاص لفئة في مدة، أو null (يُطبّق سعر الباقة) */
    public static function sectorPrice(Plan $plan, ?string $sector, string $cycle): ?float
    {
        $v = $sector ? ($plan->sector_prices[$sector][$cycle] ?? null) : null;

        return $v !== null && $v !== '' && (float) $v > 0 ? (float) $v : null;
    }

    public static function extraUnit(Plan $plan, string $cycle): float
    {
        return (float) ($plan->{'extra_activity_'.$cycle} ?? 0);
    }

    /** أسعار كل الفئات للواجهة: {sector: {cycle: [السعر، سعر الشهر، نسبة التوفير]}} لمن له سعر خاص فقط */
    public static function table(Plan $plan): array
    {
        $out = [];
        foreach (array_keys(ActivityCatalog::SECTORS) as $sector) {
            foreach ($plan->cycles() as $c) {
                if (($p = self::sectorPrice($plan, $sector, $c)) !== null) {
                    $monthly = self::sectorPrice($plan, $sector, 'monthly') ?? $plan->price('monthly');
                    $full = $monthly * Plan::CYCLE_MONTHS[$c];
                    $out[$sector][$c] = [$p, round($p / Plan::CYCLE_MONTHS[$c], 2), $full > 0 ? max(0, (int) round(($full - $p) / $full * 100)) : 0];
                }
            }
        }

        return $out;
    }

    /** فئة كل نوع نشاط (لاختيار النوع في التسجيل) */
    public static function kindSectors(): array
    {
        $out = [];
        foreach (ActivityCatalog::SECTORS as $sector => $s) {
            foreach (array_keys($s['kinds']) as $kind) {
                $out[$kind] = $sector;
            }
        }

        return $out;
    }

    /**
     * بعد تغيير أسعار باقة: المشتركون الذين يتغير سعرهم يُشعرون، ويبقى سعرهم حتى نهاية فترتهم الحالية
     * وما لا يقل عن NOTICE_DAYS يومًا من الآن. يُرجع عدد من أُشعروا.
     */
    public static function announce(Plan $plan, PlanPriceChange $change): int
    {
        $n = 0;
        $first = null;
        Subscription::query()->with('establishment')->where('plan_id', $plan->id)->whereNull('services')->whereIn('status', ['active', 'trial', 'pending'])->orderBy('id')
            ->each(function (Subscription $sub) use ($plan, &$n, &$first) {
                // بلا شروط محفوظة = لم يدفع بعد بأي سعر، فيدفع السعر المعروض له عند الدفع
                if (! $sub->establishment || ! is_array($terms = $sub->price_terms) || ! in_array($sub->cycle, $plan->cycles(), true)) {
                    return;
                }
                $new = self::forEstablishment($plan, $sub->cycle, $sub->establishment);
                $old = self::build($new['sector'], (bool) ($terms['special'] ?? false), (float) $terms['base'], (float) ($terms['extra_unit'] ?? 0), $new['activities']);
                if (abs($old['total'] - $new['total']) < 0.005) {
                    return;
                }
                // من لم يدفع بعد (تجربة أو بانتظار الدفع) يدفع السعر الجديد، ويُشعر فقط
                $at = null;
                if ($sub->status === 'active' && $new['total'] > $old['total']) {
                    $at = max($sub->ends_at ?? now(), now()->addDays(self::NOTICE_DAYS));
                    $sub->price_change_at && $sub->price_change_at->isFuture() && $sub->price_change_at > $at && $at = $sub->price_change_at;
                }
                $sub->forceFill(['price_terms' => $terms, 'price_change_at' => $at])->save();
                $first = $at && (! $first || $at < $first) ? $at : $first;
                $owners = User::query()->where('establishment_id', $sub->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
                $owners->isNotEmpty() && rescue(fn () => Notification::send($owners, new PriceChangeNotice($sub, $old['total'], $new['total'], $at)));
                $n++;
            });
        $change->forceFill(['notified' => $n, 'applies_from' => $first?->toDateString()])->save();

        return $n;
    }

    private static function build(?string $sector, bool $special, float $base, float $unit, int $activities): array
    {
        $count = max(0, $activities - 1);

        return [
            'sector' => $sector, 'special' => $special, 'base' => round($base, 2), 'activities' => max(1, $activities),
            'extra_count' => $count, 'extra_unit' => round($unit, 2), 'extra' => round($unit * $count, 2), 'total' => round($base + $unit * $count, 2),
        ];
    }
}
