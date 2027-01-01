<?php

namespace Tests\Feature;

use App\Http\Controllers\LfeenPaymentController;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\LfeenPayEvent;
use App\Models\LfeenPayMerchant;
use App\Models\LfeenPayRefund;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Payments\LfeenPayments\Client;
use App\Payments\LfeenPayments\LfeenPaymentsException;
use App\Payments\LfeenPayments\Mock;
use App\Payments\LfeenPayments\MockPayments;
use App\Payments\LfeenPayments\Payments;
use App\Payments\LfeenPayments\Payments as LfeenGateway;
use App\Payments\LfeenPayments\Settings;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * بوابة دفع لفين، المرحلة 3 (TAS-2851): الدفع عبر checkout_url ثم «جارٍ التأكيد» ثم الفاتورة بعد succeeded فقط،
 * في رابط نقطة البيع (/lp) وطلب المتجر، مع بقاء تفاصيل الدفع (العلامة وآخر الأرقام والموافقة والمرجع)، والإلغاء والاسترداد والإشعارات.
 */
class LfeenPaymentsCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private OnlineStore $store;

    private Product $product;

    private string $merchantId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        // HyperPay بلا مفاتيح: كل ما يظهر من البطاقات يأتي من لفين
        config(['lfeenpay.mode' => 'mock', 'lfeenpay.client_id' => null, 'lfeenpay.client_secret' => null, 'lfeenpay.scope' => null, 'lfeenpay.mock.confirm_seconds' => 3,
            'hyperpay.mode' => 'test', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'lfeen-pay', 'name' => 'متجر لفين', 'is_active' => true, 'pickup' => true, 'delivery' => false,
            'addons' => ['store_online_payment', 'store_bnpl'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
        $this->merchantId = $this->activeMerchant();
        Settings::save(null, [], [], true);
    }

    /** منشأة مفعّلة لدى محاكي لفين بكل القدرات */
    private function activeMerchant(array $caps = ['card', 'mada', 'apple_pay', 'tabby', 'tamara']): string
    {
        $id = 'mer_'.strtolower(str()->random(16));
        $capabilities = array_fill_keys($caps, 'active'); // كالعقد الحي (TAS-3093)
        Cache::forever('lfeenpay:mock:m:'.$id, ['id' => $id, 'client' => config('lfeenpay.mock.client_id'), 'reference' => 'est_test', 'status' => 'active',
            'capabilities' => $capabilities, 'limits' => ['per_transaction' => 5_000_000], 'documents' => [], 'domains' => [], 'stale' => [], 'iban' => 'SA0380000000608010167519', 'legal_name' => 'Test']);
        LfeenPayMerchant::updateOrCreate(['establishment_id' => $this->owner->establishment_id, 'mode' => 'mock'],
            ['merchant_id' => $id, 'reference' => 'est_test', 'status' => 'active', 'capabilities' => $capabilities]);

        return $id;
    }

    private function sellLink(array $methods): PayRequest
    {
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'link', 'amount' => 100000]],
            'pay_link' => ['methods' => $methods, 'phone' => '0551234567'],
        ])->assertCreated();

        return PayRequest::latest('id')->firstOrFail();
    }

    /** الدافع في صفحة لفين: يرجع عنوان الرجوع إلى المتجر */
    private function payAtLfeen(OnlinePayment $p, string $action = 'pay', ?string $card = null): string
    {
        $this->get($p->redirect_url)->assertOk()->assertSee('data-lfp-mock="requires_payment"', false);

        $to = $this->post(route('store.lfp.mock.decide', $p->gateway_id), ['action' => $action, 'card' => $card])->assertRedirect()->headers->get('Location');
        if ($to !== route('store.lfp.mock.verify', $p->gateway_id)) {
            return $to;
        }
        // صفحة التحقق (3-D Secure أو رمز الجوال) قبل النتيجة (TAS-3036)
        $this->get($to)->assertOk()->assertSee('data-pay-verify', false);

        return $this->post(route('store.lfp.mock.decide', $p->gateway_id), ['action' => 'verify', 'code' => MockPayments::verification($p->gateway_id)['code']])->assertRedirect()->headers->get('Location');
    }

    public function test_pos_link_card_goes_to_lfeen_then_confirming_and_the_invoice_keeps_the_card_details(): void
    {
        $req = $this->sellLink(['mada', 'card', 'applepay']);
        $before = Invoice::count();

        // البطاقة البنكية خيار واحد بلا حقول بطاقة: تُدخل في صفحة لفين
        $page = $this->get(route('store.lfeen', [$req->token, 'choose' => 1]))->assertOk()->assertSee('data-hosted="1"', false)->assertSee('data-hosted-note', false)->getContent();
        $this->assertStringNotContainsString('data-card-fields', $page);

        $to = $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'card'])->assertRedirect()->headers->get('Location');
        $p = OnlinePayment::sole();
        $this->assertSame(['lfeen', 'initiated', 'hyperpay', 'card'], [$p->gateway, $p->status, $p->provider, $p->method]);
        $this->assertStringStartsWith('pi_', $p->gateway_id);
        $this->assertSame($p->redirect_url.'?lang=ar', $to);
        $mock = MockPayments::get($p->gateway_id);
        $this->assertSame([$this->merchantId, (int) round((float) $p->amount * 100), 'card', $p->merchant_reference, 'link'], [$mock['merchant'], $mock['amount'], $mock['method'], $mock['merchant_reference'], $mock['channel']]);

        // الرجوع بعد إدخال البطاقة: «جارٍ التأكيد» ولا فاتورة بعد
        $back = $this->payAtLfeen($p, 'pay', '4111 1111 1111 1111');
        $this->assertStringContainsString('payment_intent='.$p->gateway_id, $back);
        $this->get($back)->assertOk()->assertSee('data-lfp-confirming', false)->assertSee(__('جارٍ تأكيد الدفع'));
        $this->assertSame('pending', $p->fresh()->status);
        $this->assertSame($before, Invoice::count());
        $this->getJson(route('store.lfp.status', $p->public_id))->assertOk()->assertJson(['final' => false, 'status' => 'pending']);
        $this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->assertOk()->assertJsonPath('pay_link.paying', true);
        // لا يُلغى الرابط والدفعة قيد التأكيد
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.cancel', $req))->assertStatus(409)->assertJsonPath('pay_link.state', 'open');

        // بعد succeeded تصدر الفاتورة
        $this->travel(5)->seconds();
        $next = route('store.lfeen.result', [$req->token, $p->public_id]);
        $this->getJson(route('store.lfp.status', $p->public_id))->assertOk()->assertJson(['final' => true, 'status' => 'paid', 'next' => $next]);
        $this->get($next)->assertRedirect(route('store.lfeen', $req->token))->assertSessionHas('status');
        $p->refresh();
        $this->assertSame(['paid', 'VISA', '1111'], [$p->status, $p->brand, $p->last4]);
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $p->approval_code);
        $invoice = Invoice::findOrFail($req->fresh()->invoice_id);
        $this->assertSame($before + 1, Invoice::count());
        $pay = InvoicePayment::where('invoice_id', $invoice->id)->sole();
        $this->assertSame(['VISA', '1111', $p->approval_code, $p->merchant_reference, $p->gateway_id], [$pay->meta['brand'], $pay->meta['last4'], $pay->meta['approval'], $pay->meta['reference'], $pay->meta['transaction']]);
        // كما كانت مع HyperPay: الحراري الطريقة والعلامة وآخر الأرقام، وA4 ومعها المرجع، وصفحة الفاتورة ومعها رقم الموافقة
        $this->actingAs($this->owner)->get(route('invoices.print', $invoice))->assertOk()->assertSee('فيزا •••• 1111');
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('فيزا •••• 1111')->assertSee($p->merchant_reference);
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('•••• 1111')->assertSee($p->approval_code)->assertSee($p->merchant_reference);
    }

    /** رابط بطرق لفين وحدها يفتح صفحة لفين مباشرة (TAS-3362): صفحة واحدة يختار فيها العميل طريقته، ودفعة واحدة مهما فُتح الرابط */
    public function test_a_link_with_lfeen_methods_only_opens_the_lfeen_page_directly(): void
    {
        $req = $this->sellLink(['mada', 'card', 'applepay']);
        $req->refresh();

        // الرابط المختصر ثم صفحة الرابط ثم صفحة لفين مباشرة، بلا صفحة اختيار عندنا
        $this->get(route('store.lfeen.short', $req->short_code))->assertRedirect(route('store.lfeen', $req->token));
        $to = $this->get(route('store.lfeen', $req->token))->assertRedirect()->headers->get('Location');
        $p = OnlinePayment::sole();
        $this->assertSame(['lfeen', 'initiated', 'card'], [$p->gateway, $p->status, $p->method]);
        $this->assertSame($p->redirect_url.'?lang=ar', $to);
        $this->assertSame('link', MockPayments::get($p->gateway_id)['channel']);

        // فتحه مرة أخرى (أو معاينة واتساب) يعيد الصفحة نفسها بلا دفعة جديدة
        $this->get(route('store.lfeen', $req->token))->assertRedirect($p->redirect_url.'?lang=ar');
        $this->assertSame(1, OnlinePayment::count());
        // لغة صفحة لفين من لغة صفحتنا لا من لغة جهاز الدافع، ولا تتكرر إن كانت في الرابط
        app()->setLocale('en');
        $this->assertSame($p->redirect_url.'?lang=en', Payments::checkoutUrl($p));
        $this->assertSame('https://pay.lfeen.com/c/x?a=1&lang=ar', Payments::checkoutUrl($p->replicate()->fill(['redirect_url' => 'https://pay.lfeen.com/c/x?a=1']), 'ar'));
        $this->assertSame('https://pay.lfeen.com/c/x?lang=en', Payments::checkoutUrl($p->replicate()->fill(['redirect_url' => 'https://pay.lfeen.com/c/x?lang=en'])));
        app()->setLocale('ar');

        // يلغي العميل في صفحة لفين: يرجع إلى صفحتنا برسالة وطرق الدفع، لا إلى لفين مرة أخرى
        $back = $this->post(route('store.lfp.mock.decide', $p->gateway_id), ['action' => 'cancel'])->assertRedirect()->headers->get('Location');
        $this->followingRedirects()->get($back)->assertOk()->assertSee('data-hosted="1"', false);
        $this->assertSame('failed', $p->fresh()->status);

        // ثم يفتح الرابط من جديد: دفعة جديدة وصفحة لفين مباشرة
        $this->get(route('store.lfeen', $req->token))->assertRedirect();
        $this->assertSame(2, OnlinePayment::count());

        // ‎?choose=1 يعرض صفحتنا
        $this->get(route('store.lfeen', [$req->token, 'choose' => 1]))->assertOk()->assertSee('data-hosted="1"', false);
    }

    /** رابط LFEEN Pay لطلب المتجر يفتح صفحة لفين مباشرة كرابط نقطة البيع (TAS-3813)، ويرجع الدافع إلى صفحته عند الإلغاء */
    public function test_a_shared_lfeen_pay_order_link_opens_the_lfeen_page_directly(): void
    {
        $this->store->update(['addons' => ['store_online_payment', 'store_bnpl', 'store_lfeen_pay'], 'payment_settings' => ['lfeen_pay' => ['customer' => true]] + (array) $this->store->payment_settings]);
        DB::table('addon_prices')->where('addon_key', 'store_lfeen_pay')->delete();
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payment' => 'lfeen_pay'])->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $req = PayRequest::where('online_order_id', $order->id)->sole();

        $this->get(route('store.lfeen.short', $req->short_code))->assertRedirect(route('store.lfeen', $req->token));
        $to = $this->get(route('store.lfeen', $req->token))->assertRedirect()->headers->get('Location');
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame(['lfeen', 'initiated'], [$p->gateway, $p->status]);
        $this->assertSame($p->redirect_url.'?lang=ar', $to);
        $this->assertNotNull($req->fresh()->opened_at);

        // فتحه مرة أخرى (أو معاينة واتساب) يعيد صفحة لفين نفسها بلا دفعة جديدة
        $this->get(route('store.lfeen', $req->token))->assertRedirect($p->redirect_url.'?lang=ar');
        $this->assertSame(1, OnlinePayment::where('online_order_id', $order->id)->count());

        // يلغي في صفحة لفين: يرجع إلى صفحة الدافع برسالة وطرق الدفع، لا إلى لفين مرة أخرى
        $back = $this->post(route('store.lfp.mock.decide', $p->gateway_id), ['action' => 'cancel'])->assertRedirect()->headers->get('Location');
        $this->followingRedirects()->get($back)->assertOk()->assertSee('data-lfeen-pay="open"', false)->assertSee('data-pay-methods', false);

        // ‎?choose=1 يعرض صفحة الاختيار، والرابط المدفوع أو الملغى يعرض حالته
        $this->get(route('store.lfeen', [$req->token, 'choose' => 1]))->assertOk()->assertSee('data-pay-methods', false);
        $req->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-lfeen-pay="cancelled"', false);
    }

    public function test_a_declined_payment_on_the_lfeen_page_reaches_the_cashier_and_the_link_shows_why(): void
    {
        config(['lfeenpay.mock.max_attempts' => 1]); // الرفض الأخير ينهي الدفعة (والرفض قبله في test_a_declined_card_keeps_the_payment_open_for_another_card)
        $req = $this->sellLink(['mada', 'card']);
        $this->get(route('store.lfeen', $req->token))->assertRedirect();
        $p = OnlinePayment::sole();
        $this->assertNull($this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->json('pay_link.failed'));

        // يرفض البنك البطاقة وتنتهي صفحة لفين عندها، فلا يرجع العميل إلينا
        $this->get($this->payAtLfeen($p, 'pay', '4000 0000 0000 9995'));
        $p->forceFill(['status' => 'initiated', 'result_code' => null, 'result_message' => null])->save();

        // الكاشير يرى أن العميل لم يستطع الدفع وسببه، بسؤال لفين (بلا انتظار الـ webhook ولا رجوع العميل)
        $this->travel(21)->seconds();
        $this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->assertOk()
            ->assertJsonPath('pay_link.failed.id', $p->id)->assertJsonPath('pay_link.failed.reason', 'رصيد البطاقة لا يكفي. جرّب بطاقة أخرى.');
        $this->assertSame('failed', $p->fresh()->status);
        auth()->logout();

        // يفتح الرابط مرة أخرى: صفحتنا بسبب الرفض وطرق الدفع، لا صفحة لفين المنتهية ولا دفعة جديدة
        $this->get(route('store.lfeen', $req->token))->assertOk()->assertSee('data-pay-error', false)->assertSee('رصيد البطاقة لا يكفي. جرّب بطاقة أخرى.');
        $this->assertSame(1, OnlinePayment::count());

        // بعد نصف ساعة يعود الرابط إلى صفحة لفين مباشرة بدفعة جديدة، ويزول التنبيه
        $this->travel(31)->minutes();
        $this->get(route('store.lfeen', $req->token))->assertRedirect();
        $this->assertSame(2, OnlinePayment::count());
        $this->assertNull($this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->json('pay_link.failed'));
    }

    public function test_mada_is_recognised_on_the_lfeen_page_and_apple_pay_keeps_its_brand(): void
    {
        $req = $this->sellLink(['mada', 'card', 'applepay']);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'card'])->assertRedirect();
        $p = OnlinePayment::sole();
        $this->get($this->payAtLfeen($p, 'pay', '4464 0400 0000 0007'));
        $this->travel(5)->seconds();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]));
        $this->assertSame(['paid', 'MADA', '0007'], [$p->fresh()->status, $p->fresh()->brand, $p->fresh()->last4]);

        $req2 = $this->sellLink(['applepay']);
        $this->post(route('store.lfeen.start', $req2->token), ['method' => 'card', 'brand' => 'applepay'])->assertRedirect();
        $a = OnlinePayment::latest('id')->first();
        $this->assertSame('apple_pay', MockPayments::get($a->gateway_id)['method']);
        $this->get($this->payAtLfeen($a));
        $this->travel(5)->seconds();
        $this->get(route('store.lfeen.result', [$req2->token, $a->public_id]));
        $this->assertSame(['paid', 'APPLEPAY'], [$a->fresh()->status, $a->fresh()->brand]);
    }

    public function test_a_declined_card_keeps_the_payment_open_for_another_card(): void
    {
        // TAS-3425: رفض البنك لا يُنهي دفعة لفين (TAS-3423 لديهم) حتى الرفض الثالث، والعميل يجرّب في صفحة الدفع نفسها
        $req = $this->sellLink(['card']);
        $this->get(route('store.lfeen', $req->token))->assertRedirect();
        $p = OnlinePayment::sole();

        // الرفض الأول: يعود الدافع إلى صفحة لفين نفسها بالسبب والمحاولات الباقية، والدفعة مفتوحة
        $this->assertSame(route('store.lfp.mock', $p->gateway_id), $this->payAtLfeen($p, 'pay', '4000 0000 0000 0002'));
        $this->get($p->redirect_url)->assertOk()->assertSee('data-mock-retry', false)->assertSee('المحاولات الباقية: 2');
        $this->assertSame(['requires_payment', 2, 'card_declined'], [MockPayments::get($p->gateway_id)['status'], MockPayments::get($p->gateway_id)['attempts_remaining'], MockPayments::get($p->gateway_id)['last_payment_error']['code']]);

        // حدث payment_intent.payment_failed: تُسأل لفين فيُحفظ السبب، والدفعة تبقى initiated بلا إلغاء الرابط
        $body = json_encode(['id' => 'evt_retry_1', 'type' => 'payment_intent.payment_failed', 'data' => ['object' => ['object' => 'payment_intent', 'id' => $p->gateway_id, 'status' => 'requires_payment']]]);
        $this->call('POST', route('payments.lfeen.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_LFEEN_SIGNATURE' => Mock::sign($body, config('lfeenpay.mock.webhook_secret'))], $body)->assertOk();
        $this->assertSame(['initiated', 2, 'card_declined'], [$p->fresh()->status, $p->fresh()->retries_left, $p->fresh()->result_code]);
        $this->assertSame('open', $req->fresh()->state());

        // الكاشير يرى أن العميل يحاول مرة أخرى وسببه
        $f = $this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->assertOk()->json('pay_link.failed');
        $this->assertSame([$p->id, $p->id.'-2', true, 2, __('رفض البنك البطاقة. جرّب بطاقة أخرى أو تواصل مع بنكك.')], [$f['id'], $f['key'], $f['retrying'], $f['left'], $f['reason']]);
        auth()->logout();

        // فتح الرابط من جديد يعيده إلى صفحة لفين المفتوحة نفسها، بلا دفعة جديدة ولا صفحة الرفض عندنا
        $this->get(route('store.lfeen', $req->token))->assertRedirect($p->redirect_url.'?lang=ar');
        $this->assertSame(1, OnlinePayment::count());

        // الرفض الثاني بسبب آخر: مفتاح جديد فيُنبَّه الكاشير مرة أخرى (بسؤال لفين كل 20 ثانية بلا webhook)
        $this->payAtLfeen($p, 'pay', '4000 0000 0000 9995');
        $this->travel(21)->seconds();
        $f = $this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->json('pay_link.failed');
        $this->assertSame([$p->id.'-1', 1, 'رصيد البطاقة لا يكفي. جرّب بطاقة أخرى.'], [$f['key'], $f['left'], $f['reason']]);
        auth()->logout();

        // ثم ينجح ببطاقة ثالثة: الفاتورة تصدر، ولا يبقى سبب الرفض على الدفعة
        $this->payAtLfeen($p, 'pay', '4111 1111 1111 1111');
        $this->travel(5)->seconds();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]));
        $this->assertSame(['paid', null, null, '1111'], [$p->fresh()->status, $p->fresh()->retries_left, $p->fresh()->result_code, $p->fresh()->last4]);
        $this->assertNotNull($req->fresh()->invoice_id);
        $this->assertNull($this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->json('pay_link.failed'));
    }

    public function test_the_third_decline_ends_the_payment(): void
    {
        $req = $this->sellLink(['card']);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'card'])->assertRedirect();
        $p = OnlinePayment::sole();
        $this->payAtLfeen($p, 'pay', '4000 0000 0000 0002');
        $this->payAtLfeen($p, 'pay', '4000 0000 0000 0002');
        $back = $this->payAtLfeen($p, 'pay', '4000 0000 0000 9995');
        $this->get($back)->assertRedirect(route('store.lfeen.result', [$req->token, $p->public_id]));
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]))->assertSessionHas('error', 'رصيد البطاقة لا يكفي. جرّب بطاقة أخرى.');
        $this->assertSame(['failed', 'insufficient_funds', 0], [$p->fresh()->status, $p->fresh()->result_code, MockPayments::get($p->gateway_id)['attempts_remaining']]);
        $f = $this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->json('pay_link.failed');
        $this->assertFalse($f['retrying']);
    }

    public function test_a_declined_card_and_a_cancel_on_the_lfeen_page_leave_no_invoice_and_explain_why(): void
    {
        config(['lfeenpay.mock.max_attempts' => 1]); // الرفض الأخير ينهي الدفعة (والرفض قبله في test_a_declined_card_keeps_the_payment_open_for_another_card)
        $req = $this->sellLink(['card']);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'card'])->assertRedirect();
        $p = OnlinePayment::sole();
        $back = $this->payAtLfeen($p, 'pay', '4000 0000 0000 0002');
        $this->get($back)->assertRedirect(route('store.lfeen.result', [$req->token, $p->public_id]));
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]))->assertRedirect(route('store.lfeen', $req->token))
            ->assertSessionHas('error', __('رفض البنك البطاقة. جرّب بطاقة أخرى أو تواصل مع بنكك.'));
        $this->assertSame(['failed', 'card_declined', '0002'], [$p->fresh()->status, $p->fresh()->result_code, $p->fresh()->last4]);
        $this->assertNull($req->fresh()->invoice_id);

        // محاولة ثانية ثم إلغاء في صفحة لفين
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'card'])->assertRedirect();
        $q = OnlinePayment::latest('id')->first();
        $this->assertNotSame($p->id, $q->id);
        $this->get($this->payAtLfeen($q, 'cancel'))->assertRedirect();
        $this->get(route('store.lfeen.result', [$req->token, $q->public_id]))->assertSessionHas('error', __('ألغيت عملية الدفع.'));
        $this->assertSame(['failed', 'canceled'], [$q->fresh()->status, MockPayments::get($q->gateway_id)['status']]);
        $this->assertSame(0, Invoice::where('id', $req->fresh()->invoice_id)->count());
    }

    public function test_the_cashier_cancel_cancels_the_payment_at_lfeen_and_the_window_has_a_countdown(): void
    {
        $req = $this->sellLink(['card']);
        $d = $this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->assertOk()->json('pay_link');
        $this->assertSame($req->expires_at->getTimestamp(), $d['expires_ts']);
        $this->assertFalse($d['paying']);
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('id="lwLeft"', false);
        // رابط أُرسل برمز QR يعود برمزه عند فتحه من «روابط الدفع»
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.send', $req), ['via' => 'qr'])->assertOk();
        $this->assertStringStartsWith('data:image', (string) $this->actingAs($this->owner)->getJson(route('pos.pay-links.show', $req))->json('pay_link.qr'));

        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'card'])->assertRedirect();
        $p = OnlinePayment::sole();
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.cancel', $req))->assertOk()->assertJsonPath('pay_link.state', 'cancelled');
        $this->assertSame('canceled', MockPayments::get($p->gateway_id)['status']);
        $this->assertSame(['failed', 'cancelled'], [$p->fresh()->status, $p->fresh()->result_message]);
        // صفحة لفين لا تقبل الدفع بعد الإلغاء
        $this->get($p->redirect_url)->assertOk()->assertSee('data-lfp-mock="canceled"', false);
    }

    public function test_a_store_order_pays_through_lfeen_and_a_cancelled_order_is_refunded_there(): void
    {
        $res = $this->postJson(route('store.order', $this->store->slug), ['name' => 'نورة', 'phone' => '0551112299', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payment' => 'card'])->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        // صفحة لفين تعرض البطاقات وApple Pay، فلا تُعرض صفحة اختيار قبلها: الطلب يفتح صفحة لفين مباشرة
        $this->assertSame('lfeen', $p->gateway);
        $this->assertSame($p->redirect_url.'?lang=ar', $res->json('url'));
        $this->get($this->payAtLfeen($p))->assertOk()->assertSee('data-lfp-confirming', false);
        $this->assertSame('pending_payment', $order->fresh()->status);

        $this->travel(5)->seconds();
        $this->get(route('store.lfp.return', $p->public_id))->assertRedirect(route('store.pay.result', [$order->public_token, $p->public_id]));
        $this->get(route('store.pay.result', [$order->public_token, $p->public_id]))->assertRedirect(route('store.track', $order->public_token));
        $order->refresh();
        $this->assertTrue((bool) $order->paid_online);
        $this->assertNotSame('pending_payment', $order->status);

        $this->assertTrue(app(StorePayments::class)->refundOrder($order, 'اختبار'));
        $this->assertSame((int) round((float) $p->amount * 100), MockPayments::get($p->gateway_id)['amount_refunded']);
        $this->assertEqualsWithDelta((float) $p->amount, (float) $p->fresh()->refunded_amount, 0.001);
    }

    /** TAS-2851: فاتورة طلب المتجر المدفوع بالبطاقة تعرض البطاقة وآخر أرقامها ورقمي العملية والموافقة، في الصفحة والطباعة الحرارية وA4 */
    public function test_the_invoice_of_a_store_order_paid_by_card_shows_the_card_transaction_and_approval(): void
    {
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'نورة', 'phone' => '0551112298', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payment' => 'card'])->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->get($this->payAtLfeen($p))->assertOk();
        $this->travel(5)->seconds();
        $this->get(route('store.lfp.return', $p->public_id));
        $p->refresh();
        $this->assertSame(['VISA', '1111'], [$p->brand, $p->last4]);

        $invoice = app(\App\Services\OnlineOrderService::class)->invoice($order->fresh(), $this->register, [], $this->owner);
        $pay = InvoicePayment::where('invoice_id', $invoice->id)->sole();
        $this->assertSame('transfer', $pay->method); // القيد كما هو على الحساب الوسيط
        $this->assertSame('store', $pay->meta['channel']);
        $this->assertStringContainsString('الدفع الإلكتروني — ', $pay->methodLabel([]));
        $this->assertStringContainsString('فيزا •••• 1111', $pay->methodLabel([]));
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('•••• 1111')->assertSee($p->gateway_id)->assertSee($p->merchant_reference)
            ->assertSee($p->approval_code ?? '•••• 1111');
        $this->actingAs($this->owner)->get(route('invoices.print', $invoice))->assertOk()->assertSee('فيزا •••• 1111')->assertSee($p->gateway_id);
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('فيزا •••• 1111')->assertSee($p->gateway_id);
    }

    public function test_card_and_apple_pay_go_straight_to_the_lfeen_pay_page_and_only_the_server_closes_the_order(): void
    {
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'نورة', 'phone' => '0551112299', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payment' => 'card'])->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame($p->redirect_url.'?lang=ar', LfeenPaymentController::payUrl($p));

        // صفحة لفين باي الحقيقية: العميل يدخلها مباشرة، لا صفحة وسيطة على نطاقنا (طلب حسن 17/12)
        $p->update(['redirect_url' => 'https://pay.lfeen.com/c/AbCdEf123']);
        $this->assertSame('https://pay.lfeen.com/c/AbCdEf123?lang=ar', LfeenPaymentController::payUrl($p));
        $this->get(route('store.link', $p->link_token))->assertRedirect('https://pay.lfeen.com/c/AbCdEf123?lang=ar');
        // رابط الورقة القديم لدفعة بدأت قبل التغيير يحوّل إلى صفحة لفين أيضًا
        $sheet = route('store.lfp.pay', $p->public_id);
        $this->get($sheet)->assertRedirect('https://pay.lfeen.com/c/AbCdEf123?lang=ar');

        // الرجوع لا يُقفل الطلب بنفسه: يسأل لفين، والدفعة المحسومة لا تعيد إلى صفحة الدفع
        MockPayments::decide($p->gateway_id, 'pay', '4111 1111 1111 1111');
        MockPayments::decide($p->gateway_id, 'verify', null, MockPayments::verification($p->gateway_id)['code']);
        $this->assertSame('pending_payment', $order->fresh()->status);
        $this->travel(5)->seconds();
        $this->get(route('store.lfp.return', $p->public_id))->assertRedirect(route('store.pay.result', [$order->public_token, $p->public_id]));
        $this->get($sheet)->assertRedirect(route('store.lfp.return', $p->public_id));
    }

    public function test_no_direct_apple_pay_button_when_cards_go_through_lfeen(): void
    {
        // Apple Pay عبر لفين في صفحتها، ولا يعمل على نطاق المتجر (غير مفعّل لدى Apple مباشرة)
        $this->assertContains('applepay', app(StorePayments::class)->cardBrands($this->store));
        $this->assertFalse(app(StorePayments::class)->applePayDirect($this->store));
        $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()->assertDontSee('id="appleBtn"', false);
    }

    public function test_coming_back_from_the_lfeen_page_without_paying_cancels_the_order_and_its_intent(): void
    {
        $this->store->update(['customer_cancel_order' => false]);
        $res = $this->postJson(route('store.order', $this->store->slug), ['name' => 'نورة', 'phone' => '0551112299', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payment' => 'card'])->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->assertSame(route('store.abandon', $order->public_token), $res->json('abandon'));

        // سياسة المتجر تمنع إلغاء العميل، لكن الطلب لم يُدفع بعد فيُلغى
        $this->postJson($res->json('abandon'))->assertOk()->assertJsonPath('state', 'cancelled');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('failed', $p->fresh()->status);
        $this->assertSame('canceled', MockPayments::get($p->gateway_id)['status']);
        // تكرار الرجوع لا يغيّر شيئًا
        $this->postJson($res->json('abandon'))->assertOk()->assertJsonPath('state', 'cancelled');
    }

    public function test_coming_back_after_paying_does_not_cancel_the_order(): void
    {
        [$order] = $this->paidStoreOrder();
        $this->postJson(route('store.abandon', $order->public_token))->assertOk()->assertJsonPath('state', 'paid')
            ->assertJsonPath('url', route('store.track', $order->public_token));
        $this->assertNotSame('cancelled', $order->fresh()->status);
    }

    /** TAS-3089: بوابة لفين للبطاقات وApple Pay فقط؛ تابي وتمارا بربط مباشر ولو فعّلت لفين قدرتهما للمنشأة */
    public function test_tabby_and_tamara_never_go_through_lfeen(): void
    {
        $sp = app(StorePayments::class);
        $this->assertTrue($sp->viaLfeen($this->store, 'card'));
        $this->assertFalse($sp->viaLfeen($this->store, 'tabby'));
        $this->assertFalse($sp->viaLfeen($this->store, 'tamara'));
        $this->assertFalse(app(Payments::class)->routes($this->owner->establishment_id, 'tabby'));

        // نقطة البيع: تابي ترسل رسالتها بربطها المباشر (المحاكي في الاختبار، TAS-3180)، لا بدفعة لدى لفين
        $this->sellLink(['tabby']);
        $p = OnlinePayment::sole();
        $this->assertSame(['tabby', 'platform'], [$p->provider, $p->mode]);
        $this->assertNotSame('lfeen', $p->gateway);
        $this->assertStringStartsWith('sess-', (string) $p->checkout_id);
    }

    public function test_the_webhook_needs_a_valid_signature_and_only_points_to_the_payment(): void
    {
        $req = $this->sellLink(['card']);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'card'])->assertRedirect();
        $p = OnlinePayment::sole();
        $this->payAtLfeen($p);
        $this->travel(5)->seconds();
        // جسم يدّعي النجاح بلا توقيع صحيح يُرفض
        $body = json_encode(['id' => 'evt_1', 'type' => 'payment_intent.succeeded', 'data' => ['object' => ['object' => 'payment_intent', 'id' => $p->gateway_id, 'status' => 'succeeded']]]);
        $this->call('POST', route('payments.lfeen.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_LFEEN_SIGNATURE' => 't='.time().',v1=bad'], $body)->assertStatus(400);
        $this->call('POST', route('payments.lfeen.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_LFEEN_SIGNATURE' => Mock::sign($body, 'wrong')], $body)->assertStatus(400);
        $this->call('POST', route('payments.lfeen.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_LFEEN_SIGNATURE' => Mock::sign($body, config('lfeenpay.mock.webhook_secret'), time() - 3600)], $body)->assertStatus(400);
        $this->assertSame('initiated', $p->fresh()->status);

        // موقّع: الحالة تُسأل من لفين فتصدر الفاتورة
        $this->call('POST', route('payments.lfeen.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_LFEEN_SIGNATURE' => Mock::sign($body, config('lfeenpay.mock.webhook_secret'))], $body)->assertOk();
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertNotNull($req->fresh()->invoice_id);
    }

    public function test_without_the_switch_or_an_active_merchant_nothing_goes_through_lfeen(): void
    {
        $sp = app(StorePayments::class);
        $this->assertSame(['mada', 'card', 'applepay'], $sp->cardBrands($this->store));
        $this->assertTrue($sp->viaLfeen($this->store, 'card'));

        Settings::save(null, [], [], false);
        $this->assertFalse($sp->viaLfeen($this->store, 'card'));
        $this->assertNotContains('card', $sp->configured($this->store)); // HyperPay بلا مفاتيح

        Settings::save(null, [], [], true);
        LfeenPayMerchant::where('establishment_id', $this->owner->establishment_id)->update(['status' => 'restricted']);
        $this->assertFalse($sp->viaLfeen($this->store, 'card'));

        // الحساب الخاص بمفاتيح المتجر لا يمر عبر لفين
        LfeenPayMerchant::where('establishment_id', $this->owner->establishment_id)->update(['status' => 'active']);
        $this->store->update(['payment_settings' => ['card' => ['mode' => 'own']]]);
        $this->assertFalse($sp->viaLfeen($this->store->fresh(), 'card'));
    }

    public function test_the_platform_switches_routing_and_mock_routing_is_refused_in_production(): void
    {
        $admin = PlatformAdmin::query()->firstOrFail();
        Settings::save(null, [], [], false);
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()
            ->assertSee('data-lp-route', false)->assertSee(route('payments.lfeen.webhook'))->assertSee('data-lp-routing="0"', false);
        $this->actingAs($admin, 'platform')->put(route('admin.store-payments.lfeen-payments'), ['route' => '1', 'lp' => ['webhook_secret' => 'whsec_test_new']])->assertSessionHasNoErrors();
        $this->assertTrue(Settings::routing());
        $this->assertSame('whsec_test_new', Settings::value('webhook_secret'));
        $this->assertStringStartsWith('lp1:', DB::table('platform_settings')->where('key', 'lfeen_payments')->value('value') ? json_decode(DB::table('platform_settings')->where('key', 'lfeen_payments')->value('value'), true)['webhook_secret'] : '');

        // في الإنتاج لا يُوجَّه الدفع إلى المحاكي ولو بقي المفتاح مفعّلًا
        $this->app['env'] = 'production';
        $this->assertFalse(Settings::routing());
        $this->assertFalse(app(StorePayments::class)->viaLfeen($this->store, 'card'));
    }

    /** TAS-3036: بعد «ادفع» في صفحة لفين صفحة تحقق، والرمز الخاطئ يرفض، و«إلغاء» يعيد إلى صفحة الدفع */
    public function test_lfeen_card_goes_through_verification_wrong_code_fails_and_cancel_returns_to_the_payment_page(): void
    {
        $req = $this->sellLink(['mada', 'card']);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'card'])->assertRedirect();
        $p = OnlinePayment::sole();
        $before = Invoice::count();

        $verify = route('store.lfp.mock.verify', $p->gateway_id);
        $this->post(route('store.lfp.mock.decide', $p->gateway_id), ['action' => 'pay', 'card' => '4111 1111 1111 1111'])->assertRedirect($verify);
        $code = MockPayments::verification($p->gateway_id)['code'];
        $this->get($verify)->assertOk()->assertSee('data-pay-verify="card"', false)->assertSee('•••• 1111')->assertSee('Visa')->assertSee($code)->assertSee('value="back"', false);

        // «إلغاء» في صفحة التحقق: يعود إلى صفحة الدفع والدفعة ما زالت تنتظر
        $this->post(route('store.lfp.mock.decide', $p->gateway_id), ['action' => 'back'])->assertRedirect(route('store.lfp.mock', $p->gateway_id));
        $this->assertSame('requires_payment', MockPayments::get($p->gateway_id)['status']);
        $this->get($verify)->assertRedirect(route('store.lfp.mock', $p->gateway_id));

        // رمز خاطئ: تبقى الدفعة مفتوحة بسببه لمحاولة أخرى في صفحة لفين (TAS-3425)
        $this->post(route('store.lfp.mock.decide', $p->gateway_id), ['action' => 'pay', 'card' => '4111 1111 1111 1111']);
        $code = MockPayments::verification($p->gateway_id)['code'];
        $this->post(route('store.lfp.mock.decide', $p->gateway_id), ['action' => 'verify', 'code' => $code === '000000' ? '111111' : '000000'])->assertRedirect(route('store.lfp.mock', $p->gateway_id));
        $this->assertSame(['requires_payment', 'authentication_failed'], [MockPayments::get($p->gateway_id)['status'], MockPayments::get($p->gateway_id)['last_payment_error']['code']]);

        // وفي الرفض الأخير: تُرفض بسبب واضح ولا فاتورة
        config(['lfeenpay.mock.max_attempts' => 2]);
        $this->post(route('store.lfp.mock.decide', $p->gateway_id), ['action' => 'pay', 'card' => '4111 1111 1111 1111']);
        $code = MockPayments::verification($p->gateway_id)['code'];
        $back = $this->post(route('store.lfp.mock.decide', $p->gateway_id), ['action' => 'verify', 'code' => $code === '000000' ? '111111' : '000000'])->headers->get('Location');
        $this->assertStringContainsString('payment_intent='.$p->gateway_id, $back);
        $result = $this->get($back)->assertRedirect()->headers->get('Location');
        $this->followingRedirects()->get($result)->assertOk()->assertSee('لم يكتمل التحقق من البنك. حاول مرة أخرى.');
        $this->assertSame(['failed', 'authentication_faile'], [$p->fresh()->status, $p->fresh()->result_code]); // العمود 20 حرفًا
        $this->assertSame($before, Invoice::count());
    }

    /** طلب متجر مدفوع عبر لفين (TAS-3040) */
    private function paidStoreOrder(): array
    {
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'نورة', 'phone' => '0551112299', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payment' => 'card'])->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->payAtLfeen($p);
        $this->travel(5)->seconds();
        $this->get(route('store.lfp.return', $p->public_id));

        return [$order->fresh(), $p->fresh()];
    }

    private function sendEvent(array $event, ?string $secret = null, bool $header = true)
    {
        $body = json_encode($event);

        return $this->call('POST', route('payments.lfeen.webhook'), [], [], [], array_filter(['CONTENT_TYPE' => 'application/json',
            'HTTP_LFEEN_SIGNATURE' => Mock::sign($body, $secret ?? config('lfeenpay.mock.webhook_secret')), 'HTTP_LFEEN_EVENT_ID' => $header ? $event['id'] : null]), $body);
    }

    public function test_the_refund_reason_sent_to_lfeen_is_one_of_its_codes_and_the_text_stays_local(): void
    {
        // العقد الحي (TAS-3092): reason = requested_by_customer | duplicate | fraudulent | other، والنص الحر يُرفض بـ 422
        [$order, $p] = $this->paidStoreOrder();
        $this->assertTrue(app(StorePayments::class)->refundPart($order, 10, 'منتج ناقص'));
        $sent = MockPayments::get($p->gateway_id)['refunds'];
        $this->assertSame(['other', 1000], [$sent[0]['reason'], $sent[0]['amount']]);
        $this->assertSame('منتج ناقص', LfeenPayRefund::sole()->reason);

        app(LfeenGateway::class)->refund($p->fresh(), 5, 'دفعة مكررة', 'duplicate');
        $this->assertSame('duplicate', MockPayments::get($p->gateway_id)['refunds'][1]['reason']);
        try {
            app(Client::class)->post('refunds', ['payment_intent' => $p->gateway_id, 'amount' => 100, 'reason' => 'نص حر'], 'free-text');
            $this->fail('free text reason must be rejected');
        } catch (LfeenPaymentsException $e) {
            $this->assertSame(['parameter_invalid', 'reason'], [$e->errorCode, $e->param]);
        }
    }

    public function test_a_pending_refund_is_kept_locally_blocks_another_and_is_booked_once_by_refund_succeeded(): void
    {
        [$order, $p] = $this->paidStoreOrder();
        $this->assertSame('paid', $p->status);
        config(['lfeenpay.mock.refund_pending' => true]);
        $payments = app(StorePayments::class);

        $this->assertTrue($payments->refundPart($order, 10, 'منتج ناقص'));
        $refund = LfeenPayRefund::sole();
        $this->assertSame(['pending', 10.0], [$refund->status, (float) $refund->amount]);
        $this->assertStringStartsWith('re_', $refund->refund_id);
        // لا أثر في المحفظة قبل الحسم، ولا استرداد جديد ما دام معلقًا
        $this->assertEqualsWithDelta(0, (float) $p->fresh()->refunded_amount, 0.001);
        $this->assertSame(0, StoreWalletEntry::where('online_payment_id', $p->id)->where('kind', 'refund')->count());
        try {
            app(LfeenGateway::class)->refund($p->fresh(), 5, 'ثانٍ');
            $this->fail('a second refund while one is pending');
        } catch (LfeenPaymentsException $e) {
            $this->assertSame('refund_pending', $e->errorCode);
        }
        $this->assertSame(1, LfeenPayRefund::count());

        $event = MockPayments::settleRefund($refund->refund_id, true);
        $this->sendEvent($event)->assertOk()->assertSee('ok');
        $this->assertSame('succeeded', $refund->fresh()->status);
        $this->assertEqualsWithDelta(10, (float) $p->fresh()->refunded_amount, 0.001);
        $this->assertSame('partially_refunded', MockPayments::get($p->gateway_id)['status']);
        // الحدث المعاد بالمعرّف نفسه لا يُسجَّل مرتين
        $this->sendEvent($event)->assertOk()->assertSee('duplicate');
        $this->assertSame(1, StoreWalletEntry::where('online_payment_id', $p->id)->where('kind', 'refund')->count());
        $this->assertSame(1, LfeenPayEvent::where('event_id', $event['id'])->count());

        // الدفعة المستردة جزئيًا تبقى مدفوعة عند سؤال حالتها
        $this->assertSame('paid', app(LfeenGateway::class)->status($p->fresh())['status']);
    }

    public function test_a_failed_refund_leaves_no_trace_in_the_wallet_and_a_new_refund_may_follow(): void
    {
        [$order, $p] = $this->paidStoreOrder();
        config(['lfeenpay.mock.refund_pending' => true]);
        $this->assertTrue(app(StorePayments::class)->refundOrder($order, 'إلغاء'));
        $refund = LfeenPayRefund::sole();
        $this->assertEqualsWithDelta((float) $p->amount, (float) $refund->amount, 0.001);

        // بلا Lfeen-Event-Id في الترويسة يُؤخذ معرّف الحدث من جسمه
        $this->sendEvent(MockPayments::settleRefund($refund->refund_id, false), header: false)->assertOk();
        $this->assertSame('failed', $refund->fresh()->status);
        $this->assertSame('The bank declined the refund.', $refund->fresh()->failure_message);
        $this->assertEqualsWithDelta(0, (float) $p->fresh()->refunded_amount, 0.001);
        $this->assertStringContainsString('تعذّر الاسترداد لدى لفين', $p->fresh()->result_message);

        config(['lfeenpay.mock.refund_pending' => false]);
        $this->assertTrue(app(StorePayments::class)->refundOrder($order->fresh(), 'إلغاء'));
        $this->assertEqualsWithDelta((float) $p->amount, (float) $p->fresh()->refunded_amount, 0.001);
        $this->assertSame('refunded', MockPayments::get($p->gateway_id)['status']);
    }

    public function test_payment_intent_events_point_to_the_payment_and_a_late_paid_intent_gives_no_invoice(): void
    {
        $req = $this->sellLink(['card']);
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'card'])->assertRedirect();
        $p = OnlinePayment::sole();
        // نية دفع يردّها لفين لأنها دُفعت بعد إغلاقها
        $mock = Cache::get('lfeenpay:mock:pay:'.$p->gateway_id);
        Cache::put('lfeenpay:mock:pay:'.$p->gateway_id, ['status' => 'late_payment_refunded'] + $mock, 600);
        $this->sendEvent(['id' => 'evt_late1', 'type' => 'payment_intent.late_payment_refunded', 'livemode' => false,
            'data' => ['object' => ['object' => 'payment_intent', 'id' => $p->gateway_id, 'status' => 'late_payment_refunded']]])->assertOk();
        $this->assertSame('failed', $p->fresh()->status);
        $this->assertNull($req->fresh()->invoice_id);

        // الإشعار التجريبي يُقبل، والحدث غير المعروف يُقبل بلا أثر
        $this->sendEvent(['id' => 'evt_ping', 'type' => 'webhook.ping', 'livemode' => false, 'data' => ['object' => ['object' => 'webhook_endpoint']]])->assertOk();
        $this->sendEvent(['id' => 'evt_x', 'type' => 'payment_intent.requires_payment', 'livemode' => false, 'data' => ['object' => ['id' => 'pi_unknownunknownunkn']]])->assertOk();
    }

    public function test_the_platform_registers_the_webhook_saves_the_secret_rotates_it_and_sends_a_test(): void
    {
        $admin = PlatformAdmin::query()->firstOrFail();
        // بلا سر محفوظ: المحاكي يعطي سرًا عند أول تسجيل فيُحفظ ويُعتمد في التوقيع
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()
            ->assertSee('data-lp-webhook-endpoint="0"', false)->assertSee('data-lp-wh="register"', false)->assertDontSee('data-lp-wh="rotate"', false);
        $this->actingAs($admin, 'platform')->post(route('admin.store-payments.lfeen-payments.webhook'), ['action' => 'test'])->assertSessionHas('error');
        // لفين يقبل https على نطاق عام فقط
        $this->actingAs($admin, 'platform')->post(route('admin.store-payments.lfeen-payments.webhook'), ['action' => 'register'])->assertSessionHas('error');
        config(['lfeenpay.webhook_url' => 'https://pos.example.com/payments/lfeen/webhook']);
        $this->actingAs($admin, 'platform')->post(route('admin.store-payments.lfeen-payments.webhook'), ['action' => 'register'])->assertSessionHas('status', __('سُجّل رابط الإشعارات لدى لفين وحُفظ سر التوقيع.'));
        $first = Settings::value('webhook_secret');
        $this->assertStringStartsWith('whsec_', $first);
        $this->assertNotSame(config('lfeenpay.mock.webhook_secret'), $first);
        $this->assertStringNotContainsString($first, json_encode(PlatformSetting::get(Settings::KEY)));
        $page = $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()
            ->assertSee('data-lp-webhook-endpoint="1"', false)->assertSee(__('مسجّل'))->assertSee('data-lp-wh="rotate"', false)->assertSee(__('محفوظ هنا'));
        $this->assertStringNotContainsString($first, $page->getContent());

        $ping = ['id' => 'evt_p1', 'type' => 'webhook.ping', 'livemode' => false, 'data' => ['object' => []]];
        $this->sendEvent($ping, $first)->assertOk();
        $this->sendEvent(['id' => 'evt_p0'] + $ping, config('lfeenpay.mock.webhook_secret'))->assertStatus(400);

        $this->actingAs($admin, 'platform')->post(route('admin.store-payments.lfeen-payments.webhook'), ['action' => 'rotate'])->assertSessionHas('status');
        $second = Settings::value('webhook_secret');
        $this->assertNotSame($first, $second);
        // السابق مقبول خلال مهلة التبديل فقط
        $this->sendEvent(['id' => 'evt_p2'] + $ping, $second)->assertOk();
        $this->sendEvent(['id' => 'evt_p3'] + $ping, $first)->assertOk();
        $this->travel(25)->hours();
        $this->sendEvent(['id' => 'evt_p4'] + $ping, $first)->assertStatus(400);
        $this->sendEvent(['id' => 'evt_p5'] + $ping, $second)->assertOk();

        $this->actingAs($admin, 'platform')->post(route('admin.store-payments.lfeen-payments.webhook'), ['action' => 'test'])
            ->assertSessionHas('status', __('أرسل لفين إشعارًا تجريبيًا إلى رابط النظام.'));
        // إعادة التسجيل لا تغيّر السر المحفوظ
        $this->actingAs($admin, 'platform')->post(route('admin.store-payments.lfeen-payments.webhook'), ['action' => 'register'])
            ->assertSessionHas('status', __('سُجّل رابط الإشعارات لدى لفين، والسر المحفوظ سابقًا باقٍ.'));
        $this->assertSame($second, Settings::value('webhook_secret'));
    }

    public function test_the_central_base_url_and_dotted_scopes(): void
    {
        config(['lfeenpay.base_url' => 'https://pay-test.lfeen.com/v1']);
        $this->assertSame('https://lfeen-payments.mock/v1', app(Client::class)->baseUrl());
        Settings::save('test', []);
        $this->assertSame('https://pay-test.lfeen.com/v1', app(Client::class)->baseUrl());
        config(['lfeenpay.base_url' => null]);
        $this->assertSame('https://test-api.lfeen.com/api/lfeen-payments/v1', app(Client::class)->baseUrl());
        Settings::save('mock', []);
        $scopes = app(Client::class)->client()['scopes'];
        $this->assertContains('webhooks.write', $scopes);
        $this->assertContains('payments.write', $scopes);
    }
}
