<?php

namespace App\Reports\Sales;

use App\Models\DeliveryReceipt;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;

/** سندات استلام العميل التي لم يوقَّع استلامها بعد (TAS-2757)، بتاريخ الفاتورة في الفترة */
class UnsignedReceipts extends Report
{
    public static function key(): string { return 'unsigned-receipts'; }

    public static function title(): string { return __('سندات استلام غير موقّعة'); }

    public static function group(): string { return 'sales'; }

    public static function description(): string { return __('الفواتير التي لها سند استلام ولم يوقّع العميل استلامها بعد: رقم السند والفاتورة، والعميل، والسبب، والمبلغ، وعدد الأيام منذ البيع.'); }

    public function filters(): array { return ['range', 'branch']; }

    public function columns(ReportContext $ctx): array
    {
        return ['number' => [__('رقم السند'), 'code'], 'invoice' => [__('الفاتورة'), 'code'], 'date' => [__('التاريخ'), 'datetime'], 'customer' => [__('العميل'), 'text'],
            'phone' => [__('الجوال'), 'code'], 'branch' => [__('الفرع'), 'text'], 'reason' => [__('السبب'), 'text'], 'total' => [__('الإجمالي'), 'money'], 'days' => [__('منذ (يوم)'), 'int']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        return DeliveryReceipt::query()->whereNull('signed_at')->where('delivery_receipts.establishment_id', $ctx->estId)
            ->whereHas('invoice', fn ($q) => $q->whereIn('branch_id', $ctx->branchIds)->where('status', 'issued')->whereBetween('issued_at', $ctx->range->between()))
            ->with('invoice:id,number,issued_at,buyer_name,party_id,branch_id,total', 'invoice.party:id,phone', 'invoice.branch:id,name')
            ->get()
            ->sortBy(fn ($r) => $r->invoice->issued_at)
            ->map(fn ($r) => [
                'number' => $r->number, 'invoice' => $r->invoice->number, 'date' => $r->invoice->issued_at,
                'customer' => $r->invoice->buyer_name ?: __('عميل نقدي'), 'phone' => $r->invoice->party?->phone ?: '—',
                'branch' => $r->invoice->branch?->name, 'reason' => __(DeliveryReceipt::REASONS[$r->reason] ?? $r->reason),
                'total' => round((float) $r->invoice->total, 2), 'days' => (int) $r->invoice->issued_at->diffInDays(now()),
            ])->values();
    }

    public function totals(ReportContext $ctx, Collection $rows): ?array
    {
        return ['total' => round((float) $rows->sum('total'), 2)];
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        return [
            [__('غير موقّعة'), $rows->count(), 'int', $rows->isNotEmpty() ? 'warn' : 'good'],
            [__('قيمة فواتيرها'), round((float) $rows->sum('total'), 2), 'money', null],
            [__('أقدمها (يوم)'), (int) $rows->max('days'), 'int', null],
        ];
    }
}
