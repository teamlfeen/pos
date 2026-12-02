<?php

namespace Tests\Feature;

use App\Mail\SignupVerify;
use App\Models\Plan;
use App\Models\SignupRequest;
use App\Models\User;
use App\Platform\Signup;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** التسجيل على مراحل (TAS-2919): البيانات ← الجوال ← البريد ← كلمة المرور ← الطريقة ← الإعداد، مع الاستئناف */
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

    public function test_each_step_leads_to_the_next_and_the_store_is_created_only_at_the_end(): void
    {
        Mail::fake();
        $this->get('/signup')->assertOk()->assertSee('الخطوة 1 من 6')->assertSee('name="phone"', false)->assertDontSee('name="password"', false);
        $this->post('/signup', self::DETAILS)->assertRedirect(route('signup.phone'));
        $this->assertSame('phone', $this->req()->step());
        $this->assertFalse(User::where('email', 'saad@tailor.test')->exists());

        // لا قفز فوق خطوة لم تكتمل
        foreach (['email', 'password', 'method', 'setup'] as $step) {
            $this->get(route('signup.'.$step))->assertRedirect(route('signup.phone'));
        }
        $this->post(route('signup.password.save'), ['password' => 'Secret123', 'password_confirmation' => 'Secret123'])->assertRedirect(route('signup.phone'));

        $code = session('signup_debug_code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->get(route('signup.phone'))->assertOk()->assertSee('الخطوة 2 من 6')->assertSee('05••••••67')->assertSee($code);
        $this->post(route('signup.phone.verify'), ['code' => '٠٠٠٠٠٠'])->assertSessionHasErrors('code');
        $this->post(route('signup.phone.verify'), ['code' => $code])->assertRedirect(route('signup.email'));
        $this->assertNotNull($this->req()->phone_verified_at);
        Mail::assertSent(SignupVerify::class, fn ($m) => $m->hasTo('saad@tailor.test') && str_contains($m->url, '/signup/verify/'));
        $this->get(route('signup.email'))->assertOk()->assertSee('sa••@tailor.test')->assertSee('data-debug-link', false);

        $link = session('signup_debug_link');
        $this->get($link)->assertRedirect(route('signup.password'));
        $this->get(route('signup.password'))->assertOk()->assertSee('عيّن كلمة المرور');
        $this->post(route('signup.password.save'), ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post(route('signup.password.save'), ['password' => 'Secret123', 'password_confirmation' => 'Secret123'])->assertRedirect(route('signup.method'));
        $this->assertNotSame('Secret123', $this->req()->getAttributes()['password']);

        $this->post(route('signup.method.save'), [])->assertSessionHasErrors('method');
        $this->post(route('signup.method.save'), ['method' => 'manual'])->assertRedirect(route('signup.setup'));
        $this->get(route('signup.setup'))->assertOk()->assertSee('الخطوة 6 من 6')->assertSee('name="site_type" value="cloud"', false)->assertDontSee('data-ai-box', false);
        // الرجوع لتغيير الطريقة مسموح
        $this->get(route('signup.method'))->assertOk();

        $this->post(route('signup.complete'), ['business_mode' => 'retail', 'business_kind' => 'tailoring', 'site_type' => 'store', 'plan' => Plan::SINGLE, 'cycle' => 'yearly'])
            ->assertRedirect(route('subscription.show'));
        $owner = User::where('email', 'saad@tailor.test')->firstOrFail();
        $this->assertAuthenticatedAs($owner);
        $this->assertTrue(password_verify('Secret123', $owner->password));
        $this->assertNotNull($owner->email_verified_at);
        $this->assertSame('0551234567', $owner->phone);
        $est = $owner->establishment;
        $this->assertSame(['خياط الأناقة', 'retail', 'tailoring'], [$est->name, $est->business_mode, $est->business_kind]);
        $this->assertSame('yearly', $est->subscription->requested_cycle);
        $this->assertNotNull($this->req()->completed_at);
        $this->assertSame($owner->id, $this->req()->user_id);
        // الطلب المكتمل لا يُفتح من رابطه مرة أخرى
        auth()->logout();
        $this->get($link)->assertOk()->assertSee('الرابط غير صالح');
    }

    public function test_resumes_from_the_last_step_and_the_email_link_works_on_another_device(): void
    {
        $this->post('/signup', self::DETAILS);
        $this->post(route('signup.phone.verify'), ['code' => session('signup_debug_code')]);
        $link = session('signup_debug_link');
        // العودة إلى /signup في الجلسة نفسها تكمل من خطوة البريد
        $this->get('/signup')->assertRedirect(route('signup.email'));
        // تعديل البيانات بلا تغيير الجوال يبقي التحقق ويعود إلى الخطوة نفسها
        $this->get('/signup?edit=1')->assertOk()->assertSee('value="خياط الأناقة"', false);
        $this->post('/signup', ['store_name' => 'خياط الأناقة الحديث'] + self::DETAILS)->assertRedirect(route('signup.email'));
        $this->assertSame('خياط الأناقة الحديث', $this->req()->store_name);

        // جهاز آخر: جلسة جديدة بلا طلب، والرابط يعيده ويفتح كلمة المرور
        $this->flushSession();
        $this->get(route('signup.password'))->assertRedirect(route('signup'));
        $this->get($link)->assertRedirect(route('signup.password'));
        $this->get('/signup')->assertRedirect(route('signup.password'));

        // تغيير الجوال يعيد التحقق منه
        $this->post('/signup', ['phone' => '0559998877'] + self::DETAILS)->assertRedirect(route('signup.phone'));
        $this->assertNull($this->req()->phone_verified_at);
        $this->assertSame(1, SignupRequest::count());
    }

    public function test_wrong_codes_run_out_and_resend_waits_a_minute(): void
    {
        $this->post('/signup', self::DETAILS);
        $this->post(route('signup.phone.resend'))->assertSessionHasErrors('code');
        foreach (range(1, Signup::MAX_ATTEMPTS) as $i) {
            $this->post(route('signup.phone.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post(route('signup.phone.verify'), ['code' => session('signup_debug_code')])
            ->assertSessionHasErrors(['code' => 'انتهت صلاحية الرمز — اطلب رمزًا جديدًا.']);
        $this->travel(61)->seconds();
        $this->post(route('signup.phone.resend'))->assertSessionHasNoErrors();
        $this->post(route('signup.phone.verify'), ['code' => session('signup_debug_code')])->assertRedirect(route('signup.email'));

        // الرمز ينتهي بعد عشر دقائق، والرابط بعد 48 ساعة
        $this->travel(Signup::LINK_HOURS + 1)->hours();
        $this->get(session('signup_debug_link'))->assertOk()->assertSee('الرابط غير صالح');
    }

    public function test_a_taken_email_is_refused_at_the_first_step(): void
    {
        $this->post('/signup', ['email' => 'admin@sabeel.test'] + self::DETAILS)->assertSessionHasErrors('email');
        $this->assertSame(0, SignupRequest::count());
    }

    public function test_ai_setup_suggests_the_business_and_cloud_and_leads_to_the_assistant(): void
    {
        $this->signupStore(self::DETAILS + ['password' => 'Secret123', 'password_confirmation' => 'Secret123', 'method' => 'ai', 'until' => 'setup'])
            ->assertOk()->assertSee('data-ai-box', false)->assertSee('اقترح الإعداد');

        $this->postJson(route('signup.suggest'), ['description' => 'محل خياطة ثياب رجالية وأبيع أقمشة'])
            ->assertOk()->assertJson(['mode' => 'retail', 'kind' => 'tailoring', 'site' => 'store', 'matched' => true]);
        $this->postJson(route('signup.suggest'), ['description' => 'كوفي مختص'])->assertJson(['mode' => 'restaurant', 'kind' => 'cafe']);
        $this->postJson(route('signup.suggest'), ['description' => 'أبيع عطور أونلاين بدون محل'])->assertJson(['kind' => 'perfumes', 'site' => 'cloud']);
        $this->postJson(route('signup.suggest'), ['description' => 'شيء غير معروف'])->assertJson(['matched' => false, 'kinds' => []]);
        // الوصف محفوظ، فالاستئناف يعيد الاقتراح
        $this->postJson(route('signup.suggest'), ['description' => 'أبيع عطور أونلاين بدون محل']);
        $this->get(route('signup.setup'))->assertSee('value="cloud" class="mt-1" checked', false)->assertSee('data-pick-kind="perfumes"', false);

        $this->post(route('signup.complete'), ['business_mode' => 'retail', 'business_kind' => 'perfumes', 'site_type' => 'cloud', 'plan' => Plan::SINGLE, 'cycle' => 'monthly'])
            ->assertRedirect(route('ai-assistants.index'));
        $est = User::where('email', 'saad@tailor.test')->firstOrFail()->establishment;
        $this->assertTrue($est->branches()->first()->isCloud());
        $this->assertSame('perfumes', $est->business_kind);
    }

    public function test_english_flow_keeps_its_language(): void
    {
        $this->get('/en/signup')->assertOk()->assertSee('Step 1 of 6')->assertSee('Next: verify your mobile');
        $this->post('/signup', ['lang' => 'en'] + self::DETAILS)->assertRedirect(route('signup.phone'));
        $this->assertSame('en', $this->req()->locale);
        $this->get(route('signup.phone'))->assertSee('lang="en" dir="ltr"', false)->assertSee('Verify your mobile');
        // التبديل إلى العربية من داخل الخطوة يحفظ لغة الطلب
        $this->get(route('signup.phone', ['lang' => 'ar']))->assertSee('dir="rtl"', false)->assertSee('تحقق من جوالك');
        $this->assertSame('ar', $this->req()->locale);
    }
}
