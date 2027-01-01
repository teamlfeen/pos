<?php

namespace App\Shipping;

use App\Models\Branch;
use App\Models\OnlineOrder;
use App\Models\PlatformSetting;
use App\Models\ShippingCarrier;
use App\Support\SaudiCities;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * OTO (docs.tryoto.com، ‏REST v2) — مزود وسيط ثانٍ بحساب المنصة بجانب طرود (TAS-3388)، لا يظهر للتاجر ولا للعميل.
 * الدخول: refresh token من لوحة OTO ← access token لساعة. الأسعار checkOTODeliveryFee، والطلب createOrder مع createShipment،
 * ورقم التتبع ورابط البوليصة من orderStatus، والإلغاء cancelShipment. عنوان الاستلام = فرع الطلب (createPickupLocation مرة لكل فرع).
 * الإعداد في لوحة المنصة (PlatformSetting «oto»: refresh_token مشفّر، وtest_mode، وactive، وlocations).
 */
class PlatformOto extends Carrier
{
    public static function settings(): array
    {
        return PlatformSetting::get('oto');
    }

    public static function enabled(): bool
    {
        $s = self::settings();

        return filled($s['refresh_token'] ?? null) && ($s['active'] ?? true);
    }

    public static function platform(): self
    {
        return new self(new ShippingCarrier(['code' => 'oto']));
    }

    private static function testMode(): bool
    {
        return (bool) (self::settings()['test_mode'] ?? true);
    }

    private static function base(): string
    {
        return rtrim(config(self::testMode() ? 'services.oto.sandbox' : 'services.oto.url'), '/');
    }

    public static function tokenKey(): string
    {
        return 'oto:token:'.(int) self::testMode().':'.md5((string) (self::settings()['refresh_token'] ?? ''));
    }

    public static function flushToken(): void
    {
        Cache::forget(self::tokenKey());
    }

    private function token(): string
    {
        try {
            $refresh = Crypt::decryptString((string) (self::settings()['refresh_token'] ?? ''));
        } catch (DecryptException) {
            $refresh = '';
        }
        if ($refresh === '') {
            throw new ShippingException(__('الشحن عبر المنصة غير متاح الآن — تواصل مع دعم المنصة.'));
        }

        return Cache::remember(self::tokenKey(), now()->addMinutes(50), function () use ($refresh) {
            $res = Http::acceptJson()->timeout(25)->post(self::base().'/refreshToken', ['refresh_token' => $refresh]);
            if (! $res->successful() || ! $res->json('access_token')) {
                throw new ShippingException(__('OTO رفضت الدخول: :msg', ['msg' => self::error($res)]));
            }

            return (string) $res->json('access_token');
        });
    }

    /** نداء بالرمز؛ عند 401 يُجدَّد مرة */
    private function call(string $method, string $path, array $data = [], bool $retry = true): array
    {
        $http = Http::withToken($this->token())->acceptJson()->timeout(30);
        $url = self::base().'/'.ltrim($path, '/');
        $res = $method === 'get' ? $http->get($url, $data) : $http->post($url, $data);
        if ($res->status() === 401 && $retry) {
            self::flushToken();

            return $this->call($method, $path, $data, false);
        }
        if (! $res->successful() || $res->json('success') === false) {
            if ($res->json('otoErrorCode') === 'OTO1006') { // رصيد حساب المنصة لا يكفي
                throw new ShippingException(__('الشحن عبر المنصة متوقف مؤقتًا — تواصل مع دعم المنصة.'), ShippingException::WALLET);
            }
            throw new ShippingException(__('OTO: :msg', ['msg' => self::error($res)]), 0);
        }

        return (array) $res->json();
    }

    public static function error(Response $res): string
    {
        $m = $res->json('otoErrorMessage') ?? $res->json('errorMsg') ?? $res->json('message') ?? $res->json('error');

        return is_string($m) && $m !== '' ? $m : 'HTTP '.$res->status();
    }

    /** اسم المدينة كما تعرفه OTO (الإنجليزي من القائمة، وإلا كما كُتب) */
    private static function city(?string $city): string
    {
        $c = SaudiCities::canonical($city);

        return $c ? SaudiCities::LIST[$c][1] : trim((string) $city);
    }

