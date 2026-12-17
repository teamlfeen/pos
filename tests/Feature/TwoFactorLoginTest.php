<?php

namespace Tests\Feature;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\LoginSecurity;
use App\Support\Totp;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** الدخول بالبريد أو الجوال مع التحقق بخطوتين (TAS-3101): المتجر ولوحة المنصة وتطبيق الموظف */
class TwoFactorLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['auth.two_factor.default' => true]);
    }

    private function owner(): User
    {
        return User::where('email', 'admin@sabeel.test')->firstOrFail();
    }

    private function debugCode(TestResponse $page): string
    {
        $this->assertSame(1, preg_match('/data-debug-code>.*?<b dir="ltr">(\d{6})<\/b>/s', $page->getContent(), $m), 'لا رمز ظاهر في بيئة الاختبار');

        return $m[1];
    }

    public function test_owner_with_phone_gets_an_sms_code_after_the_password_and_enters_with_it(): void
    {
        $this->owner()->forceFill(['phone_verified_at' => null])->save();
        $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123'])->assertRedirect(route('login.verify'));
        $this->assertGuest();
        $this->assertDatabaseHas('message_logs', ['kind' => 'login_code', 'phone' => '0500000000', 'establishment_id' => null]);

        $page = $this->get(route('login.verify'))->assertOk()->assertSee('050•••••00');
        $code = $this->debugCode($page);
        $this->post(route('login.verify.submit'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('login.verify.submit'), ['code' => $code])->assertRedirect();
        $this->assertAuthenticatedAs($this->owner());
        $this->assertDatabaseHas('login_events', ['guard' => 'web', 'user_id' => $this->owner()->id, 'event' => 'login', 'method' => 'sms']);
        $this->assertDatabaseHas('login_events', ['user_id' => $this->owner()->id, 'event' => 'code_failed']);
        // الرمز وصل إلى الجوال وأُدخل صحيحًا: الجوال موثّق في «حسابي»
        $this->assertNotNull($this->owner()->phone_verified_at);
        $html = $this->get(route('me.account'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-account-row="phone".*?data-verified="1"/s', $html);
    }

    public function test_phone_tab_sends_a_code_to_the_phone_in_any_saudi_format(): void
    {
        // الجوال بلا كلمة مرور (TAS-3199): رمز على الجوال، وكلمة مرور مرسلة معه لا تُعتبر
        $this->post('/login', ['via' => 'phone', 'phone' => '+966 500000000', 'password' => 'wrong'])->assertRedirect(route('login.verify'));
        $this->assertGuest();
        $this->assertDatabaseHas('message_logs', ['kind' => 'login_code', 'phone' => '0500000000']);
    }

    public function test_staff_without_two_factor_enter_directly_and_the_switch_off_in_tests_keeps_old_flows(): void
    {
        $this->post('/login', ['email' => 'cashier@sabeel.test', 'password' => 'Cashier@123'])->assertRedirect();
        $this->assertAuthenticated();
        $this->post('/logout');
        config(['auth.two_factor.default' => false]);
        $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123'])->assertRedirect();
        $this->assertAuthenticatedAs($this->owner());
    }

    public function test_switching_to_email_resends_and_a_trusted_device_skips_the_code_for_thirty_days(): void
    {
        Mail::fake();
        $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123']);
        // تغيير القناة لا ينتظر مهلة الدقيقة (من لم يصله SMS يطلب البريد فورًا)، وإعادة الإرسال بالقناة نفسها تنتظرها
        $this->post(route('login.verify.resend'), ['method' => 'email'])->assertSessionHas('status');
        $this->post(route('login.verify.resend'), ['method' => 'email'])->assertSessionHasErrors('code');
        $page = $this->get(route('login.verify'))->assertSee('ad•••@sabeel.test');
        $this->post(route('login.verify.submit'), ['code' => $this->debugCode($page), 'trust' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertAuthenticated();
        $cookie = collect($this->app['cookie']->getQueuedCookies())->first(fn ($c) => $c->getName() === 'lf_td_web');
        $this->assertNotNull($cookie);
        $this->assertSame(1, DB::table('trusted_devices')->where('user_id', $this->owner()->id)->count());

        $this->post('/logout');
        $this->withCookie('lf_td_web', $cookie->getValue())
            ->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123'])->assertRedirect();
        $this->assertAuthenticatedAs($this->owner());

        // بعد 30 يومًا يُطلب الرمز من جديد
        $this->post('/logout');
        $this->travel(31)->days();
        $this->withCookie('lf_td_web', $cookie->getValue())
            ->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123'])->assertRedirect(route('login.verify'));
    }

    public function test_when_the_phone_hit_its_hourly_code_limit_the_owner_still_reaches_the_code_screen_and_switches_to_email(): void
    {
        // مراجعة TAS-3101: بعد حد رسائل الرقم كان المالك يبقى في صفحة الدخول برسالة «اختر طريقة تحقق أخرى» بلا طريقة يختارها
        Mail::fake();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123'])->assertRedirect(route('login.verify'));
        }
        $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123'])->assertSessionHasNoErrors()->assertRedirect(route('login.verify'));
        $this->assertGuest();
        $page = $this->get(route('login.verify'))->assertOk()
            ->assertSee(__('أُرسلت رموز كثيرة إلى رقمك خلال الساعة الأخيرة — انتظر قليلًا أو اختر طريقة تحقق أخرى.'))
            ->assertSee('data-2fa-notice', false)->assertSee(__('رمز على البريد'));
        $this->assertStringNotContainsString('data-debug-code', $page->getContent());

        $this->post(route('login.verify.resend'), ['method' => 'email'])->assertSessionHasNoErrors();
        $page = $this->get(route('login.verify'))->assertSee('ad•••@sabeel.test')->assertDontSee('data-2fa-notice', false);
        $this->post(route('login.verify.submit'), ['code' => $this->debugCode($page)])->assertRedirect();
        $this->assertAuthenticatedAs($this->owner());
    }

    public function test_five_wrong_codes_need_a_new_code_and_ten_end_the_challenge(): void
    {
        $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123']);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.verify.submit'), ['code' => '111111']);
        }
        $page = $this->get(route('login.verify'));
        $this->post(route('login.verify.submit'), ['code' => $this->debugCode($page)])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->travel(61)->seconds(); // حد المسار 10 بالدقيقة
        for ($i = 0; $i < 4; $i++) {
            $this->post(route('login.verify.submit'), ['code' => '111111']);
        }
        $this->post(route('login.verify.submit'), ['code' => '111111'])->assertRedirect(route('login'));
        $this->get(route('login.verify'))->assertRedirect(route('login'));
    }

    public function test_password_failures_lock_the_account_for_fifteen_minutes(): void
    {
        for ($i = 0; $i < LoginSecurity::MAX_FAILED; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$i])->post('/login', ['email' => 'cashier@sabeel.test', 'password' => 'x']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->post('/login', ['email' => 'cashier@sabeel.test', 'password' => 'Cashier@123'])
            ->assertSessionHasErrors(['email' => __('محاولات خاطئة كثيرة — حاول بعد :minutes دقيقة.', ['minutes' => 15])]);
        $this->assertGuest();
        $this->assertSame(LoginSecurity::MAX_FAILED, DB::table('login_events')->where('event', 'failed')->count());
    }

    public function test_totp_setup_recovery_codes_and_login_with_each(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->post(route('me.two-factor.totp'))->assertRedirect();
        $secret = session('totp_setup.web');
        $this->post(route('me.two-factor.totp.confirm'), ['totp_code' => '000000'])->assertSessionHasErrors('totp_code');
        $this->post(route('me.two-factor.totp.confirm'), ['totp_code' => Totp::code($secret)])->assertSessionHas('recovery_codes');
        $codes = session('recovery_codes');
        $this->assertCount(8, $codes);
        $owner->refresh();
        $this->assertSame('totp', LoginSecurity::method($owner));
        $this->get(route('me.account'))->assertOk()->assertSee(__('مفعّل: :method', ['method' => __('تطبيق المصادقة')]));
        $this->assertDatabaseHas('account_changes', ['user_id' => $owner->id, 'change_type' => 'two_factor']);

        $this->post('/logout');
        $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123'])->assertRedirect(route('login.verify'));
        $this->assertDatabaseMissing('message_logs', ['kind' => 'login_code']); // لا رسالة لتطبيق المصادقة
        $this->travel(2)->minutes(); // رمز جديد غير الذي استُخدم في الربط
        $this->post(route('login.verify.submit'), ['code' => Totp::code($secret)])->assertRedirect();
        $this->assertAuthenticatedAs($owner);

        // رمز الاسترداد يُقبل مرة واحدة
        $this->post('/logout');
        $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123']);
        $this->post(route('login.verify.submit'), ['code' => strtoupper($codes[0])])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertSame(7, LoginSecurity::recoveryLeft($owner->refresh()));
        $this->post('/logout');
        $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123']);
        $this->post(route('login.verify.submit'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_owner_cannot_turn_it_off_but_staff_can_turn_it_on(): void
    {
        $this->actingAs($this->owner())->post(route('me.two-factor'), ['method' => 'off', 'current_password' => 'Admin@123'])->assertSessionHasErrors('method');
        $this->post(route('me.two-factor'), ['method' => 'email', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->post(route('me.two-factor'), ['method' => 'email', 'current_password' => 'Admin@123'])->assertSessionHas('recovery_codes');
        $this->assertSame('email', LoginSecurity::method($this->owner()->refresh()));

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->assertNull(LoginSecurity::method($cashier));
        $this->actingAs($cashier)->post(route('me.two-factor'), ['method' => 'sms', 'current_password' => 'Cashier@123'])->assertSessionHasErrors('method'); // بلا جوال
        $this->post(route('me.two-factor'), ['method' => 'email', 'current_password' => 'Cashier@123'])->assertSessionHasNoErrors();
        $this->assertSame('email', LoginSecurity::method($cashier->refresh()));
        $this->post(route('me.two-factor'), ['method' => 'off', 'current_password' => 'Cashier@123'])->assertSessionHasNoErrors();
        $this->assertNull(LoginSecurity::method($cashier->refresh()));
    }

    public function test_demo_accounts_are_exempt_and_a_new_device_sends_an_email(): void
    {
        $demo = $this->owner()->replicate()->fill(['email' => 'cafe@'.\App\Platform\DemoAccounts::DOMAIN, 'phone' => null]);
        $demo->save();
        $this->assertFalse(LoginSecurity::mandatory($demo));

        Mail::fake();
        config(['auth.two_factor.default' => false]);
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/120')->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123']);
        $this->post('/logout');
        Mail::assertNothingSent();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) Safari/604')->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123']);
        Mail::assertSent(\App\Mail\AccountNotice::class, fn ($m) => $m->hasTo('admin@sabeel.test') && str_contains($m->title, __('دخول جديد إلى حسابك في :app', ['app' => \App\Support\Brand::name()])));
        $this->assertDatabaseHas('login_events', ['user_id' => $this->owner()->id, 'new_device' => true]);
    }

    public function test_platform_admin_needs_the_code_and_manages_phone_and_methods_on_the_security_page(): void
    {
        Mail::fake();
        $this->post('/admin/login', ['email' => 'platform@sabeel.test', 'password' => 'Platform@123'])->assertRedirect(route('admin.login.verify'));
        $this->assertGuest('platform');
        $page = $this->get(route('admin.login.verify'))->assertOk()->assertSee('pl•••@sabeel.test'); // بلا جوال: البريد
        $this->post(route('admin.login.verify.submit'), ['code' => $this->debugCode($page)])->assertRedirect(route('admin.dashboard'));
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->first();
        $this->assertAuthenticatedAs($admin, 'platform');

        $this->get(route('admin.security'))->assertOk()->assertSee(__('التحقق بخطوتين'))->assertSee(__('سجل الدخول'));
        $this->post(route('admin.security.phone'), ['phone' => '+966512345678', 'current_password' => 'Platform@123'])->assertSessionHasNoErrors();
        $this->assertSame('0512345678', $admin->refresh()->phone);
        $this->assertSame('sms', LoginSecurity::method($admin));
        $this->post(route('admin.security.two-factor'), ['method' => 'off', 'current_password' => 'Platform@123'])->assertSessionHasErrors('method');

        // الدخول بجوال المشرف
        $this->post('/admin/logout');
        $this->post('/admin/login', ['via' => 'phone', 'phone' => '0512345678', 'password' => 'Platform@123'])->assertRedirect(route('admin.login.verify'));
        $this->assertDatabaseHas('message_logs', ['kind' => 'login_code', 'phone' => '0512345678']);
    }

    public function test_staff_app_login_returns_a_challenge_and_the_code_opens_the_session(): void
    {
        $device = ['device_name' => 'lfeen-staff-android', 'device_id' => 'd-1', 'platform' => 'android'];
        $r = $this->postJson('/api/v1/auth/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123'] + $device)
            ->assertStatus(422)->assertJsonPath('code', 'TWO_FACTOR_REQUIRED')->assertJsonPath('two_factor.method', 'sms')
            ->assertJsonPath('two_factor.destination', '050•••••00')->assertJsonStructure(['message', 'two_factor' => ['challenge', 'methods', 'resend_in', 'debug_code']]);
        $tf = $r->json('two_factor');
        $this->assertDatabaseCount('api_sessions', 0);

        $this->postJson('/api/v1/auth/two-factor', ['challenge' => $tf['challenge'], 'code' => '000000'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/auth/two-factor/resend', ['challenge' => $tf['challenge']])->assertStatus(422); // قبل دقيقة
        $this->postJson('/api/v1/auth/two-factor', ['challenge' => $tf['challenge'], 'code' => $tf['debug_code']])
            ->assertOk()->assertJsonStructure(['access_token', 'refresh_token', 'user' => ['id']]);
        $this->assertDatabaseHas('api_sessions', ['user_id' => $this->owner()->id, 'device_id' => 'd-1']);
        $this->assertDatabaseHas('login_events', ['user_id' => $this->owner()->id, 'event' => 'login', 'channel' => 'api', 'method' => 'sms']);
        // التحدي لا يُستخدم مرتين، ولا يصلح تحدي الويب للتطبيق
        $this->postJson('/api/v1/auth/two-factor', ['challenge' => $tf['challenge'], 'code' => $tf['debug_code']])->assertStatus(401)->assertJsonPath('code', 'TWO_FACTOR_EXPIRED');
    }

    public function test_staff_app_login_by_phone_and_old_error_message(): void
    {
        $device = ['device_name' => 'lfeen-staff-android'];
        User::where('email', 'cashier@sabeel.test')->update(['phone' => '0551112222']);
        $this->postJson('/api/v1/auth/login', ['phone' => '0551112222', 'password' => 'Cashier@123'] + $device)->assertOk()->assertJsonStructure(['access_token']);
        $this->postJson('/api/v1/auth/login', ['email' => 'cashier@sabeel.test', 'password' => 'x'] + $device)
            ->assertStatus(422)->assertJsonValidationErrors(['email' => __('البريد أو كلمة المرور غير صحيحة.')]);
    }
}
