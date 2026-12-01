<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\ShippingCarrier;
use App\Models\StoreWalletEntry;
use App\Shipping\PlatformTorod;
use App\Shipping\ShippingException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

/** شحن سبيل (TAS-2858): حساب طرود للمنصة (مفاتيح مشفّرة، وتجربة/إنتاج، وفحص الربط)، والمتاجر المفعّلة، وتكلفة شحناتها */
class ShippingSettingsController extends Controller
{
    public function edit(): View
    {
        $s = PlatformTorod::settings();
        $month = now()->startOfMonth();
        $kinds = ['shipping', 'ship_void'];

        return view('admin.shipping', [
            'settings' => $s, 'enabled' => PlatformTorod::enabled(), 'hasKeys' => filled($s['client_id'] ?? null) && filled($s['client_secret'] ?? null),
            'webhook' => route('shipping.torod-platform-webhook'),
            'stores' => ShippingCarrier::where('code', PlatformTorod::CODE)->with('store:id,name,slug,establishment_id')->latest('id')->get(),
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
        ], [], ['client_id' => 'معرّف العميل', 'client_secret' => 'المفتاح السري']);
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

        return back()->with('status', $changed ? 'حُفظ حساب طرود للمنصة. اضغط «فحص الربط» لتحميل شركات الشحن.' : 'حُفظ الإعداد.');
    }

    public function check(): RedirectResponse
    {
        try {
            $res = PlatformTorod::platform()->check();
        } catch (ShippingException|ConnectionException $e) {
            return back()->with('error', $e instanceof ShippingException ? $e->getMessage() : 'تعذّر الاتصال بطرود — حاول بعد قليل.');
        }

        return back()->with('status', 'الربط مع طرود يعمل: '.$res['partners'].' شركة شحن و'.$res['cities'].' مدينة.');
    }
}
