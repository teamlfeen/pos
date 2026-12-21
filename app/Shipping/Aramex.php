<?php

namespace App\Shipping;

use App\Models\OnlineOrder;
use Illuminate\Support\Facades\Http;

/**
 * أرامكس — واجهة JSON (ShippingAPI.V2): CreateShipments (البوليصة وملصقها) وTrackShipments (التتبع). بيانات الحساب ClientInfo في كل طلب.
 */
class Aramex extends Carrier
{
    private function base(): string
    {
        return rtrim(config($this->carrier->test_mode ? 'services.aramex.sandbox' : 'services.aramex.url'), '/');
    }

    private function client(): array
    {
        foreach (['username', 'password', 'account_number', 'account_pin', 'account_entity'] as $k) {
            if (! $this->cred($k)) {
                throw new ShippingException(__('أكمل بيانات حساب أرامكس في إعداد الشركة.'));
            }
        }

        return [
            'UserName' => $this->cred('username'), 'Password' => $this->cred('password'), 'Version' => 'v1.0',
            'AccountNumber' => $this->cred('account_number'), 'AccountPin' => $this->cred('account_pin'),
            'AccountEntity' => $this->cred('account_entity'), 'AccountCountryCode' => $this->cred('account_country', 'SA'), 'Source' => 24,
        ];
    }

    private function call(string $path, array $body): array
    {
        $res = Http::acceptJson()->timeout(25)->post($this->base().$path, ['ClientInfo' => $this->client()] + $body);
        $json = (array) $res->json();
        if (! $res->successful() || ($json['HasErrors'] ?? false)) {
            $msg = collect($json['Notifications'] ?? [])->pluck('Message')
                ->merge(collect($json['Shipments'] ?? [])->flatMap(fn ($s) => collect($s['Notifications'] ?? [])->pluck('Message')))
                ->filter()->implode(' — ') ?: 'HTTP '.$res->status();
            throw new ShippingException(__('أرامكس: :msg', ['msg' => $msg]));
        }

        return $json;
    }

    private function details(OnlineOrder $order): array
    {
        $w = $this->weight($order);
        $cod = $this->cod($order);

        return [
            'ActualWeight' => ['Unit' => 'KG', 'Value' => $w], 'ChargeableWeight' => ['Unit' => 'KG', 'Value' => $w],
            'NumberOfPieces' => 1, 'ProductGroup' => 'DOM', 'ProductType' => 'CDS', 'PaymentType' => 'P',
            'Services' => $cod > 0 ? 'CODS' : '',
            'CashOnDeliveryAmount' => $cod > 0 ? ['CurrencyCode' => 'SAR', 'Value' => $cod] : null,
            'DescriptionOfGoods' => mb_substr($order->items()->pluck('name')->implode('، '), 0, 100), 'GoodsOriginCountry' => 'SA',
        ];
    }

    public function create(OnlineOrder $order): array
    {
        $from = $this->shipper($order);
        $party = fn (string $name, string $phone, string $city, string $line) => [
            'Reference1' => $order->number, 'AccountNumber' => $this->cred('account_number'),
            'PartyAddress' => ['Line1' => $line ?: $city, 'City' => $city, 'CountryCode' => 'SA'],
            'Contact' => ['PersonName' => $name, 'CompanyName' => $name, 'PhoneNumber1' => $phone, 'CellPhone' => $phone, 'EmailAddress' => ''],
        ];
        $json = $this->call('/Shipping/Service_1_0.svc/json/CreateShipments', [
            'LabelInfo' => ['ReportID' => 9729, 'ReportType' => 'URL'],
            'Shipments' => [[
                'Reference1' => $order->number,
                'Shipper' => $party($from['name'], $from['phone'], $from['city'], $from['address']),
                'Consignee' => $party($order->customer_name, $order->customer_phone, (string) $order->city, (string) $order->address),
                'ShippingDateTime' => '/Date('.now()->getTimestampMs().')/',
                'Details' => $this->details($order),
            ]],
        ]);
        $s = $json['Shipments'][0] ?? [];
        if (empty($s['ID'])) {
            throw new ShippingException(__('أرامكس لم تُرجع رقم البوليصة.'));
        }
        $file = $s['ShipmentLabel']['LabelFileContents'] ?? null;

        return ['awb' => (string) $s['ID'], 'label' => $file ? base64_decode($file, true) ?: null : null, 'label_url' => $s['ShipmentLabel']['LabelURL'] ?? null];
    }

    public function track(string $awb): array
    {
        $json = $this->call('/Tracking/Service_1_0.svc/json/TrackShipments', ['Shipments' => [$awb], 'GetLastTrackingUpdateOnly' => false]);
        $rows = collect(collect($json['TrackingResults'] ?? [])->firstWhere('Key', $awb)['Value'] ?? [])
            ->sortBy(fn ($u) => (int) preg_replace('/\D/', '', (string) ($u['UpdateDateTime'] ?? '')))->values();
        $events = $rows->map(fn ($u) => ['at' => self::date($u['UpdateDateTime'] ?? null), 'text' => (string) ($u['UpdateDescription'] ?? ''), 'city' => $u['UpdateLocation'] ?? null])->all();
        $last = $rows->last();

        return ['status' => $last ? self::status((string) ($last['UpdateCode'] ?? ''), (string) ($last['UpdateDescription'] ?? '')) : null, 'events' => $events];
    }

    /** «فحص الربط» (TAS-3760): تتبع رقم وهمي يكفي لتتحقق أرامكس من بيانات الحساب */
    public function verify(): void
    {
        $this->call('/Tracking/Service_1_0.svc/json/TrackShipments', ['Shipments' => ['0'], 'GetLastTrackingUpdateOnly' => true]);
    }

    public static function status(string $code, string $text): string
    {
        $l = strtolower($text);

        return match (true) {
            in_array($code, ['SH005', 'SH006', 'SH007'], true) || str_contains($l, 'delivered') && ! str_contains($l, 'not') => 'delivered',
            $code === 'SH003' || str_contains($l, 'out for delivery') => 'out_for_delivery',
            in_array($code, ['SH069', 'SH033'], true) || str_contains($l, 'return') => 'returned',
            in_array($code, ['SH012', 'SH014', 'SH047'], true) || str_contains($l, 'picked') => 'picked_up',
            str_contains($l, 'not delivered') || str_contains($l, 'attempt') => 'failed',
            default => 'in_transit',
        };
    }

    /** /Date(1700000000000+0300)/ → ISO */
    private static function date(?string $v): ?string
    {
        return $v && preg_match('/\((\d+)/', $v, $m) ? \Illuminate\Support\Carbon::createFromTimestampMs((int) $m[1])->toIso8601String() : $v;
    }
}
