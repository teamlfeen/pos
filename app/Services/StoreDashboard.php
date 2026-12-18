<?php

namespace App\Services;

use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * مؤشرات لوحة المتجر الإلكتروني (TAS-2885) لفترة ومقارنتها بالسابقة.
 * الزيارات والقمع من store_stats، والطلبات والعملاء من online_orders (دون الطلبات التي لم يكتمل دفعها)، والسلات من store_carts، والتقييمات من product_reviews.
 */
class StoreDashboard
{
    public function __construct(private OnlineStore $store) {}

    /** @return array<string, mixed> */
    public function build(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $prevFrom, CarbonImmutable $prevTo): array
    {
        $current = $this->kpis($from, $to);
        $previous = $this->kpis($prevFrom, $prevTo);
        $dims = fn (string $metric, int $limit = 10) => $this->dims($metric, $from, $to, $limit);

        return [
            'current' => $current,
            'previous' => $previous,
            'series' => $this->series($from, $to),
            'funnel' => collect(StoreStats::FUNNEL)->keys()->mapWithKeys(fn ($k) => [$k => $this->sum('funnel_'.$k, $from, $to)])->prepend($current['sessions'], 'session')->all(),
            'sources' => $this->labelled($dims('source'), StoreStats::SOURCES),
            'referrers' => $dims('referrer', 8),
            'devices' => $this->labelled($dims('device'), StoreStats::DEVICES),
            'hours' => collect(range(0, 23))->mapWithKeys(fn ($h) => [$h => 0])->replace($dims('hour', 24)->mapWithKeys(fn ($n, $h) => [(int) $h => $n]))->all(),
            'searches' => $dims('search'),
            'searchesNone' => $dims('search_none'),
            'viewed' => $this->viewed($dims('pview', 10)),
            'sold' => $this->sold($from, $to),
            'carted' => $this->carted($from, $to),
            'cities' => $this->orders($from, $to)->where('status', '!=', 'cancelled')
                ->selectRaw("COALESCE(NULLIF(zone_name, ''), fulfilment) z, COUNT(*) c, SUM(total) t")->groupByRaw("COALESCE(NULLIF(zone_name, ''), fulfilment)")->orderByDesc('c')->limit(10)->get()
                ->map(fn ($r) => ['name' => isset(OnlineOrder::FULFILMENTS[$r->z]) ? __(OnlineOrder::FULFILMENTS[$r->z]) : $r->z, 'count' => (int) $r->c, 'total' => (float) $r->t]),
            'payments' => $this->orders($from, $to)->where('status', '!=', 'cancelled')
                ->selectRaw("COALESCE(payment_method, 'cod') m, COUNT(*) c, SUM(total) t")->groupByRaw("COALESCE(payment_method, 'cod')")->orderByDesc('c')->get()
                ->map(fn ($r) => ['name' => __(self::PAYMENTS[$r->m] ?? $r->m), 'count' => (int) $r->c, 'total' => (float) $r->t]),
            'fulfilment' => $this->orders($from, $to)->where('status', '!=', 'cancelled')
                ->selectRaw('fulfilment f, COUNT(*) c, SUM(delivery_fee) fee')->groupBy('fulfilment')->orderByDesc('c')->get()
                ->map(fn ($r) => ['name' => __(OnlineOrder::FULFILMENTS[$r->f] ?? $r->f), 'count' => (int) $r->c, 'fee' => (float) $r->fee]),
            'reviews' => $this->reviews($from, $to),
        ];
    }

    public const PAYMENTS = ['cod' => 'الدفع عند الاستلام', 'card' => 'البطاقات البنكية', 'tabby' => 'تابي', 'tamara' => 'تمارا', 'mispay' => 'MISpay', 'neo' => 'NEO', 'lfeen_pay' => 'LFEEN Pay', 'applepay' => 'Apple Pay', 'mada' => 'مدى'];

