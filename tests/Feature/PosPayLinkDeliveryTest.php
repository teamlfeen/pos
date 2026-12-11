<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\LfeenPay;
use App\Services\PosPayLinks;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** رابط الدفع في نقطة البيع (TAS-3016): وسيلة الإرسال حسب إعداد المتجر، والمتابعة في الخلفية، ولا فاتورة ولا طباعة قبل نجاح الدفع */
class PosPayLinkDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'pos-send', 'name' => 'متجر الإرسال', 'is_active' => true, 'pickup' => true,
            'addons' => ['store_online_payment', 'store_bnpl', LfeenPay::ADDON], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl', LfeenPay::ADDON])->delete();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
    }

    private function sell(?string $via, ?string $phone = '0551234567')
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'link', 'amount' => 100000]],
            'pay_link' => ['methods' => ['mada'], 'phone' => $phone, 'via' => $via],
        ]);
    }

    private function settings(array $send, string $after): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.pos-link.update', $this->store), ['on' => 1, 'methods' => PosPayLinks::METHODS, 'minutes' => 1440, 'send' => $send, 'after' => $after])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_the_store_chooses_the_send_options_and_what_happens_after_payment(): void
    {
        // الافتراضي: كل الوسائل، ونافذة الفاتورة بعد الدفع
        $config = app(PosPayLinks::class)->forPos($this->register);
        $this->assertSame(['whatsapp', 'sms', 'qr', 'copy'], array_column($config['send'], 'key'));
        $this->assertSame('dialog', $config['after']);
        $this->assertTrue(collect($config['send'])->firstWhere('key', 'sms')['auto']); // بيئة الاختبار: المنصة «ترسل» (السجل)

        $this->settings(['sms', 'qr'], 'print');
        $s = PosPayLinks::settings($this->store->fresh());
        $this->assertSame([['sms', 'qr'], 'print'], [$s['send'], $s['after']]);
        $this->assertSame(['sms', 'qr'], array_column(app(PosPayLinks::class)->forPos($this->register)['send'], 'key'));
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()
            ->assertSee('data-pl-send', false)->assertSee('رمز QR على الشاشة')->assertSee('طباعة الإيصال تلقائيًا');
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('"after":"print"', false)->assertSee('data-link-count', false)->assertSee('id="linksDlg"', false)
            ->assertDontSee('data-link-expiry', false)->assertDontSee('الصلاحية من الآن'); // الصلاحية من إعداد المتجر فقط، لا تُختار في نافذة الرابط

        // لا وسيلة = خطأ، ووسيلة خارج الإعداد ترفض قبل حفظ أي طلب
        $this->actingAs($this->owner)->put(route('online-stores.pos-link.update', $this->store), ['on' => 1, 'methods' => ['mada'], 'minutes' => 1440, 'send' => [], 'after' => 'dialog'])->assertSessionHasErrors('send');
        $this->sell('whatsapp')->assertStatus(422)->assertJsonValidationErrors('pay_link.via');
        $this->assertSame(0, PayRequest::count());
    }

    public function test_sms_is_sent_by_the_platform_and_recorded_without_issuing_an_invoice(): void
    {
        $before = Invoice::count();
        $data = $this->sell('sms')->assertCreated()->json();
        $req = PayRequest::sole();

        $this->assertSame(['via' => 'sms', 'auto' => true, 'ok' => true], $data['sent']);
        $this->assertSame('sms', $req->sent_via);
        $this->assertNotNull($req->sent_at);
        $this->assertSame('sms', $data['pay_link']['via']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $data['pay_link']['qr']);
        $this->assertNull($data['invoice']);
        $this->assertSame($before, Invoice::count());
    }

    public function test_a_failed_sms_keeps_the_link_and_the_cashier_sends_it_another_way(): void
    {
        config(['services.sms.driver' => 'taqnyat', 'services.sms.key' => 'k', 'services.sms.sender' => 'Sabeel']);
        Http::fake(['api.taqnyat.sa/*' => Http::response(['message' => 'no balance'], 402)]);

        $data = $this->sell('sms')->assertCreated()->json();
        $req = PayRequest::sole();
        $this->assertSame(['via' => 'sms', 'auto' => true, 'ok' => false], $data['sent']);
        $this->assertNull($req->sent_via);
        $this->assertTrue($data['pending']);

        // يعرض رمز QR بدلًا منها
        $res = $this->actingAs($this->owner)->postJson(route('pos.pay-links.send', $req), ['via' => 'qr'])->assertOk()->json();
        $this->assertSame(['via' => 'qr', 'auto' => false, 'ok' => true], $res['sent']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $res['pay_link']['qr']);
        $this->assertSame('qr', $req->fresh()->sent_via);
        // أو واتساب (يُفتح على جهاز الكاشير برابط wa.me)
        $res = $this->actingAs($this->owner)->postJson(route('pos.pay-links.send', $req), ['via' => 'whatsapp'])->assertOk()->json();
        $this->assertSame('whatsapp', $res['pay_link']['via']);
        $this->assertStringStartsWith('https://wa.me/966551234567?text=', $res['pay_link']['whatsapp']);
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.send', $req), ['via' => 'fax'])->assertStatus(422);
    }

    public function test_the_register_tracks_its_links_in_the_background_until_paid(): void
    {
        $a = PayRequest::find($this->sell('copy')->assertCreated()->json('pay_request_id'));
        $b = PayRequest::find($this->sell('qr', '0559876543')->assertCreated()->json('pay_request_id'));

        $list = $this->actingAs($this->owner)->getJson(route('pos.pay-links.index', ['register' => $this->register->id]))->assertOk()->json('links');
        $this->assertSame([$b->id, $a->id], array_column($list, 'pay_request_id'));
        $this->assertSame(['open', 'open'], array_column(array_column($list, 'pay_link'), 'state'));
        $this->assertArrayNotHasKey('qr', $list[0]['pay_link']); // الرمز عند الطلب فقط

        // يُلغي الكاشير الأول، ويدفع العميل الثاني: تصدر الفاتورة فتظهر في القائمة بعدها (والطباعة بعدها فقط)
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.cancel', $a))->assertOk()->assertJsonPath('pay_link.state', 'cancelled');
        $this->post(route('store.lfeen.start', $b->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::sole();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$b->token, $p->public_id]))->assertRedirect();

        $list = collect($this->actingAs($this->owner)->getJson(route('pos.pay-links.index', ['register' => $this->register->id]))->assertOk()->json('links'))->keyBy('pay_request_id');
        $this->assertSame('cancelled', $list[$a->id]['pay_link']['state']);
        $this->assertNull($list[$a->id]['invoice']);
        $this->assertSame('paid', $list[$b->id]['pay_link']['state']);
        $this->assertSame($b->fresh()->invoice->number, $list[$b->id]['invoice']['number']);
        $this->assertNotEmpty($list[$b->id]['invoice']['print_url']);

        // رابط مدفوع لا يُعاد إرساله، وصندوق لا يملكه المستخدم مرفوض
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.send', $b), ['via' => 'qr'])->assertStatus(422);
        $this->actingAs($this->owner)->getJson(route('pos.pay-links.index', ['register' => 999999]))->assertNotFound();
    }
    /** رمز QR والنسخ بلا جوال (TAS-3361): لا ملف عميل، والفاتورة تصدر بعد الدفع، والجوال يُكتب عند الإرسال برسالة أو واتساب */
    public function test_a_qr_or_copied_link_needs_no_phone_but_sms_and_whatsapp_do(): void
    {
        $parties = DB::table('parties')->count();
        $this->sell('sms', null)->assertStatus(422)->assertJsonValidationErrors('pay_link.phone');
        $this->sell('whatsapp', '')->assertStatus(422)->assertJsonValidationErrors('pay_link.phone');

        $req = PayRequest::find($this->sell('qr', null)->assertCreated()->json('pay_request_id'));
        $this->assertNull($req->phone);
        $this->assertNull($req->party_id);
        $this->assertSame($parties, DB::table('parties')->count());
        $copy = PayRequest::find($this->sell('copy', '')->assertCreated()->json('pay_request_id'));
        $this->assertNull($copy->phone);

        // إرساله لاحقًا برسالة يحتاج الجوال، ويُحفظ على الرابط
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.send', $copy), ['via' => 'sms'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->actingAs($this->owner)->postJson(route('pos.pay-links.send', $copy), ['via' => 'sms', 'phone' => '0551112222'])->assertOk()->assertJsonPath('sent.via', 'sms');
        $this->assertSame('0551112222', $copy->fresh()->phone);

        // يدفع العميل من رمز QR: تصدر الفاتورة بلا عميل
        $this->post(route('store.lfeen.start', $req->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::sole();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$req->token, $p->public_id]))->assertRedirect();
        $invoice = $req->fresh()->invoice;
        $this->assertNotNull($invoice);
        $this->assertNull($invoice->party_id);
        $this->assertSame('paid', $req->fresh()->state());
    }
}
