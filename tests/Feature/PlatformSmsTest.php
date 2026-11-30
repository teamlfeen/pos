<?php

namespace Tests\Feature;

use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Support\Sms;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlatformSmsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function admin(): static
    {
        return $this->actingAs(PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail(), 'platform');
    }

    public function test_admin_sets_madar_and_the_key_is_stored_encrypted_and_kept_when_left_empty(): void
    {
        Http::fake(['app.mobile.net.sa/*' => Http::response([], 500)]); // الرصيد يتعذر فلا يظهر
        $this->admin()->get(route('admin.sms.edit'))->assertOk()->assertSee('المدار التقنية')->assertSee('موقوف');

        $this->admin()->put(route('admin.sms.update'), ['driver' => 'madar', 'sender' => 'LFEEN'])->assertSessionHasErrors('key');
        $this->admin()->put(route('admin.sms.update'), ['driver' => 'madar', 'key' => 'secret-key-123', 'sender' => 'LFEEN'])->assertRedirect();
        $saved = PlatformSetting::get('sms');
        $this->assertNotSame('secret-key-123', $saved['key']);
        $this->assertSame('secret-key-123', Sms::settings()['key']);
        $this->assertSame('madar', Sms::driver());
        $this->assertStringNotContainsString('secret-key-123', $this->admin()->get(route('admin.sms.edit'))->assertOk()->assertSee('يعمل')->getContent());

        // الحقل الفارغ يبقي المفتاح المحفوظ، والإيقاف يمسح الإعداد
        $this->admin()->put(route('admin.sms.update'), ['driver' => 'madar', 'sender' => 'SABEEL'])->assertRedirect();
        $this->assertSame(['secret-key-123', 'SABEEL'], [Sms::settings()['key'], Sms::settings()['sender']]);
        $this->admin()->put(route('admin.sms.update'), ['driver' => ''])->assertRedirect();
        $this->assertSame('log', Sms::driver());
    }

    public function test_madar_sends_like_eqamatik_and_reports_balance_and_errors(): void
    {
        PlatformSetting::put('sms', ['driver' => 'madar', 'key' => \Illuminate\Support\Facades\Crypt::encryptString('tok'), 'sender' => 'LFEEN']);
        Http::fake([
            'app.mobile.net.sa/api/v1/send' => Http::sequence()
                ->push(['status' => 'Success', 'data' => ['message' => ['id' => 'm1', 'status' => 'pending']]])
                ->push(['message' => 'اسم المرسل غير مسموح به'], 422),
            'app.mobile.net.sa/api/v1/get-balance' => Http::response(['data' => ['balance' => 723]]),
        ]);

        $this->assertTrue(Sms::send('0551234567', 'رمزك 1234'));
        Http::assertSent(fn (Request $r) => $r->url() === Sms::MADAR_URL && $r->hasHeader('Authorization', 'Bearer tok')
            && $r['number'] === '+966551234567' && $r['senderName'] === 'LFEEN' && $r['sendAtOption'] === 'NOW' && $r['messageBody'] === 'رمزك 1234');
        $this->assertSame(['ok' => false, 'error' => 'اسم المرسل غير مسموح به'], Sms::attempt('0551234567', 'x'));
        $this->assertSame(723.0, Sms::balance());

        $this->admin()->get(route('admin.sms.edit'))->assertOk()->assertSee('723');
    }

    public function test_test_message_and_store_login_appear_once_a_provider_is_set_in_production(): void
    {
        Http::fake(['app.mobile.net.sa/*' => Http::response(['status' => 'Success', 'data' => ['message' => ['id' => 'x']]])]);
        $this->admin()->post(route('admin.sms.test'), ['phone' => '0551234567'])->assertStatus(422);

        PlatformSetting::put('sms', ['driver' => 'madar', 'key' => \Illuminate\Support\Facades\Crypt::encryptString('tok'), 'sender' => 'LFEEN']);
        $this->admin()->post(route('admin.sms.test'), ['phone' => '123'])->assertSessionHasErrors('phone');
        $this->admin()->post(route('admin.sms.test'), ['phone' => '0551234567'])->assertSessionHas('status');
        Http::assertSent(fn (Request $r) => $r['number'] === '+966551234567');

        // على الإنتاج: زر الدخول يظهر في المتجر بعد ضبط المزوّد، والرمز لا يُرجع في الرد
        $register = \App\Models\CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['establishment_id' => $register->branch->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'sms-shop', 'name' => 'متجر الرسائل', 'is_active' => true, 'pickup' => true]);
        $this->app['env'] = 'production';
        $this->get(route('store.products', $store->slug, false))->assertOk()->assertSee('تسجيل الدخول');
        $this->withSession(['_token' => 't'])->withHeader('X-CSRF-TOKEN', 't')
            ->postJson(route('store.login.code', $store->slug, false), ['phone' => '0559990001'])->assertOk()->assertJsonMissingPath('debug_code');
        PlatformSetting::put('sms', null);
        $this->get(route('store.products', $store->slug, false))->assertOk()->assertDontSee('تسجيل الدخول');
    }
}
