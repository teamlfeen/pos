<?php

namespace Tests\Feature;

use App\Models\AddonEvent;
use App\Models\AddonPrice;
use App\Models\AddonSubscription;
use App\Models\OnlinePayment;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Notifications\AddonEnding;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Once;
use Tests\TestCase;

/** نماذج تسعير الإضافات (TAS-2882): مجانية، ولمرة واحدة، وشهرية وسنوية تتجدد، والتجربة، والسجل والفواتير والإيراد */
class AddonPricingTest extends TestCase
{
    use RefreshDatabase;

    private array $paymentResult = [];

    private array $chargeResult = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'hyperpay.mode' => 'test', 'hyperpay.token' => 'test-token',
            'hyperpay.entities' => ['mada' => 'ENT-MADA', 'card' => 'ENT-CARD', 'applepay' => 'ENT-APPLE'],
            'hyperpay.recurring_entities' => ['mada' => null, 'card' => 'ENT-CARD-MIT'],
        ]);
        Notification::fake();
        $this->chargeResult = ['id' => 'PAY-R1', 'result' => ['code' => '000.100.110', 'description' => 'Request successfully processed'], 'card' => ['last4Digits' => '1111']];
        Http::fake(function (HttpRequest $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                $r->method() === 'POST' && $path === '/v1/checkouts' => Http::response(['id' => 'CHK'.substr(md5($r['merchantTransactionId']), 0, 10), 'result' => ['code' => '000.200.100'], 'integrity' => 'sha384-abc']),
                $r->method() === 'GET' && str_starts_with($path, '/v1/checkouts/') => Http::response($this->paymentResult + ['merchantTransactionId' => OnlinePayment::query()->latest('id')->value('merchant_reference')]),
                $r->method() === 'POST' && str_starts_with($path, '/v1/registrations/') => Http::response($this->chargeResult + ['amount' => $r['amount'], 'currency' => 'SAR', 'merchantTransactionId' => $r['merchantTransactionId']]),
                default => Http::response([], 404),
            };
        });
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@sabeel.test')->first();
    }

    private function owner(): User
    {
        return User::where('email', 'trial@sabeel.test')->first();
    }

    private function price(string $key, array $p): void
    {
        $this->actingAs($this->admin(), 'platform')->put('/admin/addons', ['prices' => [$key => $p]])->assertSessionHasNoErrors()->assertSessionHas('status');
        Once::flush();
    }

    /** يدفع المالك ثمن الإضافة (ويحفظ البطاقة) ويرجع الدفعة */
    private function pay(string $key, string $cycle, string $amount): OnlinePayment
    {
        $this->actingAs($this->owner())->post('/settings/subscription/pay', ['purpose' => 'addon', 'addon' => $key, 'cycle' => $cycle, 'method' => 'card', 'save_card' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $p = OnlinePayment::latest('id')->first();
        $this->paymentResult = [
            'id' => 'PAY-'.$p->id, 'paymentType' => 'DB', 'paymentBrand' => 'VISA', 'amount' => $amount, 'currency' => 'SAR',
            'result' => ['code' => '000.100.110', 'description' => 'Request successfully processed'],
            'card' => ['last4Digits' => '1111', 'expiryMonth' => '12', 'expiryYear' => '2035'], 'registrationId' => 'REG-1',
        ];
        $this->get("/settings/subscription/pay/{$p->public_id}/result")->assertSee('تم الدفع بنجاح');
        Once::flush();

        return $p->fresh();
    }

    private function asub(string $key): AddonSubscription
    {
        return AddonSubscription::where('establishment_id', $this->owner()->establishment_id)->where('addon_key', $key)->sole();
    }

    public function test_admin_sets_a_pricing_model_per_addon_and_each_model_needs_its_price(): void
    {
        $this->actingAs($this->admin(), 'platform')->get('/admin/addons')->assertOk()->assertSee('نموذج التسعير')->assertSee('شراء لمرة واحدة')->assertSee('التجربة (يوم)');
        $this->put('/admin/addons', ['prices' => ['hr' => ['model' => 'once', 'once' => 0]]])->assertSessionHasErrors('prices.hr.once');
        $this->put('/admin/addons', ['prices' => ['hr' => ['model' => 'recurring', 'monthly' => 0, 'yearly' => 0]]])->assertSessionHasErrors('prices.hr.monthly');

        $this->price('hr', ['model' => 'once', 'once' => 990, 'monthly' => 50, 'trial' => 7]);
        $p = AddonPrice::where('addon_key', 'hr')->sole();
        $this->assertSame(['once', 990.0, 0.0, 7], [$p->model, (float) $p->price_once, (float) $p->price_monthly, $p->trial_days]); // سعر النموذج الآخر لا يُحفظ
        $this->assertSame(['once'], Addons::cycles('hr'));
        $this->assertSame('once', Addons::model('hr'));

        $this->price('hr', ['model' => 'free', 'once' => 990, 'trial' => 7]);
        $this->assertFalse(Addons::isPaid('hr'));
        $this->assertSame(0, Addons::trialDays('hr'));
    }

    public function test_free_addon_is_activated_and_recorded_as_free(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->get('/settings/addons')->assertOk()->assertSee('مجانية');
        $this->put('/settings/addons/price_lists', ['on' => 0]);
        $this->put('/settings/addons/price_lists', ['on' => 1])->assertSessionHas('status');

        $sub = $this->asub('price_lists');
        $this->assertSame('free', $sub->cycle);
        $this->assertEquals(0, (float) $sub->price);
        $this->assertTrue($sub->isActive());
        $this->assertSame(['deactivated', 'activated'], AddonEvent::where('establishment_id', $owner->establishment_id)->where('addon_key', 'price_lists')->orderBy('id')->pluck('event')->all());

        // إيقافها يُعلَّم في السجل، وتفعيلها مجانًا لا يمنح حقًا لو صارت مدفوعة
        $this->put('/settings/addons/price_lists', ['on' => 0]);
        $this->assertSame('cancelled', $this->asub('price_lists')->state());
        $this->put('/settings/addons/price_lists', ['on' => 1]);
        $this->price('price_lists', ['model' => 'recurring', 'monthly' => 20]);
        $this->assertFalse(Addons::on($owner->establishment->fresh(), 'price_lists'));

        $this->actingAs($owner)->get('/settings/subscription')->assertOk()->assertSee('data-addon-ledger', false)->assertSee('قوائم الأسعار ومجموعات العملاء');
    }

    public function test_one_time_purchase_never_expires_or_renews_and_has_an_invoice(): void
    {
        $this->price('hr', ['model' => 'once', 'once' => 990]);
        $owner = $this->owner();
        $this->assertFalse(Addons::on($owner->establishment, 'hr'));
        $this->actingAs($owner)->get('/settings/addons')->assertOk()->assertSee('990.00')->assertSee('لمرة واحدة')->assertSee('شراء «الموارد البشرية»');
        $this->post('/settings/subscription/pay', ['purpose' => 'addon', 'addon' => 'hr', 'cycle' => 'monthly', 'method' => 'card'])->assertSessionHasErrors('cycle');

        $p = $this->pay('hr', 'once', '990.00');
        $sub = $this->asub('hr');
        $this->assertSame(['once', null, false], [$sub->cycle, $sub->ends_at, $sub->auto_renew]);
        $this->assertSame('owned', $sub->state());
        $this->assertTrue(Addons::on($owner->establishment->fresh(), 'hr'));
        $this->assertSame('purchased', AddonEvent::where('addon_key', 'hr')->latest('id')->value('event'));

        $this->actingAs($owner)->get('/settings/addons')->assertSee('مملوكة لك');

        // بعد سنوات: ما زالت له، ولا يُخصم شيء
        $this->travel(800)->days();
        Once::flush();
        $this->artisan('billing:renew');
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/v1/registrations/'));
        $this->assertTrue(Addons::on($owner->establishment->fresh(), 'hr'));

        // الفاتورة: للمالك وللمشرف، لا لغيرهما
        $this->actingAs($owner)->get(route('subscription.invoice', $p))->assertOk()->assertSee($p->merchant_reference)->assertSee('إضافة: الموارد البشرية')->assertSee('990.00')->assertSee('دائمة');
        $this->actingAs($this->admin(), 'platform')->get(route('admin.payments.invoice', $p))->assertOk()->assertSee($p->merchant_reference);
        $this->actingAs($this->admin(), 'platform')->get('/admin/stores/'.$owner->establishment->public_id)->assertOk()->assertSee('data-store-addons', false)->assertSee('مملوكة');
        $other = User::where('role', 'owner')->where('establishment_id', '!=', $owner->establishment_id)->first();
        $this->actingAs($other)->get(route('subscription.invoice', $p))->assertNotFound();
    }

    public function test_monthly_and_yearly_subscriptions_renew_from_the_saved_card(): void
    {
        $this->price('hr', ['model' => 'recurring', 'monthly' => 49, 'yearly' => 490]);
        $this->actingAs($this->owner())->get('/settings/addons')->assertSee('/ شهريًا')->assertSee('/ سنويًا')->assertSee('اشترك');

        $this->pay('hr', 'monthly', '49.00');
        $sub = $this->asub('hr');
        $this->assertSame('monthly', $sub->cycle);
        $this->assertTrue($sub->auto_renew);
        $first = $sub->ends_at->copy();

        $this->travelTo($first->copy()->subHours(1));
        $this->artisan('billing:renew');
        $sub->refresh();
        $this->assertTrue($sub->ends_at->eq($first->copy()->addMonthNoOverflow()));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/v1/registrations/') && ($r->data()['amount'] ?? null) === '49.00');
        $this->assertSame('renewed', AddonEvent::where('addon_key', 'hr')->latest('id')->value('event'));

        // التحويل إلى السنوي: من نهاية الشهر المدفوع سنة كاملة
        $this->travelBack();
        $this->pay('hr', 'yearly', '490.00');
        $sub->refresh();
        $this->assertSame('yearly', $sub->cycle);
        $this->assertTrue($sub->ends_at->eq($first->copy()->addMonthNoOverflow()->addMonthsNoOverflow(12)));

        $this->travelTo($sub->ends_at->copy()->subHours(1));
        $this->artisan('billing:renew');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/v1/registrations/') && ($r->data()['amount'] ?? null) === '490.00');
        $this->assertTrue($sub->fresh()->ends_at->gt($sub->ends_at->copy()->addMonthsNoOverflow(11)));
    }

    public function test_subscription_reminds_before_the_end_and_stops_when_not_paid(): void
    {
        $this->price('hr', ['model' => 'recurring', 'monthly' => 49]);
        $this->pay('hr', 'monthly', '49.00');
        $sub = $this->asub('hr');
        $owner = $this->owner();

        $this->travelTo($sub->ends_at->copy()->subDays(2));
        $this->artisan('platform:remind');
        $this->artisan('platform:remind'); // مرة واحدة لكل تاريخ انتهاء
        Notification::assertSentToTimes($owner, AddonEnding::class, 1);
        Notification::assertSentTo($owner, AddonEnding::class, fn ($n) => str_contains($n->body(), 'يتجدد تلقائيًا'));

        // البنك يرفض كل المحاولات: تتوقف بعد المهلة
        $this->chargeResult = ['id' => 'PAY-X', 'result' => ['code' => '800.100.151', 'description' => 'invalid card']];
        foreach (range(0, count((array) config('hyperpay.retry_hours'))) as $i) {
            $this->travelTo(($sub->fresh()->next_renew_at ?? $sub->ends_at->copy()->subHours(1))->copy()->addMinute());
            $this->artisan('billing:renew');
        }
        $this->assertSame('renew_stopped', AddonEvent::where('addon_key', 'hr')->latest('id')->value('event'));
        $this->travelTo($sub->ends_at->copy()->addDays((int) config('platform.grace_days'))->addHour());
        Once::flush();
        $this->assertSame('expired', $sub->fresh()->state());
        $this->assertFalse(Addons::on($owner->establishment->fresh(), 'hr'));
        $this->actingAs($owner)->get('/hr')->assertRedirect();
    }

    public function test_trial_runs_once_then_stops_unless_bought(): void
    {
        $this->price('hr', ['model' => 'recurring', 'monthly' => 49, 'trial' => 14]);
        $owner = $this->owner();
        $staff = User::factory()->create(['establishment_id' => $owner->establishment_id, 'role' => 'cashier']);
        $this->actingAs($staff)->post('/settings/addons/hr/trial')->assertForbidden(); // المالك وحده
        $this->actingAs($owner)->get('/settings/addons')->assertSee('جرّبها مجانًا 14 يومًا');
        $this->post('/settings/addons/hr/trial')->assertSessionHas('status');
        Once::flush();
        $sub = $this->asub('hr');
        $this->assertSame('trial', $sub->state());
        $this->assertTrue(Addons::on($owner->establishment->fresh(), 'hr'));
        $this->get('/settings/addons')->assertSee('تجربة حتى')->assertSee('اشترك');
        $this->post('/settings/addons/hr/trial')->assertSessionHas('error'); // لا تتكرر

        $this->travelTo($sub->ends_at->copy()->subDay());
        $this->artisan('platform:remind');
        Notification::assertSentTo($owner, AddonEnding::class, fn ($n) => str_contains($n->title(), 'تجربة'));

        $this->travelTo($sub->ends_at->copy()->addMinute());
        Once::flush();
        $this->assertFalse(Addons::on($owner->establishment->fresh(), 'hr')); // التجربة بلا مهلة سداد
        $this->assertFalse(Addons::canTrial($owner->establishment, 'hr'));

    }

    public function test_platform_reports_addon_revenue_by_type(): void
    {
        $this->price('hr', ['model' => 'once', 'once' => 990]);
        $this->price('price_checker', ['model' => 'recurring', 'monthly' => 49, 'yearly' => 490]);
        $this->pay('hr', 'once', '990.00');
        $this->pay('price_checker', 'monthly', '49.00');
        $this->pay('price_checker', 'yearly', '490.00');

        $this->actingAs($this->admin(), 'platform')->get('/admin/addons?tab=revenue')->assertOk()
            ->assertSee('إيراد الإضافات')->assertSee('1,529.00')->assertSee('990.00')->assertSee('490.00')
            ->assertSee('الموارد البشرية')->assertSee('شُريت')->assertSee('data-revenue-states', false);
        $this->get('/admin/addons?tab=revenue&period=all')->assertOk()->assertSee('1,529.00');
    }
}
