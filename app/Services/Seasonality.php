<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Support\HijriSeasons;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * موسمية المبيعات لكل صنف: صافي المبيعات الشهرية (البيع − المرتجع من حركات المخزون + السجل المستورد)،
 * ومؤشر كل شهر من السنة = متوسط مبيعاته ÷ المتوسط الشهري العام (1 = طبيعي).
 * منه: أشهر الذروة والركود، متى تطلب (شهر قبل الذروة)، ومتى تخفّض، وتوقع الأشهر الثلاثة القادمة.
 * يحتاج 12 شهرًا كاملة على الأقل؛ أقل من ذلك = متوسط بسيط بدون موسمية.
 * المتغيرات تُجمع على الصنف الأب.
 */
class Seasonality
{
    public const MONTHS = [1 => 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    /** حدود مستوى الشهر حسب المؤشر */
    public const PEAK = 1.3;

    public const HIGH = 1.1;

    public const LOW = 0.8;

    public const DEAD = 0.5;

    public const LEVELS = ['peak' => 'ذروة', 'high' => 'مرتفع', 'normal' => 'طبيعي', 'low' => 'منخفض', 'dead' => 'ركود'];

    /** الإجراء المقترح هذا الشهر (بالترتيب حسب الأولوية) */
    public const ACTIONS = [
        'prepare' => 'اطلب الآن استعدادًا للذروة',
        'peak' => 'موسم ذروة — زد المخزون',
        'reduce' => 'خفّض الطلب — يقترب الركود',
        'slow' => 'موسم ركود — اطلب أقل',
        'normal' => 'طلب طبيعي',
    ];

    public const HISTORY_MONTHS = 36;

    /** الصنف مرتبط بموسم هجري إذا زاد بيعه في أشهر الموسم بهذه النسبة فأكثر */
    public const HIJRI_LIFT = 1.3;

    /**
     * صافي الكمية المباعة شهريًا: [product_id (الأب) => ['YYYY-MM' => كمية]]
     *
     * @param  array<int>|null  $productIds  أصناف أب (مع متغيراتها)
     */
    public function series(int $estId, Collection $locationIds, ?array $productIds = null, ?CarbonImmutable $now = null, int $months = self::HISTORY_MONTHS): array
    {
        $tz = config('app.display_timezone');
        $now ??= CarbonImmutable::now($tz);
        $start = $now->setTimezone($tz)->startOfMonth()->subMonthsNoOverflow($months);
        $minutes = $start->utcOffset();
        $ym = DB::getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', m.created_at, '".($minutes >= 0 ? '+' : '').$minutes." minutes')"
            : "DATE_FORMAT(DATE_ADD(m.created_at, INTERVAL {$minutes} MINUTE), '%Y-%m')";
        $scope = fn ($q) => $q->where('p.establishment_id', $estId)
            ->when($productIds !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('p.id', $productIds)->orWhereIn('p.parent_id', $productIds)));

        $out = [];
        $add = function ($rows) use (&$out) {
            foreach ($rows as $r) {
                $out[(int) $r->pid][$r->ym] = round(($out[(int) $r->pid][$r->ym] ?? 0) + (float) $r->q, 3);
            }
        };
        $add(DB::table('stock_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')->tap($scope)
            ->whereIn('m.location_id', $locationIds)->whereIn('m.reason', ['sale', 'sale_return'])->where('m.created_at', '>=', $start->tz(config('app.timezone')))
            ->groupByRaw('COALESCE(p.parent_id, p.id), '.$ym)->selectRaw("COALESCE(p.parent_id, p.id) as pid, {$ym} as ym, -SUM(m.quantity) as q")->get());
        $add(DB::table('sales_history as h')->join('products as p', 'p.id', '=', 'h.product_id')->tap($scope)
            ->where(fn ($q) => $q->whereIn('h.location_id', $locationIds)->orWhereNull('h.location_id'))->where('h.month', '>=', $start->format('Y-m'))
            ->groupByRaw('COALESCE(p.parent_id, p.id), h.month')->selectRaw('COALESCE(p.parent_id, p.id) as pid, h.month as ym, SUM(h.quantity) as q')->get());

        return $out;
    }

