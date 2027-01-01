<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\DisplayPairing;
use App\Models\TerminalTransaction;
use App\Payments\Terminals\NearPay;
use App\Payments\Terminals\ScreenCard;
use App\Payments\Terminals\TerminalManager;
use App\Payments\Terminals\TerminalPaymentService;
use App\Services\CustomerScreens;
use App\Support\Barcode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** ربط شاشة العميل بجهاز آخر (App\Services\CustomerScreens) */
class CustomerScreenController extends Controller
{
    // ===== نقطة البيع =====

    /** رمز ربط جديد لصندوق، مع الشاشات المربوطة به */
    public function create(Request $request): JsonResponse
    {
        $register = $this->register($request, (int) $request->input('register'));
        $p = CustomerScreens::create($register, $request->user());
        $url = route('screens.pair', $p->token);

        return response()->json(['key' => $p->public_id, 'url' => $url, 'qr' => Barcode::qrDataUri($url, 260),
            'code' => $p->short_code, 'link' => route('screens.code'),
            'expires_in' => DisplayPairing::TTL_MINUTES * 60, 'screens' => $this->list($register)]);
    }

    /** الكاشير كتب الكود الظاهر على شاشة العميل (TAS-3406) */
    public function claim(Request $request): JsonResponse
    {
        $register = $this->register($request, (int) $request->input('register'));
        $request->merge(['code' => CustomerScreens::digits($request->input('code'))]);
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        CustomerScreens::claim($register, $request->user(), $data['code']);

        return response()->json(['message' => __('رُبطت الشاشة بهذا الصندوق.'), 'screens' => $this->list($register)]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['screens' => $this->list($this->register($request, (int) $request->query('register')))]);
    }

    /** حالة الرمز: بعد المسح تظهر الأرقام الثلاثة */
    public function show(Request $request, DisplayPairing $pairing): JsonResponse
    {
        $this->own($request, $pairing);
        $status = $pairing->status === 'paired' || $pairing->isOpen() ? $pairing->status : 'expired';

        return response()->json(['status' => $status, 'choices' => $status === 'scanned' ? $pairing->choices : null]);
    }

    public function confirm(Request $request, DisplayPairing $pairing): JsonResponse
    {
        $register = $this->own($request, $pairing);
        $data = $request->validate(['code' => ['required', 'integer', 'between:10,99']]);
        CustomerScreens::confirm($pairing, (int) $data['code']);

        return response()->json(['message' => __('رُبطت الشاشة بهذا الصندوق.'), 'screens' => $this->list($register)]);
    }

    /** إلغاء رمز لم يكتمل أو فك ربط شاشة */
    public function destroy(Request $request, DisplayPairing $pairing): JsonResponse
    {
        $register = $this->own($request, $pairing);
        // طلب ربط ينتظر الكاشير فرفضه: «rejected» لتقول الشاشة إن الكاشير رفض (BUG-4430)
        $pairing->update(['status' => $pairing->status === 'scanned' && $pairing->isOpen() ? 'rejected' : 'revoked']);

        return response()->json(['screens' => $this->list($register)]);
    }

    /** نقطة البيع ترسل السلة أو «شكرًا» للشاشات المربوطة */
    public function push(Request $request): JsonResponse
    {
        $register = $this->register($request, (int) $request->input('register'));
        $data = $request->validate(['state' => ['required', 'array'], 'state.type' => ['required', 'in:cart,done']]);
        abort_if(strlen(json_encode($data['state'])) > 200_000, 413);
        if (! CustomerScreens::hasScreens($register)) {
            return response()->json(['screens' => 0]);
        }
        CustomerScreens::push($register, $request->input('state'));

        // حالة «شبكة — على شاشة العميل» الآن (TAS-4036): تتغير باتصال الشاشة وNFC فيها
        return response()->json(['screens' => 1, 'screen_card' => ScreenCard::forPos($register)]);
    }

    // ===== الجهاز الآخر (بلا دخول) =====

