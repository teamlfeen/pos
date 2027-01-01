<?php

namespace App\Services;

use App\Mail\AccountNotice;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Platform\DemoAccounts;
use App\Support\Brand;
use App\Support\Sms;
use App\Support\Totp;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * الدخول بالبريد أو الجوال مع التحقق بخطوتين (TAS-3101) لمستخدمي المتاجر (web) ومشرفي المنصة (platform) وتطبيق الموظف.
 *
 * - الطريقة: sms (الافتراضي) أو email أو totp (تطبيق مصادقة)، ورموز استرداد تُقبل دائمًا. المالك ومشرف المنصة عليهما التحقق
 *   إجباريًا (config auth.two_factor.default)، ولغيرهما اختياري. sms بلا جوال يتحوّل إلى البريد.
 * - التحدي في الكاش برمز عشوائي (15 دقيقة): الرمز صالح 10 دقائق، وخمس محاولات للرمز، وإعادة الإرسال بعد دقيقة، وخمسة رموز للتحدي.
 * - «تذكر هذا الجهاز» 30 يومًا (كوكي برمز عشوائي، والمخزّن تجزئته)، وسجل الدخول login_events، وبريد عند الدخول من جهاز جديد.
 */
class LoginSecurity
{
    public const METHODS = ['sms' => 'رمز على الجوال', 'email' => 'رمز على البريد', 'totp' => 'تطبيق المصادقة'];

    public const CHALLENGE_MINUTES = 15;

    public const CODE_MINUTES = 10;

    public const RESEND_SECONDS = 60;

    public const MAX_SENDS = 5;

    public const MAX_ATTEMPTS = 5;

    public const TRUST_DAYS = 30;

    public const RECOVERY_COUNT = 8;

    /** محاولات كلمة المرور الخاطئة لكل حساب قبل الإيقاف المؤقت (15 دقيقة) */
    public const MAX_FAILED = 10;

    public static function guard(Authenticatable $u): string
    {
        return $u instanceof PlatformAdmin ? 'platform' : 'web';
    }

    // ── البحث بالبريد أو الجوال ──────────────────────────────────────────

    /** يحوّل ما كتبه المستخدم إلى [الحقل، القيمة]: بريد إن احتوى @، وإلا جوال بصيغة 05XXXXXXXX */
    public static function identify(string $login): array
    {
        $login = trim($login);

        return str_contains($login, '@') ? ['email', strtolower($login)] : ['phone', AccountSecurity::phone($login)];
    }

    /** @param class-string<User|PlatformAdmin> $model */
    public static function find(string $model, string $login): User|PlatformAdmin|null
    {
        [$field, $value] = self::identify($login);
        if ($field === 'phone') {
            if (! preg_match('/^05\d{8}$/', $value)) {
                return null;
            }
            $values = [$value, '966'.substr($value, 1), '+966'.substr($value, 1), substr($value, 1)];
            $found = $model::query()->whereIn('phone', $values)->limit(2)->get();

            return $found->count() === 1 ? $found->first() : null; // الجوال المكرر لا يُعتمد للدخول
        }

        return $model::query()->whereRaw('LOWER(email) = ?', [$value])->first();
    }

