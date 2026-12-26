<?php

namespace App\Shipping;

use App\Models\Branch;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\PlatformCarrier;
use App\Models\ShippingCarrier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;

/**
 * شركة شحن فعلية (سمسا، أرامكس، برق…) يشحن لها المتجر «عبر حساب المنصة» دون عقد (TAS-3388).
 * خلف الكواليس: تُطلب أسعار هذه الشركة من كل مزود وسيط مفعّل (طرود، OTO) ويُختار الأرخص، والعميل والتاجر يريان الشركة فقط.
 * المزود الفائز يُحفظ مع الطلب في courier_id بصيغة «مزود:رقم الخيار لديه»، فالبوليصة والتتبع والإلغاء لديه.
 * السعر للعميل: سعر الشركة الفعلي + هامش المتجر (pricing=live)، أو جدول المتجر الثابت (pricing=fixed).
 */
class PlatformCompany extends Carrier
{
    /**
     * أرخص سعر للشركة لمدينة العميل ووزن السلة بين المزودين، مخزّن 10 دقائق.
     *
     * @return array{options: list<array{id:string, name:string, logo:?string, eta:?string, cost:float, fee:float}>, error: ?string}
     */
    public static function quote(ShippingCarrier $carrier, ?string $city, float|Load $pieces, float $subtotal, bool $cod): array
    {
        $city = trim((string) $city);
        if ($city === '') {
            return ['options' => [], 'error' => null];
        }
        if (! $carrier->covers($city)) {
            return ['options' => [], 'error' => __('«:name» لا تصل إلى «:city».', ['name' => $carrier->publicName(), 'city' => $city])];
        }
        $store = $carrier->store ?? OnlineStore::find($carrier->online_store_id);
        $weight = $carrier->weightFor($pieces);
        $best = self::best($carrier, $store->branch, $city, $weight, $subtotal, $cod);
        if (! $best) {
            return ['options' => [], 'error' => __('«:name» لا تصل إلى «:city» لهذا الطلب — اختر طريقة توصيل أخرى.', ['name' => $carrier->publicName(), 'city' => $city])];
        }
        $free = $carrier->free_over !== null && $subtotal >= (float) $carrier->free_over;
        $fee = ($carrier->settings['pricing'] ?? 'live') === 'fixed' ? $carrier->rateFor($subtotal, $weight)
            : ($free ? 0.0 : round(max(0, $best['cost'] + (float) ($carrier->settings['margin'] ?? 0)), 2));

        return ['options' => [['id' => $best['id'], 'name' => $carrier->publicName(), 'logo' => Carriers::localLogo($carrier->code, true) ?: ($best['logo'] ?: Carriers::localLogo($carrier->code)), 'eta' => $carrier->eta ?: $best['eta'], 'locker' => in_array($carrier->code, Carriers::LOCKERS, true), 'cost' => $best['cost'], 'fee' => $fee]], 'error' => null];
    }

    /** الأرخص للشركة بين المزودين المفعّلين: [id = مزود:خيار، cost، eta، logo] أو null */
    public static function best(ShippingCarrier $carrier, Branch $from, string $city, float $weight, float $total, bool $cod): ?array
    {
        $key = 'ship:best:'.md5(implode('|', [$carrier->id, $carrier->code, $from->id, Torod::normalize($city), (int) ceil($weight), (int) ceil($total), (int) $cod, ($carrier->settings['type'] ?? 'normal'), implode(',', array_keys(Carriers::providers())), app()->getLocale()]));

        return Cache::remember($key, now()->addMinutes(10), function () use ($carrier, $from, $city, $weight, $total, $cod) {
            $best = null;
            foreach (Carriers::providers() as $name => $cls) {
                try {
                    $rows = (new $cls($carrier))->rates($from, $city, $weight, $total, $cod);
                } catch (ShippingException|ConnectionException) {
                    continue; // مزود لا يصل أو متعطل: يكمل غيره
                }
                foreach ($rows as $r) {
                    $cost = round($r['rate'] + $r['cod_fee'], 2);
                    if (Carriers::matches($carrier->code, ($r['key'] ?? '').' '.$r['name']) && ($best === null || $cost < $best['cost'])) {
                        $best = ['id' => $name.':'.$r['id'], 'cost' => $cost, 'eta' => $r['eta'], 'logo' => $r['logo']];
                    }
                }
            }

            return $best;
        });
    }

