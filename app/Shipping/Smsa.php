<?php

namespace App\Shipping;

use App\Models\OnlineOrder;
use Illuminate\Support\Facades\Http;

/**
 * سمسا إكسبريس — واجهة التجارة الإلكترونية (ecomapis): POST api/shipment/b2c/new بالمفتاح في ترويسة apikey
 * تُرجع رقم البوليصة وملف PDF (base64)، والتتبع GET api/track/single/{awb}. لا سعر من الواجهة: السعر المحلي.
 */
class Smsa extends Carrier
{
    private function base(): string
    {
        return rtrim(config($this->carrier->test_mode ? 'services.smsa.sandbox' : 'services.smsa.url'), '/');
    }

    private function http()
    {
        $key = $this->cred('api_key') ?? throw new ShippingException(__('أدخل مفتاح واجهة سمسا في إعداد الشركة.'));

        return Http::withHeaders(['apikey' => $key])->acceptJson()->timeout(25);
    }

    public function create(OnlineOrder $order): array
    {
        $from = $this->shipper($order);
        $res = $this->http()->post($this->base().'/api/shipment/b2c/new', [
            'ConsigneeAddress' => ['ContactName' => $order->customer_name, 'ContactPhoneNumber' => $order->customer_phone, 'Country' => 'SA', 'City' => (string) $order->city, 'AddressLine1' => (string) $order->address],
            'ShipperAddress' => ['ContactName' => $from['name'], 'ContactPhoneNumber' => $from['phone'], 'Country' => 'SA', 'City' => $from['city'], 'AddressLine1' => $from['address']],
            'OrderNumber' => $order->number,
            'DeclaredValue' => (float) $order->total,
            'CODAmount' => $this->cod($order),
            'Parcels' => 1,
            'ShipDate' => now()->toIso8601String(),
            'ShipmentCurrency' => 'SAR',
            'SMSARetailID' => '0',
            'WaybillType' => 'PDF',
            'Weight' => $this->weight($order),
            'WeightUnit' => 'KG',
            'ContentDescription' => mb_substr($order->items()->pluck('name')->implode('، '), 0, 100),
        ]);
        $awb = $res->json('waybills.0.awb') ?? $res->json('sawb');
        if (! $res->successful() || ! $awb) {
            throw new ShippingException(__('رفضت سمسا إنشاء الشحنة: :msg', ['msg' => $this->error($res)]));
        }
        $file = $res->json('waybills.0.awbFile');

        return ['awb' => (string) $awb, 'label' => $file ? base64_decode($file, true) ?: null : null];
    }

    public function track(string $awb): array
    {
        $res = $this->http()->get($this->base().'/api/track/single/'.rawurlencode($awb));
        if (! $res->successful()) {
            throw new ShippingException(__('تعذّر تتبع الشحنة لدى سمسا: :msg', ['msg' => $this->error($res)]));
        }
        $scans = collect($res->json('Scans') ?? $res->json('scans') ?? [])->sortBy(fn ($s) => $s['ScanDateTime'] ?? '')->values();
        $events = $scans->map(fn ($s) => ['at' => $s['ScanDateTime'] ?? null, 'text' => (string) ($s['ScanDescription'] ?? $s['ScanType'] ?? ''), 'city' => $s['City'] ?? null])->all();
        $last = $scans->last();

        return ['status' => $last ? self::status((string) ($last['ScanType'] ?? ''), (string) ($last['ScanDescription'] ?? '')) : null, 'events' => $events];
    }

    /** «فحص الربط» (TAS-3760): رفض المفتاح = 401/403، وأي رد آخر يعني أن سمسا قبلته */
    public function verify(): void
    {
        $res = $this->http()->get($this->base().'/api/track/single/0');
        if (in_array($res->status(), [401, 403], true)) {
            throw new ShippingException(__('رفضت سمسا مفتاح الواجهة: :msg', ['msg' => $this->error($res)]));
        }
        if ($res->serverError()) {
            throw new ShippingException(__('تعذّر الوصول إلى سمسا الآن (:msg) — حاول بعد قليل.', ['msg' => 'HTTP '.$res->status()]));
        }
    }

    public static function status(string $type, string $text): string
    {
        $t = strtoupper($type);

        return match (true) {
            $t === 'DL' || str_contains(strtolower($text), 'delivered') && ! str_contains(strtolower($text), 'not') => 'delivered',
            in_array($t, ['OD', 'OFD'], true) || str_contains(strtolower($text), 'out for delivery') => 'out_for_delivery',
            in_array($t, ['RT', 'RTS', 'RTN'], true) || str_contains(strtolower($text), 'return') => 'returned',
            in_array($t, ['PU', 'PICKED'], true) || str_contains(strtolower($text), 'picked') => 'picked_up',
            in_array($t, ['DF', 'UD'], true) || str_contains(strtolower($text), 'not delivered') => 'failed',
            default => 'in_transit',
        };
    }

    private function error($res): string
    {
        return (string) ($res->json('errors.0.message') ?? $res->json('message') ?? $res->json('title') ?? ('HTTP '.$res->status()));
    }
}