    /**
     * يتحقق من كلمة المرور مع حد للمحاولات الخاطئة لكل حساب (فوق حد العنوان في المسار)، ويسجّل الفشل.
     *
     * @param  class-string<User|PlatformAdmin>  $model
     */
    public static function check(string $model, string $login, string $password, Request $request, string $field, string $channel = 'web'): User|PlatformAdmin
    {
        $guard = $model === PlatformAdmin::class ? 'platform' : 'web';
        $key = 'login-fail:'.$guard.':'.sha1(implode('|', self::identify($login)));
        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILED)) {
            throw ValidationException::withMessages([$field => __('محاولات خاطئة كثيرة — حاول بعد :minutes دقيقة.', ['minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))])]);
        }
        $u = self::find($model, $login);
        $passwordOk = $u && Hash::check($password, $u->password);
        if (! $passwordOk || ! $u->is_active) {
            if (! $passwordOk) {
                RateLimiter::hit($key, 15 * 60);
            }
            self::log($guard, $u, 'failed', $request, $channel, identifier: $login);
            throw ValidationException::withMessages([$field => $passwordOk ? __('الحساب موقوف.') : __('بيانات الدخول غير صحيحة.')]);
        }
        RateLimiter::clear($key);

        return $u;
    }

    /**
     * الدخول برقم الجوال بلا كلمة مرور (TAS-3199): يجد حساب المتجر بالجوال ويرسل إليه رمزًا، ويرجع رمز التحدي.
     * الرمز هو ما يثبت الهوية، فلكل رقم حد للطلبات (MAX_SENDS كل 15 دقيقة) فوق حد العنوان في المسار.
     */
    public static function phoneLogin(string $phone, Request $request, string $channel, array $context = []): string
    {
        $key = 'login-phone:'.sha1(AccountSecurity::phone($phone));
        if (RateLimiter::tooManyAttempts($key, self::MAX_SENDS)) {
            throw ValidationException::withMessages(['phone' => __('طلبت رموزًا كثيرة — حاول بعد :minutes دقيقة.', ['minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))])]);
        }
        $u = self::find(User::class, $phone);
        if (! $u || ! $u->is_active) {
            self::log('web', $u, 'failed', $request, $channel, identifier: $phone);
            throw ValidationException::withMessages(['phone' => $u ? __('الحساب موقوف.') : __('لا يوجد حساب بهذا الرقم — ادخل بالبريد الإلكتروني.')]);
        }
        RateLimiter::hit($key, 15 * 60);
        try {
            return self::begin($u, 'sms', $channel, ['passwordless' => true] + $context);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['phone' => $e->errors()['code'] ?? $e->errors()]);
        }
    }

    /**
     * بعد رمز الجوال في الدخول بلا كلمة مرور: من اختار تطبيق المصادقة يكمل به (ما لم يكن الجهاز موثوقًا)، فلا يكفي الجوال وحده.
     * يرجع رمز التحدي الجديد، أو null إن اكتمل الدخول.
     */
    public static function afterPasswordless(User|PlatformAdmin $u, array $c, Request $request): ?string
    {
        if (empty($c['context']['passwordless']) || $c['method'] === 'totp' || self::method($u) !== 'totp' || self::trusted($u, $request)) {
            return null;
        }
        $context = $c['context'];
        unset($context['passwordless']);

        return self::begin($u, 'totp', $c['channel'], $context);
    }

    // ── الطريقة ───────────────────────────────────────────────────────────

    /** هل التحقق بخطوتين إجباري على الحساب؟ (المالك ومشرف المنصة، عدا حسابات المعاينة) */
    public static function mandatory(User|PlatformAdmin $u): bool
    {
        return (bool) config('auth.two_factor.default')
            && ($u instanceof PlatformAdmin || $u->isOwner())
            && ! str_ends_with(strtolower((string) $u->email), '@'.DemoAccounts::DOMAIN);
    }

    /** الطريقة الفعلية للحساب، وnull إن لم يكن عليه تحقق */
    public static function method(User|PlatformAdmin $u): ?string
    {
        $chosen = $u->two_factor;
        if ($chosen === null || $chosen === 'off') {
            return self::mandatory($u) ? self::fallback($u) : null;
        }
        if ($chosen === 'totp' && $u->two_factor_secret && $u->two_factor_confirmed_at) {
            return 'totp';
        }
        if ($chosen === 'email' && $u->email) {
            return 'email';
        }

        return self::fallback($u);
    }

    /** الطرق المتاحة للحساب في شاشة الرمز */
    public static function available(User|PlatformAdmin $u): array
    {
        return array_values(array_filter([
            $u->phone ? 'sms' : null,
            $u->email ? 'email' : null,
            $u->two_factor_secret && $u->two_factor_confirmed_at ? 'totp' : null,
        ]));
    }

    private static function fallback(User|PlatformAdmin $u): ?string
    {
        return $u->phone ? 'sms' : ($u->email ? 'email' : null);
    }

    // ── التحدي ────────────────────────────────────────────────────────────

    /**
     * يبدأ التحدي ويرسل الرمز (للجوال والبريد). يرجع الرمز العشوائي للتحدي ووصفه للواجهة.
     *
     * @param  array<string,mixed>  $context  ما يلزم لإكمال الدخول (remember، intended، بيانات الجهاز في التطبيق)
     */
    public static function begin(User|PlatformAdmin $u, string $method, string $channel, array $context = []): string
    {
        $token = Str::random(48);
        $data = [
            'guard' => self::guard($u), 'id' => $u->getKey(), 'method' => $method, 'channel' => $channel, 'context' => $context,
            'code' => null, 'sent_at' => null, 'sends' => 0, 'attempts' => 0, 'failures' => 0,
        ];
        if ($method !== 'totp') {
            try {
                $data = self::send($u, $data);
            } catch (ValidationException $e) {
                // بعد كلمة المرور الصحيحة: تعذّر الإرسال (حد رسائل الرقم مثلًا) لا يحبس صاحب الحساب في صفحة الدخول إن كانت له طريقة أخرى
                // أو رموز استرداد، فتُفتح شاشة الرمز بالسبب ومنها يختار البديل (مراجعة TAS-3101). الدخول بالجوال وحده يبقى كما هو.
                if (! empty($context['passwordless']) || (count(self::available($u)) < 2 && self::recoveryLeft($u) === 0)) {
                    throw $e;
                }
                $data['notice'] = Arr::first(Arr::flatten($e->errors()));
            }
        }
        Cache::put(self::key($token), $data, now()->addMinutes(self::CHALLENGE_MINUTES));

        return $token;
    }

    /**
     * اكتمل الدخول بهذا التحدي: يبقى أثره دقيقتين، فإن وصل الرمز نفسه ثانيةً من الجلسة نفسها (ضغطتان على «تحقق ودخول»،
     * أو تحديث الصفحة) يكتمل الدخول بدل رسالة «انتهت مهلة التحقق» التي كانت تُخرج صاحب الحساب (BUG-4397).
     * يُسجَّل بعد خطوة تطبيق المصادقة فقط، فلا يتخطاها أحد.
     */
    public static function completed(string $token, User|PlatformAdmin $u, string $code, bool $remember, string $method): void
    {
        Cache::put(self::key($token).':done', [
            'guard' => self::guard($u), 'id' => $u->getKey(), 'code' => self::hash(self::normalize($code)), 'remember' => $remember, 'method' => $method,
        ], now()->addMinutes(2));
    }

    /** الإرسال الثاني للرمز نفسه بعد اكتمال الدخول: مرة واحدة، وبالرمز نفسه فقط */
    public static function replay(?string $token, string $code): ?array
    {
        $d = $token ? Cache::pull(self::key($token).':done') : null;
        if (! $d || ! hash_equals($d['code'], self::hash(self::normalize($code)))) {
            return null;
        }
        $u = self::user($d);

        return $u ? ['user' => $u, 'remember' => $d['remember'], 'method' => $d['method']] : null;
    }

    private static function normalize(string $code): string
    {
        $raw = trim($code);

        return self::looksLikeRecovery($raw) ? $raw : preg_replace('/\D/', '', \App\Platform\Signup::digits($raw));
    }

    public static function challenge(?string $token): ?array
    {
        return $token ? Cache::get(self::key($token)) : null;
    }

    public static function user(array $challenge): User|PlatformAdmin|null
    {
        $u = ($challenge['guard'] === 'platform' ? PlatformAdmin::query() : User::query())->find($challenge['id']);

        return $u && $u->is_active ? $u : null;
    }

    /** إعادة إرسال الرمز، أو التحويل إلى طريقة أخرى متاحة للحساب */
    public static function resend(string $token, ?string $method = null): array
    {
        $c = self::challenge($token) ?? throw ValidationException::withMessages(['code' => __('انتهت مهلة التحقق — سجّل الدخول من جديد.')]);
        $u = self::user($c) ?? throw ValidationException::withMessages(['code' => __('انتهت مهلة التحقق — سجّل الدخول من جديد.')]);
        if ($method && $method !== $c['method']) {
            if (! in_array($method, self::available($u), true)) {
                throw ValidationException::withMessages(['code' => __('هذه الطريقة غير متاحة لحسابك.')]);
            }
            $c['method'] = $method;
            $c['code'] = null;
            $c['attempts'] = 0;
            $c['sent_at'] = null; // من لم يصله الرمز بقناة يطلبه بأخرى فورًا (عدد الإرسال الكلي محدود بـ MAX_SENDS)
        }
        if ($c['method'] !== 'totp') {
            $c = self::send($u, $c);
        }
        unset($c['notice']);
        Cache::put(self::key($token), $c, now()->addMinutes(self::CHALLENGE_MINUTES));

        return $c;
    }

    /** يتحقق من الرمز (أو رمز استرداد) ويُنهي التحدي، ويرجع الحساب */
    public static function verify(string $token, string $code, Request $request): User|PlatformAdmin
    {
        $c = self::challenge($token);
        $u = $c ? self::user($c) : null;
        if (! $c || ! $u) {
            throw ValidationException::withMessages(['code' => __('انتهت مهلة التحقق — سجّل الدخول من جديد.')]);
        }
        $raw = trim($code);
        $digits = preg_replace('/\D/', '', \App\Platform\Signup::digits($raw));

        $ok = match (true) {
            self::looksLikeRecovery($raw) => self::useRecovery($u, $raw),
            \App\Platform\Sandbox::user($u) => $digits === \App\Platform\Sandbox::CODE, // حساب التجربة: الرمز ثابت بأي طريقة
            $c['method'] === 'totp' => $u->two_factor_secret && Totp::verify($u->two_factor_secret, $digits) && self::freshTotp($u, $digits),
            default => self::codeValid($c) && hash_equals((string) $c['code'], self::hash($digits)),
        };

        if (! $ok) {
            $c['attempts']++;
            $c['failures']++;
            self::log($c['guard'], $u, 'code_failed', $request, $c['channel'], $c['method']);
            if ($c['failures'] >= self::MAX_ATTEMPTS * 2) { // التحدي كله: بعدها يعود إلى كلمة المرور
                Cache::forget(self::key($token));
                throw ValidationException::withMessages(['code' => __('محاولات خاطئة كثيرة — سجّل الدخول من جديد.')]);
            }
            Cache::put(self::key($token), $c, now()->addMinutes(self::CHALLENGE_MINUTES));
            if ($c['method'] !== 'totp' && ! self::codeValid($c)) {
                throw ValidationException::withMessages(['code' => __('انتهت صلاحية الرمز أو محاولاته — اطلب رمزًا جديدًا.')]);
            }
            $left = self::MAX_ATTEMPTS - $c['attempts'];

            throw ValidationException::withMessages(['code' => $c['method'] === 'totp' || $left <= 0
                ? __('الرمز غير صحيح.')
                : trans_choice('{1} الرمز غير صحيح — بقيت محاولة واحدة.|{2} الرمز غير صحيح — بقيت محاولتان.|[3,*] الرمز غير صحيح — بقيت :count محاولات.', $left)]);
        }
        Cache::forget(self::key($token));
        // رمز وصل إلى الجوال أو البريد ثم أُدخل صحيحًا: الوجهة موثّقة (كان حساب المالك يظهر «غير موثّق» وهو يدخل برمز جواله)
        $col = ['sms' => 'phone_verified_at', 'email' => 'email_verified_at'][$c['method']] ?? null;
        if ($u instanceof User && $col && ! self::looksLikeRecovery($raw) && $u->{$col} === null) {
            $u->forceFill([$col => now()])->save();
        }

        return $u;
    }

    /** وصف التحدي للواجهة والتطبيق: الطريقة، والوجهة المخفية، والطرق الأخرى، وثواني إعادة الإرسال، والرمز في بيئة التطوير */
    public static function describe(array $c): array
    {
        $u = self::user($c);
        $wait = $c['sent_at'] ? max(0, self::RESEND_SECONDS - now()->getTimestamp() + $c['sent_at']) : 0;
        $out = [
            'method' => $c['method'],
            'destination' => $u ? self::mask($u, $c['method']) : null,
            'methods' => $u ? self::available($u) : [],
            'resend_in' => $wait,
            'can_resend' => $c['method'] !== 'totp' && $c['sends'] < self::MAX_SENDS,
            'passwordless' => ! empty($c['context']['passwordless']), // الدخول بالجوال بلا كلمة مرور (TAS-3199)
            'notice' => $c['notice'] ?? null, // لم يُرسل الرمز بهذه الطريقة: السبب، والبديل من «طريقة أخرى» أو رمز استرداد
        ];
        if ($u && \App\Platform\Sandbox::user($u)) {
            $out['debug_code'] = \App\Platform\Sandbox::CODE;
            $out['sandbox'] = true;
        } elseif (isset($c['debug']) && ! app()->isProduction()) {
            $out['debug_code'] = $c['debug'];
        }

        return $out;
    }

    public static function mask(User|PlatformAdmin $u, string $method): ?string
    {
        if ($method === 'sms' && $u->phone) {
            $p = AccountSecurity::phone($u->phone);

            return substr($p, 0, 3).'•••••'.substr($p, -2);
        }
        if ($method === 'email' && $u->email) {
            [$name, $domain] = explode('@', $u->email, 2) + [1 => ''];

            return mb_substr($name, 0, 2).'•••@'.$domain;
        }

        return null;
    }

    private static function send(User|PlatformAdmin $u, array $c): array
    {
        if ($c['sent_at'] && now()->getTimestamp() - $c['sent_at'] < self::RESEND_SECONDS) {
            throw ValidationException::withMessages(['code' => __('أُرسل رمز قبل قليل — انتظر دقيقة ثم أعد الإرسال.')]);
        }
        if ($c['sends'] >= self::MAX_SENDS) {
            throw ValidationException::withMessages(['code' => __('طلبت رموزًا كثيرة — سجّل الدخول من جديد بعد قليل.')]);
        }
        $sandbox = \App\Platform\Sandbox::user($u);
        $code = $sandbox ? \App\Platform\Sandbox::CODE : (string) random_int(100000, 999999);
        $app = Brand::name();
        if ($sandbox) {
            $sent = true; // حساب التجربة (TAS-3182): لا رسالة ولا بريد، والرمز ظاهر في الشاشة
        } elseif ($c['method'] === 'sms') {
            $sent = Outbox::send(null, AccountSecurity::phone($u->phone), __('رمز الدخول إلى :app: :code — لا تشاركه مع أحد.', ['app' => $app, 'code' => $code]), 'login_code');
        } else {
            try {
                Mail::to($u->email)->send(new AccountNotice(__('رمز الدخول إلى :app: :code', ['app' => $app, 'code' => $code]), $u->name, [
                    __('اكتب هذا الرمز لإكمال الدخول إلى حسابك:'),
                    __('الرمز صالح :minutes دقائق. إن لم تحاول الدخول فغيّر كلمة المرور فورًا.', ['minutes' => self::CODE_MINUTES]),
                ], code: $code));
                $sent = true;
            } catch (\Throwable $e) {
                report($e);
                $sent = false;
            }
        }
        if (! $sent) {
            // حد الرقم الواحد من الرموز في الساعة (TAS-3498)
            throw ValidationException::withMessages(['code' => $c['method'] === 'sms' && Outbox::$lastReason === 'phone_limit'
                ? __('أُرسلت رموز كثيرة إلى رقمك خلال الساعة الأخيرة — انتظر قليلًا أو اختر طريقة تحقق أخرى.')
                : __('تعذّر إرسال الرمز — جرّب طريقة أخرى أو حاول بعد قليل.')]);
        }
        $c['code'] = self::hash($code);
        $c['sent_at'] = now()->getTimestamp();
        $c['sends']++;
        $c['attempts'] = 0;
        if ($sandbox || (! app()->isProduction() && ($c['method'] === 'email' || Sms::exposesCode() || config('platform.sandbox')))) {
            $c['debug'] = $code; // بيئة التطوير والتجربة وحساب التجربة: الرمز ظاهر للتجربة
        } else {
            unset($c['debug']);
        }
        $c['sandbox'] = $sandbox;

        return $c;
    }

    private static function codeValid(array $c): bool
    {
        return $c['code'] && $c['attempts'] < self::MAX_ATTEMPTS && now()->getTimestamp() - $c['sent_at'] < self::CODE_MINUTES * 60;
    }

    /** لا يُقبل رمز تطبيق المصادقة نفسه مرتين */
    private static function freshTotp(User|PlatformAdmin $u, string $code): bool
    {
        return Cache::add('totp-used:'.self::guard($u).':'.$u->getKey().':'.$code, 1, now()->addSeconds(120));
    }

    private static function key(string $token): string
    {
        return 'login-2fa:'.hash('sha256', $token);
    }

    private static function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    // ── رموز الاسترداد وتطبيق المصادقة ───────────────────────────────────

    /** رموز جديدة (تُعرض مرة واحدة) وتُبطل السابقة */
    public static function newRecoveryCodes(User|PlatformAdmin $u): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_COUNT; $i++) {
            $codes[] = strtolower(Str::random(5).'-'.Str::random(5));
        }
        $u->forceFill(['two_factor_recovery' => array_map(fn ($c) => self::hash($c), $codes)])->save();

        return $codes;
    }

    public static function recoveryLeft(User|PlatformAdmin $u): int
    {
        return count($u->two_factor_recovery ?? []);
    }

    private static function looksLikeRecovery(string $code): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9]{5}-[A-Za-z0-9]{5}$/', $code);
    }

    private static function useRecovery(User|PlatformAdmin $u, string $code): bool
    {
        $hash = self::hash(strtolower($code));
        $left = $u->two_factor_recovery ?? [];
        if (! in_array($hash, $left, true)) {
            return false;
        }
        $u->forceFill(['two_factor_recovery' => array_values(array_filter($left, fn ($h) => $h !== $hash))])->save();

        return true;
    }

    /** يعتمد تطبيق المصادقة بعد أن يكتب صاحبه رمزًا صحيحًا من السر الجديد */
    public static function confirmTotp(User|PlatformAdmin $u, string $secret, string $code): void
    {
        $digits = preg_replace('/\D/', '', \App\Platform\Signup::digits($code));
        if (! Totp::verify($secret, $digits)) {
            throw ValidationException::withMessages(['totp_code' => __('الرمز غير صحيح — تأكد من وقت جهازك ثم اكتب الرمز الحالي.')]);
        }
        $u->forceFill(['two_factor' => 'totp', 'two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
    }

    // ── الأجهزة الموثوقة ─────────────────────────────────────────────────

    private static function cookie(string $guard): string
    {
        return 'lf_td_'.$guard;
    }

    public static function trusted(User|PlatformAdmin $u, Request $request): bool
    {
        $token = $request->cookie(self::cookie(self::guard($u)));
        if (! is_string($token) || $token === '') {
            return false;
        }

        // بالمعرّف لا بعدد الصفوف المعدّلة: MySQL يُرجع 0 إن لم تتغير القيم
        $id = DB::table('trusted_devices')->where('token_hash', hash('sha256', $token))
            ->where('guard', self::guard($u))->where('user_id', $u->getKey())->where('expires_at', '>', now())->value('id');
        if ($id) {
            DB::table('trusted_devices')->where('id', $id)->update(['last_used_at' => now(), 'ip' => $request->ip()]);
        }

        return (bool) $id;
    }

    public static function trust(User|PlatformAdmin $u, Request $request): void
    {
        $token = Str::random(60);
        DB::table('trusted_devices')->insert([
            'guard' => self::guard($u), 'user_id' => $u->getKey(), 'token_hash' => hash('sha256', $token),
            'name' => AccountSecurity::device((string) $request->userAgent()), 'ip' => $request->ip(),
            'last_used_at' => now(), 'expires_at' => now()->addDays(self::TRUST_DAYS), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Cookie::queue(Cookie::make(self::cookie(self::guard($u)), $token, self::TRUST_DAYS * 24 * 60, secure: $request->isSecure(), httpOnly: true, sameSite: 'lax'));
    }

    public static function devices(User|PlatformAdmin $u): \Illuminate\Support\Collection
    {
        return DB::table('trusted_devices')->where('guard', self::guard($u))->where('user_id', $u->getKey())
            ->where('expires_at', '>', now())->orderByDesc('last_used_at')->get();
    }

    public static function forgetDevices(User|PlatformAdmin $u): int
    {
        return DB::table('trusted_devices')->where('guard', self::guard($u))->where('user_id', $u->getKey())->delete();
    }

    // ── السجل ─────────────────────────────────────────────────────────────

    /** يسجّل حدث الدخول، وعند الدخول الناجح من جهاز لم يُستخدم من قبل يرسل بريدًا لصاحب الحساب */
    public static function log(string $guard, User|PlatformAdmin|null $u, string $event, Request $request, string $channel = 'web', ?string $method = null, ?string $identifier = null): void
    {
        $ua = Str::limit((string) $request->userAgent(), 250, '');
        $new = false;
        if ($event === 'login' && $u) {
            $seen = DB::table('login_events')->where('guard', $guard)->where('user_id', $u->getKey())->where('event', 'login');
            $new = (clone $seen)->exists() && ! (clone $seen)->where('user_agent', $ua)->exists();
        }
        DB::table('login_events')->insert([
            'guard' => $guard, 'user_id' => $u?->getKey(), 'identifier' => $identifier ? Str::limit($identifier, 185, '') : null,
            'event' => $event, 'method' => $method, 'channel' => $channel, 'new_device' => $new,
            'ip' => $request->ip(), 'user_agent' => $ua, 'created_at' => now(),
        ]);
        if ($new && $u->email && ! \App\Platform\Sandbox::user($u)) {
            try {
                Mail::to($u->email)->send(new AccountNotice(__('دخول جديد إلى حسابك في :app', ['app' => Brand::name()]), $u->name, [
                    __('سُجّل الدخول إلى حسابك من جهاز لم يُستخدم من قبل:'),
                    AccountSecurity::device($ua).' — '.$request->ip().' — '.now(config('app.display_timezone'))->format('Y-m-d H:i'),
                    __('إن لم تكن أنت فغيّر كلمة المرور فورًا وسجّل الخروج من الأجهزة الأخرى من صفحة «حسابي».'),
                ]));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public static function history(User|PlatformAdmin $u, int $limit = 20): \Illuminate\Support\Collection
    {
        return DB::table('login_events')->where('guard', self::guard($u))->where('user_id', $u->getKey())
            ->orderByDesc('id')->limit($limit)->get();
    }
}
