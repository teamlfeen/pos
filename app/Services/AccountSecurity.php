<?php

namespace App\Services;

use App\Mail\AccountNotice;
use App\Models\AccountChange;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\Brand;
use App\Support\Sms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * تغيير بيانات الدخول (TAS-3051).
 * صاحب الحساب: البريد أو الجوال الجديد لا يُعتمد إلا برمز يصل إليه (والبريد القديم يُشعَر)، وكلمة المرور بالحالية،
 * وبعد كل تغيير يخرج من الأجهزة الأخرى. المنصة: تعدّل الاسم والبريد والجوال بسبب، وترسل رابط تعيين كلمة المرور
 * أو توثيق البريد، ولا تكتب كلمة مرور. كل ذلك في account_changes ويُشعَر المالك بالبريد.
 */
class AccountSecurity
{
    public const CODE_MINUTES = 10;

    public const RESEND_SECONDS = 60;

    public const MAX_SENDS = 5;

    public const MAX_ATTEMPTS = 5;

    public const VERIFY_DAYS = 7;

    /** الجوال بصيغة 05XXXXXXXX (يقبل ‎+966 و966 والأرقام الهندية) */
    public static function phone(string $value): string
    {
        $d = preg_replace('/\D/', '', \App\Platform\Signup::digits($value));
        if (str_starts_with($d, '966')) {
            $d = '0'.substr($d, 3);
        } elseif (str_starts_with($d, '5') && strlen($d) === 9) {
            $d = '0'.$d;
        }

        return $d;
    }

    /** هل البريد أو الجوال مستخدم في حساب آخر؟ (الجوال بصيغه المحفوظة كلها) */
    public static function taken(string $field, string $value, ?int $except = null): bool
    {
        $values = $field === 'phone'
            ? [$value, '966'.substr($value, 1), '+966'.substr($value, 1), substr($value, 1)]
            : [strtolower($value)];

        return User::query()->whereIn($field, $values)->when($except, fn ($q) => $q->whereKeyNot($except))->exists();
    }

    /** الطلب المعلّق لتغيير البريد أو الجوال: يبقى ساعة من آخر رمز ليُعاد الإرسال، والرمز نفسه صالح CODE_MINUTES */
    public static function pending(User $user, string $field): ?object
    {
        $row = DB::table('contact_change_codes')->where('user_id', $user->id)->where('field', $field)->first();

        return $row && \Illuminate\Support\Carbon::parse($row->sent_at)->gt(now()->subHour()) ? $row : null;
    }

    private static function codeValid(object $row): bool
    {
        return now()->lt(\Illuminate\Support\Carbon::parse($row->sent_at)->addMinutes(self::CODE_MINUTES)) && $row->attempts < self::MAX_ATTEMPTS;
    }

