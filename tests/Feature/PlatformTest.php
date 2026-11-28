<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\LedgerAccount;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function signup(array $over = []): \Illuminate\Testing\TestResponse
    {
        return $this->post('/signup', $over + [
            'store_name' => 'متجر الاختبار', 'owner_name' => 'خالد', 'email' => 'new@store.test', 'phone' => '0501112233',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => 'basic', 'cycle' => 'monthly', 'terms' => '1',
        ]);
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@sabeel.test')->first();
    }

    private function storeOwner(): User
    {
        return User::where('email', 'trial@sabeel.test')->first();
    }

    public function test_home_shows_active_plans_with_prices(): void
    {
        Plan::where('code', 'enterprise')->update(['is_active' => false]);
        $this->get('/')->assertOk()->assertSee('الأساسية')->assertSee('المتقدمة')->assertDontSee('للسلاسل والمستودعات المتعددة')
            ->assertSee('/signup?plan=basic', false);
        $this->get('/signup?plan=pro&cycle=yearly')->assertOk()->assertSee('value="pro" checked', false);
    }

    public function test_signup_provisions_a_ready_store_on_trial(): void
    {
        $this->signup()->assertRedirect('/');
        $owner = User::where('email', 'new@store.test')->first();
        $this->assertAuthenticatedAs($owner);
        $this->assertTrue($owner->isOwner());

        $est = $owner->establishment;
        $sub = $est->subscription;
        $this->assertSame('trial', $sub->state());
        $this->assertSame('basic', $sub->plan->code);
        $this->assertSame(config('platform.trial_days'), $sub->daysLeft());
        $this->assertSame(1, $est->branches()->count());
        $branch = $est->branches()->first();
        $this->assertSame(1, CashRegister::where('branch_id', $branch->id)->count());
        $this->assertTrue(LedgerAccount::where('establishment_id', $est->id)->exists());
        $this->assertTrue($owner->branches()->whereKey($branch->id)->exists());

        // تعمل الشاشات الأساسية من أول دخول، مع تنبيه التجربة
        $this->get('/')->assertOk()->assertSee('فترة التجربة المجانية');
        $this->get('/pos')->assertOk();
        $this->get('/settings/subscription')->assertOk()->assertSee('الأساسية');
        // لا يرى بيانات المنشأة الأخرى
        $this->get('/products')->assertOk()->assertDontSee('كيبل USB-C');
    }

    public function test_signup_validation(): void
    {
        $this->signup(['email' => 'admin@sabeel.test'])->assertSessionHasErrors('email');
        $this->signup(['phone' => '123'])->assertSessionHasErrors('phone');
        $this->signup(['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->signup(['terms' => null])->assertSessionHasErrors('terms');
        // التسجيل محدود بخمس محاولات في الدقيقة، فالباقة غير الموجودة يغطيها شرط الباقة المفعلة
        Plan::where('code', 'basic')->update(['is_active' => false]);
        $this->signup()->assertSessionHasErrors('plan');
        $this->assertGuest();
    }

    public function test_expired_trial_blocks_the_app_but_keeps_subscription_page(): void
    {
        $owner = $this->storeOwner();
        $owner->establishment->subscription->update(['trial_ends_at' => now()->subMinute()]);

        $this->actingAs($owner)->get('/pos')->assertRedirect(route('subscription.show'));
        $this->get('/')->assertRedirect(route('subscription.show'));
        $this->get('/settings/subscription')->assertOk()->assertSee('منتهٍ');
        $this->post('/settings/subscription/request', ['plan_id' => Plan::where('code', 'pro')->value('id'), 'cycle' => 'yearly'])->assertRedirect();
        $this->assertSame('pro', $owner->establishment->subscription->fresh()->requestedPlan->code);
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
        $owner = User::where('email', 'admin@sabeel.test')->first();
        Subscription::where('establishment_id', $owner->establishment_id)->delete();
        $this->actingAs($owner)->get('/')->assertOk()->assertDontSee('فترة التجربة');
        $this->post('/settings/manage/branch', ['name' => 'فرع جديد', 'code' => 'NEW1'])->assertSessionHasNoErrors();
    }

    public function test_plan_limits_on_branches_registers_and_users(): void
    {
        $owner = $this->storeOwner(); // الأساسية: فرع واحد، 3 مستخدمين، صندوق واحد
        $est = $owner->establishment;
        $branch = $est->branches()->first();
        $this->actingAs($owner);

        $this->post('/settings/manage/branch', ['name' => 'فرع 2', 'code' => 'B2'])->assertSessionHasErrors('name');
        $this->assertSame(1, $est->branches()->count());
        $register = CashRegister::where('branch_id', $branch->id)->first();
        $this->post('/settings/manage/register', ['branch_id' => $branch->id, 'location_id' => $register->location_id, 'cash_account_id' => $register->cash_account_id, 'printer_type' => 'thermal80', 'code' => 'POS2', 'name' => 'صندوق 2'])
            ->assertSessionHasErrors('name');

        $role = \App\Models\Role::where('establishment_id', $est->id)->value('id');
        $user = fn ($n) => ['name' => 'موظف '.$n, 'email' => "u{$n}@store.test", 'password' => 'Secret123', 'role_id' => $role, 'branches' => [$branch->id], 'is_active' => '1'];
        $this->post('/settings/users', $user(1))->assertSessionHasNoErrors();
        $this->post('/settings/users', $user(2))->assertSessionHasNoErrors();
        $this->post('/settings/users', $user(3))->assertSessionHasErrors('name');
        $this->assertSame(3, User::where('establishment_id', $est->id)->count());

        // الترقية ترفع الحد
        $est->subscription->update(['plan_id' => Plan::where('code', 'pro')->value('id')]);
        $this->post('/settings/users', $user(3))->assertSessionHasNoErrors();
        $this->post('/settings/manage/branch', ['name' => 'فرع 2', 'code' => 'B2'])->assertSessionHasNoErrors();
    }

    public function test_admin_area_requires_platform_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        // مستخدم المتجر ليس مشرفًا للمنصة
        $this->actingAs(User::where('email', 'admin@sabeel.test')->first())->get('/admin/plans')->assertRedirect('/admin/login');
        $this->post('/admin/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123'])->assertSessionHasErrors('email');

        $this->post('/admin/login', ['email' => 'platform@sabeel.test', 'password' => 'Platform@123'])->assertRedirect('/admin/plans'); // يعود إلى الصفحة التي طلبها
        $this->assertAuthenticatedAs($this->admin(), 'platform');
        $this->get('/admin')->assertOk()->assertSee('بقالة النخيل');
        $this->get('/admin/stores')->assertOk()->assertSee('trial@sabeel.test');
        $this->get('/admin/stores?state=trial')->assertOk()->assertSee('بقالة النخيل')->assertDontSee('مؤسسة سبيل التجارية');
        $this->get('/admin/stores?q=0551234567')->assertOk()->assertSee('بقالة النخيل');
        $this->get('/admin/plans')->assertOk()->assertSee('المؤسسات');
        $this->get('/admin/stores/'.$this->storeOwner()->establishment_id)->assertOk()->assertSee('سعد الحربي');
    }

    public function test_admin_records_payment_suspends_and_resumes(): void
    {
        $est = $this->storeOwner()->establishment;
        $pro = Plan::where('code', 'pro')->first();
        $est->subscription->update(['requested_plan_id' => $pro->id, 'requested_cycle' => 'yearly', 'requested_at' => now()]);
        $this->actingAs($this->admin(), 'platform');

        $this->post("/admin/stores/{$est->id}/payments", ['plan_id' => $pro->id, 'cycle' => 'yearly', 'periods' => 1, 'amount' => 1990, 'method' => 'transfer', 'reference' => 'T-1'])
            ->assertSessionHasNoErrors();
        $sub = $est->subscription->fresh();
        $this->assertSame('active', $sub->state());
        $this->assertSame($pro->id, $sub->plan_id);
        $this->assertNull($sub->requested_plan_id);
        $this->assertTrue($sub->ends_at->between(now()->addYear()->subMinute(), now()->addYear()->addMinute()));

        // دفعة ثانية تمدد من نهاية الفترة
        $this->post("/admin/stores/{$est->id}/payments", ['plan_id' => $pro->id, 'cycle' => 'monthly', 'periods' => 2, 'amount' => 398, 'method' => 'transfer'])->assertSessionHasNoErrors();
        $this->assertTrue($est->subscription->fresh()->ends_at->isSameDay($sub->ends_at->copy()->addMonthsNoOverflow(2)));
        $this->assertSame(2, $est->subscriptionPayments()->count());

        $this->post("/admin/stores/{$est->id}/suspend", ['reason' => 'مخالفة'])->assertSessionHasNoErrors();
        $this->assertSame('suspended', $est->subscription->fresh()->state());
        $this->actingAs($this->storeOwner())->get('/pos')->assertRedirect(route('subscription.show'));
        $this->get('/settings/subscription')->assertOk()->assertSee('مخالفة');

        $this->actingAs($this->admin(), 'platform')->post("/admin/stores/{$est->id}/resume")->assertSessionHasNoErrors();
        $this->assertSame('active', $est->subscription->fresh()->state());
    }

    public function test_admin_creates_store_and_edits_plan(): void
    {
        $this->actingAs($this->admin(), 'platform');
        $basic = Plan::where('code', 'basic')->first();
        $this->post('/admin/stores', ['store_name' => 'متجر يدوي', 'owner_name' => 'منى', 'email' => 'm@store.test', 'password' => 'Secret123',
            'plan_id' => $basic->id, 'cycle' => 'monthly', 'trial_days' => 30])->assertSessionHasNoErrors();
        $est = Establishment::where('name', 'متجر يدوي')->first();
        $this->assertSame(30, $est->subscription->daysLeft());
        // المنشأة الجديدة تبدأ بإضافات البداية فقط، وتفعّل الباقي من قسم الإضافات
        $this->assertSame(\App\Support\Addons::STARTER, $est->addons);

        $this->put("/admin/plans/{$basic->id}", ['code' => 'basic', 'name' => 'الأساسية', 'price_monthly' => 79, 'price_yearly' => 790,
            'max_branches' => 2, 'max_users' => '', 'features' => "سطر أول\n\nسطر ثانٍ", 'is_active' => '1'])->assertSessionHasNoErrors();
        $basic->refresh();
        $this->assertSame(['سطر أول', 'سطر ثانٍ'], $basic->features);
        $this->assertNull($basic->max_users);
        $this->assertSame(2, $basic->max_branches);
        $this->post('/admin/plans', ['code' => 'basic', 'name' => 'مكرر', 'price_monthly' => 1, 'price_yearly' => 1])->assertSessionHasErrors('code');

        $this->put("/admin/stores/{$est->id}/subscription", ['plan_id' => $basic->id, 'cycle' => 'yearly', 'status' => 'active', 'ends_at' => now()->addMonth()->format('Y-m-d H:i')])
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
            ->assertSee('Everything your store needs')->assertSee('Advanced')->assertSee('Fast touch and barcode point of sale')
            ->assertSee('/en/signup?plan=basic', false)->assertDontSee('كل ما يحتاجه متجرك');
        // باقة بلا نص إنجليزي تعرض اسمها العربي
        Plan::where('code', 'basic')->update(['name_en' => null, 'features_en' => null]);
        $this->get('/en')->assertSee('الأساسية')->assertSee('نقطة بيع سريعة باللمس والباركود');
        $this->get('/en/signup?plan=pro')->assertOk()->assertSee('Register your store')->assertSee('name="lang" value="en"', false)
            ->assertSee('value="pro" checked', false);

        // رسائل التحقق بلغة النموذج
        $this->from('/en/signup')->signup(['lang' => 'en', 'store_name' => '', 'phone' => '1'])
            ->assertRedirect('/en/signup')->assertSessionHasErrors(['store_name' => 'The Store name field is required.', 'phone' => 'Enter the mobile number as 05XXXXXXXX.']);
        $this->signup(['lang' => 'en'])->assertRedirect('/')->assertSessionHas('status', 'Welcome to '.config('app.name').'. Your '.config('platform.trial_days').'-day free trial has started.');
        $this->assertAuthenticated();
    }

    public function test_validation_messages_are_arabic(): void
    {
        $this->signup(['store_name' => '', 'email' => 'not-an-email'])
            ->assertSessionHasErrors(['store_name' => 'حقل اسم المتجر مطلوب.', 'email' => 'اكتب البريد الإلكتروني بصيغة صحيحة.']);
    }

    public function test_admin_saves_english_plan_texts(): void
    {
        $basic = Plan::where('code', 'basic')->first();
        $this->actingAs($this->admin(), 'platform')->put("/admin/plans/{$basic->id}", ['code' => 'basic', 'name' => 'الأساسية', 'name_en' => 'Starter',
            'tagline_en' => 'One shop', 'price_monthly' => 99, 'price_yearly' => 990, 'features' => "أ\nب", 'features_en' => "One\n\nTwo ", 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $basic->refresh();
        $this->assertSame(['Starter', 'One shop', ['One', 'Two']], [$basic->name_en, $basic->tagline_en, $basic->features_en]);
        $this->app['auth']->shouldUse('web'); // الزائر يرى الصفحة العامة، لا لوحة المعلومات
        $this->get('/en')->assertSee('Starter')->assertSee('One shop');
        $this->get('/')->assertSee('الأساسية')->assertDontSee('Starter');
    }

    public function test_error_pages_are_arabic(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('الصفحة غير موجودة')->assertSee('dir="rtl"', false)->assertDontSee('Not Found');
        foreach (range(1, 6) as $i) {
            $last = $this->post('/signup', []);
        }
        $last->assertStatus(429)->assertSee('طلبات كثيرة')->assertSee('انتظر دقيقة ثم أعد المحاولة.');
    }
}
