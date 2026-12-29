<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** LFEEN Pay (TAS-2824): رابط دفع جاهز للطلب يدفعه شخص آخر، بالطرق التي يسمح بها التاجر، مرة واحدة */
class LfeenPayTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    private Product $product;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'lp-shop', 'name' => 'متجر الرابط', 'is_active' => true, 'pickup' => true, 'delivery' => true,
            'addons' => ['store_online_payment', 'store_bnpl', 'store_lfeen_pay'], 'payments_status' => 'approved', 'payment_settings' => ['lfeen_pay' => ['customer' => true]]]);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl', 'store_lfeen_pay'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 100]);
    }

    private function place(string $payment = 'lfeen_pay')
    {
        return $this->postJson(route('store.order', $this->store->slug), [
            'name' => 'سارة أحمد', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'payment' => $payment,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ]);
    }

    private function settings(array $s): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.lfeen-pay.update', $this->store), $s)->assertRedirect();
        auth()->logout();
        $this->store->refresh();
    }

    /** BUG-5244 (طلب حسن 29/12): «يدفع عني شخص آخر» لا يظهر في إتمام الطلب إلا لتاجر فعّله بنفسه */
    public function test_someone_else_pays_is_off_at_checkout_unless_the_merchant_turns_it_on(): void
    {
        $this->store->forceFill(['payment_settings' => ['lfeen_pay' => []]])->save();
        $this->assertFalse(app(\App\Services\LfeenPay::class)->forCustomers($this->store->fresh()));
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee('data-pay="lfeen_pay"', false);
    }

    public function test_customer_sends_the_link_and_someone_else_pays_it_once_without_logging_in(): void
    {
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('data-pay="lfeen_pay"', false);
        $url = $this->place()->assertCreated()->assertJson(['lfeen_pay' => true])->json('url');
        $order = OnlineOrder::latest('id')->first();
        $req = PayRequest::sole();
        $this->assertSame('pending_payment', $order->status);
        $this->assertSame('lfeen_pay', $order->payment_method);
        $this->assertSame('LFEEN Pay', $order->paymentLabel());
        $this->assertSame(route('store.track', $order->public_token).'#lfeen-pay', $url);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $req->token);
        $this->assertEqualsWithDelta(24 * 60, now()->diffInMinutes($req->expires_at), 1);
        $this->assertSame(['customer', 'سارة أحمد'], [$req->source, $req->sender_name]);

        // المرسل يرى الرابط ومشاركته وحالته
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('data-lfeen-share="open"', false)
            ->assertSee(route('store.lfeen.short', $req->short_code), false)->assertSee('data-lp-whatsapp', false);

        // الدافع: الطلب والإجمالي وكل الطرق المسموحة، بلا تسجيل دخول ولا بيانات المرسل
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-lfeen-pay="open"', false)
            ->assertSee($order->number)->assertSee('200.00')->assertSee('data-pay="bank"', false)->assertDontSee('data-pay="tabby"', false)->assertDontSee('data-pay="tamara"', false)
            ->assertDontSee('0551112233');
        $this->assertNotNull($req->fresh()->opened_at);

        // يدفع بمدى: رابط الدفع الموحّد ثم يعود إلى صفحته
        $to = $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect()->headers->get('Location');
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame(route('store.link', $p->link_token), $to);
        $this->get($to)->assertOk()->assertSee(route('store.lfeen', $req->token), false)->assertDontSee(route('store.cancel', $order->public_token), false);
        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.link.result', $p->link_token))->assertRedirect(route('store.lfeen', $req->token));

        $this->assertSame(['new', 'card'], [$order->fresh()->status, $order->fresh()->payment_method]);
        $this->assertSame('paid', $req->fresh()->status);
        $this->assertNotNull($req->fresh()->paid_at);
        // مرة واحدة: الرابط يعرض «مدفوع» ولا يبدأ دفعًا آخر
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-lfeen-pay="paid"', false)->assertDontSee('data-pay="bank"', false);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect(route('store.lfeen', $req->token))->assertSessionHas('error');
        $this->assertSame(1, OnlinePayment::where('online_order_id', $order->id)->count());
        $this->get(route('store.track', $order->public_token))->assertSee('data-lfeen-share="paid"', false);
    }

    public function test_lfeen_pay_is_cards_only_without_tabby_or_tamara(): void
    {
        // إعداد قديم اختار تابي وتمارا: الرابط بالبطاقات فقط، ولا يبدأ دفعًا بتابي
        $this->store->forceFill(['payment_settings' => ['lfeen_pay' => ['methods' => ['tabby', 'tamara'], 'minutes' => 360, 'customer' => true]] + (array) $this->store->payment_settings])->save();
        $this->assertSame(['card'], \App\Services\LfeenPay::settings($this->store->fresh())['methods']);
        $this->place()->assertCreated();
        $req = PayRequest::sole();
        $this->assertEqualsWithDelta(6 * 60, now()->diffInMinutes($req->expires_at), 1);
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-pay="bank"', false)->assertDontSee('data-pay="tabby"', false)->assertDontSee('data-pay="tamara"', false);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'tabby'])->assertRedirect(route('store.lfeen', $req->token))->assertSessionHas('error');
        $this->assertSame(0, OnlinePayment::count());
        $this->actingAs($this->owner)->put(route('online-stores.lfeen-pay.update', $this->store), ['methods' => ['card', 'tabby'], 'minutes' => 1440])->assertSessionHasErrors('methods.1');
        $html = $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('data-lp-card', false)->getContent();
        $dialog = \Illuminate\Support\Str::between($html, 'id="dlg-lfeen"', 'id="pos-link"');
        $this->assertStringContainsString('value="card"', $dialog);
        $this->assertStringNotContainsString('tabby', $dialog);
        $this->assertStringNotContainsString('tamara', $dialog);
    }

    public function test_settings_validate_and_customer_option_can_be_turned_off(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.lfeen-pay.update', $this->store), ['methods' => [], 'minutes' => 1440])->assertSessionHasErrors('methods');
        $this->actingAs($this->owner)->put(route('online-stores.lfeen-pay.update', $this->store), ['methods' => ['card'], 'minutes' => 5])->assertSessionHasErrors('minutes');
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('data-lfeen-settings', false);
        $this->settings(['methods' => ['card'], 'minutes' => 1440, 'customer' => 0]);

        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee('data-pay="lfeen_pay"', false);
        $this->place()->assertStatus(422)->assertJsonValidationErrors('payment');
    }

    public function test_hidden_when_the_addon_is_off_or_no_method_is_ready(): void
    {
        $this->store->update(['addons' => ['store_online_payment', 'store_bnpl']]);
        $this->place()->assertStatus(422);
        $this->store->update(['addons' => ['store_lfeen_pay']]);
        $this->place()->assertStatus(422);
        $this->assertSame(0, PayRequest::count());
    }

    public function test_order_waits_for_the_link_then_closes_when_it_expires(): void
    {
        $this->place()->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $req = PayRequest::sole();

        $this->travel(2)->hours();
        app(StorePayments::class)->reconcile();
        $this->assertSame('pending_payment', $order->fresh()->status);

        $this->travel(23)->hours();
        app(StorePayments::class)->reconcile();
        $this->assertSame('unpaid', $order->fresh()->status);
        $this->assertSame('expired', $req->fresh()->status);
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-lfeen-pay="expired"', false);
    }

    public function test_customer_cancels_the_link_or_the_order(): void
    {
        $this->place()->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $req = PayRequest::sole();
        $this->post(route('store.lfeen.cancel', $order->public_token))->assertRedirect();
        $this->assertSame('cancelled', $req->fresh()->status);
        $this->get(route('store.lfeen', $req->token))->assertSee('data-lfeen-pay="cancelled"', false);
        $this->get(route('store.track', $order->public_token))->assertSee('data-lp-create', false);

        // رابط جديد، ثم إلغاء الطلب يلغيه
        $this->post(route('store.lfeen.send', $order->public_token), ['message' => 'شكرًا يا أخي'])->assertRedirect();
        $new = PayRequest::latest('id')->first();
        $this->assertNotSame($req->id, $new->id);
        $this->assertSame('شكرًا يا أخي', $new->message);
        $this->get(route('store.lfeen', $new->token))->assertSee('شكرًا يا أخي');
        $this->store->update(['customer_cancel_order' => true]);
        $this->post(route('store.cancel', $order->public_token))->assertRedirect();
        $this->assertSame('cancelled', $new->fresh()->status);
    }

    public function test_merchant_creates_and_cancels_the_link_from_the_order_page(): void
    {
        $this->place('card')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('data-lp-create', false);
        $this->post(route('online-orders.lfeen-pay', $order), ['message' => 'رابط طلبك'])->assertRedirect();
        $req = PayRequest::sole();
        $this->assertSame(['merchant', $this->owner->id, $this->store->title()], [$req->source, $req->user_id, $req->sender_name]);
        // رابط واحد صالح: الطلب الثاني يعيده
        $this->post(route('online-orders.lfeen-pay', $order))->assertRedirect();
        $this->assertSame(1, PayRequest::count());
        $this->get(route('online-orders.show', $order))->assertSee(route('store.lfeen.short', $req->short_code), false)->assertSee('data-lp-history', false);

        // قائمة الطلبات (مراجعة TAS-2824): تبويب «بانتظار الدفع» فيه الطلب، ولا يختلط بالمفتوحة، والبحث برقمه يجده
        $this->get(route('online-orders.index', ['tab' => 'awaiting_pay']))->assertOk()->assertSee($order->number);
        $this->get(route('online-orders.index'))->assertOk()->assertSee('بانتظار الدفع')->assertDontSee('>'.$order->number.'<', false);
        $this->get(route('online-orders.index', ['tab' => 'awaiting_pay', 'q' => $order->number]))->assertOk()->assertSee($order->number);

        $this->post(route('online-orders.lfeen-pay.cancel', [$order, $req->id]))->assertRedirect();
        $this->assertSame('cancelled', $req->fresh()->status);
        auth()->logout();
        $this->get(route('store.lfeen', $req->token))->assertSee('data-lfeen-pay="cancelled"', false);
    }

    /** مراجعة TAS-2824 (18/12): التاجر يلغي طلب LFEEN Pay الذي ينتظر الدفع ومعه رابطه، ولا تحصيل في الصندوق قبل الدفع */
    public function test_merchant_cancels_an_order_awaiting_payment_and_cannot_collect_it_at_the_register(): void
    {
        $this->place('card')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->actingAs($this->owner)->post(route('online-orders.lfeen-pay', $order))->assertRedirect();
        $req = PayRequest::sole();

        $html = $this->get(route('online-orders.show', $order))->assertOk()->assertSee('بانتظار الدفع — LFEEN Pay')->assertSee('data-await-pay', false)->getContent();
        $this->assertDoesNotMatchRegularExpression('#<a href="[^"]*online='.$order->id.'"#', $html);
        $this->assertMatchesRegularExpression('#data-order-paid>بانتظار الدفع — LFEEN Pay</span>#u', $html);

        // دفعة بدأها الدافع ولم تُؤكَّد بعد: لا يُلغى الطلب تحتها
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $pay = OnlinePayment::where('online_order_id', $order->id)->sole();
        $pay->update(['status' => 'pending']);
        $this->post(route('online-orders.action', [$order, 'cancel']), ['reason' => 'لم يدفع'])->assertSessionHasErrors('order');
        $this->assertSame('pending_payment', $order->fresh()->status);
        $pay->update(['status' => 'failed']);

        $this->post(route('online-orders.action', [$order, 'cancel']), ['reason' => 'لم يدفع'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 'store'], [$order->fresh()->status, $order->fresh()->cancelled_by]);
        $this->assertSame('cancelled', $req->fresh()->status);
        $this->get(route('online-orders.show', $order))->assertSee('data-order-paid>LFEEN Pay — لم يُدفع</span>', false);
        auth()->logout();
        $this->get(route('store.lfeen', $req->token))->assertSee('data-lfeen-pay="cancelled"', false);
    }

    public function test_another_establishment_cannot_create_links_for_the_order(): void
    {
        $this->place('card')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other)->post(route('online-orders.lfeen-pay', $order))->assertForbidden();
        }
        $this->get('/lp/'.str_repeat('a', 43))->assertNotFound();
        $this->assertSame(0, PayRequest::count());
    }
}