    /**
     * ملف موسمية صنف من سلسلته الشهرية. الشهر الحالي (غير المكتمل) لا يدخل في المؤشر.
     *
     * @return array{status: string, span: int, index: array<int, float>|null, levels: array<int, string>|null, avg: array<int, float>|null,
     *   peaks: int[], lows: int[], order_months: int[], monthly: float, forecast: array<string, float>, this_month: float,
     *   last12: array<string, float>, yoy: float|null, action: string, action_note: string|null}
     */
    public function profile(array $series, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now(config('app.display_timezone'));
        $cur = $now->startOfMonth();
        $sold = array_filter($series, fn ($q, $ym) => $q > 0 && $ym < $cur->format('Y-m'), ARRAY_FILTER_USE_BOTH);
        $base = ['status' => 'none', 'span' => 0, 'index' => null, 'levels' => null, 'avg' => null, 'peaks' => [], 'lows' => [], 'order_months' => [],
            'monthly' => 0.0, 'forecast' => [], 'this_month' => (float) ($series[$cur->format('Y-m')] ?? 0), 'last12' => [], 'yoy' => null, 'action' => 'normal', 'action_note' => null, 'hijri' => []];
        for ($i = 12; $i >= 1; $i--) {
            $ym = $cur->subMonthsNoOverflow($i)->format('Y-m');
            $base['last12'][$ym] = (float) ($series[$ym] ?? 0);
        }
        if (! $sold) {
            return $base;
        }
        // من أول شهر فيه بيع حتى آخر شهر مكتمل (الأشهر بدون بيع = صفر)
        $months = [];
        for ($d = CarbonImmutable::createFromFormat('!Y-m', min(array_keys($sold)), $now->getTimezone()); $d < $cur; $d = $d->addMonthNoOverflow()) {
            $months[$d->format('Y-m')] = (float) ($series[$d->format('Y-m')] ?? 0);
        }
        $span = count($months);
        $recent = array_slice($months, -3, 3, true);
        $p = ['span' => $span] + $base;

        if ($span < 12) {
            $p['status'] = 'short';
            $p['monthly'] = round(array_sum($recent) / max(1, count($recent)), 2);
            foreach ([0, 1, 2] as $k) {
                $p['forecast'][$cur->addMonthsNoOverflow($k)->format('Y-m')] = $p['monthly'];
            }

            return $p;
        }

        $byMonth = [];
        foreach ($months as $ym => $q) {
            $byMonth[(int) substr($ym, 5, 2)][] = $q;
        }
        $avg = [];
        foreach (range(1, 12) as $m) {
            $avg[$m] = array_sum($byMonth[$m]) / count($byMonth[$m]);
        }
        $overall = array_sum($avg) / 12;
        if ($overall <= 0) {
            return $base;
        }
        $index = array_map(fn ($a) => round($a / $overall, 2), $avg);
        $levels = array_map(fn ($i) => match (true) {
            $i >= self::PEAK => 'peak', $i >= self::HIGH => 'high', $i <= self::DEAD => 'dead', $i <= self::LOW => 'low', default => 'normal',
        }, $index);
        $peaks = array_keys(array_filter($levels, fn ($l) => $l === 'peak'));
        $lows = array_keys(array_filter($levels, fn ($l) => in_array($l, ['low', 'dead'], true)));
        $prev = fn (int $m) => $m === 1 ? 12 : $m - 1;
        $next = fn (int $m, int $k = 1) => ($m - 1 + $k) % 12 + 1;
        // شهر الطلب = الشهر الذي يسبق بداية كل موجة ذروة
        $orderMonths = array_values(array_unique(array_map($prev, array_filter($peaks, fn ($m) => $levels[$prev($m)] !== 'peak'))));

        // المستوى الحالي بعد إزالة الموسمية (آخر 3 أشهر ÷ مؤشراتها)، والتوقع = المستوى × مؤشر الشهر
        $idxSum = array_sum(array_map(fn ($ym) => $index[(int) substr($ym, 5, 2)], array_keys($recent)));
        $level = $idxSum > 0 ? array_sum($recent) / $idxSum : $overall;
        foreach ([0, 1, 2] as $k) {
            $d = $cur->addMonthsNoOverflow($k);
            $p['forecast'][$d->format('Y-m')] = round($level * $index[(int) $d->format('n')], 1);
        }
        $lastYear = array_sum(array_map(fn ($ym) => (float) ($series[CarbonImmutable::createFromFormat('!Y-m', $ym)->subYear()->format('Y-m')] ?? 0), array_keys($recent)));
        $p['yoy'] = $span >= 15 && $lastYear > 0 ? round((array_sum($recent) - $lastYear) / $lastYear * 100, 1) : null;

        $c = (int) $cur->format('n');
        $p['hijri'] = $this->hijriLinks($months, $now);
        [$p['action'], $p['action_note']] = $this->hijriAction($p['hijri'], $now) ?? match (true) {
            $levels[$c] === 'peak' => ['peak', $levels[$next($c)] === 'peak' ? __('الذروة مستمرة حتى :month', ['month' => __(self::MONTHS[$this->runEnd($levels, $c)])]) : __('الذروة مستمرة هذا الشهر فقط')],
            $levels[$next($c)] === 'peak' => ['prepare', __('تبدأ الذروة في :month', ['month' => __(self::MONTHS[$next($c)])])],
            $levels[$next($c, 2)] === 'peak' => ['prepare', __('تبدأ الذروة في :month', ['month' => __(self::MONTHS[$next($c, 2)])])],
            in_array($levels[$next($c)], ['low', 'dead'], true) && ! in_array($levels[$c], ['low', 'dead'], true) => ['reduce', __('ينخفض الطلب من :month', ['month' => __(self::MONTHS[$next($c)])])],
            in_array($levels[$c], ['low', 'dead'], true) => ['slow', __('الطلب أقل من المعتاد بنسبة :pct%', ['pct' => round((1 - $index[$c]) * 100)])],
            default => ['normal', null],
        };

        return ['status' => 'ok', 'index' => $index, 'levels' => $levels, 'avg' => array_map(fn ($a) => round($a, 1), $avg), 'peaks' => $peaks, 'lows' => $lows,
            'order_months' => $orderMonths, 'monthly' => round($overall, 2)] + $p;
    }

