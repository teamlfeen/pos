<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** الكميات المحجوزة لأوامر البيع القائمة وطلبات المتجر الإلكتروني المقبولة (بالوحدة الأساسية) لكل مستودع */
class Reservations
{
    /** @return array<int, float> product_id => الكمية المحجوزة */
    public static function reserved(int $locationId, ?array $productIds = null, ?int $exceptQuotationId = null, ?int $exceptOnlineOrderId = null): array
    {
        $quotes = DB::table('quotation_items as i')->join('quotations as q', 'q.id', '=', 'i.quotation_id')
            ->where('q.status', 'ordered')->where('q.location_id', $locationId)
            ->when($productIds !== null, fn ($w) => $w->whereIn('i.product_id', $productIds))
            ->when($exceptQuotationId, fn ($w, $id) => $w->where('q.id', '!=', $id))
            ->groupBy('i.product_id')->selectRaw('i.product_id, SUM((i.quantity - i.delivered_quantity) * i.unit_factor) qty')
            ->pluck('qty', 'product_id');
        // طلبات المتجر الإلكتروني: من الحجز حتى تُفوتر أو تُلغى
        $online = DB::table('online_order_items as i')->join('online_orders as o', 'o.id', '=', 'i.online_order_id')
            // طلب المتجر الخارجي (زد/سلة) بيع هناك، فيحجز من وصوله؛ وطلب متجرنا يحجز من وصوله إن كان المتجر يحجز عند الطلب (holds_stock)، وإلا بعد القبول
            ->where(fn ($w) => $w->whereIn('o.status', \App\Models\OnlineOrder::HOLDING)->orWhere(fn ($n) => $n->where('o.status', 'new')->where(fn ($h) => $h->whereNotNull('o.source')->orWhere('o.holds_stock', true))))
            ->whereNull('o.invoice_id')->where('o.location_id', $locationId)
            ->when($productIds !== null, fn ($w) => $w->whereIn('i.product_id', $productIds))
            ->when($exceptOnlineOrderId, fn ($w, $id) => $w->where('o.id', '!=', $id))
            ->groupBy('i.product_id')->selectRaw('i.product_id, SUM(i.quantity * i.unit_factor) qty')
            ->pluck('qty', 'product_id');
        $out = [];
        foreach ([$quotes, $online] as $set) {
            foreach ($set as $id => $qty) {
                $out[$id] = round(($out[$id] ?? 0) + (float) $qty, 3);
            }
        }

        return $out;
    }

    /** المتاح للبيع = الرصيد − المحجوز لغيرك */
    public static function available(int $locationId, array $productIds, ?int $exceptQuotationId = null, ?int $exceptOnlineOrderId = null): array
    {
        $onHand = DB::table('stock_levels')->where('location_id', $locationId)->whereIn('product_id', $productIds)->pluck('quantity', 'product_id');
        $reserved = self::reserved($locationId, $productIds, $exceptQuotationId, $exceptOnlineOrderId);
        $out = [];
        foreach ($productIds as $id) {
            $out[$id] = ['on_hand' => round((float) ($onHand[$id] ?? 0), 3), 'reserved' => $reserved[$id] ?? 0.0];
            $out[$id]['available'] = round($out[$id]['on_hand'] - $out[$id]['reserved'], 3);
        }

        return $out;
    }

    /**
     * يمنع بيع/حجز كمية محجوزة لأمر بيع آخر.
     *
     * @param  list<array{product: Product, quantity: float, unit_factor: float}>  $lines
     */
    public static function assertAvailable(int $locationId, array $lines, ?int $exceptQuotationId = null, ?int $exceptOnlineOrderId = null): void
    {
        $need = [];
        $names = [];
        foreach ($lines as $l) {
            if (! $l['product']->isStocked()) {
                continue;
            }
            $id = $l['product']->id;
            $need[$id] = ($need[$id] ?? 0) + (float) $l['quantity'] * (float) $l['unit_factor'];
            $names[$id] = $l['product']->name;
        }
        if (! $need) {
            return;
        }
        $reserved = self::reserved($locationId, array_keys($need), $exceptQuotationId, $exceptOnlineOrderId);
        if (! $reserved) {
            return; // بدون حجوزات، فحص الرصيد العادي في StockService يكفي
        }
        $onHand = DB::table('stock_levels')->where('location_id', $locationId)->whereIn('product_id', array_keys($need))->pluck('quantity', 'product_id');
        foreach ($need as $id => $qty) {
            $r = $reserved[$id] ?? 0;
            $free = (float) ($onHand[$id] ?? 0) - $r;
            if ($r > 0 && $qty - $free > 0.0001) {
                throw ValidationException::withMessages(['items' => __('«:name»: المتاح للبيع :free فقط — محجوز :reserved لأوامر بيع وطلبات إلكترونية قائمة.', ['name' => $names[$id], 'free' => self::fmt(max(0, $free)), 'reserved' => self::fmt($r)])]);
            }
        }
    }

    public static function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');
    }
}
