<?php

namespace App\Reports\Stock;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** الإضافات المجانية من الخامات (TAS-3965): ما صُرف بلا سعر (ظرف سكر، ثلج زيادة) وتكلفته، لكل موظف وفرع وخامة */
class FreeIssues extends Report
{
    public const VIEWS = ['details' => 'كل الإضافات', 'cashier' => 'حسب الموظف', 'branch' => 'حسب الفرع', 'product' => 'حسب الخامة'];

    public static function key(): string { return 'free-items'; }

    public static function title(): string { return __('الإضافات المجانية'); }

    public static function group(): string { return 'stock'; }

    public static function description(): string { return __('الخامات التي أُعطيت للعميل بلا سعر من نقطة البيع، مثل ظرف سكر أو ثلج زيادة: الكمية والتكلفة لكل موظف وفرع وخامة، والفاتورة التي صُرفت عليها.'); }

    public function filters(): array { return ['range', 'branch', 'cashier', 'product', 'free_view']; }

    private function view(ReportContext $ctx): string
    {
        return $ctx->str('free_view', array_keys(self::VIEWS), 'details');
    }

    public function columns(ReportContext $ctx): array
    {
        $sum = ['count' => [__('عدد المرات'), 'int'], 'cost' => [__('التكلفة'), 'money']];

        return match ($this->view($ctx)) {
            'cashier' => ['cashier' => [__('الموظف'), 'text'], 'invoices' => [__('الفواتير'), 'int']] + $sum,
            'branch' => ['branch' => [__('الفرع'), 'text'], 'invoices' => [__('الفواتير'), 'int']] + $sum,
            'product' => ['product' => [__('الخامة'), 'text'], 'quantity' => [__('الكمية'), 'qty'], 'unit' => [__('الوحدة'), 'text']] + $sum,
            default => ['date' => [__('الوقت'), 'datetime'], 'invoice' => [__('الفاتورة'), 'text'], 'branch' => [__('الفرع'), 'text'], 'cashier' => [__('الموظف'), 'text'],
                'item' => [__('على'), 'text'], 'product' => [__('الخامة'), 'text'], 'quantity' => [__('الكمية'), 'qty'], 'unit' => [__('الوحدة'), 'text'], 'cost' => [__('التكلفة'), 'money']],
        };
    }

    private function base(ReportContext $ctx)
    {
        return DB::table('free_items as f')
            ->join('products as p', 'p.id', '=', 'f.product_id')
            ->join('branches as b', 'b.id', '=', 'f.branch_id')
            ->leftJoin('users as u', 'u.id', '=', 'f.user_id')
            ->where('f.establishment_id', $ctx->estId)->whereIn('f.branch_id', $ctx->branchIds)
            ->whereBetween('f.created_at', $ctx->range->between())
            ->when($ctx->int('cashier'), fn ($q, $v) => $q->where('f.user_id', $v))
            ->when($ctx->int('product'), fn ($q, $v) => $q->where('f.product_id', $v));
    }

    public function rows(ReportContext $ctx): Collection
    {
        $agg = 'COUNT(*) AS n, COUNT(DISTINCT f.invoice_id) AS invoices, SUM(f.quantity * f.unit_cost) AS cost';
        $sum = fn ($r) => ['count' => (int) $r->n, 'cost' => round((float) $r->cost, 2)];

        return match ($this->view($ctx)) {
            'cashier' => $this->base($ctx)->groupBy('f.user_id', 'u.name')->selectRaw('MAX(u.name) AS name, '.$agg)->orderByDesc('cost')->get()
                ->map(fn ($r) => ['cashier' => $r->name ?? '—', 'invoices' => (int) $r->invoices] + $sum($r)),
            'branch' => $this->base($ctx)->groupBy('f.branch_id', 'b.name')->selectRaw('MAX(b.name) AS name, '.$agg)->orderByDesc('cost')->get()
                ->map(fn ($r) => ['branch' => $r->name, 'invoices' => (int) $r->invoices] + $sum($r)),
            'product' => $this->base($ctx)->groupBy('f.product_id', 'p.name', 'p.unit')->selectRaw('MAX(p.name) AS name, MAX(p.unit) AS unit, SUM(f.quantity) AS qty, '.$agg)->orderByDesc('cost')->get()
                ->map(fn ($r) => ['product' => $r->name, 'quantity' => round((float) $r->qty, 3), 'unit' => __((string) $r->unit)] + $sum($r)),
            default => $this->base($ctx)->join('invoices as i', 'i.id', '=', 'f.invoice_id')->leftJoin('invoice_items as it', 'it.id', '=', 'f.invoice_item_id')
                ->orderByDesc('f.created_at')->orderByDesc('f.id')
                ->get(['f.created_at', 'i.number', 'b.name as branch', 'u.name as cashier', 'it.name as item', 'p.name as product', 'p.unit', 'f.quantity', 'f.unit_cost', 'f.after_issue'])
                ->map(fn ($r) => [
                    'date' => $r->created_at, 'invoice' => $r->number.($r->after_issue ? ' · '.__('بعد الإصدار') : ''), 'branch' => $r->branch, 'cashier' => $r->cashier ?? '—',
                    'item' => $r->item ?: __('الفاتورة كلها'), 'product' => $r->product,
                    'quantity' => (float) $r->quantity, 'unit' => __((string) $r->unit), 'cost' => round((float) $r->quantity * (float) $r->unit_cost, 2),
                ]),
        };
    }

    /** الكميات بوحدات مختلفة لا تُجمع: الإجمالي للتكلفة والعدد فقط */
    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        return $rows->isEmpty() ? null : ['cost' => round($rows->sum('cost'), 2), 'count' => $rows->sum(fn ($r) => $r['count'] ?? 1), 'invoices' => $rows->sum(fn ($r) => $r['invoices'] ?? 0)];
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        return $t ? [[__('تكلفة الإضافات المجانية'), $t['cost'], 'money', 'bad'], [__('عدد المرات'), $t['count'], 'int', null]] : [];
    }
}
