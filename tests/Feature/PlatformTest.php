<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\LedgerAccount;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\UserInvitation;
use App\Payments\Billing;
use App\Support\Addons;
use App\Support\Brand;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function signup(array $over = []): TestResponse
    {
        return $this->signupStore($over + [
            'store_name' => 'متجر الاختبار', 'owner_name' => 'خالد', 'email' => 'new@store.test', 'phone' => '0501112233',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'retail',
        ]);
    }

    /** التسجيل: الفئة ثم النشاط تحتها، والنشاط يحدد اسم النشاط وتصنيفات البداية */
    public function test_signup_picks_an_activity_kind_under_the_category(): void
    {
        $this->signup(['until' => 'setup', 'business_mode' => 'restaurant'])->assertOk()->assertSee('name="business_kind"', false)->assertSee('سوبر ماركت')->assertSee('مخبز')
            ->assertSee('name="business_mode" value="restaurant" class="mt-1" checked', false);
        $this->signup(['business_kind' => 'cafe'])->assertSessionHasErrors('business_kind'); // نوع من فئة أخرى
        $this->signup(['business_kind' => 'auto_parts'])->assertSessionHasNoErrors();
        $est = User::where('email', 'new@store.test')->firstOrFail()->establishment;
        $this->assertSame(['retail', 'auto_parts'], [$est->business_mode, $est->business_kind]);
        $this->assertSame(['mode' => 'retail', 'kind' => 'auto_parts', 'name' => 'قطع غيار'], $est->activities()->first()->only(['mode', 'kind', 'name']));
        $this->assertContains('زيوت وفلاتر', Category::where('establishment_id', $est->id)->pluck('name')->all());
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@lfeen.test')->first();
    }

    private function storeOwner(): User
    {
        return User::where('email', 'trial@lfeen.test')->first();
    }

    /** باقات محدودة (الاشتراك الواحد بلا حدود)، لاختبار الحدود وتعدد الباقات */
    private function limitedPlans(): array
    {
        return [
            'basic' => Plan::create(['code' => 'basic', 'name' => 'الأساسية', 'tagline' => 'لمحل واحد', 'price_monthly' => 49, 'price_yearly' => 490, 'max_branches' => 1, 'max_users' => 3, 'max_registers' => 1, 'features' => ['نقطة بيع'], 'sort' => 1]),
            'pro' => Plan::create(['code' => 'pro', 'name' => 'المتقدمة', 'price_monthly' => 199, 'price_yearly' => 1990, 'max_branches' => 3, 'max_users' => 10, 'max_registers' => 6, 'sort' => 2]),
        ];
    }

    /** يسجل المشرف دفعة للمتجر فيبدأ الضمان */
    private function pay(Establishment $est, float $amount = 990, string $cycle = 'yearly'): void
    {
        $this->actingAs($this->admin(), 'platform')->post("/admin/stores/{$est->public_id}/payments", ['plan_id' => Plan::current()->id, 'cycle' => $cycle, 'periods' => 1, 'amount' => $amount, 'method' => 'transfer', 'reference' => 'T-'.$amount])
            ->assertSessionHasNoErrors();
    }

    public function test_home_shows_the_single_plan_with_the_refund_guarantee(): void
    {
        $this->assertSame(1, Plan::forPricing()->count());
        // التسعير حسب الخدمة (TAS-3498): الخدمات الأساسية بدل الاشتراك الواحد
        // والسعر الأساسي الموحد (TAS-3635): سعر واحد لكل الأنشطة، والشريط العلوي يوافقه (BUG-4403)
        $this->get('/')->assertOk()->assertSee('سعر واحد لكل الأنشطة')->assertSee('كان 90 وصار 62.5')->assertSee('نقطة البيع (الكاشير)')->assertSee('data-unified-pricing', false)->assertSee('ضمان استرداد كامل لمدة شهر')->assertDontSee('سنتين من أول دفعة')
            ->assertDontSee('اشتراك واحد بكل المزايا')
            ->assertSee(route('terms'), false)
            // تجربة مجانية 3 أيام (TAS-3386): الزر والسؤال الشائع، ولا يبقى «لماذا لا توجد تجربة مجانية»
            ->assertSee('ابدأ تجربتك المجانية 3 أيام')->assertSee('هل توجد تجربة مجانية؟')->assertDontSee('لماذا لا توجد تجربة مجانية');
        $this->get('/signup?cycle=yearly')->assertOk()->assertSee('name="cycle" value="yearly"', false);
        $this->signup(['until' => 'setup', 'cycle' => 'yearly'])->assertOk()->assertSee('data-services', false)->assertSee('value="yearly" checked', false)
            ->assertSee('name="plan" value="'.Plan::SINGLE.'"', false)->assertSee('بتجربة مجانية 3 أيام دون دفع')->assertSee('إنشاء المتجر وبدء التجربة المجانية');

        // لو أوقفت المنصة الخدمات وأضاف المشرف باقات أخرى تُعرض كلها للاختيار
        \App\Models\CoreService::query()->update(['is_active' => false]);
        $this->limitedPlans();
        $this->get('/')->assertSee('الأساسية')->assertSee('المتقدمة')->assertSee('/signup?plan=basic', false);
        $this->signup(['until' => 'setup', 'plan' => 'pro', 'cycle' => 'yearly'])->assertOk()->assertSee('value="pro" checked', false);
    }

    public function test_terms_pages_explain_the_guarantee(): void
    {
        $this->get('/terms')->assertOk()->assertSee('dir="rtl"', false)->assertSee('ضمان الاسترداد الكامل (شهر واحد)')->assertSee('خلال شهر (30 يومًا) من أول دفعة')->assertSee('id="refund"', false)
            ->assertSee('خلال '.config('platform.refund_days').' يوم عمل');
        $this->get('/en/terms')->assertOk()->assertSee('dir="ltr"', false)->assertSee('Full refund guarantee (one month)')->assertDontSee('ضمان الاسترداد الكامل');
    }

    public function test_signup_provisions_a_ready_store_on_a_free_trial(): void
    {
        $this->signup()->assertRedirect(route('onboarding', 'identity'));
        $owner = User::where('email', 'new@store.test')->first();
        $this->assertAuthenticatedAs($owner);
        $this->assertTrue($owner->isOwner());

        $est = $owner->establishment;
        $sub = $est->subscription;
        // تجربة مجانية بلا دفع (TAS-3386)، والباقة والمدة المختارتان محفوظتان للدفع عند نهايتها
        $this->assertSame(['trial', 'trial', 'monthly'], [$sub->status, $sub->state(), $sub->cycle]);
        $this->assertSame(Plan::SINGLE, $sub->plan->code);
        $this->assertSame(3, $sub->daysLeft());
        $this->assertNull($sub->pay_by);
        $this->assertNull($sub->requested_plan_id); // ليس طلب دفع ينتظر المشرف
        $this->assertNull($sub->started_at);
        $this->assertSame(1, $est->branches()->count());
        $branch = $est->branches()->first();
        $this->assertSame(1, CashRegister::where('branch_id', $branch->id)->count());
        $this->assertTrue(LedgerAccount::where('establishment_id', $est->id)->exists());
        $this->assertTrue($owner->branches()->whereKey($branch->id)->exists());

        // تعمل الشاشات الأساسية من أول دخول، مع شريط التجربة
        $this->get('/')->assertOk()->assertSee('تجربتك المجانية مستمرة، والمتبقي 3 أيام');
        $this->get('/pos')->assertOk();
        $this->get('/settings/subscription')->assertOk()->assertSee('data-sub-services', false)->assertSee('تجربة مجانية')->assertSee('نهاية التجربة المجانية')->assertSee('data-trial-note', false)->assertSee('data-trial-expiry', false)->assertSee('لا مهلة بعد التجربة المجانية')->assertSee('يبدأ الضمان من أول دفعة')
            ->assertSee('ادفع الاشتراك')->assertDontSee(config('platform.bank.iban')); // الدفع إلكتروني فقط (TAS-3030)
        // لا يرى بيانات المنشأة الأخرى
        $this->get('/products')->assertOk()->assertDontSee('كيبل USB-C');
    }

    public function test_signup_validation(): void
    {
        $this->signup(['email' => 'admin@lfeen.test'])->assertSessionHasErrors('email');
        $this->signup(['phone' => '123'])->assertSessionHasErrors('phone');
        $this->signup(['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->signup(['terms' => null])->assertSessionHasErrors('terms');
        // التسجيل محدود بخمس محاولات في الدقيقة، فالباقة غير الموجودة يغطيها شرط الباقة المفعلة
        Plan::where('code', Plan::SINGLE)->update(['is_active' => false]);
        $this->signup()->assertSessionHasErrors('plan');
        $this->assertGuest();
    }

    public function test_unpaid_store_is_blocked_after_the_payment_window_but_keeps_subscription_page(): void
    {
        $owner = $this->storeOwner();
        $this->assertSame('pending', $owner->establishment->subscription->state());
        $owner->establishment->subscription->update(['pay_by' => now()->subMinute()]);

        $this->actingAs($owner)->get('/pos')->assertRedirect(route('subscription.show'));
        $this->get('/')->assertRedirect(route('subscription.show'));
        $this->get('/settings/subscription')->assertOk()->assertSee('منتهٍ');
        config(['hyperpay.mode' => 'test', 'hyperpay.token' => null]); // الطلب بالتحويل البنكي بديل حين لا تعمل البوابة فقط (TAS-3030)
        PlatformSetting::put(Billing::SETTING, (array) PlatformSetting::get(Billing::SETTING) + ['bnpl' => ['tabby' => ['on' => false], 'tamara' => ['on' => false]]]); // ولا تقسيط بحساب المنصة (TAS-3178)
        $this->post('/settings/subscription/request', ['plan_id' => Plan::current()->id, 'cycle' => 'yearly'])->assertRedirect();
        $this->assertSame('yearly', $owner->establishment->subscription->fresh()->requested_cycle);
        $this->post('/logout')->assertRedirect('/login');
    }

    public function test_paid_period_has_grace_then_blocks(): void
    {
        $sub = $this->storeOwner()->establishment->subscription;
        $sub->update(['status' => 'active', 'ends_at' => now()->subDay()]);
        $this->assertSame('grace', $sub->fresh()->state());
        $this->actingAs($this->storeOwner())->get('/')->assertOk()->assertSee('انتهت الفترة المدفوعة');

        $sub->update(['ends_at' => now()->subDays(config('platform.grace_days') + 1)]);
        $this->assertSame('expired', $sub->fresh()->state());
        $this->get('/products')->assertRedirect(route('subscription.show'));
    }

    public function test_api_is_blocked_for_suspended_store(): void
    {
        $owner = $this->storeOwner();
        $token = $owner->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
        $owner->establishment->subscription->update(['status' => 'suspended', 'suspend_reason' => 'x']);
        $this->withToken($token)->getJson('/api/v1/me')->assertStatus(402)->assertJsonPath('code', 'SUBSCRIPTION_SUSPENDED');
    }

    public function test_establishment_without_subscription_is_unrestricted(): void
    {
        $owner = User::where('email', 'admin@lfeen.test')->first();
        Subscription::where('establishment_id', $owner->establishment_id)->delete();
        $this->actingAs($owner)->get('/')->assertOk()->assertDontSee('فترة التجربة');
        $this->post('/settings/manage/branch', ['name' => 'فرع جديد', 'code' => 'NEW1'])->assertSessionHasNoErrors();
    }

    public function test_plan_limits_on_branches_registers_and_users(): void
    {
        $owner = $this->storeOwner();
        $plans = $this->limitedPlans(); // الأساسية: فرع واحد، 3 مستخدمين، صندوق واحد
        $est = $owner->establishment;
        $est->subscription->update(['plan_id' => $plans['basic']->id]);
        $branch = $est->branches()->first();
        $this->actingAs($owner);

        $this->post('/settings/manage/branch', ['name' => 'فرع 2', 'code' => 'B2'])->assertSessionHasErrors('name');
        $this->assertSame(1, $est->branches()->count());
        $register = CashRegister::where('branch_id', $branch->id)->first();
        $this->post('/settings/manage/register', ['branch_id' => $branch->id, 'location_id' => $register->location_id, 'cash_account_id' => $register->cash_account_id, 'printer_type' => 'thermal80', 'code' => 'POS2', 'name' => 'صندوق 2'])
            ->assertSessionHasErrors('name');

        $role = Role::where('establishment_id', $est->id)->value('id');
        $user = fn ($n) => ['name' => 'موظف '.$n, 'email' => "u{$n}@store.test", 'password' => 'Secret123', 'role_id' => $role, 'branches' => [$branch->id], 'is_active' => '1'];
        $this->post('/settings/users', $user(1))->assertSessionHasNoErrors();
        $this->post('/settings/users', $user(2))->assertSessionHasNoErrors();
        $this->post('/settings/users', $user(3))->assertSessionHasErrors('name');
        $this->assertSame(3, User::where('establishment_id', $est->id)->count());

        // الترقية ترفع الحد
        $est->subscription->update(['plan_id' => $plans['pro']->id]);
        $this->post('/settings/users', $user(3))->assertSessionHasNoErrors();
        $this->post('/settings/manage/branch', ['name' => 'فرع 2', 'code' => 'B2'])->assertSessionHasNoErrors();
    }

    public function test_admin_area_requires_platform_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        // مستخدم المتجر ليس مشرفًا للمنصة
        $this->actingAs(User::where('email', 'admin@lfeen.test')->first())->get('/admin/plans')->assertRedirect('/admin/login');
        $this->post('/admin/login', ['email' => 'admin@lfeen.test', 'password' => 'Admin@123'])->assertSessionHasErrors('email');

        $this->post('/admin/login', ['email' => 'platform@lfeen.test', 'password' => 'Platform@123'])->assertRedirect('/admin/plans'); // يعود إلى الصفحة التي طلبها
        $this->assertAuthenticatedAs($this->admin(), 'platform');
        $this->get('/admin')->assertOk()->assertSee('بقالة النخيل');
        $this->get('/admin/stores')->assertOk()->assertSee('trial@lfeen.test');
        $this->get('/admin/stores?state=pending')->assertOk()->assertSee('بقالة النخيل')->assertDontSee('مؤسسة لفين التجارية');
        $this->get('/admin/stores?q=0551234567')->assertOk()->assertSee('بقالة النخيل');
        $this->get('/admin/plans')->assertOk()->assertSee('الاشتراك الكامل');
        $this->get('/admin/stores/'.$this->storeOwner()->establishment->public_id)->assertOk()->assertSee('سعد الحربي');
    }

    public function test_admin_records_payment_suspends_and_resumes(): void
    {
        $est = $this->storeOwner()->establishment;
        $pro = Plan::current();
        $est->subscription->update(['requested_plan_id' => $pro->id, 'requested_cycle' => 'yearly', 'requested_at' => now()]);
        $this->actingAs($this->admin(), 'platform');

        $this->post("/admin/stores/{$est->public_id}/payments", ['plan_id' => $pro->id, 'cycle' => 'yearly', 'periods' => 1, 'amount' => 1990, 'method' => 'transfer', 'reference' => 'T-1'])
            ->assertSessionHasNoErrors();
        $sub = $est->subscription->fresh();
        $this->assertSame('active', $sub->state());
        $this->assertSame($pro->id, $sub->plan_id);
        $this->assertNull($sub->requested_plan_id);
        $this->assertNull($sub->pay_by);
        $this->assertTrue($sub->inGuarantee()); // أول دفعة تبدأ الضمان
        $this->assertTrue($sub->guaranteeEndsOn()->isSameDay(now()->addDays(30))); // اشتراك سنة: ضمانه شهر من أول دفعة فقط (TAS-3179)
        $this->assertTrue($sub->ends_at->between(now()->addYear()->subMinute(), now()->addYear()->addMinute()));

        // دفعة ثانية تمدد من نهاية الفترة
        $this->post("/admin/stores/{$est->public_id}/payments", ['plan_id' => $pro->id, 'cycle' => 'monthly', 'periods' => 2, 'amount' => 398, 'method' => 'transfer'])->assertSessionHasNoErrors();
        $this->assertTrue($est->subscription->fresh()->guaranteeEndsOn()->isSameDay(now()->addDays(30))); // التجديد لا يمدد الضمان
        $long = $est->subscription->fresh()->forceFill(['ends_at' => now()->addYears(3)]);
        $this->assertTrue($long->guaranteeEndsOn()->isSameDay(now()->addDays(config('platform.guarantee_days')))); // وحده الأقصى شهر
        $this->assertTrue($est->subscription->fresh()->ends_at->isSameDay($sub->ends_at->copy()->addMonthsNoOverflow(2)));
        $this->assertSame(2, $est->subscriptionPayments()->count());

        $this->post("/admin/stores/{$est->public_id}/suspend", ['reason' => 'مخالفة'])->assertSessionHasNoErrors();
        $this->assertSame('suspended', $est->subscription->fresh()->state());
        $this->actingAs($this->storeOwner())->get('/pos')->assertRedirect(route('subscription.show'));
        $this->get('/settings/subscription')->assertOk()->assertSee('مخالفة');

        $this->actingAs($this->admin(), 'platform')->post("/admin/stores/{$est->public_id}/resume")->assertSessionHasNoErrors();
        $this->assertSame('active', $est->subscription->fresh()->state());
    }

    public function test_admin_creates_store_without_password_and_owner_is_invited(): void
    {
        Notification::fake();
        $this->actingAs($this->admin(), 'platform');
        $this->post('/admin/stores', ['store_name' => 'متجر بالدعوة', 'owner_name' => 'هند', 'email' => 'hind@store.test',
            'plan_id' => Plan::current()->id, 'cycle' => 'monthly', 'trial_days' => 0])->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'دعوة'));
        $owner = User::where('email', 'hind@store.test')->firstOrFail();
        $this->assertTrue($owner->isOwner());
        $this->assertTrue($owner->isPendingInvite());
        Notification::assertSentTo($owner, UserInvitation::class);
    }

    public function test_admin_creates_store_and_edits_plan(): void
    {
        $this->actingAs($this->admin(), 'platform');
        $basic = Plan::current();
        $this->post('/admin/stores', ['store_name' => 'متجر يدوي', 'owner_name' => 'منى', 'email' => 'm@store.test', 'password' => 'Secret123',
            'plan_id' => $basic->id, 'cycle' => 'monthly', 'trial_days' => 30])->assertSessionHasNoErrors();
        $est = Establishment::where('name', 'متجر يدوي')->first();
        $this->assertSame(30, $est->subscription->daysLeft());
        $this->assertSame('trial', $est->subscription->state()); // مهلة منحها المشرف
        // المنشأة الجديدة تبدأ بإضافات البداية فقط، وتفعّل الباقي من قسم الإضافات
        $this->assertSame(Addons::STARTER, $est->addons);

        $this->put("/admin/plans/{$basic->public_id}", ['code' => Plan::SINGLE, 'name' => 'الأساسية', 'price_monthly' => 79, 'price_yearly' => 790,
            'max_branches' => 2, 'max_users' => '', 'features' => "سطر أول\n\nسطر ثانٍ", 'is_active' => '1'])->assertSessionHasNoErrors();
        $basic->refresh();
        $this->assertSame(['سطر أول', 'سطر ثانٍ'], $basic->features);
        $this->assertNull($basic->max_users);
        $this->assertSame(2, $basic->max_branches);
        $this->post('/admin/plans', ['code' => Plan::SINGLE, 'name' => 'مكرر', 'price_monthly' => 1, 'price_yearly' => 1])->assertSessionHasErrors('code');

        $this->put("/admin/stores/{$est->public_id}/subscription", ['plan_id' => $basic->id, 'cycle' => 'yearly', 'status' => 'active', 'ends_at' => now()->addMonth()->format('Y-m-d H:i')])
            ->assertSessionHasNoErrors();
        $this->assertSame('active', $est->subscription->fresh()->state());
    }

    public function test_owner_only_can_request_plan_change(): void
    {
        $owner = $this->storeOwner();
        $cashier = User::create(['establishment_id' => $owner->establishment_id, 'name' => 'ك', 'email' => 'k@store.test', 'role' => 'staff', 'password' => 'Secret123']);
        $this->actingAs($cashier)->post('/settings/subscription/request', ['plan_id' => Plan::value('id'), 'cycle' => 'monthly'])->assertForbidden();
    }

    public function test_english_home_and_signup(): void
    {
        $this->get('/')->assertOk()->assertSee('dir="rtl"', false)->assertSee('href="'.route('welcome.en').'"', false);
        $this->get('/en')->assertOk()->assertSee('lang="en" dir="ltr"', false)
            ->assertSee('Everything your store needs')->assertSee('One price for every business')->assertSee('Was 90, now 62.5')->assertSee('Point of sale (POS)')
            ->assertSee('Full refund guarantee for one month')->assertDontSee('two years of your first')->assertSee(route('terms.en'), false)
            ->assertSee('/en/signup', false)->assertDontSee('كل ما يحتاجه متجرك');
        // خدمة بلا نص إنجليزي تعرض اسمها العربي
        \App\Models\CoreService::where('key', 'pos')->update(['name_en' => null]);
        $this->get('/en')->assertSee('نقطة البيع (الكاشير)');
        $this->get('/en/signup')->assertOk()->assertSee('Register your store')->assertSee('name="lang" value="en"', false)
            ->assertSee('refund policy')->assertSee('Step 1 of 5');

        // رسائل التحقق بلغة النموذج
        $this->from('/en/signup')->signup(['lang' => 'en', 'store_name' => '', 'phone' => '1'])
            ->assertRedirect('/en/signup')->assertSessionHasErrors(['store_name' => 'The Store name field is required.', 'phone' => 'Enter the mobile number as 05XXXXXXXX.']);
        $this->signup(['lang' => 'en'])->assertRedirect(route('onboarding', 'identity'))
            ->assertSessionHas('status', 'Welcome to '.Brand::name('en').'. Your store is ready, and your free trial lasts 3 days. Pay the subscription before it ends to keep access.');
        $this->assertAuthenticated();
    }

    public function test_validation_messages_are_arabic(): void
    {
        $this->signup(['store_name' => '', 'email' => 'not-an-email'])
            ->assertSessionHasErrors(['store_name' => 'حقل اسم المتجر مطلوب.', 'email' => 'اكتب البريد الإلكتروني بصيغة صحيحة.']);
    }

    public function test_admin_saves_english_plan_texts(): void
    {
        $basic = Plan::current();
        $this->actingAs($this->admin(), 'platform')->put("/admin/plans/{$basic->public_id}", ['code' => Plan::SINGLE, 'name' => 'الأساسية', 'name_en' => 'Starter',
            'tagline_en' => 'One shop', 'price_monthly' => 99, 'price_yearly' => 990, 'features' => "أ\nب", 'features_en' => "One\n\nTwo ", 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $basic->refresh();
        $this->assertSame(['Starter', 'One shop', ['One', 'Two']], [$basic->name_en, $basic->tagline_en, $basic->features_en]);
        $this->app['auth']->shouldUse('web'); // الزائر يرى الصفحة العامة، لا لوحة المعلومات
        \App\Models\CoreService::query()->update(['is_active' => false]); // الباقة تُعرض حين توقف المنصة الخدمات كلها (TAS-3498)
        $this->get('/en')->assertSee('Starter')->assertSee('One shop');
        $this->get('/')->assertSee('الأساسية')->assertDontSee('Starter');
    }

    public function test_error_pages_are_arabic(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('الصفحة غير موجودة')->assertSee('dir="rtl"', false)->assertDontSee('Not Found');
        foreach (range(1, 6) as $i) {
            $last = $this->signupStore([]);
        }
        $last->assertStatus(429)->assertSee('طلبات كثيرة')->assertSee('انتظر دقيقة ثم أعد المحاولة.');
    }

    public function test_cancel_within_the_guarantee_refunds_everything_paid(): void
    {
        $owner = $this->storeOwner();
        $est = $owner->establishment;
        $this->pay($est, 99, 'monthly');
        $this->pay($est, 990, 'yearly');
        $sub = $est->subscription->fresh();
        $this->assertSame(1089.0, $sub->paidTotal());

        $this->actingAs($owner)->get('/settings/subscription')->assertOk()->assertSee('ساري حتى')->assertSee('1,089.00')->assertSee('إلغاء الاشتراك');
        $this->post('/settings/subscription/cancel', ['reason' => 'x'])->assertSessionHasErrors(['reason', 'confirm']);
        $this->post('/settings/subscription/cancel', ['reason' => 'لا يناسب نشاطي', 'confirm' => '1'])->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($m) => str_contains($m, '1,089.00'));
        $sub->refresh();
        $this->assertTrue($sub->cancel_refund);
        $this->assertSame('active', $sub->state()); // الدخول مستمر حتى التحويل
        $this->get('/settings/subscription')->assertSee('طلبت الإلغاء والاسترداد')->assertSee('التراجع عن الإلغاء');

        // التراجع ثم الطلب من جديد
        $this->delete('/settings/subscription/cancel')->assertSessionHasNoErrors();
        $this->assertNull($sub->fresh()->cancel_requested_at);
        $this->post('/settings/subscription/cancel', ['reason' => 'لا يناسب نشاطي', 'confirm' => '1']);

        // المشرف يرى الطلب وينفّذ الاسترداد
        $this->actingAs($this->admin(), 'platform')->get('/admin')->assertSee('إلغاء واسترداد')->assertSee('بقالة النخيل');
        $this->get("/admin/stores/{$est->public_id}")->assertSee('لا يناسب نشاطي')->assertSee('تسجيل الاسترداد');
        $this->post("/admin/stores/{$est->public_id}/refund", ['amount' => 2000, 'reference' => 'R-1'])->assertSessionHasErrors('amount');
        $this->post("/admin/stores/{$est->public_id}/refund", ['amount' => 1089, 'reference' => 'R-1'])->assertSessionHasNoErrors();
        $sub->refresh();
        $this->assertSame('cancelled', $sub->state());
        $this->assertSame('1089.00', $sub->refund_amount);
        $this->assertFalse($sub->inGuarantee()); // مرة واحدة لكل منشأة

        $this->actingAs($owner)->get('/pos')->assertRedirect(route('subscription.show'));
        $this->get('/settings/subscription')->assertOk()->assertSee('استُرد لك 1,089.00')->assertDontSee('dlg-cancel', false);

        // اشتراك جديد بعد الاسترداد يعيد الدخول بلا ضمان جديد
        $this->pay($est);
        $sub->refresh();
        $this->assertSame('active', $sub->state());
        $this->assertNull($sub->cancel_requested_at);
        $this->assertFalse($sub->inGuarantee());
    }

    public function test_cancel_after_the_guarantee_runs_to_the_end_of_the_paid_period(): void
    {
        $owner = $this->storeOwner();
        $est = $owner->establishment;
        $this->pay($est);
        $sub = $est->subscription->fresh();
        $sub->update(['started_at' => now()->subDays(config('platform.guarantee_days') + 1)]);
        $this->assertFalse($sub->fresh()->inGuarantee());

        $this->actingAs($owner)->get('/settings/subscription')->assertSee('انتهت مدة الضمان');
        $this->post('/settings/subscription/cancel', ['reason' => 'أغلقت المحل', 'confirm' => '1'])->assertSessionHas('status', 'تم إلغاء التجديد. يبقى اشتراكك فعالًا حتى نهاية الفترة المدفوعة ثم يتوقف.');
        $sub->refresh();
        $this->assertFalse($sub->cancel_refund);
        $this->assertSame('active', $sub->state());
        // لا يظهر للمشرف كطلب استرداد
        $this->actingAs($this->admin(), 'platform')->get("/admin/stores/{$est->public_id}")->assertSee('ينتهي مع الفترة المدفوعة')->assertDontSee('تسجيل الاسترداد');
        $this->post("/admin/stores/{$est->public_id}/refund", ['amount' => 1, 'reference' => 'x'])->assertNotFound();

        // بعد نهاية الفترة يتوقف مباشرة بلا مهلة سداد
        $this->assertSame('cancelled', $sub->state($sub->ends_at->copy()->addMinute()));
    }

    public function test_unpaid_store_cancels_immediately_and_only_the_owner_can_cancel(): void
    {
        $owner = $this->storeOwner();
        $cashier = User::create(['establishment_id' => $owner->establishment_id, 'name' => 'ك', 'email' => 'k2@store.test', 'role' => 'staff', 'password' => 'Secret123']);
        $this->actingAs($cashier)->post('/settings/subscription/cancel', ['reason' => 'سبب', 'confirm' => '1'])->assertForbidden();

        $this->actingAs($owner)->post('/settings/subscription/cancel', ['reason' => 'جرّبت فقط', 'confirm' => '1'])->assertSessionHasNoErrors();
        $sub = $owner->establishment->subscription->fresh();
        $this->assertSame('cancelled', $sub->state());
        $this->assertNull($sub->requested_plan_id);
        $this->get('/products')->assertRedirect(route('subscription.show'));
    }

    public function test_longer_periods_lower_the_monthly_price(): void
    {
        \App\Models\CoreService::query()->update(['is_active' => false]); // التسعير بالباقة حين توقف المنصة الخدمات كلها (TAS-3498)
        $plan = Plan::current();
        $this->assertSame(['monthly', 'yearly', 'biennial'], $plan->cycles());
        $this->assertSame([150.0, 125.0, 90.0], array_map($plan->perMonth(...), $plan->cycles()));
        $this->assertSame([0, 17, 40], array_map($plan->savingPct(...), $plan->cycles()));

        $this->get('/')->assertOk()->assertSee('data-default="yearly"', false)->assertSee('data-price="biennial"', false)
            ->assertSeeText('وفّر 40%')->assertSeeText('2,160 ريال تُدفع مرة واحدة كل سنتين، وتوفّر 1,440 ريال.'); // الأرقام في وسوم تتبدل بفئة النشاط (TAS-3164)
        $this->get('/en')->assertSeeText('Save 40%')->assertSeeText('SAR 2,160 billed once every two years, saving you SAR 1,440.');
        $this->signup(['until' => 'setup', 'cycle' => 'biennial'])->assertSee('value="biennial" checked', false)->assertSee('data-cycle-card="monthly"', false);

        // التسجيل لسنتين، ثم دفعة السنتين تمدد 24 شهرًا
        $this->signup(['cycle' => 'biennial'])->assertRedirect(route('onboarding', 'identity'));
        $est = User::where('email', 'new@store.test')->first()->establishment;
        $this->assertSame('biennial', $est->subscription->cycle);
        $this->get('/settings/subscription')->assertSee('سنتان')->assertSee('2,160.00');
        $this->actingAs($this->admin(), 'platform')->post("/admin/stores/{$est->public_id}/payments", ['plan_id' => $plan->id, 'cycle' => 'biennial', 'periods' => 1, 'amount' => 2160, 'method' => 'transfer'])
            ->assertSessionHasNoErrors();
        $sub = $est->subscription->fresh();
        $this->assertTrue($sub->ends_at->isSameDay(now()->addDays(3)->addMonthsNoOverflow(24))); // تبدأ بعد التجربة المجانية (TAS-3386)
        $this->get('/admin')->assertOk()->assertSee('الإيراد الشهري المتكرر'); // الإيراد الشهري يحسب السنتين بـ 90 للشهر والسنة بـ 125
        $this->assertEqualsWithDelta(90 + 125, Subscription::with('plan')->where('status', 'active')->whereNotNull('ends_at')->get()->sum(fn ($s) => $s->plan->perMonth($s->cycle)), 0.01);

        // المشرف يوقف مدة السنتين فلا تُعرض ولا تُقبل
        $this->put("/admin/plans/{$plan->public_id}", ['code' => Plan::SINGLE, 'name' => $plan->name, 'price_monthly' => 150, 'price_yearly' => 1500, 'price_biennial' => '', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['monthly', 'yearly'], $plan->fresh()->cycles());
        $this->app['auth']->shouldUse('web');
        auth()->logout();
        $this->get('/')->assertDontSee('data-price="biennial"', false);
        $this->signup(['email' => 'two@store.test', 'phone' => '0501112234', 'cycle' => 'biennial'])->assertSessionHasErrors('cycle');
    }

    public function test_signup_starts_with_the_store_name_and_has_no_city_field(): void
    {
        $this->get('/signup')->assertOk()->assertSee('اسم المتجر')->assertDontSee('name="brand_name"', false)
            ->assertDontSee('name="city"', false)->assertDontSee('name="password"', false)->assertSee('أدر متجرك بثقة من شاشة واحدة');

        $this->signup()->assertRedirect();
        $this->assertSame('متجر الاختبار', User::where('email', 'new@store.test')->first()->establishment->name);
    }

    public function test_login_page_uses_new_shell(): void
    {
        $this->get('/login')->assertOk()->assertSee('مرحبًا بعودتك')->assertSee('سجّل متجرك')->assertSee('id="password"', false);
    }
}
