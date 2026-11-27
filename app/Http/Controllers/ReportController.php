<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Department;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Reports;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Services\SalesAnalytics;
use App\Support\DateRange;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** مركز التقارير: الكتالوج، العرض بالفلاتر، والتصدير (Excel/CSV، PDF، طباعة) */
class ReportController extends Controller
{
    public const GROUPS = [
        'sales' => ['المبيعات', 'M3 3h18v4H3zM5 7v13h14V7M9 11h6'],
        'finance' => ['المالية والأقسام', 'M12 4v16m-6-6l6 6 6-6'],
        'tax' => ['الضريبة', 'M9 14l6-6M9.5 8.5h.01M14.5 13.5h.01M7 3h10l2 2v16l-3-2-2 2-2-2-2 2-2-2-3 2V5z'],
        'stock' => ['المخزون', 'M4 7l8-4 8 4-8 4zM4 7v10l8 4 8-4V7M12 11v10'],
        'purchases' => ['المشتريات', 'M3 3h2l2 12h11l2-8H6'],
        'parties' => ['العملاء والموردين', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1'],
    ];

    /** @var list<class-string<Report>> */
    public const REPORTS = [
        Reports\Sales\SalesSummary::class, Reports\Sales\SalesByProduct::class, Reports\Sales\SalesByProductGroup::class, Reports\Sales\SalesByCategory::class, Reports\Sales\SalesByBrand::class,
        Reports\Sales\SalesByBranch::class, Reports\Sales\SalesByDepartment::class, Reports\Sales\SalesByCashier::class,
        Reports\Sales\SalesByRegister::class, Reports\Sales\SalesByCustomer::class, Reports\Sales\SalesByPriceList::class, Reports\Sales\SalesByPayment::class,
        Reports\Sales\SalesByHour::class, Reports\Sales\SalesByWeekday::class, Reports\Sales\SalesReturns::class, Reports\Sales\DiscountApprovals::class, Reports\Sales\PosVoids::class, Reports\Sales\OnlineOrders::class, Reports\Sales\DriverDeliveries::class,
        Reports\Finance\DepartmentProfit::class, Reports\Finance\Expenses::class, Reports\Finance\AccountsSummary::class, Reports\Finance\CollectorCollections::class, Reports\Finance\ChequesMaturity::class,
        Reports\Tax\VatReturn::class, Reports\Tax\VatInvoices::class,
        Reports\Stock\StockValuation::class, Reports\Stock\StockMovements::class, Reports\Stock\WasteProduction::class, Reports\Stock\TransfersBetweenLocations::class, Reports\Stock\Reorder::class, Reports\Stock\StockPlanning::class,
        Reports\Purchases\PurchasesBySupplier::class, Reports\Purchases\PurchasesByProduct::class, Reports\Purchases\SupplierPerformance::class,
        Reports\Parties\PartyBalances::class, Reports\Parties\ReceivablesAging::class, Reports\Parties\DepositAging::class, Reports\Parties\GiftCards::class,
    ];

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('reports'), 403);