    /** @return array<string, float|int|null> */
    public function kpis(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $orders = $this->orders($from, $to)->selectRaw("COUNT(*) c, SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) x, SUM(CASE WHEN status = 'cancelled' THEN 0 ELSE total END) t")->first();
        $count = (int) $orders->c;
        $valid = $count - (int) $orders->x;
        $revenue = (float) $orders->t;
        $sessions = $this->sum('sessions', $from, $to);

        // العملاء في الفترة: الجديد طلبه الأول في المتجر داخل الفترة، والعائد طلب قبلها، والمكرر له طلبان أو أكثر حتى نهاية الفترة
        $customers = DB::table('online_orders')->where('online_store_id', $this->store->id)->whereNotNull('party_id')
            ->whereNotIn('status', [...OnlineOrder::UNPAID, 'cancelled'])->where('created_at', '<=', $to)
            ->whereIn('party_id', fn ($q) => $q->select('party_id')->from('online_orders')->where('online_store_id', $this->store->id)
                ->whereNotIn('status', [...OnlineOrder::UNPAID, 'cancelled'])->whereBetween('created_at', [$from, $to]))
            ->selectRaw('party_id, MIN(created_at) f, COUNT(*) c')->groupBy('party_id')->get();
        $new = $customers->filter(fn ($r) => CarbonImmutable::parse($r->f)->gte($from))->count();
        $repeat = $customers->filter(fn ($r) => $r->c > 1)->count();
        $ordered = $this->sum('funnel_order', $from, $to);

        $carts = DB::table('store_carts')->where('online_store_id', $this->store->id);
        $abandoned = (clone $carts)->whereBetween('abandoned_at', [$from, $to])->selectRaw('COUNT(*) c, SUM(total) t')->first();
        $recovered = (clone $carts)->whereBetween('recovered_at', [$from, $to])->selectRaw('COUNT(*) c, SUM(recovered_total) t')->first();

        return [
            'visits' => $this->sum('visits', $from, $to),
            'visitors' => $this->sum('visitors', $from, $to),
            'new_visitors' => $this->sum('visitors', $from, $to, 'new'),
            'sessions' => $sessions,
            'conversion' => $sessions ? min(100, $ordered / $sessions * 100) : null,
            'orders' => $valid,
            'all_orders' => $count,
            'revenue' => $revenue,
            'aov' => $valid ? $revenue / $valid : 0,
            'cancel_rate' => $count ? (int) $orders->x / $count * 100 : null,
            'cancelled' => (int) $orders->x,
            'customers' => $customers->count(),
            'new_customers' => $new,
            'returning_customers' => $customers->count() - $new,
            'repeat_rate' => $customers->count() ? $repeat / $customers->count() * 100 : null,
            'customer_value' => $customers->count() ? $revenue / $customers->count() : 0,
            'abandoned' => (int) $abandoned->c,
            'abandoned_value' => (float) $abandoned->t,
            'recovered' => (int) $recovered->c,
            'recovered_value' => (float) $recovered->t,
        ];
    }

    private function orders(CarbonImmutable $from, CarbonImmutable $to)
    {
        return DB::table('online_orders')->where('online_store_id', $this->store->id)->whereNotIn('status', OnlineOrder::UNPAID)->whereBetween('created_at', [$from, $to]);
    }

    private function stats(CarbonImmutable $from, CarbonImmutable $to)
    {
        return DB::table('store_stats')->where('online_store_id', $this->store->id)->whereBetween('day', [$from->toDateString(), $to->toDateString()]);
    }

    private function sum(string $metric, CarbonImmutable $from, CarbonImmutable $to, ?string $dim = null): int
    {
        return (int) $this->stats($from, $to)->where('metric', $metric)->when($dim !== null, fn ($q) => $q->where('dim', $dim))->sum('hits');
    }

    /** @return Collection<string, int> البُعد ← العدد، الأكثر أولًا */
    private function dims(string $metric, CarbonImmutable $from, CarbonImmutable $to, int $limit): Collection
    {
        return $this->stats($from, $to)->where('metric', $metric)->selectRaw('dim, SUM(hits) n')->groupBy('dim')
            ->orderByDesc('n')->orderBy('dim')->limit($limit)->pluck('n', 'dim')->map(fn ($n) => (int) $n);
    }

    private function labelled(Collection $rows, array $labels): Collection
    {
        return collect($labels)->map(fn ($label, $k) => ['name' => __($label), 'count' => (int) ($rows[$k] ?? 0)])->sortByDesc('count');
    }

