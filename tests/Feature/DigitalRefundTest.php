<?php

namespace Tests\Feature;

use App\Jobs\SendMailMessage;
use App\Models\CashRegister;
use App\Models\DigitalDelivery;
use App\Models\DigitalRefundRequest;
use App\Models\Invoice;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\DigitalGoods;
use App\Services\DigitalRefunds;
use App\Services\OnlineOrderService;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** استرجاع المنتجات الرقمية بسياسة المالك، وموافقة التاجر أو رفضه، وإلغاء التاجر لأي طلب رقمي (TAS-3960) */
class DigitalRefundTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private OnlineStore $store;

    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Mail::fake();
        Bus::fake([SendMailMessage::class]);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'digi-refund', 'name' => 'متجر رقمي', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'نورة', 'phone' => '0551112299', 'email' => 'noura@example.com']);
        MailAccount::create(['establishment_id' => $this->owner->establishment_id, 'provider' => 'gmail', 'from_name' => 'متجر', 'from_address' => 'sales@lfeen.test',
            'username' => 'sales@lfeen.test', 'secret' => 'x', 'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'is_active' => true]);
    }

    private function product(array $extra = [], string $kind = 'codes'): Product
    {
        $sku = 'DR-'.Str::upper(Str::random(5));
        $this->actingAs($this->owner)->post(route('products.store'), $extra + [
            'name' => 'بطاقة '.$sku, 'sku' => $sku, 'type' => 'digital', 'digital_kind' => $kind, 'unit' => 'حبة', 'price' => 50, 'cost' => 0, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $p = Product::where('sku', $sku)->firstOrFail();
        if ($kind === 'codes') {
            $this->post(route('digital.import', $p), ['codes' => "AAAA-1111\nBBBB-2222"])->assertSessionHasNoErrors();
        }

        return $p;
    }

    /** طلب متجر سُلِّم ثم صدرت فاتورته من الصندوق (نقدًا). السلة الرقمية لا دفع عند الاستلام لها (BUG-5129)، فيُطلب ببطاقة ثم يُسدَّد في الفرع */
    private function order(Product $p, bool $invoice = true): OnlineOrder
    {
        $this->store->update(['addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $this->postJson(route('store.order', $this->store->slug), ['name' => 'نورة', 'phone' => '0551112299', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payment' => 'card'])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $order->forceFill(['status' => 'new', 'payment_method' => null])->save();
        app(DigitalGoods::class)->deliverOrder($order);
        if ($invoice) {
            app(OnlineOrderService::class)->invoice($order->fresh(), $this->register, [['method' => 'cash', 'amount' => (float) $order->total]], $this->owner);
        }

        return $order->fresh();
    }

    public function test_the_owner_sets_the_refund_policy_and_the_customer_sees_it_on_the_product_and_at_checkout(): void
    {
        $p = $this->product(['digital_refund' => 'days', 'digital_refund_days' => 3]);
        $this->assertSame(['refund' => 'days', 'refund_days' => 3], array_intersect_key($p->digital, ['refund' => 1, 'refund_days' => 1]));
        $this->assertSame(['digital_refund' => 'days', 'digital_refund_days' => 3], array_intersect_key($p->formValues(), ['digital_refund' => 1, 'digital_refund_days' => 1]));
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'x', 'sku' => 'DR-BAD', 'type' => 'digital', 'digital_kind' => 'codes', 'unit' => 'حبة', 'price' => 5, 'is_active' => 1, 'digital_refund' => 'days'])
            ->assertSessionHasErrors('digital_refund_days');
        $this->get(route('store.product', [$this->store->slug, $p->public_id]))->assertOk()->assertSee('data-digital-refund', false)->assertSee('يُسترجع خلال');
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('drefund', false);
        // الافتراضي: لا يُسترجع، ولا يظهر رابط الطلب
        $none = $this->product();
        $this->assertSame('none', DigitalRefunds::policy($none)['mode']);
        $this->get(route('store.product', [$this->store->slug, $none->public_id]))->assertSee('المنتج الرقمي لا يُسترجع بعد تسليمه.');
    }

    public function test_the_customer_requests_a_refund_and_the_merchant_approves_it_with_a_credit_note_and_revoked_access(): void
    {
        $p = $this->product(['digital_refund' => 'unused']);
        $order = $this->order($p);
        $d = DigitalDelivery::where('online_order_id', $order->id)->sole();
        $this->assertSame([0, 'completed'], [DigitalGoods::stockOf($p) - 1, $order->status]);
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('data-refund-form', false)->assertSee('يُسترجع');
        $this->post(route('store.refund', $order->public_token), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('store.refund', $order->public_token), ['reason' => 'اشتريته بالخطأ'])->assertSessionHas('status');
        $r = DigitalRefundRequest::sole();
        $this->assertSame(['pending', 'اشتريته بالخطأ', 50.0], [$r->status, $r->reason, (float) $r->amount]);
        // طلب واحد لكل طلب شراء
        $this->post(route('store.refund', $order->public_token), ['reason' => 'مرة ثانية'])->assertSessionHas('error');
        $this->assertSame(1, DigitalRefundRequest::count());
        $this->get(route('store.track', $order->public_token))->assertSee('data-refund-status="pending"', false)->assertDontSee('data-refund-form', false);
        // يصل التاجر تنبيه ويرى الطلب في صفحة الطلب
        $this->assertContains('digital_refunds', array_column(Alerts::for($this->owner->fresh()), 'key'));
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('data-refund-request', false)->assertSee('اشتريته بالخطأ')->assertSee('موافقة واسترداد');
        $this->post(route('online-orders.refunds.decide', [$order, $r->id, 'approve']), ['note' => 'تم'])->assertSessionHasNoErrors()->assertSessionHas('status');
        $r->refresh();
        $credit = Invoice::where('original_invoice_id', $order->invoice_id)->sole();
        $this->assertSame(['approved', $credit->id, 'credit_note', 50.0], [$r->status, $r->credit_note_id, $credit->kind, (float) $credit->total]);
        $this->assertNotNull($d->fresh()->revoked_at);
        $this->assertSame(2, DigitalGoods::stockOf($p)); // الرمز لم يُفتح فعاد إلى المخزون
        $this->assertTrue(MailMessage::where('kind', 'other')->where('subject', 'like', '%استرجاع%')->get()->contains(fn ($m) => $m->recipients === ['noura@example.com']));
        $this->get(route('store.track', $order->public_token))->assertSee('data-refund-status="approved"', false)->assertSee('تم الاسترجاع');
        // لا رد مرتين
        $this->post(route('online-orders.refunds.decide', [$order, $r->id, 'approve']))->assertSessionHasErrors('refund');
        $this->assertSame(1, Invoice::where('original_invoice_id', $order->invoice_id)->count());
    }

    public function test_the_policy_decides_what_can_be_requested(): void
    {
        // قبل الاستعمال: الرمز المفتوح لا يُطلب استرجاعه
        $order = $this->order($this->product(['digital_refund' => 'unused']));
        DigitalDelivery::where('online_order_id', $order->id)->update(['opened_at' => now()]);
        $this->assertFalse(DigitalRefunds::requestable($order));
        $this->post(route('store.refund', $order->public_token), ['reason' => 'لا أريده'])->assertSessionHas('error', 'فُتح الرمز أو حُمّل الملف');
        // لا يُسترجع: لا نموذج
        $none = $this->order($this->product());
        $this->get(route('store.track', $none->public_token))->assertDontSee('data-refund-form', false)->assertSee('لا يُسترجع حسب سياسة المتجر');
        // خلال مدة: يُطلب ولو فُتح، وتنتهي المدة
        $days = $this->order($this->product(['digital_refund' => 'days', 'digital_refund_days' => 3]));
        DigitalDelivery::where('online_order_id', $days->id)->update(['opened_at' => now()]);
        $this->assertTrue(DigitalRefunds::requestable($days));
        $this->travel(4)->days();
        $this->assertFalse(DigitalRefunds::requestable($days));
        $this->assertSame(0, DigitalRefundRequest::count());
    }

    public function test_the_merchant_rejects_with_a_reason_that_reaches_the_customer(): void
    {
        $order = $this->order($this->product(['digital_refund' => 'unused']));
        app(DigitalRefunds::class)->request($order, 'لم يعمل الرمز');
        $r = DigitalRefundRequest::sole();
        $this->actingAs($this->owner)->post(route('online-orders.refunds.decide', [$order, $r->id, 'reject']))->assertSessionHasErrors('note');
        $this->post(route('online-orders.refunds.decide', [$order, $r->id, 'reject']), ['note' => 'الرمز يعمل، جرّبه في متجر التطبيقات'])->assertSessionHas('status');
        $this->assertSame('rejected', $r->fresh()->status);
        $this->assertNull(DigitalDelivery::where('online_order_id', $order->id)->value('revoked_at'));
        $this->assertSame(0, Invoice::where('original_invoice_id', $order->invoice_id)->count());
        $this->get(route('store.track', $order->public_token))->assertSee('data-refund-status="rejected"', false)->assertSee('الرمز يعمل، جرّبه في متجر التطبيقات');
        $this->assertTrue(MailMessage::where('kind', 'other')->where('body', 'like', '%الرمز يعمل%')->exists());
    }

    public function test_the_merchant_cancels_a_completed_invoiced_order_even_after_use_and_opened_codes_stay_out_of_stock(): void
    {
        $p = $this->product();
        $order = $this->order($p);
        DigitalDelivery::where('online_order_id', $order->id)->update(['opened_at' => now()]);
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('data-digital-cancel', false);
        $this->post(route('online-orders.action', [$order, 'cancel']), ['reason' => 'طلب العميل'])->assertSessionHasNoErrors();
        $order->refresh();
        $credit = Invoice::where('original_invoice_id', $order->invoice_id)->sole();
        $this->assertSame(['cancelled', 'store', 50.0], [$order->status, $order->cancelled_by, (float) $credit->total]);
        $d = DigitalDelivery::with('code')->where('online_order_id', $order->id)->sole();
        $this->assertSame([true, 'void'], [$d->isRevoked(), $d->code->status]);
        $this->assertSame(1, DigitalGoods::stockOf($p)); // المفتوح لا يعود
        $this->assertTrue(MailMessage::where('kind', 'other')->where('subject', 'like', '%أُلغي طلبك%')->exists());
        $this->post(route('online-orders.action', [$order, 'cancel']), ['reason' => 'مرة ثانية'])->assertSessionHasErrors('order');
    }

    public function test_a_downloaded_file_is_returned_when_the_merchant_cancels(): void
    {
        Storage::fake('local');
        $p = $this->product([], 'file');
        $this->actingAs($this->owner)->post(route('digital.upload', $p), ['file' => UploadedFile::fake()->createWithContent('guide.pdf', '%PDF-1.4 test')])->assertSessionHasNoErrors();
        $order = $this->order($p->fresh());
        DigitalDelivery::where('online_order_id', $order->id)->update(['downloads' => 1]);
        $this->post(route('online-orders.action', [$order, 'cancel']), ['reason' => 'خطأ في الملف'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertTrue(DigitalDelivery::where('online_order_id', $order->id)->sole()->isRevoked());
    }

    public function test_cancelling_an_order_paid_by_card_refunds_the_gateway(): void
    {
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        $this->store->update(['addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $p = $this->product(['digital_refund' => 'unused']);
        $res = $this->postJson(route('store.order', $this->store->slug), ['name' => 'نورة', 'phone' => '0551112299', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payment' => 'card'])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->confirmCard($order);
        $pay = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->get($res->json('url'));
        $this->postJson('/payments/simulator/'.$pay->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.pay.result', [$order->public_token, $pay->public_id]));
        $order->refresh();
        $this->assertSame('completed', $order->status); // سُلِّم وفوتر فور الدفع
        app(DigitalRefunds::class)->request($order, 'لا أحتاجه');
        Http::fake(['*' => Http::response(['result' => ['code' => '000.100.110', 'description' => 'ok']])]);
        $this->actingAs($this->owner)->post(route('online-orders.refunds.decide', [$order, DigitalRefundRequest::sole()->id, 'approve']))->assertSessionHasNoErrors();
        $this->assertSame((float) $order->total, (float) $pay->fresh()->refunded_amount);
        $this->assertSame('approved', DigitalRefundRequest::sole()->status);
    }
}