    /** الرابط الموحد /cs: الشاشة المربوطة تعود إلى شاشتها، وإلا يظهر كودها (نفسه بعد إعادة التحميل حتى ينتهي) */
    public function code(Request $request): View|BaseResponse
    {
        foreach (['cs_screen', 'cs_wait'] as $cookie) {
            $secret = (string) $request->cookie($cookie);
            if ($secret !== '' && $this->paired($secret)) {
                return redirect()->route('screens.show', $secret);
            }
        }
        $p = DisplayPairing::where('origin', 'screen')->where('secret', (string) $request->cookie('cs_wait'))->first();
        if (! $p || ! $p->isOpen()) {
            $p = CustomerScreens::open($request->userAgent());
        }

        return response()->view('screens.code', ['p' => $p])
            ->withCookie(Cookie::make('cs_wait', $p->secret, DisplayPairing::TTL_MINUTES + 1, null, null, null, true, false, 'lax'));
    }

    /** الشاشة كتبت كود الصندوق: طلب ربط، ثم صفحة رقم التحقق حتى يوافق الكاشير */
    /** تطبيق شاشة العميل لأندرويد (TAS-3445): نسخة من «لفين plus» تبدأ في وضع شاشة العميل */
    public function apk(): BaseResponse
    {
        $file = public_path('downloads/lfeen-cs.apk');
        abort_unless(is_file($file), 404);

        return response()->download($file, 'lfeen-customer-display.apk', ['Content-Type' => 'application/vnd.android.package-archive']);
    }

    public function send(Request $request): BaseResponse
    {
        $request->merge(['code' => CustomerScreens::digits($request->input('code'))]);
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $p = CustomerScreens::request($data['code'], $request->userAgent());
        if (! $p) {
            return back()->withInput()->withErrors(['code' => __('الكود غير صحيح أو انتهت صلاحيته. أنشئ كودًا جديدًا من نقطة البيع: «شاشة العميل» ثم «ربط جهاز آخر».')]);
        }

        return redirect()->route('screens.pair', $p->token)
            ->withCookie(Cookie::make('screen_'.substr($p->token, 0, 12), $p->secret, DisplayPairing::TTL_MINUTES + 1, null, null, null, true, false, 'lax'));
    }

    /** صفحة المسح: تعرض الرقم الذي يختاره الكاشير، ثم تنتقل إلى الشاشة بعد الربط */
    public function pair(Request $request, string $token): View|BaseResponse
    {
        $cookie = 'screen_'.substr($token, 0, 12);
        $p = DisplayPairing::with('register.branch.establishment')->where('token', $token)->first();
        $mine = $p && $p->secret && hash_equals($p->secret, (string) $request->cookie($cookie));

        if ($p && $mine && $p->status === 'paired') {
            return redirect()->route('screens.show', $p->secret);
        }
        if ($p && ! $mine) {
            $p = CustomerScreens::scan($token, $request->userAgent()) ?? $p;
            $mine = (bool) $p->secret && $p->wasChanged('secret');
        }
        if (! $p || ! $mine || ! $p->isOpen()) {
            return response()->view('screens.pair', ['p' => null, 'establishment' => $p?->register?->branch->establishment], $p ? 410 : 404);
        }

        return response()->view('screens.pair', ['p' => $p, 'establishment' => $p->register->branch->establishment])
            ->withCookie(Cookie::make($cookie, $p->secret, DisplayPairing::TTL_MINUTES + 1, null, null, null, true, false, 'lax'));
    }

    /** الجهاز الآخر ينتظر اختيار الكاشير */
    public function pairStatus(string $token): JsonResponse
    {
        $p = DisplayPairing::where('token', $token)->first();
        $status = ! $p ? 'expired' : (in_array($p->status, ['paired', 'rejected'], true) || $p->isOpen() ? $p->status : 'expired');

        return response()->json(['status' => $status]);
    }

