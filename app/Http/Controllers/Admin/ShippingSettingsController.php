<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\ShippingCarrier;
use App\Models\StoreWalletEntry;
use App\Shipping\Carriers;
use App\Shipping\PlatformOto;
use App\Shipping\PlatformTorod;
use App\Shipping\ShippingException;
use App\Support\Brand;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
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

        return view('admin.shipping', [
            'settings' => $s, 'enabled' => PlatformTorod::enabled(), 'hasKeys' => filled($s['client_id'] ?? null) && filled($s['client_secret'] ?? null),
            'webhook' => self::webhookUrl(),
            // الربط السابق وشركات المتاجر عبر حساب المنصة (TAS-3388)
            'stores' => ShippingCarrier::with('store:id,name,slug,establishment_id')->latest('id')->get()
                ->filter(fn ($c) => in_array($c->code, Carriers::LEGACY, true) || $c->viaPlatform())->sortByDesc(fn ($c) => $c->code !== 'torod')->values(),
            'oto' => PlatformOto::settings(), 'otoOn' => PlatformOto::enabled(),
            'own' => PlatformTorod::ownAllowed(),
            'month' => [
                'count' => StoreWalletEntry::where('kind', 'shipping')->where('created_at', '>=', $month)->count(),
                'cost' => round(-(float) StoreWalletEntry::whereIn('kind', $kinds)->where('created_at', '>=', $month)->sum('amount'), 2),
            ],
            'entries' => StoreWalletEntry::whereIn('kind', $kinds)->with('order:id,public_id,number,online_store_id,carrier_name,awb', 'order.store:id,name')->latest('id')->limit(30)->get(),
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
