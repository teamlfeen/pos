<?php

namespace Tests\Feature;

use App\Models\ApiSession;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\AccountSecurity;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** جلسات API v1 (TAS-3066): أكسس 60 دقيقة، ورفرش يُستبدل والجلسة 90 يومًا من آخر تجديد، وكشف إعادة الاستخدام، والأجهزة المتصلة */
class ApiSessionsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->user = User::where('email', 'employee@sabeel.test')->firstOrFail();
    }

    private function login(string $device = 'phone-1'): array
    {
        return $this->postJson('/api/v1/auth/login', ['email' => 'employee@sabeel.test', 'password' => 'Employee@123', 'device_name' => 'sabeel-staff-android', 'device_id' => $device, 'platform' => 'android'])
            ->assertOk()->assertJsonStructure(['token', 'access_token', 'token_type', 'expires_in', 'expires_at', 'refresh_token', 'refresh_expires_at', 'session_id', 'user' => ['id']])
            ->json();
    }

    /** طلب بتوكن محدد (Sanctum يحفظ المستخدم بين الطلبات داخل الاختبار) */
    private function as(?string $token, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->json($method, $uri, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    private function refresh(string $refresh): TestResponse
    {
        return $this->as(null, 'POST', '/api/v1/auth/refresh', ['refresh_token' => $refresh]);
    }

    public function test_access_token_lasts_sixty_minutes_and_refresh_rotates_both_and_extends_the_session(): void
    {
        $t = $this->login();
        $this->assertSame(3600, $t['expires_in']);
        $this->assertSame($t['token'], $t['access_token']); // التطبيقات القديمة تقرأ token
        $this->as($t['access_token'], 'GET', '/api/v1/me')->assertOk();

        $this->travel(61)->minutes();
        $this->as($t['access_token'], 'GET', '/api/v1/me')->assertUnauthorized();

        $n = $this->refresh($t['refresh_token'])->assertOk()->json();
        $this->assertNotSame($t['refresh_token'], $n['refresh_token']);
        $this->assertTrue(Carbon::parse($n['refresh_expires_at'])->gt(Carbon::parse($t['refresh_expires_at']))); // التجديد يمدّ الجلسة
        $this->assertSame($t['session_id'], $n['session_id']);
        $this->as($n['access_token'], 'GET', '/api/v1/me')->assertOk();
        $this->assertSame(1, $this->user->tokens()->count()); // أكسس واحد ساري للجلسة
    }

    public function test_session_lasts_ninety_days_from_the_last_refresh_and_ends_after_ninety_idle_days(): void
    {
        $t = $this->login();
        $this->assertEqualsWithDelta(90, now()->diffInDays(Carbon::parse($t['refresh_expires_at'])), 0.01);
        // من يعود خلال 90 يومًا يبقى داخلًا، ولو تجاوز مجموع المدة 90 يومًا
        $this->travel(89)->days();
        $t = $this->refresh($t['refresh_token'])->assertOk()->json();
        $this->travel(89)->days();
        $t = $this->refresh($t['refresh_token'])->assertOk()->json();
        $this->travel(91)->days();
        $this->refresh($t['refresh_token'])->assertUnauthorized()->assertJsonPath('code', 'REFRESH_EXPIRED');
        $this->assertSame('expired', ApiSession::first()->revoke_reason);
    }

    public function test_reusing_an_old_refresh_token_revokes_the_whole_session(): void
    {
        $t = $this->login();
        $n = $this->refresh($t['refresh_token'])->assertOk()->json();

        $this->refresh($t['refresh_token'])->assertUnauthorized()->assertJsonPath('code', 'REFRESH_REUSED');
        $this->assertSame('reuse', ApiSession::first()->revoke_reason);
        $this->as($n['access_token'], 'GET', '/api/v1/me')->assertUnauthorized();
        $this->refresh($n['refresh_token'])->assertUnauthorized()->assertJsonPath('code', 'REFRESH_INVALID');
        $this->refresh('rt_unknown')->assertUnauthorized()->assertJsonPath('code', 'REFRESH_INVALID');
    }

    public function test_devices_are_listed_and_ended_one_by_one_or_all_others(): void
    {
        $a = $this->login('phone-1');
        $b = $this->login('phone-2');
        $c = $this->login('tablet');
        $again = $this->login('phone-1'); // الجهاز نفسه يغلق جلسته السابقة
        $this->refresh($a['refresh_token'])->assertUnauthorized();

        $list = $this->as($again['access_token'], 'GET', '/api/v1/auth/sessions')->assertOk()->json('data');
        $this->assertCount(3, $list);
        $this->assertSame([$again['session_id']], collect($list)->where('current', true)->pluck('id')->all());

        $this->as($again['access_token'], 'DELETE', '/api/v1/auth/sessions/'.$b['session_id'])->assertOk();
        $this->refresh($b['refresh_token'])->assertUnauthorized();
        $this->as($b['access_token'], 'GET', '/api/v1/me')->assertUnauthorized();

        $this->as($again['access_token'], 'DELETE', '/api/v1/auth/sessions')->assertOk()->assertJsonPath('count', 1);
        $this->refresh($c['refresh_token'])->assertUnauthorized();
        $this->as($again['access_token'], 'GET', '/api/v1/me')->assertOk();

        // جلسة مستخدم آخر لا تُنهى
        $other = User::where('email', 'cashier@sabeel.test')->firstOrFail();
        $foreign = $this->postJson('/api/v1/auth/login', ['email' => $other->email, 'password' => 'Cashier@123', 'device_name' => 'x'])->json('session_id');
        $this->as($again['access_token'], 'DELETE', '/api/v1/auth/sessions/'.$foreign)->assertNotFound();

        $this->as($again['access_token'], 'POST', '/api/v1/auth/logout')->assertOk();
        $this->refresh($again['refresh_token'])->assertUnauthorized();
        $this->as($again['access_token'], 'GET', '/api/v1/me')->assertUnauthorized();
    }

    public function test_password_change_and_deactivation_end_app_sessions(): void
    {
        $t = $this->login();
        AccountSecurity::changePassword($this->user, 'New@12345', request());
        $this->refresh($t['refresh_token'])->assertUnauthorized();

        $t = $this->postJson('/api/v1/auth/login', ['email' => 'employee@sabeel.test', 'password' => 'New@12345', 'device_name' => 'x'])->assertOk()->json();
        $legacy = $this->user->createToken('old-app')->plainTextToken; // توكن ما قبل الجلسات
        $this->user->update(['is_active' => false]);
        $this->refresh($t['refresh_token'])->assertUnauthorized();
        $this->as($t['access_token'], 'GET', '/api/v1/me')->assertUnauthorized();
        $this->as($legacy, 'GET', '/api/v1/me')->assertUnauthorized();
    }

    public function test_tokens_of_an_inactive_user_are_rejected(): void
    {
        $legacy = $this->user->createToken('old-app')->plainTextToken;
        $this->as($legacy, 'GET', '/api/v1/me')->assertOk();
        $this->user->forceFill(['is_active' => false])->saveQuietly(); // بلا إلغاء الجلسات: Sanctum يرفضه أيضًا
        $this->as($legacy, 'GET', '/api/v1/me')->assertUnauthorized();
    }

    public function test_account_page_lists_app_devices_and_ends_one(): void
    {
        $t = $this->login();
        $session = ApiSession::where('public_id', $t['session_id'])->firstOrFail();
        $this->actingAs($this->user)->get(route('me.account'))->assertOk()
            ->assertSee('data-app-session', false)->assertSee(route('me.account.end-app', $session->public_id), false);

        $this->actingAs($this->user)->post(route('me.account.end-app', $session->public_id))->assertRedirect(route('me.account'));
        $this->assertSame('web', $session->fresh()->revoke_reason);
        $this->refresh($t['refresh_token'])->assertUnauthorized();
        $this->actingAs($this->user)->post(route('me.account.end-app', $session->public_id))->assertNotFound();

        $owner = User::query()->where('role', 'owner')->whereNotNull('establishment_id')->firstOrFail();
        $t = $this->login('phone-9');
        $this->actingAs($owner)->post(route('me.account.end-app', $t['session_id']))->assertNotFound();
    }

    /** بيانات الجهاز على جلسته (TAS-3482): يراها التاجر في حسابه، ونسخة محرك الويب للدعم في سجل المتجر بلوحة المنصة */
    public function test_device_info_is_kept_on_the_app_session_and_flags_an_old_web_engine(): void
    {
        $t = $this->login();
        $this->as($t['access_token'], 'POST', '/api/v1/device-info', [
            'manufacturer' => 'Rewaa', 'brand' => 'Rewaa', 'model' => 'V10 POS', 'android' => '11', 'app_version' => '1.7.3',
            'webview' => '97.0.4692.98', 'webview_package' => 'com.google.android.webview', 'printer_packages' => [],
        ])->assertOk();

        $session = ApiSession::where('public_id', $t['session_id'])->firstOrFail();
        $this->assertSame('97.0.4692.98', $session->device['webview']);
        $this->assertArrayNotHasKey('printer_packages', $session->device);
        $this->assertSame('Rewaa V10 POS · Android 11', $session->deviceLabel());
        $this->assertSame(97, $session->webviewMajor());
        $this->assertTrue($session->webviewOld());

        $this->app['auth']->forgetGuards();
        // التاجر يرى الجهاز فقط، ومحرك الويب للدعم في لوحة المنصة (لا نطلب منه تحديثه)
        $this->actingAs($this->user)->get(route('me.account'))->assertOk()
            ->assertSee('Rewaa V10 POS · Android 11')->assertDontSee('Chrome 97')->assertDontSee('data-webview-old', false);
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $this->user->establishment))->assertOk()
            ->assertSee('Chrome 97')->assertSee('data-webview-old', false);

        // محرك حديث: بلا شارة
        $this->as($t['access_token'], 'POST', '/api/v1/device-info', ['webview' => '131.0.6778.135'])->assertOk();
        $this->assertFalse($session->fresh()->webviewOld());
        $this->assertSame('V10 POS', $session->fresh()->device['model']); // الإرسال الجزئي لا يمسح ما سبق
        $this->as($t['access_token'], 'POST', '/api/v1/device-info', ['webview' => str_repeat('9', 41)])->assertUnprocessable();
    }
}
