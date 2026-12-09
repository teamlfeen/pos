<?php

namespace App\Http\Controllers;

use App\Models\DesktopDevice;
use App\Platform\ChromeKiosk;
use App\Platform\DesktopLicenses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * تطبيق سطح المكتب لنقطة البيع (TAS-3110): صفحة التحميل والأجهزة المرتبطة للتاجر، وربط النسخة المثبتة
 * بجلسة المتجر، وفحص الترخيص الدوري من النسخة (بلا جلسة، برمزها).
 */
class DesktopController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        return view('settings.desktop', [
            'links' => $this->links(),
            'version' => config('desktop.version'),
            'devices' => DesktopDevice::with('user:id,name')->where('establishment_id', $est->id)
                ->orderByRaw('CASE WHEN revoked_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('last_seen_at')->limit(100)->get(),
        ]);
    }

    /** رابط موقّع قصير المدة، ويمر بفحص الاشتراك العام: بعد الإلغاء لا يُحمَّل ولو حُفظ الرابط */
    public function download(Request $request, string $platform): BinaryFileResponse
    {
        abort_unless(DesktopLicenses::allowed($request->user()->establishment), 402);
        $path = DesktopLicenses::file($platform);
        abort_unless($path, 404);

        return response()->download($path, basename($path), ['Cache-Control' => 'no-store, private']);
    }

    // ===== التحميل لكل مستخدم في المتجر (TAS-3273) =====

    /** صفحة التحميل: نظام الجهاز أولًا، وخطوات التثبيت */
    public function app(Request $request): View
    {
        return view('desktop.app', [
            'links' => $this->links(),
            'detected' => DesktopLicenses::platformFor($request->userAgent()),
            'version' => config('desktop.version'),
            'allowed' => DesktopLicenses::allowed($request->user()->establishment),
        ]);
    }

    /** يحمّل ملف نظام الجهاز (أو النظام المطلوب). نظام غير معروف (جوال، لينكس) يذهب إلى صفحة التحميل */
    public function get(Request $request, ?string $platform = null): BinaryFileResponse|RedirectResponse
    {
        $platform ??= DesktopLicenses::platformFor($request->userAgent());
        $path = $platform ? DesktopLicenses::file($platform) : null;
        if (! $path || ! DesktopLicenses::allowed($request->user()->establishment)) {
            return redirect()->route('desktop-app');
        }

        return response()->download($path, basename($path), ['Cache-Control' => 'no-store, private']);
    }

    /** ملف تجهيز Chrome للطباعة المباشرة (TAS-3278): لأي مستخدم، يفتح نقطة البيع في هذا المتجر بلا نافذة الطباعة */
    public function chrome(Request $request, ?string $platform = null): Response
    {
        $platform ??= DesktopLicenses::platformFor($request->userAgent()) ?? 'win32';
        [$name, $body] = ChromeKiosk::file($platform, route('pos', ['print' => 'direct']));

        return response($body, 200, [
            'Content-Type' => $platform === 'darwin' ? 'application/zip' : 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** تحديث النسخة المثبتة (من 1.2.0): تحمّل ملف الإصدار الأحدث برمز ترخيصها، بلا جلسة */
    public function update(Request $request, string $platform): BinaryFileResponse|JsonResponse
    {
        if (! DesktopLicenses::deviceFor((string) $request->bearerToken())) {
            return response()->json(['status' => 'denied'], 403);
        }
        $path = DesktopLicenses::file($platform);

        return $path
            ? response()->download($path, basename($path), ['Cache-Control' => 'no-store, private', 'X-Desktop-Version' => (string) config('desktop.version')])
            : response()->json(['status' => 'missing'], 404);
    }

    /** روابط التحميل لكل نظام، وnull لما لم يُرفع ملفه */
    private function links(): array
    {
        $links = [];
        foreach (array_keys(DesktopDevice::PLATFORMS) as $p) {
            $links[$p] = DesktopLicenses::file($p) ? route('desktop-app.download', ['platform' => $p]) : null;
        }

        return $links;
    }

    public function revoke(Request $request, DesktopDevice $device): RedirectResponse
    {
        abort_unless($device->establishment_id === $request->user()->establishment_id, 404);
        DesktopLicenses::revoke($device, 'merchant', $request->user()->name);

        return back()->with('status', __('أُبطل ترخيص «:name». تتوقف النسخة عند فحصها التالي وتُمسح بياناتها من الجهاز.', ['name' => $device->name]));
    }

    // ===== ربط النسخة المثبتة (تفتحه النسخة نفسها بعد الدخول) =====

    public function link(Request $request): View|RedirectResponse
    {
        // الربط تلقائي داخل التطبيق (TAS-3273): الصفحة ترسل النموذج وحدها، ومتجر لا يسمح اشتراكه يذهب إلى صفحة الاشتراك
        if (! DesktopLicenses::allowed($request->user()->establishment)) {
            return redirect()->route('subscription.show');
        }

        return view('desktop.link', ['device' => $this->deviceInput($request, false), 'store' => $request->user()->establishment->name]);
    }

    public function activate(Request $request): View
    {
        $data = $this->deviceInput($request, true);
        abort_unless(DesktopLicenses::allowed($request->user()->establishment), 402);
        [$device, $token] = DesktopLicenses::activate($request->user(), $data['device'], $data['name'], $data['platform'], $data['version'] ?? null, $request->ip());

        return view('desktop.link', ['device' => $data, 'store' => $request->user()->establishment->name, 'activated' => $device, 'token' => $token]);
    }

    /** فحص الترخيص من النسخة: Authorization: Bearer <الرمز> */
    public function check(Request $request): JsonResponse
    {
        $token = (string) $request->bearerToken();
        if (strlen($token) !== 48) {
            return response()->json(['status' => 'revoked', 'reason' => null, 'message' => __('أُبطل ترخيص هذا الجهاز. اربطه من جديد بحساب المتجر.')], 410);
        }
        $uid = $request->input('device');
        [$code, $body] = DesktopLicenses::check($token, is_string($uid) ? $uid : null, $this->version($request->input('version')), $request->ip());

        return response()->json($body, $code);
    }

    private function deviceInput(Request $request, bool $post): array
    {
        $rules = [
            'device' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{16,64}$/'],
            'name' => ['nullable', 'string', 'max:80'],
            'platform' => ['required', Rule::in(array_keys(DesktopDevice::PLATFORMS))],
            'version' => ['nullable', 'string', 'regex:/^[0-9][0-9A-Za-z.-]{0,19}$/'],
        ];
        $data = $post ? $request->validate($rules) : validator($request->query(), $rules)->validate();
        $data['name'] = trim((string) ($data['name'] ?? '')) ?: __('جهاز :os', ['os' => __(DesktopDevice::PLATFORMS[$data['platform']])]);

        return $data;
    }

    private function version(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^[0-9][0-9A-Za-z.-]{0,19}$/', $v) ? $v : null;
    }
}
