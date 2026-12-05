<?php

namespace Tests\Feature;

use App\Accounting\LedgerAudit;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\GiftCard;
use App\Models\LoyaltyTransaction;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PointCashout;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Loyalty;
use App\Services\ReferralCashouts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تحويل نقاط الإحالة إلى مال: رصيد شراء فوري أو سحب نقدي يعتمده التاجر (متابعة TAS-2974) */
class ReferralCashoutTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $product;

    private OnlineStore $store;

    private Party $referrer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        DB::table('stock_levels')->update(['quantity' => 500]);
        Promotion::query()->delete();
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        $this->product = Product::where('type', 'stock')->whereDoesntHave('units')->whereDoesntHave('branchPrices')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->register->location_id)->pluck('product_id'))->first();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id,
            'location_id' => $this->register->location_id, 'slug' => 'co-shop', 'name' => 'متجر', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        $this->referrer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'أحمد محمد', 'phone' => '+966501230000']);
        $this->program();
    }

    private function program(array $referral = []): void
    {
        $est = $this->owner->establishment->fresh();
        $loyalty = array_merge($est->settings['loyalty'] ?? [], ['enabled' => true, 'earn_rate' => 1, 'point_value' => 0.05,
            'referral' => $referral + ['on' => true, 'reward' => 'fixed', 'points' => 600, 'cashout' => true, 'cashout_to' => 'both', 'cashout_value' => 0.1, 'cashout_min' => 500]]);
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => $loyalty])]);
    }

    /** عميل جديد يطلب برمز المحيل ويكتمل طلبه: 600 نقطة إحالة */
    private function earnReferral(string $phone = '+966 55 000 1111'): void
    {
        auth()->logout();
        $this->flushSession();
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة خالد', 'phone' => $phone, 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'referral_code' => $this->referrer->code])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => 99999]]])->assertCreated();
    }

    private function asCustomer(): static
    {
        auth()->logout();

        return $this->withSession(['store_customer.'.$this->store->establishment_id.'.id' => $this->referrer->id]);
    }

    private function auditOk(): void
    {
        // المخزون خارج الاختبار (setUp يرفع الكميات مباشرة)
        $failed = collect(LedgerAudit::run($this->owner->establishment_id))->where('ok', false)->where('key', '!=', 'inventory')->pluck('label')->all();
        $this->assertSame([], $failed, 'الدفاتر تطابق الأرصدة');
        $this->assertEqualsWithDelta(Loyalty::liability($this->owner->establishment_id), -$this->balance('2108'), 0.01, 'التزام النقاط في الدفاتر = قيمة النقاط القائمة');
    }

    /** رصيد حساب (مدين − دائن) */
    private function balance(string $code): float
    {
        return (float) DB::table('journal_lines')->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('ledger_accounts.establishment_id', $this->owner->establishment_id)->where('ledger_accounts.code', $code)->sum(DB::raw('debit - credit'));
    }

    public function test_store_credit_is_instant_and_balances_the_books(): void
    {
        $this->earnReferral();
        $this->assertSame(600, ReferralCashouts::available($this->referrer->fresh()));

        $this->asCustomer()->get(route('store.orders', $this->store->slug))->assertOk()->assertSee('data-cashout', false)->assertSee('60.00');
        $expense = $this->balance('5223');
        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'credit', 'points' => 500])->assertRedirect();

        $c = PointCashout::firstOrFail();
        $this->assertSame(['paid', 500, '50.00'], [$c->status, $c->points, $c->amount]);
        $card = GiftCard::findOrFail($c->gift_card_id);
        $this->assertSame(['credit', '50.00', $this->referrer->id], [$card->type, $card->balance, $card->party_id]);
        $this->assertSame(100, $this->referrer->fresh()->loyalty_points);
        $this->assertSame(-500, LoyaltyTransaction::where('party_id', $this->referrer->id)->where('type', 'cashout')->value('points'));
        $this->assertSame(100, ReferralCashouts::available($this->referrer->fresh()), 'الباقي من نقاط الإحالة');
        $this->auditOk();
        // مصروف الولاء: يُعكس بقيمة النقاط في الالتزام (500 × 0.05) ويُحمّل بالرصيد المصروف (50)
        $this->assertEqualsWithDelta(-25 + 50, $this->balance('5223') - $expense, 0.01);

        $this->actingAs($this->owner)->get(route('loyalty.index'))->assertOk()->assertSee('id="cashouts"', false)->assertSee($card->code);
    }

    public function test_purchase_points_never_turn_into_money(): void
    {
        app(Loyalty::class)->adjust($this->referrer, 5000, 'هدية', $this->owner);
        $this->assertSame(0, ReferralCashouts::available($this->referrer->fresh()));
        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'credit', 'points' => 500])->assertSessionHasErrors('points');
        $this->assertSame(0, PointCashout::count());

        // نقاط الإحالة تتحول ولو كان الرصيد أكبر منها
        $this->earnReferral();
        $this->assertSame(600, ReferralCashouts::available($this->referrer->fresh()));
        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'credit', 'points' => 700])->assertSessionHasErrors('points');
        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'credit', 'points' => 400])->assertSessionHasErrors('points'); // أقل من الحد
    }

    public function test_cash_request_waits_for_the_merchant_who_pays_it_from_a_register(): void
    {
        $this->earnReferral();
        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'cash', 'points' => 600, 'iban' => 'sa03 8000 0000 6080 1016 7519', 'holder' => 'أحمد محمد'])->assertRedirect();
        $c = PointCashout::firstOrFail();
        $this->assertSame(['pending', 'SA0380000000608010167519', '60.00'], [$c->status, $c->iban, $c->amount]);
        $this->assertSame(600, $this->referrer->fresh()->loyalty_points, 'النقاط تُخصم عند الدفع لا عند الطلب');
        $this->assertSame(0, ReferralCashouts::available($this->referrer->fresh()));
        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'cash', 'points' => 500])->assertSessionHasErrors('points');
        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'cash', 'points' => 500, 'iban' => 'SA12'])->assertSessionHasErrors('iban');

        $this->actingAs($this->owner)->get(route('loyalty.index'))->assertOk()->assertSee('SA03 8000');
        $this->actingAs($this->owner)->post(route('loyalty.cashouts.pay', $c), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertRedirect();

        $c->refresh();
        $this->assertSame('paid', $c->status);
        $this->assertSame(0, $this->referrer->fresh()->loyalty_points);
        $m = CashMovement::findOrFail($c->cash_movement_id);
        $this->assertSame(['out', 'loyalty_cashout', '60.00', $this->referrer->id], [$m->direction, $m->category, $m->amount, $m->party_id]);
        $this->auditOk();
        // دفع مرة ثانية مرفوض
        $this->actingAs($this->owner)->post(route('loyalty.cashouts.pay', $c), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasErrors('cashout');
    }

    public function test_reject_and_cancel_keep_the_points_and_only_the_owner_cancels(): void
    {
        $this->earnReferral();
        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'cash', 'points' => 500]);
        $c = PointCashout::firstOrFail();
        $this->actingAs($this->owner)->post(route('loyalty.cashouts.reject', $c), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->owner)->post(route('loyalty.cashouts.reject', $c), ['reason' => 'الآيبان ناقص'])->assertRedirect();
        $this->assertSame(['rejected', 'الآيبان ناقص'], [$c->fresh()->status, $c->fresh()->reject_reason]);
        $this->assertSame(600, $this->referrer->fresh()->loyalty_points);
        $this->assertSame(600, ReferralCashouts::available($this->referrer->fresh()));
        $this->asCustomer()->get(route('store.orders', $this->store->slug))->assertOk()->assertSee('الآيبان ناقص');

        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'cash', 'points' => 500]);
        $again = PointCashout::latest('id')->first();
        $other = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'غيره', 'phone' => '+966509990000']);
        auth()->logout();
        $this->withSession(['store_customer.'.$this->store->establishment_id.'.id' => $other->id])
            ->post(route('store.cashout.cancel', [$this->store->slug, $again->public_id]))->assertNotFound();
        $this->asCustomer()->post(route('store.cashout.cancel', [$this->store->slug, $again->public_id]))->assertRedirect();
        $this->assertSame('cancelled', $again->fresh()->status);
    }

    public function test_pay_refuses_when_points_were_spent_meanwhile(): void
    {
        $this->earnReferral();
        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'cash', 'points' => 600]);
        app(Loyalty::class)->adjust($this->referrer->fresh(), -200, 'استبدال', $this->owner);
        $c = PointCashout::firstOrFail();
        $this->actingAs($this->owner)->post(route('loyalty.cashouts.pay', $c), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasErrors('cashout');
        $this->assertSame('pending', $c->fresh()->status);
        $this->assertSame(0, CashMovement::where('category', 'loyalty_cashout')->count());
    }

    public function test_merchant_settings_limit_the_kinds_and_switch_it_off(): void
    {
        $this->actingAs($this->owner)->put(route('loyalty.referral'), ['on' => 1, 'reward' => 'fixed', 'points' => 600, 'cashout' => 1, 'cashout_to' => 'credit', 'cashout_value' => '', 'cashout_min' => 300])->assertRedirect();
        $s = \App\Services\Referrals::settings($this->owner->establishment->fresh());
        $this->assertSame([true, 'credit', 0.0, 300], [$s['cashout'], $s['cashout_to'], $s['cashout_value'], $s['cashout_min']]);
        $this->assertSame(0.05, ReferralCashouts::unit($this->owner->establishment->fresh()), 'الفارغ = قيمة النقطة في البرنامج');

        $this->earnReferral();
        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'cash', 'points' => 300])->assertSessionHasErrors('kind');
        $this->asCustomer()->get(route('store.orders', $this->store->slug))->assertOk()->assertSee('رصيد شراء فوري')->assertDontSee('سحب نقدي أو تحويل بنكي');

        $this->actingAs($this->owner)->put(route('loyalty.referral'), ['on' => 1, 'reward' => 'fixed', 'points' => 600, 'cashout' => 0])->assertRedirect();
        $this->asCustomer()->get(route('store.orders', $this->store->slug))->assertOk()->assertDontSee('data-cashout', false);
        $this->asCustomer()->post(route('store.cashout', $this->store->slug), ['kind' => 'credit', 'points' => 300])->assertSessionHasErrors('points');
    }
}
