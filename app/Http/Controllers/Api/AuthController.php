<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Role;
use App\Models\User;
use App\Services\ApiSessions;
use App\Services\LoginSecurity;
use App\Services\PosApprovalService;
use App\Support\Addons;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** دخول تطبيق الموظف: جلسة لكل جهاز بأكسس توكن قصير ورفرش يُستبدل مع كل تجديد (TAS-3066، ApiSessions) */
class AuthController extends Controller
{
    /**
     * الدخول بالبريد أو الجوال (TAS-3101). إن كان على الحساب تحقق بخطوتين يُرسل الرمز ويُرد 422 بـ code=TWO_FACTOR_REQUIRED
     * ومعه two_factor (challenge ووصفه)، ثم POST /auth/two-factor ينشئ الجلسة. النسخ القديمة تعرض message فقط.
     * الجوال بلا password (TAS-3199): يُرسل رمز إلى الجوال بالرد نفسه (two_factor.passwordless=true)، وأخطاؤه على حقل phone.
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required_without:phone', 'nullable', 'email'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:20'],
            'password' => ['required_with:email', 'nullable', 'string'],
            ...self::DEVICE,
        ]);
        $field = ! empty($data['email']) ? 'email' : 'phone';
        $device = ['device_name' => $data['device_name'], 'device_id' => $data['device_id'] ?? null, 'platform' => $data['platform'] ?? null];
        if ($field === 'phone' && empty($data['password'])) { // الجوال وحده (TAS-3199): رمز على الجوال يكمل الدخول
            return self::challengeResponse(LoginSecurity::phoneLogin($data['phone'], $request, 'api', $device));
        }
        try {
            $user = LoginSecurity::check(User::class, $data[$field], $data['password'], $request, $field, 'api');
        } catch (ValidationException $e) {
            // رسالة النسخ السابقة على حقل email
            throw ValidationException::withMessages(['email' => [$e->errors()[$field][0] === __('بيانات الدخول غير صحيحة.') ? __('البريد أو كلمة المرور غير صحيحة.') : $e->errors()[$field][0]]]);
        }
        if ($method = LoginSecurity::method($user)) {
            return self::challengeResponse(LoginSecurity::begin($user, $method, 'api', $device));
        }

        return $this->open($request, $user, $device, null);
    }

    /** 422 بـ code=TWO_FACTOR_REQUIRED ومعه two_factor (challenge ووصفه)، والتطبيق يعرض شاشة الرمز */
    private static function challengeResponse(string $token): JsonResponse
    {
        $c = LoginSecurity::describe(LoginSecurity::challenge($token));

        return response()->json([
            'message' => self::codePrompt($c), 'code' => 'TWO_FACTOR_REQUIRED',
            'two_factor' => ['challenge' => $token, 'expires_in' => LoginSecurity::CHALLENGE_MINUTES * 60] + $c,
        ], 422);
    }

    /** رمز التحقق (أو رمز استرداد) لإكمال الدخول ← نفس رد الدخول */
    public function twoFactor(Request $request): JsonResponse
    {
        $data = $request->validate(['challenge' => ['required', 'string', 'max:100'], 'code' => ['required', 'string', 'max:20']]);
        $c = LoginSecurity::challenge($data['challenge']);
        if (! $c || $c['channel'] !== 'api') {
            return response()->json(['message' => __('انتهت مهلة التحقق — سجّل الدخول من جديد.'), 'code' => 'TWO_FACTOR_EXPIRED'], 401);
        }
        try {
            $user = LoginSecurity::verify($data['challenge'], $data['code'], $request);
        } catch (ValidationException $e) {
            if (! LoginSecurity::challenge($data['challenge'])) {
                return response()->json(['message' => $e->errors()['code'][0], 'code' => 'TWO_FACTOR_EXPIRED'], 401);
            }
            throw $e;
        }
        if ($next = LoginSecurity::afterPasswordless($user, $c, $request)) { // بعد رمز الجوال: تطبيق المصادقة لمن اختاره
            return self::challengeResponse($next);
        }
        $device = $c['context'];
        unset($device['passwordless']);

        return $this->open($request, $user, $device, $c['method']);
    }