    /**
     * أسعار الشركات من فرع المتجر إلى مدينة العميل، مرتبة من الأرخص.
     *
     * @return list<array{id:string, name:string, key:string, rate:float, cod_fee:float, eta:?string, logo:?string}>
     */
    public function rates(Branch $from, string $city, float $weight, float $total, bool $cod): array
    {
        if (self::city($from->sellerAddress()['city'] ?? null) === '') {
            throw new ShippingException(__('أكمل مدينة الفرع «:name» ليكون عنوان الاستلام لدى شركة الشحن.', ['name' => $from->name]));
        }

        return $this->ratesBetween((string) $from->sellerAddress()['city'], $city, $weight, $total, $cod);
    }

    /** الأسعار بين مدينتين (OTO لا تحتاج عنوان استلام مسجّلًا للتسعير) */
    public function ratesBetween(string $from, string $city, float $weight, float $total, bool $cod): array
    {
        $origin = self::city($from);
        $rows = $this->call('post', 'checkOTODeliveryFee', [
            'originCity' => $origin, 'destinationCity' => self::city($city), 'weight' => max(0.1, round($weight, 2)),
            'totalDue' => $cod ? round($total, 2) : 0, 'currency' => 'SAR',
        ])['deliveryCompany'] ?? [];

        return collect((array) $rows)->filter(fn ($r) => is_array($r) && isset($r['deliveryOptionId']))->map(fn ($r) => [
            'id' => (string) $r['deliveryOptionId'], 'name' => (string) ($r['deliveryOptionName'] ?? $r['deliveryCompanyName'] ?? ''),
            'key' => trim(($r['deliveryCompanyName'] ?? '').' '.($r['deliveryOptionName'] ?? '')),
            'rate' => (float) ($r['price'] ?? 0), 'cod_fee' => $cod ? (float) ($r['codCharge'] ?? 0) : 0.0,
            'eta' => $r['avgDeliveryTime'] ?? null, 'logo' => is_string($r['logo'] ?? null) && str_starts_with($r['logo'], 'https://') ? $r['logo'] : null,
        ])->sortBy(fn ($o) => $o['rate'] + $o['cod_fee'])->values()->all();
    }

    /** عنوان الاستلام لفرع: يُسجَّل لدى OTO مرة لكل بيئة ويُحفظ رمزه في إعداد المنصة */
    public function pickupFor(Branch $b): string
    {
        $env = self::testMode() ? 'test' : 'live';
        $s = self::settings();
        if ($code = $s['locations'][$env][$b->id] ?? null) {
            return $code;
        }
        $b->loadMissing('establishment');
        $a = $b->sellerAddress();
        $code = 'lf'.$b->public_id;
        $phone = (string) ($b->phone ?: $b->establishment->phone);
        if ($phone === '' || blank($a['city'] ?? null)) {
            throw new ShippingException(__('أكمل جوال الفرع «:name» ومدينته وعنوانه ليكون عنوان الاستلام لدى شركة الشحن.', ['name' => $b->name]));
        }
        try {
            $this->call('post', 'createPickupLocation', array_filter([
                'code' => $code, 'name' => mb_substr($b->establishment->displayName().' — '.$b->name, 0, 90), 'type' => 'warehouse',
                'mobile' => $phone, 'contactName' => mb_substr($b->establishment->displayName(), 0, 90), 'contactEmail' => 'branch'.$b->id.'@'.parse_url(config('app.url'), PHP_URL_HOST),
                'address' => Branch::addressLine($a) ?: (string) $a['city'], 'city' => self::city($a['city']), 'country' => 'SA',
                'district' => $a['district'] ?? null, 'postcode' => $a['postal_code'] ?? null, 'lat' => $b->lat, 'lon' => $b->lng,
            ], fn ($v) => $v !== null && $v !== ''));
        } catch (ShippingException $e) {
            if (! collect($this->call('get', 'getPickupLocationList', ['pickupLocationCode' => $code])['warehouses'] ?? [])->contains('code', $code)) {
                throw $e; // مسجّل من قبل: يُستعمل رمزه نفسه
            }
        }
        $s = self::settings();
        $s['locations'][$env][$b->id] = $code;
        PlatformSetting::put('oto', $s);

        return $code;
    }

