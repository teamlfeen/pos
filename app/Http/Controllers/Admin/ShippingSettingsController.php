<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformCarrier;
use App\Models\PlatformSetting;
use App\Models\ShippingCarrier;
use App\Models\StoreWalletEntry;
use App\Shipping\BaseRates;
use App\Shipping\Carriers;
use App\Shipping\LegacyShipping;
use App\Shipping\PlatformOto;
use App\Shipping\PlatformTorod;
use App\Shipping\ShippingException;
use App\Support\Brand;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** شحن لفين (TAS-2858): حساب طرود للمنصة (مفاتيح مشفّرة، وتجربة/إنتاج، وفحص الربط)، والمتاجر المفعّلة، وتكلفة شحناتها */
class ShippingSettingsController extends Controller
{
    /** رابط إشعارات طرود على نطاق اللوحة pos لا نطاق المنصة adminpos (BUG-4010) */
    public static function webhookUrl(): string
    {
        $path = route('shipping.torod-platform-webhook', [], false);

        return ($root = Brand::root('pos')) ? $root.$path : url($path);
    }

    public function edit(): View
    {
        $s = PlatformTorod::settings();
        $month = now()->startOfMonth();
        $kinds = ['shipping', 'ship_void'];
        $base = BaseRates::get()['rows'] ?? [];

        return view('admin.shipping', [
            'settings' => $s, 'enabled' => PlatformTorod::enabled(), 'hasKeys' => filled($s['client_id'] ?? null) && filled($s['client_secret'] ?? null),
            'webhook' => self::webhookUrl(),
            // الربط السابق وشركات المتاجر عبر حساب المنصة (TAS-3388)
            'stores' => ShippingCarrier::with('store:id,name,slug,establishment_id')->latest('id')->get()
                ->filter(fn ($c) => in_array($c->code, Carriers::LEGACY, true) || $c->viaPlatform())->sortByDesc(fn ($c) => $c->code !== 'torod')->values(),
            'oto' => PlatformOto::settings(), 'otoOn' => PlatformOto::enabled(),
            // شركات الشحن للتجار وأسعارها (TAS-3723)، وعدد المنشآت التي فعّلت كلًّا منها
            // المفعّلة أولًا بترتيبها، ثم ما له سعر أساسي من الأرخص، ثم البقية
            'catalog' => PlatformCarrier::board()->sortBy(fn ($c) => [! $c->is_active, $c->is_active ? 0 : ! isset($base[$c->code]), $c->is_active ? 0 : ($base[$c->code]['cost'] ?? 0)])->values(),
            // الأسعار الأساسية من حساب المنصة لدى المزودين وشعارات الشركات (طلب حسن 21/12)
            'rates' => BaseRates::get(), 'logos' => BaseRates::logos(), 'pickups' => BaseRates::pickups(), 'unknown' => BaseRates::unknownPartners(),
            'usage' => ShippingCarrier::where('is_active', true)->get(['code', 'establishment_id', 'settings'])->filter->fromCatalog()->groupBy('code')->map(fn ($g) => $g->unique('establishment_id')->count()),
            // التجار الذين ربطوا حسابهم الخاص لدى كل شركة (TAS-3760)
            'contracts' => ShippingCarrier::where('is_active', true)->whereIn('code', PlatformCarrier::contractCodes())->get(['code', 'establishment_id', 'settings'])
                ->filter(fn (ShippingCarrier $c) => $c->connection() === 'contract')->groupBy('code')->map(fn ($g) => $g->unique('establishment_id')->count()),
            'own' => PlatformTorod::ownAllowed(),
            'month' => [
                'count' => StoreWalletEntry::where('kind', 'shipping')->where('created_at', '>=', $month)->count(),
                'cost' => round(-(float) StoreWalletEntry::whereIn('kind', $kinds)->where('created_at', '>=', $month)->sum('amount'), 2),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $s = PlatformTorod::settings();
        $data = $request->validate([
            'client_id' => [filled($s['client_id'] ?? null) ? 'nullable' : 'required', 'string', 'max:255'],
            'client_secret' => [filled($s['client_secret'] ?? null) ? 'nullable' : 'required', 'string', 'max:255'],
        ], [], ['client_id' => __('معرّف العميل'), 'client_secret' => __('المفتاح السري')]);
        // الحقل الفارغ يُبقي القيمة المحفوظة، وتغيير الحساب أو البيئة يمسح قائمة الشركات حتى الفحص التالي
        $id = trim((string) ($data['client_id'] ?? ''));
        $secret = trim((string) ($data['client_secret'] ?? ''));
        $test = $request->boolean('test_mode');
        $changed = $id !== '' || $secret !== '' || $test !== (bool) ($s['test_mode'] ?? true);
        PlatformTorod::flushToken();
        PlatformSetting::put('torod', array_filter([
            'client_id' => $id !== '' ? Crypt::encryptString($id) : ($s['client_id'] ?? null),
            'client_secret' => $secret !== '' ? Crypt::encryptString($secret) : ($s['client_secret'] ?? null),
            'test_mode' => $test, 'active' => $request->boolean('active'),
            'partners' => $changed ? null : ($s['partners'] ?? null), 'checked_at' => $changed ? null : ($s['checked_at'] ?? null),
        ], fn ($v) => $v !== null));

        return back()->with('status', $changed ? __('حُفظ حساب طرود للمنصة. اضغط «فحص الربط» لتحميل شركات الشحن.') : __('حُفظ الإعداد.'));
    }

    /** ربط المتاجر طرود بحساباتها الخاصة (تكامل): يُسمح به أو يُوقف للجميع */
    public function own(Request $request): RedirectResponse
    {
        $on = $request->boolean('own');
        PlatformSetting::put('torod', ['own' => $on] + PlatformTorod::settings());

        return back()->with('status', $on ? __('صار ربط طرود بحسابات المتاجر متاحًا.') : __('أُوقف ربط طرود بحسابات المتاجر: لا يظهر للعملاء، والشحنات القائمة تكمل.'));
    }

    /** إيقاف طرود (تكامل المتجر أو شحن لفين) لمتجر بعينه، أو إعادته */
    public function toggle(ShippingCarrier $carrier): RedirectResponse
    {
        abort_unless(in_array($carrier->code, Carriers::LEGACY, true) || $carrier->viaPlatform(), 404);
        $stop = ! ($carrier->settings['platform_stopped'] ?? false);
        $carrier->forceFill(['settings' => ['platform_stopped' => $stop] + ($carrier->settings ?? [])])->save();
        $store = $carrier->store?->name;

        return back()->with('status', __($stop ? 'أُوقف :name في :store.' : 'أُعيد :name في :store.', ['name' => $carrier->displayName(), 'store' => (string) $store]));
    }

    /**
     * شركة في قائمة التجار (TAS-3723): سعر المنصة (يُخصم من محفظة التاجر لكل شحنة) وسعر البيع المقترح، والأساسي يشمل base_weight كجم.
     * إيقافها يخفيها عن عملاء كل التجار الذين فعّلوها، والشحنات القائمة تكمل.
     */
    public function catalog(Request $request, string $code): RedirectResponse
    {
        $data = $request->validate([
            'cost' => ['required', 'numeric', 'min:0', 'max:10000'],
            'cost_per_kg' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'price' => ['required', 'numeric', 'min:0', 'max:10000'],
            'price_per_kg' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'base_weight' => ['required', 'numeric', 'min:0.1', 'max:100'],
            'eta' => ['nullable', 'string', 'max:40'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'service' => ['nullable', Rule::in(array_keys(PlatformCarrier::SERVICES))],
        ], [], ['cost' => __('سعر المنصة'), 'price' => __('سعر البيع المقترح'), 'base_weight' => __('الوزن الأساسي')]);
        $on = $request->boolean('is_active');
        PlatformCarrier::updateOrCreate(['code' => $code], [
            'cost' => $data['cost'], 'cost_per_kg' => (float) ($data['cost_per_kg'] ?? 0), 'price' => $data['price'], 'price_per_kg' => (float) ($data['price_per_kg'] ?? 0),
            'base_weight' => $data['base_weight'], 'eta' => $data['eta'] ?? null, 'sort' => (int) ($data['sort'] ?? 0), 'is_active' => $on,
            'service' => $data['service'] ?? null, 'free_packaging' => $request->boolean('free_packaging'),
            'own_allowed' => $request->boolean('own_allowed', true),
        ]);
        $name = __(Carriers::name($code));
        // متاجر الربط القديم تنتقل إلى الشركات المفعّلة بمجرد أن تتاح أول شركة (TAS-3760)
        $on && LegacyShipping::migrate();

        return back()->with('status', $on ? __('حُفظت :name: متاحة للتجار بسعر منصة :cost وسعر بيع مقترح :price.', ['name' => $name, 'cost' => number_format((float) $data['cost'], 2), 'price' => number_format((float) $data['price'], 2)])
            : __('حُفظت :name موقوفة: لا تظهر للتجار ولا لعملائهم.', ['name' => $name]));
    }

    /** الأسعار الأساسية لكل الشركات من حساب المنصة لدى المزودين، لشحنة مرجعية بين مدينتين */
    public function rates(Request $request): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', 'string', 'max:60'], 'to' => ['required', 'string', 'max:60']], [], ['from' => __('من مدينة'), 'to' => __('إلى مدينة')]);
        if (! Carriers::providers()) {
            return back()->with('error', __('فعّل حساب طرود أو OTO للمنصة أولًا لتُجلب الأسعار منه.'));
        }
        ['rows' => $rows, 'errors' => $errors] = BaseRates::refresh(trim($data['from']), trim($data['to']));
        if (! $rows) {
            return back()->with('error', $errors ? implode(' ', array_unique($errors)) : __('لم يُرجع المزود أسعارًا لهذا المسار — جرّب مدينتين أخريين.'));
        }

        $back = back()->with('status', __('حُدّثت الأسعار الأساسية لـ :n شركة (من :from إلى :to).', ['n' => count($rows), 'from' => $data['from'], 'to' => $data['to']]));

        return $errors ? $back->with('warning', implode(' ', array_unique($errors))) : $back;
    }

    /** OTO مزودًا ثانيًا بحساب المنصة (TAS-3388): المفتاح مشفّر، والفارغ يُبقي المحفوظ، وتغيير الحساب أو البيئة ينسى عناوين الاستلام */
    public function oto(Request $request): RedirectResponse
    {
        $s = PlatformOto::settings();
        $data = $request->validate(['refresh_token' => [filled($s['refresh_token'] ?? null) ? 'nullable' : 'required', 'string', 'max:4000']], [], ['refresh_token' => __('مفتاح التحديث (Refresh Token)')]);
        $token = trim((string) ($data['refresh_token'] ?? ''));
        $test = $request->boolean('test_mode');
        $changed = $token !== '' || $test !== (bool) ($s['test_mode'] ?? true);
        PlatformOto::flushToken();
        PlatformSetting::put('oto', array_filter([
            'refresh_token' => $token !== '' ? Crypt::encryptString($token) : ($s['refresh_token'] ?? null),
            'test_mode' => $test, 'active' => $request->boolean('active'),
            'locations' => $token !== '' ? null : ($s['locations'] ?? null),
            'checked_at' => $changed ? null : ($s['checked_at'] ?? null), 'cities' => $changed ? null : ($s['cities'] ?? null),
        ], fn ($v) => $v !== null));

        return back()->with('status', $changed ? __('حُفظ حساب OTO للمنصة. اضغط «فحص الربط» للتأكد منه.') : __('حُفظ الإعداد.'));
    }

    public function otoCheck(): RedirectResponse
    {
        try {
            $res = PlatformOto::platform()->check();
        } catch (ShippingException|ConnectionException $e) {
            return back()->with('error', $e instanceof ShippingException ? $e->getMessage() : __('تعذّر الاتصال بـ OTO — حاول بعد قليل.'));
        }

        return back()->with('status', __('الربط مع OTO يعمل: :cities مدينة.', ['cities' => $res['cities']]));
    }

    public function check(): RedirectResponse
    {
        try {
            $res = PlatformTorod::platform()->check();
        } catch (ShippingException|ConnectionException $e) {
            return back()->with('error', $e instanceof ShippingException ? $e->getMessage() : __('تعذّر الاتصال بطرود — حاول بعد قليل.'));
        }

        return back()->with('status', __('الربط مع طرود يعمل: :partners شركة شحن و:cities مدينة.', ['partners' => $res['partners'], 'cities' => $res['cities']]));
    }
}