    /** يرسل رمزًا إلى البريد أو الجوال الجديد (إعادة الإرسال بعد دقيقة، وخمسة رموز في الساعة) */
    public static function requestChange(User $user, string $field, string $value): string
    {
        $key = $field === 'email' ? 'email' : 'phone';
        if (self::taken($field, $value, $user->id)) {
            throw ValidationException::withMessages([$key => $field === 'email' ? __('هذا البريد مستخدم في حساب آخر.') : __('هذا الجوال مستخدم في حساب آخر.')]);
        }
        $row = DB::table('contact_change_codes')->where('user_id', $user->id)->where('field', $field)->first();
        $sentAt = $row ? \Illuminate\Support\Carbon::parse($row->sent_at) : null;
        if ($sentAt && $sentAt->diffInSeconds(now(), true) < self::RESEND_SECONDS) {
            throw ValidationException::withMessages(['code' => __('أُرسل رمز قبل قليل — انتظر دقيقة ثم أعد الإرسال.')]);
        }
        $recent = $sentAt?->gt(now()->subHour());
        if ($recent && $row->sends >= self::MAX_SENDS) {
            throw ValidationException::withMessages(['code' => __('طلبت رموزًا كثيرة — حاول بعد ساعة.')]);
        }

        $sandbox = \App\Platform\Sandbox::user($user);
        $code = $sandbox ? \App\Platform\Sandbox::CODE : (string) random_int(100000, 999999);
        if ($sandbox) {
            // حساب التجربة (TAS-3182): لا رسالة ولا بريد، والرمز ظاهر في الصفحة
        } elseif ($field === 'phone') {
            if (! Outbox::send($user->establishment_id, $value, __('رمز تأكيد رقم جوالك الجديد في :app: :code', ['app' => Brand::name(), 'code' => $code]), 'verify_phone')) {
                throw ValidationException::withMessages(['code' => __('تعذر إرسال الرمز — حاول بعد قليل.')]);
            }
        } else {
            try {
                Mail::to($value)->send(new AccountNotice(
                    __('رمز تأكيد بريدك الجديد: :code', ['code' => $code]), $user->name,
                    [__('طلبت تغيير بريد الدخول في :app إلى هذا البريد. اكتب هذا الرمز في صفحة «حسابي» لتأكيده:', ['app' => Brand::name()]),
                        __('الرمز صالح :minutes دقائق.', ['minutes' => self::CODE_MINUTES])],
                    code: $code,
                ));
            } catch (\Throwable $e) {
                report($e);
                throw ValidationException::withMessages(['code' => __('تعذر إرسال رمز البريد — تأكد من البريد أو حاول بعد قليل.')]);
            }
        }

        DB::table('contact_change_codes')->updateOrInsert(['user_id' => $user->id, 'field' => $field], [
            'value' => $value, 'code_hash' => self::hash($code), 'attempts' => 0,
            'sends' => $recent && $row->value === $value ? $row->sends + 1 : 1, 'sent_at' => now(), 'updated_at' => now(),
            'created_at' => $row->created_at ?? now(),
        ]);
        if ($sandbox || (! app()->isProduction() && ($field === 'email' || Sms::exposesCode()))) {
            session()->put('account_debug_code.'.$field, $code); // بيئة التطوير وحساب التجربة: الرمز ظاهر للتجربة
        }

        return $code;
    }

    /** يتحقق من الرمز ويعتمد البريد أو الجوال الجديد، ثم يشعر البريد القديم ويخرج من الأجهزة الأخرى */
    public static function confirm(User $user, string $field, string $code, Request $request): string
    {
        $row = DB::table('contact_change_codes')->where('user_id', $user->id)->where('field', $field)->first();
        if (! $row || ! self::codeValid($row)) {
            throw ValidationException::withMessages(['code' => __('انتهت صلاحية الرمز — اطلب رمزًا جديدًا.')]);
        }
        if (! hash_equals($row->code_hash, self::hash(preg_replace('/\D/', '', \App\Platform\Signup::digits($code))))) {
            DB::table('contact_change_codes')->where('id', $row->id)->increment('attempts');
            $left = self::MAX_ATTEMPTS - $row->attempts - 1;
            throw ValidationException::withMessages(['code' => $left > 0 ? trans_choice('{1} الرمز غير صحيح — بقيت محاولة واحدة.|{2} الرمز غير صحيح — بقيت محاولتان.|[3,*] الرمز غير صحيح — بقيت :count محاولات.', $left) : __('انتهت المحاولات — اطلب رمزًا جديدًا.')]);
        }
        if (self::taken($field, $row->value, $user->id)) { // سُجّل في حساب آخر بعد إرسال الرمز
            DB::table('contact_change_codes')->where('id', $row->id)->delete();
            throw ValidationException::withMessages(['code' => $field === 'email' ? __('هذا البريد مستخدم في حساب آخر.') : __('هذا الجوال مستخدم في حساب آخر.')]);
        }

        $old = $user->{$field};
        DB::transaction(function () use ($user, $field, $row, $old, $request) {
            $user->forceFill($field === 'email'
                ? ['email' => $row->value, 'email_verified_at' => now()]
                : ['phone' => $row->value, 'phone_verified_at' => now()])->save();
            DB::table('contact_change_codes')->where('id', $row->id)->delete();
            self::log($user, $field, $old, $row->value, request: $request);
        });
        session()->forget('account_debug_code.'.$field);
        self::logoutOthers($user, $request, log: false);

        $label = $field === 'email' ? __('البريد الإلكتروني') : __('رقم الجوال');
        if ($old && $field === 'email') {
            self::mail($user, $old, __('تغيّر بريد الدخول لحسابك في :app', ['app' => Brand::name()]), [
                __('غُيّر بريد الدخول لحسابك من :old إلى :new في :time.', ['old' => $old, 'new' => $row->value, 'time' => self::time()]),
                __('سُجّل الخروج من الأجهزة الأخرى، وصار الدخول بالبريد الجديد.'),
            ]);
        } elseif ($field === 'phone') {
            self::mail($user, $user->email, __('تغيّر رقم جوالك في :app', ['app' => Brand::name()]), [
                __('غُيّر :label في حسابك إلى :new في :time.', ['label' => $label, 'new' => $row->value, 'time' => self::time()]),
            ]);
        }

        return $label;
    }

