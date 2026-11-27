<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Invoice;
use App\Models\InvoiceRequest;
use App\Models\Party;
use App\Models\RegisterSession;
use App\Services\SalesAnalytics;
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

        $presets = ['today' => 'اليوم', 'yesterday' => 'أمس', 'week' => 'هذا الأسبوع', '7d' => 'آخر 7 أيام', '30d' => 'آخر 30 يوم', 'month' => 'هذا الشهر'];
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
        $days = $from->diffInDays($to) + 1;
        [$prevFrom, $prevTo] = [$from->subDays((int) ceil($days)), $from->subSecond()];

        $invoices = fn ($a, $b) => Invoice::where('invoices.establishment_id', $est->id)->whereIn('invoices.branch_id', $branchIds)
            ->where('invoices.status', 'issued')->whereBetween('invoices.issued_at', [$a, $b]);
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
        $current = $kpi($from, $to);
        $previous = $kpi($prevFrom, $prevTo);

        // تكلفة البضاعة المباعة → مجمل الربح
        $cogs = (float) DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.establishment_id', $est->id)->whereIn('invoices.branch_id', $branchIds)->where('invoices.status', 'issued')
            ->whereBetween('invoices.issued_at', [$from, $to])
            ->selectRaw("SUM(CASE WHEN invoices.kind = 'sale' THEN 1 ELSE -1 END * invoice_items.quantity * invoice_items.unit_cost) c")->value('c');
        $netExVat = $current['net'] - $current['vat'];

        // الرسم له فلتر خاص: الفترة + التجميع + المؤشر
        $chartPresets = ['week' => 'هذا الأسبوع', 'month' => 'هذا الشهر', 'last_month' => 'الشهر الماضي', 'quarter' => 'آخر 3 أشهر', 'year' => 'هذه السنة', 'custom' => 'مخصص'];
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

        $movements = CashMovement::where('establishment_id', $est->id)->whereIn('branch_id', $branchIds)->whereBetween('created_at', [$from, $to]);
        $byMethod = (clone $movements)->selectRaw('method, direction, SUM(amount) t')->groupBy('method', 'direction')->get();

        return view('dashboard', [
            'filters' => ['range' => $preset, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'branch_id' => $request->query('branch_id')],
            'presets' => $presets,
            'branches' => Branch::where('establishment_id', $est->id)->whereIn('id', $user->branchIds())->get(),
            'current' => $current,
            'previous' => $previous,
            'grossProfit' => $netExVat - $cogs,
            'margin' => $netExVat > 0 ? ($netExVat - $cogs) / $netExVat * 100 : null,
            'chart' => $chart,
            'chartFilters' => ['range' => $cRange, 'from' => $cFrom->toDateString(), 'to' => $cTo->toDateString(), 'group' => $cGroup, 'metric' => $cMetric],
            'chartPresets' => $chartPresets,
            'methods' => collect(CashMovement::METHODS)->map(fn ($label, $m) => [
                'label' => $label,
                'in' => (float) $byMethod->where('method', $m)->where('direction', 'in')->sum('t'),
                'out' => (float) $byMethod->where('method', $m)->where('direction', 'out')->sum('t'),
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
            'lowStock' => DB::table('stock_levels')->join('locations', 'locations.id', '=', 'stock_levels.location_id')
                ->join('products', 'products.id', '=', 'stock_levels.product_id')
                ->whereIn('locations.branch_id', $branchIds)->where('products.type', 'stock')
                ->whereColumn('stock_levels.quantity', '<=', 'stock_levels.reorder_level')
                ->select('products.name as product', 'locations.name as location', 'stock_levels.quantity', 'stock_levels.reorder_level')
                ->orderBy('stock_levels.quantity')->limit(6)->get(),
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