    /** إعادة إرسال الرمز، أو طريقة أخرى (method: sms|email|totp) ← وصف التحدي */
    public function twoFactorResend(Request $request): JsonResponse
    {
        $data = $request->validate(['challenge' => ['required', 'string', 'max:100'], 'method' => ['nullable', 'in:sms,email,totp']]);
        $c = LoginSecurity::challenge($data['challenge']);
        if (! $c || $c['channel'] !== 'api') {
            return response()->json(['message' => __('انتهت مهلة التحقق — سجّل الدخول من جديد.'), 'code' => 'TWO_FACTOR_EXPIRED'], 401);
        }
        $c = LoginSecurity::describe(LoginSecurity::resend($data['challenge'], $data['method'] ?? null));

        return response()->json(['message' => self::codePrompt($c), 'two_factor' => ['challenge' => $data['challenge']] + $c]);
    }

    private const DEVICE = [
        'device_name' => ['required', 'string', 'max:100'],
        'device_id' => ['nullable', 'string', 'max:64'],
        'platform' => ['nullable', 'string', 'in:android,ios,web,windows,macos,linux'],
    ];

    private static function codePrompt(array $c): string
    {
        return match ($c['method']) {
            'totp' => __('اكتب الرمز الظاهر في تطبيق المصادقة.'),
            'email' => __('أرسلنا رمز التحقق إلى بريدك :dest.', ['dest' => $c['destination']]),
            default => __('أرسلنا رمز التحقق إلى جوالك :dest.', ['dest' => $c['destination']]),
        };
    }

    /** جلسة لكل جهاز: الدخول من الجهاز نفسه يغلق جلسته السابقة */
    private function open(Request $request, User $user, array $device, ?string $method): JsonResponse
    {
        [, $tokens] = ApiSessions::open($user, $request, $device['device_name'], $device['device_id'] ?? null, $device['platform'] ?? null);
        $user->forceFill(['last_login_at' => now()])->save();
        LoginSecurity::log('web', $user, 'login', $request, 'api', $method);

        return response()->json($tokens + ['user' => self::profile($user)]);
    }