    public static function cancel(User $user, string $field): void
    {
        DB::table('contact_change_codes')->where('user_id', $user->id)->where('field', $field)->delete();
        session()->forget('account_debug_code.'.$field);
    }

    /** كلمة مرور جديدة (بعد التحقق من الحالية في الكونترولر): تخرج الأجهزة الأخرى ويُشعَر البريد */
    public static function changePassword(User $user, string $password, Request $request): void
    {
        $user->forceFill(['password' => $password, 'password_set_at' => now()])->save();
        self::log($user, 'password', request: $request);
        self::logoutOthers($user, $request, log: false);
        self::mail($user, $user->email, __('تغيّرت كلمة مرور حسابك في :app', ['app' => Brand::name()]), [
            __('غُيّرت كلمة مرور حسابك في :time، وسُجّل الخروج من الأجهزة الأخرى.', ['time' => self::time()]),
        ]);
    }

    /** يخرج من كل الجلسات إلا الحالية، ومن تطبيق الموظف، ويبطل «تذكرني» */
    public static function logoutOthers(User $user, ?Request $request = null, bool $log = true): int
    {
        $current = $request?->hasSession() ? $request->session()->getId() : null;
        $count = DB::table('sessions')->where('user_id', $user->id)->when($current, fn ($q) => $q->where('id', '!=', $current))->delete();
        $count += ApiSessions::revokeAll($user, 'logout_others');
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        LoginSecurity::forgetDevices($user); // الأجهزة الموثوقة يُطلب منها رمز التحقق من جديد (TAS-3101)
        if ($log) {
            self::log($user, 'sessions', request: $request);
        }

        return $count;
    }