    /** شاشة العميل على الجهاز المربوط */
    public function screen(Request $request, string $secret): View|Response
    {
        $p = $this->paired($secret);
        if (! $p) {
            return response()->view('screens.pair', ['p' => null, 'establishment' => null, 'unlinked' => true], 410);
        }
        CustomerScreens::seen($p);

        // الربط محفوظ على الجهاز: الرابط الموحد /cs يعيده إلى هذه الشاشة حتى تُفصل من نقطة البيع
        return response()->view('pos-display', ['remote' => ['state' => route('screens.state', $secret), 'logo' => route('screens.logo', $secret), 'manifest' => route('screens.manifest', $secret), 'interval' => 1500]]
            + array_diff_key(CustomerScreens::viewData($p->register, $request->getHost()), ['remote' => 1]))
            ->withCookie(Cookie::forever('cs_screen', $secret, null, null, null, true, false, 'lax'));
    }

    /** آخر حالة: 204 إن لم تتغير منذ النسخة v، و410 إن فُك الربط */
    public function state(Request $request, string $secret): JsonResponse|Response
    {
        $p = $this->paired($secret);
        if (! $p) {
            return response()->json(['status' => 'unlinked'], 410);
        }
        CustomerScreens::seen($p);
        // قارئ البطاقات في جهاز الشاشة (تطبيق الموظف، TAS-4036): on جاهز، وoff مطفأ، وnone لا يدعم
        $reader = $request->query('reader');
        if (in_array($reader, ['on', 'off', 'none'], true) && $p->card_reader !== $reader) {
            $p->forceFill(['card_reader' => $reader, 'last_seen_at' => now()])->saveQuietly();
        }
        $s = CustomerScreens::state($p->cash_register_id);
        // مبلغ بانتظار الدفع اللاتلامسي على هذه الشاشة (TAS-3614)، وانتهاؤه يُبلَّغ للشاشة التي تعرضه
        $pay = $this->pendingPay($p);
        $shown = (string) $request->query('pay');
        if (! $pay && $shown === '' && (! $s || (int) $request->query('v') === $s['v'])) {
            return response()->noContent();
        }
        if (! $pay && $shown !== '' && $s && (int) $request->query('v') === $s['v']) {
            return response()->json(['v' => $s['v'], 'state' => null, 'pay' => null]);
        }

        return response()->json(($s ?? ['v' => 0, 'state' => null]) + ['pay' => $pay ? $this->payPayload($p, $pay) : null]);
    }

    // ===== الدفع اللاتلامسي من خلف شاشة العميل (TAS-3614) =====

    /** آخر عملية SoftPOS معلّقة لصندوق الشاشة لم تلتقطها شاشة أخرى */
    private function pendingPay(DisplayPairing $p): ?TerminalTransaction
    {
        $tx = TerminalTransaction::where('cash_register_id', $p->cash_register_id)->where('status', 'pending')
            ->where('created_at', '>=', now()->subMinutes(TerminalBridgeController::TTL_MINUTES))
            ->whereHas('terminal', fn ($q) => $q->where('integration', 'integrated'))->where(self::onScreen(...))
            ->latest('id')->first();

        return $tx && (! $tx->screenClaimed() || (int) $tx->raw['screen'] === $p->id) ? $tx : null;
    }

    /** عمليات شاشة العميل: مزوّدو SoftPOS، ونير باي حين بدأته نقطة البيع على الموقع (لا عمليات جوال الموظف) */
    private static function onScreen($q): void
    {
        $q->whereHas('terminal', fn ($t) => $t->whereIn('driver', TerminalManager::SCREEN))
            ->orWhere(fn ($q) => $q->where('raw->via', 'screen')->whereHas('terminal', fn ($t) => $t->whereIn('driver', TerminalManager::APP)));
    }

