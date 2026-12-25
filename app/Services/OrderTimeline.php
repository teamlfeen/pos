<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\OnlineOrder;
use App\Models\OrderEvent;
use App\Models\RestaurantOrder;
use Illuminate\Support\Collection;

/**
 * الخط الزمني للطلب (TAS-3928): أوقات الطلب نفسه، وتذاكره في المطبخ، وسجل الأحداث (من ألغى ولماذا، ومن نقل التذكرة)،
 * والفاتورة ومرتجعاتها. كل سطر: at، title، by، note — مرتبة من الأقدم.
 */
class OrderTimeline
{
    /** @return list<array{at: string, title: string, by: ?string, note: ?string}> */
    public static function restaurant(RestaurantOrder $order): array
    {
        $order->loadMissing('user:id,name', 'invoice', 'tickets.user:id,name');
        $events = OrderEvent::with('user:id,name')->where('restaurant_order_id', $order->id)->get();
        $rows = self::origin($order);
        $kitchenLogged = $events->contains(fn ($e) => str_starts_with($e->event, 'kitchen_'));
        foreach ($order->tickets->sortBy('id') as $t) {
            /** @var KitchenTicket $t */
            $rows->push(self::row($t->created_at, $t->isVoidSlip() ? __('أُرسل الإلغاء إلى المطبخ') : ($t->seq > 1 ? __('أُرسلت إضافة :n إلى المطبخ', ['n' => $t->seq - 1]) : __('أُرسل إلى المطبخ')),
                $t->user?->name, $t->station?->name));
            if (! $kitchenLogged) { // الطلبات السابقة للسجل: أوقات التذكرة وحدها
                foreach (['started_at' => 'بدأ التحضير', 'ready_at' => 'جاهز', 'served_at' => 'قُدّم'] as $col => $title) {
                    if ($t->{$col} && ! $t->isVoidSlip()) {
                        $rows->push(self::row($t->{$col}, __($title), null));
                    }
                }
            }
        }
        $rows = $rows->merge(self::events($events));
        if ($order->status === 'cancelled' && ! $events->contains('event', 'cancelled')) {
            $rows->push(self::row($order->closed_at, __('أُلغي الطلب'), null));
        }
        if ($order->invoice) {
            $rows = $rows->merge(self::invoice($order->invoice));
        }

        return self::sorted($rows);
    }

    /**
     * بداية الطلب (TAS-3935): طلب المنيو أو المتجر يبدأ بطلب العميل نفسه («طلبه العميل منى من المنيو»، ومدفوع إن دفع)،
     * ثم «قبله» الموظف أو «قُبل تلقائيًا». ومن قبِله لا يُعرض منشئًا. وطلب نقطة البيع «أُنشئ الطلب» باسم من أدخله.
     */
    private static function origin(RestaurantOrder $order): Collection
    {
        $req = $order->menuRequest()->first();
        $online = ! $req && $order->online_order_id ? OnlineOrder::find($order->online_order_id) : null;
        if (! $req && ! $online) {
            return collect([self::row($order->created_at, $order->user ? __('أُنشئ الطلب') : __('وصل الطلب من المنيو'), $order->user?->name)]);
        }
        $name = $req ? ($req->contact['name'] ?? null) ?: \App\Models\Party::whereKey($req->party_id)->value('name') : $online->customer_name;
        $channel = $req ? __('المنيو') : __('المتجر الإلكتروني');
        $title = $name ? __('طلبه العميل :name من :channel', ['name' => $name, 'channel' => $channel]) : __('طلبه عميل من :channel', ['channel' => $channel]);
        $rows = collect([self::row($req?->created_at ?? $online->created_at, $title, null, $req?->paid_at || $online?->online_payment_id ? __('مدفوع إلكترونيًا') : null)]);
        $at = $req?->handled_at ?? $online?->accepted_at ?? $order->created_at;
        $by = $req ? ($req->handled_by ? \App\Models\User::whereKey($req->handled_by)->value('name') : null) : $order->user?->name;
        $rows->push(self::row($at, $by ? __('قبله') : __('قُبل تلقائيًا'), $by));

        return $rows;
    }

    /** @return list<array{at: string, title: string, by: ?string, note: ?string}> */
    public static function online(OnlineOrder $order): array
    {
        $rows = collect();
        foreach ($order->timeline() as [$key, $title, $at]) {
            if ($at) {
                $rows->push(self::row($at, $title, null));
            }
        }
        $events = OrderEvent::with('user:id,name')->where('online_order_id', $order->id)->get();
        if ($order->cancelled_at && ! $events->contains('event', 'cancelled')) {
            $rows->push(self::row($order->cancelled_at, $order->cancelled_by === 'customer' ? __('ألغاه العميل') : __('أُلغي الطلب'), null, $order->cancel_reason));
        }
        $rows = $rows->merge(self::events($events));
        if ($order->invoice_id && ($invoice = Invoice::find($order->invoice_id))) {
            $rows = $rows->merge(self::invoice($invoice));
        }

        return self::sorted($rows);
    }

    private static function events(Collection $events): Collection
    {
        return $events->map(fn (OrderEvent $e) => self::row($e->created_at, __(OrderEvent::EVENTS[$e->event] ?? $e->event), $e->user?->name, $e->note));
    }

    /** الفاتورة ومرتجعاتها (إشعارات دائنة كاملة أو جزئية) */
    private static function invoice(Invoice $invoice): Collection
    {
        $rows = collect([self::row($invoice->created_at, __('صدرت الفاتورة :n', ['n' => $invoice->number]), $invoice->user?->name)]);
        foreach ($invoice->creditNotes()->with('user:id,name')->get() as $r) {
            $rows->push(self::row($r->created_at, __('مرتجع :n', ['n' => $r->number]), $r->user?->name, number_format(abs((float) $r->total), 2)));
        }

        return $rows;
    }

    private static function row($at, string $title, ?string $by, ?string $note = null): array
    {
        return ['at' => $at?->toIso8601String(), 'title' => $title, 'by' => $by, 'note' => $note];
    }

    private static function sorted(Collection $rows): array
    {
        return $rows->filter(fn ($r) => $r['at'])->sortBy('at')->values()->all();
    }
}
