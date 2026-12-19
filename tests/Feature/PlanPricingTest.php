<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\OnlinePayment;
use App\Models\Plan;
use App\Models\PlanPriceChange;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Notifications\PriceChangeNotice;
use App\Platform\PlanPricing;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** سعر الاشتراك حسب فئة النشاط (TAS-3164): السعر الموحد، والسعر الخاص للفئة، والنشاط الإضافي، وثبات سعر المشترك حتى موعد معلن */
class PlanPricingTest extends TestCase
{
    use RefreshDatabase;

    private string $paidAmount = '150.00';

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
        return User::where('email', 'trial@sabeel.test')->first();
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::query()->firstOrFail();
    }

    /** منشأة نشاطها الرئيسي من فئة، وأنشطة فعّالة إضافية بعدد */
    private function activities(string $primaryKind, int $extra = 0): void
    {
        $est = $this->owner()->establishment;
        Activity::query()->where('establishment_id', $est->id)->update(['is_active' => false, 'is_primary' => false]);
        Activity::create(['establishment_id' => $est->id, 'kind' => $primaryKind, 'mode' => 'retail', 'name' => 'الرئيسي', 'is_active' => true])->makePrimary();
        foreach (array_slice(['bakery', 'florist', 'toys', 'books'], 0, $extra) as $kind) {
            Activity::create(['establishment_id' => $est->id, 'kind' => $kind, 'mode' => 'retail', 'name' => $kind, 'is_active' => true]);
        }
    }

    /** تحديث أسعار الباقة من لوحة المنصة */
    private function savePrices(array $prices): \Illuminate\Testing\TestResponse
    {
        $plan = Plan::current();

        $res = $this->actingAs($this->admin(), 'platform')->put(route('admin.plans.update', $plan), [
            ...$plan->only('code', 'name', 'price_monthly', 'price_yearly', 'price_biennial'), 'is_active' => '1', ...$prices,
        ]);
        $this->app['auth']->shouldUse('web'); // الصفحات التالية لزائر أو للتاجر

        return $res;
    }

    private function pay(string $cycle = 'monthly'): OnlinePayment
    {
        $this->actingAs($this->owner())->post('/settings/subscription/pay', ['purpose' => 'subscription', 'plan_id' => Plan::current()->id, 'cycle' => $cycle, 'method' => 'card', 'save_card' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $p = OnlinePayment::query()->latest('id')->first();
        $this->paidAmount = number_format((float) $p->amount, 2, '.', '');
        $this->get("/settings/subscription/pay/{$p->public_id}/result?id={$p->checkout_id}")->assertOk()->assertSee('تم الدفع بنجاح');

        return $p->fresh();
    }

    public function test_unified_price_is_the_base_and_a_sector_may_have_its_own(): void
    {
        // أسعار الفئات للباقة القديمة، وتظهر فقط حين يكون السعر الأساسي الموحد (TAS-3635) موقوفًا
        \App\Models\PlatformSetting::put('service_pricing', ['unified' => ['on' => false]]);
        $plan = Plan::current();
        $this->assertSame(150.0, PlanPricing::quote($plan, 'monthly', 'food_service')['total']);

        $this->savePrices(['sector_prices' => ['food_service' => ['monthly' => 199, 'yearly' => 1990, 'biennial' => ''], 'retail_unknown' => ['monthly' => 5]], 'extra_activity_monthly' => 40, 'extra_activity_yearly' => 400])
            ->assertSessionHasNoErrors();
        $plan->refresh();
        $this->assertEquals(['food_service' => ['monthly' => 199, 'yearly' => 1990]], $plan->sector_prices); // الفئة غير المعروفة والفارغ لا يُحفظان

        $q = PlanPricing::quote($plan, 'monthly', 'food_service', 3);
        $this->assertTrue($q['special']);
        $this->assertSame([199.0, 2, 40.0, 80.0, 279.0], [$q['base'], $q['extra_count'], $q['extra_unit'], $q['extra'], $q['total']]);
        $this->assertSame(2160.0, PlanPricing::quote($plan, 'biennial', 'food_service')['total']); // بلا سعر خاص للمدة = سعر الباقة
        $this->assertSame(150.0, PlanPricing::quote($plan, 'monthly', 'general')['total']);
        $this->assertSame(0.0, PlanPricing::quote($plan, 'biennial', 'general', 2)['extra']); // سعر النشاط الإضافي للسنتين 0

        // السجل في لوحة المنصة
        $change = PlanPriceChange::query()->sole();
        $log = collect($change->changes)->mapWithKeys(fn ($c) => [$c['label'] => [(float) $c['from'], (float) $c['to']]]);
        $this->assertSame([0.0, 199.0], $log['المطاعم والمقاهي — شهري']);
        $this->assertSame([0.0, 40.0], $log['النشاط الإضافي — شهري']);
        $page = $this->get(route('admin.plans.index'))->assertOk();
        $page->assertSee('data-price-log', false);
        $page->assertSee('المطاعم والمقاهي — شهري');
        $page->assertSee('name="sector_prices[food_service][monthly]"', false);
        $page->assertSee('name="extra_activity_monthly"', false);
        $page->assertSee('سعر خاص لفئة واحدة');

        // حفظ بلا تغيير في الأسعار لا يضيف سجلًا
        $this->savePrices(['sector_prices' => ['food_service' => ['monthly' => 199, 'yearly' => 1990]], 'extra_activity_monthly' => 40, 'extra_activity_yearly' => 400])->assertSessionHasNoErrors();
        $this->assertSame(1, PlanPriceChange::query()->count());

        // المزايا العربية تُقسم بالأسطر دون إفساد الحروف (حرف «م» فيه البايت 0x85)
        $this->savePrices(['features' => "مخزون ومحاسبة\nتقارير"])->assertSessionHasNoErrors();
        $this->assertSame(['مخزون ومحاسبة', 'تقارير'], $plan->fresh()->features);
    }

    public function test_payment_uses_the_establishment_sector_and_activities_and_the_invoice_details_them(): void
    {
        $this->savePrices(['sector_prices' => ['food' => ['monthly' => 120]], 'extra_activity_monthly' => 30]);
        $this->activities('grocery', 2);
        [$sector, $count] = PlanPricing::profile($this->owner()->establishment);
        $this->assertSame(['food', 3], [$sector, $count]);

        $this->actingAs($this->owner())->get('/settings/subscription')->assertOk()->assertSee('data-price-breakdown', false)->assertSee('سعر فئة «الأغذية والتموينات»')->assertSee('180.00');
        $p = $this->pay();
        $this->assertEquals(180, (float) $p->amount);
        $this->assertEquals(['base' => 120.0, 'extra_count' => 2, 'extra_unit' => 30.0, 'total' => 180.0], array_intersect_key($p->breakdown, array_flip(['base', 'extra_count', 'extra_unit', 'total'])));
        $sp = SubscriptionPayment::where('online_payment_id', $p->id)->sole();
        $this->assertEquals(180, $sp->breakdown['total']);
        $sub = Subscription::where('establishment_id', $this->owner()->establishment_id)->first();
        $this->assertEquals(['base' => 120, 'extra_unit' => 30, 'sector' => 'food', 'special' => true], $sub->price_terms);

        $this->get(route('subscription.invoice', $p))->assertOk()->assertSee('data-extra-activities', false)->assertSee('أنشطة إضافية: 2 × 30.00 ريال')->assertSee('120.00')->assertSee('60.00');
    }

    public function test_existing_subscriber_keeps_the_price_until_the_announced_date_then_renews_at_the_new_one(): void
    {
        $this->activities('grocery');
        $this->pay(); // 150 شهريًا، وتنتهي بعد شهر
        $sub = Subscription::where('establishment_id', $this->owner()->establishment_id)->first();
        $end = $sub->ends_at;

        $this->savePrices(['sector_prices' => ['food' => ['monthly' => 175]]])->assertSessionHas('status', fn ($s) => str_contains($s, 'أُشعر مشترك واحد'));
        $sub->refresh();
        $this->assertLessThan(2, abs($sub->price_change_at->diffInSeconds($end))); // نهاية الفترة بعد شهر أبعد من 14 يومًا
        Notification::assertSentTo($this->owner(), PriceChangeNotice::class, fn ($n) => $n->from === 150.0 && $n->to === 175.0);
        $this->assertSame(1, PlanPriceChange::query()->sole()->notified);
        $this->actingAs($this->owner())->get('/settings/subscription')->assertSee('data-price-change', false)->assertSee('175.00');

        // التجديد قبل الموعد بالسعر القديم، ثم بالجديد
        $this->assertSame(150.0, PlanPricing::forSubscription($sub, Plan::current(), 'monthly')['total']);
        $this->travelTo($end->copy()->subHours(12));
        $this->artisan('billing:renew')->assertSuccessful();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/v1/registrations/') && $r['amount'] === '150.00');
        $sub->refresh();
        $this->assertNotNull($sub->price_change_at); // التجديد بالشروط القديمة لا يلغي الموعد
        $this->travelTo($sub->ends_at->copy()->subHours(12));
        $this->assertSame(175.0, PlanPricing::forSubscription($sub, Plan::current(), 'monthly')['total']);
        $this->artisan('billing:renew')->assertSuccessful();
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/v1/registrations/') && $r['amount'] === '175.00');
        $sub->refresh();
        $this->assertNull($sub->price_change_at);
        $this->assertEquals(175, $sub->price_terms['base']);
    }

    public function test_a_lower_price_applies_at_once_and_short_periods_get_at_least_the_notice_days(): void
    {
        $this->activities('grocery');
        $this->pay();
        $sub = Subscription::where('establishment_id', $this->owner()->establishment_id)->first();
        $sub->update(['ends_at' => now()->addDays(3)]);

        $this->savePrices(['sector_prices' => ['food' => ['monthly' => 160]]]);
        $this->assertTrue($sub->fresh()->price_change_at->between(now()->addDays(PlanPricing::NOTICE_DAYS)->subMinute(), now()->addDays(PlanPricing::NOTICE_DAYS)->addMinute()));

        $this->savePrices(['sector_prices' => ['food' => ['monthly' => 100]]]);
        $sub->refresh();
        $this->assertNull($sub->price_change_at);
        $this->assertSame(100.0, PlanPricing::forSubscription($sub, Plan::current(), 'monthly')['total']);
        Notification::assertSentTo($this->owner(), PriceChangeNotice::class, fn ($n) => $n->to === 100.0 && $n->at === null);
    }

    public function test_pricing_and_signup_pages_show_the_sector_price(): void
    {
        \App\Models\CoreService::query()->update(['is_active' => false]); // سعر الباقة حسب الفئة يُعرض حين توقف المنصة الخدمات كلها (TAS-3498)
        $this->get('/')->assertOk()->assertDontSee('id="sector-pick"', false);
        $this->savePrices(['sector_prices' => ['food_service' => ['monthly' => 199]], 'extra_activity_monthly' => 40]);
        $this->get('/')->assertOk()->assertSee('id="sector-pick"', false)->assertSee('&quot;food_service&quot;', false)->assertSee('data-extra-activity', false);
    }
}
