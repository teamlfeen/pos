<?php

namespace App\Reports\Sales;

use App\Models\OnlineOrder;
use App\Reports\Report;
use App\Reports\ReportContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** طلبات المتجر الإلكتروني في الفترة: الحالة وطريقة الاستلام وزمن القبول والتجهيز، والإلغاء وأسبابه */
class OnlineOrders extends Report
{
    public static function key(): string { return 'online-orders'; }

    public static function title(): string { return __('طلبات المتجر الإلكتروني'); }

    public static function group(): string { return 'sales'; }

    public static function description(): string { return __('كل طلب من رابط المتجر: الحالة، الاستلام أو التوصيل، دقائق القبول والتجهيز، والفاتورة — مع نسبة الإلغاء ومبيعات المكتمل.'); }

    public function filters(): array { return ['range', 'branch', 'order_status']; }

    public function columns(ReportContext $ctx): array
    {
        return ['number' => [__('الطلب'), 'code'], 'at' => [__('الوقت'), 'code'], 'store' => [__('المتجر'), 'text'], 'customer' => [__('العميل'), 'text'], 'fulfilment' => [__('الاستلام'), 'text'],
            'items' => [__('الأصناف'), 'qty'], 'total' => [__('الإجمالي'), 'money'], 'accept' => [__('دقائق القبول'), 'text'], 'prepare' => [__('دقائق التجهيز'), 'text'],
            'status' => [__('الحالة'), 'text'], 'note' => [__('الفاتورة / سبب الإلغاء'), 'text']];
    }

    public function rows(ReportContext $ctx): Collection
    {
        $tz = config('app.display_timezone');
        $mins = fn ($a, $b) => $a && $b ? (string) max(0, (int) round($a->diffInSeconds($b) / 60)) : '—';

        return OnlineOrder::with('store:id,public_id,name', 'invoice:id,public_id,number')->withSum('items as qty', 'quantity')
            ->where('establishment_id', $ctx->estId)->whereIn('branch_id', $ctx->branchIds)
            ->whereBetween('created_at', $ctx->range->between())->whereNotIn('status', OnlineOrder::UNPAID)
            ->when($ctx->str('order_status', array_keys(OnlineOrder::STATUSES)), fn ($q, $v) => $q->where('status', $v))
            ->orderBy('created_at')->get()
            ->map(fn (OnlineOrder $o) => [
                'number' => $o->number, 'at' => $o->created_at->timezone($tz)->format('Y-m-d H:i'), 'store' => $o->store?->name, 'customer' => $o->customer_name.' · '.$o->customer_phone,
                'fulfilment' => __(OnlineOrder::FULFILMENTS[$o->fulfilment]).($o->zone_name ? ' · '.$o->zone_name : ''), 'items' => round((float) $o->qty, 3), 'total' => (float) $o->total,
                'accept' => $mins($o->created_at, $o->accepted_at), 'prepare' => $mins($o->accepted_at, $o->ready_at),
                'status' => __(OnlineOrder::STATUSES[$o->status]), 'note' => $o->invoice?->number ?? ($o->status === 'cancelled' ? ($o->cancelled_by === 'customer' ? __('العميل: :reason', ['reason' => (string) $o->cancel_reason]) : __('الفرع: :reason', ['reason' => (string) $o->cancel_reason])) : '—'),
                '_status' => $o->status, '_accept' => $o->accepted_at ? $o->created_at->diffInSeconds($o->accepted_at) / 60 : null,
            ])->values();
    }

    public function cards(ReportContext $ctx, Collection $rows, ?array $totals): array
    {
        $done = $rows->where('_status', 'completed');
        $cancelled = $rows->where('_status', 'cancelled')->count();
        $accept = $rows->pluck('_accept')->filter(fn ($v) => $v !== null);

        return [
            [__('الطلبات'), $rows->count(), 'int', null],
            [__('مبيعات المكتمل'), round((float) $done->sum('total'), 2), 'money', 'good'],
            [__('نسبة الإلغاء'), $rows->count() ? round(100 * $cancelled / $rows->count(), 1) : 0, 'percent', $cancelled ? 'bad' : null],
            [__('متوسط زمن القبول (دقيقة)'), $accept->isNotEmpty() ? round($accept->avg(), 1) : 0, 'qty', null],
        ];
    }
}