        return view('reports.index', [
            'groups' => collect(self::REPORTS)->groupBy(fn ($c) => $c::group()),
        ]);
    }

    public function show(Request $request, string $key): View
    {
        [$report, $ctx, $rows, $totals] = $this->run($request, $key);
        $user = $request->user();
        $estId = $user->establishment_id;
        $branchIds = $user->branchIds();
        $f = $report->filters();
        $need = fn ($k) => in_array($k, $f, true);

        return view('reports.show', [
            'report' => $report, 'ctx' => $ctx, 'rows' => $rows, 'totals' => $totals,
            'columns' => $report->columns($ctx), 'cards' => $report->cards($ctx, $rows, $totals),
            'options' => [
                'branch' => $need('branch') && $branchIds->count() > 1 ? Branch::whereIn('id', $branchIds)->pluck('name', 'id') : null,
                'department' => $need('department') ? Department::with('branch:id,code')->whereIn('branch_id', $branchIds)->get()->mapWithKeys(fn ($d) => [$d->id => $d->branch->code.' · '.$d->name]) : null,
                'cashier' => $need('cashier') ? User::where('establishment_id', $estId)->orderBy('name')->pluck('name', 'id') : null,
                'register' => $need('register') ? CashRegister::with('branch:id,code')->whereIn('branch_id', $branchIds)->get()->mapWithKeys(fn ($r) => [$r->id => $r->branch->code.' · '.$r->name]) : null,
                'location' => $need('location') ? Location::with('branch:id,code')->whereIn('branch_id', $branchIds)->get()->mapWithKeys(fn ($l) => [$l->id => $l->branch->code.' · '.$l->name]) : null,
                'category' => $need('category') ? Category::where('establishment_id', $estId)->orderBy('name')->pluck('name', 'id') : null,
                'product' => $need('product') ? Product::where('establishment_id', $estId)->orderBy('name')->pluck('name', 'id') : null,
                'supplier' => $need('supplier') ? Party::where('establishment_id', $estId)->where('is_supplier', true)->orderBy('name')->pluck('name', 'id') : null,
                'reason' => $need('reason') ? Reports\Stock\StockMovements::REASONS : null,
                'invoice_type' => $need('invoice_type') ? ['simplified' => 'مبسطة (أفراد)', 'standard' => 'ضريبية (شركات)'] : null,
                'group_by' => $need('group_by') ? SalesAnalytics::GROUPS : null,
                'pricing_view' => $need('pricing_view') ? Reports\Sales\SalesByPriceList::VIEWS : null,
                'view' => $need('stock_view') ? ['product' => 'حسب الصنف', 'location' => 'حسب الموقع'] : null,
                'card_type' => $need('card_type') ? \App\Models\GiftCard::TYPES : null,
                'order_status' => $need('order_status') ? \App\Models\OnlineOrder::STATUSES : null,
                'collector' => $need('collector') ? User::where('establishment_id', $estId)->whereIn('id', \App\Models\CashMovement::where('establishment_id', $estId)->where('category', 'customer_payment')->distinct()->pluck('user_id'))->orderBy('name')->pluck('name', 'id') : null,
                'collection_channel' => $need('collection_channel') ? Reports\Finance\CollectorCollections::CHANNELS : null,
                'collection_view' => $need('collection_view') ? Reports\Finance\CollectorCollections::VIEWS : null,
                'plan_view' => $need('plan_view') ? Reports\Stock\StockPlanning::VIEWS : null,
                'plan_days' => $need('plan_days') ? \App\Services\StockPlanning::DAYS : null,
                'plan_target' => $need('plan_target') ? \App\Services\StockPlanning::TARGETS : null,
                'void_action' => $need('void_action') ? \App\Models\PosVoid::ACTIONS : null,
                'void_view' => $need('void_view') ? Reports\Sales\PosVoids::VIEWS : null,
                'cheque_view' => $need('cheque_view') ? Reports\Finance\ChequesMaturity::VIEWS : null,
                'party_type' => $need('party_type') ? ['customers' => 'مستحق لنا (عملاء)', 'suppliers' => 'مستحق علينا (موردين)'] : null,
            ],
        ]);
    }

    public function export(Request $request, string $key, string $format): Response
    {
        abort_unless(in_array($format, ['csv', 'pdf'], true), 404);
        [$report, $ctx, $rows, $totals] = $this->run($request, $key);
        $columns = $report->columns($ctx);
        $name = $report::key().'-'.implode('_', $ctx->range->dates());

        if ($format === 'csv') {
            // CSV بـ BOM عشان Excel يفتح العربي صح
            return new StreamedResponse(function () use ($columns, $rows, $totals) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, array_column($columns, 0));
                foreach ($rows as $row) {
                    fputcsv($out, array_map(fn ($k) => $row[$k] ?? '', array_keys($columns)));
                }
                if ($totals) {
                    fputcsv($out, array_map(fn ($k) => $k === array_key_first($columns) ? 'الإجمالي' : ($totals[$k] ?? ''), array_keys($columns)));
                }
                fclose($out);
            }, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.$name.'.csv"']);
        }

        $html = view('reports.pdf', [
            'report' => $report, 'ctx' => $ctx, 'rows' => $rows, 'totals' => $totals, 'columns' => $columns,
            'cards' => $report->cards($ctx, $rows, $totals), 'establishment' => $request->user()->establishment,
        ])->render();
        $dir = storage_path('framework/cache/mpdf');
        is_dir($dir) || mkdir($dir, 0775, true);
        $level = error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        try {
            $mpdf = new Mpdf(['mode' => 'utf-8', 'tempDir' => $dir, 'default_font' => 'xbriyaz', 'autoScriptToLang' => true, 'autoLangToFont' => true,
                'directionality' => 'rtl', 'format' => count($columns) > 7 ? 'A4-L' : 'A4', 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 12]);
            $mpdf->SetTitle($report::title());
            $mpdf->SetFooter('{PAGENO} / {nbpg}');
            $mpdf->WriteHTML($html);
            $pdf = $mpdf->Output('', 'S');
        } finally {
            error_reporting($level);
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'.pdf"']);
    }

    /** @return array{0: Report, 1: ReportContext, 2: Collection, 3: ?array} */
    private function run(Request $request, string $key): array
    {
        abort_unless($request->user()->can('reports'), 403);
        $class = collect(self::REPORTS)->first(fn ($c) => $c::key() === $key) ?? abort(404);
        $report = new $class;
        $ctx = new ReportContext($request, $request->user(), DateRange::fromRequest($request));
        $rows = $report->rows($ctx)->values();

        return [$report, $ctx, $rows, $report->totals($ctx, $rows)];
    }
}