    private function payPayload(DisplayPairing $p, TerminalTransaction $tx): array
    {
        $manager = app(TerminalManager::class);

        return [
            'uuid' => $tx->uuid,
            // استرداد مرتجع إلى البطاقة نفسها (BUG-5211): refund_of = intentUUID لعملية الشراء في نير باي
            'type' => $tx->type,
            'refund_of' => $tx->type === 'refund' ? ($tx->raw['refund_of'] ?? null) : null,
            'amount' => (float) $tx->amount,
            'minor' => (int) round($tx->amount * 100),
            'currency' => 'SAR',
            'reference' => $tx->reference(),
            'claimed' => $tx->screenClaimed(),
            'cancel' => isset($tx->raw['cancel']), // ألغاها الكاشير بعد أن بدأت الشاشة (BUG-5211)
            'claim_url' => route('screens.pay.claim', [$p->secret, $tx->uuid]),
            'result_url' => route('screens.pay.result', [$p->secret, $tx->uuid]),
            'stage_url' => route('screens.pay.stage', [$p->secret, $tx->uuid]),
            // نير باي: التطبيق يهيّئ Terminal SDK ويدخل بـ JWT الجهاز ثم يقرأ البطاقة (TAS-4036)
            'provider' => $manager->runsOnApp($tx->terminal)
                ? ['driver' => 'nearpay', 'simulator' => false, 'terminal_id' => $tx->terminal->terminal_id, 'timeout' => (int) config('nearpay.timeout', 120), 'nearpay' => NearPay::appConfig($tx->terminal)]
                : $manager->screenConfig($tx->terminal),
        ];
    }

    /** الشاشة تبدأ الدفع: تُحجز العملية لها فلا تستدعيها شاشة أخرى للصندوق نفسه، ولا يلغيها الكاشير */
    public function payClaim(Request $request, string $secret, string $uuid): JsonResponse
    {
        [$p, $tx] = $this->screenPay($secret, $uuid);
        $device = $request->validate(['nfc' => ['nullable', 'in:on,off,none,unknown'], 'app' => ['nullable', 'string', 'max:40']]);

        $ok = DB::transaction(function () use ($p, $tx, $device) {
            $tx = TerminalTransaction::lockForUpdate()->find($tx->id);
            if ($tx->status !== 'pending' || ($tx->screenClaimed() && (int) $tx->raw['screen'] !== $p->id)) {
                return false;
            }
            $tx->forceFill(['raw' => ($tx->raw ?? []) + ['screen' => $p->id, 'device' => array_filter($device)]])->save();

            return true;
        });
        abort_unless($ok, 409, __('أُلغيت هذه العملية أو بدأت على شاشة أخرى.'));

        return response()->json(['ok' => true]);
    }

    /** نتيجة تطبيق المزوّد على الشاشة ← حساب الجهاز، ونقطة البيع تتابعها ثم تصدر الفاتورة */
    public function payResult(Request $request, string $secret, string $uuid, TerminalPaymentService $payments): JsonResponse
    {
        [$p, $tx] = $this->screenPay($secret, $uuid, pendingOnly: false);
        abort_unless($tx->status !== 'pending' || (int) ($tx->raw['screen'] ?? 0) === $p->id, 409, __('ابدأ الدفع من الشاشة أولًا.'));
        $data = $request->validate(TerminalPaymentService::RESULT_RULES);
        $tx = $payments->bridgeResult($tx, $data, 'screen', TerminalBridgeController::TTL_MINUTES);

        return response()->json(['status' => $tx->status, 'approved' => $tx->status === 'approved', 'message' => $tx->message]);
    }

    /** مرحلة القراءة على الشاشة لنقطة البيع: بانتظار البطاقة، ثم القراءة، ثم الرقم السري، ثم موافقة البنك */
    public function payStage(Request $request, string $secret, string $uuid): JsonResponse
    {
        [$p, $tx] = $this->screenPay($secret, $uuid);
        $data = $request->validate(['stage' => ['required', 'in:waiting,reading,pin,processing']]);
        abort_unless((int) ($tx->raw['screen'] ?? 0) === $p->id, 409, __('ابدأ الدفع من الشاشة أولًا.'));
        $tx->forceFill(['raw' => ['stage' => $data['stage']] + ($tx->raw ?? [])])->save();

        return response()->json(['ok' => true]);
    }

