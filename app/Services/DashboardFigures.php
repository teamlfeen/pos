<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\Invoice;
use App\Support\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** مؤشرات لوحة المعلومات لفروع منشأة في فترة، مشتركة بين لوحة الويب وتطبيق التاجر (TAS-3384) فتتطابق أرقامهما */
class DashboardFigures
{
    public const PRESETS = ['today' => 'اليوم', 'yesterday' => 'أمس', 'week' => 'هذا الأسبوع', '7d' => 'آخر 7 أيام', '30d' => 'آخر 30 يوم', 'month' => 'هذا الشهر'];

    /** $hour = بداية اليوم التجاري (BusinessDay): الفترات أيام تجارية تُزاح قبل الاستعلام */
    public function __construct(private int $establishmentId, private Collection $branchIds, private int $hour = 0) {}

    private function w($a, $b): array
    {
        return BusinessDay::window($a, $b, $this->hour);
    }

    /** الفترة المختارة والفترة السابقة بنفس الطول للمقارنة: [preset, from, to, prevFrom, prevTo] */
    public static function period(?string $preset, ?string $from = null, ?string $to = null, int $hour = 0): array
    {
        $preset ??= filled($from) ? 'custom' : 'today';
        $now = BusinessDay::now($hour);
        [$a, $b] = match ($preset) {
            'yesterday' => [$now->subDay()->startOfDay(), $now->subDay()->endOfDay()],
            '7d' => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
            '30d' => [$now->subDays(29)->startOfDay(), $now->endOfDay()],
            'week' => [SalesAnalytics::weekStart($now), $now->endOfDay()],
            'month' => [$now->startOfMonth(), $now->endOfDay()],
            'custom' => [CarbonImmutable::parse($from ?? $now->toDateString())->startOfDay(), CarbonImmutable::parse($to ?? $now->toDateString())->endOfDay()],
            default => [$now->startOfDay(), $now->endOfDay()],
        };
        $days = (int) round($a->startOfDay()->diffInDays($b->startOfDay())) + 1;

        return [$preset, $a, $b, $a->subDays($days), $a->subSecond()];
    }

    /** فواتير المبيعات والمرتجعات الصادرة في الفترة */
    public function invoices($a, $b): Builder
    {
        return Invoice::where('invoices.establishment_id', $this->establishmentId)->whereIn('invoices.branch_id', $this->branchIds)
            ->where('invoices.status', 'issued')->whereIn('invoices.kind', Invoice::SALES_KINDS)->whereBetween('invoices.issued_at', $this->w($a, $b));
    }

    /** صافي المبيعات والعدد والمتوسط والضريبة */
    public function kpi($a, $b): array
    {
        $rows = $this->invoices($a, $b)->selectRaw('kind, COUNT(*) c, SUM(total) t, SUM(vat) v, SUM(subtotal) s')->groupBy('kind')->get()->keyBy('kind');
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
    }

    /** المؤشرات مع تكلفة البضاعة المباعة ← مجمل الربح، والمصروفات والدخل الآخر ← صافي الربح (كل المبالغ قبل الضريبة) */
    public function figures($a, $b): array
    {
        $k = $this->kpi($a, $b);
        $cogs = (float) DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->whereIn('invoices.kind', Invoice::SALES_KINDS)->where('invoices.establishment_id', $this->establishmentId)->whereIn('invoices.branch_id', $this->branchIds)->where('invoices.status', 'issued')
            ->whereBetween('invoices.issued_at', $this->w($a, $b))
            ->selectRaw("SUM(CASE WHEN invoices.kind = 'sale' THEN 1 ELSE -1 END * invoice_items.quantity * invoice_items.unit_cost) c")->value('c');
        $cash = CashMovement::where('establishment_id', $this->establishmentId)->whereIn('branch_id', $this->branchIds)->whereBetween('created_at', $this->w($a, $b))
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
    }

    /** التحصيل والصرف حسب طريقة الدفع */
    public function byMethod($a, $b): Collection
    {
        $method = CashMovement::reportMethodSql('cash_movements.method', 'fa.system_key'); // الدفع الإلكتروني طريقة مستقلة (BUG-5123)

        return CashMovement::leftJoin('financial_accounts as fa', 'fa.id', '=', 'cash_movements.financial_account_id')
            ->where('cash_movements.establishment_id', $this->establishmentId)->whereIn('cash_movements.branch_id', $this->branchIds)->whereBetween('cash_movements.created_at', $this->w($a, $b))
            ->selectRaw("{$method} as method, cash_movements.direction, SUM(cash_movements.amount) t, COUNT(*) c")->groupByRaw("{$method}, cash_movements.direction")->get();
    }

    /** قيمة المخزون الحالية بالتكلفة وبسعر البيع في مواقع الفروع */
    public function stock(): array
    {
        $s = DB::table('stock_levels')->join('locations', 'locations.id', '=', 'stock_levels.location_id')
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->whereIn('locations.branch_id', $this->branchIds)->where('products.type', 'stock')->whereNull('products.deleted_at')
            ->where('stock_levels.quantity', '>', 0)
            ->selectRaw('SUM(stock_levels.quantity * products.cost) cost, SUM(stock_levels.quantity * products.price) retail, COUNT(DISTINCT stock_levels.product_id) items, SUM(stock_levels.quantity) qty')
            ->first();

        return ['cost' => (float) ($s->cost ?? 0), 'retail' => (float) ($s->retail ?? 0), 'items' => (int) ($s->items ?? 0), 'qty' => (float) ($s->qty ?? 0)];
    }

    /** أعلى الأصناف مبيعًا */
    public function topProducts($a, $b, int $limit = 6): Collection
    {
        return DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.establishment_id', $this->establishmentId)->whereIn('invoices.branch_id', $this->branchIds)->where('invoices.status', 'issued')
            ->where('invoices.kind', 'sale')->whereBetween('invoices.issued_at', $this->w($a, $b))
            ->selectRaw('invoice_items.name n, SUM(invoice_items.quantity * invoice_items.unit_factor) q, SUM(invoice_items.line_total) t')
            ->groupBy('invoice_items.name')->orderByDesc('t')->limit($limit)->get();
    }

    /** المبيعات حسب الفرع */
    public function byBranch($a, $b): Collection
    {
        return $this->invoices($a, $b)->join('branches', 'branches.id', '=', 'invoices.branch_id')
            ->selectRaw("branches.name n, SUM(CASE WHEN kind = 'sale' THEN total ELSE -total END) t, SUM(CASE WHEN kind = 'sale' THEN 1 ELSE 0 END) c")
            ->groupBy('branches.name')->orderByDesc('t')->get();
    }
}
