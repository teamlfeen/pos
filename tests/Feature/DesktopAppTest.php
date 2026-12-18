<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DesktopDevice;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Platform\DesktopLicenses;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** تطبيق سطح المكتب (TAS-3110): الترخيص لكل جهاز، والإبطال عند إلغاء الاشتراك، والتحميل للمشترك فقط */
class DesktopAppTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private string $dir;

    private const UID = 'a1b2c3d4-e5f6-7890-abcd-ef0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'trial@sabeel.test')->firstOrFail();
        $this->dir = sys_get_temp_dir().'/desktop-test-'.getmypid();
        @mkdir($this->dir);
        file_put_contents($this->dir.'/LFEEN-POS-Setup.exe', 'MZ-installer');
        config(['desktop.dir' => $this->dir]);
    }

    protected function tearDown(): void
    {
        @unlink($this->dir.'/LFEEN-POS-Setup.exe');
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** يربط جهازًا من صفحة الربط كما تفعل النسخة المثبتة، ويعيد رمزه */
    private function link(string $uid = self::UID): string
    {
        $q = ['device' => $uid, 'name' => 'صندوق 1', 'platform' => 'win32', 'version' => '1.0.0'];
        $this->actingAs($this->owner)->get(route('desktop-link', $q))->assertOk()->assertSee('data-desktop-activate', false);
        $res = $this->post(route('desktop-link.activate'), $q)->assertOk()->assertSee('data-desktop-link="done"', false);
        $this->assertSame(1, preg_match('/["\']([A-Za-z0-9]{48})["\']/', $res->getContent(), $m));

        return $m[1];
    }

    private function check(string $token, string $uid = self::UID): TestResponse
    {
        return $this->withToken($token)->postJson('/api/v1/desktop/check', ['device' => $uid, 'version' => '1.0.1']);
    }

    public function test_device_links_from_the_store_session_and_its_license_checks_active(): void
    {
        $token = $this->link();
        $device = DesktopDevice::sole();
        $this->assertSame(DesktopLicenses::hash($token), $device->token_hash);
        $this->assertSame(['win32', 'صندوق 1', $this->owner->id], [$device->platform, $device->name, $device->user_id]);

        $this->check($token)->assertOk()->assertJson(['status' => 'active', 'check_minutes' => 30, 'offline_hours' => 72, 'latest' => config('desktop.version')]);
        $this->assertSame('1.0.1', $device->fresh()->app_version);
        // رمز غير معروف، أو رمز جهاز آخر
        $this->check(str_repeat('x', 48))->assertStatus(410)->assertJson(['status' => 'revoked']);
        $this->check($token, 'ffffffff-0000-1111-2222-333333333333')->assertStatus(410);
        $this->flushHeaders()->postJson('/api/v1/desktop/check')->assertStatus(410);
    }

    public function test_relinking_the_same_device_replaces_its_old_token(): void
    {
        $old = $this->link();
        $new = $this->link();
        $this->check($old)->assertStatus(410)->assertJson(['reason' => 'replaced']);
        $this->check($new)->assertOk();
        $this->assertSame(1, DesktopDevice::active()->count());
    }

    public function test_cancelling_the_subscription_revokes_every_device_first_and_blocks_download(): void
    {
        $token = $this->link();
        $this->link('b1b2c3d4-e5f6-7890-abcd-ef0123456789');
        $url = URL::temporarySignedRoute('desktop.download', now()->addMinutes(10), ['platform' => 'win32']);
        $this->get($url)->assertOk()->assertDownload('LFEEN-POS-Setup.exe');

        // متجر بلا دفعات: الإلغاء فوري
        $this->post(route('subscription.cancel'), ['reason' => 'نغلق المحل', 'confirm' => '1'])->assertRedirect();
        $this->assertSame('cancelled', $this->owner->establishment->subscription->fresh()->status);
        $this->assertSame(0, DesktopDevice::active()->count());
        $this->assertSame(['subscription_cancelled'], DesktopDevice::pluck('revoked_reason')->unique()->values()->all());

        $this->check($token)->assertStatus(410)->assertJson(['status' => 'revoked', 'reason' => 'subscription_cancelled']);
        // الرابط المحفوظ لا يُحمِّل، ولا يُربط جهاز جديد
        $this->get($url)->assertRedirect(route('subscription.show'));
        $this->post(route('desktop-link.activate'), ['device' => self::UID, 'platform' => 'win32'])->assertRedirect(route('subscription.show'));
        $this->assertSame(0, DesktopDevice::active()->count());
    }

    public function test_expired_or_suspended_store_locks_the_app_without_revoking_and_renewal_unlocks(): void
    {
        $token = $this->link();
        $sub = $this->owner->establishment->subscription;
        $sub->update(['pay_by' => now()->subMinute()]);
        $this->check($token)->assertStatus(402)->assertJson(['status' => 'locked', 'state' => 'expired']);
        $sub->update(['status' => 'suspended', 'suspend_reason' => 'x']);
        $this->check($token)->assertStatus(402)->assertJson(['state' => 'suspended']);
        $this->assertSame(1, DesktopDevice::active()->count());

        $sub->update(['status' => 'active', 'ends_at' => now()->addMonth()]);
        $this->check($token)->assertOk()->assertJson(['status' => 'active']);
    }

    public function test_cancellation_at_the_end_of_the_paid_period_revokes_on_the_next_check(): void
    {
        $token = $this->link();
        $this->owner->establishment->subscription->update(['status' => 'active', 'ends_at' => now()->subDay(), 'cancel_requested_at' => now()->subWeek(), 'cancel_refund' => false]);
        $this->check($token)->assertStatus(410)->assertJson(['reason' => 'subscription_cancelled']);
        $this->assertNotNull(DesktopDevice::sole()->revoked_at);
    }

    public function test_download_needs_a_valid_signature_and_the_settings_page_lists_devices(): void
    {
        $this->link();
        $this->get(route('desktop.download', ['platform' => 'win32']))->assertForbidden();
        $this->get(URL::temporarySignedRoute('desktop.download', now()->subMinute(), ['platform' => 'win32']))->assertForbidden();
        $this->get(URL::temporarySignedRoute('desktop.download', now()->addMinutes(5), ['platform' => 'darwin']))->assertNotFound();

        $this->get(route('desktop.index'))->assertOk()->assertSee('صندوق 1')->assertSee('data-desktop-download="win32"', false)->assertDontSee('data-desktop-download="darwin"', false);
        $this->get(route('settings.home'))->assertOk()->assertSee(route('desktop.index'));
        auth()->logout();
        $this->get(route('desktop.index'))->assertRedirect('/login');
    }

    public function test_merchant_revokes_one_device_only_in_its_own_store(): void
    {
        $token = $this->link();
        $device = DesktopDevice::sole();
        $other = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($other)->delete(route('desktop.revoke', $device))->assertNotFound();
        $this->assertNull($device->fresh()->revoked_at);

        $this->actingAs($this->owner)->delete(route('desktop.revoke', $device))->assertRedirect();
        $this->assertSame('merchant', $device->fresh()->revoked_reason);
        $this->check($token)->assertStatus(410)->assertJson(['reason' => 'merchant']);
    }

    public function test_platform_admin_sees_and_revokes_store_devices(): void
    {
        $token = $this->link();
        $this->link('b1b2c3d4-e5f6-7890-abcd-ef0123456789');
        $store = $this->owner->establishment;
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $store))->assertOk()->assertSee('id="desktop-devices"', false)->assertSee('صندوق 1');

        $this->delete(route('admin.stores.desktop.revoke', [$store, DesktopDevice::orderBy('id')->first()]))->assertRedirect();
        $this->check($token)->assertStatus(410)->assertJson(['reason' => 'platform']);
        $this->delete(route('admin.stores.desktop.revoke-all', $store))->assertRedirect();
        $this->assertSame(0, DesktopDevice::active()->count());
    }

    private const WIN = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0 Safari/537.36';

    private const MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15';

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    public function test_the_system_is_detected_from_the_browser(): void
    {
        $this->assertSame('win32', DesktopLicenses::platformFor(self::WIN));
        $this->assertSame('darwin', DesktopLicenses::platformFor(self::MAC));
        $this->assertNull(DesktopLicenses::platformFor(self::IPHONE));
        $this->assertNull(DesktopLicenses::platformFor('Mozilla/5.0 (Linux; Android 14; SM-T970) AppleWebKit/537.36 Chrome/141.0 Safari/537.36'));
        $this->assertNull(DesktopLicenses::platformFor('Mozilla/5.0 (X11; Linux x86_64) Chrome/141.0'));
        $this->assertNull(DesktopLicenses::platformFor(null));
    }

    public function test_any_cashier_downloads_the_app_for_their_system_from_the_pos_and_the_menu(): void
    {
        $cashier = User::where('email', 'cashier@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->get()->first(fn ($r) => $cashier->canUseRegister($r) && $r->branch->establishment_id === $cashier->establishment_id);
        $this->assertNotNull($register);
        $this->actingAs($cashier);
        // الكاشير لا يرى إعدادات سطح المكتب، لكنه يحمّل التطبيق
        $this->get(route('desktop.index'))->assertForbidden();
        $this->withHeader('User-Agent', self::WIN)->get(route('pos', ['register' => $register->id]))->assertOk()
            ->assertSee('data-desktop-get="win32"', false)->assertSee(route('desktop-app.download', ['platform' => 'win32']))->assertSee(route('desktop-app'));
        // ماك بلا ملف مرفوع، والجوال: لا زر في نقطة البيع
        $this->withHeader('User-Agent', self::MAC)->get(route('pos', ['register' => $register->id]))->assertOk()->assertDontSee('data-desktop-get', false);
        $this->withHeader('User-Agent', self::IPHONE)->get(route('pos', ['register' => $register->id]))->assertOk()->assertDontSee('data-desktop-get', false)
            ->assertDontSee('href="'.route('desktop-app').'"', false); // ولا رابط في القائمة على الجوال

        // صفحة التحميل: نظام الجهاز أولًا
        $page = $this->withHeader('User-Agent', self::WIN)->get(route('desktop-app'))->assertOk()
            ->assertSee('data-desktop-mine', false)->assertSee('data-desktop-download="win32"', false)->assertDontSee('data-desktop-download="darwin"', false);
        $this->assertLessThan(strpos($page->getContent(), 'data-desktop-platform="darwin"'), strpos($page->getContent(), 'data-desktop-platform="win32"'));
        $this->withHeader('User-Agent', self::IPHONE)->get(route('desktop-app'))->assertOk()->assertDontSee('data-desktop-mine', false);

        // التحميل: بلا نظام يُكتشف من المتصفح، ونظام بلا ملف أو جوال يذهب إلى الصفحة
        $this->withHeader('User-Agent', self::WIN)->get(route('desktop-app.download'))->assertOk()->assertDownload('LFEEN-POS-Setup.exe');
        $this->withHeader('User-Agent', self::MAC)->get(route('desktop-app.download', ['platform' => 'win32']))->assertOk()->assertDownload('LFEEN-POS-Setup.exe');
        $this->withHeader('User-Agent', self::MAC)->get(route('desktop-app.download'))->assertRedirect(route('desktop-app'));
        $this->withHeader('User-Agent', self::IPHONE)->get(route('desktop-app.download'))->assertRedirect(route('desktop-app'));
        auth()->logout();
        $this->get(route('desktop-app.download', ['platform' => 'win32']))->assertRedirect('/login');
    }

    public function test_the_installed_app_links_itself_and_downloads_updates_with_its_token(): void
    {
        // صفحة الربط ترسل نموذجها وحدها داخل التطبيق
        $this->actingAs($this->owner)->get(route('desktop-link', ['device' => self::UID, 'platform' => 'win32']))->assertOk()
            ->assertSee('data-desktop-auto', false)->assertSee('form.submit()', false);
        $token = $this->link();
        auth()->logout();

        $this->withToken($token)->get('/api/v1/desktop/update/win32')->assertOk()->assertDownload('LFEEN-POS-Setup.exe')
            ->assertHeader('X-Desktop-Version', config('desktop.version'))->assertHeaderMissing('X-Desktop-Signature');
        $this->withToken($token)->get('/api/v1/desktop/update/darwin')->assertNotFound();
        $this->withToken(str_repeat('x', 48))->get('/api/v1/desktop/update/win32')->assertForbidden();
        $this->flushHeaders()->get('/api/v1/desktop/update/win32')->assertForbidden();
        // جهاز مُبطل لا يحدَّث
        DesktopLicenses::revoke(DesktopDevice::sole(), 'merchant', 'x');
        $this->withToken($token)->get('/api/v1/desktop/update/win32')->assertForbidden();
    }

    public function test_the_update_carries_the_installer_signature_for_the_tauri_app(): void
    {
        $this->actingAs($this->owner);
        $token = $this->link();
        auth()->logout();
        // توقيع المثبّت يُرسل معه لنسخة Tauri، والملف غير الصالح لا يُرسل
        $sig = base64_encode(str_repeat('s', 64));
        file_put_contents($this->dir.'/LFEEN-POS-Setup.exe.sig', $sig."\n");
        $this->withToken($token)->get('/api/v1/desktop/update/win32')->assertOk()->assertHeader('X-Desktop-Signature', $sig);
        file_put_contents($this->dir.'/LFEEN-POS-Setup.exe.sig', 'not-a-signature');
        $this->withToken($token)->get('/api/v1/desktop/update/win32')->assertOk()->assertHeaderMissing('X-Desktop-Signature');
        @unlink($this->dir.'/LFEEN-POS-Setup.exe.sig');
    }
}
