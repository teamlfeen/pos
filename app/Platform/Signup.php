<?php

namespace App\Platform;

use App\Mail\SignupVerify;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Category;
use App\Models\DiningFloor;
use App\Models\DiningTable;
use App\Models\Establishment;
use App\Models\ModifierGroup;
use App\Models\Plan;
use App\Models\SignupRequest;
use App\Models\Subscription;
use App\Models\User;
use App\Services\BranchChannels;
use App\Services\Outbox;
use App\Support\Brand;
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
        session()->forget($field === 'phone' ? 'signup_debug_code' : ['signup_debug_email_code']);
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
        if (! Outbox::send(null, $req->phone, __('رمز التحقق لتسجيل متجرك في :app: :code', ['app' => Brand::name(), 'code' => $code]), 'signup')) {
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
     * رسالة توثيق البريد: رمز من 6 أرقام يُكتب في صفحة التحقق (صالح EMAIL_CODE_MINUTES)، بلا رابط (#115).
     * الرسالة الجديدة تُبطل السابقة.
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
        $req->forceFill([
            'email_token_hash' => null, 'email_code_hash' => self::hash($code), 'email_attempts' => 0, 'email_sent_at' => now(),
            'email_sends' => $req->email_sent_at?->gt(now()->subHour()) ? $req->email_sends + 1 : 1,
        ])->save();
        $locale = app()->getLocale();
        app()->setLocale($req->locale);
        try {
            Mail::to($req->email)->send(new SignupVerify($req->owner_name, $req->store_name, $code));
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['email_code' => __('تعذر إرسال رمز البريد — تأكد من البريد أو حاول بعد قليل.')]);
        } finally {
            app()->setLocale($locale);
        }
        // بيئة التطوير وحدها: الرمز ظاهر في صفحة التحقق للتجربة بلا صندوق بريد
        if (! app()->isProduction()) {
            session()->put(['signup_debug_email_code' => $code]);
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
        $req->forceFill(['email_verified_at' => now(), 'email_code_hash' => null, 'email_token_hash' => null])->save();
        session()->forget('signup_debug_email_code');
    }

    /**
     * طلب لبريد صار له حساب (أكمل المالك تسجيلًا آخر بالبريد نفسه): يُغلق فلا يعود رابطه ولا جلسته إلى المعالج،
     * ويُوجَّه صاحبه إلى الدخول. يبقى user_id فارغًا ليتميز عن الطلب الذي أنشأ المتجر.
     */
    public static function closeIfRegistered(?SignupRequest $req): bool
    {
        if (! $req || ! User::query()->whereRaw('lower(email) = ?', [mb_strtolower((string) $req->email)])->exists()) {
            return false;
        }
        $req->forceFill(['completed_at' => now(), 'email_token_hash' => null, 'email_code_hash' => null, 'phone_code_hash' => null])->save();
        session()->forget(self::SESSION);

        return true;
    }

    /**
     * رابط التوثيق في الرسائل المرسلة قبل إلغائه (#115): يعمل مرة واحدة، وقبل توثيق البريد، وفي مدة الرمز نفسها.
     * الرسائل الجديدة فيها الرمز وحده.
     */
    public static function verifyEmail(string $token): ?SignupRequest
    {
        $req = SignupRequest::query()->where('email_token_hash', self::hash($token))->whereNull('completed_at')->whereNull('email_verified_at')
            ->where('email_sent_at', '>=', now()->subMinutes(self::EMAIL_CODE_MINUTES))->first();
        if (! $req) {
            return null;
        }
        $req->forceFill(['email_verified_at' => now(), 'email_code_hash' => null, 'email_token_hash' => null])->save();
        session()->put(self::SESSION, $req->token);

        return $req;
    }

    /**
     * قنوات الفرع الأول (TAS-3866): المحل لمن يبيع في محل، والمتجر والمنيو بخدمتيهما (والمنيو دائمًا لمن يبيع من البيت).
     * وقناة واحدة إن قصرتها المنصة، والقنوات الأخرى فروع يضيفها لاحقًا.
     */
    public static function channels(array $setup, Establishment $est): array
    {
        // «أين تبيع؟» باختيار متعدد (TAS-3921): القنوات كما اختارها المالك
        if ($chosen = BranchChannels::clean((array) ($setup['channels'] ?? []))) {
            return BranchChannels::single($est) ? [$chosen[0]] : $chosen;
        }
        $sells = $setup['sells_at'] ?? (($setup['site_type'] ?? 'store') === 'cloud' ? 'online' : 'shop');
        $services = (array) ($setup['services'] ?? []);
        $channels = BranchChannels::clean(array_keys(array_filter([
            'shop' => in_array($sells, ['shop', 'both'], true),
            'store' => $sells !== 'home' && in_array('store', $services, true) && $sells !== 'shop',
            'menu' => $sells === 'home' || in_array('menu', $services, true),
        ])));
        $channels = $channels ?: [$sells === 'shop' || $sells === 'both' ? 'shop' : ($sells === 'home' ? 'menu' : 'store')];

        return BranchChannels::single($est) ? [$channels[0]] : $channels;
    }

    /**
     * قنوات الفرع الأول للمنشأة الجديدة (التسجيل ولوحة المنصة، TAS-3921): بلا محل = فرع سحابي بلا مقر،
     * والمطبخ السحابي بلا صالة: لا طاولات ولا طوابق (TAS-3616).
     */
    public static function applyChannels(Establishment $est, array $channels, bool $cloud = false): void
    {
        $cloud = $cloud || ! in_array('shop', $channels, true);
        Branch::query()->where('establishment_id', $est->id)->update(['channels' => json_encode(array_values($channels))] + ($cloud ? ['site_type' => 'cloud'] : []));
        BranchChannels::forget();
        if ($cloud) {
            DiningTable::query()->where('establishment_id', $est->id)->delete();
            DiningFloor::query()->where('establishment_id', $est->id)->delete();
        }
    }

    /** الإعداد بالذكاء الاصطناعي: خطة الإعداد من وصف المالك (SetupAdvisor) */
    public static function suggest(string $text): array
    {
        return SetupAdvisor::analyze($text);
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
            ], $plan, $setup['cycle'], (int) config('platform.signup_trial_days') ?: null); // تجربة مجانية بلا دفع (TAS-3386)
            // خدمات الاشتراك (TAS-3498) وإضافاتها
            if (! empty($setup['services'])) {
                Subscription::query()->where('establishment_id', $owner->establishment_id)->update(['services' => json_encode(array_values($setup['services']))]);
                ServicePricing::enableAddons($owner->establishment->refresh(), $setup['services']);
            }
            // قنوات الفرع الأول (TAS-3866) من مكان البيع والخدمات: من البيت = منيو إلكتروني بلا محل (الأسرة المنتجة)
            self::applyChannels($owner->establishment, self::channels($setup, $owner->establishment), ($setup['site_type'] ?? 'store') === 'cloud');
            if ($req->setup_method === 'ai' && filled($req->description)) {
                self::applyAdvice($owner->establishment, SetupAdvisor::analyze($req->description), $setup, $req);
            }
            $owner->forceFill(['email_verified_at' => $req->email_verified_at, 'phone_verified_at' => $req->phone_verified_at])->save();
            $req->forceFill(['user_id' => $owner->id, 'completed_at' => now(), 'plan' => $plan->code, 'cycle' => $setup['cycle'], 'business_mode' => $setup['business_mode']])->save();
            // طلبات أخرى مفتوحة بالبريد نفسه تُغلق، فلا تعيد روابطها المعالج بعد إنشاء المتجر
            SignupRequest::query()->whereKeyNot($req->id)->whereNull('completed_at')->whereRaw('lower(email) = ?', [mb_strtolower((string) $req->email)])
                ->update(['completed_at' => now(), 'email_token_hash' => null, 'email_code_hash' => null, 'phone_code_hash' => null]);
            $label = ! empty($setup['services']) ? ServicePricing::catalog()->whereIn('key', $setup['services'])->pluck('name')->implode('، ') : $plan->name;
            app(Reminders::class)->newStore($owner->establishment, $owner, $label.' — '.Subscription::CYCLES[$setup['cycle']].' ('.number_format(PlanPricing::forEstablishment($plan, $setup['cycle'], $owner->establishment)['total'], 2).' ريال) · '.Activity::MODES[$setup['business_mode']].' › '.$owner->establishment->activities()->value('name'));

            return $owner;
        });
    }

    /**
     * يطبّق خطة المستشار على المتجر الجديد: الإضافات، والتصنيفات من منتجات الوصف بدل تصنيفات القالب، ومجموعات
     * الخيارات (للمطاعم)، وبلا طاولات للمطبخ السحابي، ثم يحفظ موجزًا جاهزًا للمساعد الذكي ليكمل الأصناف.
     */
    private static function applyAdvice(Establishment $est, array $advice, array $setup, SignupRequest $req): void
    {
        $food = $setup['business_mode'] === 'restaurant';
        if ($est->addons !== null && $advice['addons']) {
            $est->addons = array_values(array_unique([...$est->addons, ...$advice['addons']]));
        }
        if ($food && ($setup['site_type'] ?? 'store') === 'cloud') {
            DiningTable::query()->where('establishment_id', $est->id)->delete();
            DiningFloor::query()->where('establishment_id', $est->id)->delete(); // وأقسامها معها
        }
        if ($advice['categories']) {
            Category::query()->where('establishment_id', $est->id)->delete();
            foreach ($advice['categories'] as $i => $c) {
                Category::create(['establishment_id' => $est->id, 'name' => $c['name'], 'name_en' => $c['name_en'], 'sort' => $i + 1]);
            }
        }
        if ($food) {
            foreach ($advice['options'] as $i => $o) {
                $group = ModifierGroup::create(['establishment_id' => $est->id, 'name' => $o['name'], 'name_en' => $o['name_en'], 'min_select' => 1, 'max_select' => 1, 'sort' => $i + 1]);
                foreach ($o['options'] as $j => $v) {
                    $group->options()->create(['name' => $v['name'], 'name_en' => $v['name_en'], 'price' => 0, 'is_default' => $j === 0, 'sort' => $j + 1]);
                }
            }
        }
        $settings = (array) $est->settings;
        $settings['onboarding']['brief'] = self::brief($est, $advice, $req->description, $food);
        $est->settings = $settings;
        $est->save();
    }

    /** نص جاهز يلصقه المالك في مساعده الذكي (Claude أو ChatGPT) بعد ربطه، فيكمل الإعداد من الوصف نفسه */
    private static function brief(Establishment $est, array $advice, string $description, bool $food): string
    {
        $en = app()->getLocale() === 'en';
        $cats = Category::query()->where('establishment_id', $est->id)->orderBy('sort')->get()->map(fn ($c) => $en ? ($c->name_en ?: $c->name) : $c->name)->implode($en ? ', ' : '، ');
        $lines = [
            __('متجري في نظام لفين: «:store». نشاطي: «:desc».', ['store' => $est->name, 'desc' => trim($description)]),
            __('المجهّز الآن: :plan.', ['plan' => implode($en ? '; ' : '، ', array_column(array_filter($advice['plan'], fn ($p) => ($p['key'] ?? null) !== 'categories'), 'title'))]),
            __('أكمل الإعداد معي عبر أدوات المتجر، واعرض عليّ كل خطوة قبل الحفظ:'),
            '1. '.__('اقترح 10 أصناف أولى مناسبة لوصفي في التصنيفات (:cats)، بأسماء عربية وإنجليزية وأسعار واقعية للسوق السعودي ووصف قصير لكل صنف.', ['cats' => $cats]),
        ];
        $n = 2;
        if ($food && $advice['options']) {
            $lines[] = $n++.'. '.__('اربط خيار «:name» بالأصناف التي تناسبه، وفرق السعر إن وُجد.', ['name' => implode($en ? '», «' : '» و«', array_map(fn ($o) => $en ? $o['name_en'] : $o['name'], $advice['options']))]);
        }
        if (in_array('deposits', $advice['addons'], true)) {
            $lines[] = $n++.'. '.__('اقترح نسبة العربون ومدة التجهيز المناسبة للطلب المسبق.');
        }
        if (in_array('online_store', $advice['addons'], true)) {
            $lines[] = $n++.'. '.__('جهّز المتجر الإلكتروني: الصفحة الرئيسية والأقسام وطرق الاستلام والتوصيل، بنصوص قصيرة احترافية.');
        }
        $lines[] = $n.'. '.__('في النهاية لخّص ما أُنجز وما بقي عليّ.');

        return implode("\n", $lines);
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
}
