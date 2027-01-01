<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\OnlinePayment;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Notifications\PriceChangeNotice;
use App\Platform\ServicePricing;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * السعر الأساسي الموحد (TAS-3635): سعر واحد لكل الأنشطة يشمل كل الخدمات لفرع واحد (الشهري 90، والسنة الأولى 750،
 * والتجديد 600)، والفرق في الفروع والصناديق والمستخدمين والإضافات، ومن يرتفع سعره من المشتركين يبقى على سعره حتى موعد معلن.
 */
class UnifiedPricingTest extends TestCase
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
        Http::fake(function (HttpRequest $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            $ok = ['code' => '000.100.110', 'description' => 'Request successfully processed'];

            return match (true) {
                $r->method() === 'POST' && $path === '/v1/checkouts' => Http::response(['id' => 'CHK'.substr(md5($r['merchantTransactionId']), 0, 10), 'result' => ['code' => '000.200.100'], 'integrity' => 'sha384-abc']),
                $r->method() === 'GET' && str_starts_with($path, '/v1/checkouts/') => Http::response([
                    'id' => 'PAY-'.uniqid(), 'paymentType' => 'DB', 'paymentBrand' => 'VISA', 'amount' => $this->paidAmount, 'currency' => 'SAR', 'result' => $ok,
                    'card' => ['bin' => '411111', 'last4Digits' => '1111', 'expiryMonth' => '12', 'expiryYear' => '2030'],
                    'merchantTransactionId' => OnlinePayment::query()->latest('id')->value('merchant_reference'),
                ]),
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

    private function pay(string $cycle): OnlinePayment
    {
        $this->actingAs($this->owner())->post('/settings/subscription/pay', ['purpose' => 'subscription', 'plan_id' => Plan::current()->id, 'cycle' => $cycle, 'method' => 'card'])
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

    public function test_one_base_price_for_any_services_and_differences_from_branches_and_extras(): void
    {
        $this->assertNotNull(ServicePricing::unified());
        // السعر بالقناة (TAS-3926): القناة الأولى كاملة، وكل قناة إضافية بالسعر نفسه بخصم 50%، ولا خصم جمع
        foreach ([[['pos'], 1], [['store'], 1], [['menu'], 1], [['pos', 'menu'], 1.5], [['store', 'menu'], 1.5], [['pos', 'store', 'menu'], 2]] as [$keys, $x]) {
            $this->assertSame(750.0 * $x, ServicePricing::quote($keys, 'yearly')['total']);
            $this->assertSame(90.0 * $x, ServicePricing::quote($keys, 'monthly')['total']);
            $this->assertSame(600.0 * $x, ServicePricing::quote($keys, 'yearly', [], ['renewal' => true])['total']);
            $this->assertSame(0.0, ServicePricing::quote($keys, 'yearly')['bundle']);
        }
        // التجديد لا يمس الشهري
        $this->assertSame(90.0, ServicePricing::quote(['pos'], 'monthly', [], ['renewal' => true])['total']);
        // الفرع الإضافي 750 سنويًا، محلًا أو متجرًا إلكترونيًا (TAS-3866)، ويشمل كل فرع صندوقين و5 مستخدمين
        $q = ServicePricing::quote(['pos', 'menu'], 'yearly', ['branches' => 3, 'registers' => 7, 'users' => 16]);
        $this->assertSame([2, 1500.0], [$q['lines'][0]['extra_branches'], $q['lines'][0]['branches_amount']]);
        $this->assertSame(['registers' => 6, 'users' => 15], $q['included']);
        $this->assertSame([1, 150.0, 1, 150.0], [$q['extra_registers'], $q['registers_amount'], $q['user_packs'], $q['users_amount']]);
        $this->assertSame(750 + 375 + 1500 + 150 + 150.0, $q['total']);
        $this->assertSame(90.0 * 2, ServicePricing::quote(['pos'], 'monthly', ['branches' => 2])['total']);
        // خصم الفروع يبقى على الفروع: من السادس 20%
        $this->assertSame(750 + 750 * 4 + 600.0, ServicePricing::quote(['pos'], 'yearly', ['branches' => 6])['total']);
        // الإيقاف يعيد التسعير حسب الخدمة
        PlatformSetting::put('service_pricing', ['unified' => ['on' => false]]);
        $this->assertSame(1080.0, ServicePricing::quote(['pos', 'menu'], 'yearly')['total']);
    }

    public function test_first_year_then_renewal_price_and_mid_year_extras_priced_like_the_paid_year(): void
    {
        $sub = $this->sub();
        $sub->update(['services' => ['pos', 'menu'], 'cycle' => 'yearly']);
        $est = $this->owner()->establishment;
        // قناتان (TAS-3926): 750 و750 بخصم 50%، والتجديد 600 و600 بخصم 50%
        $this->actingAs($this->owner())->get('/settings/subscription')->assertOk()
            ->assertSee('data-renewal-price', false)->assertSee('وكل تجديد سنوي بعدها 900')
            ->assertSee('المنيو الإلكتروني (قناة إضافية)')->assertSee('خصم القناة الإضافية 50%')->assertSee('−375.00');

        // السنة الأولى 1125
        $p = $this->pay('yearly');
        $this->assertSame(1125.0, (float) $p->amount);
        $record = SubscriptionPayment::query()->latest('id')->firstOrFail();
        $this->assertTrue($record->breakdown['unified']);
        $this->assertFalse($record->breakdown['renewal']);
        $this->assertTrue(ServicePricing::isRenewal($est->id));

        // صندوق ثالث أثناء السنة: بنده بفرق سعر الصندوق فقط، لا بفرق سعر التجديد
        $this->travelTo(now()->addDays(30));
        $this->addRegister(); // الثاني مشمول
        $this->assertSame(0, SubscriptionCharge::query()->count());
        $this->addRegister();
        $charge = SubscriptionCharge::query()->sole();
        $this->assertEqualsWithDelta(150 * $charge->fraction, (float) $charge->amount, 0.01);
        $this->assertNull($charge->voided_at);

        // التجديد 900 + الصندوق الزائد 150 + بند الفترة
        $q = ServicePricing::forSubscription($sub->fresh(), 'yearly');
        $this->assertTrue($q['renewal']);
        $this->assertSame(1050.0, $q['state_total']);
        $p2 = $this->pay('yearly');
        $this->assertEqualsWithDelta(1050 + (float) $charge->amount, (float) $p2->amount, 0.01);
        $this->get(route('subscription.invoice', $p2))->assertOk()->assertSee('الاشتراك الأساسي (نقطة البيع (الكاشير))')
            ->assertSee('المنيو الإلكتروني (قناة إضافية)')->assertSee('خصم القناة الإضافية 50%')->assertSee('−300.00');
        $this->get('/settings/subscription')->assertOk()->assertSee('الاشتراك الأساسي')->assertDontSee('data-renewal-price', false);
    }

    public function test_current_subscribers_whose_price_rises_keep_it_until_an_announced_date(): void
    {
        $sub = $this->sub();
        // مشترك شهري بالكاشير: كان 50 وصار 90 → يبقى على 50 حتى نهاية فترته و14 يومًا على الأقل
        $sub->update(['services' => ['pos'], 'cycle' => 'monthly', 'status' => 'active', 'ends_at' => now()->addDays(5)]);
        $this->assertSame(1, ServicePricing::announceUnified());
        $sub->refresh();
        $this->assertTrue($sub->price_terms['legacy']);
        $this->assertTrue($sub->price_change_at->greaterThan(now()->addDays(13)));
        Notification::assertSentTo($this->owner(), PriceChangeNotice::class, fn ($n) => $n->from === 50.0 && $n->to === 90.0);
        $q = ServicePricing::forSubscription($sub, 'monthly');
        $this->assertSame([50.0, true], [$q['total'], $q['kept']]);
        $this->actingAs($this->owner())->get('/settings/subscription')->assertOk()->assertSee('data-kept-price', false);
        // الإعلان لا يتكرر
        $this->assertSame(0, ServicePricing::announceUnified());

        // الدفع قبل الموعد بالسعر القديم، وبعده بالجديد وتنتهي الشروط القديمة
        $this->assertSame(50.0, (float) $this->pay('monthly')->amount);
        $this->travelTo($sub->fresh()->price_change_at->copy()->addDay());
        $this->assertSame(90.0, (float) $this->pay('monthly')->amount);
        $this->assertNull($sub->fresh()->price_terms);
        $this->assertNull($sub->fresh()->price_change_at);
    }

    public function test_subscribers_with_more_than_one_channel_keep_their_price_until_renewal(): void
    {
        $sub = $this->sub();
        // كاشير ومنيو سنويًا (TAS-3926): كان 750 وصار 1125 → يبقى على 750 حتى نهاية فترته، ويُشعر
        $sub->update(['services' => ['pos', 'menu'], 'cycle' => 'yearly', 'status' => 'active', 'ends_at' => now()->addMonths(4)]);
        $this->assertSame(1, ServicePricing::announceChannels());
        $sub->refresh();
        $this->assertTrue($sub->price_terms['single']);
        $this->assertTrue($sub->price_change_at->greaterThanOrEqualTo(now()->addMonths(4)->subMinute()));
        Notification::assertSentTo($this->owner(), PriceChangeNotice::class, fn ($n) => $n->from === 750.0 && $n->to === 1125.0);
        $this->assertSame(750.0, ServicePricing::forSubscription($sub, 'yearly')['total']);
        $this->assertSame([], ServicePricing::forSubscription($sub, 'yearly')['channel_discounts']);
        // لا يتكرر، وقناة واحدة لا تتأثر
        $this->assertSame(0, ServicePricing::announceChannels());

        // بعد موعد التجديد: السعر بالقناة
        $this->travelTo($sub->price_change_at->copy()->addDay());
        $this->assertSame(1125.0, ServicePricing::forSubscription($sub->fresh(), 'yearly')['total']);

        // لوحة المنصة: تقليل الخصم يُعلن لمن يزيد سعره، والنسبة تُحفظ
        $admin = PlatformAdmin::query()->firstOrFail();
        $s = ServicePricing::settings();
        $sub->forceFill(['price_terms' => null, 'price_change_at' => null, 'ends_at' => now()->addMonths(2)])->save();
        $this->actingAs($admin, 'platform')->put(route('admin.plans.services.settings'), [
            'bundle' => [2 => 10, 3 => 20], 'branch_tiers' => $s['branch_tiers'], 'register' => $s['register'], 'users' => $s['users'], 'suggest' => $s['suggest'],
            'unified' => ['on' => '1', 'monthly' => '90', 'yearly' => '750', 'renewal' => '600', 'branch_monthly' => '90', 'branch_yearly' => '750', 'channel_pct' => '40', 'registers' => '2', 'users' => '5'],
        ])->assertSessionHasNoErrors()->assertSessionHas('status', fn ($m) => str_contains($m, 'أُشعر 1'));
        $this->assertSame(40.0, ServicePricing::settings()['unified']['channel_pct']);
        $this->assertSame(750 + 450.0, ServicePricing::quote(['pos', 'store'], 'yearly')['total']);
    }

    public function test_subscribers_whose_price_falls_are_not_held_back(): void
    {
        $sub = $this->sub();
        // كاشير ومنيو سنويًا لفرع: كان 1080 وصار 750 (القناة الإضافية بلا سعر في هذا الإعداد)
        PlatformSetting::put('service_pricing', ['unified' => ['channel_pct' => 100]]);
        $sub->update(['services' => ['pos', 'menu'], 'cycle' => 'yearly', 'status' => 'active', 'ends_at' => now()->addMonths(3)]);
        $this->assertSame(0, ServicePricing::announceUnified());
        $this->assertNull($sub->fresh()->price_terms);
        Notification::assertNothingSent();
        $this->assertSame(750.0, ServicePricing::forSubscription($sub->fresh(), 'yearly')['total']);
    }

    public function test_pages_show_the_unified_price(): void
    {
        $this->get('/')->assertOk()->assertSee('data-unified-pricing', false)
            ->assertSee('تجربة مجانية 3 أيام · سعر واحد لكل الأنشطة')->assertSee('كان 90 وصار 62.5')->assertSee('750 ريال للسنة الأولى، ثم 600 ريال لكل تجديد سنوي')
            ->assertSee('حين يكبر عملك')->assertDontSee('خصم الجمع');
        $this->get('/en')->assertOk()->assertSee('One price for every business')->assertSee('Was 90, now 62.5');
        $this->get(route('terms'))->assertOk()->assertSee('سعر أساسي واحد لكل الأنشطة');

        // لوحة المنصة: حفظ السعر الموحد
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.plans.services'))->assertOk()->assertSee('data-unified', false)->assertSee('ضمن السعر الأساسي الموحد');
        $this->get(route('admin.plans.index'))->assertOk()->assertSee('data-unified-note', false)->assertDontSee('data-sector-prices', false);
        $s = ServicePricing::settings();
        $this->put(route('admin.plans.services.settings'), [
            'bundle' => [2 => 10, 3 => 20], 'branch_tiers' => $s['branch_tiers'], 'register' => $s['register'], 'users' => $s['users'], 'suggest' => $s['suggest'],
            'unified' => ['on' => '1', 'monthly' => '99', 'yearly' => '780', 'renewal' => '620', 'branch_monthly' => '35', 'branch_yearly' => '320', 'channel_pct' => '50', 'registers' => '3', 'users' => '6'],
        ])->assertSessionHasNoErrors();
        $this->assertSame([780.0, 620.0, 3], [ServicePricing::basePrice('yearly'), ServicePricing::basePrice('yearly', true), ServicePricing::settings()['unified']['registers']]);
        $this->assertSame(780.0 + 320, ServicePricing::quote(['pos'], 'yearly', ['branches' => 2])['total']);
    }
}
