<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\Countries;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** رمز الدولة في حقل الجوال بالمتجر، والدول من لوحة المنصة والسعودية وحدها افتراضيًا (TAS-2831) */
class PhoneCountriesTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'cc-shop', 'name' => 'متجر الدول', 'is_active' => true, 'pickup' => true, 'require_login' => true]);
    }

    private function admin(): static
    {
        return $this->actingAs(PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail(), 'platform');
    }

    public function test_saudi_alone_by_default_keeps_the_old_format(): void
    {
        $this->assertSame(['SA'], Countries::enabled());
        foreach (['0551234567', '551234567', '+966551234567', '00966 55 123 4567', '966551234567', '٠٥٥١٢٣٤٥٦٧'] as $raw) {
            $this->assertSame('0551234567', Countries::normalize($raw), $raw);
        }
        $this->assertNull(Countries::normalize('+971501234567'));
        $this->assertNull(Countries::normalize('50123456', 'KW'), 'الدولة غير المفعّلة تُعامل سعودية');
        $this->assertSame('966551234567', Countries::intl('0551234567'));

        $html = $this->get(route('store.login', $this->store->slug, false))->assertOk()->getContent();
        $this->assertStringContainsString('data-phone-prefix', $html);
        $this->assertStringContainsString('🇸🇦', $html);
        $this->assertStringNotContainsString('aria-label="رمز الدولة"', $html);
        $this->postJson(route('store.login.code', $this->store->slug, false), ['phone' => '+971501234567'])->assertStatus(422)
            ->assertJsonPath('errors.phone.0', 'يجب أن يكون رقم الجوال سعوديًا (05xxxxxxxx).');
    }

    public function test_admin_enables_countries_and_customers_sign_in_with_them(): void
    {
        $this->admin()->get(route('admin.sms.edit'))->assertOk()->assertSee('دول أرقام الجوال')->assertSee('الإمارات');
        $this->admin()->put(route('admin.sms.countries'), ['codes' => ['AE', 'KW', 'XX']])->assertSessionHasErrors('codes.2');
        $this->admin()->put(route('admin.sms.countries'), ['codes' => ['AE', 'KW', 'SA']])->assertRedirect();
        $this->assertSame(['AE', 'KW'], PlatformSetting::get('phone_countries')['codes']);
        $this->assertSame(['SA', 'AE', 'KW'], Countries::enabled());
        auth('platform')->logout();

        $this->assertSame('+971501234567', Countries::normalize('050 123 4567', 'AE'));
        $this->assertSame('+971501234567', Countries::normalize('+971 50 123 4567'));
        $this->assertSame('+96550123456', Countries::normalize('50123456', 'KW'));
        $this->assertNull(Countries::normalize('1234', 'KW'));
        $this->assertNull(Countries::normalize('+201012345678'), 'مصر غير مفعّلة');
        $this->assertSame('971501234567', Countries::intl('+971501234567'));

        $html = $this->get(route('store.login', $this->store->slug, false))->assertOk()->getContent();
        $this->assertStringContainsString('aria-label="رمز الدولة"', $html);
        $this->assertStringContainsString('data-dial="971"', $html);
        $this->assertStringNotContainsString('data-dial="20"', $html);

        $res = $this->postJson(route('store.login.code', $this->store->slug, false), ['phone' => '+971501234567'])->assertOk()->assertJsonPath('phone', '+971501234567');
        $this->postJson(route('store.login.verify', $this->store->slug, false), ['phone' => '+971501234567', 'code' => $res->json('debug_code')])->assertOk();
        $this->postJson(route('store.login.name', $this->store->slug, false), ['name' => 'خالد الإماراتي', 'email' => 'khaled@example.com'])->assertOk();
        $this->assertSame('+971501234567', Party::where('establishment_id', $this->store->establishment_id)->where('name', 'خالد الإماراتي')->value('phone'));
        $this->postJson(route('store.login.code', $this->store->slug, false), ['phone' => '+201012345678'])->assertStatus(422)
            ->assertJsonPath('errors.phone.0', 'رقم الجوال غير صحيح للدولة المختارة.');

        // بلا دول: السعودية وحدها
        $this->admin()->put(route('admin.sms.countries'), [])->assertRedirect();
        $this->assertSame(['SA'], Countries::enabled());
    }
}
