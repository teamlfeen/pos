<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Invoice;
use App\Models\InvoiceRequest;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\RegisterSession;
use App\Models\SalesTarget;
use App\Services\SalesAnalytics;
use App\Services\StockPlanning;
use App\Services\StoreDashboard;
use App\Support\Addons;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** لوحة المعلومات: مؤشرات الفترة + اتجاه المبيعات + الفروع والأصناف والكاشير + تنبيهات */
class DashboardController extends Controller
{
    public function __invoke(Request $request, SalesAnalytics $analytics): View
    {
        $user = $request->user();
        $est = $user->establishment;
        $branchIds = $user->branchIds();
        if ($request->filled('branch_id') && $branchIds->contains((int) $request->query('branch_id'))) {
            $branchIds = collect([(int) $request->query('branch_id')]);
        }

        $presets = ['today' => __('اليوم'), 'yesterday' => __('أمس'), 'week' => __('هذا الأسبوع'), '7d' => __('آخر 7 أيام'), '30d' => __('آخر 30 يوم'), 'month' => __('هذا الشهر')];
        $preset = $request->query('range', $request->filled('from') ? 'custom' : 'today');
        $now = CarbonImmutable::now();
        [$from, $to] = match ($preset) {
            'yesterday' => [$now->subDay()->startOfDay(), $now->subDay()->endOfDay()],
            '7d' => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
            '30d' => [$now->subDays(29)->startOfDay(), $now->endOfDay()],
            'week' => [SalesAnalytics::weekStart($now), $now->endOfDay()],
            'month' => [$now->startOfMonth(), $now->endOfDay()],
            'custom' => [CarbonImmutable::parse($request->query('from', $now->toDateString()))->startOfDay(), CarbonImmutable::parse($request->query('to', $now->toDateString()))->endOfDay()],
            default => [$now->startOfDay(), $now->endOfDay()],
        };
        // الفترة السابقة بنفس الطول للمقارنة
        $days = (int) round($from->startOfDay()->diffInDays($to->startOfDay())) + 1;
        [$prevFrom, $prevTo] = [$from->subDays($days), $from->subSecond()];

        // لوحة المتجر الإلكتروني (TAS-2885): ‎?store=<public_id>‎ بالفترة نفسها، والمبدّل بين الفروع والمتاجر أعلى الصفحة
        $stores = Addons::on($est, 'online_store') && $user->can('sell')
            ? OnlineStore::where('establishment_id', $est->id)->orderBy('id')->get(['id', 'public_id', 'establishment_id', 'name', 'slug']) : collect();
        if (is_string($request->query('store')) && ($store = $stores->firstWhere('public_id', $request->query('store')))) {
            return view('dashboard.store', (new StoreDashboard($store))->build($from, $to, $prevFrom, $prevTo) + [
                'store' => $store,
                'stores' => $stores,
                'filters' => ['range' => $preset, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
                'prevRange' => [$prevFrom->toDateString(), $prevTo->toDateString()],
            ]);
        }

        $invoices = fn ($a, $b) => Invoice::where('invoices.establishment_id', $est->id)->whereIn('invoices.branch_id', $branchIds)
            ->where('invoices.status', 'issued')->whereIn('invoices.kind', Invoice::SALES_KINDS)->whereBetween('invoices.issued_at', [$a, $b]);
        $kpi = function ($a, $b) use ($invoices) {
            $rows = $invoices($a, $b)->selectRaw('kind, COUNT(*) c, SUM(total) t, SUM(vat) v, SUM(subtotal) s')->groupBy('kind')->get()->keyBy('kind');
            $sales = (float) ($rows['sale']->t ?? 0);
            $returns = (float) ($rows['credit_note']->t ?? 0);
            $count = (int) ($rows['sale']->c ?? 0);

            return [
                'net' => $sales - $returns,
                'sales' => $sales,
                'returns' => $returns,
                'count' => $count,
                'avg' => $count ? $sales / $count : 0,
                'vat' => (float) ($rows['sale']->v ?? 0) - (float) ($rows['credit_note']->v ?? 0),
            ];
        };
        // تكلفة البضاعة المباعة → مجمل الربح، والمصروفات والدخل الآخر → صافي الربح (كل المبالغ قبل الضريبة)
        $profit = function ($a, $b, array $k) use ($est, $branchIds) {
            $cogs = (float) DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                ->whereIn('invoices.kind', Invoice::SALES_KINDS)->where('invoices.establishment_id', $est->id)->whereIn('invoices.branch_id', $branchIds)->where('invoices.status', 'issued')
                ->whereBetween('invoices.issued_at', [$a, $b])
                ->selectRaw("SUM(CASE WHEN invoices.kind = 'sale' THEN 1 ELSE -1 END * invoice_items.quantity * invoice_items.unit_cost) c")->value('c');
            $cash = CashMovement::where('establishment_id', $est->id)->whereIn('branch_id', $branchIds)->whereBetween('created_at', [$a, $b])
                ->whereIn('category', ['expense', 'income'])
                ->selectRaw("category, SUM(CASE WHEN (category = 'expense' AND direction = 'out') OR (category = 'income' AND direction = 'in') THEN amount ELSE -amount END) v")
                ->groupBy('category')->pluck('v', 'category');
            $netExVat = $k['net'] - $k['vat'];
            $gross = $netExVat - $cogs;
            $expenses = (float) ($cash['expense'] ?? 0);
            $income = (float) ($cash['income'] ?? 0);

            return $k + [
                'net_ex_vat' => $netExVat,
                'gross' => $gross,
                'margin' => $netExVat > 0 ? $gross / $netExVat * 100 : null,
                'expenses' => $expenses,
                'income' => $income,
                'net_profit' => $gross + $income - $expenses,
            ];
        };
        $current = $profit($from, $to, $kpi($from, $to));
        $previous = $profit($prevFrom, $prevTo, $kpi($prevFrom, $prevTo));

        // هدف الشهر الحالي: مجموع أهداف الفروع المختارة مقابل صافي مبيعات الشهر حتى الآن
        $month = $now->format('Y-m');
        $targetRows = SalesTarget::where('establishment_id', $est->id)->where('month', $month)->whereIn('branch_id', $branchIds)->pluck('amount', 'branch_id');
        $target = null;
        if ($targetRows->isNotEmpty()) {
            $achieved = $kpi($now->startOfMonth(), $now->endOfDay())['net'];
            $amount = (float) $targetRows->sum();
            $daysInMonth = $now->daysInMonth;
            $daysLeft = $daysInMonth - $now->day + 1;
            $expected = $amount * $now->day / $daysInMonth;
            $target = [
                'month' => $month,
                'amount' => $amount,
                'achieved' => $achieved,
                'percent' => $amount > 0 ? $achieved / $amount * 100 : 0,
                'expected_percent' => $now->day / $daysInMonth * 100,
                'pace' => $expected > 0 ? $achieved / $expected * 100 : 0,
                'remaining' => max(0, $amount - $achieved),
                'per_day' => max(0, $amount - $achieved) / max(1, $daysLeft),
                'days_left' => $daysLeft,
            ];
        }

        // قيمة المخزون الحالية بالتكلفة وبسعر البيع في مواقع الفروع المختارة
        $stock = DB::table('stock_levels')->join('locations', 'locations.id', '=', 'stock_levels.location_id')
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->whereIn('locations.branch_id', $branchIds)->where('products.type', 'stock')->whereNull('products.deleted_at')
            ->where('stock_levels.quantity', '>', 0)
            ->selectRaw('SUM(stock_levels.quantity * products.cost) cost, SUM(stock_levels.quantity * products.price) retail, COUNT(DISTINCT stock_levels.product_id) items, SUM(stock_levels.quantity) qty')
            ->first();

        // الرسم له فلتر خاص: الفترة + التجميع + المؤشر
        $chartPresets = ['week' => __('هذا الأسبوع'), 'month' => __('هذا الشهر'), 'last_month' => __('الشهر الماضي'), 'quarter' => __('آخر 3 أشهر'), 'year' => __('هذه السنة'), 'custom' => __('مخصص')];
        $cRange = array_key_exists($request->query('c_range'), $chartPresets) ? $request->query('c_range') : 'month';
        $customDate = fn ($k, $fallback) => rescue(fn () => CarbonImmutable::parse($request->query($k, $fallback)), CarbonImmutable::parse($fallback), false);
        [$cFrom, $cTo] = match ($cRange) {
            'week' => [SalesAnalytics::weekStart($now), $now],
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            'quarter' => [$now->subMonthsNoOverflow(2)->startOfMonth(), $now],
            'year' => [$now->startOfYear(), $now],
            'custom' => [$customDate('c_from', $now->startOfMonth()->toDateString()), $customDate('c_to', $now->toDateString())],
            default => [$now->startOfMonth(), $now],
        };
        if ($cFrom->gt($cTo)) {
            [$cFrom, $cTo] = [$cTo, $cFrom];
        }
        $cFrom = max($cFrom, $cTo->subYears(3)); // سقف معقول للرسم
        $cDays = $cFrom->startOfDay()->diffInDays($cTo->startOfDay()) + 1;
        $cGroup = array_key_exists($request->query('c_group'), SalesAnalytics::GROUPS) ? $request->query('c_group') : ($cDays > 120 ? 'month' : ($cDays > 45 ? 'week' : 'day'));
        if ($cGroup === 'day' && $cDays > 400) {
            $cGroup = 'week';
        }
        $cMetric = array_key_exists($request->query('c_metric'), SalesAnalytics::METRICS) ? $request->query('c_metric') : 'net';
        $chart = $analytics->series($est->id, $branchIds, $cFrom, $cTo, $cGroup);

        $byMethod = fn ($a, $b) => CashMovement::where('establishment_id', $est->id)->whereIn('branch_id', $branchIds)->whereBetween('created_at', [$a, $b])
            ->selectRaw('method, direction, SUM(amount) t, COUNT(*) c')->groupBy('method', 'direction')->get();
        [$methodsNow, $methodsPrev] = [$byMethod($from, $to), $byMethod($prevFrom, $prevTo)];

        // صحة المخزون (نفس حسابات تقرير تخطيط المخزون: بيع آخر 30 يوم)
        $plan = StockPlanning::plan($est->id, DB::table('locations')->whereIn('branch_id', $branchIds)->pluck('id'));
        $runout = $plan->filter(fn ($r) => $r->velocity > 0 && $r->suggested > 0 && ($r->stock <= 0 || $r->cover < 7));
        $dead = $plan->filter(fn ($r) => $r->stock > 0 && $r->used <= 0);
        $stockHealth = [
            'runout' => $runout->count(),
            'out' => $runout->filter(fn ($r) => $r->stock <= 0)->count(),
            'below' => $plan->filter(fn ($r) => $r->reorder_level > 0 && $r->stock <= $r->reorder_level)->count(),
            'dead' => $dead->count(),
            'dead_value' => round($dead->sum(fn ($r) => $r->stock * (float) $r->cost), 2),
            'buy_cost' => round($plan->sum(fn ($r) => $r->suggested * (float) $r->cost), 2),
            'soon' => $runout->sortBy(fn ($r) => $r->stock <= 0 ? -1 : $r->cover)->take(5)->values(),
        ];

        // قائمة «ابدأ هنا» (TAS-2976): للمالك حتى يكتمل الإعداد أو يخفيها
        $flow = $user->isOwner() ? \App\Platform\Onboarding::for($est) : null;
        $steps = $flow?->steps();

        return view('dashboard', [
            'stores' => $stores,
            'onboarding' => $flow && $flow->visible($steps) ? ['steps' => $steps, 'progress' => $flow->progress($steps), 'next' => $flow->next(null, $steps)] : null,
            'stockHealth' => $stockHealth,
            'filters' => ['range' => $preset, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'branch_id' => $request->query('branch_id')],
            'presets' => $presets,
            'branches' => Branch::where('establishment_id', $est->id)->whereIn('id', $user->branchIds())->get(),
            'current' => $current,
            'previous' => $previous,
            'prevRange' => [$prevFrom->toDateString(), $prevTo->toDateString()],
            'target' => $target,
            'targetMonth' => $month,
            'targetsByBranch' => $targetRows,
            'stock' => ['cost' => (float) ($stock->cost ?? 0), 'retail' => (float) ($stock->retail ?? 0), 'items' => (int) ($stock->items ?? 0), 'qty' => (float) ($stock->qty ?? 0)],
            'chart' => $chart,
            'chartFilters' => ['range' => $cRange, 'from' => $cFrom->toDateString(), 'to' => $cTo->toDateString(), 'group' => $cGroup, 'metric' => $cMetric],
            'chartPresets' => $chartPresets,
            'methods' => collect(CashMovement::METHODS)->map(fn ($label, $m) => [
                'label' => $label,
                'in' => (float) $methodsNow->where('method', $m)->where('direction', 'in')->sum('t'),
                'count' => (int) $methodsNow->where('method', $m)->where('direction', 'in')->sum('c'),
                'out' => (float) $methodsNow->where('method', $m)->where('direction', 'out')->sum('t'),
                'prev_in' => (float) $methodsPrev->where('method', $m)->where('direction', 'in')->sum('t'),
            ]),
            'byBranch' => $invoices($from, $to)->join('branches', 'branches.id', '=', 'invoices.branch_id')
                ->selectRaw("branches.name n, SUM(CASE WHEN kind = 'sale' THEN total ELSE -total END) t, SUM(CASE WHEN kind = 'sale' THEN 1 ELSE 0 END) c")
                ->groupBy('branches.name')->orderByDesc('t')->get(),
            'byCashier' => $invoices($from, $to)->join('users', 'users.id', '=', 'invoices.user_id')->where('kind', 'sale')
                ->selectRaw('users.name n, SUM(total) t, COUNT(*) c')->groupBy('users.name')->orderByDesc('t')->limit(6)->get(),
            'topProducts' => DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                ->where('invoices.establishment_id', $est->id)->whereIn('invoices.branch_id', $branchIds)->where('invoices.status', 'issued')
                ->where('invoices.kind', 'sale')->whereBetween('invoices.issued_at', [$from, $to])
                ->selectRaw('invoice_items.name n, SUM(invoice_items.quantity * invoice_items.unit_factor) q, SUM(invoice_items.line_total) t')
                ->groupBy('invoice_items.name')->orderByDesc('t')->limit(6)->get(),
            'openSessions' => RegisterSession::with('cashRegister.branch', 'opener')->whereNull('closed_at')
                ->whereHas('cashRegister', fn ($q) => $q->whereIn('branch_id', $branchIds))->get(),
            'pendingRequests' => InvoiceRequest::whereIn('branch_id', $branchIds)->where('status', 'pending')->count(),
            'receivables' => (float) Party::where('establishment_id', $est->id)->where('balance', '>', 0)->sum('balance'),
            'payables' => (float) -Party::where('establishment_id', $est->id)->where('balance', '<', 0)->sum('balance'),
            'recent' => CashMovement::with(['cashRegister', 'financialAccount', 'terminal'])
                ->where('establishment_id', $est->id)->whereIn('branch_id', $branchIds)->latest()->limit(8)->get(),
        ]);
    }
}