    /** المزود ورقم الخيار لديه من «مزود:رقم» */
    private function pick(OnlineOrder $order): array
    {
        [$p, $id] = array_pad(explode(':', (string) ($this->service ?? $order->courier_id), 2), 2, null);
        if (! isset(Carriers::PROVIDERS[$p]) || ! $id || ! Carriers::PROVIDERS[$p]::enabled()) {
            // طلب بسعر ثابت أو مزود أُوقف: الأرخص الآن
            $order->loadMissing('branch');
            $best = self::best($this->carrier, $order->branch, (string) $order->city, $this->weight($order), (float) $order->subtotal, $this->cod($order) > 0)
                ?? throw new ShippingException(__('«:name» لا تصل إلى «:city» لهذا الطلب الآن.', ['name' => $this->carrier->publicName(), 'city' => (string) $order->city]));
            [$p, $id] = explode(':', $best['id'], 2);
            $order->forceFill(['courier_id' => $best['id']])->save();
        }

        return [$p, $id];
    }

    private function provider(string $p): Carrier
    {
        $cls = Carriers::PROVIDERS[$p] ?? throw new ShippingException(__('تعذّر إنشاء الشحنة — تواصل مع دعم المنصة.'));

        return new $cls($this->carrier);
    }

    /** مزود شحنة قائمة */
    private function providerOf(OnlineOrder $order): Carrier
    {
        return $this->provider(explode(':', (string) $order->courier_id, 2)[0] ?: 'torod');
    }

    public function create(OnlineOrder $order): array
    {
        $order->loadMissing('branch');
        [$p, $id] = $this->pick($order);
        try {
            $res = $this->provider($p)->choose($id)->create($order);
        } catch (ShippingException $e) {
            // رسالة المزود تُعرض باسم الشركة الفعلية، بلا اسم المنصة الوسيطة
            throw new ShippingException(__('تعذّر إنشاء الشحنة لدى :name: :msg', ['name' => $this->carrier->publicName(), 'msg' => self::clean($e->getMessage())]), $e->getCode());
        }

        if (! isset($res['cost'])) {
            // OTO لا تُرجع التكلفة مع البوليصة: سعر الخيار نفسه من آخر تسعير
            $best = self::best($this->carrier, $order->branch, (string) $order->city, $this->weight($order), (float) $order->subtotal, $this->cod($order) > 0);
            $res['cost'] = $best && $best['id'] === $p.':'.$id ? $best['cost'] : null;
        }

        $res['provider_cost'] = $res['cost']; // تكلفة المزود نفسها لحساب ربح المنصة (TAS-3962)
        // شركة من قائمة المنصة (TAS-3723): التاجر يدفع سعر المنصة المعلن لا تكلفة المزود
        if ($this->carrier->fromCatalog() && ($pc = PlatformCarrier::for($this->carrier->code))) {
            $res['cost'] = $pc->costFor($this->weight($order));
        }

        return ['service' => $this->carrier->publicName()] + $res;
    }

    public static function clean(string $msg): string
    {
        $msg = preg_replace('/^(طرود|torod|oto)\s*:\s*/iu', '', $msg);

        return trim(preg_replace('/(طرود|\btorod\b|\boto\b)/iu', __('مزود الشحن'), $msg));
    }

    public function track(string $awb): array
    {
        $order = OnlineOrder::where('shipping_carrier_id', $this->carrier->id)->where('awb', $awb)->first();

        return $order ? $this->providerOf($order)->track($awb) : ['status' => null, 'events' => []];
    }

    public function cancellable(): bool
    {
        return true;
    }

    public function cancel(OnlineOrder $order): void
    {
        $this->providerOf($order)->cancel($order);
    }
}
