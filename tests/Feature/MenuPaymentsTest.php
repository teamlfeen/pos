<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Payments\Tabby;
use App\Services\MenuOrdering;
use App\Services\MenuPayments;
use App\Services\RegisterSessionService;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الدفع الإلكتروني في المنيو (TAS-3389): من حساب الدفع للمنشأة، والطلب يصل الكاشير مدفوعًا وتصدر فاتورته عند تسليمه (TAS-3398) */
class MenuPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->signupStore([
            'store_name' => 'مطعم الدفع', 'owner_name' => 'سالم', 'email' => 'pay@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'pay@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->register->openSession || app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    /** حساب الدفع للمنشأة بالبطاقات (وتابي إن طُلب) */
    private function account(array $addons = ['store_online_payment']): OnlineStore
    {
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();

        return OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'pay-menu', 'name' => 'حساب الدفع', 'is_active' => false, 'payment_only' => true, 'addons' => $addons, 'payments_status' => 'approved']);
    }

    private function enable(array $ordering): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => $ordering])->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function order(array $data)
    {
        return $this->postJson(route('branch.menu.order', $this->register->branch->menu_token), $data + ['items' => [['product_id' => $this->burger->id, 'quantity' => 2]]]);
    }

    /** يدفع الزبون بمدى من صفحة الدفع، ويُعاد إلى إيصال الطلب */
    private function payByCard(PayRequest $pay): OnlinePayment
    {
        $this->post(route('store.lfeen.start', $pay->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::where('pay_request_id', $pay->id)->latest('id')->firstOrFail();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        // بلا رسالة في الجلسة: كانت تبقى على نطاق الدفع فتظهر على رابط الدفع التالي وتمنع فتح لفين باي مباشرة (بلاغ حسن 25/12)
        $to = $this->get(route('store.lfeen.result', [$pay->token, $p->public_id]))->assertRedirect()->assertSessionMissing('status')->headers->get('Location');
        $this->assertStringContainsString('/o/'.$pay->tableRequest->public_id, $to);

        return $p->fresh();
    }

    public function test_card_payment_reaches_the_cashier_paid_and_the_invoice_is_issued_on_delivery(): void
    {
        $this->account();
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 15]]);
        $branch = $this->register->branch->fresh();
        $this->assertSame(['cards', 'venue'], array_column(MenuOrdering::forMenu($branch)['methods']['pickup']['pay'], 'key')); // الدفع عند الاستلام آخرًا (TAS-3393)
        $this->get('/m/'.$branch->menu_token)->assertOk()->assertSee('id="fPay"', false)->assertSee('متابعة إلى الدفع');

        $res = $this->order(['method' => 'pickup', 'name' => 'أحمد', 'phone' => '0551234567', 'pay' => 'cards'])->assertCreated();
        $req = TableRequest::sole();
        $pay = PayRequest::sole();
        $this->assertSame([MenuPayments::UNPAID, $pay->id, '60.00'], [$req->status, $req->pay_request_id, $pay->amount]);
        $this->assertSame(route('store.lfeen', $pay->token), $res->json('pay_url'));
        $this->assertSame(['mada', 'card', 'applepay'], $pay->methods);
        // صف الطلب أعلى المنيو بانتظار الدفع ومعه رابط إكماله (TAS-3399)
        $row = $this->getJson(route('branch.menu.status', ['token' => $branch->menu_token, 'ids' => $req->id]))->assertOk()->json('requests.0');
        $this->assertSame(['unpaid', 'بانتظار الدفع', route('store.lfeen', $pay->token), 60.0], [$row['state'], $row['state_label'], $row['pay_url'], (float) $row['total']]);
        $this->get(route('branch.menu.receipt', [$branch->menu_token, $req->public_id]).'?embed=1')->assertOk()->assertDontSee('data-pay-now', false)->assertSee('يصل طلبك إلى المطعم بعد إتمام الدفع.');
        // لا يصل الكاشير قبل الدفع، والإيصال يعرض «أكمل الدفع»
        $this->assertSame([], $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->json('requests'));
        auth()->logout();
        // TAS-3397: سطر الدفع حسب الوسيلة، والمنشأة بلا رقم ضريبي فلا عبارات ضريبية
        $this->get($res->json('receipt'))->assertOk()->assertSee('بانتظار الدفع')->assertSee('data-pay-now', false)
            ->assertSee('بانتظار الدفع الإلكتروني')->assertDontSee('عند الاستلام')->assertDontSee('ضريب');
        $this->get(route('store.lfeen', $pay->token))->assertOk()->assertSee('مدى');

        $p = $this->payByCard($pay);
        $req->refresh();
        $this->assertSame(['paid', 'pending'], [$p->status, $req->status]);
        $this->assertNotNull($req->paid_at);
        $this->assertSame('paid', $pay->fresh()->status);
        $this->get($res->json('receipt'))->assertOk()->assertSee('مدفوع إلكترونيًا — مدى')->assertDontSee('data-pay-now', false)
            ->assertDontSee('عند الاستلام')->assertDontSee('ضريب')->assertSee('هذا إيصال طلب وليس فاتورة. تصدر الفاتورة عند تسليم الطلب.');
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get($res->json('receipt'))->assertOk()->assertSee('Paid online')
            ->assertSee('This is an order receipt, not an invoice.')->assertDontSee('VAT')->assertDontSee('Tax')->assertDontSee('on receipt');
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');

        // الكاشير يرى «مدفوع»، والقبول يرسله إلى المطبخ بلا فاتورة (TAS-3398): يبقى مفتوحًا «مدفوع — بانتظار التسليم»
        $this->actingAs($this->owner);
        $list = $this->getJson(route('restaurant.orders', ['register' => $this->register->id]))->json('requests');
        $this->assertTrue($list[0]['paid']);
        $this->assertStringStartsWith('مدفوع إلكترونيًا', $list[0]['paid_label']);
        $this->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $order = RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id);
        $this->assertSame(['open', null, 'accepted', null], [$order->status, $order->invoice_id, $req->fresh()->status, $p->fresh()->invoice_id]);
        $this->assertSame(0, Invoice::where('establishment_id', $this->owner->establishment_id)->count());
        $this->assertSame(0, DB::table('journal_lines')->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('ledger_accounts.financial_account_id', StorePayments::account($p)->id)->count());
        $open = collect($this->getJson(route('restaurant.orders', ['register' => $this->register->id]))->json('orders'))->firstWhere('id', $order->id);
        $this->assertStringStartsWith('مدفوع إلكترونيًا', $open['prepaid']);
        auth()->logout();
        $this->get($res->json('receipt'))->assertOk()->assertSee('مؤكد وقيد التحضير')->assertDontSee('>الفاتورة</a>', false)->assertSee('تصدر الفاتورة عند تسليم الطلب.');
        $this->actingAs($this->owner);
        // لا يُعدَّل ولا يُدفع مرة أخرى من نقطة البيع
        $this->putJson($open['update_url'], ['cash_register_id' => $this->register->id, 'service' => 'pickup', 'total' => 90, 'revision' => $open['revision'],
            'delivery' => ['name' => 'أحمد', 'phone' => '0551234567'], 'items' => [['product_id' => $this->burger->id, 'quantity' => 3]]])->assertUnprocessable()->assertJsonValidationErrors('order');
        // التسليم يصدر الفاتورة بالدفعة الإلكترونية ويغلق الطلب
        $done = $this->postJson($open['deliver_url'], ['register' => $this->register->id, 'revision' => $open['revision']])->assertOk();
        $order->refresh();
        $invoice = Invoice::findOrFail($order->invoice_id);
        $this->assertSame($invoice->number, $done->json('invoice.number'));
        $this->assertSame(['paid', 'accepted'], [$order->status, $req->fresh()->status]);
        $this->postJson($open['deliver_url'], ['register' => $this->register->id])->assertUnprocessable(); // مرة واحدة
        $this->assertSame(['issued', '60.00'], [$invoice->status, $invoice->total]);
        $line = $invoice->payments->sole();
        $this->assertSame(['transfer', StorePayments::account($p)->id, $p->id, 'menu'], [$line->method, $line->financial_account_id, $line->meta['online_payment_id'], $line->meta['channel']]);
        $this->assertSame($invoice->id, $p->fresh()->invoice_id);
        $this->assertSame(1, DB::table('kitchen_tickets')->where('restaurant_order_id', $order->id)->count());
        // القيد: مدين حساب البوابة بالمبلغ
        $gateway = DB::table('journal_lines')->join('ledger_accounts', 'ledger_accounts.id', '=', 'journal_lines.ledger_account_id')
            ->where('ledger_accounts.financial_account_id', $line->financial_account_id)->sum('debit');
        $this->assertEqualsWithDelta(60, (float) $gateway, 0.001);
        auth()->logout();
        $this->get($res->json('receipt'))->assertOk()->assertSee('>الفاتورة</a>', false)->assertDontSee('الفاتورة الضريبية')->assertSee('صدرت الفاتورة عند تسليم الطلب.');
        // منشأة مسجلة: «الفاتورة الضريبية» وعبارة الأسعار شاملة الضريبة
        $this->owner->establishment->update(['vat_number' => '311111111100003']);
        $this->get($res->json('receipt'))->assertOk()->assertSee('الفاتورة الضريبية')->assertSee('الأسعار شاملة ضريبة القيمة المضافة.')
            ->assertSee('مدفوع إلكترونيًا — مدى')->assertSee('صدرت الفاتورة الضريبية عند تسليم الطلب.');
        $this->owner->establishment->update(['vat_number' => null]);

        // المرتجع يرد إلى البطاقة نفسها
        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $invoice->number]))->assertOk()->assertJsonPath('cards.0.left', fn ($v) => abs($v - 60) < 0.001);
        $back = $this->postJson(route('pos.returns.store'), ['cash_register_id' => $this->register->id, 'invoice_id' => $invoice->id,
            'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 2]], 'refund' => ['method' => 'online']])->assertCreated();
        $this->assertStringStartsWith('رد إلى البطاقة', $back->json('refunds.0.label'));
        $this->assertEqualsWithDelta(60, (float) $p->fresh()->refunded_amount, 0.001);
    }

    /** طلب حسن: إلغاء الدفع أو رفضه يعيد الزبون إلى سلة المنيو (لا صفحة LFEEN Pay)، ويُلغى الطلب المعلّق ورابطه */
    public function test_a_cancelled_payment_returns_to_the_menu_cart_and_drops_the_unpaid_order(): void
    {
        $this->account();
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 15]]);
        $branch = $this->register->branch->fresh();
        $this->order(['method' => 'pickup', 'name' => 'أحمد', 'phone' => '0551234567', 'pay' => 'cards'])->assertCreated();
        $pay = PayRequest::sole();
        $this->post(route('store.lfeen.start', $pay->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::where('pay_request_id', $pay->id)->latest('id')->firstOrFail();
        $p->update(['status' => 'failed', 'result_message' => 'cancelled']);

        $to = $this->get(route('store.lfeen.result', [$pay->token, $p->public_id]))->assertRedirect()->headers->get('Location');
        $req = TableRequest::sole();
        $this->assertStringContainsString('/m/'.$branch->menuKey().'?repay=cancelled&r='.$req->public_id, $to);
        $this->assertSame(['rejected', 'cancelled'], [$req->status, $pay->fresh()->status]);
        $this->get($to)->assertOk()->assertSee("q.get('repay')", false)->assertSee('أُلغي الدفع ولم يُرسل طلبك');

        // الطلب الذي أُلغي لا يُعالج مرة ثانية (رجوع مكرر إلى صفحة النتيجة)
        $this->assertNull(app(MenuPayments::class)->abandon($pay->fresh(), $p->fresh()));
    }

    public function test_rejecting_a_paid_order_refunds_it_and_a_late_payment_after_cancel_is_refunded(): void
    {
        $this->account();
        $this->enable(['delivery' => ['on' => 1, 'fee' => 10]]);
        $this->order(['method' => 'delivery', 'name' => 'منى', 'phone' => '0551234567', 'address' => 'حي النرجس', 'pay' => 'cards'])->assertCreated();
        $req = TableRequest::sole();
        $this->assertSame('70.00', PayRequest::sole()->amount); // رسوم التوصيل مع الأصناف
        $p = $this->payByCard(PayRequest::sole());
        // TAS-3657: لا رفض بلا سبب، والسبب يظهر للضيف في حالة طلبه
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.reject', $req), ['register' => $this->register->id])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->assertSame(0.0, (float) $p->fresh()->refunded_amount);
        $this->postJson(route('restaurant.requests.reject', $req), ['register' => $this->register->id, 'reason' => 'نفدت بعض الأصناف'])->assertOk();
        $this->assertSame('rejected', $req->fresh()->status);
        $this->assertSame(['rejected', 'اعتذر المطعم عن الطلب: نفدت بعض الأصناف'], \App\Support\MenuReceipt::state($req->fresh(), false));
        $this->assertEqualsWithDelta(70, (float) $p->fresh()->refunded_amount, 0.001);
        $this->assertSame(0, Invoice::where('establishment_id', $this->owner->establishment_id)->where('total', 70)->count());
    }

    public function test_settings_choose_the_allowed_methods_and_the_order_respects_them(): void
    {
        $this->enable(['pickup' => ['on' => 1]]);
        $branch = $this->register->branch->fresh();
        // بلا حساب دفع: الدفع عند الاستلام فقط، ويُطلب بلا pay كما كان
        $this->assertSame(['venue'], array_column(MenuOrdering::forMenu($branch)['methods']['pickup']['pay'], 'key'));
        $this->order(['method' => 'pickup', 'name' => 'أحمد', 'phone' => '0551234567', 'pay' => 'cards'])->assertJsonValidationErrors('pay');
        $this->order(['method' => 'pickup', 'name' => 'أحمد', 'phone' => '0551234567'])->assertCreated();
        $this->assertSame('pending', TableRequest::sole()->status);

        // الإلكتروني فقط: الطلب بلا اختيار مرفوض
        $this->account();
        $this->actingAs($this->owner)->get(route('menu-settings.index'))->assertOk()->assertSee('طرق الدفع')->assertSee('ordering[pickup][pay][]', false);
        $this->enable(['pickup' => ['on' => 1, 'pay_sent' => 1, 'pay' => ['cards']]]);
        $this->assertSame(['cards'], MenuOrdering::settings($branch->fresh())['pickup']['pay']);
        $this->order(['method' => 'pickup', 'name' => 'سارة', 'phone' => '0557654321'])->assertJsonValidationErrors('pay');
        $this->order(['method' => 'pickup', 'name' => 'سارة', 'phone' => '0557654321', 'pay' => 'venue'])->assertJsonValidationErrors('pay');
        // لا شيء مختار = الدفع عند الاستلام
        $this->enable(['pickup' => ['on' => 1, 'pay_sent' => 1]]);
        $this->assertSame(['venue'], MenuOrdering::settings($branch->fresh())['pickup']['pay']);
        // حين يشترط المطعم الدفع قبل التحضير للنوع، فالافتراضي الإلكتروني فقط
        $est = $this->owner->establishment->fresh();
        $est->settings = ['restaurant_pay' => ['pickup' => 'before']] + ($est->settings ?? []);
        $est->save();
        $this->assertSame(MenuPayments::ONLINE, MenuPayments::defaults($branch->fresh(), 'curbside'));
    }

    public function test_tabby_goes_straight_to_the_provider_and_is_offered_on_the_pay_page(): void
    {
        config(['bnpl.mode' => 'simulator']);
        $store = $this->account(['store_online_payment', 'store_bnpl']);
        $store->update(['payment_settings' => ['tabby' => ['on' => true]] + (array) $store->payment_settings]);
        $this->enable(['pickup' => ['on' => 1]]);
        $keys = array_column(MenuOrdering::forMenu($this->register->branch->fresh())['methods']['pickup']['pay'], 'key');
        if (! in_array('tabby', $keys, true)) {
            $this->markTestSkipped('تابي غير جاهز في بيئة الاختبار: '.implode(',', $keys));
        }
        $res = $this->order(['method' => 'pickup', 'name' => 'أحمد', 'phone' => '0551234567', 'pay' => 'tabby'])->assertCreated();
        $p = OnlinePayment::sole();
        $this->assertSame(['tabby', 'initiated'], [$p->provider, $p->status]);
        $this->assertNotSame(route('store.lfeen', PayRequest::sole()->token), $res->json('pay_url'));
        $this->assertSame(['tabby'], PayRequest::sole()->methods);
    }

    public function test_a_paid_scheduled_order_reaches_the_kitchen_at_its_time_and_is_invoiced_when_served(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::create(2026, 12, 1, 12, 0, 0, config('app.display_timezone')));
        $this->account();
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 20, 'timing' => 'both'], 'schedule' => ['slot' => 30, 'days' => 1, 'lead' => 30, 'hours' => 0]]);
        $at = collect(MenuOrdering::slots($this->register->branch->fresh(), 'pickup'))->pluck('slots')->flatten(1)->pluck('at')->get(2);
        $this->order(['method' => 'pickup', 'name' => 'نورة', 'phone' => '0551231111', 'when' => 'scheduled', 'at' => $at, 'pay' => 'cards'])->assertCreated();
        $req = TableRequest::sole();
        $this->payByCard(PayRequest::sole());
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $order = RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id);
        // بلا فاتورة (TAS-3398)، والطلب محجوز حتى وقت تحضيره ولا يُسلَّم قبله
        $this->assertNull($order->invoice_id);
        $this->assertSame(['open', true, 0], [$order->status, $order->held, DB::table('kitchen_tickets')->where('restaurant_order_id', $order->id)->count()]);
        $this->postJson(route('restaurant.orders.deliver', $order), ['register' => $this->register->id])->assertUnprocessable();
        $this->travelTo(\Illuminate\Support\Carbon::createFromFormat('Y-m-d H:i', $at, config('app.display_timezone'))->subMinutes(19));
        $this->artisan('restaurant:release-scheduled')->assertSuccessful();
        $order->refresh();
        $this->assertSame(['open', false, null], [$order->status, $order->held, $order->invoice_id]);
        // «قُدّم» في شاشة المطبخ = تسليم: تصدر الفاتورة بالدفعة الإلكترونية ويُغلق الطلب
        $ticket = \App\Models\KitchenTicket::where('restaurant_order_id', $order->id)->sole();
        $this->postJson(route('kitchen.tickets.update', $ticket), ['status' => 'ready'])->assertOk();
        $this->assertNull($order->fresh()->invoice_id);
        $this->postJson(route('kitchen.tickets.update', $ticket), ['status' => 'served'])->assertOk();
        $order->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertSame(['issued', '60.00'], [$order->invoice->status, $order->invoice->total]);
        $this->artisan('accounting:check')->assertSuccessful();
    }

    /** TAS-3398: إلغاء المدفوع قبل تسليمه يرد المبلغ إلى الوسيلة نفسها بلا فاتورة ولا مرتجع، والإيصال يقول ذلك */
    public function test_cancelling_a_paid_order_before_delivery_refunds_it_without_an_invoice(): void
    {
        $this->account();
        // «الدفع قبل التحضير» للاستلام: المدفوع لا يُحجز بانتظار دفع آخر
        $est = $this->owner->establishment->fresh();
        $est->settings = ['restaurant_pay' => ['pickup' => 'before']] + ($est->settings ?? []);
        $est->save();
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 15]]);
        $res = $this->order(['method' => 'pickup', 'name' => 'ريم', 'phone' => '0551239999', 'pay' => 'cards'])->assertCreated();
        $req = TableRequest::sole();
        $p = $this->payByCard(PayRequest::sole());
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $order = RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id);
        $this->assertSame(['open', false, 1], [$order->status, $order->held, DB::table('kitchen_tickets')->where('restaurant_order_id', $order->id)->count()]);
        // ولا يُدفع من نقطة البيع
        $this->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->burger->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 60]], 'restaurant' => ['order_id' => $order->id, 'service' => 'pickup', 'revision' => $order->revision,
                'items' => [['product_id' => $this->burger->id, 'quantity' => 2]]]])->assertUnprocessable();
        $this->postJson(route('restaurant.orders.cancel', $order), ['revision' => $order->revision])->assertOk();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertEqualsWithDelta(60, (float) $p->fresh()->refunded_amount, 0.001);
        $this->assertSame(0, Invoice::where('establishment_id', $this->owner->establishment_id)->count());
        $this->postJson(route('restaurant.orders.deliver', $order), ['register' => $this->register->id])->assertUnprocessable();
        auth()->logout();
        $this->get($res->json('receipt'))->assertOk()->assertSee('اعتذر المطعم عن الطلب')->assertSee('أُلغي الطلب ويُرد المبلغ إلى وسيلة الدفع نفسها');
        $this->artisan('accounting:check')->assertSuccessful();
    }

    /** TAS-3398: الدفع عند الاستلام كما هو، والفاتورة تصدر حين يدفع الزبون عند الاستلام */
    public function test_pay_on_pickup_orders_are_invoiced_when_paid_at_the_counter(): void
    {
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 15]]);
        $res = $this->order(['method' => 'pickup', 'name' => 'خالد', 'phone' => '0551238888'])->assertCreated();
        $req = TableRequest::sole();
        $this->get($res->json('receipt'))->assertOk()->assertSee('يُدفع عند الاستلام')->assertSee('تصدر الفاتورة عند تسليم الطلب.');
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $order = RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id);
        $open = collect($this->getJson(route('restaurant.orders', ['register' => $this->register->id]))->json('orders'))->firstWhere('id', $order->id);
        $this->assertNull($open['prepaid']);
        $this->assertSame(0, Invoice::where('establishment_id', $this->owner->establishment_id)->count());
        $this->postJson(route('restaurant.orders.deliver', $order), ['register' => $this->register->id])->assertUnprocessable(); // ليس مدفوعًا مسبقًا
        $this->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->burger->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 60]], 'restaurant' => ['order_id' => $order->id, 'service' => 'pickup', 'revision' => $order->fresh()->revision,
                'delivery' => ['name' => 'خالد', 'phone' => '0551238888'], 'items' => [['product_id' => $this->burger->id, 'quantity' => 2]]]])->assertSuccessful();
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->invoice_id);
        $this->artisan('accounting:check')->assertSuccessful();
    }

    /** مطعم المنيو وحده بلا محل (TAS-3923): «قُدّم» في شاشة المطبخ يصدر فاتورة المدفوع على صندوق القناة، بلا وردية مفتوحة */
    public function test_a_menu_only_branch_invoices_the_served_paid_order_without_a_shift(): void
    {
        $this->account();
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 15]]);
        $this->order(['method' => 'pickup', 'name' => 'ريم', 'phone' => '0551237777', 'pay' => 'cards'])->assertCreated();
        $req = TableRequest::sole();
        $this->payByCard(PayRequest::sole());
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $order = RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id);

        DB::table('branches')->where('id', $this->register->branch_id)->update(['channels' => json_encode(['menu']), 'site_type' => 'cloud']);
        \App\Services\BranchChannels::forget();
        \App\Models\RegisterSession::whereNull('closed_at')->update(['closed_at' => now()]);

        $ticket = \App\Models\KitchenTicket::where('restaurant_order_id', $order->id)->sole();
        $this->postJson(route('kitchen.tickets.update', $ticket), ['status' => 'served'])->assertOk();
        $order->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertTrue($order->invoice->cashRegister->is_channel);
        $this->assertNull($order->invoice->register_session_id);
        $this->artisan('accounting:check')->assertSuccessful();
    }
}