    /** الأجهزة المسجّلة (جلسات المتصفح) من الأحدث */
    public static function sessions(User $user, ?string $current): array
    {
        return DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->limit(20)->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($s) => [
                'key' => self::sessionKey($s->id), 'current' => $s->id === $current, 'ip' => $s->ip_address, 'device' => self::device((string) $s->user_agent),
                'at' => \Illuminate\Support\Carbon::createFromTimestamp($s->last_activity),
            ])->all();
    }

    /** معرّف جلسة المتصفح الظاهر في الصفحة: بصمة لا تكشف معرّف الجلسة نفسه (TAS-3761) */
    public static function sessionKey(string $id): string
    {
        return substr(hash_hmac('sha256', $id, (string) config('app.key')), 0, 24);
    }

    /**
     * إزالة جهاز واحد (TAS-3761): تُحذف جلسته، ويتجدد رمز «تذكرني» فلا يعود به. الأجهزة الأخرى تبقى داخلة بجلساتها،
     * والجهاز الحالي لا يُزال من هنا. يرجع اسم الجهاز، أو null إن لم يوجد.
     */
    public static function endSession(User $user, string $key, ?Request $request = null): ?string
    {
        $current = $request?->hasSession() ? $request->session()->getId() : null;
        $row = DB::table('sessions')->where('user_id', $user->id)->when($current, fn ($q) => $q->where('id', '!=', $current))
            ->get(['id', 'user_agent'])->first(fn ($s) => hash_equals(self::sessionKey($s->id), $key));
        if (! $row) {
            return null;
        }
        DB::table('sessions')->where('id', $row->id)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        $device = self::device((string) $row->user_agent);
        self::log($user, 'session', new: $device, request: $request);

        return $device;
    }

    /** اسم مختصر للجهاز والمتصفح من user agent */
    public static function device(string $ua): string
    {
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone', str_contains($ua, 'iPad') => 'iPad', str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Mac OS') => 'Mac', str_contains($ua, 'Linux') => 'Linux',
            default => __('جهاز غير معروف'),
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera', str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox', str_contains($ua, 'Safari/') => 'Safari', default => null,
        };

        return $browser ? $os.' · '.$browser : $os;
    }

    // ── المنصة ────────────────────────────────────────────────────────────

    /**
     * تعديل المشرف لاسم المالك وبريده وجواله بسبب: البريد الجديد يحتاج توثيقًا (يُرسل إليه رابط)، والقديم يُشعَر،
     * والجوال الجديد غير موثّق حتى يؤكده صاحبه. يرجع الحقول التي تغيّرت.
     */
    public static function adminUpdate(User $user, array $data, string $reason, PlatformAdmin $admin, Request $request): array
    {
        $changed = [];
        foreach (['name', 'email', 'phone'] as $f) {
            $new = $f === 'phone' ? ($data['phone'] ? self::phone($data['phone']) : null) : trim((string) $data[$f]);
            $new = $f === 'email' ? strtolower($new) : $new;
            $old = $f === 'phone' && $user->phone ? self::phone($user->phone) : $user->{$f};
            if ($new !== $old) {
                if ($f !== 'name' && $new && self::taken($f, $new, $user->id)) {
                    throw ValidationException::withMessages([$f => $f === 'email' ? __('هذا البريد مستخدم في حساب آخر.') : __('هذا الجوال مستخدم في حساب آخر.')]);
                }
                $changed[$f] = [$user->{$f}, $new];
            }
        }
        if (! $changed) {
            return [];
        }

        DB::transaction(function () use ($user, $changed, $reason, $admin, $request) {
            foreach ($changed as $f => [$old, $new]) {
                $user->{$f} = $new;
                if ($f === 'email') {
                    $user->email_verified_at = null;
                    DB::table('contact_change_codes')->where('user_id', $user->id)->where('field', 'email')->delete();
                }
                if ($f === 'phone') {
                    $user->phone_verified_at = null;
                }
                self::log($user, $f, $old, $new, $reason, $admin, $request);
            }
            $user->save();
        });

        $labels = ['name' => __('الاسم'), 'email' => __('البريد الإلكتروني'), 'phone' => __('رقم الجوال')];
        $lines = [__('عدّل فريق :app بيانات حسابك في :time:', ['app' => Brand::name(), 'time' => self::time()])];
        foreach ($changed as $f => [$old, $new]) {
            $lines[] = '• '.$labels[$f].': '.($old ?: '—').' ← '.($new ?: '—');
        }
        $lines[] = __('السبب: :reason', ['reason' => $reason]);
        $title = __('تحديث بيانات حسابك في :app', ['app' => Brand::name()]);
        if (isset($changed['email'])) {
            if ($changed['email'][0]) {
                self::mail($user, $changed['email'][0], $title, [...$lines, __('صار الدخول بالبريد الجديد.')]);
            }
            self::sendVerification($user, $reason, $admin, $request, extra: $lines, log: false);
        } else {
            self::mail($user, $user->email, $title, $lines);
        }

        return array_keys($changed);
    }

    /** رابط تعيين كلمة المرور للمالك (المدعو الذي لم يعيّن كلمته بعد: رابط الدعوة نفسه) */
    public static function sendPasswordLink(User $user, string $reason, PlatformAdmin $admin, Request $request): void
    {
        if ($user->isPendingInvite()) {
            UserInvitation::send($user);
        } else {
            $status = Password::broker('users')->sendResetLink(['email' => $user->email]);
            if ($status === Password::RESET_THROTTLED) {
                throw ValidationException::withMessages(['reason' => __('أُرسل رابط قبل قليل — انتظر دقيقة ثم أعد الإرسال.')]);
            }
            if ($status !== Password::RESET_LINK_SENT) {
                throw ValidationException::withMessages(['reason' => __('تعذّر إرسال الرابط. تأكد أن الحساب مفعّل وبريده صحيح.')]);
            }
        }
        self::log($user, 'password_link', null, $user->email, $reason, $admin, $request);
    }

    /** رابط توثيق البريد (صالح VERIFY_DAYS أيام، ويبطل إذا تغيّر البريد) */
    public static function sendVerification(User $user, ?string $reason, ?PlatformAdmin $admin, ?Request $request, array $extra = [], bool $log = true): string
    {
        $url = URL::temporarySignedRoute('account.verify-email', now()->addDays(self::VERIFY_DAYS), ['user' => $user, 'hash' => sha1(strtolower($user->email))]);
        self::mail($user, $user->email, __('وثّق بريدك في :app', ['app' => Brand::name()]), [
            ...$extra,
            __('اضغط الزر لتوثيق بريدك :email. الرابط صالح :days أيام.', ['email' => $user->email, 'days' => self::VERIFY_DAYS]),
        ], url: $url, button: __('توثيق البريد'), throw: $log); // بعد تعديل المنصة حُفظ التغيير، فلا يُرمى خطأ الإرسال
        if ($log) {
            self::log($user, 'verification', null, $user->email, $reason, $admin, $request);
        }

        return $url;
    }

    /** يوثّق البريد من الرابط الموقّع (إن لم يتغيّر بعد الإرسال) */
    public static function verifyEmail(User $user, string $hash): bool
    {
        if (! hash_equals(sha1(strtolower($user->email)), $hash)) {
            return false;
        }
        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
            self::log($user, 'email_verified', null, $user->email);
        }

        return true;
    }

    // ── مشترك ─────────────────────────────────────────────────────────────

    public static function log(User $user, string $type, ?string $old = null, ?string $new = null, ?string $reason = null, ?PlatformAdmin $admin = null, ?Request $request = null): AccountChange
    {
        return AccountChange::create([
            'user_id' => $user->id, 'establishment_id' => $user->establishment_id, 'actor' => $admin ? 'platform' : 'self',
            'platform_admin_id' => $admin?->id, 'change_type' => $type,
            'old_value' => $old !== null ? Str::limit($old, 185) : null, 'new_value' => $new !== null ? Str::limit($new, 185) : null,
            'reason' => $reason, 'ip' => $request?->ip(), 'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
            'created_at' => now(),
        ]);
    }

    /** رسالة بريد بلغة الواجهة الحالية؛ فشل الإرسال لا يُلغي التغيير إلا إذا طُلب ذلك */
    private static function mail(User $user, ?string $to, string $title, array $lines, ?string $url = null, ?string $button = null, bool $throw = false): void
    {
        if (! $to || \App\Platform\Sandbox::user($user)) {
            return;
        }
        try {
            Mail::to($to)->send(new AccountNotice($title, $user->name, $lines, url: $url, button: $button));
        } catch (\Throwable $e) {
            report($e);
            if ($throw) {
                throw ValidationException::withMessages(['reason' => __('تعذّر إرسال الرسالة الآن. أعد المحاولة بعد قليل.')]);
            }
        }
    }

    private static function time(): string
    {
        return now(config('app.display_timezone'))->format('Y-m-d H:i');
    }

    private static function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
