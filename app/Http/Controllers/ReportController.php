<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Department;
use App\Models\GiftCard;
use App\Models\Location;
use App\Models\OnlineOrder;
use App\Models\Party;
use App\Models\PosVoid;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Platform\PosControls;
use App\Reports;
use App\Reports\Custom\CustomReport;
use App\Reports\Report;
use App\Reports\ReportContext;
use App\Services\SalesAnalytics;
use App\Services\StockPlanning;
use App\Support\Addons;
use App\Support\DateRange;
use App\Support\InvoicePdf;
use App\Support\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response;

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
        'courier' => ['الشحن والتوصيل', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z'],
    ];

    /** @var list<class-string<Report>> */
    public const REPORTS = [
        Reports\Sales\SalesSummary::class, Reports\Sales\SalesByProduct::class, Reports\Sales\SalesByProductGroup::class, Reports\Sales\SalesByCategory::class, Reports\Sales\SalesByBrand::class,
        Reports\Sales\SalesByBranch::class, Reports\Sales\SalesByDepartment::class, Reports\Sales\SalesByCashier::class,
        Reports\Sales\SalesByRegister::class, Reports\Sales\SalesByCustomer::class, Reports\Sales\SalesByPriceList::class, Reports\Sales\SalesByPayment::class,
        Reports\Sales\SalesByHour::class, Reports\Sales\SalesByWeekday::class, Reports\Sales\SalesByService::class, Reports\Sales\SalesByTable::class, Reports\Sales\SalesReturns::class, Reports\Sales\DiscountApprovals::class, Reports\Sales\PosVoids::class, Reports\Sales\OnlineOrders::class, Reports\Sales\SalesByDigital::class, Reports\Sales\DriverDeliveries::class, Reports\Sales\UnsignedReceipts::class, Reports\Sales\RentalUtilization::class, Reports\Sales\RentalOverdue::class, Reports\Sales\RentalRevenue::class,
        Reports\Finance\ItemProfitability::class, Reports\Finance\DepartmentProfit::class, Reports\Finance\Expenses::class, Reports\Finance\AccountsSummary::class, Reports\Finance\CollectorCollections::class, Reports\Finance\ChequesMaturity::class,
        Reports\Tax\VatReturn::class, Reports\Tax\VatInvoices::class,
        Reports\Stock\StockValuation::class, Reports\Stock\StockMovements::class, Reports\Stock\WasteProduction::class, Reports\Stock\FreeIssues::class, Reports\Stock\TransfersBetweenLocations::class, Reports\Stock\Reorder::class, Reports\Stock\StockPlanning::class, Reports\Stock\SalesForecast::class, Reports\Stock\MaterialUsage::class, Reports\Stock\Recalls::class,
        Reports\Purchases\PurchasesBySupplier::class, Reports\Purchases\PurchasesByProduct::class, Reports\Purchases\SupplierPerformance::class,
        Reports\Parties\PartyBalances::class, Reports\Parties\ReceivablesAging::class, Reports\Parties\DepositAging::class, Reports\Parties\GiftCards::class,
        Reports\Courier\CourierShipments::class, Reports\Courier\CourierDrivers::class, Reports\Courier\CourierFailures::class, Reports\Courier\CourierLockers::class, Reports\Courier\CourierMerchants::class,
    ];

    /** الصلاحية الفرعية للتقرير من مجلده: Sales وStock وPurchases وParties، وFinance وTax معًا */
    public static function permission(string $class): string
    {
        $folder = explode('\\', $class)[2] ?? '';

        return match ($folder) {
            'Sales' => 'reports-sales', 'Stock' => 'reports-stock', 'Purchases' => 'reports-purchases', 'Parties' => 'reports-parties', default => 'reports-finance'
        };
    }

    /** تقارير الكاشير والصندوق: لا تظهر لمنشأة لا تبيع من نقطة البيع (TAS-3922) */
    public const POS_REPORTS = [Reports\Sales\SalesByCashier::class, Reports\Sales\SalesByRegister::class, Reports\Sales\PosVoids::class, Reports\Stock\FreeIssues::class];

    /** تقرير إضافة معطّلة، أو تقرير نقطة بيع لمنشأة بلا محل، لا يظهر ولا يُفتح */
    private static function addonOn(string $class, User $user): bool
    {
        return (! $class::addon() || Addons::on($user->establishment, $class::addon()))
            && (! in_array($class, self::POS_REPORTS, true) || PosControls::sellsPos($user->establishment));
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('reports'), 403);

        return view('reports.index', [
            'groups' => collect(self::REPORTS)->filter(fn ($c) => $request->user()->can(self::permission($c)) && self::addonOn($c, $request->user()))->groupBy(fn ($c) => $c::group()),
        ] + CustomReportController::indexData($request->user()));
    }

    public function show(Request $request, string $key): View
    {
        return $this->display($request, $this->find($request, $key));
    }

    /** عرض أي تقرير (أساسي أو مخصص) بفلاتره */
    public function display(Request $request, Report $report): View
    {
        [$report, $ctx, $rows, $totals] = $this->run($request, $report);
        $user = $request->user();
        $estId = $user->establishment_id;
        $branchIds = $user->branchIds();
        $f = $report->filters();
        // فلترا الكاشير والصندوق لمن يبيع من نقطة البيع فقط
        $f = PosControls::sellsPos($user->establishment) ? $f : array_diff($f, ['cashier', 'register']);
        $need = fn ($k) => in_array($k, $f, true);

        return view('reports.show', [
            'report' => $report, 'ctx' => $ctx, 'rows' => $rows, 'totals' => $totals,
            'columns' => $report->columns($ctx), 'cards' => $report->cards($ctx, $rows, $totals),
            'chart' => $report instanceof CustomReport ? $report->chart($rows) : null,
            'options' => [
                'branch' => $need('branch') && $branchIds->count() > 1 ? Branch::whereIn('id', $branchIds)->pluck('name', 'id') : null,
                'department' => $need('department') ? Department::with('branch:id,public_id,code')->whereIn('branch_id', $branchIds)->get()->mapWithKeys(fn ($d) => [$d->id => $d->branch->code.' · '.$d->name]) : null,
                'cashier' => $need('cashier') ? User::where('establishment_id', $estId)->orderBy('name')->pluck('name', 'id') : null,
                'register' => $need('register') ? CashRegister::with('branch:id,public_id,code')->whereIn('branch_id', $branchIds)->get()->mapWithKeys(fn ($r) => [$r->id => $r->branch->code.' · '.$r->name]) : null,
                'location' => $need('location') ? Location::with('branch:id,public_id,code')->whereIn('branch_id', $branchIds)->get()->mapWithKeys(fn ($l) => [$l->id => $l->branch->code.' · '.$l->name]) : null,
                'category' => $need('category') ? Category::where('establishment_id', $estId)->orderBy('name')->pluck('name', 'id') : null,
                'product' => $need('product') ? Product::where('establishment_id', $estId)->orderBy('name')->pluck('name', 'id') : null,
                'supplier' => $need('supplier') ? Party::where('establishment_id', $estId)->where('is_supplier', true)->orderBy('name')->pluck('name', 'id') : null,
                'reason' => $need('reason') ? Reports\Stock\StockMovements::REASONS : null,
                'invoice_type' => $need('invoice_type') ? ['simplified' => __('مبسطة (أفراد)'), 'standard' => __('ضريبية (شركات)')] : null,
                'group_by' => $need('group_by') ? SalesAnalytics::GROUPS : null,
                'pricing_view' => $need('pricing_view') ? Reports\Sales\SalesByPriceList::VIEWS : null,
                'view' => $need('stock_view') ? ['product' => __('حسب الصنف'), 'location' => __('حسب الموقع')] : null,
                'card_type' => $need('card_type') ? GiftCard::TYPES : null,
                'order_status' => $need('order_status') ? Arr::except(OnlineOrder::STATUSES, OnlineOrder::UNPAID) : null,
                'collector' => $need('collector') ? User::where('establishment_id', $estId)->whereIn('id', CashMovement::where('establishment_id', $estId)->where('category', 'customer_payment')->distinct()->pluck('user_id'))->orderBy('name')->pluck('name', 'id') : null,
                'collection_channel' => $need('collection_channel') ? Reports\Finance\CollectorCollections::CHANNELS : null,
                'collection_view' => $need('collection_view') ? Reports\Finance\CollectorCollections::VIEWS : null,
                'plan_view' => $need('plan_view') ? Reports\Stock\StockPlanning::VIEWS : null,
                'plan_days' => $need('plan_days') ? StockPlanning::DAYS : null,
                'plan_target' => $need('plan_target') ? StockPlanning::TARGETS : null,
                'void_action' => $need('void_action') ? PosVoid::ACTIONS : null,
                'void_view' => $need('void_view') ? Reports\Sales\PosVoids::VIEWS : null,
                'free_view' => $need('free_view') ? Reports\Stock\FreeIssues::VIEWS : null,
                'forecast_view' => $need('forecast_view') ? Reports\Stock\SalesForecast::VIEWS : null,
                'forecast_days' => $need('forecast_days') ? Reports\Stock\SalesForecast::DAYS : null,
                'forecast_weeks' => $need('forecast_weeks') ? Reports\Stock\SalesForecast::WEEKS : null,
                'alloc_basis' => $need('alloc_basis') ? Reports\Finance\ItemProfitability::BASES : null,
                'cheque_view' => $need('cheque_view') ? Reports\Finance\ChequesMaturity::VIEWS : null,
                'recall_status' => $need('recall_status') ? Reports\Stock\Recalls::STATUSES : null,
                'party_type' => $need('party_type') ? ['customers' => __('مستحق لنا (عملاء)'), 'suppliers' => __('مستحق علينا (موردين)')] : null,
            ],
        ]);
    }

    public function export(Request $request, string $key, string $format): Response
    {
        return $this->download($request, $this->find($request, $key), $format);
    }

    /** رؤوس الأعمدة والأسطر وسطر الإجمالي لملف Excel/CSV */
    public static function table(Report $report, ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        $columns = $report->columns($ctx);
        $lines = collect($rows)->map(fn ($row) => array_map(fn ($k) => $row[$k] ?? '', array_keys($columns)));
        if ($totals) {
            $lines->push(array_map(fn ($k) => $k === array_key_first($columns) ? __('الإجمالي') : ($totals[$k] ?? ''), array_keys($columns)));
        }

        return [array_map(fn ($c) => __($c[0]), array_values($columns)), $lines];
    }

    public function download(Request $request, Report $report, string $format): Response
    {
        abort_unless(in_array($format, ['xlsx', 'csv', 'pdf'], true), 404);
        [$report, $ctx, $rows, $totals] = $this->run($request, $report);
        $columns = $report->columns($ctx);
        $name = ($report instanceof CustomReport ? 'report-'.$report->definition->public_id : $report::key()).'-'.implode('_', $ctx->range->dates());

        if ($format !== 'pdf') {
            [$headers, $lines] = self::table($report, $ctx, $rows, $totals);

            return Spreadsheet::download($name, $headers, $lines, $format, mb_substr($report->name(), 0, 31));
        }

        $html = view('reports.pdf', [
            'report' => $report, 'ctx' => $ctx, 'rows' => $rows, 'totals' => $totals, 'columns' => $columns,
            'cards' => $report->cards($ctx, $rows, $totals), 'establishment' => $request->user()->establishment,
        ])->render();
        $dir = storage_path('framework/cache/mpdf');
        is_dir($dir) || mkdir($dir, 0775, true);
        $level = error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        try {
            $mpdf = new Mpdf(['tempDir' => $dir, 'format' => count($columns) > 7 ? 'A4-L' : 'A4', 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 12] + InvoicePdf::config());
            $mpdf->SetTitle($report->name());
            $mpdf->SetFooter('{PAGENO} / {nbpg}');
            $mpdf->WriteHTML($html);
            $pdf = $mpdf->Output('', 'S');
        } finally {
            error_reporting($level);
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'.pdf"']);
    }

    /** تقرير أساسي بمفتاحه بعد فحص الصلاحية والإضافة */
    private function find(Request $request, string $key): Report
    {
        abort_unless($request->user()->can('reports'), 403);
        $class = collect(self::REPORTS)->first(fn ($c) => $c::key() === $key) ?? abort(404);
        abort_unless($request->user()->can(self::permission($class)), 403, __('هذا التقرير يحتاج صلاحية «:p».', ['p' => __(Role::CHILDREN['reports'][self::permission($class)])]));
        abort_unless(self::addonOn($class, $request->user()), 404);

        return new $class;
    }

    /** @return array{0: Report, 1: ReportContext, 2: Collection, 3: ?array} */
    private function run(Request $request, Report $report): array
    {
        $ctx = new ReportContext($request, $request->user(), DateRange::fromRequest($request));
        $rows = $report->rows($ctx)->values();

        return [$report, $ctx, $rows, $report->totals($ctx, $rows)];
    }
}
