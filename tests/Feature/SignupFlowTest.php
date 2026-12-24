<?php

namespace Tests\Feature;

use App\Mail\SignupVerify;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Establishment;
use App\Models\ModifierGroup;
use App\Models\Plan;
use App\Models\SignupRequest;
use App\Models\User;
use App\Platform\SetupAdvisor;
use App\Platform\Signup;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** التسجيل على مراحل (TAS-2919): البيانات ← التحقق (الجوال والبريد في صفحة واحدة، #130) ← كلمة المرور ← الطريقة ← الإعداد، مع الاستئناف */
class SignupFlowTest extends TestCase
{
    use RefreshDatabase;

    private const DETAILS = ['store_name' => 'خياط الأناقة', 'owner_name' => 'سعد', 'email' => 'saad@tailor.test', 'phone' => '0551234567', 'terms' => '1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['platform.signup_enabled' => true]);
    }

    private function req(): SignupRequest
    {
        return SignupRequest::query()->latest('id')->firstOrFail();
    }

    /** رابط توثيق من رسالة أُرسلت قبل إلغاء الروابط (#115) */
    private function legacyLink(SignupRequest $req, string $token = 'legacy-link'): string
    {
        $req->forceFill(['email_token_hash' => hash_hmac('sha256', $token, (string) config('app.key'))])->save();

        return route('signup.verify', $token);
    }

    public function test_each_step_leads_to_the_next_and_the_store_is_created_only_at_the_end(): void
    {
        Mail::fake();
        $this->get('/signup')->assertOk()->assertSee('الخطوة 1 من 5')->assertSee('name="phone"', false)->assertDontSee('name="password"', false)
            ->assertSee('التالي: التحقق');
        $this->post('/signup', self::DETAILS)->assertRedirect(route('signup.verification'));
        $this->assertSame('verify', $this->req()->step());
        $this->assertFalse(User::where('email', 'saad@tailor.test')->exists());
        // رمز الجوال ورمز البريد يُرسلان معًا
        $code = session('signup_debug_code');
        $emailCode = session('signup_debug_email_code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        Mail::assertSent(SignupVerify::class, fn ($m) => $m->hasTo('saad@tailor.test') && $m->code === $emailCode && ! str_contains($m->render(), '/signup/verify/'));

        // لا قفز فوق خطوة لم تكتمل، والروابط القديمة تفتح صفحة التحقق
        foreach (['password', 'method', 'setup'] as $step) {
            $this->get(route('signup.'.$step))->assertRedirect(route('signup.verification'));
        }
        $this->get('/signup/phone')->assertRedirect(route('signup.verification'));
        $this->get('/signup/email')->assertRedirect(route('signup.verification'));
        $this->post(route('signup.password.save'), ['password' => 'Secret123', 'password_confirmation' => 'Secret123'])->assertRedirect(route('signup.verification'));

        $this->get(route('signup.verification'))->assertOk()->assertSee('الخطوة 2 من 5')->assertSee('<h1', false)->assertSee('التحقق')
            ->assertSee('0551234567')->assertSee('saad@tailor.test')->assertSee($code)->assertSee($emailCode)
            ->assertSee('data-verify="phone"', false)->assertSee('data-verify="email"', false);
        $this->post(route('signup.phone.verify'), ['code' => '٠٠٠٠٠٠'])->assertSessionHasErrors('code');
        $this->post(route('signup.phone.verify'), ['code' => $code])->assertRedirect(route('signup.verification'));
        $this->assertNotNull($this->req()->phone_verified_at);
        $this->get(route('signup.verification'))->assertSee('تم التحقق');
        $this->post(route('signup.email.verify'), ['email_code' => '111111'])->assertSessionHasErrors('email_code');
        $this->post(route('signup.email.verify'), ['email_code' => $emailCode])->assertRedirect(route('signup.password'));
        $this->assertNotNull($this->req()->email_verified_at);

        $this->get(route('signup.password'))->assertOk()->assertSee('عيّن كلمة المرور');
        $this->post(route('signup.password.save'), ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post(route('signup.password.save'), ['password' => 'Secret123', 'password_confirmation' => 'Secret123'])->assertRedirect(route('signup.method'));
        $this->assertNotSame('Secret123', $this->req()->getAttributes()['password']);

        $this->post(route('signup.method.save'), [])->assertSessionHasErrors('method');
        $this->post(route('signup.method.save'), ['method' => 'manual'])->assertRedirect(route('signup.setup'));
        $this->get(route('signup.setup'))->assertOk()->assertSee('الخطوة 5 من 5')->assertSee('name="channels[]" value="store"', false)->assertSee('data-services', false)->assertDontSee('data-ai-box', false);
        // الرجوع لتغيير الطريقة مسموح
        $this->get(route('signup.method'))->assertOk();

        // تسجيل ثانٍ مفتوح بالبريد نفسه (#114) يُغلق عند إنشاء المتجر
        $orig = $this->req();
        $twin = $orig->replicate()->forceFill(['token' => str_repeat('t', 64), 'email_token_hash' => hash('sha256', 'twin-link')]);
        $twin->save();
        $this->post(route('signup.complete'), ['business_mode' => 'retail', 'business_kind' => 'tailoring', 'site_type' => 'store', 'plan' => Plan::SINGLE, 'cycle' => 'yearly'])
            ->assertRedirect(route('onboarding', 'identity'));
        $this->assertNotNull($twin->refresh()->completed_at);
        $this->assertNull($twin->user_id);
        $owner = User::where('email', 'saad@tailor.test')->firstOrFail();
        $this->assertAuthenticatedAs($owner);
        // بلا خدمات مختارة: المقترح لفئته ومكان بيعه (TAS-3498)، والسعر منها
        $sub = $owner->establishment->subscription;
        $this->assertSame(['pos'], $sub->services);
        $this->assertSame('services', \App\Platform\PlanPricing::forSubscription($sub, $sub->plan, 'yearly')['pricing']);
        $this->assertTrue(password_verify('Secret123', $owner->password));
        $this->assertNotNull($owner->email_verified_at);
        $this->assertSame('0551234567', $owner->phone);
        $est = $owner->establishment;
        $this->assertSame(['خياط الأناقة', 'retail', 'tailoring'], [$est->name, $est->business_mode, $est->business_kind]);
        $this->assertSame(['trial', 'yearly'], [$est->subscription->status, $est->subscription->cycle]);
        $this->assertNotNull($orig->refresh()->completed_at);
        $this->assertSame($owner->id, $orig->user_id);
    }

    public function test_contact_details_are_edited_on_the_verification_page(): void
    {
        Mail::fake();
        $this->post('/signup', self::DETAILS);
        $this->post(route('signup.phone.verify'), ['code' => session('signup_debug_code')]);
        $this->travel(61)->seconds();

        // تعديل البريد: يُصفَّر توثيقه ويُرسل رمز جديد، ويبقى الجوال موثقًا
        $this->post(route('signup.contact'), ['field' => 'email', 'value' => 'admin@lfeen.test'])->assertSessionHasErrors('value');
        $this->post(route('signup.contact'), ['field' => 'email', 'value' => 'new@tailor.test'])->assertRedirect(route('signup.verification'))->assertSessionHas('status');
        $req = $this->req();
        $this->assertSame('new@tailor.test', $req->email);
        $this->assertNotNull($req->phone_verified_at);
        Mail::assertSent(SignupVerify::class, fn ($m) => $m->hasTo('new@tailor.test'));
        $this->get(route('signup.verification', ['edit' => 'email']))->assertOk()->assertSee('new@tailor.test');

        // تعديل الجوال بعد توثيقه يعيد التحقق منه برمز جديد
        $this->post(route('signup.contact'), ['field' => 'phone', 'value' => '123'])->assertSessionHasErrors('value');
        $this->post(route('signup.contact'), ['field' => 'phone', 'value' => '0559998877'])->assertRedirect(route('signup.verification'));
        $this->assertSame('0559998877', $this->req()->phone);
        $this->assertNull($this->req()->phone_verified_at);
        $this->post(route('signup.phone.verify'), ['code' => session('signup_debug_code')])->assertRedirect(route('signup.verification'));
        $this->post(route('signup.email.verify'), ['email_code' => session('signup_debug_email_code')])->assertRedirect(route('signup.password'));
        $this->assertSame(1, SignupRequest::count());
    }

    public function test_resumes_from_the_last_step_and_the_email_link_works_on_another_device(): void
    {
        $this->post('/signup', self::DETAILS);
        $this->post(route('signup.phone.verify'), ['code' => session('signup_debug_code')]);
        $this->assertNull($this->req()->email_token_hash);
        $link = $this->legacyLink($this->req());
        // العودة إلى /signup في الجلسة نفسها تكمل من صفحة التحقق
        $this->get('/signup')->assertRedirect(route('signup.verification'));
        // تعديل البيانات بلا تغيير الجوال يبقي التحقق ويعود إلى الخطوة نفسها
        $this->get('/signup?edit=1')->assertOk()->assertSee('value="خياط الأناقة"', false);
        $this->post('/signup', ['store_name' => 'خياط الأناقة الحديث'] + self::DETAILS)->assertRedirect(route('signup.verification'));
        $this->assertSame('خياط الأناقة الحديث', $this->req()->store_name);

        // رابط قديم على جهاز آخر: يعمل مرة واحدة ثم يبطل
        $this->flushSession();
        $this->get(route('signup.password'))->assertRedirect(route('signup'));
        $this->get($link)->assertRedirect(route('signup.password'));
        $this->get('/signup')->assertRedirect(route('signup.password'));
        $this->get($link)->assertOk()->assertSee('الرابط غير صالح');

        // تغيير الجوال يعيد التحقق منه
        $this->post('/signup', ['phone' => '0559998877'] + self::DETAILS)->assertRedirect(route('signup.verification'));
        $this->assertNull($this->req()->phone_verified_at);
        $this->assertNotNull($this->req()->email_verified_at);
        $this->assertSame(1, SignupRequest::count());
    }

    public function test_wrong_codes_run_out_and_resend_waits_a_minute(): void
    {
        $this->post('/signup', self::DETAILS);
        $this->post(route('signup.phone.resend'))->assertSessionHasErrors('code');
        $this->post(route('signup.email.resend'))->assertSessionHasErrors('email_code');
        foreach (range(1, Signup::MAX_ATTEMPTS) as $i) {
            $this->post(route('signup.phone.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
            $this->post(route('signup.email.verify'), ['email_code' => '000000'])->assertSessionHasErrors('email_code');
        }
        $this->post(route('signup.phone.verify'), ['code' => session('signup_debug_code')])
            ->assertSessionHasErrors(['code' => 'انتهت صلاحية الرمز — اطلب رمزًا جديدًا.']);
        $this->post(route('signup.email.verify'), ['email_code' => session('signup_debug_email_code')])
            ->assertSessionHasErrors(['email_code' => 'انتهت صلاحية الرمز — اطلب رمزًا جديدًا.']);
        $this->travel(61)->seconds();
        $this->post(route('signup.phone.resend'))->assertSessionHasNoErrors();
        $this->post(route('signup.email.resend'))->assertSessionHasNoErrors();
        $this->post(route('signup.phone.verify'), ['code' => session('signup_debug_code')])->assertRedirect(route('signup.verification'));

        // رمز البريد والرابط القديم ينتهيان معًا بعد نصف ساعة
        $link = $this->legacyLink($this->req());
        $this->travel(Signup::EMAIL_CODE_MINUTES + 1)->minutes();
        $this->post(route('signup.email.verify'), ['email_code' => session('signup_debug_email_code')])->assertSessionHasErrors('email_code');
        $this->get($link)->assertOk()->assertSee('الرابط غير صالح');
    }

    public function test_an_old_signup_link_for_an_email_that_already_has_a_store_leads_to_login(): void
    {
        // #114: بدأ المالك التسجيل مرتين، وأنشأ المتجر من الثاني؛ رابط بريد الأول لا يعيده إلى المعالج
        $this->post('/signup', self::DETAILS);
        $first = $this->req();
        $link = $this->legacyLink($first);
        User::query()->create(['name' => 'سعد', 'email' => 'Saad@Tailor.test', 'password' => 'Secret123', 'role' => 'owner', 'establishment_id' => Establishment::query()->value('id')]);

        $this->flushSession();
        $this->get($link)->assertRedirect(route('login'))->assertSessionHas('warning')->assertSessionHasInput('email', 'saad@tailor.test');
        $this->assertNotNull($first->refresh()->completed_at);
        $this->get($link)->assertOk()->assertSee('الرابط غير صالح');

        // ومن الجلسة نفسها: أي خطوة تحوّل إلى الدخول
        $this->post('/signup', ['email' => 'other@tailor.test'] + self::DETAILS);
        User::query()->whereRaw('lower(email) = ?', ['saad@tailor.test'])->update(['email' => 'Other@tailor.test']);
        $this->get(route('signup.password'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('data-login-warning', false)->assertSee('هذا البريد له متجر مسجّل من قبل', false);
        $this->get('/signup')->assertOk()->assertSee('الخطوة 1 من 5');
    }

    public function test_the_other_language_name_shows_only_when_asked(): void
    {
        $hidden = '/data-other-wrap\s+hidden/';
        $this->assertMatchesRegularExpression($hidden, $this->get('/signup')->assertOk()->assertSee('إضافة الاسم بالإنجليزية')->getContent());
        $this->post('/signup', ['store_name_other' => 'Elegance Tailor'] + self::DETAILS);
        $html = $this->get('/signup?edit=1')->assertOk()->assertSee('value="Elegance Tailor"', false)->getContent();
        $this->assertDoesNotMatchRegularExpression($hidden, $html);
    }

    public function test_a_taken_email_is_refused_at_the_first_step(): void
    {
        $this->post('/signup', ['email' => 'admin@lfeen.test'] + self::DETAILS)->assertSessionHasErrors('email');
        $this->assertSame(0, SignupRequest::count());
    }

    public function test_ai_setup_suggests_the_business_and_cloud_and_leads_to_the_assistant(): void
    {
        $this->signupStore(self::DETAILS + ['password' => 'Secret123', 'password_confirmation' => 'Secret123', 'method' => 'ai', 'until' => 'setup'])
            ->assertOk()->assertSee('data-ai-box', false)->assertSee('اقترح الإعداد');

        $this->postJson(route('signup.suggest'), ['description' => 'محل خياطة ثياب رجالية وأبيع أقمشة'])
            ->assertOk()->assertJson(['mode' => 'retail', 'kind' => 'tailoring', 'site' => 'store', 'matched' => true]);
        $this->postJson(route('signup.suggest'), ['description' => 'كوفي مختص'])->assertJson(['mode' => 'restaurant', 'kind' => 'cafe']);
        $this->postJson(route('signup.suggest'), ['description' => 'أبيع عطور أونلاين بدون محل'])->assertJson(['kind' => 'perfumes', 'site' => 'cloud', 'channels' => ['store']]);
        $this->postJson(route('signup.suggest'), ['description' => 'شيء غير معروف'])->assertJson(['matched' => false, 'kinds' => []]);
        // الوصف محفوظ، فالاستئناف يعيد الاقتراح
        $this->postJson(route('signup.suggest'), ['description' => 'أبيع عطور أونلاين بدون محل']);
        $this->get(route('signup.setup'))->assertSee('value="store" class="mt-1" checked', false)->assertDontSee('value="shop" class="mt-1" checked', false)->assertSee('ما سنجهّزه لمتجرك')->assertSee('متجر سحابي بلا محل');

        // «أين تبيع؟» عبر الإنترنت = متجر سحابي، والخدمات المختارة تُحفظ وتفتح إضافاتها، والسنتان غير متاحة
        $this->post(route('signup.complete'), ['business_mode' => 'retail', 'business_kind' => 'perfumes', 'sells_at' => 'online', 'services' => ['store', 'menu'], 'plan' => Plan::SINGLE, 'cycle' => 'biennial'])
            ->assertSessionHasErrors('cycle');
        $this->post(route('signup.complete'), ['business_mode' => 'retail', 'business_kind' => 'perfumes', 'sells_at' => 'online', 'services' => ['store', 'menu', 'nope'], 'plan' => Plan::SINGLE, 'cycle' => 'monthly'])
            ->assertSessionHasErrors('services.2');
        $this->post(route('signup.complete'), ['business_mode' => 'retail', 'business_kind' => 'perfumes', 'sells_at' => 'online', 'services' => ['store', 'menu'], 'plan' => Plan::SINGLE, 'cycle' => 'monthly'])
            ->assertRedirect(route('ai-assistants.index'));
        $est = User::query()->latest('id')->firstOrFail()->establishment;
        $this->assertSame(['store', 'menu'], $est->subscription->services);
        $this->assertSame('cloud', $est->branches()->value('site_type'));
        $this->assertContains('online_store', $est->addons ?? ['online_store']);
        $est = User::where('email', 'saad@tailor.test')->firstOrFail()->establishment;
        $this->assertTrue($est->branches()->first()->isCloud());
        $this->assertSame('perfumes', $est->business_kind);
    }

    /** #14 (حسن 03/12): الوصف يُفهم بكلماته الكاملة، والخطة تُعرض بأسبابها وتُطبَّق على المتجر، والمساعد يستلم موجزًا جاهزًا */
    public function test_ai_setup_reads_a_home_sweets_description_and_applies_the_plan(): void
    {
        $text = 'أبيع حلا كوكيز أبيع حسب الطلب ساخن او مفرزن من بيتي';
        $this->signupStore(self::DETAILS + ['password' => 'Secret123', 'password_confirmation' => 'Secret123', 'method' => 'ai', 'until' => 'setup'])->assertOk();

        $res = $this->postJson(route('signup.suggest'), ['description' => $text])->assertOk()
            ->assertJson(['mode' => 'restaurant', 'kind' => 'sweets', 'site' => 'cloud', 'matched' => true, 'addons' => ['deposits', 'online_store']])
            ->assertJsonPath('kinds.0.kind', 'sweets')->assertJsonCount(1, 'kinds')
            ->assertJsonPath('categories.0.name', 'الكوكيز')
            ->assertJsonPath('options.0.name', 'طريقة التقديم')->assertJsonPath('options.0.options.1.name', 'مفرزن');
        // «أبيع» لا تطابق «بيع بالجملة»، و«من بيتي» مشروع منزلي
        $this->assertStringNotContainsString('wholesale', $res->getContent());
        $this->assertStringContainsString('من وصفك: «بيتي»', $res->json('html'));
        $this->assertStringContainsString('من وصفك: «حسب الطلب»', $res->json('html'));
        $this->get(route('signup.setup'))->assertSee('الطلب المسبق بعربون')->assertSee('ساخن · مفرزن');

        $this->post(route('signup.complete'), ['business_mode' => 'restaurant', 'business_kind' => 'sweets', 'site_type' => 'cloud', 'plan' => Plan::SINGLE, 'cycle' => 'monthly'])
            ->assertRedirect(route('ai-assistants.index'));
        $est = User::where('email', 'saad@tailor.test')->firstOrFail()->establishment;
        $this->assertContains('deposits', $est->addons);
        $this->assertContains('online_store', $est->addons);
        $this->assertSame(0, DiningTable::where('establishment_id', $est->id)->count());
        $this->assertSame(['الكوكيز'], Category::where('establishment_id', $est->id)->pluck('name')->all());
        $group = ModifierGroup::where('establishment_id', $est->id)->where('name', 'طريقة التقديم')->firstOrFail();
        $this->assertSame(['ساخن', 'مفرزن'], $group->options()->orderBy('sort')->pluck('name')->all());
        $this->assertStringContainsString('أكمل الإعداد معي', $est->settings['onboarding']['brief']);
        $this->get(route('ai-assistants.index'))->assertOk()->assertSee('أكمل الإعداد مع مساعدك الذكي')->assertSee('الكوكيز')->assertSee('data-ai-prompt', false); // الموجز داخل نص الإعداد (TAS-3049)
    }

    public function test_manual_setup_keeps_the_activity_template(): void
    {
        $this->signupStore(self::DETAILS + ['password' => 'Secret123', 'password_confirmation' => 'Secret123', 'method' => 'manual', 'until' => 'setup'])->assertOk();
        $this->post(route('signup.complete'), ['business_mode' => 'restaurant', 'business_kind' => 'sweets', 'site_type' => 'store', 'plan' => Plan::SINGLE, 'cycle' => 'monthly']);
        $est = User::where('email', 'saad@tailor.test')->firstOrFail()->establishment;
        $this->assertSame(10, DiningTable::where('establishment_id', $est->id)->count());
        $this->assertNull($est->settings['onboarding']['brief'] ?? null);
    }

    public function test_english_flow_keeps_its_language(): void
    {
        $this->get('/en/signup')->assertOk()->assertSee('Step 1 of 5')->assertSee('Next: verification')->assertSee('Add the English name');
        $this->post('/signup', ['lang' => 'en'] + self::DETAILS)->assertRedirect(route('signup.verification'));
        $this->assertSame('en', $this->req()->locale);
        $this->get(route('signup.verification'))->assertSee('lang="en" dir="ltr"', false)->assertSee('Verification')->assertSee('Resend code');
        // التبديل إلى العربية من داخل الخطوة يحفظ لغة الطلب
        $this->get(route('signup.verification', ['lang' => 'ar']))->assertSee('dir="rtl"', false)->assertSee('إعادة إرسال الرمز');
        $this->assertSame('ar', $this->req()->locale);
    }

    public function test_setup_advisor_understands_english_descriptions(): void
    {
        // TAS-3102: الوصف الإنجليزي يُفهم كالعربي (أسماء الأنشطة بالإنجليزية، والجمع، وtyres البريطانية)
        foreach (['I sell car tyres and batteries in a shop' => 'tires', 'grocery store' => 'grocery', 'I sell perfumes' => 'perfumes', 'coffee shop' => 'cafe', 'محل لبيع إطارات وبطاريات السيارات' => 'tires'] as $text => $kind) {
            $r = SetupAdvisor::analyze($text);
            $this->assertTrue($r['matched'], $text);
            $this->assertSame($kind, $r['kind'], $text);
        }
    }
}
