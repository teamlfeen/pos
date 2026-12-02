<?php

namespace App\Platform;

use App\Mail\SignupVerify;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\SignupRequest;
use App\Models\Subscription;
use App\Models\User;
use App\Support\ActivityCatalog;
use App\Support\Sms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * تسجيل المتجر على مراحل (TAS-2919). الطلب في الجلسة (signup_request = رمزه)، والتحقق من الجوال والبريد برمزين في صفحة واحدة (#130)،
 * ورابط البريد البديل يعيده إلى أي جهاز،
 * فيُستأنف من آخر خطوة. المتجر يُنشأ في الخطوة الأخيرة فقط بالبيانات الموثقة.
 */
class Signup
{
    public const SESSION = 'signup_request';

    public const CODE_MINUTES = 10;

    public const RESEND_SECONDS = 60;

    public const MAX_SENDS = 5;

    public const MAX_ATTEMPTS = 5;

    public const LINK_HOURS = 48;

    /** صلاحية رمز البريد (أطول من رمز الجوال لأن البريد قد يتأخر) */
    public const EMAIL_CODE_MINUTES = 30;

    public const KEEP_DAYS = 7;

    /** الطلب الجاري في هذه الجلسة (غير مكتمل وحديث) */
    public static function current(): ?SignupRequest
    {
        $token = session(self::SESSION);

        return $token ? SignupRequest::query()->where('token', $token)->whereNull('completed_at')
            ->where('created_at', '>=', now()->subDays(self::KEEP_DAYS))->first() : null;
    }

    /**
     * الخطوة الأولى: طلب جديد أو تحديث الطلب الجاري، ثم يُرسل رمز الجوال ورمز البريد معًا لما لم يُتحقق منه،
     * فيكمل المالك التحقق من الاثنين في صفحة واحدة (#130). خطأ الإرسال لا يُضيّع الطلب: يُرمى بعد حفظه.
     */
    public static function start(array $data, ?string $ip = null): array
    {
        // طلب الجلسة نفسها فقط: طلب آخر بالبريد والجوال نفسيهما لا يُفتح من جلسة غريبة لأن تحققه قد اكتمل
        $req = self::current();
        $fields = collect($data)->only(['store_name', 'store_name_other', 'owner_name', 'email', 'phone', 'plan', 'cycle', 'business_mode', 'locale'])->all();
        if ($req) {
            // تغيير الجوال أو البريد يعيد التحقق منه
            $fields += self::resetFor($req, $fields['phone'], $fields['email']);
            $req->fill($fields + ['ip' => $ip])->save();
        } else {
            $req = SignupRequest::create($fields + ['token' => Str::random(48), 'ip' => $ip]);
        }
        session()->put(self::SESSION, $req->token);

        return [$req, self::sendPending($req)];
    }

    /** يرسل رمز الجوال ورمز البريد لما لم يُتحقق منه ولم يُرسل له رمز قبل دقيقة. يرجع رمز الجوال (للاختبار) */
    public static function sendPending(SignupRequest $req): ?string
    {
        $errors = [];
        $code = null;
        $due = fn ($at) => $at === null || $at->diffInSeconds(now(), true) >= self::RESEND_SECONDS;
        if ($req->phone_verified_at === null && $due($req->phone_code_sent_at)) {
            try {
                $code = self::sendCode($req);
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }
        if ($req->email_verified_at === null && $due($req->email_sent_at)) {
            try {
                self::sendEmailCode($req, force: true);
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $code;
    }

    /** الحقول التي تُصفَّر حين يتغير الجوال أو البريد */
    private static function resetFor(SignupRequest $req, string $phone, string $email): array
    {
        $reset = [];
        if ($req->phone !== $phone) {
            $reset += ['phone_verified_at' => null, 'phone_code_hash' => null, 'phone_attempts' => 0, 'phone_sends' => 0, 'phone_code_sent_at' => null];
        }
        if ($req->email !== $email) {
            $reset += ['email_verified_at' => null, 'email_token_hash' => null, 'email_code_hash' => null, 'email_attempts' => 0, 'email_sends' => 0, 'email_sent_at' => null];
        }

        return $reset;
    }

    /** تعديل الجوال أو البريد من صفحة التحقق: يعيد التحقق منه ويرسل له رمزًا جديدًا */
    public static function changeContact(SignupRequest $req, string $field, string $value): void
    {
        $phone = $field === 'phone' ? $value : $req->phone;
        $email = $field === 'email' ? $value : $req->email;
        $reset = self::resetFor($req, $phone, $email);
        if (! $reset) {
            return;
        }
        $req->forceFill([$field => $value] + $reset)->save();
        session()->forget($field === 'phone' ? 'signup_debug_code' : ['signup_debug_email_code', 'signup_debug_link']);
        $field === 'phone' ? self::sendCode($req) : self::sendEmailCode($req, force: true);
    }

    /** يرسل رمز التحقق (6 أرقام) إلى الجوال، ويرجعه للاختبار وبيئة التطوير */
    public static function sendCode(SignupRequest $req): string
    {
        if ($req->phone_code_sent_at && $req->phone_code_sent_at->diffInSeconds(now(), true) < self::RESEND_SECONDS) {
            throw ValidationException::withMessages(['code' => __('أُرسل رمز قبل قليل — انتظر دقيقة ثم أعد الإرسال.')]);
        }
        if ($req->phone_sends >= self::MAX_SENDS && $req->phone_code_sent_at?->gt(now()->subHour())) {
            throw ValidationException::withMessages(['code' => __('طلبت رموزًا كثيرة — حاول بعد ساعة.')]);
        }
        $code = (string) random_int(100000, 999999);
        if (! Sms::send($req->phone, __('رمز التحقق لتسجيل متجرك في :app: :code', ['app' => \App\Support\Brand::name(), 'code' => $code]))) {
            throw ValidationException::withMessages(['code' => __('تعذر إرسال الرمز — حاول بعد قليل.')]);
        }
        $req->forceFill([
            'phone_code_hash' => self::hash($code), 'phone_attempts' => 0, 'phone_code_sent_at' => now(),
            'phone_sends' => $req->phone_code_sent_at?->gt(now()->subHour()) ? $req->phone_sends + 1 : 1,
        ])->save();
        if (Sms::exposesCode()) {
            session()->put('signup_debug_code', $code);
        }

        return $code;
    }

    /** يتحقق من رمز الجوال */
    public static function verifyPhone(SignupRequest $req, string $code): void
    {
        if (! $req->phone_code_hash || ! $req->phone_code_sent_at || $req->phone_code_sent_at->lt(now()->subMinutes(self::CODE_MINUTES)) || $req->phone_attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => __('انتهت صلاحية الرمز — اطلب رمزًا جديدًا.')]);
        }
        if (! hash_equals($req->phone_code_hash, self::hash(preg_replace('/\D/', '', self::digits($code))))) {
            $req->increment('phone_attempts');
            $left = self::MAX_ATTEMPTS - $req->phone_attempts;
            throw ValidationException::withMessages(['code' => $left > 0 ? trans_choice('{1} الرمز غير صحيح — بقيت محاولة واحدة.|{2} الرمز غير صحيح — بقيت محاولتان.|[3,*] الرمز غير صحيح — بقيت :count محاولات.', $left) : __('انتهت المحاولات — اطلب رمزًا جديدًا.')]);
        }
        $req->forceFill(['phone_verified_at' => now(), 'phone_code_hash' => null])->save();
        session()->forget('signup_debug_code');
    }

    /**
     * رسالة توثيق البريد: رمز من 6 أرقام يُكتب في صفحة التحقق (صالح EMAIL_CODE_MINUTES)، ورابط بديل يفتح على أي جهاز
     * (صالح LINK_HOURS). الرسالة الجديدة تُبطل السابقة.
     */
    public static function sendEmailCode(SignupRequest $req, bool $force = false): string
    {
        if (! $force && $req->email_sent_at && $req->email_sent_at->diffInSeconds(now(), true) < self::RESEND_SECONDS) {
            throw ValidationException::withMessages(['email_code' => __('أُرسل رمز قبل قليل — انتظر دقيقة ثم أعد الإرسال.')]);
        }
        if ($req->email_sends >= self::MAX_SENDS && $req->email_sent_at?->gt(now()->subHour())) {
            throw ValidationException::withMessages(['email_code' => __('طلبت رموزًا كثيرة — حاول بعد ساعة.')]);
        }
        $code = (string) random_int(100000, 999999);
        $token = Str::random(48);
        $req->forceFill([
            'email_token_hash' => self::hash($token), 'email_code_hash' => self::hash($code), 'email_attempts' => 0, 'email_sent_at' => now(),
            'email_sends' => $req->email_sent_at?->gt(now()->subHour()) ? $req->email_sends + 1 : 1,
        ])->save();
        $locale = app()->getLocale();
        app()->setLocale($req->locale);
        try {
            Mail::to($req->email)->send(new SignupVerify($req->owner_name, $req->store_name, route('signup.verify', $token), $code));
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['email_code' => __('تعذر إرسال رمز البريد — تأكد من البريد أو حاول بعد قليل.')]);
        } finally {
            app()->setLocale($locale);
        }
        // بيئة التطوير وحدها: الرمز والرابط ظاهران في صفحة التحقق للتجربة بلا صندوق بريد
        if (! app()->isProduction()) {
            session()->put(['signup_debug_email_code' => $code, 'signup_debug_link' => route('signup.verify', $token)]);
        }

        return $code;
    }

    /** يتحقق من رمز البريد */
    public static function verifyEmailCode(SignupRequest $req, string $code): void
    {
        if (! $req->email_code_hash || ! $req->email_sent_at || $req->email_sent_at->lt(now()->subMinutes(self::EMAIL_CODE_MINUTES)) || $req->email_attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['email_code' => __('انتهت صلاحية الرمز — اطلب رمزًا جديدًا.')]);
        }
        if (! hash_equals($req->email_code_hash, self::hash(preg_replace('/\D/', '', self::digits($code))))) {
            $req->increment('email_attempts');
            $left = self::MAX_ATTEMPTS - $req->email_attempts;
            throw ValidationException::withMessages(['email_code' => $left > 0 ? trans_choice('{1} الرمز غير صحيح — بقيت محاولة واحدة.|{2} الرمز غير صحيح — بقيت محاولتان.|[3,*] الرمز غير صحيح — بقيت :count محاولات.', $left) : __('انتهت المحاولات — اطلب رمزًا جديدًا.')]);
        }
        $req->forceFill(['email_verified_at' => now(), 'email_code_hash' => null])->save();
        session()->forget(['signup_debug_email_code', 'signup_debug_link']);
    }

    /** فتح رابط البريد: يوثّقه ويعيد الطلب إلى الجلسة (ولو من جهاز آخر) */
    public static function verifyEmail(string $token): ?SignupRequest
    {
        $req = SignupRequest::query()->where('email_token_hash', self::hash($token))->whereNull('completed_at')
            ->where('email_sent_at', '>=', now()->subHours(self::LINK_HOURS))->first();
        if (! $req) {
            return null;
        }
        $req->email_verified_at ??= now();
        $req->email_code_hash = null;
        $req->save();
        session()->put(self::SESSION, $req->token);

        return $req;
    }

    /**
     * الإعداد بالذكاء الاصطناعي: من وصف المالك لنشاطه يقترح الفئة والنشاط ونوع الفرع (سحابي أو محل).
     * المطابقة على أسماء الأنشطة وتصنيفاتها ومرادفات شائعة، وأفضل ثلاثة أنشطة مرتبة.
     */
    public static function suggest(string $text): array
    {
        $t = ' '.self::normalize($text).' ';
        $scores = [];
        foreach (ActivityCatalog::SECTORS as $sector) {
            foreach ($sector['kinds'] as $kind => $def) {
                $score = 0;
                $label = self::normalize(preg_replace('/[()]/u', ' ', $def[0]));
                if (str_contains($t, $label)) {
                    $score += 6;
                }
                foreach (preg_split('/\s+/u', $label) as $w) {
                    $w = preg_replace('/^(ال|و)/u', '', $w);
                    if (mb_strlen($w) >= 3 && str_contains($t, $w)) {
                        $score += 2;
                    }
                }
                foreach ($def[1] ?? [] as $cat) {
                    foreach (preg_split('/\s+/u', self::normalize($cat)) as $w) {
                        $w = preg_replace('/^(ال|و)/u', '', $w);
                        if (mb_strlen($w) >= 4 && str_contains($t, $w)) {
                            $score += 1;
                        }
                    }
                }
                foreach (self::SYNONYMS[$kind] ?? [] as $syn) {
                    if (str_contains($t, self::normalize($syn))) {
                        $score += 5;
                    }
                }
                if ($score > 0) {
                    $scores[$kind] = $score;
                }
            }
        }
        arsort($scores);
        $kinds = array_slice(array_keys($scores), 0, 3);
        $food = preg_match('/مطعم|مقهي|كافيه|كوفي|وجبات|اكل|طعام|restaurant|cafe|coffee|food/u', $t);
        $mode = $kinds ? ActivityCatalog::modeOf($kinds[0]) : ($food ? 'restaurant' : 'retail');
        $cloud = (bool) preg_match('/(بدون|بلا|ما عندي|ليس لدي|لا يوجد) (محل|فرع|مقر)|اونلاين|أونلاين|الكتروني فقط|متجر الكتروني|سحابي|من البيت|من المنزل|online|e-?commerce/u', $t);

        return [
            'mode' => $mode,
            'kind' => $kinds[0] ?? Activity::defaultKind($mode),
            'kinds' => array_map(fn ($k) => ['kind' => $k, 'mode' => ActivityCatalog::modeOf($k), 'label' => __(Activity::kindLabel($k))], $kinds),
            'site' => $cloud ? 'cloud' : 'store',
            'matched' => $kinds !== [],
        ];
    }

    /** الخطوة الأخيرة: ينشئ المتجر والمالك بالبيانات الموثقة ويُغلق الطلب */
    public static function complete(SignupRequest $req, array $setup, StoreProvisioner $provisioner): User
    {
        if (User::query()->where('email', $req->email)->exists()) {
            throw ValidationException::withMessages(['business_mode' => __('هذا البريد مسجل مسبقًا. سجّل الدخول بدلًا من ذلك.')]);
        }
        $plan = Plan::query()->where('code', $setup['plan'])->where('is_active', true)->firstOrFail();

        return DB::transaction(function () use ($req, $setup, $plan, $provisioner) {
            $owner = $provisioner->create([
                'store_name' => $req->store_name, 'store_name_other' => $req->store_name_other,
                'owner_name' => $req->owner_name, 'email' => $req->email, 'phone' => $req->phone,
                // كلمة المرور محفوظة مشفّرة في الطلب، والتحويل hashed لا يعيد تشفيرها
                'password' => $req->getAttributes()['password'],
                'business_mode' => $setup['business_mode'], 'business_kind' => $setup['business_kind'] ?? null,
            ], $plan, $setup['cycle']);
            if (($setup['site_type'] ?? 'store') === 'cloud') {
                Branch::query()->where('establishment_id', $owner->establishment_id)->update(['site_type' => 'cloud']);
            }
            $owner->forceFill(['email_verified_at' => $req->email_verified_at])->save();
            $req->forceFill(['user_id' => $owner->id, 'completed_at' => now(), 'plan' => $plan->code, 'cycle' => $setup['cycle'], 'business_mode' => $setup['business_mode']])->save();
            app(Reminders::class)->newStore($owner->establishment, $owner, $plan->name.' — '.Subscription::CYCLES[$setup['cycle']].' ('.number_format($plan->price($setup['cycle']), 2).' ريال) · '.Activity::MODES[$setup['business_mode']].' › '.$owner->establishment->activities()->value('name'));

            return $owner;
        });
    }

    /** الأرقام الهندية إلى لاتينية */
    public static function digits(string $s): string
    {
        return strtr(trim($s), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    }

    private static function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    /** توحيد الهمزات والتاء المربوطة والياء والتشكيل للمطابقة */
    private static function normalize(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $s);
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي']);

        return preg_replace('/\s+/u', ' ', $s);
    }

    /** مرادفات شائعة يكتبها المالك ولا تطابق اسم النشاط حرفيًا */
    private const SYNONYMS = [
        'cafe' => ['كوفي', 'كافيه', 'قهوة مختصة', 'coffee', 'cafe'],
        'restaurant' => ['مطعم', 'restaurant'],
        'fast_food' => ['برجر', 'برغر', 'burger', 'بروستد'],
        'grill' => ['مشاوي', 'مندي', 'مظبي'],
        'bakery' => ['مخبوزات', 'فطائر', 'bakery'],
        'sweets' => ['كيك', 'حلا', 'شوكولاتة'],
        'juice' => ['عصير'],
        'supermarket' => ['سوبرماركت', 'هايبر'],
        'grocery' => ['بقاله', 'دكان'],
        'mobiles' => ['جوال', 'موبايل', 'phones', 'mobile'],
        'electronics' => ['electronics'],
        'clothing' => ['ملابس', 'أزياء', 'fashion', 'clothes'],
        'abayas' => ['عباية', 'عبايات'],
        'menswear' => ['ثياب رجالية', 'شماغ', 'أشمغة'],
        'tailoring' => ['خياط', 'تفصيل', 'ثياب', 'tailor'],
        'perfumes' => ['عطر', 'عطور', 'perfume'],
        'oud' => ['بخور', 'دهن عود'],
        'pharmacy' => ['صيدليه', 'ادوية', 'pharmacy'],
        'barber' => ['حلاق', 'barber'],
        'salon' => ['مشغل نسائي', 'كوافير', 'salon'],
        'flowers' => ['ورد', 'زهور', 'flowers'],
        'jewelry' => ['ذهب', 'مجوهرات', 'jewelry'],
        'auto_parts' => ['قطع غيار', 'spare parts'],
        'laundry' => ['غسيل ملابس', 'مغسلة', 'laundry'],
        'stationery' => ['قرطاسية', 'مكتبة'],
        'furniture' => ['اثاث', 'furniture'],
        'pets' => ['قطط', 'حيوانات', 'pets'],
        'toys_gifts' => ['العاب', 'هدايا', 'toys', 'gifts'],
        'equipment_rental' => ['تأجير معدات', 'rental'],
        'building' => ['مواد بناء'],
    ];
}