    /**
     * الزيارات والطلبات والإيراد لكل يوم (أو أسبوع أو شهر في الفترات الطويلة).
     *
     * @return list<array{label: string, from: string, to: string, visits: int, sessions: int, orders: int, revenue: float}>
     */
    private function series(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $visits = $this->stats($from, $to)->whereIn('metric', ['visits', 'sessions'])->selectRaw('day, metric, SUM(hits) n')->groupBy('day', 'metric')->get()
            ->groupBy(fn ($r) => substr((string) $r->day, 0, 10));
        $orders = $this->orders($from, $to)->where('status', '!=', 'cancelled')->selectRaw('DATE(created_at) d, COUNT(*) c, SUM(total) t')->groupByRaw('DATE(created_at)')->get()->keyBy(fn ($r) => substr((string) $r->d, 0, 10));
        $days = (int) $from->startOfDay()->diffInDays($to->startOfDay()) + 1;
        $group = $days > 180 ? 'month' : ($days > 62 ? 'week' : 'day');
        $out = [];
        for ($d = $from->startOfDay(); $d->lte($to); $d = $d->addDay()) {
            $start = match ($group) { 'month' => $d->startOfMonth(), 'week' => SalesAnalytics::weekStart($d), default => $d };
            $k = $start->toDateString();
            $out[$k] ??= ['label' => match ($group) { 'month' => $start->format('Y-m'), default => $start->format('m/d') }, 'from' => max($k, $from->toDateString()), 'to' => $k, 'visits' => 0, 'sessions' => 0, 'orders' => 0, 'revenue' => 0.0];
            $day = $d->toDateString();
            $out[$k]['to'] = $day;
            $v = $visits[$day] ?? collect();
            $out[$k]['visits'] += (int) ($v->firstWhere('metric', 'visits')->n ?? 0);
            $out[$k]['sessions'] += (int) ($v->firstWhere('metric', 'sessions')->n ?? 0);
            $out[$k]['orders'] += (int) ($orders[$day]->c ?? 0);
            $out[$k]['revenue'] += (float) ($orders[$day]->t ?? 0);
        }

        return array_values($out);
    }

    private function viewed(Collection $rows): Collection
    {
        $names = Product::where('establishment_id', $this->store->establishment_id)->whereIn('public_id', $rows->keys())->pluck('name', 'public_id');

        return $rows->filter(fn ($n, $id) => isset($names[$id]))->map(fn ($n, $id) => ['name' => $names[$id], 'count' => $n])->values();
    }

    private function sold(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('online_order_items')->join('online_orders', 'online_orders.id', '=', 'online_order_items.online_order_id')
            ->where('online_orders.online_store_id', $this->store->id)->whereNotIn('online_orders.status', [...OnlineOrder::UNPAID, 'cancelled'])
            ->whereBetween('online_orders.created_at', [$from, $to])
            ->selectRaw('online_order_items.name n, SUM(online_order_items.quantity) q, SUM(online_order_items.line_total) t')
            ->groupBy('online_order_items.name')->orderByDesc('t')->limit(10)->get()
            ->map(fn ($r) => ['name' => $r->n, 'qty' => (float) $r->q, 'total' => (float) $r->t]);
    }

    /** الأكثر إضافة إلى السلة دون شراء: بنود السلات التي تُركت في الفترة ولم تتحول إلى طلب */
    private function carted(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $tally = [];
        DB::table('store_carts')->where('online_store_id', $this->store->id)->whereNull('online_order_id')->whereBetween('abandoned_at', [$from, $to])
            ->orderBy('id')->limit(5000)->pluck('items')->each(function ($json) use (&$tally) {
                foreach ((array) json_decode((string) $json, true) as $item) {
                    if ($id = (int) ($item['product_id'] ?? 0)) {
                        $tally[$id] ??= ['carts' => 0, 'qty' => 0.0];
                        $tally[$id]['carts']++;
                        $tally[$id]['qty'] += (float) ($item['quantity'] ?? 0);
                    }
                }
            });
        $top = collect($tally)->sortByDesc('carts')->take(10);
        $names = Product::where('establishment_id', $this->store->establishment_id)->whereIn('id', $top->keys())->pluck('name', 'id');

        return $top->filter(fn ($r, $id) => isset($names[$id]))->map(fn ($r, $id) => ['name' => $names[$id]] + $r)->values();
    }

    /** @return array{count: int, avg: ?float, stars: array<int, int>} */
    private function reviews(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $stars = DB::table('product_reviews')->where('online_store_id', $this->store->id)->where('status', 'published')->whereBetween('created_at', [$from, $to])
            ->selectRaw('rating, COUNT(*) c')->groupBy('rating')->pluck('c', 'rating')->map(fn ($c) => (int) $c);
        $count = $stars->sum();

        return [
            'count' => $count,
            'avg' => $count ? $stars->map(fn ($c, $r) => $c * $r)->sum() / $count : null,
            'stars' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($r) => [$r => (int) ($stars[$r] ?? 0)])->all(),
        ];
    }
}
