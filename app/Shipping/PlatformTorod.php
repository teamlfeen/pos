<?php

namespace App\Shipping;

use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\PlatformCarrier;
use App\Models\PlatformSetting;
use App\Models\ShippingCarrier;
use App\Models\StoreWalletEntry;
use App\Platform\ServiceBalance;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * شحن لفين (TAS-2858): طرود بحساب المنصة، فيفعّله المتجر دون مفاتيح. العميل يرى في إتمام الطلب شركات الشحن الفعلية
 * (ناجز، أدوار، برق…) بسعرها لمدينته ووزن طلبه + هامش المتجر، والبوليصة بالشركة التي اختارها.
 * تكلفة كل شحنة على المتجر: حركة «شحن» في محفظة مدفوعاته تُخصم في التسوية، وتُرد إذا أُلغيت الشحنة قبل استلامها.
 * المفاتيح في لوحة المنصة (PlatformSetting «torod»: client_id وclient_secret مشفّران، وtest_mode، وقائمة الشركات).
 */
class PlatformTorod extends Torod
{
    public const CODE = 'sabeel';

    public static function settings(): array
    {
        return PlatformSetting::get('torod');
    }

    /** حساب المنصة جاهز: مفاتيح محفوظة ولم يوقفه المشرف */
    public static function enabled(): bool
    {
        $s = self::settings();

        return filled($s['client_id'] ?? null) && filled($s['client_secret'] ?? null) && ($s['active'] ?? true);
    }

    /** ربط المتاجر طرود بحساباتها الخاصة (تكامل): مسموح ما لم يوقفه المشرف */
    public static function ownAllowed(): bool
    {
        return (bool) (self::settings()['own'] ?? true);
    }

    /** سائق لحساب المنصة نفسه (فحص الربط من لوحة المنصة) */
    public static function platform(): self
    {
        return new self(new ShippingCarrier(['code' => self::CODE]));
    }

    /** قبل تغيير المفاتيح أو البيئة: يُنسى رمز الدخول المخزّن */
    public static function flushToken(): void
    {
        Cache::forget(self::platform()->tokenKey());
    }

    protected function cred(string $key, ?string $default = null): ?string
    {
        $v = self::settings()[$key] ?? null;
        if (! filled($v)) {
            return $default;
        }
        try {
            return Crypt::decryptString($v);
        } catch (DecryptException) {
            return $default;
        }
    }

    protected function testMode(): bool
    {
        return (bool) (self::settings()['test_mode'] ?? true);
    }

    protected function account(): string
    {
        return 'platform';
    }

    protected function missingKeys(): string
    {
        return __('شحن لفين غير متاح الآن — تواصل مع دعم المنصة.');
    }

    /** الشركة التي اختارها العميل؛ وإلا (طلب قديم) الأرخص */
    protected function setting(string $key, mixed $default = null): mixed
    {
        return $key === 'courier' ? 'cheapest' : parent::setting($key, $default);
    }

