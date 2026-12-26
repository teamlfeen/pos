<?php

namespace App\Reports\Sales;

use App\Platform\PosControls;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** سجل موافقات المدير على خصم الكاشير فوق حده (برمزه في نقطة البيع) */
class DiscountApprovals extends Report
{
    public static function key(): string { return 'discount-approvals'; }

    public static function title(): string { return __('موافقات الخصم فوق الحد'); }

    public static function group(): string { return 'sales'; }

    public static function description(): string { return PosControls::words(__('كل خصم وافق عليه مدير برمزه: الكاشير والمدير والنسبة والفاتورة، والموافقات التي لم تُستخدم.'), __('كل خصم وافق عليه مدير برمزه: الموظف والمدير والنسبة والفاتورة، والموافقات التي لم تُستخدم.')); }

    public function filters(): array { return ['range', 'branch', 'cashier']; }

    public function columns(ReportContext $ctx): array
    {
        return ['date' => [__('الوقت'), 'datetime'], 'branch' => [__('الفرع'), 'text'], 'register' => [__('الصندوق'), 'text'], 'cashier' => [__('الكاشير'), 'text'],
            'approver' => [__('وافق'), 'text'], 'percent' => [__('أعلى خصم'), 'percent'], 'amount' => [__('قيمة الخصم'), 'money'], 'reason' => [__('السبب'), 'text'],
            'invoice' => [__('الفاتورة'), 'text'], 'status' => [__('الحالة'), 'text']];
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
                'status' => $r->used_at ? __('استُخدمت') : (now()->lt($r->expires_at) ? __('سارية') : __('انتهت بدون فاتورة')),
            ]);
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $used = $rows->where('status', __('استُخدمت'));

        return [
            [__('عدد الموافقات'), $rows->count(), 'int', null],
            [__('على فواتير'), $used->count(), 'int', null],
            [__('قيمة الخصم المعتمد'), $used->sum('amount'), 'money', 'bad'],
            [__('أعلى نسبة'), (float) ($rows->max('percent') ?? 0), 'percent', null],
        ];
    }
}