    /**
     * المواسم الهجرية المرتبطة بالصنف: متوسط بيع الأشهر التي يقع أغلبها في الموسم ÷ متوسط الأشهر الخالية منه.
     * يلزم موسمان على الأقل في البيانات. @return array<string, array{lift: float, start: string, end: string, order_by: string}>
     */
    private function hijriLinks(array $months, CarbonImmutable $now): array
    {
        $out = [];
        foreach (array_keys(HijriSeasons::EVENTS) as $event) {
            [$in, $outside] = [[], []];
            foreach ($months as $ym => $q) {
                $share = HijriSeasons::share($event, $ym);
                if ($share >= 0.4) {
                    $in[] = $q;
                } elseif ($share == 0) {
                    $outside[] = $q;
                }
            }
            $base = $outside ? array_sum($outside) / count($outside) : 0;
            if (count($in) < 2 || count($outside) < 6 || $base <= 0) {
                continue;
            }
            $lift = round(array_sum($in) / count($in) / $base, 2);
            $next = HijriSeasons::next($event, $now);
            if ($lift >= self::HIJRI_LIFT && $next) {
                $out[$event] = ['lift' => $lift, 'start' => $next[0]->toDateString(), 'end' => $next[1]->toDateString(), 'order_by' => $next[0]->subDays(30)->toDateString()];
            }
        }

        return $out;
    }

    /** الإجراء حسب الموسم الهجري المرتبط (له الأولوية لأن أشهره الميلادية تتغير كل سنة) */
    private function hijriAction(array $links, CarbonImmutable $now): ?array
    {
        $today = $now->toDateString();
        foreach ($links as $event => $l) {
            $name = __(HijriSeasons::EVENTS[$event]);
            if ($today >= $l['start'] && $today <= $l['end']) {
                return ['peak', __('موسم :name جارٍ حتى :date', ['name' => $name, 'date' => self::day($l['end'])])];
            }
            if ($now->diffInDays(CarbonImmutable::parse($l['start'], $now->getTimezone()), false) <= 75) {
                return ['prepare', $today < $l['order_by'] ? __('يبدأ موسم :name نحو :date — اطلب قبل :order_by', ['name' => $name, 'date' => self::day($l['start']), 'order_by' => self::day($l['order_by'])]) : __('يبدأ موسم :name نحو :date — اطلب الآن', ['name' => $name, 'date' => self::day($l['start'])])];
            }
        }

        return null;
    }

    /** تاريخ مختصر: «18 فبراير» */
    public static function day(string $date): string
    {
        $d = CarbonImmutable::parse($date);

        return $d->day.' '.__(self::MONTHS[$d->month]);
    }

    /** آخر شهر في موجة الذروة التي تحتوي $m */
    private function runEnd(array $levels, int $m): int
    {
        for ($k = 0; $k < 11 && $levels[$m % 12 + 1] === 'peak'; $k++) {
            $m = $m % 12 + 1;
        }

        return $m;
    }

