<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\OnlinePayment;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Platform\ExtraCharges;
use App\Platform\ServicePricing;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * التسعير حسب الخدمة (TAS-3498): سعر الخدمات بالفروع وخصم الجمع والفروع، والزيادة على المشمول، والدفع والتجديد،
 * وبنود الفاتورة القادمة بنسبة المدة لما يُضاف أثناء الفترة المدفوعة وإلغاؤها إن أُزيل قبلها.
 */
class ServicePricingTest extends TestCase
{
    use RefreshDatabase;

    private string $paidAmount = '0.00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'hyperpay.mode' => 'test', 'hyperpay.token' => 'test-token',
            'hyperpay.entities' => ['mada' => 'ENT-MADA', 'card' => 'ENT-CARD'], 'hyperpay.recurring_entities' => ['mada' => null, 'card' => 'ENT-CARD-MIT'],
        ]);
        Notification::fake();
        // هذه الاختبارات للتسعير حسب الخدمة؛ السعر الموحد (TAS-3635) في UnifiedPricingTest
        PlatformSetting::put('service_pricing', ['unified' => ['on' => false]]);
        Http::fake(function (HttpRequest $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            $ok = ['code' => '000.100.110', 'description' => 'Request successfully processed'];

            return match (true) {
                $r->method() === 'POST' && $path === '/v1/checkouts' => Http::response(['id' => 'CHK'.substr(md5($r['merchantTransactionId']), 0, 10), 'result' => ['code' => '000.200.100'], 'integrity' => 'sha384-abc']),
                $r->method() === 'GET' && str_starts_with($path, '/v1/checkouts/') => Http::response([
                    'id' => 'PAY-1', 'paymentType' => 'DB', 'paymentBrand' => 'VISA', 'amount' => $this->paidAmount, 'currency' => 'SAR', 'result' => $ok,
                    'card' => ['bin' => '411111', 'last4Digits' => '1111', 'expiryMonth' => '12', 'expiryYear' => '2030'],
                    'registrationId' => 'REG-1', 'standingInstruction' => ['initialTransactionId' => 'INIT-1'],
                    'merchantTransactionId' => OnlinePayment::query()->latest('id')->value('merchant_reference'),
                ]),
                $r->method() === 'POST' && str_starts_with($path, '/v1/registrations/') => Http::response(['id' => 'PAY-R1', 'result' => $ok, 'amount' => $r['amount'], 'currency' => 'SAR', 'merchantTransactionId' => $r['merchantTransactionId']]),
                default => Http::response([], 404),
            };
        });
    }

    private function owner(): User
    {
        return User::where('email', 'trial@lfeen.test')->first();
    }

    private function sub(): Subscription
    {
        return Subscription::query()->where('establishment_id', $this->owner()->establishment_id)->firstOrFail();
    }

    private function pay(string $cycle = 'yearly'): OnlinePayment
    {
        $this->actingAs($this->owner())->post('/settings/subscription/pay', ['purpose' => 'subscription', 'plan_id' => Plan::current()->id, 'cycle' => $cycle, 'method' => 'card', 'save_card' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $p = OnlinePayment::query()->latest('id')->first();
        $this->paidAmount = number_format((float) $p->amount, 2, '.', '');
        $this->get("/settings/subscription/pay/{$p->public_id}/result?id={$p->checkout_id}")->assertOk()->assertSee('تم الدفع بنجاح');

        return $p->fresh();
    }

    private function addRegister(): CashRegister
    {
        $branch = Branch::query()->where('establishment_id', $this->owner()->establishment_id)->orderBy('id')->firstOrFail();
        $like = CashRegister::query()->where('branch_id', $branch->id)->firstOrFail();

        return CashRegister::create(['branch_id' => $branch->id, 'name' => 'صندوق '.uniqid(), 'code' => 'R'.random_int(1000, 99999), 'cash_account_id' => $like->cash_account_id]);
    }

    public function test_quote_prices_services_by_branch_with_bundle_and_branch_discounts(): void
    {
        // الكاشير لكل فرع: 600 للفرع، ومن السادس خصم 20%
        $this->assertSame(3960.0, ServicePricing::quote(['pos'], 'yearly', ['branches' => 7])['total']);
        // من الحادي عشر 30%
        $this->assertSame(600 * 5 + 480 * 5 + 420 * 2.0, ServicePricing::quote(['pos'], 'yearly', ['branches' => 12])['total']);
        // المنيو: 600 لفرع واحد و300 لكل فرع إضافي، والكاشير لفرعين، وخصم الجمع لخدمتين 10%
        $q = ServicePricing::quote(['pos', 'menu'], 'yearly', ['branches' => 2]);
        $this->assertSame([2100.0, 10.0, 210.0, 1890.0], [$q['subtotal'], $q['bundle_pct'], $q['bundle'], $q['total']]);
        // ثلاث خدمات 20%، والشهري 50 لكل خدمة
        $this->assertSame(1440.0, ServicePricing::quote(['pos', 'store', 'menu'], 'yearly')['total']);
        $this->assertSame(120.0, ServicePricing::quote(['pos', 'store', 'menu'], 'monthly')['total']);
        // المتجر لا يُسعّر بالفروع
        $this->assertSame(600.0, ServicePricing::quote(['store'], 'yearly', ['branches' => 4])['total']);
        // الفرع يشمل صندوقين و5 مستخدمين: الثالث بـ150 سنويًا، والسادس يفتح حزمة 5 مستخدمين بـ150
        $q = ServicePricing::quote(['pos'], 'yearly', ['branches' => 1, 'registers' => 3, 'users' => 6]);
        $this->assertSame([1, 150.0, 1, 150.0, 900.0], [$q['extra_registers'], $q['registers_amount'], $q['user_packs'], $q['users_amount'], $q['total']]);
        $this->assertSame(0, ServicePricing::quote(['pos'], 'yearly', ['branches' => 2, 'registers' => 4, 'users' => 10])['extra_registers']);
        // الاقتراح حسب الفئة ومكان البيع
        $this->assertSame(['pos', 'menu'], ServicePricing::suggest('restaurant', 'shop'));
        $this->assertSame(['menu'], ServicePricing::suggest('restaurant', 'online'));
        $this->assertSame(['store'], ServicePricing::suggest('retail', 'online'));
        $this->assertSame(['pos', 'store'], ServicePricing::suggest('retail', 'both'));
    }

    public function test_payment_renewal_and_prorated_charges_for_what_is_added_mid_period(): void
    {
        $sub = $this->sub();
        $sub->update(['services' => ['pos']]);
        $est = $this->owner()->establishment;
        $expected = ServicePricing::forEstablishment($est, 'yearly')['total'];

        // بلا فترة مدفوعة (التجربة) لا بنود: أول دفعة بالأعداد كاملة
        $this->addRegister();
        $this->addRegister();
        $this->assertSame(0, SubscriptionCharge::query()->count());
        $expected = ServicePricing::forEstablishment($est, 'yearly')['total'];

        $p = $this->pay('yearly');
        $this->assertEqualsWithDelta($expected, (float) $p->amount, 0.001);
        $record = SubscriptionPayment::query()->latest('id')->firstOrFail();
        $this->assertSame('services', $record->breakdown['pricing']);
        $this->assertSame('active', $sub->fresh()->status);

        // صندوق فوق المشمول أثناء الفترة: بند بنسبة المدة المتبقية دون رفض
        $this->travelTo(now()->addDays(10));
        $this->actingAs($this->owner())->get(route('registers'))->assertOk()->assertSee('data-extra-charge', false);
        $before = ServicePricing::forEstablishment($est, 'yearly')['state_total'];
        $preview = ExtraCharges::preview($est->id, 'registers');
        $reg = $this->addRegister();
        $charge = SubscriptionCharge::query()->sole();
        $after = ServicePricing::forEstablishment($est, 'yearly')['state_total'];
        $this->assertGreaterThan($before, $after);
        $this->assertEqualsWithDelta(($after - $before) * $charge->fraction, (float) $charge->amount, 0.01);
        $this->assertEqualsWithDelta($preview, (float) $charge->amount, 0.01);
        $this->assertLessThan(1, $charge->fraction);
        $this->assertSame(1, $charge->added['registers']);
        app()->setLocale('ar');
        $this->assertStringContainsString('صندوق إضافي', $charge->describe());

        // حذفه قبل الفاتورة يلغي البند
        $reg->delete();
        $this->assertNotNull($charge->fresh()->voided_at);
        $this->assertSame(0, SubscriptionCharge::query()->pending()->count());

        // صندوق آخر، ثم التجديد: الفاتورة = سعر المدة القادمة + البند، والبند يُربط بالدفعة
        $this->addRegister();
        $pending = SubscriptionCharge::query()->pending()->sole();
        $q = ServicePricing::forSubscription($sub->fresh(), 'yearly');
        $this->assertSame([$pending->id], $q['charges']);
        $this->assertEqualsWithDelta($q['state_total'] + (float) $pending->amount, $q['total'], 0.001);
        $p2 = $this->pay('yearly');
        $this->assertEqualsWithDelta($q['total'], (float) $p2->amount, 0.001);
        $this->assertNotNull($pending->fresh()->subscription_payment_id);
        $this->get(route('subscription.invoice', $p2))->assertOk()->assertSee('data-service-lines', false)->assertSee('نقطة البيع (الكاشير)')->assertSee('إضافات أثناء الفترة السابقة');
        $this->assertSame(0, SubscriptionCharge::query()->pending()->count());
    }

    public function test_legacy_subscription_keeps_plan_pricing_and_limits(): void
    {
        $sub = $this->sub();
        $this->assertNull($sub->services);
        $q = \App\Platform\PlanPricing::forSubscription($sub, Plan::current(), 'monthly');
        $this->assertArrayNotHasKey('pricing', $q);
        $this->addRegister();
        $this->assertSame(0, SubscriptionCharge::query()->count());
    }

    public function test_platform_admin_edits_services_discounts_and_suggestions(): void
    {
        $admin = \App\Models\PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.plans.services'))->assertOk()
            ->assertSee('data-core-services', false)->assertSee('نقطة البيع (الكاشير)')->assertSee('data-suggest-table', false)->assertSee('data-price-example', false);
        $menu = \App\Models\CoreService::query()->where('key', 'menu')->firstOrFail();
        $this->put(route('admin.plans.services.update', $menu), [
            'name' => 'المنيو', 'price_monthly' => '60', 'price_yearly' => '700', 'branch_monthly' => '30', 'branch_yearly' => '350',
            'registers_included' => '1', 'users_included' => '3', 'addons' => ['digital_menu'], 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1050.0, ServicePricing::quote(['menu'], 'yearly', ['branches' => 2])['total']);
        // بلا سعر للفرع = لا تُسعّر بالفروع
        $this->put(route('admin.plans.services.update', $menu), ['name' => 'المنيو', 'price_monthly' => '60', 'price_yearly' => '700', 'registers_included' => '1', 'users_included' => '3', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(700.0, ServicePricing::quote(['menu'], 'yearly', ['branches' => 3])['total']);

        $suggest = [];
        foreach (array_keys(\App\Models\Activity::MODES) as $mode) {
            foreach (array_keys(ServicePricing::SELLS) as $sells) {
                $suggest[$mode][$sells] = ['pos'];
            }
        }
        $suggest['retail']['online'] = ['store', 'menu'];
        $base = ['bundle' => [2 => '15', 3 => '25'], 'branch_tiers' => [['from' => '4', 'pct' => '10'], ['from' => '', 'pct' => '']],
            'register' => ['monthly' => '10', 'yearly' => '100'], 'users' => ['pack' => '3', 'monthly' => '10', 'yearly' => '90'], 'suggest' => $suggest,
            'unified' => ['on' => '0', 'monthly' => '90', 'yearly' => '750', 'renewal' => '600', 'branch_monthly' => '30', 'branch_yearly' => '300', 'channel_pct' => '50', 'registers' => '2', 'users' => '5']];
        $this->put(route('admin.plans.services.settings'), $base)->assertSessionHasNoErrors();
        $s = ServicePricing::settings();
        $this->assertSame([15.0, [['from' => 4, 'pct' => 10.0]], 100.0, 3], [$s['bundle']['2'], $s['branch_tiers'], $s['register']['yearly'], $s['users']['pack']]);
        $this->assertSame(['store', 'menu'], ServicePricing::suggest('retail', 'online'));
        $this->assertSame(600 * 3 + 540.0, ServicePricing::quote(['pos'], 'yearly', ['branches' => 4])['total']);
        // حالة بلا خدمة مرفوضة
        $suggest['retail']['shop'] = [];
        $this->put(route('admin.plans.services.settings'), ['suggest' => $suggest] + $base)->assertSessionHasErrors();
    }

    public function test_owner_sees_services_and_changes_them_with_a_prorated_charge(): void
    {
        $owner = $this->owner();
        // الاشتراك القديم: عرض الانتقال، ثم اختيار الخدمات يُطبّق من الدفعة القادمة
        $this->actingAs($owner)->get('/settings/subscription')->assertOk()->assertSee('data-switch-services', false)->assertSee('id="dlg-services"', false);
        $this->put('/settings/subscription/services', ['services' => []])->assertSessionHasErrors('services');
        $this->put('/settings/subscription/services', [])->assertSessionHasErrors(['services' => __('اختر خدمة واحدة على الأقل.')]);
        $this->put('/settings/subscription/services', ['services' => ['pos']])->assertSessionHasNoErrors();
        $this->assertSame(['pos'], $this->sub()->services);
        $this->get('/settings/subscription')->assertOk()->assertSee('data-sub-services', false)->assertSee('data-included', false)->assertDontSee('data-switch-services', false);

        // بعد الدفع: إضافة المتجر أثناء الفترة = بند بنسبة المدة، وتظهر في الصفحة
        $this->pay('yearly');
        $this->travelTo(now()->addMonths(6));
        $this->put('/settings/subscription/services', ['services' => ['pos', 'store']])->assertSessionHasNoErrors()->assertSessionHas('status');
        $charge = SubscriptionCharge::query()->pending()->sole();
        $this->assertSame(['store'], $charge->added['services']);
        $this->assertEqualsWithDelta(0.5, $charge->fraction, 0.02);
        $this->get('/settings/subscription')->assertOk()->assertSee('data-charges', false)->assertSee('خدمة «المتجر الإلكتروني»')->assertSee('data-next-invoice', false)
            ->assertSee('خصم الجمع 10%')->assertDontSee('value="biennial"', false);
        // إزالتها قبل الفاتورة تلغي البند
        $this->put('/settings/subscription/services', ['services' => ['pos']])->assertSessionHasNoErrors();
        $this->assertSame(0, SubscriptionCharge::query()->pending()->count());
        app()->setLocale('en');
        $this->get('/settings/subscription?lang=en')->assertOk();
    }
}
