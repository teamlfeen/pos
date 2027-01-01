<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\PriceChecker;
use App\Services\PriceCheckers;
use App\Support\Barcode;
use App\Support\BranchBrand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** معاينة الأسعار للعملاء (TAS-2902): إدارة الأجهزة من الإعدادات، وشاشة الجهاز المربوط بلا دخول */
class PriceCheckerController extends Controller
{
    // ===== التاجر =====
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('settings.price-checkers', [
            'devices' => PriceChecker::with('branch:id,name')->where('establishment_id', $est->id)->orderBy('branch_id')->orderBy('name')->get(),
            'branches' => Branch::where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'settings' => PriceCheckers::settings($est),
            'pairing' => ($id = session('pc_pair')) ? PriceChecker::where('establishment_id', $est->id)->find($id) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'branch_id' => ['required', Rule::exists('branches', 'id')->where('establishment_id', $est->id)->where('is_active', true)],
        ], [], ['name' => __('اسم الجهاز'), 'branch_id' => __('الفرع')]);
        $device = PriceCheckers::issue($est, Branch::findOrFail($data['branch_id']), trim($data['name']));

        return redirect()->route('price-checkers.index')->with('pc_pair', $device->id)->with('status', __('أُضيف «:name». اربطه الآن برمز الربط أو رمز QR.', ['name' => $device->name]));
    }

    /** رمز ربط جديد لجهاز (يفك ربطه الحالي إن وُجد) */
    public function reissue(Request $request, PriceChecker $device): RedirectResponse
    {
        $this->own($request, $device);
        PriceCheckers::issue($device->establishment, $device->branch, $device->name, $device);

        return redirect()->route('price-checkers.index')->with('pc_pair', $device->id);
    }

    public function destroy(Request $request, PriceChecker $device): RedirectResponse
    {
        $this->own($request, $device);
        $device->delete();

        return redirect()->route('price-checkers.index')->with('status', __('حُذف الجهاز «:name» وفُك ربطه.', ['name' => $device->name]));
    }

    public function settings(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'message_ar' => ['nullable', 'string', 'max:120'],
            'message_en' => ['nullable', 'string', 'max:120'],
            'offers' => ['boolean'],
            'seconds' => ['required', 'integer', 'min:4', 'max:30'],
        ], [], ['message_ar' => __('رسالة الترحيب بالعربية'), 'message_en' => __('رسالة الترحيب بالإنجليزية'), 'seconds' => __('مدة عرض السعر')]);
        $settings = $est->settings ?? [];
        $settings['price_checker'] = ['message_ar' => trim((string) ($data['message_ar'] ?? '')) ?: null, 'message_en' => trim((string) ($data['message_en'] ?? '')) ?: null,
            'offers' => (bool) ($data['offers'] ?? false), 'seconds' => (int) $data['seconds']];
        $est->update(['settings' => $settings]);

        return back()->with('status', __('حُفظت شاشة الترحيب.'));
    }

    /** حالة الربط لصفحة الإعدادات (تتحدث وحدها بعد أن يُربط الجهاز) */
    public function status(Request $request, PriceChecker $device): JsonResponse
    {
        $this->own($request, $device);

        return response()->json(['paired' => $device->isPaired(), 'open' => $device->pairOpen()]);
    }

    // ===== الجهاز (بلا دخول) =====
    public function pairForm(): View
    {
        return view('price-checker.pair');
    }

    public function pair(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);
        $device = PriceCheckers::pair(preg_replace('/\D/', '', strtr($data['code'], '٠١٢٣٤٥٦٧٨٩', '0123456789')), null, $request->userAgent());

        return $device ? redirect()->route('pc.screen', $device->secret)
            : back()->withErrors(['code' => __('الرمز غير صحيح أو انتهت صلاحيته. اطلب رمزًا جديدًا من «الإعدادات ← معاينة الأسعار».')])->withInput();
    }

    public function pairLink(Request $request, string $token): RedirectResponse|BaseResponse
    {
        $device = PriceCheckers::pair(null, $token, $request->userAgent());

        return $device ? redirect()->route('pc.screen', $device->secret) : response()->view('price-checker.pair', ['expired' => true], 410);
    }

    public function screen(string $secret): View|BaseResponse
    {
        $device = PriceCheckers::bySecret($secret);
        if (! $device) {
            return response()->view('price-checker.pair', ['unlinked' => true], 410);
        }
        PriceCheckers::seen($device);
        $est = $device->branch->establishment;

        return view('price-checker.screen', [
            'device' => $device, 'est' => $est, 'settings' => PriceCheckers::settings($est), 'offers' => PriceCheckers::offers($device),
            'brandName' => BranchBrand::name($device->branch, $est), 'brandCss' => BranchBrand::css($device->branch),
            'hasLogo' => (bool) BranchBrand::logoPath($device->branch, false), 'hasDarkLogo' => (bool) BranchBrand::logoPath($device->branch, true),
        ]);
    }

    public function lookup(Request $request, string $secret): JsonResponse
    {
        $device = PriceCheckers::bySecret($secret);
        abort_unless($device, 410);
        PriceCheckers::seen($device);
        $code = (string) $request->query('code');
        $item = strlen($code) <= 64 ? PriceCheckers::lookup($device, $code) : null;

        return $item ? response()->json($item) : response()->json(['message' => __('لم نجد هذا المنتج. اسأل أحد موظفينا.')], 404);
    }

    /** نبض الشاشة كل دقيقة: آخر اتصال، وعروض الأسبوع، وفك الربط */
    public function ping(string $secret): JsonResponse
    {
        $device = PriceCheckers::bySecret($secret);
        if (! $device) {
            return response()->json(['status' => 'unlinked'], 410);
        }
        PriceCheckers::seen($device);

        return response()->json(['status' => 'ok', 'offers' => PriceCheckers::offers($device)]);
    }

    public function logo(Request $request, string $secret): BaseResponse
    {
        $branch = PriceCheckers::bySecret($secret)?->branch;
        $path = $branch ? BranchBrand::logoPath($branch, $request->boolean('dark')) : null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg', 'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /** رمز QR لرابط الربط (لصفحة الإعدادات) */
    public static function qr(PriceChecker $device): ?string
    {
        return $device->pairOpen() ? Barcode::qrDataUri(route('pc.pair.link', $device->pair_token), 240) : null;
    }

    private function own(Request $request, PriceChecker $device): void
    {
        abort_unless($device->establishment_id === $request->user()->establishment_id, 404);
    }
}