    /**
     * معامل الموسم لاقتراح الطلب: متوسط المؤشر في فترة التغطية القادمة ÷ متوسطه في فترة القياس الماضية.
     * مثلًا قبل الذروة يكبر الاقتراح، وقبل الركود يصغر. بدون موسمية مؤكدة = 1.
     */
    public function factor(array $profile, int $pastDays, int $futureDays, ?CarbonImmutable $now = null): float
    {
        if ($profile['status'] !== 'ok') {
            return 1.0;
        }
        $now ??= CarbonImmutable::now(config('app.display_timezone'));
        $mean = function (CarbonImmutable $from, int $days) use ($profile) {
            $s = 0;
            for ($i = 0; $i < $days; $i++) {
                $s += $profile['index'][(int) $from->addDays($i)->format('n')];
            }

            return $s / max(1, $days);
        };
        $past = $mean($now->subDays($pastDays), $pastDays);
        $ratio = $past > 0 ? $mean($now, $futureDays) / $past : 1.0;
        // الموسم الهجري المرتبط يحل محل المؤشر الميلادي (لأن أشهره تتحرك)
        foreach ($profile['hijri'] ?? [] as $event => $l) {
            $lift = $l['lift'] - 1;
            $ratio = (1 + $lift * HijriSeasons::windowShare($event, $now, $futureDays)) / (1 + $lift * HijriSeasons::windowShare($event, $now->subDays($pastDays), $pastDays));
        }

        return round(min(2.5, max(0.4, $ratio)), 2);
    }

    /** معاملات الموسم لكل الأصناف دفعة واحدة: [product_id (الأب) => معامل ≠ 1] */
    public function factors(int $estId, Collection $locationIds, int $pastDays, int $futureDays): array
    {
        $out = [];
        foreach ($this->series($estId, $locationIds) as $pid => $s) {
            $f = $this->factor($this->profile($s), $pastDays, $futureDays);
            if (abs($f - 1) >= 0.05) {
                $out[$pid] = $f;
            }
        }

        return $out;
    }

    /**
     * صفوف الأصناف (الأب) التي لها مبيعات، مع ملفها والمخزون الحالي — مرتبة حسب أولوية الإجراء ثم حجم البيع.
     */
    public function products(int $estId, Collection $locationIds, ?int $categoryId = null, ?string $search = null): Collection
    {
        $series = $this->series($estId, $locationIds);
        if (! $series) {
            return collect();
        }
        $stock = DB::table('stock_levels as s')->join('products as p', 'p.id', '=', 's.product_id')->whereIn('s.location_id', $locationIds)
            ->whereIn(DB::raw('COALESCE(p.parent_id, p.id)'), array_keys($series))
            ->groupByRaw('COALESCE(p.parent_id, p.id)')->selectRaw('COALESCE(p.parent_id, p.id) as pid, SUM(s.quantity) as q')->pluck('q', 'pid');
        $order = array_flip(array_keys(self::ACTIONS));

        return Product::where('establishment_id', $estId)->whereNull('parent_id')->whereIn('id', array_keys($series))
            ->when($categoryId, fn ($q, $v) => $q->whereIn('category_id', Category::subtree((int) $v)))
            ->when($search, fn ($q, $s) => $q->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('sku', 'like', "%{$s}%")))
            ->get(['id', 'public_id', 'name', 'sku', 'unit', 'category_id'])
            ->map(function (Product $p) use ($series, $stock) {
                $p->season = $this->profile($series[$p->id]);
                $p->stock_qty = (float) ($stock[$p->id] ?? 0);
                $p->cover_months = $p->season['monthly'] > 0 ? round(max(0, $p->stock_qty) / max(0.01, array_values($p->season['forecast'])[0] ?? $p->season['monthly']), 1) : null;

                return $p;
            })
            ->sortBy(fn ($p) => sprintf('%d-%012.2f', $order[$p->season['action']], 1e9 - array_sum($p->season['last12'])))->values();
    }

    /** تقويم المواسم: لكل شهر الأصناف في ذروتها (الأعلى مؤشرًا أولًا) والأصناف في ركودها */
    public static function calendar(Collection $rows): array
    {
        $ok = $rows->filter(fn ($p) => $p->season['status'] === 'ok');
        $cal = [];
        foreach (self::MONTHS as $m => $name) {
            $cal[$m] = [
                'name' => $name,
                'peak' => $ok->filter(fn ($p) => $p->season['levels'][$m] === 'peak')->sortByDesc(fn ($p) => $p->season['index'][$m])->values(),
                'order' => $ok->filter(fn ($p) => in_array($m, $p->season['order_months'], true))->values(),
                'low' => $ok->filter(fn ($p) => in_array($p->season['levels'][$m], ['low', 'dead'], true))->values(),
            ];
        }

        return $cal;
    }
}