    /** بريد المنصة لدى طرود وشركات الشحن (الحساب حساب المنصة، فلا يُرسل بريد التاجر ولا العميل فتُنشأ به حسابات لدى الشركات) */
    public static function contactEmail(): string
    {
        return (string) (config('platform.support_email') ?: 'orders@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'example.com'));
    }

    protected function emailFor(int $establishmentId): string
    {
        return self::contactEmail();
    }

    /**
     * عنوان استلام مرجعي للمنصة في مدينة (الأسعار الأساسية في لوحة المنصة): يُسجَّل لدى طرود مرة لكل بيئة ومدينة،
     * باسم المنصة وجوال دعمها (وإلا جوال أول مشرف)، ولا تُشحن منه طلبات.
     */
    public static function referenceWarehouse(string $city): string
    {
        $env = (self::settings()['test_mode'] ?? true) ? 'test' : 'live';
        $slug = substr(md5(self::normalize($city)), 0, 10);
        if ($code = self::settings()['ref_warehouses'][$env][$slug] ?? null) {
            return $code;
        }
        $phone = self::phone(config('platform.support_phone') ?: \App\Models\PlatformAdmin::whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->value('phone'));
        if ($phone === '') {
            throw new ShippingException(__('أضف رقم جوال لحسابك في المنصة (أو جوال دعم المنصة) ليكون رقم التواصل في العنوان المرجعي لدى طرود.'));
        }
        $me = self::platform();
        $code = 'lfref'.$slug;
        $body = ['warehouse_name' => mb_substr(\App\Support\Brand::name().' — '.__('عنوان مرجعي للأسعار').' — '.$city, 0, 90), 'warehouse' => $code,
            'contact_name' => \App\Support\Brand::name(), 'phone_number' => $phone,
            'email' => self::contactEmail(),
            'type' => 'address', 'locate_address' => $city.'، السعودية'];
        try {
            $code = (string) ($me->call('post', 'create/address', $body)['data']['warehouse'] ?? $code);
        } catch (ShippingException $e) {
            if (! collect($me->call('get', 'address/list')['data'] ?? [])->contains('warehouse', $code)) {
                throw $e; // مسجّل من قبل: يُستعمل رمزه نفسه
            }
        }
        $s = self::settings();
        $s['ref_warehouses'][$env][$slug] = $code;
        PlatformSetting::put('torod', $s);

        return $code;
    }

    /** شعار الشركة للعميل (TAS-3791): شعارها الرسمي من موقعنا أولًا، ثم رابط طرود، ثم اسمها المكتوب */
    public static function logoFor(array $rate): ?string
    {
        $code = BaseRates::codeFor((string) $rate['name']);

        return ($code ? Carriers::localLogo($code, true) : null) ?: (($rate['logo'] ?? null) ?: ($code ? Carriers::localLogo($code) : null));
    }

    /** فحص المنصة: تُحفظ قائمة الشركات في إعدادها لتظهر للمشرف وللمتاجر */
    public function check(): array
    {
        Cache::forget($this->tokenKey());
        $partners = $this->catalog();
        PlatformSetting::put('torod', ['partners' => $partners, 'checked_at' => now()->toIso8601String()] + self::settings());

        return ['cities' => count($this->cities()), 'partners' => count($partners)];
    }

    /** نفاد رصيد المنصة: يُسجَّل للمشرف، والمتجر يُحال إلى دعم المنصة */
    protected function walletMessage(): string
    {
        self::walletEmpty();

        return __('شحن لفين متوقف مؤقتًا — تواصل مع دعم المنصة.');
    }

    /** أول رفض لنفاد الرصيد يُسجَّل (مرة) ويظهر تنبيهًا في لوحة الشحن حتى تنجح الأسعار من جديد */
    public static function walletEmpty(?bool $empty = true): void
    {
        $s = self::settings();
        if ($empty && empty($s['wallet_empty_at'])) {
            Log::warning('Torod platform wallet is empty: customers cannot get shipping rates.');
            PlatformSetting::put('torod', ['wallet_empty_at' => now()->toIso8601String()] + $s);
        } elseif (! $empty && ! empty($s['wallet_empty_at'])) {
            PlatformSetting::put('torod', ['wallet_empty_at' => null] + $s);
        }
    }

    /**
     * خيارات الشحن للعميل: كل شركة بسعرها للعميل (تكلفة طرود + هامش المتجر، ومجاني فوق حد المتجر)، مخزّنة 10 دقائق.
     *
     * @return array{options: list<array{id:string, name:string, logo:?string, eta:?string, cost:float, fee:float}>, error: ?string}
     */
    public static function quote(ShippingCarrier $carrier, ?string $city, float|Load $pieces, float $subtotal, bool $cod): array
    {
        $city = trim((string) $city);
        if ($city === '') {
            return ['options' => [], 'error' => null];
        }
        $store = $carrier->store ?? OnlineStore::find($carrier->online_store_id);
        $weight = $carrier->weightFor($pieces);
        $key = 'torod:rates:'.md5(implode('|', [(int) (self::settings()['test_mode'] ?? true), $carrier->id, $store->branch_id, Torod::normalize($city), (int) ceil($weight), (int) ceil($subtotal), (int) $cod, ($carrier->settings['type'] ?? 'normal'), app()->getLocale()]));
        try {
            $rates = self::onlyEnabled(Cache::remember($key, now()->addMinutes(10), fn () => (new self($carrier))->rates($store->branch, $city, $weight, $subtotal, $cod)));
        } catch (ShippingException $e) {
            // رصيد المنصة لدى طرود شأن داخلي: العميل يرى رسالة عامة
            return ['options' => [], 'error' => $e->getCode() === ShippingException::WALLET ? __('تعذّر جلب أسعار الشحن الآن — حاول بعد قليل.') : $e->getMessage()];
        } catch (ConnectionException) {
            return ['options' => [], 'error' => __('تعذّر جلب أسعار الشحن الآن — حاول بعد قليل.')];
        }
        self::walletEmpty(false);
        $free = $carrier->free_over !== null && $subtotal >= (float) $carrier->free_over;
        $margin = (float) ($carrier->settings['margin'] ?? 0);

        return ['options' => array_map(fn ($r) => [
            'id' => $r['id'], 'name' => $r['name'], 'logo' => self::logoFor($r), 'eta' => $r['eta'],
            'cost' => round($r['rate'] + $r['cod_fee'], 2), 'fee' => $free ? 0.0 : round(max(0, $r['rate'] + $r['cod_fee'] + $margin), 2),
        ], $rates), 'error' => $rates ? null : __('لا توجد شركة شحن تصل إلى «:city» لهذا الطلب.', ['city' => $city])];
    }

    /**
     * الربط السابق «كل شركات الشحن المتاحة» (طلب حسن 21/12): لا يظهر للعميل ولا يُشحن إلا بالشركات التي فعّلتها المنصة
     * للتجار في لوحة الشحن (platform_carriers)، لا بكل شركات حساب المنصة لدى طرود.
     */
    public static function onlyEnabled(array $options): array
    {
        $codes = PlatformCarrier::catalog()->pluck('code')->all();

        return array_values(array_filter($options, fn ($o) => in_array(BaseRates::codeFor(($o['key'] ?? '').' '.$o['name']), $codes, true)));
    }

    /** شحنة متجر على الربط السابق: من الشركات المفعّلة فقط (فحص المنصة نفسها يرى الكل) */
    protected function partners(OnlineOrder $order, string $filter): array
    {
        $list = parent::partners($order, $filter);

        return $this->carrier->exists && $this->carrier->code === self::CODE ? self::onlyEnabled($list) : $list;
    }

    /**
     * تكلفة الشحنة على المتجر بعد إنشاء البوليصة: من رصيد الخدمات أولًا (TAS-3762)، والباقي من محفظة مدفوعاته (متاح فورًا للتسوية).
     */
    public static function charge(OnlineOrder $order, float $cost): void
    {
        if ($cost <= 0) {
            return;
        }
        $label = mb_substr(__('شحن الطلب :n — :c :awb', ['n' => $order->number, 'c' => $order->carrier_service, 'awb' => $order->awb]), 0, 160);
        $rest = round($cost - ServiceBalance::chargeShipment($order->establishment_id, $order->id, round($cost, 2), $label), 2);
        if ($rest > 0) {
            StoreWalletEntry::create(['establishment_id' => $order->establishment_id, 'online_order_id' => $order->id, 'kind' => 'shipping', 'amount' => -$rest,
                'available_at' => now(), 'description' => $label]);
        }
    }

    /** إلغاء الشحنة قبل استلامها: تُرد تكلفتها لمصدرها، رصيد الخدمات أو محفظة المدفوعات (طرود ترد المبلغ لحساب المنصة) */
    public static function refund(OnlineOrder $order): void
    {
        ServiceBalance::refundShipment($order->id, __('رد تكلفة شحنة ملغاة — الطلب :n', ['n' => $order->number]));
        $net = (float) StoreWalletEntry::where('online_order_id', $order->id)->whereIn('kind', ['shipping', 'ship_void'])->sum('amount');
        if ($net < -0.004) {
            StoreWalletEntry::create(['establishment_id' => $order->establishment_id, 'online_order_id' => $order->id, 'kind' => 'ship_void', 'amount' => round(-$net, 2),
                'available_at' => now(), 'description' => mb_substr(__('رد تكلفة شحنة ملغاة — الطلب :n', ['n' => $order->number]), 0, 160)]);
        }
    }
}
