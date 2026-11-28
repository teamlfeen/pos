<?php

namespace App\Reports\Finance;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** أرباح وخسائر كل قسم: مبيعات قبل الضريبة − التكلفة + دخل آخر − مصروفات */
class DepartmentProfit extends Report
{
    public static function key(): string { return 'department-profit'; }

    public static function title(): string { return __('دخل ومصروفات الأقسام (أرباح وخسائر)'); }

    public static function group(): string { return 'finance'; }

    public static function description(): string { return __('لكل قسم: صافي المبيعات، التكلفة، مجمل الربح، الدخل الآخر، المصروفات، وصافي الربح.'); }

    public function filters(): array { return ['range', 'branch']; }

    public function columns(ReportContext $ctx): array
    {
        return ['name' => [__('القسم'), 'text'], 'branch' => [__('الفرع'), 'text'], 'sales' => [__('المبيعات قبل الضريبة'), 'money'], 'cogs' => [__('تكلفة المبيعات'), 'money'],
            'gross' => [__('مجمل الربح'), 'money'], 'income' => [__('دخل آخر'), 'money'], 'expenses' => [__('المصروفات'), 'money'], 'net' => [__('صافي الربح'), 'money'], 'margin' => [__('هامش الصافي'), 'percent']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $s = ReportContext::sign();
        $sales = $ctx->invoices(DB::table('invoices'))->groupBy('invoices.department_id')
            ->selectRaw("invoices.department_id d, SUM($s * (invoices.total - invoices.vat)) v")->pluck('v', 'd');
        $cogs = $ctx->invoices(DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id'))->groupBy('invoices.department_id')
            ->selectRaw("invoices.department_id d, SUM($s * invoice_items.quantity * invoice_items.unit_cost) v")->pluck('v', 'd');
        $cash = DB::table('cash_movements')->where('establishment_id', $ctx->estId)->whereIn('branch_id', $ctx->branchIds)
            ->whereBetween('created_at', $ctx->range->between())->whereIn('category', ['income', 'expense'])
            ->groupBy('department_id', 'category')->selectRaw("department_id d, category c, SUM(CASE WHEN (category = 'expense' AND direction = 'out') OR (category = 'income' AND direction = 'in') THEN amount ELSE -amount END) v")->get();

        $depts = DB::table('departments')->join('branches', 'branches.id', '=', 'departments.branch_id')
            ->whereIn('departments.branch_id', $ctx->branchIds)->orderBy('branches.id')->orderBy('departments.name')
            ->get(['departments.id', 'departments.name', 'branches.name as branch'])
            ->push((object) ['id' => null, 'name' => __('بدون قسم'), 'branch' => '—']);

        return $depts->map(function ($d) use ($sales, $cogs, $cash) {
            $k = $d->id ?? '';
            $sale = round((float) ($sales[$k] ?? 0), 2);
            $cost = round((float) ($cogs[$k] ?? 0), 2);
            $in = (float) $cash->where('d', $d->id)->where('c', 'income')->sum('v');
            $out = (float) $cash->where('d', $d->id)->where('c', 'expense')->sum('v');
            $net = round($sale - $cost + $in - $out, 2);

            return ['name' => $d->name, 'branch' => $d->branch, 'sales' => $sale, 'cogs' => $cost, 'gross' => round($sale - $cost, 2),
                'income' => $in, 'expenses' => $out, 'net' => $net, 'margin' => self::margin($net, $sale + $in)];
        })->filter(fn ($r) => $r['name'] !== __('بدون قسم') || $r['sales'] || $r['income'] || $r['expenses'])->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        $t = parent::totals($ctx, $rows);
        if ($t) {
            $t['margin'] = self::margin($t['net'], $t['sales'] + $t['income']);
        }

        return $t;
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return $t ? [
            [__('المبيعات قبل الضريبة'), $t['sales'], 'money', null],
            [__('مجمل الربح'), $t['gross'], 'money', 'good'],
            [__('المصروفات'), $t['expenses'], 'money', 'bad'],
            [__('صافي الربح'), $t['net'], 'money', $t['net'] >= 0 ? 'good' : 'bad'],
        ] : [];
    }
}