    /** تجديد الأكسس توكن بالرفرش (يُستبدل الاثنان). الرفض 401 برمز في code، والتطبيق يعود إلى شاشة الدخول */
    public function refresh(Request $request): JsonResponse
    {
        $data = $request->validate(['refresh_token' => ['required', 'string', 'max:200']]);
        try {
            [, $tokens] = ApiSessions::refresh($data['refresh_token'], $request);
        } catch (DomainException $e) {
            return response()->json(['message' => match ($e->getMessage()) {
                ApiSessions::EXPIRED => __('انتهت مدة الجلسة، سجّل الدخول من جديد.'),
                ApiSessions::REUSED => __('أُنهيت الجلسة لحمايتها لأن رمز التجديد استُخدم مرتين. سجّل الدخول من جديد.'),
                ApiSessions::INACTIVE => __('الحساب موقوف.'),
                default => __('الجلسة غير صالحة، سجّل الدخول من جديد.'),
            }, 'code' => $e->getMessage()], 401);
        }

        return response()->json($tokens);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => self::profile($request->user())]);
    }

    /**
     * تبديل الموظف على جهاز مشترك برمزه السريع (رمز الموافقة في المستخدمين، TAS-3624): جلسة للموظف صاحب الرمز على الجهاز نفسه،
     * وتُغلق جلسة من قبله. الموظف يحتاج صلاحية البيع، ومع cash_register_id يحتاج الوصول إلى الصندوق. خمس محاولات خاطئة بالدقيقة للجهاز.
     */
    public function switchUser(Request $request): JsonResponse
    {
        $data = $request->validate(['pin' => ['required', 'digits_between:4,6'], 'cash_register_id' => ['nullable', 'integer']],
            ['pin.digits_between' => __('الرمز من 4 إلى 6 أرقام.')]);
        $current = ApiSessions::current($request);
        $key = self::pinThrottle($request);
        $user = PosApprovalService::byPin($request->user()->establishment_id, $data['pin']);
        $register = $user && ! empty($data['cash_register_id']) ? CashRegister::forUser($user)->find($data['cash_register_id']) : null;
        $error = match (true) {
            ! $user => __('الرمز غير صحيح.'),
            ! $user->can('sell') => __('«:name» ليست لديه صلاحية البيع.', ['name' => $user->name]),
            ! empty($data['cash_register_id']) && ! $register => __('«:name» لا يعمل على هذا الصندوق.', ['name' => $user->name]),
            default => null,
        };
        if ($error) {
            RateLimiter::hit($key, 60);
            LoginSecurity::log('web', $user, 'failed', $request, 'api', 'pin');
            throw ValidationException::withMessages(['pin' => $error]);
        }
        RateLimiter::clear($key);
        $device = ['device_name' => $current?->device_name ?? (string) $request->user()->currentAccessToken()?->name, 'device_id' => $current?->device_id, 'platform' => $current?->platform];
        if ($user->isNot($request->user())) {
            $current ? ApiSessions::revoke($current, 'switch') : $request->user()->currentAccessToken()?->delete();
        }

        return $this->open($request, $user, $device, 'pin');
    }

    /**
     * تعيين الموظف رمزه السريع بنفسه من شاشة قفل الجهاز (BUG-4670): من لا رمز له يعيّنه ويؤكده بدل أن يُطلب منه رمز غير موجود،
     * ومن له رمز يغيّره برمزه الحالي. يشارك حد المحاولات مع التبديل، فلا يصير رفض الرمز المكرر طريقًا لتخمين رموز الآخرين.
     */
    public function setPin(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'pin' => ['required', 'digits_between:4,6', 'confirmed'],
            'current_pin' => [$user->pos_pin ? 'required' : 'nullable', 'string'],
        ], ['pin.digits_between' => __('الرمز من 4 إلى 6 أرقام.'), 'pin.confirmed' => __('الرمزان غير متطابقين.'), 'current_pin.required' => __('أدخل رمزك الحالي.')]);
        $key = self::pinThrottle($request);
        $error = match (true) {
            $user->pos_pin && ! Hash::check((string) $data['current_pin'], $user->pos_pin) => ['current_pin' => __('الرمز الحالي غير صحيح.')],
            (bool) PosApprovalService::byPin($user->establishment_id, $data['pin'], $user->id) => ['pin' => __('هذا الرمز غير متاح — اختر رمزًا آخر.')],
            default => null,
        };
        if ($error) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages($error);
        }
        RateLimiter::clear($key);
        $user->forceFill(['pos_pin' => $data['pin']])->save();

        return response()->json(['message' => __('عُيّن رمزك السري.'), 'user' => self::profile($user)]);
    }

    /** حد محاولات الرمز السريع على الجهاز: خمس محاولات خاطئة بالدقيقة للتبديل والتعيين معًا */
    private static function pinThrottle(Request $request): string
    {
        $current = ApiSessions::current($request);
        $key = 'api-pin:'.$request->user()->establishment_id.':'.($current?->device_id ?? $current?->id ?? $request->user()->id);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['pin' => __('محاولات كثيرة — انتظر :seconds ثانية.', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        return $key;
    }

    /** يغلق جلسة هذا الجهاز (أكسس ورفرش) */
    public function logout(Request $request): JsonResponse
    {
        $session = ApiSessions::current($request);
        $session ? ApiSessions::revoke($session, 'logout') : $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('تم تسجيل الخروج.')]);
    }

    /** الأجهزة المتصلة بحساب المستخدم في التطبيق */
    public function sessions(Request $request): JsonResponse
    {
        $current = ApiSessions::current($request)?->id;

        return response()->json(['data' => ApiSessions::list($request->user())->map(fn ($s) => [
            'id' => $s->public_id, 'device_name' => $s->device_name, 'platform' => $s->platform, 'ip' => $s->ip,
            'last_used_at' => $s->seen_at?->toIso8601String(), 'created_at' => $s->created_at->toIso8601String(),
            'expires_at' => $s->expires_at->toIso8601String(), 'current' => $s->id === $current,
        ])->all()]);
    }

    /** إنهاء جلسة جهاز من جلسات المستخدم نفسه */
    public function endSession(Request $request, string $session): JsonResponse
    {
        $row = $request->user()->apiSessions()->where('public_id', $session)->active()->firstOrFail();
        ApiSessions::revoke($row, 'user');

        return response()->json(['message' => __('أُنهيت جلسة الجهاز.')]);
    }

    /** إنهاء جلسات الأجهزة الأخرى، ويبقى هذا الجهاز */
    public function endOtherSessions(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        $count = ApiSessions::revokeAll($request->user(), 'user', $token->api_session_id, $token->id);

        return response()->json(['message' => __('أُنهيت جلسات الأجهزة الأخرى.'), 'count' => $count]);
    }

    /**
     * بيانات جهاز تطبيق الموظف وخدمات الطباعة فيه (TAS-3284): تُسجَّل في السجل ليعرف الدعم سبب تعذّر الطباعة على جهاز لا يصل إليه
     * (الشركة والطراز، وخدمة Sunmi، وخدمات الطابعات، وإضافات الطباعة في أندرويد).
     */
    public function deviceInfo(Request $request): JsonResponse
    {
        $data = $request->validate([
            'manufacturer' => ['nullable', 'string', 'max:80'], 'brand' => ['nullable', 'string', 'max:80'], 'model' => ['nullable', 'string', 'max:80'],
            'device' => ['nullable', 'string', 'max:80'], 'android' => ['nullable', 'string', 'max:20'], 'app_version' => ['nullable', 'string', 'max:20'],
            'sunmi_service' => ['nullable', 'boolean'],
            'printer_packages' => ['nullable', 'array', 'max:20'], 'printer_packages.*' => ['string', 'max:120'],
            'print_services' => ['nullable', 'array', 'max:20'], 'print_services.*' => ['string', 'max:120'],
            // محرك الويب في الجهاز (TAS-3482)
            'webview' => ['nullable', 'string', 'max:40'], 'webview_package' => ['nullable', 'string', 'max:120'],
            // سجل اتصال طابعة البلوتوث (BUG-4551): للدعم فقط، في سجل الخادم
            'bluetooth_log' => ['nullable', 'array', 'max:40'], 'bluetooth_log.*' => ['string', 'max:300'],
        ]);
        $u = $request->user();
        Log::info('staff-device', $data + ['user_id' => $u->id, 'establishment_id' => $u->establishment_id]);
        // على جلسة الجهاز: يراها التاجر في حسابه والمنصة في سجل المتجر
        if ($session = ApiSessions::current($request)) {
            $session->forceFill(['device' => array_merge($session->device ?? [], array_filter(
                Arr::only($data, ['manufacturer', 'brand', 'model', 'android', 'app_version', 'webview', 'webview_package']),
                fn ($v) => $v !== null && $v !== '',
            ))])->saveQuietly();
        }

        return response()->json(['ok' => true]);
    }

    public static function profile(User $user): array
    {
        $user->loadMissing('establishment', 'branches');
        $est = $user->establishment;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->roleName(),
            // للموظف رمز سريع؟ شاشة قفل التطبيق تطلب تعيينه بدل إدخاله (BUG-4670)
            'has_pin' => (bool) $user->pos_pin,
            'permissions' => array_values(array_filter(Role::keys(), fn ($p) => $user->can($p))),
            'establishment' => ['id' => $est->id, 'name' => $est->name, 'name_en' => $est->name_en, 'brand' => $est->displayBrand(), 'logo' => $est->logoUrl(), 'logo_mono' => (bool) ($est->logoUrl() && $est->logoMono()), 'vat_number' => $est->vat_number, 'prices_include_vat' => (bool) $est->prices_include_vat, 'currency' => 'SAR',
                // إضافة الورشة: يظهر «استلام السيارات» لموظف المعاينة في التطبيق (TAS-3285)
                'workshop' => Addons::on($est, 'workshop'),
                // شركة الشحن: تظهر «الشحنات» في التطبيق (TAS-3370)
                'courier' => Addons::chosen($est, 'courier') && Addons::on($est, 'courier'),
                // المتجر الإلكتروني: تبويب «طلبات المتجر» في «طلباتي» بالتطبيق (TAS-3840)
                'online_store' => Addons::on($est, 'online_store')],
            'branches' => Branch::whereIn('id', $user->branchIds())->orderBy('code')->get(['id', 'public_id', 'code', 'name'])->toArray(),
        ];
    }
}
