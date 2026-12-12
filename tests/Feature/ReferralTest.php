<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\LoyaltyTransaction;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\Referrals;
use App\Services\ReturnService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الإحالة بالعمولة: بطاقة العميل أو رمزه أو رابطه في المتجر الإلكتروني يكسب صاحبها نقاطًا (TAS-2974) */
class ReferralTest extends TestCase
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
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // طلبات كثيرة من الجهاز نفسه في الاختبار
        DB::table('stock_levels')->update(['quantity' => 500]);
        Promotion::query()->delete();
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        $this->product = Product::where('type', 'stock')->whereDoesntHave('units')->whereDoesntHave('branchPrices')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->register->location_id)->pluck('product_id'))->first();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id,
            'location_id' => $this->register->location_id, 'slug' => 'ref-shop', 'name' => 'متجر', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        $this->referrer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'أحمد محمد العلي', 'phone' => '+966501230000']);
        $this->program();
    }

    private function program(array $referral = []): void
    {
        $est = $this->owner->establishment->fresh();
        $loyalty = array_merge($est->settings['loyalty'] ?? [], ['enabled' => true, 'earn_rate' => 1, 'point_value' => 0.05,
            'referral' => $referral + ['on' => true, 'reward' => 'fixed', 'points' => 100, 'new_bonus' => 0, 'monthly_cap' => 0, 'min_order' => 0]]);
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => $loyalty])]);
    }

    private function order(string $phone, ?string $code = null, int $qty = 1, array $cookies = []): OnlineOrder
    {
        auth()->logout();
        $req = $cookies ? $this->withCredentials()->withCookies($cookies) : $this;
        $req->postJson(route('store.order', $this->store->slug), array_filter(['name' => 'سارة خالد', 'phone' => $phone, 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]], 'referral_code' => $code]))->assertCreated();

        return OnlineOrder::latest('id')->first();
    }

    private function complete(OnlineOrder $order): Invoice
    {
        $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => 99999]]])->assertCreated();

        return Invoice::where('online_order_id', $order->id)->first();
    }

    private function referralPoints(): int
    {
        return (int) LoyaltyTransaction::where('party_id', $this->referrer->id)->whereIn('type', ['referral', 'referral_reverse'])->sum('points');
    }

    public function test_card_number_attaches_the_new_customer_and_rewards_only_when_the_order_completes(): void
    {
        $this->program(['new_bonus' => 20]);
        $order = $this->order('+966 55 000 1111', $this->referrer->code);
        $buyer = Party::find($order->party_id);
        $this->assertSame($this->referrer->id, $order->referrer_party_id);
        $this->assertSame($this->referrer->id, $buyer->referred_by_id);
        $this->assertSame(0, $this->referralPoints(), 'لا نقاط عند إنشاء الطلب');

        $this->complete($order);
        $tx = LoyaltyTransaction::where('party_id', $this->referrer->id)->where('type', 'referral')->first();
        $this->assertSame(100, $tx->points);
        $this->assertSame($order->id, $tx->online_order_id);
        $this->assertNull($tx->invoice_id);
        $this->assertSame('من سارة خ.', $tx->note);
        $this->assertSame(100, $this->referrer->fresh()->loyalty_points);
        $this->assertSame(100, $order->fresh()->referral_points);
        $this->assertSame(20, (int) LoyaltyTransaction::where('party_id', $buyer->id)->where('type', 'referral_bonus')->sum('points'));
        // قيد مستقل: مصروف الولاء ↔ التزام النقاط
        $this->assertTrue(DB::table('journal_entries')->where('source_type', $tx->getMorphClass())->where('source_id', $tx->id)->exists());

        // النقاط الثابتة عن العميل الجديد مرة واحدة: طلبه الثاني (بلا رمز) يبقى للمحيل ولا يكسب
        $second = $this->order('+966 55 000 1111');
        $this->assertSame($this->referrer->id, $second->referrer_party_id);
        $this->complete($second);
        $this->assertSame(100, $this->referralPoints());
    }

    public function test_referral_link_cookie_and_percentage_of_orders_within_the_period(): void
    {
        $this->program(['reward' => 'period_pct', 'pct' => 10, 'days' => 30]);
        $code = Referrals::codeFor($this->referrer);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $code);
        $this->get(route('store.show', $this->store->slug).'?r='.strtolower($code))->assertOk()->assertCookie('rref_'.$this->store->id);

        $first = $this->order('+966 55 000 2222', null, 2, ['rref_'.$this->store->id => $code]);
        $this->assertSame($this->referrer->id, $first->referrer_party_id);
        $this->complete($first);
        $expected = (int) floor(round((float) $first->subtotal * 0.10 / 0.05, 4));
        $this->assertSame($expected, $this->referralPoints());

        // داخل المدة: طلبه التالي يكسب أيضًا، وبعدها لا
        $this->complete($this->order('+966 55 000 2222'));
        $this->assertSame($expected + (int) floor(round((float) $first->subtotal / 2 * 0.10 / 0.05, 4)), $this->referralPoints());
        Party::whereKey($first->party_id)->update(['referred_at' => now()->subDays(31)]);
        $before = $this->referralPoints();
        $this->complete($this->order('+966 55 000 2222'));
        $this->assertSame($before, $this->referralPoints());
    }

    public function test_own_card_existing_customer_and_unknown_code_are_refused(): void
    {
        // التحقق في صفحة الدفع: الاسم مختصرًا، أو سبب الرفض
        $this->postJson(route('store.referral', $this->store->slug), ['code' => strtolower($this->referrer->code)])->assertOk()->assertJson(['ok' => true, 'name' => 'أحمد ع.']);
        $this->postJson(route('store.referral', $this->store->slug), ['code' => 'ZZZ999'])->assertStatus(422)->assertJson(['ok' => false]);
        $link = Referrals::link($this->referrer);
        $this->assertStringContainsString('?r='.$this->referrer->fresh()->referral_code, $link);
        $this->postJson(route('store.referral', $this->store->slug), ['code' => $link])->assertOk()->assertJson(['code' => $this->referrer->fresh()->referral_code]);

        $est = $this->owner->establishment;
        $this->assertFalse(Referrals::check($est, $this->referrer->code, $this->referrer)['ok']);

        // صاحب البطاقة يطلب ببطاقته: لا إسناد
        $own = $this->order($this->referrer->phone, $this->referrer->code);
        $this->assertNull($own->referrer_party_id);

        // عميل له طلب مكتمل سابق ليس جديدًا: لا إسناد، والرمز غير الصالح لا يوقف الطلب
        $this->complete($this->order('+966 55 000 3333'));
        $again = $this->order('+966 55 000 3333', $this->referrer->code);
        $this->assertNull($again->referrer_party_id);
        $this->assertNull($this->order('+966 55 000 4444', 'NOPE99')->referrer_party_id);

        // البرنامج موقوف: لا إسناد
        $this->program(['on' => false]);
        $this->assertNull($this->order('+966 55 000 5555', $this->referrer->code)->referrer_party_id);
        $this->assertSame(0, $this->referralPoints());
    }

    public function test_monthly_cap_cancel_and_return_take_points_back_from_the_card_owner(): void
    {
        $this->program(['monthly_cap' => 150]);
        $a = $this->order('+966 55 000 6666', $this->referrer->code);
        $b = $this->order('+966 55 000 7777', $this->referrer->code);
        $c = $this->order('+966 55 000 8888', $this->referrer->code);

        // الإلغاء قبل الاكتمال لا يمنح شيئًا
        app(OnlineOrderService::class)->cancel($c, 'تجربة', $this->owner);
        $this->assertSame(0, $this->referralPoints());

        $invoice = $this->complete($a);
        $this->complete($b);
        $this->assertSame(150, $this->referralPoints(), 'الحد الشهري 150');

        // المرتجع الكامل يسحب مكافأة طلبه من صاحب البطاقة نفسه
        $invoice->load('items');
        app(ReturnService::class)->create($invoice, $this->register, ['items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash']], $this->owner);
        $rev = LoyaltyTransaction::where('party_id', $this->referrer->id)->where('type', 'referral_reverse')->first();
        $this->assertSame(-100, $rev->points);
        $this->assertSame($a->id, $rev->online_order_id);
        $this->assertSame(50, $this->referrer->fresh()->loyalty_points);
    }

    public function test_loyalty_page_saves_referral_settings_and_lists_referrers(): void
    {
        $this->complete($this->order('+966 55 000 9999', $this->referrer->code));
        $this->actingAs($this->owner)->put(route('loyalty.referral'), ['on' => 1, 'reward' => 'first_pct', 'points' => 0, 'pct' => 7.5, 'days' => 60, 'new_bonus' => 10, 'monthly_cap' => 500, 'min_order' => 20])
            ->assertSessionHasNoErrors();
        $s = Referrals::settings($this->owner->establishment->fresh());
        $this->assertSame('first_pct', $s['reward']);
        $this->assertEquals(7.5, $s['pct']);
        $this->assertSame(500, $s['monthly_cap']);
        $this->assertTrue(\App\Services\Loyalty::settings($this->owner->establishment->fresh())['enabled'], 'قواعد الولاء لم تتغير');

        $this->put(route('loyalty.referral'), ['on' => 1, 'reward' => 'bad'])->assertSessionHasErrors('reward');
        $this->get(route('loyalty.index'))->assertOk()->assertSee('أحمد محمد العلي')->assertSee(__('برنامج الإحالة'));
    }

    public function test_checkout_offers_the_card_field_and_the_card_page_shares_the_code(): void
    {
        auth()->logout();
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee(__('لديك بطاقة عميل أو رمز إحالة؟'))->assertSee('store-scan');
        // رابط الإحالة يملأ الحقل باسم صاحبه
        $code = Referrals::codeFor($this->referrer);
        $this->withCookie('rref_'.$this->store->id, $code)->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('value="'.$code.'"', false)->assertSee('أحمد ع.');

        $pass = \App\Models\WalletPass::for($this->referrer);
        $this->get($pass->publicUrl())->assertOk()->assertSee($code)->assertSee('wa.me/?text=', false)->assertSee(__('ادعُ أصدقاءك واكسب نقاطًا'));

        // البرنامج موقوف: لا حقل ولا مشاركة
        $this->program(['on' => false]);
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee(__('لديك بطاقة عميل أو رمز إحالة؟'));
        $this->get($pass->publicUrl())->assertOk()->assertDontSee(__('ادعُ أصدقاءك واكسب نقاطًا'));
    }
}
