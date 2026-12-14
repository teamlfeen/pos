<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** الدخول برقم الجوال بلا كلمة مرور (TAS-3199): رمز على الجوال يكمل الدخول، في لوحة المتجر وتطبيق الموظف */
class PasswordlessPhoneLoginTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE = ['device_name' => 'lfeen-staff-android', 'device_id' => 'd-9', 'platform' => 'android'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['auth.two_factor.default' => true]);
        User::where('email', 'cashier@sabeel.test')->update(['phone' => '0551112222']);
    }

    private function cashier(): User
    {
        return User::where('email', 'cashier@sabeel.test')->firstOrFail();
    }

    private function debugCode(TestResponse $page): string
    {
        $this->assertSame(1, preg_match('/data-debug-code>.*?<b dir="ltr">(\d{6})<\/b>/s', $page->getContent(), $m), 'لا رمز ظاهر في بيئة الاختبار');

        return $m[1];
    }

    public function test_login_page_opens_on_the_phone_tab_without_a_password(): void
    {
        $html = $this->get('/login')->assertOk()->assertSee(__('إرسال رمز الدخول'))->getContent();
        $this->assertMatchesRegularExpression('/data-via="phone" aria-selected="true"/', $html);
        $this->assertMatchesRegularExpression('/<input id="password"[^>]*disabled/', $html);
        $this->assertMatchesRegularExpression('/<input id="phone"(?![^>]*disabled)[^>]*>/', $html);
    }

    public function test_staff_member_enters_with_the_phone_and_the_sms_code_only(): void
    {
        $this->post('/login', ['via' => 'phone', 'phone' => '0551112222', 'remember' => '1'])->assertRedirect(route('login.verify'));
        $this->assertGuest();
        $this->assertDatabaseHas('message_logs', ['kind' => 'login_code', 'phone' => '0551112222']);

        $page = $this->get(route('login.verify'))->assertOk()->assertSee('055•••••22')->assertDontSee(__('لا تطلب الرمز على هذا الجهاز لمدة 30 يومًا'));
        $this->post(route('login.verify.submit'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('login.verify.submit'), ['code' => $this->debugCode($page)])->assertRedirect();
        $this->assertAuthenticatedAs($this->cashier());
        $this->assertDatabaseHas('login_events', ['user_id' => $this->cashier()->id, 'event' => 'login', 'channel' => 'web', 'method' => 'sms']);
        $this->assertNotNull($this->cashier()->phone_verified_at);
    }

    public function test_owner_enters_with_the_phone_code_without_a_second_code(): void
    {
        $this->post('/login', ['via' => 'phone', 'phone' => '+966500000000'])->assertRedirect(route('login.verify'));
        $this->post(route('login.verify.submit'), ['code' => $this->debugCode($this->get(route('login.verify')))])->assertRedirect();
        $this->assertAuthenticatedAs(User::where('email', 'admin@sabeel.test')->first());
    }

    public function test_unknown_or_suspended_numbers_get_a_clear_error_and_no_message(): void
    {
        $this->post('/login', ['via' => 'phone', 'phone' => '0599999999'])->assertSessionHasErrors(['phone' => __('لا يوجد حساب بهذا الرقم — ادخل بالبريد الإلكتروني.')]);
        $this->cashier()->forceFill(['is_active' => false])->save();
        $this->post('/login', ['via' => 'phone', 'phone' => '0551112222'])->assertSessionHasErrors(['phone' => __('الحساب موقوف.')]);
        $this->assertDatabaseMissing('message_logs', ['kind' => 'login_code']);
        $this->assertGuest();
    }

    public function test_each_number_gets_at_most_five_codes_in_fifteen_minutes(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['via' => 'phone', 'phone' => '0551112222'])->assertRedirect(route('login.verify'));
        }
        $this->post('/login', ['via' => 'phone', 'phone' => '0551112222'])->assertSessionHasErrors('phone');
        $this->assertSame(5, \DB::table('message_logs')->where('kind', 'login_code')->count());
        // بعد ربع الساعة يبقى حد الرقم في الساعة (5 رموز، TAS-3498)، ثم يُسمح بعد مرور الساعة
        $this->travel(16)->minutes();
        $this->post('/login', ['via' => 'phone', 'phone' => '0551112222'])->assertSessionHasErrors(['phone' => __('أُرسلت رموز كثيرة إلى رقمك خلال الساعة الأخيرة — انتظر قليلًا أو اختر طريقة تحقق أخرى.')]);
        $this->travel(45)->minutes();
        $this->post('/login', ['via' => 'phone', 'phone' => '0551112222'])->assertRedirect(route('login.verify'));
    }

    public function test_an_authenticator_app_user_also_types_its_code_after_the_phone_code(): void
    {
        $secret = Totp::secret();
        $this->cashier()->forceFill(['two_factor' => 'totp', 'two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        $this->post('/login', ['via' => 'phone', 'phone' => '0551112222']);
        $this->post(route('login.verify.submit'), ['code' => $this->debugCode($this->get(route('login.verify')))])->assertRedirect(route('login.verify'));
        $this->assertGuest();
        $this->get(route('login.verify'))->assertOk()->assertSee(__('اكتب الرمز المكوّن من 6 أرقام الظاهر في تطبيق المصادقة.'));
        $this->post(route('login.verify.submit'), ['code' => Totp::code($secret)])->assertRedirect();
        $this->assertAuthenticatedAs($this->cashier());
    }

    public function test_an_expired_phone_challenge_returns_to_the_phone_tab(): void
    {
        $this->post('/login', ['via' => 'phone', 'phone' => '0551112222']);
        $this->travel(16)->minutes();
        $this->post(route('login.verify.submit'), ['code' => '123456'])->assertRedirect(route('login'))->assertSessionHasErrors('phone');
    }

    public function test_email_tab_still_needs_the_password(): void
    {
        $this->post('/login', ['via' => 'email', 'email' => 'cashier@sabeel.test'])->assertSessionHasErrors('password');
        $this->post('/login', ['via' => 'email', 'email' => 'cashier@sabeel.test', 'password' => 'Cashier@123'])->assertRedirect();
        $this->assertAuthenticatedAs($this->cashier());
    }

    public function test_platform_admin_login_by_phone_still_needs_the_password(): void
    {
        $this->post('/admin/login', ['via' => 'phone', 'phone' => '0512345678'])->assertSessionHasErrors('password');
    }

    public function test_staff_app_phone_without_password_returns_a_code_challenge_that_opens_the_session(): void
    {
        $tf = $this->postJson('/api/v1/auth/login', ['phone' => '0551112222'] + self::DEVICE)
            ->assertStatus(422)->assertJsonPath('code', 'TWO_FACTOR_REQUIRED')->assertJsonPath('two_factor.method', 'sms')
            ->assertJsonPath('two_factor.passwordless', true)->assertJsonPath('two_factor.destination', '055•••••22')->json('two_factor');
        $this->assertDatabaseCount('api_sessions', 0);
        $this->postJson('/api/v1/auth/two-factor', ['challenge' => $tf['challenge'], 'code' => $tf['debug_code']])
            ->assertOk()->assertJsonStructure(['access_token', 'refresh_token', 'user' => ['id']]);
        $this->assertDatabaseHas('api_sessions', ['user_id' => $this->cashier()->id, 'device_id' => 'd-9', 'platform' => 'android']);

        $this->postJson('/api/v1/auth/login', ['phone' => '0599999999'] + self::DEVICE)
            ->assertStatus(422)->assertJsonValidationErrors(['phone' => __('لا يوجد حساب بهذا الرقم — ادخل بالبريد الإلكتروني.')]);
        // النسخ السابقة من التطبيق: الجوال مع كلمة المرور يعمل كما كان، والبريد يحتاجها
        $this->postJson('/api/v1/auth/login', ['phone' => '0551112222', 'password' => 'Cashier@123'] + self::DEVICE)->assertOk()->assertJsonStructure(['access_token']);
        $this->postJson('/api/v1/auth/login', ['email' => 'cashier@sabeel.test'] + self::DEVICE)->assertStatus(422)->assertJsonValidationErrors('password');
    }
}