    /** @return array{DisplayPairing, TerminalTransaction} */
    private function screenPay(string $secret, string $uuid, bool $pendingOnly = true): array
    {
        $p = $this->paired($secret);
        abort_unless($p, 410);
        $tx = TerminalTransaction::where('uuid', $uuid)->where('cash_register_id', $p->cash_register_id)->where(self::onScreen(...))->first();
        abort_unless($tx, 404);
        abort_if($pendingOnly && $tx->status !== 'pending', 409, __('أُلغيت هذه العملية أو انتهت.'));

        return [$p, $tx];
    }

    /** شعار المنشأة للشاشة المربوطة (مسار brand.logo يحتاج دخولًا) */
    public function logo(string $secret): BaseResponse
    {
        // شعار هوية الفرع إن كانت له (TAS-2971)، و?dark=1 نسخته الداكنة
        $branch = $this->paired($secret)?->register->branch;
        $path = $branch ? \App\Support\BranchBrand::logoPath($branch, request()->boolean('dark')) : null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg', 'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /**
     * ملف تثبيت شاشة العميل تطبيقًا بملء الشاشة (TAS-3430). صفحة الشاشة المربوطة تفتحها نفسها، لأن التطبيق المثبّت
     * في iOS له كوكيز منفصلة عن Safari فلا يعرف ربطه من الرابط الموحد، وبعد فك الربط يفتح الرابط الموحد فيظهر كود جديد.
     * المعرّف والنطاق ثابتان: تطبيق واحد على الجهاز تبقى صفحات الربط والشاشة كلها داخله.
     */
    public function manifest(?string $secret = null): JsonResponse
    {
        $p = $secret ? $this->paired($secret) : null;
        $branch = $p?->register->branch;
        $brand = $branch ? \App\Support\BranchBrand::name($branch, $branch->establishment) : \App\Support\Brand::name();
        $locale = app()->getLocale();

        return response()->json([
            'id' => '/cs',
            'name' => __('شاشة العميل').' — '.$brand,
            'short_name' => $brand,
            'description' => __('شاشة مقابل العميل تعرض السلة والإجمالي من نقطة البيع.'),
            'lang' => $locale,
            'dir' => \App\Support\Locales::dir($locale),
            'start_url' => $p ? '/screen/'.$p->secret : '/cs',
            'scope' => '/',
            'display' => 'fullscreen',
            'display_override' => ['fullscreen', 'standalone'],
            'orientation' => 'any',
            'background_color' => '#f8fafc',
            'theme_color' => '#f8fafc',
            'icons' => [
                ['src' => asset('brand/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => asset('brand/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function paired(string $secret): ?DisplayPairing
    {
        return DisplayPairing::with('register.branch.establishment')->where('secret', $secret)->where('status', 'paired')
            ->whereHas('register', fn ($q) => $q->where('is_active', true))->first();
    }

    private function register(Request $request, int $id): CashRegister
    {
        abort_unless($request->user()->can('sell'), 403);

        return CashRegister::forUser($request->user())->where('is_active', true)->findOrFail($id);
    }

    private function own(Request $request, DisplayPairing $pairing): CashRegister
    {
        // كود الشاشة لا صندوق له حتى يكتبه الكاشير، فلا يخص أحدًا بعد
        abort_if($pairing->cash_register_id === null, 404);

        return $this->register($request, $pairing->cash_register_id);
    }

    private function list(CashRegister $register): array
    {
        return CustomerScreens::screens($register)->map(fn (DisplayPairing $p) => [
            'key' => $p->public_id, 'device' => self::deviceName($p->device),
            'paired_at' => $p->paired_at?->toIso8601String(), 'last_seen_at' => $p->last_seen_at?->toIso8601String(),
        ])->all();
    }

    /** اسم مختصر للجهاز من متصفحه */
    public static function deviceName(?string $ua): string
    {
        $ua = (string) $ua;
        $os = match (true) {
            str_contains($ua, 'iPad') => 'iPad', str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'Android') => 'Android', str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'Mac', str_contains($ua, 'CrOS') => 'ChromeOS', str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return $os ?? __('جهاز');
    }
}
