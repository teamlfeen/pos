<?php

namespace App\Reports\Finance;

use App\Models\CashMovement;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Expenses extends Report
{
    public static function key(): string { return 'expenses'; }

    public static function title(): string { return 'المصروفات والدخل الآخر'; }

    public static function group(): string { return 'finance'; }

    public static function description(): string { return 'المصروفات اليدوية حسب النوع والقسم (إيجار، رواتب، كهرباء…) والدخل الآخر.'; }

    public function filters(): array { return ['range', 'branch', 'department']; }

    public function columns(ReportContext $ctx): array
    {
        return ['kind' => ['البند', 'text'], 'type' => ['النوع', 'text'], 'department' => ['القسم', 'text'], 'count' => ['الحركات', 'int'],
            'amount' => ['المبلغ', 'money'], 'share' => ['من البند', 'percent']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $types = CashMovement::EXPENSE_TYPES + CashMovement::INCOME_TYPES;
        $rows = DB::table('cash_movements')->leftJoin('departments', 'departments.id', '=', 'cash_movements.department_id')
            ->where('cash_movements.establishment_id', $ctx->estId)->whereIn('cash_movements.branch_id', $ctx->branchIds)
            ->whereBetween('cash_movements.created_at', $ctx->range->between())->whereIn('category', ['expense', 'income'])
            ->when($ctx->int('department'), fn ($q, $v) => $q->where('cash_movements.department_id', $v))
            ->groupBy('category', 'expense_type', 'cash_movements.department_id')
            ->selectRaw("category, expense_type, MAX(departments.name) dept, COUNT(*) c, SUM(CASE WHEN (category = 'expense' AND direction = 'out') OR (category = 'income' AND direction = 'in') THEN cash_movements.amount ELSE -cash_movements.amount END) a")->get();
        $byKind = $rows->groupBy('category')->map->sum('a');

        return $rows->map(fn ($r) => [
            'kind' => $r->category === 'expense' ? 'مصروف' : 'دخل آخر', 'type' => $types[$r->expense_type] ?? 'غير مصنّف',
            'department' => $r->dept ?? 'بدون قسم', 'count' => (int) $r->c, 'amount' => (float) ($r->category === 'expense' ? -$r->a : $r->a),
            'share' => round((float) $r->a / max(0.01, (float) $byKind[$r->category]) * 100, 1),
        ])->sortBy([['kind', 'asc'], ['amount', 'asc']])->values();
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $exp = -$rows->where('kind', 'مصروف')->sum('amount');
        $inc = $rows->where('kind', 'دخل آخر')->sum('amount');
        $top = $rows->where('kind', 'مصروف')->groupBy('type')->map->sum('amount')->sort()->keys()->first();

        return [['المصروفات', $exp, 'money', 'bad'], ['الدخل الآخر', $inc, 'money', 'good'], ['الصافي', $inc - $exp, 'money', null], ['أكبر بند مصروف', $top ?? '—', 'text', null]];
    }
}
