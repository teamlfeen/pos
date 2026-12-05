<?php

namespace Tests\Feature;

use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Payments\Billing;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** اشتراكات المنصة (TAS-3067): HyperPay بمفاتيح المنصة مباشرة بلا Apple Pay، ومفتاح تشغيل في لوحة المنصة مطفأ افتراضيًا */
class BillingOnlineSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_off_by_default_falls_back_to_the_transfer_request_and_stops_renewals(): void
    {
        config(['hyperpay.billing_online' => false]);
        $this->assertFalse(Billing::online());
        $this->assertSame([], app(Billing::class)->methods());
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($owner)->get(route('subscription.show'))->assertOk()->assertSee(route('subscription.request'), false)->assertDontSee(route('subscription.pay'), false);
        $this->actingAs($owner)->post(route('subscription.pay'), ['purpose' => 'subscription', 'method' => 'card'])->assertNotFound();
        $this->assertSame(['renewed' => 0, 'failed' => 0], app(Billing::class)->renewDue());
    }

    public function test_the_platform_admin_turns_it_on_without_apple_pay(): void
    {
        config(['hyperpay.billing_online' => false]);
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()->assertSee('data-billing-online="0"', false);
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.billing-online'), ['on' => 1])->assertSessionHas('status');
        $this->assertTrue(Billing::online());
        $methods = app(Billing::class)->methods();
        $this->assertNotSame([], $methods);
        $this->assertNotContains('applepay', $methods);
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertSee('data-billing-online="1"', false);

        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.billing-online'), ['on' => 0]);
        $this->assertFalse(PlatformSetting::get(Billing::SETTING)['on']);
        $this->assertSame([], app(Billing::class)->methods());
    }
}
