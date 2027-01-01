<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerDeposit;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\User;
use App\Services\BranchChannels;
use App\Services\OnlineOrderService;
use App\Services\PrepaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «طلب جديد» يدوي في طلبات المتجر (TAS-3924): بمستوى نقطة البيع، ويدخل مراحل المتجر وتصدر فاتورته عند التسليم */
class ManualStoreOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'manual-shop', 'name' => 'متجر الطلبات', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'min_order' => 500, 'delivery_fee' => 15]);
        // صنف له رصيد بقيده في موقع المتجر، ليبقى فحص الدفاتر متوازنًا
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->where('quantity', '>=', 10)->pluck('product_id'))->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null, 'no_discount' => false, 'min_price' => null]);
    }

    private function data(array $more = []): array
    {
        return $more + [
            'online_store_id' => $this->store->id, 'name' => 'خالد سالم', 'phone' => '0551234567', 'fulfilment' => 'pickup', 'payment' => 'later',
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'discount' => 10]],
        ];
    }

    public function test_staff_order_with_line_and_order_discounts_enters_the_store_stages_and_is_invoiced_at_its_price(): void
    {
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data(['order_discount' => 20, 'notes' => 'يتصل قبل الحضور']))->assertRedirect()->assertSessionHas('status');
        $order = OnlineOrder::with('items')->latest('id')->firstOrFail();

        // 2 × 100 − 10 على السطر − 20 على الطلب، ولا يُفرض الحد الأدنى للطلب في المتجر (500)
        $this->assertEquals(170, $order->total);
        $this->assertSame('new', $order->status);
        $this->assertSame($this->owner->id, $order->created_by);
        $this->assertSame('خالد سالم', $order->customer_name);
        $this->assertNotNull($order->party_id);
        $this->assertEquals(30, $order->items->sole()->discount);

        $this->get(route('online-orders.index'))->assertOk()->assertSee($order->number);
        $invoice = app(OnlineOrderService::class)->invoice($order, $this->register, [['method' => 'cash', 'amount' => 170]], $this->owner);
        $this->assertEquals(170, $invoice->total);
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_paying_now_with_several_methods_is_a_customer_deposit_deducted_from_the_order_invoice(): void
    {
        $bank = \App\Models\FinancialAccount::where('establishment_id', $this->owner->establishment_id)->where('type', 'bank')->where('is_active', true)->firstOrFail();
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data([
            'fulfilment' => 'delivery', 'address' => 'حي النرجس، شارع 12', 'delivery_fee' => 20, 'payment' => 'now',
            'payments' => [['method' => 'cash', 'amount' => 50], ['method' => 'transfer', 'amount' => 30, 'financial_account_id' => $bank->id, 'reference' => 'TR-77']],
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $order = OnlineOrder::latest('id')->firstOrFail();

        $this->assertEquals(210, $order->total); // 190 + توصيل 20 حدده الموظف
        $this->assertEquals(80, $order->deposit_paid);
        $this->assertEquals(130, $order->dueOnDelivery());
        $this->assertSame(2, CustomerDeposit::where('party_id', $order->party_id)->count());

        $invoice = app(OnlineOrderService::class)->invoice($order, $this->register, [['method' => 'cash', 'amount' => 130]], $this->owner);
        $this->assertEquals(210, $invoice->total);
        $this->assertEquals(210, $invoice->paid);
        $this->assertEquals(80, $invoice->payments()->where('method', 'deposit')->sum('amount'));
        $this->assertEquals(0, app(PrepaymentService::class)->available($order->party));
    }

    public function test_fully_paid_order_in_a_store_only_branch_takes_the_payment_on_the_channel_register_and_closes_without_collection(): void
    {
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['store']), 'site_type' => 'cloud']);
        BranchChannels::forget();
        RegisterSession::whereNull('closed_at')->update(['closed_at' => now()]);

        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data(['payment' => 'now', 'payments' => [['method' => 'cash', 'amount' => 190]]]))->assertSessionHasNoErrors();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertTrue($order->settledUpfront());
        $this->assertTrue((bool) CashRegister::withoutGlobalScope(CashRegister::CHANNEL)->find(CustomerDeposit::where('party_id', $order->party_id)->sole()->cash_register_id)->is_channel);

        $this->post(route('online-orders.action', [$order, 'complete']))->assertSessionHas('status');
        $this->assertEquals(190, Invoice::where('online_order_id', $order->id)->sole()->total);
    }

    public function test_payment_link_waits_for_the_customer_to_pay(): void
    {
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data(['payment' => 'link']))->assertSessionHasErrors('payment');
        $this->assertSame(0, OnlineOrder::count());

        $this->store->update(['addons' => ['store_online_payment', 'store_lfeen_pay'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_lfeen_pay'])->delete();
        $this->post(route('online-orders.store'), $this->data(['payment' => 'link']))->assertRedirect();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertSame('pending_payment', $order->status);
        $this->assertSame('merchant', PayRequest::where('online_order_id', $order->id)->sole()->source);
    }

    public function test_the_pickup_branch_is_one_of_the_users_branches(): void
    {
        // تصحيح حسن #12: الموظف يطلب من فروعه فقط، والمالك من أي فرع. فرع خارج فروع المستخدم مرفوض، والصفحة تمرّر فروعه لقائمة الاستلام
        $other = \App\Models\Branch::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'فرع خارجي', 'code' => 'X12', 'is_active' => true]);
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->assertNotContains($other->id, $cashier->branchIds()->all());
        $this->actingAs($cashier)->post(route('online-orders.store'), $this->data(['pickup_branch_id' => $other->id]))->assertSessionHasErrors('pickup_branch_id');
        $this->assertContains($other->id, $this->owner->branchIds()->all());
        $this->actingAs($this->owner)->get(route('online-orders.create'))->assertOk()->assertSee('"myBranches":', false);
        $this->assertSame(0, OnlineOrder::count());
    }

    public function test_discounts_follow_the_user_limit_and_final_price_products(): void
    {
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        $cashier->roleModel?->update(['max_discount_percent' => 5]);
        $this->actingAs($cashier)->post(route('online-orders.store'), $this->data(['items' => [['product_id' => $this->product->id, 'quantity' => 1, 'discount' => 20]]]))->assertSessionHasErrors('items');

        $this->product->update(['no_discount' => true]);
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data())->assertSessionHasErrors('items');
        $this->post(route('online-orders.store'), $this->data(['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'order_discount' => 5]))->assertSessionHasErrors('order_discount');
        $this->assertSame(0, OnlineOrder::count());
    }

    public function test_preview_prices_like_the_order_and_delivery_needs_an_address(): void
    {
        $this->actingAs($this->owner)->postJson(route('online-orders.manual.preview'), $this->data(['order_discount' => 20, 'fulfilment' => 'delivery']))
            ->assertOk()->assertJsonPath('totals.total', 170)->assertJsonPath('totals.fee', 0)->assertJsonPath('totals.discount', 30);
        // رسوم المتجر تُضاف بعد العنوان فقط، لا قبله (مراجعة TAS-4033)
        $this->postJson(route('online-orders.manual.preview'), $this->data(['order_discount' => 20, 'fulfilment' => 'delivery', 'new_address' => ['city' => 'الرياض', 'street' => 'شارع العليا']]))
            ->assertOk()->assertJsonPath('totals.total', 185)->assertJsonPath('totals.fee', 15);
        $this->post(route('online-orders.store'), $this->data(['fulfilment' => 'delivery']))->assertSessionHasErrors('address');
    }

    public function test_payment_link_is_offered_when_only_the_pos_payment_link_is_enabled(): void
    {
        // مراجعة TAS-4033: إضافة LFEEN Pay للمتجر موقوفة، ورابط الدفع في نقطة البيع مفعّل، فـ«رابط دفع» متاح للموظف ببطاقاته
        $this->store->update(['addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $lfeen = app(\App\Services\LfeenPay::class);
        $this->assertFalse($lfeen->on($this->store->fresh()));
        $this->assertTrue($lfeen->forStaff($this->store->fresh()));
        $this->actingAs($this->owner)->get(route('online-orders.create'))->assertOk()->assertSee('"link":true', false);

        $this->post(route('online-orders.store'), $this->data(['payment' => 'link']))->assertRedirect()->assertSessionHasNoErrors();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $req = PayRequest::where('online_order_id', $order->id)->sole();
        $this->assertSame('merchant', $req->source);
        auth()->logout();
        $this->get(route('store.lfeen', ['token' => $req->token, 'choose' => 1]))->assertOk()->assertSee('data-pay-methods', false);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect()->assertSessionMissing('error');
        // العميل لا يرسل رابطًا من طلبه ما دامت الإضافة موقوفة
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $lfeen->create($order->fresh(), 'customer');
    }

    public function test_payment_link_is_refused_when_the_pos_payment_link_is_also_off(): void
    {
        $this->store->update(['addons' => ['store_online_payment'], 'payments_status' => 'approved', 'payment_settings' => ['pos_link' => ['on' => false]]]);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $this->assertFalse(app(\App\Services\LfeenPay::class)->forStaff($this->store->fresh()));
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data(['payment' => 'link']))->assertSessionHasErrors('payment');
        $this->assertSame(0, OnlineOrder::count());
    }

    public function test_new_order_is_a_full_page_like_the_pos_with_pickup_and_delivery(): void
    {
        $this->actingAs($this->owner)->get(route('online-orders.index'))->assertOk()->assertSee(route('online-orders.create'), false);
        $this->get(route('online-orders.create'))->assertOk()
            ->assertSee('moScan', false)->assertSee(__('الطلب فارغ'))->assertSee(__('طريقة الاستلام'))->assertSee(__('طريقة التوصيل'))->assertSee(__('إنشاء الطلب'))
            // تصحيح حسن #10: نافذة الدفع كنافذة نقطة البيع (منتقي الطريقة، وفئات النقد والباقي)، ولا زر مساعدة عائم كنقطة البيع
            ->assertSee('id="moPick"', false)->assertSee('id="moPmList"', false)->assertSee('id="moNotesBox"', false)->assertDontSee('id="helpFab"', false);
    }

    public function test_payment_is_picked_from_method_buttons_like_the_pos_and_prices_carry_the_riyal_symbol(): void
    {
        // طلب حسن: أزرار طرق الدفع كنقطة البيع (الحقل payment يبقى later|now|link للخادم)، ورمز الريال بجانب أسعار الشحن لا «ر.س»
        $this->actingAs($this->owner)->get(route('online-orders.create'))->assertOk()
            ->assertSee('id="moPm"', false)->assertSee('id="moPayment"', false)->assertSee('\\u20C1', false)
            ->assertSee('name="payment" id="moPayment" value="later"', false)->assertSee('name="pay_method"', false);
    }

    private function account(string $type, string $name): \App\Models\FinancialAccount
    {
        return \App\Models\FinancialAccount::create(['establishment_id' => $this->owner->establishment_id, 'type' => $type, 'name' => $name, 'is_active' => true, 'all_branches' => true]);
    }

    private function manualData(): array
    {
        $html = $this->actingAs($this->owner)->get(route('online-orders.create'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/const M = (\{.*?\}), OLD = /s', $html, $m));

        return json_decode($m[1], true);
    }

    public function test_payment_methods_are_the_ones_enabled_in_the_business_like_the_pos(): void
    {
        // طلب حسن 28/12 (TAS-4033): طرق الدفع ليست ثابتة، بل المفعّلة في المنشأة كنقطة البيع: المحفظة، وكل مزود تقسيط (تابي، تمارا)، والبنك
        $wallet = $this->account('wallet', 'STC Pay');
        $tabby = $this->account('bnpl', 'تابي');
        $off = $this->account('wallet', 'محفظة موقوفة');
        $off->update(['is_active' => false]);
        $m = $this->manualData();
        $types = collect($m['accounts'])->pluck('type', 'id');
        $this->assertSame('wallet', $types[$wallet->id]);
        $this->assertSame('bnpl', $types[$tabby->id]);
        $this->assertArrayNotHasKey($off->id, $types->all());
        $this->assertTrue($types->contains('bank'));
        $this->assertTrue($m['bnpl']);
        $this->assertArrayHasKey('linkLabels', $m['stores'][0]);

        // سياسة البيع تخفي «اشترِ الآن وادفع لاحقًا» كما في نقطة البيع
        $est = $this->owner->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['policies' => ['pos' => ['credit' => true, 'bnpl' => false]]])]);
        $this->owner->refresh();
        $m = $this->manualData();
        $this->assertFalse($m['bnpl']);
        $this->assertNotContains('bnpl', collect($m['accounts'])->pluck('type')->all());
    }

    public function test_paying_now_by_wallet_or_bnpl_provider_is_a_deposit_on_that_account_and_foreign_or_hidden_accounts_are_refused(): void
    {
        $wallet = $this->account('wallet', 'STC Pay');
        $tabby = $this->account('bnpl', 'تابي');
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data([
            'payment' => 'now', 'payments' => [['method' => 'transfer', 'amount' => 90, 'financial_account_id' => $wallet->id, 'reference' => 'STC-1'], ['method' => 'transfer', 'amount' => 100, 'financial_account_id' => $tabby->id, 'reference' => 'TB-9']],
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertEquals(190, $order->deposit_paid);
        $this->assertSame(2, CustomerDeposit::where('party_id', $order->party_id)->count());

        // حساب منشأة أخرى، أو مزود تقسيط والسياسة تمنعه، يُرفض
        $other = \App\Models\FinancialAccount::create(['establishment_id' => \App\Models\Establishment::where('id', '!=', $this->owner->establishment_id)->value('id') ?? \App\Models\Establishment::factory()->create()->id, 'type' => 'wallet', 'name' => 'غريب', 'is_active' => true]);
        $this->post(route('online-orders.store'), $this->data(['payment' => 'now', 'payments' => [['method' => 'transfer', 'amount' => 50, 'financial_account_id' => $other->id, 'reference' => 'X']]]))
            ->assertSessionHasErrors('payments.0.financial_account_id');
        $est = $this->owner->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['policies' => ['pos' => ['credit' => true, 'bnpl' => false]]])]);
        $this->actingAs($this->owner->fresh())->post(route('online-orders.store'), $this->data(['payment' => 'now', 'payments' => [['method' => 'transfer', 'amount' => 50, 'financial_account_id' => $tabby->id, 'reference' => 'TB-2']]]))
            ->assertSessionHasErrors('payments.0.financial_account_id');
    }

    public function test_line_discount_is_a_button_with_a_dialog_delivery_companies_open_in_a_dialog_and_the_sidebar_folds_like_the_pos(): void
    {
        $page = $this->actingAs($this->owner)->get(route('online-orders.create'))->assertOk()->getContent();
        // خصم السطر زر يفتح نافذة النسبة أو المبلغ، لا خانة في السطر
        $this->assertStringContainsString('id="moDiscDlg"', $page);
        $this->assertStringContainsString('data-ldisc', $page);
        $this->assertStringNotContainsString('data-f="discount" placeholder', $page);
        // تصحيح حسن #12: العنوان وشركات التوصيل ومنطقة المندوب ورسومه داخل نافذة الدفع كقسم التوصيل في نقطة البيع، لا نافذة منفصلة
        $dlg = strpos($page, 'id="moPayDlg"');
        $this->assertNotFalse($dlg);
        $this->assertStringNotContainsString('id="moShipDlg"', $page);
        foreach (['id="moAddrs"', 'id="moShip"', 'id="moFee"', 'id="moCarrier"'] as $el) {
            $this->assertGreaterThan($dlg, strpos($page, $el), $el);
        }
        // الشريط الجانبي يُطوى عند الدخول كنقطة البيع (تفضيل nav_pos_collapse نفسه)
        $this->assertMatchesRegularExpression('/<html[^>]*class="[^"]*nav-rail/', $page);
    }

    public function test_fulfilment_comes_before_the_customer_and_payment_methods_open_in_a_pay_dialog(): void
    {
        // تصحيح حسن 27/12: طريقة الاستلام فوق العميل، وطرق الدفع في نافذة كنقطة البيع يفتحها «إنشاء الطلب»
        $page = $this->actingAs($this->owner)->get(route('online-orders.create'))->assertOk()->getContent();
        // وفي نافذة الدفع (تصحيح #12): طريقة الاستلام ثم بطاقة العميل ثم فرع الاستلام أو التوصيل
        $dlg = strpos($page, 'id="moPayDlg"');
        $this->assertGreaterThan($dlg, strpos($page, 'data-mo-ful="pickup"'));
        $this->assertLessThan(strpos($page, 'data-mo-partychange'), strpos($page, 'data-mo-ful="pickup"'));
        $this->assertGreaterThan(strpos($page, 'data-mo-partychange'), strpos($page, 'id="moPickup"'));
        $this->assertGreaterThan(strpos($page, 'data-mo-partychange'), strpos($page, 'id="moDelivery"'));
        $this->assertLessThan(strpos($page, 'id="moPm"'), strpos($page, 'id="moPayDlg"'));
        $this->assertLessThan(strpos($page, 'id="moPayDlg"'), strpos($page, 'data-mo-submit'));
        $this->assertStringContainsString('id="moPayGo"', $page);
    }

    private function linkOrder(array $more = []): OnlineOrder
    {
        $this->store->update(['addons' => ['store_online_payment', 'store_lfeen_pay'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_lfeen_pay'])->delete();
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data(['payment' => 'link'] + $more))->assertSessionHasNoErrors();

        return OnlineOrder::latest('id')->firstOrFail();
    }

    public function test_customer_sets_the_delivery_address_and_method_from_the_payment_link_then_pays_with_the_fee(): void
    {
        // TAS-4033 المرحلة الثانية: الموظف يترك العنوان والتوصيل للعميل، فيُنشأ الطلب مسودة بلا عنوان ولا رسوم
        $order = $this->linkOrder(['fulfilment' => 'delivery', 'customer_address' => '1']);
        $this->assertTrue($order->awaitsAddress());
        $this->assertNull($order->address);
        $this->assertEquals(190, $order->total);
        $this->get(route('online-orders.show', $order))->assertOk()->assertSee('data-awaits-address', false)->assertSee('data-awaits-address-hint', false)->assertDontSee('data-pay-draft', false);
        // تأكيد الدفع بطريقة أخرى يُرفض قبل العنوان، لأن الرسوم غير معروفة
        $this->post(route('online-orders.pay-draft', $order), ['payments' => [['method' => 'cash', 'amount' => 190]]])->assertSessionHasErrors('payments');
        // وبلا «رابط دفع» يبقى العنوان إجباريًا
        $this->post(route('online-orders.store'), $this->data(['fulfilment' => 'delivery', 'customer_address' => '1']))->assertSessionHasErrors('address');

        $req = PayRequest::where('online_order_id', $order->id)->sole();
        auth()->logout();
        // صفحة الدفع تطلب العنوان أولًا، ولا تعرض طرق الدفع ولا تحوّل إلى البوابة
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-lp-address', false)->assertDontSee('data-pay-methods', false)->assertSee(__('يُحسب بعد العنوان'));
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect()->assertSessionHas('error', __('حدّد عنوان التوصيل أولًا.'));
        $this->post(route('store.lfeen.address', $req->token), ['address' => ['street' => 'شارع بلا مدينة']])->assertSessionHasErrors('address');

        // العنوان ثم طريقة التوصيل بسعرها: مندوب المتجر برسوم المتجر (15)
        $this->post(route('store.lfeen.address', $req->token), ['address' => ['city' => 'الرياض', 'district' => 'النخيل', 'street' => 'شارع العليا', 'label' => 'المنزل']])->assertRedirect()->assertSessionHasNoErrors();
        $page = $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-ship-form', false)->assertSee('data-ship-opt="own"', false)->getContent();
        $this->assertStringContainsString('15.00', $page);
        $this->assertTrue($order->fresh()->awaitsAddress()); // العنوان في الجلسة فقط حتى يؤكد التوصيل

        // الرسوم من إعداد المتجر لا من الطلب: delivery_fee المرسل يُتجاهل
        $this->post(route('store.lfeen.address', $req->token), ['confirm' => '1', 'pick' => 'own', 'delivery_fee' => 0])->assertRedirect()->assertSessionHas('status');
        $order->refresh();
        $this->assertFalse($order->awaitsAddress());
        $this->assertStringContainsString('النخيل', $order->address);
        $this->assertEquals(15, $order->delivery_fee);
        $this->assertEquals(205, $order->total);
        $this->assertSame('pending_payment', $order->status);
        $this->assertSame(1, $order->party->deliveryAddresses()->count());
        $this->get(route('store.lfeen', ['token' => $req->token, 'choose' => 1]))->assertOk()->assertSee('data-pay-methods', false)->assertDontSee('data-lp-address', false)->assertSee('205.00');
        // لا يُغيَّر بعد تحديده
        $this->post(route('store.lfeen.address', $req->token), ['address' => ['city' => 'جدة']])->assertRedirect();
        $this->assertStringContainsString('النخيل', $order->fresh()->address);
    }

    public function test_customer_picks_the_store_delivery_zone_on_the_payment_link(): void
    {
        $zone = \App\Models\OnlineStoreZone::create(['online_store_id' => $this->store->id, 'name' => 'شمال الرياض', 'fee' => 22, 'is_active' => true, 'own_delivery' => true]);
        $order = $this->linkOrder(['fulfilment' => 'delivery', 'customer_address' => '1']);
        $req = PayRequest::where('online_order_id', $order->id)->sole();
        auth()->logout();
        $this->post(route('store.lfeen.address', $req->token), ['address' => ['city' => 'الرياض', 'district' => 'الياسمين']]);
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-zone-box', false)->assertSee('شمال الرياض');
        $this->post(route('store.lfeen.address', $req->token), ['confirm' => '1', 'pick' => 'own'])->assertSessionHasErrors('zone_id');
        $this->post(route('store.lfeen.address', $req->token), ['confirm' => '1', 'pick' => 'own', 'zone_id' => $zone->id])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('شمال الرياض', $order->zone_name);
        $this->assertEquals(212, $order->total);
    }

    public function test_payment_link_order_stays_a_draft_awaiting_payment_and_is_paid_another_way(): void
    {
        $order = $this->linkOrder();
        $this->assertSame('pending_payment', $order->status);

        // لا يُلغى تلقائيًا حين تنتهي مهلة الدفع ورابطه، بل يبقى مسودة كمسودة نقطة البيع
        $this->travel(3)->days();
        app(\App\Services\StorePayments::class)->reconcile();
        $this->assertSame('pending_payment', $order->fresh()->status);
        $this->get(route('online-orders.show', $order))->assertOk()->assertSee('data-pay-draft', false)->assertSee(__('تأكيد الدفع بطريقة أخرى'));

        $this->post(route('online-orders.pay-draft', $order), ['payments' => [['method' => 'cash', 'amount' => 190]]])->assertSessionHasNoErrors()->assertSessionHas('status');
        $order->refresh();
        $this->assertSame('new', $order->status);
        $this->assertEquals(190, $order->deposit_paid);
        $this->assertTrue($order->settledUpfront());
        $this->assertNotSame('open', PayRequest::where('online_order_id', $order->id)->sole()->status);
        $this->assertSame(1, CustomerDeposit::where('party_id', $order->party_id)->count());

        $invoice = app(OnlineOrderService::class)->invoice($order, $this->register, [], $this->owner);
        $this->assertEquals(190, $invoice->paid);
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_a_draft_paid_in_part_keeps_the_rest_for_delivery_and_only_drafts_can_be_paid_this_way(): void
    {
        $order = $this->linkOrder();
        $this->post(route('online-orders.pay-draft', $order), ['payments' => [['method' => 'cash', 'amount' => 500]]])->assertSessionHasErrors('payments');
        $this->post(route('online-orders.pay-draft', $order), ['payments' => [['method' => 'transfer', 'amount' => 50]]])->assertSessionHasErrors();
        $this->assertSame('pending_payment', $order->fresh()->status);

        $this->post(route('online-orders.pay-draft', $order), ['payments' => [['method' => 'cash', 'amount' => 40]]])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('new', $order->status);
        $this->assertEquals(150, $order->dueOnDelivery());
        $this->get(route('online-orders.show', $order))->assertOk()->assertDontSee(__('LFEEN Pay — لم يُدفع'));

        // ما ليس مسودة لا يُدفع من هنا مرة ثانية
        $this->post(route('online-orders.pay-draft', $order), ['payments' => [['method' => 'cash', 'amount' => 10]]])->assertSessionHasErrors('order');
        $this->assertEquals(40, $order->fresh()->deposit_paid);
    }

    public function test_customer_is_one_search_field_without_separate_name_and_phone_inputs(): void
    {
        // العميل الجديد يُضاف من البحث نفسه (/parties/quick)، فلا حقلا اسم وجوال تحت الحقل
        $this->actingAs($this->owner)->get(route('online-orders.create'))->assertOk()
            ->assertSee('id="moParty"', false)->assertSee('data-picker="customer"', false)->assertSee(__('اختر العميل…'))
            ->assertDontSee('id="moName"', false)->assertDontSee('id="moPhone"', false)->assertDontSee(__('عميل جديد (اكتب الاسم والجوال)'));
    }

    public function test_address_dialog_lists_saved_addresses_and_adds_one_with_map_search_centred_on_the_store_branch(): void
    {
        \App\Models\Branch::whereKey($this->store->branch_id)->update(['lat' => 21.5433, 'lng' => 39.1728]);
        $this->actingAs($this->owner)->get(route('online-orders.create'))->assertOk()
            ->assertSee('data-ma-list', false)->assertSee(__('إضافة عنوان جديد'))->assertSee(__('العناوين المحفوظة'))
            ->assertSee('data-place-picker', false)->assertSee('data-map-search', false)->assertSee(__('موقعي'))->assertSee(__('مكان أو حي أو رابط خرائط Google'))
            ->assertSee('data-center=\'[21.5433,39.1728]\'', false)
            ->assertSee(__('العنوان المختصر'))->assertSee(__('الرقم الإضافي'))->assertSee(__('حفظ العنوان'));
        $this->getJson(route('parties.address-lookup', ['lat' => 21.5433, 'lng' => 39.1728]))->assertOk()->assertJsonStructure(['address']);
    }

    /** شركة شحن مفعّلة في المتجر (إضافة الشحن) بسعر أساسي 20 */
    private function carrier(array $more = []): \App\Models\ShippingCarrier
    {
        $this->actingAs($this->owner)->put(route('online-stores.addons.update', [$this->store, 'store_shipping']), ['on' => 1])->assertRedirect();

        return $this->store->shippingCarriers()->create($more + ['establishment_id' => $this->store->establishment_id, 'code' => 'test', 'base_fee' => 20, 'base_weight' => 5,
            'per_kg' => 0, 'item_weight' => 0.5, 'test_mode' => true, 'is_active' => true, 'eta' => '2-3 أيام']);
    }

    public function test_delivery_to_a_saved_customer_address_with_an_enabled_carrier_at_its_price(): void
    {
        $carrier = $this->carrier();
        $party = \App\Models\Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'منى علي', 'phone' => '0559876543']);
        $address = app(\App\Services\PartyAddressService::class)->save($party, 'address', ['label' => 'المنزل', 'city' => 'جدة', 'district' => 'الروضة', 'street' => 'الأمير سلطان', 'lat' => 21.56, 'lng' => 39.15]);
        $base = $this->data(['party_id' => $party->id, 'fulfilment' => 'delivery', 'address_id' => $address->public_id]);

        // المعاينة تعرض الشركة بسعرها لهذا الطلب، ومع اختيارها يدخل سعرها في الإجمالي
        $q = $this->postJson(route('online-orders.manual.preview'), $base)->assertOk();
        $this->assertSame(['id' => $carrier->id, 'fee' => 20, 'covers' => true], array_intersect_key($q->json('delivery.carriers.0'), array_flip(['id', 'fee', 'covers'])));
        $this->postJson(route('online-orders.manual.preview'), $base + ['carrier_id' => $carrier->id])->assertOk()->assertJsonPath('totals.fee', 20)->assertJsonPath('totals.total', 210);

        $this->post(route('online-orders.store'), $base + ['carrier_id' => $carrier->id])->assertSessionHasNoErrors()->assertRedirect();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertSame($carrier->id, $order->shipping_carrier_id);
        $this->assertSame('جدة', $order->city);
        $this->assertStringContainsString('الروضة', $order->address);
        $this->assertEquals(21.56, $order->lat);
        $this->assertEquals(20, $order->delivery_fee);
        $this->assertEquals(210, $order->total);
        $this->assertSame($address->public_id, $order->address_meta['id']);
    }

    public function test_a_new_customer_address_from_the_map_is_saved_to_their_address_book(): void
    {
        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data(['fulfilment' => 'delivery', 'new_address' => ['label' => 'العمل', 'city' => 'الرياض', 'district' => 'العليا', 'lat' => 24.69, 'lng' => 46.68]]))
            ->assertSessionHasNoErrors();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertEquals(24.69, $order->lat);
        $this->assertEquals(15, $order->delivery_fee); // مندوب المتجر برسومه
        $saved = $order->party->deliveryAddresses()->sole();
        $this->assertSame(['العمل', 'الرياض', 'العليا'], [$saved->label, $saved->city, $saved->district]);
        $this->assertTrue($saved->is_default);
    }

    public function test_carrier_needs_a_covered_city_and_the_address_must_be_the_customers(): void
    {
        $carrier = $this->carrier(['settings' => ['cities' => ['جدة']]]);
        $other = \App\Models\Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'آخر', 'phone' => '0551112222']);
        $foreign = app(\App\Services\PartyAddressService::class)->save($other, 'address', ['label' => 'المنزل', 'city' => 'جدة', 'district' => 'الروضة']);

        $this->actingAs($this->owner)->post(route('online-orders.store'), $this->data(['fulfilment' => 'delivery', 'address' => 'حي النخيل', 'carrier_id' => $carrier->id]))->assertSessionHasErrors('city');
        $this->post(route('online-orders.store'), $this->data(['fulfilment' => 'delivery', 'new_address' => ['city' => 'الدمام', 'district' => 'الشاطئ'], 'carrier_id' => $carrier->id]))->assertSessionHasErrors('carrier_id');
        // عنوان العميل نفسه مقبول (والشركة تصل إلى جدة)، وعنوان عميل آخر مرفوض
        $this->post(route('online-orders.store'), $this->data(['party_id' => $other->id, 'fulfilment' => 'delivery', 'address_id' => $foreign->public_id, 'carrier_id' => $carrier->id]))->assertSessionHasNoErrors();
        $mine = \App\Models\Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'ثالث', 'phone' => '0553334444']);
        $this->post(route('online-orders.store'), $this->data(['party_id' => $mine->id, 'fulfilment' => 'delivery', 'address_id' => $foreign->public_id]))->assertSessionHasErrors('address_id');
        $this->assertSame(1, OnlineOrder::count());
    }
}