    public function create(OnlineOrder $order): array
    {
        $order->loadMissing('branch', 'items');
        $cod = $this->cod($order);
        $ref = $order->public_id;
        $this->call('post', 'createOrder', [
            'orderId' => $ref, 'pickupLocationCode' => $this->pickupFor($order->branch), 'createShipment' => true,
            'deliveryOptionId' => $this->service !== null ? (int) $this->service : null,
            'payment_method' => $cod > 0 ? 'cod' : 'paid', 'amount' => round((float) $order->total, 2), 'amount_due' => round($cod, 2), 'currency' => 'SAR',
            'packageWeight' => $this->weight($order), 'packageCount' => 1,
            'customer' => ['name' => (string) $order->customer_name, 'mobile' => (string) $order->customer_phone, 'address' => (string) $order->address, 'city' => self::city($order->city), 'country' => 'SA'],
            'items' => $order->items->map(fn ($i) => ['name' => mb_substr((string) $i->name, 0, 100), 'quantity' => max(1, (int) ceil((float) $i->quantity)), 'price' => round((float) $i->price, 2)])->values()->all(),
        ]);
        $order->forceFill(['carrier_ref' => $ref])->save();
        $st = $this->call('post', 'orderStatus', ['orderId' => $ref]);
        $awb = (string) ($st['dcTrackingNumber'] ?? $st['trackingNumber'] ?? '') ?: (string) ($st['otoId'] ?? $ref);

        return ['awb' => $awb, 'label_url' => is_string($st['printAWBURL'] ?? null) ? $st['printAWBURL'] : null]
            + (isset($st['deliveryCompany']) ? ['service' => (string) $st['deliveryCompany']] : []);
    }

    public function track(string $awb): array
    {
        $ref = OnlineOrder::where('awb', $awb)->where('carrier_ref', '!=', '')->value('carrier_ref') ?? $awb;
        $st = $this->call('post', 'orderStatus', ['orderId' => $ref]);
        $status = self::status((string) ($st['status'] ?? ''));

        return ['status' => $status, 'events' => $status ? [['at' => now()->toIso8601String(), 'text' => Carrier::STATUSES[$status]]] : []];
    }

    /** حالات OTO → الحالة الموحدة */
    public static function status(string $s): ?string
    {
        return match (true) {
            $s === 'delivered' => 'delivered',
            in_array($s, ['returned', 'reverseReturned', 'confirmedReturn', 'reverseConfirmReturn'], true) => 'returned',
            $s === 'outForDelivery' => 'out_for_delivery',
            $s === 'pickedUp' => 'picked_up',
            in_array($s, ['inTransit', 'arrivedTerminal', 'departedTerminal', 'arrivedDestinationTerminal', 'arrivedOriginTerminal', 'arrivedDestination', 'shipmentInProgress', 'interDepotTransfer'], true) => 'in_transit',
            in_array($s, ['undeliveredAttempt', 'lostOrDamaged', 'destroyed', 'shipmentOnHold'], true) => 'failed',
            in_array($s, ['shipmentCreated', 'searchingDriver', 'goingToPickup', 'arrivedPickup', 'readyForCollection'], true) => 'created',
            default => null,
        };
    }

    public function cancellable(): bool
    {
        return true;
    }

    public function cancel(OnlineOrder $order): void
    {
        $ref = $order->carrier_ref ?: $order->public_id;
        $st = $this->call('post', 'orderStatus', ['orderId' => $ref]);
        $this->call('post', 'cancelShipment', ['orderId' => $ref, 'shipmentId' => $st['shipmentId'] ?? null]);
    }

    /** فحص الربط من لوحة المنصة: الدخول وعدد المدن المتاحة */
    public function check(): array
    {
        self::flushToken();
        $n = (int) ($this->call('post', 'getCities', ['country' => 'SA', 'perPage' => 500])['getCities']['totalCount'] ?? 0);
        PlatformSetting::put('oto', ['checked_at' => now()->toIso8601String(), 'cities' => $n] + self::settings());

        return ['cities' => $n];
    }
}
