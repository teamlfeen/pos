<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\GiftCard;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PayRequest;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletPass;
use App\Wallet\ApplePass;
use App\Wallet\Prepaid;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الرصيد المدفوع مسبقًا (TAS-3372): يشحنه العميل من «رصيدي ومكافآتي» بالدفع الإلكتروني، ويُقيَّد على التزام البطاقات، ويدفع به في نقطة البيع */
class PrepaidBalanceTest extends TestCase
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
            'slug' => 'shop-pp', 'name' => 'متجر الرصيد', 'is_active' => true, 'pickup' => true, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment'])->delete();
        GiftCard::query()->delete(); // بيانات الديمو
    }

    private function enable(bool $on = true, float $min = 20, float $max = 500): void
    {
        $this->actingAs($this->owner)->put(route('gift-cards.settings'), ['validity_months' => 12, 'require_pin' => 1, 'design' => 'auto',
            'prepaid_on' => $on ? 1 : 0, 'prepaid_min' => $min, 'prepaid_max' => $max])->assertSessionHasNoErrors();
        auth()->logout();
        $this->est->refresh();
    }

    private function signIn(): Party
    {
        $code = $this->postJson(route('store.login.code', ['shop-pp'], false), ['phone' => '0551112233'])->assertOk()->json('debug_code');
        $this->postJson(route('store.login.verify', ['shop-pp'], false), ['phone' => '0551112233', 'code' => $code])->assertOk();
        $this->postJson(route('store.login.name', ['shop-pp'], false), ['name' => 'سارة العتيبي', 'email' => 'sara@example.com'])->assertOk();

        return Party::where('establishment_id', $this->est->id)->where('phone', '0551112233')->firstOrFail();
    }

    /** يشحن من الصفحة ويدفع ببطاقة في المحاكي */
    private function topUp(float $amount): PayRequest
    {
        $to = $this->post(route('store.balance.top-up', ['shop-pp'], false), ['amount' => $amount])->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');
        $req = PayRequest::latest('id')->firstOrFail();
        $this->assertSame(route('store.lfeen', $req->token), $to);
        $this->get($to)->assertOk()->assertSee('data-balance-link', false)->assertSee('شحن الرصيد');
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::where('pay_request_id', $req->id)->latest('id')->firstOrFail();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]))->assertRedirect(route('store.balance', ['shop-pp']));

        return $req->fresh();
    }

    private function liability(): float
    {
        $a = LedgerAccount::where('establishment_id', $this->est->id)->where('system_key', 'gift_cards')->firstOrFail();

        return $a->natural((float) JournalLine::where('ledger_account_id', $a->id)->sum('debit'), (float) JournalLine::where('ledger_account_id', $a->id)->sum('credit'));
    }

    private function assertBooks(): void
    {
        $this->assertEqualsWithDelta((float) GiftCard::where('establishment_id', $this->est->id)->sum('balance'), $this->liability(), 0.001, 'ح/التزام البطاقات = أرصدة البطاقات');
        JournalEntry::with('lines')->get()->each(fn ($e) => $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, $e->number));
        $code = \Illuminate\Support\Facades\Artisan::call('accounting:check'); $this->assertSame(0, $code, \Illuminate\Support\Facades\Artisan::output());
    }

    public function test_hidden_when_disabled_and_amount_limits_apply(): void
    {
        $this->signIn();
        $this->get(route('store.balance', ['shop-pp'], false))->assertOk()->assertDontSee('data-top-up', false);
        $this->post(route('store.balance.top-up', ['shop-pp'], false), ['amount' => 100])->assertSessionHasErrors(['amount' => 'شحن الرصيد غير متاح الآن.']);
        $this->assertNull(WalletPass::for(Party::where('phone', '0551112233')->firstOrFail())->content()['topup_url']);

        $this->enable();
        $this->get(route('store.balance', ['shop-pp'], false))->assertOk()->assertSee('data-top-up', false)->assertSee('شحن الرصيد')
            ->assertDontSee('data-empty', false)->assertSee('من 20.00 إلى 500.00');
        $this->post(route('store.balance.top-up', ['shop-pp'], false), ['amount' => 10])->assertSessionHasErrors(['amount' => 'مبلغ الشحن بين 20 و500.']);
        $this->post(route('store.balance.top-up', ['shop-pp'], false), ['amount' => 600])->assertSessionHasErrors('amount');
        $this->assertSame(0, PayRequest::where('purpose', 'topup')->count());

        // بلا دفع إلكتروني في المتجر: لا شحن
        $this->store->update(['payments_status' => null]);
        $this->get(route('store.balance', ['shop-pp'], false))->assertOk()->assertDontSee('data-top-up', false);
    }

    public function test_top_up_issues_a_prepaid_card_posts_to_the_liability_and_pays_at_the_pos(): void
    {
        $this->enable();
        $party = $this->signIn();
        $req = $this->topUp(150);

        $card = GiftCard::where('party_id', $party->id)->sole();
        $this->assertSame(['prepaid', 'active', '150.00', null, null], [$card->type, $card->status, $card->balance, $card->pin, $card->expires_on]);
        $this->assertSame(['paid', $card->id], [$req->status, $req->gift_card_id]);
        $this->assertFalse($req->pendingSale());
        $this->assertSame(0, \App\Models\Invoice::where('party_id', $party->id)->count()); // لا فاتورة: الشحن التزام لا بيع
        $this->assertEqualsWithDelta(150, $this->liability(), 0.001);
        $this->assertBooks();

        // الشحن الثاني على البطاقة نفسها
        $this->topUp(50);
        $this->assertSame(1, GiftCard::where('party_id', $party->id)->count());
        $this->assertSame('200.00', $card->fresh()->balance);
        $this->assertSame(['issue', 'topup'], $card->transactions()->pluck('type')->all());
        $this->get(route('store.balance', ['shop-pp'], false))->assertOk()->assertSee('data-prepaid', false)->assertSee('200.00');

        // منفصل عن بطاقات الرصيد الأخرى في المحفظة الموحدة
        $mine = \App\Wallet\CustomerWallet::card($party->fresh()->setRelation('establishment', $this->est), $this->store);
        $this->assertSame([200.0, null], [$mine['prepaid'], $mine['balance']]);

        // نقطة البيع: رقم البطاقة على العميل، والدفع بها بلا رمز سري ولو طلبه الإعداد للبطاقات الأخرى
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('data-prepaid="'.$card->code.'"', false);
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->register->location_id)->where('quantity', '>=', 5)->pluck('product_id'))->firstOrFail();
        $product->update(['price' => 115]);
        $this->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'party_id' => $party->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'payments' => [['method' => 'gift_card', 'amount' => 115, 'gift_card' => $card->code]]])->assertCreated();
        $this->assertSame('85.00', $card->fresh()->balance);
        $this->assertBooks();
    }

    public function test_the_wallet_pass_offers_add_to_balance_and_a_stale_link_is_refunded(): void
    {
        $this->enable();
        $party = $this->signIn();
        $content = WalletPass::for($party)->content();
        $this->assertSame(route('store.balance', ['shop-pp']).'#top-up', $content['topup_url']);
        $this->assertContains('addToBalance', array_column(ApplePass::featuredActions(WalletPass::for($party), $content), 'type'));

        // رابط قديم أُلغي بشحن جديد: دفعته لا تُقبل (false = استرداد)
        $this->post(route('store.balance.top-up', ['shop-pp'], false), ['amount' => 40])->assertRedirect();
        $old = PayRequest::latest('id')->firstOrFail();
        $this->post(route('store.balance.top-up', ['shop-pp'], false), ['amount' => 60])->assertRedirect();
        $this->assertSame('cancelled', $old->fresh()->status);
        $p = new OnlinePayment(['amount' => 40, 'establishment_id' => $this->est->id]);
        $this->assertFalse(Prepaid::paid($old->fresh(), $p));
        $this->assertSame(0, GiftCard::where('party_id', $party->id)->count());

        // يُطفأ الإعداد: لا زر
        $this->enable(false);
        $this->assertNull(WalletPass::for($party)->content()['topup_url']);
    }

    public function test_checkout_pays_from_the_balance_and_the_invoice_redeems_it(): void
    {
        $this->enable();
        $party = $this->signIn();
        $this->topUp(100);
        $card = GiftCard::where('party_id', $party->id)->sole();
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->where('is_active', true)
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->register->location_id)->where('quantity', '>=', 10)->pluck('product_id'))->firstOrFail();
        $product->update(['price' => 30]);
        $this->get(route('store.checkout', ['shop-pp'], false))->assertOk()->assertSee('data-balance-option', false)->assertSee('المتاح 100.00');
        $order = fn (int $qty, array $more = []) => \App\Models\OnlineOrder::findOrFail(\App\Models\OnlineOrder::where('number', $this->postJson(route('store.order', ['shop-pp'], false),
            ['fulfilment' => 'pickup', 'consent' => 1, 'use_balance' => 1, 'items' => [['product_id' => $product->id, 'quantity' => $qty]]] + $more)->assertCreated()->json('number'))->value('id'));

        // الرصيد يغطي الطلب كله: لا دفع ولا تحصيل، والمبلغ محجوز لا مخصوم
        $a = $order(1);
        $this->assertSame(['new', null, $card->id, $a->total], [$a->status, $a->payment_method, $a->gift_card_id, $a->balance_used]);
        $this->assertTrue($a->settledUpfront());
        $this->assertSame('100.00', $card->fresh()->balance);
        $left = round(100 - (float) $a->total, 2);
        $this->assertEqualsWithDelta($left, Prepaid::available($party)[1], 0.001);

        // لا يغطي الطلب الثاني: الباقي عند الاستلام
        $b = $order(3, ['payment' => 'on_delivery']);
        $this->assertEqualsWithDelta($left, (float) $b->balance_used, 0.001);
        $this->assertEqualsWithDelta((float) $b->total - $left, $b->dueOnDelivery(), 0.001);
        $this->assertFalse($b->settledUpfront());
        $this->assertSame(0.0, Prepaid::available($party)[1]);
        // نفد المتاح: طلب ثالث بالرصيد لا يحجز شيئًا
        $this->assertSame('0.00', $order(1, ['payment' => 'on_delivery'])->balance_used);

        // الفوترة تخصم من البطاقة بقيدها: الأول بلا تحصيل، والثاني بالباقي نقدًا
        $due = number_format($b->dueOnDelivery(), 2);
        // صفحة العميل: من رصيدك والمتبقي عند الاستلام، والمغطى كله «مدفوع من الرصيد»
        $this->get(route('store.track', $b->public_token, false))->assertOk()->assertSee('data-track-balance', false)
            ->assertSeeInOrder(['data-track-due', 'المتبقي عند الاستلام', $due], false);
        $this->get(route('store.track', $a->public_token, false))->assertOk()->assertDontSee('data-track-due', false)->assertSee('مدفوع من الرصيد');
        // صفحة التاجر: المطلوب تحصيله بعد الرصيد لا الإجمالي (إعادة المراجع)
        $this->actingAs($this->owner)->get(route('online-orders.show', $b))->assertOk()->assertSee('data-order-balance', false)
            ->assertSee('data-order-balance-used', false)->assertSeeInOrder(['المطلوب تحصيله', 'data-order-due', $due], false);
        $this->get(route('online-orders.show', $a))->assertOk()->assertSeeInOrder(['المطلوب تحصيله', 'data-order-due>0.00'], false);
        $this->postJson(route('online-orders.invoice', $a), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'online', 'amount' => (float) $a->total]]])->assertCreated();
        $this->assertEqualsWithDelta($left, (float) $card->fresh()->balance, 0.001);
        $this->postJson(route('online-orders.invoice', $b), ['cash_register_id' => $this->register->id,
            'payments' => [['method' => 'online', 'amount' => $left], ['method' => 'cash', 'amount' => $b->dueOnDelivery()]]])->assertCreated();
        $this->assertSame(['0.00', 'redeemed'], [$card->fresh()->balance, $card->fresh()->status]);
        $this->assertSame(['gift_card', 'cash'], \App\Models\Invoice::findOrFail($b->fresh()->invoice_id)->payments()->orderBy('id')->pluck('method')->all());
        $this->assertBooks();
    }
}
