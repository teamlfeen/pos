<?php

namespace App\Http\Controllers;

use App\Models\OnlineStore;
use App\Models\PlatformCarrier;
use App\Models\ShippingCarrier;
use App\Models\User;
use App\Notifications\CarrierEnabled;
use App\Courier\Merchants;
use App\Shipping\BaseRates;
use App\Shipping\Carriers;
use App\Shipping\LfeenCourier;
use App\Shipping\ShippingException;
use App\Support\SaudiCities;
use App\Support\StoreNav;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
            'mine' => $mine->map(fn (Collection $rows) => ($rows = $rows->filter->inSettings())->firstWhere('is_active', true) ?? $rows->first())->filter(),
            // ربط سابق يبقى يعمل ولا يُضاف جديدًا: حساب التاجر لدى طرود، والشركة التجريبية، والربط القديم قبل ترحيله
            'legacyRows' => $this->rows($stores)->reject->inSettings()->reject(fn (ShippingCarrier $c) => $c->code === LfeenCourier::CODE || isset($c->settings['migrated_at']))->values(),
            'courier' => $this->rows($stores)->where('code', LfeenCourier::CODE)->first(),
            'storeCarriers' => $store ? $store->shippingCarriers()->where('is_active', true)->get() : collect(),
            'ready' => Carriers::providers() !== [],
            'logos' => BaseRates::logos(),
        ]);
    }

    /**
     * تفعيل شركة من قائمة المنصة أو تعديلها، لكل متاجر المنشأة، بإحدى ثلاث طرق ربط (TAS-3760):
     * platform = عبر لفين بسعر المنصة من المحفظة، contract = عقد التاجر ومفاتيح حسابه (إن سمحت المنصة)، manual = رقم البوليصة يدويًا.
     */
    public function save(Request $request, PlatformCarrier $carrier): RedirectResponse
    {
        abort_unless($carrier->is_active && isset(Carriers::MATCH[$carrier->code]), 404);
        $via = (string) $request->input('via', 'platform');
        $fields = Carriers::LIST[$carrier->code][2] ?? [];
        $stores = $this->stores($request->user()->establishment_id);
        $saved = $this->rows($stores)->where('code', $carrier->code)->first(fn (ShippingCarrier $c) => $c->connection() === 'contract' && $c->credentials);
        $data = $request->validate([
            'via' => ['nullable', Rule::in(['platform', 'contract', 'manual'])],
            'price' => ['required', 'numeric', 'min:0', 'max:10000'],
            'price_per_kg' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'free_over' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'eta' => ['nullable', 'string', 'max:40'],
            'cities' => ['nullable', 'array', 'max:100'],
            'cities.*' => ['string', 'distinct', Rule::in(array_keys(SaudiCities::LIST))],
            'credentials' => ['nullable', 'array'],
            'credentials.*' => ['nullable', 'string', 'max:255'],
        ], [], ['price' => __('سعر البيع')]);
        if ($stores->isEmpty()) {
            return back()->with('error', __('أنشئ متجرًا إلكترونيًا أولًا: شركات الشحن تظهر لعملائه في إتمام الطلب.'));
        }
        if ($via === 'platform' && ! Carriers::providers()) {
            return back()->with('error', __('الشحن عبر المنصة غير متاح الآن — تواصل مع دعم المنصة.'));
        }
        if ($via === 'contract' && ! PlatformCarrier::contractAllowed($carrier->code)) {
            return back()->with('error', __('ربط حسابك الخاص مع :name غير متاح الآن. اختر «عبر لفين» أو «يدوي».', ['name' => $carrier->name()]));
        }
        // ربط أُعدّ من صفحة المتجر قبل دمجها لا يُستبدل بصمت: يُدار من «ربط سابق»
        $old = $this->rows($stores)->where('code', $carrier->code)->first(fn (ShippingCarrier $c) => ! $c->inSettings() && ! $c->viaPlatform() && $c->is_active);
        if ($old) {
            return back()->with('error', __('«:name» مربوطة بحسابك لدى الشركة في «:store». أوقف ذلك الربط أولًا من «ربط سابق» أسفل الصفحة.', ['name' => $carrier->name(), 'store' => $old->store->name]));
        }
        // مفاتيح العقد: الحقل الفارغ يُبقي المحفوظ، والناقص يُرفض
        $creds = [];
        if ($via === 'contract') {
            $creds = $saved?->credentials ?? [];
            foreach (array_keys($fields) as $k) {
                $v = trim((string) ($data['credentials'][$k] ?? ''));
                $v !== '' && $creds[$k] = $v;
            }
            $missing = array_diff(array_keys($fields), array_keys(array_filter($creds)));
            if ($missing) {
                throw ValidationException::withMessages(['credentials.'.reset($missing) => __('أدخل :field من لوحة حسابك لدى الشركة.', ['field' => __($fields[reset($missing)])])]);
            }
        }
        $cities = array_values(array_intersect(array_keys(SaudiCities::LIST), $data['cities'] ?? []));
        // رسالة التفعيل (TAS-3774) عند التفعيل أو تغيير طريقة الربط، لا عند تعديل السعر
        $was = $this->rows($stores)->where('code', $carrier->code)->first(fn (ShippingCarrier $c) => $c->inSettings() && $c->is_active)?->connection();
        $blocked = [];
        foreach ($stores as $store) {
            $row = $store->shippingCarriers()->where('code', $carrier->code)->first();
            $settings = match ($via) {
                'platform' => ['via' => 'platform', 'pricing' => 'fixed'],
                'contract' => ['via' => 'own', 'checked_at' => $row?->credentials == $creds ? ($row?->settings['checked_at'] ?? null) : null],
                default => ['via' => 'own', 'manual' => true],
            } + ['catalog' => true, 'type' => 'normal', 'cities' => $cities] + array_intersect_key($row?->settings ?? [], ['platform_stopped' => 1]);
            $values = [
                'base_fee' => round((float) $data['price'], 2), 'base_weight' => (float) $carrier->base_weight,
                'per_kg' => round((float) ($data['price_per_kg'] ?? $carrier->price_per_kg), 2),
                'free_over' => $data['free_over'] ?? null, 'eta' => $data['eta'] ?? $carrier->eta,
                'credentials' => $creds ?: null, 'settings' => array_filter($settings, fn ($v) => $v !== null), 'test_mode' => false, 'is_active' => true,
            ];
            $row ? $row->update($values) : $store->shippingCarriers()->create($values + ['establishment_id' => $store->establishment_id, 'code' => $carrier->code, 'item_weight' => 0.5]);
            // الشركات تظهر للعميل بإضافة الشحن في المتجر
            if (! in_array('store_shipping', $store->addons ?? \App\Support\Addons::STORE_DEFAULT, true)) {
                ($why = StoreAddonController::cannotEnable($store, 'store_shipping')) ? $blocked[] = $why : StoreAddonController::setAddon($store, 'store_shipping', true);
            }
        }

        $row = $stores->first()->shippingCarriers()->where('code', $carrier->code)->first();
        if ($row && $was !== $row->connection()) {
            $to = User::query()->where('establishment_id', $request->user()->establishment_id)->where('role', 'owner')->where('is_active', true)->get()->push($request->user())->unique('id');
            rescue(fn () => Notification::send($to, new CarrierEnabled($carrier, $row)));
        }

        $msg = match ($via) {
            'contract' => __('رُبطت :name بحسابك لديها بسعر :price ر.س للعميل. البوليصة تُنشأ آليًا على عقدك بلا خصم من المحفظة. اضغط «فحص الربط» للتأكد من المفاتيح.', ['name' => $carrier->name(), 'price' => number_format((float) $data['price'], 2)]),
            'manual' => __('فُعّلت :name يدويًا بسعر :price ر.س للعميل: أنشئ البوليصة في موقع الشركة واكتب رقمها في الطلب.', ['name' => $carrier->name(), 'price' => number_format((float) $data['price'], 2)]),
            default => __('فُعّلت :name بسعر :price ر.س للشحنة.', ['name' => $carrier->name(), 'price' => number_format((float) $data['price'], 2)]),
        };

        return redirect()->route('shipping.index')->with('status', $msg)->with('warning', $blocked ? $blocked[0] : null);
    }

    /** «فحص الربط» لعقد التاجر مع الشركة (TAS-3760) */
    public function check(Request $request, PlatformCarrier $carrier): RedirectResponse
    {
        $rows = $this->rows($this->stores($request->user()->establishment_id))->where('code', $carrier->code)->filter(fn (ShippingCarrier $c) => $c->inSettings() && $c->connection() === 'contract');
        $driver = $rows->first() ? Carriers::driver($rows->first()) : null;
        abort_unless($driver && method_exists($driver, 'verify'), 404);
        try {
            $driver->verify();
        } catch (ShippingException|ConnectionException $e) {
            return back()->with('error', $e instanceof ShippingException ? $e->getMessage() : __('تعذّر الاتصال بشركة الشحن — حاول بعد قليل.'));
        }
        $rows->each(fn (ShippingCarrier $c) => $c->update(['settings' => ['checked_at' => now()->toIso8601String()] + $c->settings]));

        return back()->with('status', __('الربط مع :name يعمل: قبلت الشركة مفاتيح حسابك.', ['name' => $carrier->name()]));
    }

    /** شركة توصيل محلية على لفين (TAS-3370): مفتاح الربط من لوحة الشركة، لكل متاجر المنشأة */
    public function courier(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment_id;
        $stores = $this->stores($est);
        abort_if($stores->isEmpty(), 404);
        $row = $this->rows($stores)->firstWhere('code', LfeenCourier::CODE);
        $data = $request->validate(['link_key' => [$row?->credentials ? 'nullable' : 'required', 'string', 'max:255'], 'price' => ['required', 'numeric', 'min:0', 'max:10000']], [], ['link_key' => __('مفتاح الربط من شركة الشحن'), 'price' => __('سعر البيع')]);
        $key = trim((string) ($data['link_key'] ?? '')) ?: ($row?->credentials['link_key'] ?? '');
        try {
            $link = Merchants::link($key, $est);
        } catch (ShippingException $e) {
            throw ValidationException::withMessages(['link_key' => $e->getMessage()]);
        }
        foreach ($stores as $store) {
            $values = ['base_fee' => round((float) $data['price'], 2), 'credentials' => ['link_key' => $key], 'is_active' => true, 'test_mode' => false];
            ($r = $store->shippingCarriers()->where('code', LfeenCourier::CODE)->first())
                ? $r->update($values)
                : $store->shippingCarriers()->create($values + ['establishment_id' => $est, 'code' => LfeenCourier::CODE, 'base_weight' => 1, 'per_kg' => 0, 'item_weight' => 0.5, 'settings' => []]);
        }

        return redirect()->route('shipping.index')->with('status', __('رُبطت :name: تصلها شحناتك مباشرة، وحالتها تصل الطلب فور تغيّرها.', ['name' => $link->establishment->displayName()]));
    }

    /** تشغيل ربط سابق أو إيقافه (حساب التاجر لدى طرود، والشركة التجريبية، وشركة على لفين) */
    public function legacy(Request $request, ShippingCarrier $carrier): RedirectResponse
    {
        abort_if($carrier->establishment_id !== $request->user()->establishment_id || $carrier->inSettings(), 404);
        $on = $request->boolean('on');
        ShippingCarrier::whereIn('online_store_id', $this->stores($carrier->establishment_id)->pluck('id'))->where('code', $carrier->code)
            ->get()->reject->inSettings()->each->update(['is_active' => $on]);

        return redirect()->route('shipping.index')->with('status', $on ? __('أُعيد تشغيل :name.', ['name' => $carrier->displayName()]) : __('أُوقفت :name: لا تظهر لعملائك، والشحنات القائمة تكمل.', ['name' => $carrier->displayName()]));
    }

    /** إيقاف الشركة في كل المتاجر: لا تظهر للعميل، والشحنات القائمة تكمل */
    public function disable(Request $request, PlatformCarrier $carrier): RedirectResponse
    {
        $this->rows($this->stores($request->user()->establishment_id))->where('code', $carrier->code)->filter->inSettings()->each->update(['is_active' => false]);

        return redirect()->route('shipping.index')->with('status', __('أُوقفت :name: لا تظهر لعملائك، والشحنات القائمة تكمل.', ['name' => $carrier->name()]));
    }

    /** إيقاف كل شركات نوع خدمة (مفتاح البطاقة في الصفحة) */
    public function disableService(Request $request, string $service): RedirectResponse
    {
        $codes = PlatformCarrier::catalog()->filter(fn (PlatformCarrier $c) => $c->serviceKey() === $service)->pluck('code')->all();
        $this->rows($this->stores($request->user()->establishment_id))->whereIn('code', $codes)->filter->inSettings()->each->update(['is_active' => false]);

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
