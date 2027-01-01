<?php

namespace App\Support;

use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Services\MenuOrdering;
use App\Services\MenuPayments;
use Illuminate\Support\Carbon;

/**
 * نافذة الطلب في صفحة «الطلبات» (طلب حسن 25/12، TAS-3943): الضغط على صف الطلب يفتح تفاصيله كاملة.
 * شكل واحد لطلب المنيو بانتظار القبول (TableRequest) وللطلب المقبول أو المغلق (RestaurantOrder):
 * رقم الطلب الذي يعرفه العميل، والرقم الداخلي بعد القبول، والعميل، والنوع والوقت، والدفع، والأصناف بإضافاتها وملاحظاتها.
 */
class MenuOrderDetail
{
    public static function forRequest(TableRequest $r): array
    {
        $c = (array) $r->contact;
        $tz = config('app.display_timezone');

        return [
            'key' => 'r'.$r->public_id, 'ref' => MenuReceipt::ref($r), 'number' => $r->restaurantOrder?->number,
            'source' => __('المنيو'), 'placed' => $r->created_at->tz($tz), 'branch' => $r->branch?->name,
            'service' => $r->service ? __(MenuOrdering::requestLabel($r)) : __('محلي'),
            'place' => $r->diningTable?->name, 'at' => self::at($c['at'] ?? null, $r->created_at),
            'name' => $c['name'] ?? null, 'phone' => $c['phone'] ?? null,
            'extra' => array_filter([__('السيارة') => $c['car'] ?? null, __('موقع الوقوف') => $c['spot'] ?? null, __('العنوان') => $c['address'] ?? null,
                __('علامة مميزة') => $c['landmark'] ?? null, __('منطقة التوصيل') => $c['zone'] ?? null, __('الأشخاص') => $r->guests]),
            'pay' => $r->paid_at ? ['good', MenuPayments::paidLabel($r) ?? __('مدفوع')] : ['', __('يُدفع عند الاستلام')],
            'lines' => array_map(fn ($i) => ['qty' => (float) $i['quantity'], 'name' => $i['name'] ?? '', 'mods' => $i['mods'] ?? null,
                'note' => $i['note'] ?? null, 'total' => isset($i['total']) ? (float) $i['total'] : null], $r->items ?? []),
            'fee' => (float) ($c['fee'] ?? 0), 'notes' => $r->notes, 'total' => (float) $r->total,
            'status' => ['warn', __('بانتظار القبول')], 'invoice' => null,
        ];
    }

    /** @param  array{0: string, 1: string}|null  $status  [النبرة، التسمية] كما في عمود الحالة */
    public static function forOrder(RestaurantOrder $o, ?array $status = null): array
    {
        $req = $o->menuRequest;
        $d = $o->contact() ?? [];
        $tz = config('app.display_timezone');
        $paid = $o->invoice ? ['good', __('مدفوع — فاتورة :n', ['n' => $o->invoice->number])]
            : ($o->prepaidRequest ? ['good', MenuPayments::paidLabel($o->prepaidRequest) ?? __('مدفوع')]
                : ($o->held ? ['warn', __('بانتظار الدفع')] : ['', __('غير مدفوع بعد')]));

        return [
            'key' => 'o'.$o->public_id, 'ref' => $req ? MenuReceipt::ref($req) : ($o->onlineOrder?->number ? (string) $o->onlineOrder->number : null),
            'number' => $o->number, 'source' => $req ? __('المنيو') : ($o->online_order_id ? __('المتجر الإلكتروني') : $o->user?->name),
            'placed' => $o->created_at->tz($tz), 'branch' => $o->branch?->name,
            'service' => $o->serviceLabel(), 'place' => $o->seatName(), 'at' => self::at($req?->contact['at'] ?? null, $o->created_at) ?? ($d['time'] ?? null),
            'name' => $d['name'] ?? $o->party?->name, 'phone' => $d['phone'] ?? $o->party?->phone,
            'extra' => array_filter([__('السيارة') => $d['car'] ?? null, __('موقع الوقوف') => $d['spot'] ?? null, __('العنوان') => $d['address'] ?? null,
                __('علامة مميزة') => $d['landmark'] ?? null, __('منطقة التوصيل') => $d['zone'] ?? null, __('الأشخاص') => $o->guests]),
            'pay' => $paid,
            'lines' => array_map(fn ($i) => ['qty' => (float) $i['quantity'], 'name' => $i['name'] ?? '',
                'mods' => implode('، ', array_filter(array_map(fn ($m) => is_array($m) ? ($m['name'] ?? null) : null, (array) ($i['modifiers'] ?? [])))) ?: null,
                'note' => $i['note'] ?? null, 'total' => isset($i['price']) ? round((float) $i['price'] * (float) $i['quantity'] - (float) ($i['discount'] ?? 0), 2) : null], $o->items ?? []),
            'fee' => (float) ($req?->contact['fee'] ?? 0), 'notes' => $req?->notes, 'total' => (float) $o->total,
            'status' => $status, 'invoice' => $o->invoice,
        ];
    }

    /** الموعد المجدول بلغة الصفحة («اليوم 14:30») */
    private static function at(?string $at, Carbon $placed): ?string
    {
        if (! $at) {
            return null;
        }
        $tz = config('app.display_timezone');
        $t = Carbon::parse($at, $tz);

        return MenuOrdering::dayLabel($t, $placed->copy()->tz($tz)).' '.$t->format('H:i');
    }
}
