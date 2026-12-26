<?php

namespace App\Reports\Sales;

use App\Platform\PosControls;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SalesReturns extends Report
{
    public static function key(): string { return 'sales-returns'; }

    public static function title(): string { return __('المرتجعات (إشعارات دائنة)'); }

    public static function group(): string { return 'sales'; }

    public static function description(): string { return PosControls::words(__('كل إشعار دائن مع الفاتورة الأصلية والكاشير والمبلغ والضريبة.'), __('كل إشعار دائن مع الفاتورة الأصلية والموظف والمبلغ والضريبة.')); }

    public function filters(): array { return ['range', 'branch', 'department', 'cashier']; }

    public function columns(ReportContext $ctx): array
    {
        return ['date' => [__('التاريخ'), 'datetime'], 'number' => [__('الإشعار'), 'text'], 'original' => [__('الفاتورة الأصلية'), 'text'], 'branch' => [__('الفرع'), 'text'],
            'cashier' => [__('بواسطة'), 'text'], 'customer' => [__('العميل'), 'text'], 'subtotal' => [__('قبل الضريبة'), 'money'], 'vat' => [__('الضريبة'), 'money'], 'total' => [__('الإجمالي'), 'money']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        return $ctx->invoices(DB::table('invoices'))->where('invoices.kind', 'credit_note')
            ->leftJoin('invoices as o', 'o.id', '=', 'invoices.original_invoice_id')
            ->join('branches', 'branches.id', '=', 'invoices.branch_id')
            ->join('users', 'users.id', '=', 'invoices.user_id')
            ->leftJoin('parties', 'parties.id', '=', 'invoices.party_id')
            ->orderByDesc('invoices.issued_at')
            ->get(['invoices.issued_at as date', 'invoices.number', 'o.number as original', 'branches.name as branch', 'users.name as cashier',
                'parties.name as customer', 'invoices.subtotal', 'invoices.vat', 'invoices.total'])
            ->map(fn ($r) => (array) $r + ['customer' => $r->customer ?? '—']);
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $t): array
    {
        $sales = (float) $ctx->invoices(DB::table('invoices'))->where('invoices.kind', 'sale')->sum('invoices.total');

        return [
            [__('عدد المرتجعات'), $rows->count(), 'int', null],
            [__('قيمة المرتجعات'), $t['total'] ?? 0, 'money', 'bad'],
            [__('نسبة المرتجع من المبيعات'), $sales > 0 ? round(($t['total'] ?? 0) / $sales * 100, 1) : 0, 'percent', null],
        ];
    }
}
