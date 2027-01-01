<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\DesktopDevice;
use App\Models\DisplayScreen;
use App\Models\PriceChecker;
use App\Models\Printer;
use App\Platform\DesktopLicenses;
use App\Services\Printing;
use App\Support\Barcode;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * إعداد الأجهزة (TAS-3383): شاشة تظهر عند أول فتح لنقطة البيع على كل جهاز، وتُفتح بعدها من قائمة نقطة البيع.
 * طابعة الإيصالات وقارئ الباركود (الأساسيان) بحالتهما على هذا الجهاز وزر تجربة لكل منهما، ثم درج النقود وطابعة الملصقات
 * وجهاز الشبكة وشاشة العميل وجهاز فحص الأسعار، ولكل جهاز خطوات تركيبه في صفحة عامة يفتحها رمز QR على الجوال.
 */
class DeviceSetupController extends Controller
{
    /** الأجهزة في صفحة الشرح بترتيبها: المفتاح هو مرساة القسم */
    public const GUIDES = ['printer', 'scanner', 'drawer', 'labels', 'terminal', 'screen', 'checker', 'desktop'];

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('sell'), 403);
        $registers = CashRegister::with('branch')->forUser($user)->where('is_active', true)->get();
        $register = $registers->firstWhere('id', (int) $request->query('register')) ?? $registers->first();
        $cfg = $register ? Printing::client($register, $user) : null;
        $est = $user->establishment;
        $os = DesktopLicenses::platformFor($request->userAgent());

        return view('pos.devices', [
            'register' => $register,
            'printCfg' => $cfg,
            // صفحة الاختبار لكل طابعة في إعداد الصندوق (رابطها بالمعرّف العام)
            'testUrls' => $cfg ? Printer::whereIn('id', array_keys($cfg['printers']))->get()
                ->mapWithKeys(fn (Printer $p) => [$p->id => route('pos.devices.test', $p)])->all() : [],
            'terminals' => $register ? $register->branch->paymentTerminals()->where('is_active', true)->get() : collect(),
            'screens' => DisplayScreen::where('establishment_id', $est->id)->count(),
            'checkers' => PriceChecker::where('establishment_id', $est->id)->count(),
            'desktopOs' => $os && DesktopLicenses::file($os) ? $os : null,
            'desktopName' => $os ? __(DesktopDevice::PLATFORMS[$os] ?? '') : '',
            'next' => self::next($request->query('next'), $register),
            'first' => $request->boolean('first'),
            'guideQr' => Barcode::qrSvg(route(app()->getLocale() === 'en' ? 'devices.guide.en' : 'devices.guide'), 120),
        ]);
    }

    /** صفحة اختبار الطابعة لمن يبيع (صفحة الطابعات في الإعدادات للمدير فقط) */
    public function test(Request $request, Printer $printer): View
    {
        abort_unless($request->user()->can('sell'), 403);
        abort_unless(Printer::forUser($request->user())->whereKey($printer->id)->exists(), 404);

        return view('settings.printer-test', ['printer' => $printer, 'est' => $request->user()->establishment]);
    }

    /** خطوات تركيب كل جهاز: عامة بلا دخول، فيفتحها الكاشير على جواله من رمز QR */
    public function guide(Request $request): View
    {
        app()->setLocale($request->route('locale') === 'en' || $request->input('lang') === 'en' ? 'en' : 'ar');

        return view('devices-guide', ['guides' => self::GUIDES]);
    }

    /** بعد الإعداد: الرابط الداخلي المرسل فقط (لا رابط خارجي)، وإلا نقطة البيع على الصندوق نفسه */
    public static function next(?string $next, ?CashRegister $register): string
    {
        if ($next && str_starts_with($next, '/') && ! str_starts_with($next, '//') && ! str_contains($next, '\\')) {
            return url($next);
        }

        return $register ? route('pos', ['register' => $register->id]) : route('pos');
    }
}
