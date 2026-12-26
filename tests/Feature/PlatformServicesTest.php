<?php

namespace Tests\Feature;

use App\Models\LfeenPayRefund;
use App\Models\OnlinePayment;
use App\Models\PlatformAdmin;
use App\Models\PlatformService;
use App\Models\PlatformServicePackage;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Notifications\ServiceOrderUpdate;
use App\Payments\LfeenPayments\MockPayments;
use App\Payments\LfeenPayments\Settings;
use App\Platform\ServiceOrders;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** خدمات المنصة (TAS-3147): الطلب ثم الدفع، وطابور فريق المنصة، والرفض مع الاسترداد، والباقات وأسعارها */
class PlatformServicesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        config(['lfeenpay.mode' => 'mock', 'lfeenpay.client_id' => null, 'lfeenpay.client_secret' => null, 'lfeenpay.scope' => null, 'lfeenpay.mock.confirm_seconds' => 3]);
        $merchant = 'mer_'.strtolower(str()->random(16));
        Cache::forever('lfeenpay:mock:m:'.$merchant, ['id' => $merchant, 'client' => config('lfeenpay.mock.client_id'), 'reference' => 'platform', 'status' => 'active',
            'capabilities' => array_fill_keys(['card', 'mada', 'apple_pay'], ['status' => 'active']), 'limits' => ['per_transaction' => 5_000_000], 'documents' => [], 'domains' => [], 'stale' => [], 'iban' => 'SA0380000000608010167519', 'legal_name' => 'Lfeen']);
        Settings::save(null, ['billing_merchant' => $merchant], [], true);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
    }

    private function ads(): PlatformService
    {
        return PlatformService::where('key', 'lfeen_ads')->firstOrFail();
    }

    private function brief(array $over = []): array
    {
        return ['headline' => 'خصم 20% على الحلويات', 'offer' => 'كل أصناف الكيك هذا الأسبوع', 'link' => 'https://example.com/cakes', 'city' => 'جدة'] + $over;
    }

    /** يطلب الخدمة ويدفعها في صفحة لفين المحاكية */
    private function orderAndPay(?PlatformServicePackage $package = null): ServiceOrder
    {
        $package ??= $this->ads()->packages()->first();
        $this->actingAs($this->owner)->post(route('platform-services.store', $this->ads()), ['package' => $package->id, 'brief' => $this->brief()])->assertSessionHasNoErrors();
        $order = ServiceOrder::latest('id')->firstOrFail();
        $this->post(route('subscription.pay'), ['purpose' => 'service', 'service_order' => $order->public_id, 'cycle' => 'once', 'method' => 'card'])->assertSessionHasNoErrors()->assertRedirect();
        $p = OnlinePayment::where('service_order_id', $order->id)->latest('id')->firstOrFail();
        MockPayments::decide($p->gateway_id, 'pay', '4111111111111111');
        MockPayments::decide($p->gateway_id, 'verify', null, MockPayments::get($p->gateway_id)['verify']['otp']);
        $this->travel(5)->seconds();
        $this->get(route('subscription.result', $p))->assertOk();

        return $order->fresh();
    }

    public function test_owner_orders_a_package_then_pays_and_the_order_reaches_the_platform_queue(): void
    {
        $ads = $this->ads();
        $week = $ads->packages()->first();
        $this->actingAs($this->owner)->get(route('platform-services.index'))->assertOk()
            ->assertSee('data-services', false)->assertSee('إعلانات لفين')->assertSee('ترويج المتجر')->assertSee('5,000 ظهور')->assertSee('لم تطلب خدمة بعد');

        // نموذج الطلب: الباقة من الخدمة نفسها، والعنوان والمحتوى إجباريان، والرابط صحيح
        $other = PlatformService::where('key', 'store_promotion')->firstOrFail()->packages()->first();
        $this->post(route('platform-services.store', $ads), ['package' => $other->id, 'brief' => $this->brief()])->assertSessionHasErrors('package');
        $this->post(route('platform-services.store', $ads), ['package' => $week->id, 'brief' => ['link' => 'not a link']])->assertSessionHasErrors(['brief.headline', 'brief.offer', 'brief.link']);
        $this->assertSame(0, ServiceOrder::count());

        $order = $this->orderAndPay($week);
        $this->assertSame(['new', '199.00', 7, 'أسبوع'], [$order->status, (string) $order->price, $order->quantity, $order->package_name]);
        $this->assertNotNull($order->paid_at);
        $p = OnlinePayment::where('service_order_id', $order->id)->sole();
        $this->assertSame(['service', 'paid', '199.00'], [$p->purpose, $p->status, (string) $p->amount]);

        // صفحة الطلب وفاتورته وسجل الطلبات
        $this->get(route('platform-services.show', $order))->assertOk()->assertSee('data-steps', false)->assertDontSee('data-pay', false)->assertSee('خصم 20% على الحلويات');
        $this->get(route('subscription.invoice', $p))->assertOk()->assertSee('إعلانات لفين — أسبوع');
        $this->get(route('platform-services.index'))->assertSee('data-orders', false)->assertSee('جديد');

        // يظهر في طابور المنصة وعداد القائمة
        $this->actingAs($this->admin(), 'platform')->get(route('admin.services.index'))->assertOk()
            ->assertSee('data-order="'.$order->public_id.'"', false)->assertSee('كل أصناف الكيك هذا الأسبوع');
        $this->assertSame(1, \App\Platform\AdminNav::counts()['services'] ?? null);
    }

    public function test_unpaid_orders_can_be_cancelled_and_only_the_owner_orders(): void
    {
        $week = $this->ads()->packages()->first();
        $this->actingAs($this->owner)->post(route('platform-services.store', $this->ads()), ['package' => $week->id, 'brief' => $this->brief()])->assertRedirect();
        $order = ServiceOrder::sole();
        $this->assertSame('awaiting_payment', $order->status);
        $this->get(route('platform-services.show', $order))->assertOk()->assertSee('data-pay', false);
        // لا يظهر في طابور المنصة قبل الدفع
        $this->actingAs($this->admin(), 'platform')->get(route('admin.services.index', ['status' => 'all']))->assertDontSee('data-order="'.$order->public_id.'"', false);

        $this->actingAs($this->owner)->delete(route('platform-services.cancel', $order))->assertRedirect(route('platform-services.index'));
        $this->assertSame('cancelled', $order->fresh()->status);
        // الطلب الملغى لا يُدفع
        $this->post(route('subscription.pay'), ['purpose' => 'service', 'service_order' => $order->public_id, 'cycle' => 'once', 'method' => 'card'])->assertSessionHas('error');

        $cashier = User::where('establishment_id', $this->owner->establishment_id)->where('role', '!=', 'owner')->firstOrFail();
        $this->actingAs($cashier)->post(route('platform-services.store', $this->ads()), ['package' => $week->id, 'brief' => $this->brief()])->assertForbidden();
        // طلب منشأة أخرى لا يُفتح
        $foreign = User::where('email', 'trial@lfeen.test')->firstOrFail();
        $this->actingAs($foreign)->get(route('platform-services.show', $order))->assertNotFound();
    }

    public function test_platform_runs_the_order_to_done_and_the_owner_is_notified(): void
    {
        $order = $this->orderAndPay();
        $admin = $this->admin();

        $this->actingAs($admin, 'platform')->put(route('admin.services.update', $order), ['status' => 'in_progress', 'admin_note' => 'التصميم مع سارة'])->assertSessionHas('status');
        $this->assertSame('in_progress', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->started_at);
        $this->put(route('admin.services.update', $order), ['status' => 'done', 'result_note' => 'نُشر الإعلان: https://lfeen.com/ads/1'])->assertSessionHas('status');
        $order->refresh();
        $this->assertSame(['done', $admin->id], [$order->status, $order->platform_admin_id]);
        $this->assertNotNull($order->finished_at);
        Notification::assertSentTo($this->owner, ServiceOrderUpdate::class, fn ($n) => $n->order->status === 'done' && str_contains($n->body(), 'نُشر الإعلان'));
        Notification::assertSentToTimes($this->owner, ServiceOrderUpdate::class, 2);

        // الطلب المنفّذ مغلق
        $this->put(route('admin.services.update', $order), ['status' => 'rejected', 'result_note' => 'x'])->assertSessionHas('error');
        $this->actingAs($this->owner)->get(route('platform-services.show', $order))->assertSee('رد فريق المنصة')->assertSee('https://lfeen.com/ads/1');
    }

    public function test_rejecting_a_paid_order_refunds_it_through_lfeen(): void
    {
        $order = $this->orderAndPay();
        $p = OnlinePayment::where('service_order_id', $order->id)->sole();

        $this->actingAs($this->admin(), 'platform')->put(route('admin.services.update', $order), ['status' => 'rejected'])->assertSessionHas('error');
        $this->put(route('admin.services.update', $order), ['status' => 'rejected', 'result_note' => 'المحتوى يخالف سياسة الإعلانات'])->assertSessionHas('status');
        $order->refresh();
        $this->assertSame('rejected', $order->status);
        $this->assertContains($order->refund_status, ['refunded', 'pending']);
        $this->assertSame((int) round((float) $p->amount * 100), MockPayments::get($p->gateway_id)['amount_refunded'] ?? null);
        Notification::assertSentTo($this->owner, ServiceOrderUpdate::class, fn ($n) => $n->order->status === 'rejected' && str_contains($n->body(), 'المحتوى يخالف'));
        $this->actingAs($this->owner)->get(route('platform-services.show', $order))->assertSee('سبب الرفض');
    }

    public function test_a_second_decision_on_a_stale_copy_does_not_refund_twice(): void
    {
        // BUG-4289: قراران متزامنان (نقرتان أو مديران) يقرأ كل منهما الطلب «جديدًا» قبل أن يُحفظ الأول
        $order = $this->orderAndPay();
        $stale = ServiceOrder::find($order->id);
        $p = OnlinePayment::where('service_order_id', $order->id)->sole();
        $admin = $this->admin();

        $this->assertNull(ServiceOrders::decide($order, 'rejected', 'مكرر', null, null, $admin));
        $this->assertSame('هذا الطلب مغلق.', ServiceOrders::decide($stale, 'rejected', 'مكرر', null, null, $admin));
        $this->assertSame('هذا الطلب مغلق.', ServiceOrders::decide($stale, 'done', 'نُشر', null, null, $admin));

        $this->assertSame('rejected', $order->fresh()->status);
        $this->assertSame(1, LfeenPayRefund::where('online_payment_id', $p->id)->count());
        $this->assertSame((int) round((float) $p->amount * 100), MockPayments::get($p->gateway_id)['amount_refunded'] ?? null);
        Notification::assertSentToTimes($this->owner, ServiceOrderUpdate::class, 1);
    }

    public function test_a_payment_outside_lfeen_is_refunded_manually_with_a_reference(): void
    {
        $order = $this->orderAndPay();
        OnlinePayment::where('service_order_id', $order->id)->update(['gateway' => null, 'gateway_id' => null]);

        $this->actingAs($this->admin(), 'platform')->put(route('admin.services.update', $order), ['status' => 'rejected', 'result_note' => 'لا يوجد مخزون للعرض'])->assertSessionHas('status');
        $this->assertSame(['rejected', 'manual'], [$order->fresh()->status, $order->fresh()->refund_status]);
        $this->get(route('admin.services.index', ['status' => 'refund']))->assertSee('data-order="'.$order->public_id.'"', false);

        $this->put(route('admin.services.update', $order), ['status' => 'rejected', 'refund_reference' => 'TRX-889'])->assertSessionHas('status');
        $order->refresh();
        $this->assertSame(['refunded', 'TRX-889', '199.00'], [$order->refund_status, $order->refund_reference, (string) $order->refunded_amount]);
        $this->assertSame(0.0, \App\Platform\ServiceOrders::summary()['revenue']);

        // TAS-3147: الدفعة مستردة، وفاتورتها «مستردة» ومعها إشعار دائن يشير إليها
        $p = OnlinePayment::where('service_order_id', $order->id)->sole();
        $this->assertSame('199.00', (string) $p->refunded_amount);
        $this->assertNotNull($p->refunded_at);
        $this->get(route('admin.payments.invoice', $p))->assertOk()->assertSee('data-refunded', false)->assertSee('مستردة')
            ->assertSee('data-credit-note', false)->assertSee('CN-'.$p->merchant_reference)->assertSee('مقابل الفاتورة '.$p->merchant_reference)->assertSee('−199.00');
    }

    public function test_platform_edits_services_and_package_prices_without_touching_past_orders(): void
    {
        $order = $this->orderAndPay();
        $ads = $this->ads()->load('packages');
        [$week, $two, $month] = $ads->packages->all();
        $promo = PlatformService::where('key', 'store_promotion')->firstOrFail()->load('packages');
        $pk = fn ($p) => ['id' => $p->id, 'name' => $p->name, 'name_en' => $p->name_en, 'quantity' => $p->quantity, 'price' => (float) $p->price, 'is_active' => 1];

        $this->actingAs($this->admin(), 'platform')->get(route('admin.services.index'))->assertSee('data-catalog', false);
        $this->put(route('admin.services.catalog'), ['services' => [
            $ads->id => ['name' => 'إعلانات لفين', 'name_en' => 'Lfeen Ads', 'measure' => 'days', 'is_active' => 1, 'packages' => [
                ['name' => 'أسبوع', 'quantity' => 7, 'price' => 249, 'id' => $week->id, 'is_active' => 1],
                ['id' => $two->id, 'name' => $two->name, 'quantity' => 14, 'price' => ''],
                $pk($month),
                ['name' => 'ثلاثة أشهر', 'name_en' => 'Three months', 'quantity' => 90, 'price' => 1499, 'is_active' => 1],
            ]],
            $promo->id => ['name' => 'ترويج المتجر', 'measure' => 'views', 'is_active' => 0, 'packages' => $promo->packages->map($pk)->all()],
        ]])->assertSessionHas('status');

        $this->assertSame('249.00', (string) $week->fresh()->price);
        $this->assertNull(PlatformServicePackage::find($two->id), 'الباقة التي لم تُطلب تُحذف');
        $this->assertSame(1499.0, (float) PlatformServicePackage::where('name', 'ثلاثة أشهر')->value('price'));
        $this->assertSame('199.00', (string) $order->fresh()->price, 'الطلب السابق بسعره');

        // الباقة المطلوبة سابقًا تُوقف ولا تُحذف
        $this->put(route('admin.services.catalog'), ['services' => [$ads->id => ['name' => 'إعلانات لفين', 'measure' => 'days', 'is_active' => 1, 'packages' => [['id' => $week->id, 'name' => 'أسبوع', 'price' => '']]]]]);
        $this->assertFalse($week->fresh()->is_active);

        // الخدمة الموقوفة لا تظهر ولا تُطلب
        $this->actingAs($this->owner)->get(route('platform-services.index'))->assertDontSee('data-service="store_promotion"', false)->assertSee('data-service="lfeen_ads"', false);
        $this->post(route('platform-services.store', $promo), ['package' => $promo->packages->first()->id, 'brief' => $this->brief()])->assertNotFound();
    }

    public function test_money_stats_keep_thousands_when_given_a_formatted_value(): void
    {
        // كان «1,047.00» يظهر 1.00 في بطاقات الأرقام
        $this->blade('<x-stat label="الإيراد" :value="$v" :money="true" />', ['v' => '1,047.00'])->assertSee('1,047.00');
        $this->blade('<x-stat label="الإيراد" :value="$v" :money="true" />', ['v' => 1047])->assertSee('1,047.00');
    }

    public function test_cancel_on_a_stale_copy_keeps_an_order_paid_meanwhile(): void
    {
        $week = $this->ads()->packages()->first();
        $this->actingAs($this->owner)->post(route('platform-services.store', $this->ads()), ['package' => $week->id, 'brief' => $this->brief()])->assertRedirect();
        $stale = ServiceOrder::sole();
        // الدفع تأكد بعد أن قرأ التاجر الطلب «بانتظار الدفع» وقبل أن يُلغيه (BUG-4339)
        ServiceOrder::whereKey($stale->id)->update(['status' => 'new', 'paid_at' => now()]);
        $this->assertFalse(\App\Platform\ServiceOrders::cancel($stale));
        $this->assertSame('new', $stale->status);
        $this->assertSame('new', ServiceOrder::find($stale->id)->status);
    }
}
