<?php

namespace App\Http\Controllers;

use App\Models\DesktopDevice;
use App\Platform\DesktopLicenses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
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
        $links = [];
        foreach (array_keys(DesktopDevice::PLATFORMS) as $p) {
            $links[$p] = DesktopLicenses::file($p)
                ? URL::temporarySignedRoute('desktop.download', now()->addMinutes((int) config('desktop.link_minutes')), ['platform' => $p])
                : null;
        }

        return view('settings.desktop', [
            'links' => $links,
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

    public function revoke(Request $request, DesktopDevice $device): RedirectResponse
    {
        abort_unless($device->establishment_id === $request->user()->establishment_id, 404);
        DesktopLicenses::revoke($device, 'merchant', $request->user()->name);

        return back()->with('status', __('أُبطل ترخيص «:name». تتوقف النسخة عند فحصها التالي وتُمسح بياناتها من الجهاز.', ['name' => $device->name]));
    }

    // ===== ربط النسخة المثبتة (تفتحه النسخة نفسها بعد الدخول) =====

    public function link(Request $request): View
    {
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
