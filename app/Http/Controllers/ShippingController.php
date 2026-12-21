<?php

namespace App\Http\Controllers;

use App\Models\OnlineStore;
use App\Models\PlatformCarrier;
use App\Models\ShippingCarrier;
use App\Shipping\BaseRates;
use App\Shipping\Carriers;
use App\Support\SaudiCities;
use App\Support\StoreNav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * «الإعدادات ← الشحن والتوصيل» (TAS-3723، طلب حسن 21/12): قسم مستقل للمنشأة لا تابع للمتجر الإلكتروني.
 * شركات الشحن من قائمة المنصة: التاجر يفعّل ما يتعامل معه منها ويحدد سعر بيعه، وتكلفة كل شحنة سعر المنصة من محفظة مدفوعاته.
 * والتفعيل يسري على متاجر المنشأة كلها (سطر ShippingCarrier لكل متجر عبر حساب المنصة بسعر ثابت)، ومناطق التوصيل لكل متجر تختار شركاتها.
 */
class ShippingController extends Controller
{
    public function zones(Request $request): View
    {
        return $this->index($request, 'zones');
    }

    public function index(Request $request, string $tab = 'carriers'): View
    {
        $u = $request->user();
        $stores = $this->stores($u->establishment_id);
        $store = StoreNav::current($u);
        $store?->load('zones');
        $catalog = PlatformCarrier::catalog();
        $mine = $this->rows($stores)->groupBy('code');

        return view('shipping.index', [
            'tab' => $tab,
            'stores' => $stores,
            'store' => $store,
            'catalog' => $catalog,
            // سطر المتجر الأول يمثل إعداد المنشأة (التفعيل والسعر نفسه في كل المتاجر)
            'mine' => $mine->map(fn (Collection $rows) => $rows->firstWhere('is_active', true) ?? $rows->first()),
            'ownRows' => $this->rows($stores)->reject->fromCatalog()->where('is_active', true)->values(),
            'storeCarriers' => $store ? $store->shippingCarriers()->where('is_active', true)->get() : collect(),
            'ready' => Carriers::providers() !== [],
            'logos' => BaseRates::logos(),
        ]);
    }

    /** تفعيل شركة من قائمة المنصة أو تعديل سعرها، لكل متاجر المنشأة */
    public function save(Request $request, PlatformCarrier $carrier): RedirectResponse
    {
        abort_unless($carrier->is_active && isset(Carriers::MATCH[$carrier->code]), 404);
        $data = $request->validate([
            'price' => ['required', 'numeric', 'min:0', 'max:10000'],
            'price_per_kg' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'free_over' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'eta' => ['nullable', 'string', 'max:40'],
            'cities' => ['nullable', 'array', 'max:100'],
            'cities.*' => ['string', 'distinct', Rule::in(array_keys(SaudiCities::LIST))],
        ], [], ['price' => __('سعر البيع')]);
        $stores = $this->stores($request->user()->establishment_id);
        if ($stores->isEmpty()) {
            return back()->with('error', __('أنشئ متجرًا إلكترونيًا أولًا: شركات الشحن تظهر لعملائه في إتمام الطلب.'));
        }
        if (! Carriers::providers()) {
            return back()->with('error', __('الشحن عبر المنصة غير متاح الآن — تواصل مع دعم المنصة.'));
        }
        // ربط سابق بحساب التاجر لدى الشركة نفسها لا يُستبدل بصمت
        $own = $this->rows($stores)->where('code', $carrier->code)->first(fn (ShippingCarrier $c) => ! $c->viaPlatform() && $c->is_active);
        if ($own) {
            return back()->with('error', __('«:name» مربوطة بحسابك لدى الشركة في «:store». أوقف ذلك الربط أولًا من صفحة شحن المتجر.', ['name' => $carrier->name(), 'store' => $own->store->name]));
        }
        $cities = array_values(array_intersect(array_keys(SaudiCities::LIST), $data['cities'] ?? []));
        $blocked = [];
        foreach ($stores as $store) {
            $row = $store->shippingCarriers()->where('code', $carrier->code)->first();
            $settings = ['via' => 'platform', 'pricing' => 'fixed', 'catalog' => true, 'type' => 'normal', 'cities' => $cities]
                + array_intersect_key($row?->settings ?? [], ['platform_stopped' => 1]);
            $values = [
                'base_fee' => round((float) $data['price'], 2), 'base_weight' => (float) $carrier->base_weight,
                'per_kg' => round((float) ($data['price_per_kg'] ?? $carrier->price_per_kg), 2),
                'free_over' => $data['free_over'] ?? null, 'eta' => $data['eta'] ?? $carrier->eta,
                'credentials' => null, 'settings' => $settings, 'test_mode' => false, 'is_active' => true,
            ];
            $row ? $row->update($values) : $store->shippingCarriers()->create($values + ['establishment_id' => $store->establishment_id, 'code' => $carrier->code, 'item_weight' => 0.5]);
            // الشركات تظهر للعميل بإضافة الشحن في المتجر
            if (! in_array('store_shipping', $store->addons ?? \App\Support\Addons::STORE_DEFAULT, true)) {
                ($why = StoreAddonController::cannotEnable($store, 'store_shipping')) ? $blocked[] = $why : StoreAddonController::setAddon($store, 'store_shipping', true);
            }
        }

        $msg = __('فُعّلت :name بسعر :price ر.س للشحنة.', ['name' => $carrier->name(), 'price' => number_format((float) $data['price'], 2)]);

        return redirect()->route('shipping.index')->with('status', $msg)->with('warning', $blocked ? $blocked[0] : null);
    }

    /** إيقاف الشركة في كل المتاجر: لا تظهر للعميل، والشحنات القائمة تكمل */
    public function disable(Request $request, PlatformCarrier $carrier): RedirectResponse
    {
        $this->rows($this->stores($request->user()->establishment_id))->where('code', $carrier->code)->filter->fromCatalog()->each->update(['is_active' => false]);

        return redirect()->route('shipping.index')->with('status', __('أُوقفت :name: لا تظهر لعملائك، والشحنات القائمة تكمل.', ['name' => $carrier->name()]));
    }

    /** إيقاف كل شركات نوع خدمة (مفتاح البطاقة في الصفحة) */
    public function disableService(Request $request, string $service): RedirectResponse
    {
        $codes = PlatformCarrier::catalog()->filter(fn (PlatformCarrier $c) => $c->serviceKey() === $service)->pluck('code')->all();
        $this->rows($this->stores($request->user()->establishment_id))->whereIn('code', $codes)->filter->fromCatalog()->each->update(['is_active' => false]);

        return redirect()->route('shipping.index')->with('status', __('أُوقف :name: لا تظهر شركاته لعملائك، والشحنات القائمة تكمل.', ['name' => PlatformCarrier::serviceName($service)]));
    }

    private function stores(int $est): Collection
    {
        return OnlineStore::where('establishment_id', $est)->shops()->orderBy('id')->get();
    }

    /** شركات متاجر المنشأة */
    private function rows(Collection $stores): Collection
    {
        return ShippingCarrier::whereIn('online_store_id', $stores->pluck('id'))->orderBy('online_store_id')->get()
            ->each(fn (ShippingCarrier $c) => $c->setRelation('store', $stores->firstWhere('id', $c->online_store_id)));
    }
}
