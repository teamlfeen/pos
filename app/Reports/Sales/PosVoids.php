<?php

namespace App\Reports\Sales;

use App\Models\PosVoid;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** رقابة نقطة البيع: أصناف انحذفت أو نقصت ومسح فواتير قبل الإصدار، لكل كاشير */
class PosVoids extends Report
{
    public static function key(): string { return 'pos-voids'; }

    public static function title(): string { return __('الإلغاءات قبل الإصدار'); }

    public static function group(): string { return 'sales'; }

    public static function description(): string { return __('كل صنف حُذف أو نقصت كميته، وكل فاتورة مُسحت أو فاتورة معلقة حُذفت في نقطة البيع قبل الإصدار: من نفّذ العملية، وما الذي حُذف، والقيمة، والسبب. «حسب الكاشير» يقارن الإلغاءات بمبيعاته.'); }

    public function filters(): array { return ['range', 'branch', 'register', 'cashier', 'void_action', 'void_view']; }

    public const VIEWS = ['details' => 'كل الأحداث', 'cashier' => 'حسب الكاشير'];

    private function view(ReportContext $ctx): string
    {
        return $ctx->str('void_view', array_keys(self::VIEWS), 'details');
    }

    public function columns(ReportContext $ctx): array
    {
        if ($this->view($ctx) === 'cashier') {
            return ['cashier' => [__('الكاشير'), 'text'], 'lines' => [__('أصناف محذوفة'), 'int'], 'cleared' => [__('فواتير ممسوحة'), 'int'],
                'amount' => [__('قيمة الإلغاءات'), 'money'], 'sales' => [__('مبيعاته'), 'money'], 'ratio' => [__('نسبة الإلغاء'), 'percent']];
        }

        return ['date' => [__('الوقت'), 'datetime'], 'register' => [__('الصندوق'), 'text'], 'cashier' => [__('الكاشير'), 'text'], 'action' => [__('الحدث'), 'text'],
            'item' => [__('الصنف / الفاتورة'), 'text'], 'quantity' => [__('الكمية'), 'qty'], 'amount' => [__('القيمة'), 'money'], 'reason' => [__('السبب'), 'text']];
    }

    private function base(ReportContext $ctx)
    {
        return DB::table('pos_voids as v')
            ->join('cash_registers as r', 'r.id', '=', 'v.cash_register_id')
            ->join('users as u', 'u.id', '=', 'v.user_id')
            ->where('v.establishment_id', $ctx->estId)->whereIn('r.branch_id', $ctx->branchIds)
            ->whereBetween('v.occurred_at', $ctx->range->between())
            ->when($ctx->int('register'), fn ($q, $v) => $q->where('v.cash_register_id', $v))
            ->when($ctx->int('cashier'), fn ($q, $v) => $q->where('v.user_id', $v))
            ->when($ctx->int('session'), fn ($q, $v) => $q->where('v.register_session_id', $v))
            ->when($ctx->str('void_action', array_keys(PosVoid::ACTIONS)), fn ($q, $v) => $q->where('v.action', $v));
    }

    public function rows(ReportContext $ctx): Collection
    {
        if ($this->view($ctx) === 'cashier') {
            $rows = $this->base($ctx)->groupBy('v.user_id', 'u.name')
                ->selectRaw("v.user_id, u.name as cashier, SUM(CASE WHEN v.action IN ('line_removed','qty_reduced') THEN 1 ELSE 0 END) as removed_lines,
                    SUM(CASE WHEN v.action IN ('sale_cleared','parked_deleted') THEN 1 ELSE 0 END) as cleared, SUM(v.amount) as amount")
                ->orderByDesc('amount')->get();
            $sales = $ctx->invoices(DB::table('invoices'))->whereIn('invoices.user_id', $rows->pluck('user_id'))
                ->groupBy('invoices.user_id')->selectRaw('invoices.user_id, SUM('.ReportContext::sign().' * invoices.total) as total')->pluck('total', 'user_id');

            return $rows->map(fn ($r) => [
                'cashier' => $r->cashier, 'lines' => (int) $r->removed_lines, 'cleared' => (int) $r->cleared, 'amount' => round((float) $r->amount, 2),
                'sales' => $s = round((float) ($sales[$r->user_id] ?? 0), 2),
                'ratio' => $s > 0 ? round($r->amount / $s * 100, 2) : 0.0,
            ]);
        }

        return $this->base($ctx)->orderByDesc('v.occurred_at')
            ->get(['v.occurred_at as date', 'r.name as register', 'u.name as cashier', 'v.action', 'v.item', 'v.quantity', 'v.lines', 'v.amount', 'v.reason'])
            ->map(fn ($r) => [
                'date' => $r->date, 'register' => $r->register, 'cashier' => $r->cashier,
                'action' => __(PosVoid::ACTIONS[$r->action] ?? $r->action),
                'item' => $r->item ?: ($r->lines ? __(':count صنف', ['count' => $r->lines]) : '—'),
                'quantity' => (float) $r->quantity, 'amount' => (float) $r->amount, 'reason' => $r->reason ?: '—',
            ]);
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $all = $this->base($ctx)->selectRaw("COUNT(*) as n, SUM(v.amount) as amount, SUM(CASE WHEN v.action = 'sale_cleared' THEN 1 ELSE 0 END) as cleared,
            SUM(CASE WHEN v.action IN ('line_removed','qty_reduced') THEN 1 ELSE 0 END) as removed_lines")->first();

        return [
            [__('عدد الأحداث'), (int) $all->n, 'int', null],
            [__('أصناف محذوفة/منقوصة'), (int) $all->removed_lines, 'int', null],
            [__('فواتير ممسوحة'), (int) $all->cleared, 'int', $all->cleared ? 'bad' : null],
            [__('قيمة الإلغاءات'), (float) $all->amount, 'money', 'bad'],
        ];
    }
}
