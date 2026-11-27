<?php

namespace App\Reports\Sales;

use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** سجل موافقات المدير على خصم الكاشير فوق حده (برمزه في نقطة البيع) */
class DiscountApprovals extends Report
{
    public static function key(): string { return 'discount-approvals'; }

    public static function title(): string { return 'موافقات الخصم فوق الحد'; }

    public static function group(): string { return 'sales'; }

    public static function description(): string { return 'كل خصم وافق عليه مدير برمزه: الكاشير والمدير والنسبة والفاتورة، والموافقات اللي ما انستخدمت.'; }

    public function filters(): array { return ['range', 'branch', 'cashier']; }

    public function columns(ReportContext $ctx): array
    {
        return ['date' => ['الوقت', 'datetime'], 'branch' => ['الفرع', 'text'], 'register' => ['الصندوق', 'text'], 'cashier' => ['الكاشير', 'text'],
            'approver' => ['وافق', 'text'], 'percent' => ['أعلى خصم', 'percent'], 'amount' => ['قيمة الخصم', 'money'], 'reason' => ['السبب', 'text'],
            'invoice' => ['الفاتورة', 'text'], 'status' => ['الحالة', 'text']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        return DB::table('pos_approvals as a')
            ->join('cash_registers as r', 'r.id', '=', 'a.cash_register_id')
            ->join('branches as b', 'b.id', '=', 'r.branch_id')
            ->join('users as c', 'c.id', '=', 'a.cashier_id')
            ->join('users as m', 'm.id', '=', 'a.approver_id')
            ->leftJoin('invoices as i', 'i.id', '=', 'a.invoice_id')
            ->where('a.establishment_id', $ctx->estId)->whereIn('r.branch_id', $ctx->branchIds)
            ->whereBetween('a.created_at', $ctx->range->between())
            ->when($ctx->int('cashier'), fn ($q, $v) => $q->where('a.cashier_id', $v))
            ->orderByDesc('a.created_at')
            ->get(['a.created_at as date', 'b.name as branch', 'r.name as register', 'c.name as cashier', 'm.name as approver', 'a.percent', 'a.amount',
                'a.reason', 'i.number as invoice', 'a.used_at', 'a.expires_at'])
            ->map(fn ($r) => [
                ...(array) $r,
                'percent' => (float) $r->percent,
                'amount' => $r->used_at ? (float) $r->amount : 0.0, // الإجمالي للمستخدمة فقط
                'reason' => $r->reason ?: '—',
                'invoice' => $r->invoice ?? '—',
                'status' => $r->used_at ? 'استُخدمت' : (now()->lt($r->expires_at) ? 'سارية' : 'انتهت بدون فاتورة'),
            ]);
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $used = $rows->where('status', 'استُخدمت');

        return [
            ['عدد الموافقات', $rows->count(), 'int', null],
            ['على فواتير', $used->count(), 'int', null],
            ['قيمة الخصم المعتمد', $used->sum('amount'), 'money', 'bad'],
            ['أعلى نسبة', (float) ($rows->max('percent') ?? 0), 'percent', null],
        ];
    }
}
