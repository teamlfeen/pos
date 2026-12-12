<?php

namespace Tests\Feature;

use App\Models\OnlinePayment;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Payments\Billing;
use App\Payments\BnplSimulator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** تابي وتمارا في الدفع للمنصة (TAS-3178): بمفاتيح حساب المنصة (المحاكي في الاختبار)، بحدود لكل مزود، والاعتماد والاسترداد */
class BillingBnplTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.billing_online' => true]);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->owner->update(['phone' => '0501234567']);
        $this->plan = Plan::where('is_active', true)->get()->first(fn (Plan $p) => $p->price($p->cycles()[0]) > 0);
    }

    private function pay(string $method, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->post(route('subscription.pay'), $data + ['purpose' => 'subscription', 'plan_id' => $this->plan->id, 'cycle' => $this->plan->cycles()[0], 'method' => $method, 'save_card' => '1']);
    }

    /** يعتمد الدفعة في المحاكي ويعيد رابط الرجوع إلى المنصة */
    private function approve(OnlinePayment $p, bool $ok = true): string
    {
        return BnplSimulator::decide($p->gateway_id, $ok);
    }

    public function test_both_providers_appear_in_the_pay_dialog_under_pay_later(): void
    {
        $methods = app(Billing::class)->methods();
        $this->assertContains('tabby', $methods);
        $this->assertContains('tamara', $methods);
        $this->actingAs($this->owner)->get(route('subscription.show'))->assertOk()
            ->assertSee('data-pay-group="later"', false)->assertSee('data-method="tabby"', false)->assertSee('data-method="tamara"', false);

        // مطفأ الدفع الإلكتروني للمنصة يطفئها أيضًا
        config(['hyperpay.billing_online' => false]);
        $this->assertSame([], app(Billing::class)->methods());
    }

    public function test_tamara_pays_the_subscription_once_without_saving_a_card(): void
    {
        $res = $this->pay('tamara');
        $p = OnlinePayment::sole();
        $this->assertSame(['tamara', 'platform', false], [$p->provider, $p->mode, (bool) $p->save_card]);
        $res->assertRedirect($p->redirect_url);

        $back = $this->approve($p);
        $this->assertStringStartsWith(route('subscription.back', [$p, 'success']), $back);
        $this->actingAs($this->owner)->get($back)->assertRedirect(route('subscription.result', $p));
        $p->refresh();
        $this->assertSame('paid', $p->status);
        $this->assertNotNull($p->subscription_payment_id);
        $this->assertSame('tamara', SubscriptionPayment::findOrFail($p->subscription_payment_id)->method);
        $this->assertFalse((bool) $this->owner->establishment->subscription->fresh()->auto_renew, 'لا تجديد تلقائي بالتقسيط');

        // الرجوع مرة ثانية والإشعار لا يكرران التمديد
        $this->actingAs($this->owner)->get($back);
        $this->post(route('payments.bnpl.notify', 'tamara'), ['order_id' => $p->gateway_id, 'event_type' => 'order_approved'])->assertOk();
        $this->assertSame(1, SubscriptionPayment::where('online_payment_id', $p->id)->count());
        $this->actingAs($this->owner)->get(route('subscription.result', $p))->assertOk()->assertSee(__('تم الدفع بنجاح'))->assertSee('تمارا');
    }

    public function test_the_webhook_completes_a_tabby_addon_when_the_owner_closes_the_page(): void
    {
        $this->actingAs($this->owner)->post(route('subscription.pay'), ['purpose' => 'credits', 'pack' => '0', 'cycle' => 'once', 'method' => 'tabby'])->assertSessionHasNoErrors()->assertRedirect();
        $p = OnlinePayment::sole();
        $this->assertSame('tabby', $p->provider);
        $this->approve($p);

        $this->post(route('payments.bnpl.notify', 'tabby'), ['id' => $p->gateway_id, 'status' => 'authorized'])->assertOk();
        $this->assertSame('paid', $p->fresh()->status);
    }

    public function test_cancel_and_decline_leave_nothing_paid(): void
    {
        $this->pay('tabby');
        $p = OnlinePayment::sole();
        $this->actingAs($this->owner)->get(route('subscription.back', [$p, 'cancel']))->assertRedirect(route('subscription.result', $p));
        $this->assertSame('failed', $p->fresh()->status);
        $this->actingAs($this->owner)->get(route('subscription.result', $p))->assertSee(__('ألغيت الدفع في صفحة :provider.', ['provider' => 'تابي']));

        $this->pay('tamara');
        $q = OnlinePayment::latest('id')->first();
        $this->actingAs($this->owner)->get($this->approve($q, false));
        $this->assertSame('failed', $q->fresh()->status);
        $this->assertNull($q->fresh()->subscription_payment_id);
    }

    public function test_platform_limits_and_a_missing_phone_are_refused_with_a_clear_message(): void
    {
        $amount = (float) $this->plan->price($this->plan->cycles()[0]);
        PlatformSetting::put(Billing::SETTING, ['on' => true, 'bnpl' => ['tabby' => ['on' => true, 'min' => $amount + 100, 'max' => null], 'tamara' => ['on' => false]]]);
        $this->assertNotContains('tamara', app(Billing::class)->methods());
        $this->pay('tabby')->assertSessionHas('error', fn ($m) => str_contains($m, 'أقل مبلغ للدفع بـتابي'));
        $this->pay('tamara')->assertSessionHasErrors('method');
        $this->assertSame(0, OnlinePayment::count());

        PlatformSetting::put(Billing::SETTING, ['on' => true]);
        $this->owner->update(['phone' => null]);
        $this->owner->establishment->update(['phone' => null]);
        $this->pay('tabby')->assertSessionHas('error', fn ($m) => str_contains($m, 'رقم جوالك'));
    }

    public function test_the_platform_admin_sets_limits_and_refunds_part_of_a_payment(): void
    {
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()->assertSee('data-billing-bnpl', false);
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.billing-bnpl'), ['tabby' => ['on' => 1, 'min' => 500, 'max' => 100], 'tamara' => ['on' => 1]])->assertSessionHasErrors('tabby.max');
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.billing-bnpl'), ['tabby' => ['on' => 0, 'min' => '', 'max' => ''], 'tamara' => ['on' => 1, 'min' => 1, 'max' => 9000]])->assertSessionHas('status');
        $this->assertSame(['on' => true, 'min' => 1.0, 'max' => 9000.0], Billing::bnplSetting('tamara'));
        $this->assertFalse(Billing::bnplSetting('tabby')['on']);
        $this->assertTrue(Billing::online(), 'حفظ التقسيط لا يغيّر مفتاح الدفع');

        $this->pay('tamara');
        $p = OnlinePayment::sole();
        $this->actingAs($this->owner)->get($this->approve($p));
        $this->assertSame('paid', $p->fresh()->status);

        $this->actingAs($admin, 'platform')->get(route('admin.payments.index'))->assertOk()->assertSee('data-refund="'.$p->id.'"', false);
        $this->actingAs($admin, 'platform')->post(route('admin.payments.refund', $p), ['amount' => (float) $p->amount + 1, 'reason' => 'x'])->assertSessionHasErrors('amount');
        $this->actingAs($admin, 'platform')->post(route('admin.payments.refund', $p), ['amount' => 10, 'reason' => 'طلب التاجر'])->assertSessionHas('status');
        $this->assertEquals(10.0, (float) $p->fresh()->refunded_amount);

        // مسؤول بصلاحية العرض فقط لا يرى الزر ولا يسترد
        $role = \App\Models\PlatformRole::create(['name' => 'مراجع المدفوعات', 'permissions' => ['billing' => 'view']]);
        $viewer = PlatformAdmin::create(['name' => 'مراجع', 'email' => 'viewer@sabeel.test', 'password' => 'Secret#12345', 'role_id' => $role->id]);
        $this->actingAs($viewer, 'platform')->get(route('admin.payments.index'))->assertOk()->assertDontSee('data-refund=', false);
        $this->actingAs($viewer, 'platform')->post(route('admin.payments.refund', $p), ['amount' => 1, 'reason' => 'x'])->assertForbidden();
    }
}
