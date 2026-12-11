<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DiscountCard;
use App\Models\DiscountPlan;
use App\Models\Establishment;
use App\Models\GiftCard;
use App\Models\JournalEntry;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PayRequest;
use App\Models\User;
use App\Services\DiscountCards;
use App\Services\OnlineOrderService;
use App\Wallet\Prepaid;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الاشتراكات المتجددة (TAS-3374): خطة متجددة، وطلب تجديد في المتجر من الرصيد المدفوع مسبقًا أو برابط الدفع، وإيقاف العميل للتجديد */
class DiscountCardRenewalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private CashRegister $register;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'shop-rn', 'name' => 'متجر التجديد', 'is_active' => true, 'pickup' => true, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment'])->delete();
        GiftCard::query()->delete();
        DiscountCard::query()->delete();
    }

    private function plan(bool $renewable = true): DiscountPlan
    {
        $this->actingAs($this->owner)->post(route('discount-cards.network.plans.store'), ['name' => 'شهرية', 'months' => 1, 'price' => 50, 'members' => 2, 'is_active' => 1, 'renewable' => $renewable ? 1 : 0])
            ->assertRedirect()->assertSessionHasNoErrors();

        return DiscountPlan::latest('id')->firstOrFail();
    }

    /** اشتراك (بطاقتان) ينتهي بعد يومين، صادر من فاتورة نقطة البيع */
    private function subscription(DiscountPlan $plan, Party $party): DiscountCard
    {
        $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'party_id' => $party->id,
            'items' => [['product_id' => $plan->product_id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 50]]])->assertCreated();
        $ends = CarbonImmutable::now(config('app.display_timezone'))->addDays(2)->toDateString();
        DiscountCard::where('discount_plan_id', $plan->id)->update(['ends_on' => $ends]);

        return DiscountCard::where('discount_plan_id', $plan->id)->orderBy('id')->firstOrFail();
    }

    private function signIn(): Party
    {
        $code = $this->postJson(route('store.login.code', ['shop-rn'], false), ['phone' => '0551112233'])->assertOk()->json('debug_code');
        $this->postJson(route('store.login.verify', ['shop-rn'], false), ['phone' => '0551112233', 'code' => $code])->assertOk();
        $this->postJson(route('store.login.name', ['shop-rn'], false), ['name' => 'سارة العتيبي', 'email' => 'sara@example.com'])->assertOk();

        return Party::where('establishment_id', $this->est->id)->where('phone', '0551112233')->firstOrFail();
    }

    private function topUp(float $amount): void
    {
        $this->actingAs($this->owner)->put(route('gift-cards.settings'), ['validity_months' => 12, 'require_pin' => 1, 'design' => 'auto', 'prepaid_on' => 1, 'prepaid_min' => 10, 'prepaid_max' => 500])->assertSessionHasNoErrors();
        auth()->logout();
        $this->signIn();
        $this->post(route('store.balance.top-up', ['shop-rn'], false), ['amount' => $amount])->assertSessionHasNoErrors();
        $req = PayRequest::latest('id')->firstOrFail();
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::where('pay_request_id', $req->id)->latest('id')->firstOrFail();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]));
    }

    private function assertBooks(): void
    {
        JournalEntry::with('lines')->get()->each(fn ($e) => $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, $e->number));
        $this->assertSame(0, Artisan::call('accounting:check'), Artisan::output());
    }

    public function test_renewal_from_prepaid_balance_extends_every_card_of_the_subscription_once(): void
    {
        $this->topUp(200);
        $party = Party::where('phone', '0551112233')->firstOrFail();
        $plan = $this->plan();
        $card = $this->subscription($plan, $party);
        $this->assertTrue($card->auto_renew, 'الخطة المتجددة تصدر بطاقاتها بالتجديد التلقائي');
        $old = $card->ends_on->toDateString();
        $new = CarbonImmutable::parse($old)->addDay()->addMonthsNoOverflow(1)->subDay()->toDateString();

        $this->artisan('discount-cards:renew')->expectsOutput('طلبات تجديد: 1')->assertSuccessful();
        $order = OnlineOrder::where('renews_discount_card_id', $card->id)->sole();
        $this->assertSame(['new', true], [$order->status, (float) $order->balance_used + 0.004 >= (float) $order->total]);
        $this->assertNotNull($order->renewed_at);
        $cards = DiscountCard::where('discount_plan_id', $plan->id)->get();
        $this->assertCount(2, $cards);
        $this->assertSame([$new, $new], $cards->map(fn ($c) => $c->ends_on->toDateString())->all());
        $this->assertSame([null, null], $cards->pluck('renewal_order_id')->all());

        // لا يتكرر: البطاقة لم تعد تنتهي خلال 3 أيام
        $this->artisan('discount-cards:renew')->expectsOutput('طلبات تجديد: 0');

        // فوترة الطلب: تُخصم من الرصيد بقيدها، ولا تصدر بطاقات جديدة ولا يتكرر التجديد
        $invoice = app(OnlineOrderService::class)->invoice($order, $this->register, [], $this->owner);
        $this->assertSame($order->id, $invoice->online_order_id);
        $this->assertSame(2, DiscountCard::where('discount_plan_id', $plan->id)->count());
        $this->assertSame($new, $card->fresh()->ends_on->toDateString());
        $this->assertEqualsWithDelta(200 - (float) $order->total, (float) Prepaid::card($party)->fresh()->balance, 0.001);
        $this->assertBooks();
    }

    public function test_without_balance_the_customer_gets_a_pay_link_and_payment_renews(): void
    {
        $party = Party::create(['establishment_id' => $this->est->id, 'kind' => 'individual', 'name' => 'نورة', 'phone' => '0559998887', 'is_customer' => true]);
        $plan = $this->plan();
        $card = $this->subscription($plan, $party);
        $old = $card->ends_on->toDateString();

        $this->actingAs($this->owner)->post(route('discount-cards.auto-renew', $card), ['now' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $order = OnlineOrder::where('renews_discount_card_id', $card->id)->sole();
        $this->assertSame('pending_payment', $order->status);
        $this->assertNull($order->renewed_at);
        $this->assertSame($old, $card->fresh()->ends_on->toDateString());
        $this->assertSame($order->id, $card->fresh()->renewal_order_id);
        $this->assertTrue(\App\Models\MessageLog::where('phone', '0559998887')->where('kind', 'subscription_renewal')->exists(), 'رسالة التجديد للعميل');
        $this->actingAs($this->owner)->get(route('discount-cards.show', $card))->assertOk()->assertSee($order->number);

        // طلب ثانٍ يعيد الطلب المفتوح نفسه
        $this->assertSame($order->id, app(DiscountCards::class)->requestRenewal($card->fresh())->id);
        $this->artisan('discount-cards:renew')->expectsOutput('طلبات تجديد: 0');

        // تأكيد الدفع (StorePayments يستدعي fromOrder): تتجدد البطاقتان ولا تصدر بطاقات جديدة، ومرة واحدة فقط
        $this->assertCount(0, app(DiscountCards::class)->fromOrder($order->fresh()));
        app(DiscountCards::class)->fromOrder($order->fresh());
        $this->assertSame(2, DiscountCard::where('discount_plan_id', $plan->id)->count());
        $this->assertSame(CarbonImmutable::parse($old)->addDay()->addMonthsNoOverflow(1)->subDay()->toDateString(), $card->fresh()->ends_on->toDateString());
    }

    public function test_customer_can_stop_auto_renewal_and_plain_plans_never_renew(): void
    {
        $party = Party::create(['establishment_id' => $this->est->id, 'kind' => 'individual', 'name' => 'هند', 'phone' => '0551110000', 'is_customer' => true]);
        $card = $this->subscription($this->plan(), $party);

        $this->get(route('discount.card', $card->token))->assertOk()->assertSee(__('التجديد التلقائي'))->assertSee(__('إيقاف'));
        $this->post(route('discount.card.auto-renew', $card->token), ['on' => 0])->assertRedirect();
        $this->assertSame([false, false], DiscountCard::where('discount_plan_id', $card->discount_plan_id)->pluck('auto_renew')->all());
        $this->artisan('discount-cards:renew')->expectsOutput('طلبات تجديد: 0');
        $this->assertSame(0, OnlineOrder::whereNotNull('renews_discount_card_id')->count());

        // خطة غير متجددة: لا تجديد تلقائي ولا خيار للعميل
        $plain = $this->subscription($this->plan(false), $party);
        $this->assertFalse($plain->auto_renew);
        $this->get(route('discount.card', $plain->token))->assertOk()->assertDontSee(__('التجديد التلقائي'));
        $this->post(route('discount.card.auto-renew', $plain->token), ['on' => 1])->assertNotFound();
        $this->actingAs($this->owner)->post(route('discount-cards.auto-renew', $plain), ['now' => 1])->assertNotFound();
        $this->actingAs($this->owner)->get(route('discount-cards.network.plans'))->assertOk()->assertSee(__('اشتراك متجدد'));
    }
}
