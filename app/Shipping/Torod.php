<?php

namespace App\Shipping;

use App\Models\Branch;
use App\Models\OnlineOrder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * طرود (Torod) — مجمِّع شركات شحن (docs.torod.co): رمز دخول من client id/secret صالح 24 ساعة، ثم طلب لدى طرود (order/create)
 * من الطلب الإلكتروني، وأسعار الشركات له (courier/partners)، والشحن بالشركة المختارة أو الأرخص/الأسرع تلقائيًا (order/ship/process)
 * تُرجع رقم التتبع ورابط البوليصة PDF، والتتبع (order/track)، والإلغاء (shipments/cancel)، وwebhook لتحديث الحالة.
 * عنوان الاستلام = فرع الطلب، يُسجَّل لدى طرود مرة لكل فرع (create/address)، والمدينة من قائمة مدن طرود.
 */
class Torod extends Carrier
{
    public const COURIER = ['cheapest' => 'الأرخص تلقائيًا', 'fastest' => 'الأسرع تلقائيًا', 'manual' => 'أختارها من الأسعار عند الشحن'];

    public const TYPES = ['normal' => 'عادي', 'cold' => 'مبرّد', 'quick' => 'سريع'];

    /** بيئة التجربة لدى طرود: من إعداد الشركة (وفي شحن لفين من حساب المنصة) */
    protected function testMode(): bool
    {
        return (bool) $this->carrier->test_mode;
    }

    /** مفتاح الحساب في التخزين المؤقت للرمز */
    protected function account(): string
    {
        return 'c'.$this->carrier->id;
    }

    protected function missingKeys(): string
    {
        return __('أدخل معرّف العميل والمفتاح السري لحساب طرود في إعداد الشركة.');
    }

    private function base(): string
    {
        return rtrim(config($this->testMode() ? 'services.torod.sandbox' : 'services.torod.url'), '/');
    }

    protected function setting(string $key, mixed $default = null): mixed
    {
        return $this->carrier->settings[$key] ?? $default;
    }

    protected function tokenKey(): string
    {
        return 'torod:token:'.$this->account().':'.md5($this->cred('client_id').'|'.(int) $this->testMode());
    }

    protected function token(): string
    {
        if (! $this->cred('client_id') || ! $this->cred('client_secret')) {
            throw new ShippingException($this->missingKeys());
        }

        return Cache::remember($this->tokenKey(), now()->addHours(23), function () {
            $res = Http::acceptJson()->timeout(25)->asForm()->post($this->base().'/token', ['client_id' => $this->cred('client_id'), 'client_secret' => $this->cred('client_secret')]);
            $token = $res->json('data.bearer_token');
            if (! $res->successful() || ! $res->json('status') || ! $token) {
                throw new ShippingException(__('طرود رفضت الدخول: :msg', ['msg' => self::error($res)]));
            }

            return (string) $token;
        });
    }

    /** نداء بالرمز؛ عند 401 يُجدَّد الرمز مرة واحدة */
    protected function call(string $method, string $path, array $data = [], bool $retry = true): array
    {
        $http = Http::withToken($this->token())->acceptJson()->timeout(30);
        $url = $this->base().'/'.ltrim($path, '/');
        $res = $method === 'get' ? $http->get($url, $data) : $http->asForm()->post($url, $data);
        if ($res->status() === 401 && $retry) {
            Cache::forget($this->tokenKey());

            return $this->call($method, $path, $data, false);
        }
        if (! $res->successful() || $res->json('status') === false) {
            $msg = self::error($res);
            if (str_contains(strtolower($msg), 'recharge your wallet')) {
                throw new ShippingException($this->walletMessage(), ShippingException::WALLET);
            }
            throw new ShippingException(__('طرود: :msg', ['msg' => $msg]));
        }

        return (array) $res->json();
    }

    /** رفض طرود لنفاد رصيد الحساب */
    protected function walletMessage(): string
    {
        return __('رصيد محفظة حساب طرود لا يكفي للشحن — اشحنها من لوحة طرود ثم أعد المحاولة.');
    }

    public static function error(Response $res): string
    {
        $m = $res->json('message') ?? $res->json('errors') ?? $res->json('error');
        if (is_array($m)) {
            $m = collect($m)->flatten()->filter(fn ($v) => is_string($v) && $v !== '')->implode(' — ');
        }

        return filled($m) ? (string) $m : 'HTTP '.$res->status();
    }

    /** مدن طرود في السعودية: [cities_id => [ar, en]]، مخزّنة أسبوعًا لكل بيئة */
    public function cities(): array
    {
        return Cache::remember('torod:cities:'.(int) $this->testMode(), now()->addWeek(), function () {
            $out = [];
            foreach ($this->call('get', 'get-all/regions', ['country_id' => 1])['data'] ?? [] as $r) {
                for ($page = 1; $page <= 20; $page++) {
                    $rows = $this->call('get', 'get-all/cities', ['region_id' => $r['region_id'], 'page' => $page])['data'] ?? [];
                    foreach ($rows as $c) {
                        $out[(int) ($c['cities_id'] ?? $c['id'])] = [(string) ($c['city_name_ar'] ?? ''), (string) ($c['city_name'] ?? '')];
                    }
                    if (count($rows) < 50) {
                        break;
                    }
                }
            }
            if (! $out) {
                throw new ShippingException(__('طرود لم تُرجع قائمة المدن.'));
            }

            return $out;
        });
    }

    public static function normalize(string $city): string
    {
        $c = Str::lower(trim(preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $city)));
        $c = strtr($c, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);
        $c = preg_replace('/^(ال|al[ -]|al-)/u', '', $c);

        return preg_replace('/[^\p{L}\p{N}]+/u', '', $c);
    }

    /** رقم مدينة الطلب في قائمة طرود (بالاسم العربي أو الإنجليزي)، أو null */
    public function cityId(string $city): ?int
    {
        $n = self::normalize($city);
        if ($n === '') {
            return null;
        }
        foreach ($this->cities() as $id => [$ar, $en]) {
            if (self::normalize($ar) === $n || self::normalize($en) === $n) {
                return (int) $id;
            }
        }

        return null;
    }

    protected static function phone(?string $p): string
    {
        $d = preg_replace('/\D/', '', (string) $p);

        return match (true) {
            str_starts_with($d, '966') => $d,
            str_starts_with($d, '05') => '966'.substr($d, 1),
            str_starts_with($d, '5') && strlen($d) === 9 => '966'.$d,
            default => $d,
        };
    }

    private function email(OnlineOrder $order): string
    {
        return $this->emailFor($order->establishment_id);
    }

    protected function emailFor(int $establishmentId): string
    {
        return (string) (User::where('establishment_id', $establishmentId)->whereNotNull('email')->orderBy('id')->value('email')
            ?: 'orders@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'example.com'));
    }

    /** عنوان الاستلام لدى طرود = فرع الطلب، يُسجَّل مرة ويُحفظ رمزه في إعداد الشركة */
    public function warehouse(OnlineOrder $order): string
    {
        $order->loadMissing('branch');

        return $this->warehouseFor($order->branch);
    }

    /** عنوان الاستلام لفرع (إتمام الطلب يسعّر من فرع المتجر قبل وجود الطلب) */
    public function warehouseFor(Branch $b): string
    {
        $env = $this->testMode() ? 'test' : 'live';
        $saved = $this->setting('warehouses', []);
        if ($code = $saved[$env][$b->id] ?? null) {
            return $code;
        }
        $b->loadMissing('establishment');
        $a = $b->sellerAddress();
        $store = $this->carrier->store;
        // طرود ترفض الرقم الفارغ: المتجر ثم الفرع ثم المنشأة ثم أول مستخدم في المنشأة له جوال
        $phone = self::phone($store?->phone ?: ($b->phone ?: ($b->establishment->phone
            ?: User::where('establishment_id', $b->establishment_id)->whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->value('phone'))));
        if ($phone === '') {
            throw new ShippingException(__('أضف رقم جوال للفرع «:name» أو للمنشأة، ليكون رقم التواصل لدى شركة الشحن عند الاستلام.', ['name' => $b->name]));
        }
        $from = ['name' => $b->establishment->displayName(), 'phone' => $phone,
            'city' => (string) ($a['city'] ?? ''), 'address' => Branch::addressLine($a)];
        $code = 'sb'.$b->public_id;
        $body = ['warehouse_name' => mb_substr($from['name'].' — '.$b->name, 0, 90), 'warehouse' => $code, 'contact_name' => mb_substr($from['name'], 0, 90),
            'phone_number' => self::phone($from['phone']), 'email' => $this->emailFor($b->establishment_id)]
            + ($b->lat && $b->lng ? ['type' => 'latlong', 'latitude' => $b->lat, 'longitude' => $b->lng]
                : ['type' => 'address', 'locate_address' => trim($from['address'].'، '.$from['city'].'، السعودية', '، ')]);
        if (! $b->lat && blank($from['address']) && blank($from['city'])) {
            throw new ShippingException(__('أكمل عنوان الفرع «:name» (المدينة والعنوان أو موقع الخريطة) ليكون عنوان الاستلام لدى طرود.', ['name' => $b->name]));
        }
        try {
            $code = (string) ($this->call('post', 'create/address', $body)['data']['warehouse'] ?? $code);
        } catch (ShippingException $e) {
            // مسجّل من قبل (مثلًا بعد حذف الشركة وإعادة إضافتها): يُستعمل رمزه نفسه
            if (! collect($this->call('get', 'address/list')['data'] ?? [])->contains('warehouse', $code)) {
                throw $e;
            }
        }
        $saved[$env][$b->id] = $code;
        $this->carrier->forceFill(['settings' => ['warehouses' => $saved] + ($this->carrier->settings ?? [])])->save();

        return $code;
    }

    /** طلب الشحن لدى طرود (يُنشأ مرة ويُحفظ رقمه في الطلب) */
    public function torodOrder(OnlineOrder $order): string
    {
        if ($order->carrier_ref) {
            return $order->carrier_ref;
        }
        $order->loadMissing('items');
        $cod = $this->cod($order);
        $city = $this->cityId((string) $order->city);
        $body = [
            'name' => mb_substr((string) $order->customer_name, 0, 90), 'email' => $this->email($order), 'phone_number' => self::phone($order->customer_phone),
            'item_description' => mb_substr($order->items->map(fn ($i) => $i->name.' × '.(float) $i->quantity)->implode('، '), 0, 250) ?: $order->number,
            'order_total' => round((float) $order->total, 2), 'payment' => $cod > 0 ? 'COD' : 'Prepaid',
            'weight' => max(1, (int) ceil($this->weight($order))), 'no_of_box' => 1,
        ] + ($city
            ? ['type' => 'address_city', 'city_id' => $city, 'address' => mb_substr((string) $order->address, 0, 250) ?: (string) $order->city]
            : ['type' => 'address', 'locate_address' => mb_substr(trim($order->address.'، '.$order->city.'، السعودية', '، '), 0, 250)]);
        $id = $this->call('post', 'order/create', $body)['data']['order_id'] ?? null;
        if (! $id) {
            throw new ShippingException(__('طرود لم تُرجع رقم الطلب.'));
        }
        $order->forceFill(['carrier_ref' => (string) $id])->save();

        return (string) $id;
    }

    protected function partners(OnlineOrder $order, string $filter): array
    {
        $rows = $this->call('post', 'courier/partners', [
            'order_id' => $this->torodOrder($order), 'warehouse' => $this->warehouse($order),
            'type' => ucfirst($this->setting('type', 'normal')), 'filter_by' => $filter, 'is_insurance' => 0,
        ])['data'] ?? [];

        return self::options($rows);
    }

    /** أسعار طرود بشكل موحّد بلغة الواجهة (الشعار بـ https فقط) */
    protected static function options(mixed $rows): array
    {
        $ar = app()->getLocale() === 'ar';

        return array_values(array_map(fn ($p) => [
            'id' => (string) $p['id'], 'name' => (string) (($ar ? ($p['title_arabic'] ?? null) : null) ?: ($p['title'] ?? $p['method'] ?? $p['id'])),
            'key' => trim(($p['title'] ?? '').' '.($p['title_arabic'] ?? '').' '.($p['method'] ?? '')), // مطابقة الشركة الفعلية (TAS-3388)
            'rate' => (float) ($p['rate'] ?? 0), 'cod_fee' => (float) ($p['cod_fee'] ?? 0),
            'eta' => ($ar ? ($p['approximate_delivery_time_arabic'] ?? null) : null) ?: ($p['approximate_delivery_time'] ?? null),
            'logo' => is_string($p['carrier_logo'] ?? null) && str_starts_with($p['carrier_logo'], 'https://') ? $p['carrier_logo'] : null, 'is_own' => (int) ($p['is_own'] ?? 0),
        ], array_filter((array) $rows, fn ($p) => is_array($p) && isset($p['id']))));
    }

    /**
     * أسعار شركات الشحن دون طلب مسبق (courier/partners/list): من فرع المتجر إلى مدينة العميل بالوزن وقيمة الطلب،
     * مرتبة من الأرخص. المدينة خارج قائمة طرود = خطأ يُعرض للعميل.
     */
    public function rates(Branch $from, string $city, float $weight, float $total, bool $cod): array
    {
        $this->cityId($city) ?? throw new ShippingException(__('لا يصل الشحن إلى «:city» — تأكد من المدينة في العنوان.', ['city' => $city]));

        return $this->ratesFrom($this->warehouseFor($from), $city, $weight, $total, $cod);
    }

    /** الأسعار من عنوان استلام مسجّل لدى طرود (فرع متجر، أو العنوان المرجعي للمنصة في الأسعار الأساسية) */
    public function ratesFrom(string $warehouse, string $city, float $weight, float $total, bool $cod): array
    {
        $cityId = $this->cityId($city) ?? throw new ShippingException(__('لا يصل الشحن إلى «:city» — تأكد من المدينة في العنوان.', ['city' => $city]));
        $rows = $this->call('post', 'courier/partners/list', [
            'warehouse' => $warehouse, 'customer_city_id' => $cityId, 'payment' => $cod ? 'COD' : 'Prepaid',
            'weight' => max(1, (int) ceil($weight)), 'order_total' => (int) ceil($total), 'no_of_box' => 1,
            'type' => ucfirst($this->setting('type', 'normal')), 'filter_by' => 'cheapest', 'is_insurance' => 0,
        ])['data'] ?? [];

        return collect(self::options($rows))->sortBy(fn ($o) => $o['rate'] + $o['cod_fee'])->values()->all();
    }

    public function quotes(OnlineOrder $order): array
    {
        $mode = $this->setting('courier', 'cheapest');

        return $this->partners($order, $mode === 'fastest' ? 'fastest' : 'cheapest');
    }

    public function create(OnlineOrder $order): array
    {
        $mode = $this->setting('courier', 'cheapest');
        $list = $this->partners($order, $mode === 'fastest' ? 'fastest' : 'cheapest');
        if (! $list) {
            throw new ShippingException(__('لا توجد شركة شحن متاحة لدى طرود لهذا الطلب (المدينة أو الوزن).'));
        }
        if ($this->service !== null) {
            $pick = collect($list)->firstWhere('id', $this->service) ?? throw new ShippingException(__('شركة الشحن المختارة لم تعد متاحة — حدّث الأسعار واختر من جديد.'));
        } elseif ($mode === 'manual') {
            throw new ShippingException(__('اختر شركة الشحن من الأسعار.'));
        } else {
            $pick = $list[0]; // مرتبة من طرود حسب المعيار
        }
        $data = $this->call('post', 'order/ship/process', [
            'order_id' => $order->carrier_ref, 'warehouse' => $this->warehouse($order), 'type' => $this->setting('type', 'normal'),
            'courier_partner_id' => $pick['id'], 'is_own' => $pick['is_own'], 'is_insurance' => 0,
        ])['data'] ?? [];
        if (empty($data['tracking_id'])) {
            throw new ShippingException(__('طرود لم تُرجع رقم التتبع.'));
        }

        return ['awb' => (string) $data['tracking_id'], 'service' => $pick['name'], 'cost' => $pick['rate'] + $pick['cod_fee']] + $this->label($data['aws_label'] ?? null);
    }

    /** ملف البوليصة: يُنزَّل ويُحفظ محليًا للمعاينة والطباعة، وإلا يبقى الرابط */
    private function label(?string $url): array
    {
        if (! $url || ! str_starts_with($url, 'https://')) {
            return [];
        }
        try {
            $res = Http::withToken($this->token())->timeout(30)->get($url);
            if ($res->successful() && str_starts_with($res->body(), '%PDF')) {
                return ['label' => $res->body(), 'label_url' => $url];
            }
        } catch (ConnectionException) {
        }

        return ['label_url' => $url];
    }

    public function track(string $awb): array
    {
        $data = $this->call('post', 'order/track', ['tracking_id' => $awb])['data'] ?? [];
        // الحدث لدى طرود: event_time («Dec 14, 2026 08:01 PM» بتوقيت السعودية) وevent_desc، و«status» عام (Shipped) لا يصلح نصًا (BUG-4247)
        $events = collect($data['tracking_data'] ?? [])->filter(fn ($e) => is_array($e))->map(fn ($e) => [
            'at' => self::time($e['event_time'] ?? $e['date_time'] ?? $e['date'] ?? $e['created_at'] ?? null),
            'text' => trim((string) ($e['torod_description_ar'] ?? $e['event_desc'] ?? $e['description'] ?? $e['status_code'] ?? $e['status'] ?? $e['current_status'] ?? '')),
            'city' => $e['city'] ?? $e['location'] ?? null,
        ])->filter(fn ($e) => $e['text'] !== '')->sortBy(fn ($e) => (string) $e['at'])->values()->all();
        if (! $events && filled($data['current_status'] ?? null)) {
            $events = [['at' => now()->toIso8601String(), 'text' => (string) $data['current_status']]];
        }

        return ['status' => filled($data['shipment_status'] ?? null) ? self::status((string) $data['shipment_status']) : null, 'events' => $events];
    }

    /** وقت حدث من طرود (بلا منطقة زمنية = توقيت السعودية) بصيغة ISO لترتيب السجل وعرضه؛ null إن لم يُفهم */
    public static function time(mixed $v): ?string
    {
        if (! is_string($v) || trim($v) === '') {
            return null;
        }
        try {
            return Carbon::parse($v, 'Asia/Riyadh')->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    /** حالة طرود (مثل READY_FOR_PICKUP وIN_TRANSIT وDELIVERED) → الحالة الموحدة؛ null للإلغاء */
    public static function status(string $s): ?string
    {
        $s = strtoupper(str_replace([' ', '-'], '_', trim($s)));

        return match (true) {
            str_contains($s, 'CANCEL') => null,
            str_contains($s, 'RETURN') || str_contains($s, 'RTO') => 'returned',
            str_contains($s, 'UNDELIVER') || str_contains($s, 'NOT_DELIVER') || str_contains($s, 'FAIL') || str_contains($s, 'EXCEPTION') => 'failed',
            str_contains($s, 'OUT_FOR_DELIVERY') => 'out_for_delivery',
            str_contains($s, 'DELIVERED') => 'delivered',
            str_contains($s, 'PICKED') || str_contains($s, 'SHIPPED') => 'picked_up',
            in_array($s, ['PENDING', 'CREATED', 'NEW', 'READY_FOR_PICKUP', 'PICKUP_SCHEDULED', 'PROCESSING'], true) => 'created',
            default => 'in_transit',
        };
    }

    public function cancellable(): bool
    {
        return true;
    }

    public function cancel(OnlineOrder $order): void
    {
        $this->call('post', 'shipments/cancel', ['tracking_or_order_id' => $order->awb ?: $order->carrier_ref]);
    }

    /** كل شركات الشحن المتاحة عبر طرود لحساب المتجر (get-all/courier/partners) */
    public function catalog(): array
    {
        return array_values(array_map(fn ($p) => [
            'id' => (string) ($p['id'] ?? ''), 'name' => (string) ($p['title'] ?? $p['method'] ?? ''), 'name_ar' => (string) ($p['title_arabic'] ?? ''),
            'logo' => is_string($p['carrier_logo'] ?? null) && str_starts_with($p['carrier_logo'], 'https://') ? $p['carrier_logo'] : null,
            'eta' => $p['approximate_delivery_time'] ?? null, 'eta_ar' => $p['approximate_delivery_time_arabic'] ?? null,
            'pickup' => strtolower((string) ($p['pickup_status'] ?? '')) === 'yes',
        ], array_filter((array) ($this->call('get', 'get-all/courier/partners')['data'] ?? []), 'is_array')));
    }

    /** فحص الربط من الإعداد: الدخول وعدد المدن، وتُحفظ قائمة شركات الشحن المتاحة لتظهر للتاجر */
    public function check(): array
    {
        Cache::forget($this->tokenKey());
        $this->token();
        $partners = $this->catalog();
        $this->carrier->forceFill(['settings' => ['partners' => $partners, 'checked_at' => now()->toIso8601String()] + ($this->carrier->settings ?? [])])->save();

        return ['cities' => count($this->cities()), 'partners' => count($partners)];
    }
}
