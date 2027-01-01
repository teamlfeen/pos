<?php

namespace Tests\Feature;

use App\Jobs\SendMailMessage;
use App\Models\CashRegister;
use App\Models\DigitalCode;
use App\Models\DigitalDelivery;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\Invoice;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\DigitalGoods;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/** المنتجات الرقمية: الرموز ومخزونها، والملف والترخيص، ونقطة البيع، والمتجر بعد الدفع، والمرتجع (TAS-2775) */
class DigitalGoodsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
    }

    /** بريد المنشأة المربوط (SMTP) */
    private function mailbox(): MailAccount
    {
        return MailAccount::create(['establishment_id' => $this->owner->establishment_id, 'provider' => 'gmail', 'from_name' => 'متجر سبيل', 'from_address' => 'sales@lfeen.test',
            'username' => 'sales@lfeen.test', 'secret' => 'x', 'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'is_active' => true]);
    }

    private function product(string $kind, array $extra = []): Product
    {
        $sku = 'DG-'.Str::upper(Str::random(5));
        $this->actingAs($this->owner)->post(route('products.store'), $extra + [
            'name' => 'بطاقة شحن '.$sku, 'sku' => $sku, 'type' => 'digital', 'digital_kind' => $kind, 'unit' => 'حبة', 'price' => 50, 'cost' => 0, 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        return Product::where('sku', $sku)->firstOrFail();
    }

    private function sell(Product $p, float $qty, ?int $party = null)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $party,
            'items' => [['product_id' => $p->id, 'quantity' => $qty]],
            'payments' => [['method' => 'cash', 'amount' => $qty * 60]],
        ]);
    }

    private function import(Product $p, string $codes, array $extra = [])
    {
        return $this->actingAs($this->owner)->post(route('digital.import', $p), ['codes' => $codes] + $extra);
    }

    public function test_digital_products_need_their_addon(): void
    {
        // طلب حسن #34: بلا الإضافة لا رابط في القائمة ولا شاشة ولا نوع «منتج رقمي» في نافذة الصنف، والخادم يرفضه
        $est = $this->owner->establishment;
        $est->update(['addons' => array_values(array_diff(\App\Support\Addons::enabled($est), ['digital_goods']))]);
        \App\Models\Product::where('establishment_id', $est->id)->where('type', 'digital')->forceDelete();
        $this->actingAs($this->owner);
        $this->get(route('digital.index'))->assertRedirect();
        $this->get(route('products'))->assertOk()->assertDontSee(route('digital.index'))->assertDontSee('name="type" value="digital"', false);
        $cat = \App\Models\Category::where('establishment_id', $est->id)->value('id');
        $this->post(route('products.store'), ['name' => 'بطاقة شحن', 'price' => 50, 'category_id' => $cat, 'type' => 'digital', 'digital_kind' => 'codes'])->assertSessionHasErrors('type');

        \App\Support\Addons::enableFor($est, 'digital_goods');
        $this->get(route('digital.index'))->assertOk();
        $this->get(route('products'))->assertOk()->assertSee(route('digital.index'))->assertSee('name="type" value="digital"', false);
    }

    public function test_establishments_with_digital_products_keep_the_addon_after_the_migration(): void
    {
        $est = $this->owner->establishment;
        $est->update(['addons' => ['promotions']]);
        \App\Models\Product::where('establishment_id', $est->id)->firstOrFail()->forceFill(['type' => 'digital'])->saveQuietly();
        $other = \App\Models\Establishment::where('id', '!=', $est->id)->first();
        $other?->update(['addons' => ['promotions']]);
        \App\Models\Product::where('establishment_id', $other?->id)->where('type', 'digital')->forceDelete();
        (require database_path('migrations/2027_05_20_000000_digital_goods_addon.php'))->up();
        $this->assertSame(['promotions', 'digital_goods'], $est->fresh()->addons);
        if ($other) {
            $this->assertSame(['promotions'], $other->fresh()->addons);
        }
    }

    public function test_codes_are_imported_encrypted_without_duplicates_and_counted_as_stock(): void
    {
        $p = $this->product('codes', ['digital_low_at' => 2]);
        $this->assertTrue($p->isDigital());
        $this->assertFalse($p->isStocked());
        $this->import($p, "AAAA-1111\nBBBB-2222\naaaa-1111\nCCCC-3333", ['cost' => 40])->assertSessionHas('status');
        $this->assertSame(3, DigitalGoods::stockOf($p));
        $this->assertSame(1, DigitalCode::where('product_id', $p->id)->where('hint', '2222')->count());
        // مشفّر في القاعدة، ولا يظهر في الصفحة إلا آخر أربعة أحرف
        $this->assertStringNotContainsString('BBBB-2222', (string) DB::table('digital_codes')->where('hint', '2222')->value('code'));
        $this->actingAs($this->owner)->get(route('digital.product', $p))->assertOk()->assertSee('•••• 2222')->assertDontSee('BBBB-2222');
        // كلها مكررة = خطأ، ومن ملف CSV أول عمود
        $this->import($p, "BBBB-2222")->assertSessionHasErrors('codes');
        $csv = UploadedFile::fake()->createWithContent('codes.csv', "code,value\nDDDD-4444,50\nEEEE-5555,50\n");
        $this->actingAs($this->owner)->post(route('digital.import', $p), ['file' => $csv])->assertSessionHasNoErrors();
        $this->assertSame(5, DigitalGoods::stockOf($p));
        $code = DigitalCode::where('product_id', $p->id)->where('hint', '4444')->first();
        $this->actingAs($this->owner)->getJson(route('digital.reveal', $code->id))->assertOk()->assertJson(['code' => 'DDDD-4444'])->assertJsonPath('logs.0.action', 'مستورد');
        // منتهي الصلاحية لا يُحسب
        $this->import($p, "OLD1-0000")->assertSessionHasNoErrors();
        DigitalCode::where('hint', '0000')->update(['expires_on' => now()->subDay()->toDateString()]);
        $this->assertSame(5, DigitalGoods::stockOf($p));
    }

    public function test_pos_sale_hands_out_distinct_codes_once_and_never_more_than_available(): void
    {
        $p = $this->product('codes');
        $this->import($p, "AAAA-1111\nBBBB-2222\nCCCC-3333", ['cost' => 40]);
        $res = $this->sell($p, 2)->assertCreated();
        $invoice = Invoice::findOrFail($res->json('id'));
        $this->assertSame(route('invoices.digital', $invoice), $res->json('digital_url'));
        $this->assertSame(2, $res->json('digital_count'));
        $d = DigitalDelivery::where('invoice_id', $invoice->id)->get();
        $this->assertCount(2, $d->pluck('digital_code_id')->unique());
        $this->assertSame(['sold', 'sold'], DigitalCode::whereIn('id', $d->pluck('digital_code_id'))->pluck('status')->all());
        // تكلفة الرموز على السطر، والقيد مثل البيع العادي (إيراد وضريبة)
        $this->assertEqualsWithDelta(40, (float) $invoice->items()->first()->unit_cost, 0.001);
        $this->assertSame(1, DigitalGoods::stockOf($p));
        // القسيمة الحرارية فيها الرمزان وQR
        $codes = $d->map(fn ($x) => $x->secret())->all();
        $this->actingAs($this->owner)->get(route('invoices.digital', $invoice))->assertOk()->assertSee($codes[0])->assertSee($codes[1])->assertSee('data:image', false)->assertSee('wa.me', false);
        // طلب أكثر من المتاح: يُرفض ولا يُصرف شيء
        $this->sell($p, 2)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertSame(1, DigitalGoods::stockOf($p));
        $this->assertSame(2, DigitalDelivery::where('product_id', $p->id)->count());
        $this->sell($p, 1)->assertCreated();
        $this->sell($p, 1)->assertUnprocessable();
        $this->assertSame(3, DigitalDelivery::where('product_id', $p->id)->distinct()->count('digital_code_id'));
        // الكمية الكسرية مرفوضة
        $this->import($p, 'ZZZZ-9999');
        $this->sell($p, 0.5)->assertUnprocessable();
    }

    public function test_a_code_cannot_be_delivered_twice_even_if_two_sales_race(): void
    {
        $p = $this->product('codes');
        $this->import($p, 'ONLY-0001');
        $code = DigitalCode::where('product_id', $p->id)->sole();
        // البيع الأول يأخذ الرمز
        $this->sell($p, 1)->assertCreated();
        // بيع ثانٍ قرأ الرمز قبل التحديث: التحديث المشروط والقيد الفريد يمنعانه
        $this->assertSame(0, DigitalCode::whereKey($code->id)->where('status', 'available')->update(['status' => 'sold']));
        $this->expectException(QueryException::class);
        DigitalDelivery::create(['establishment_id' => $p->establishment_id, 'product_id' => $p->id, 'kind' => 'codes', 'digital_code_id' => $code->id, 'token' => Str::random(40)]);
    }

    public function test_return_voids_the_code_unless_restocked_and_opened_codes_never_come_back(): void
    {
        $p = $this->product('codes');
        $this->import($p, "AAAA-1111\nBBBB-2222\nCCCC-3333");
        $inv = Invoice::findOrFail($this->sell($p, 3)->json('id'));
        $item = $inv->items()->first();
        $rows = DigitalDelivery::where('invoice_id', $inv->id)->orderBy('id')->get();
        // العميل فتح الرمز الأول من صفحة التسليم
        $this->postJson(route('digital.open', $rows[0]->token))->assertOk()->assertJson(['secret' => $rows[0]->secret()]);
        $return = fn (int $qty, bool $restock) => $this->actingAs($this->owner)->post(route('invoices.returns', $inv), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => $qty]], 'refund' => ['method' => 'cash'], 'restock_codes' => $restock ? 1 : 0,
        ])->assertSessionHasNoErrors();
        $return(1, false); // آخر تسليم: يُلغى
        $this->assertSame('void', $rows[2]->fresh()->code->status);
        $this->assertNotNull($rows[2]->fresh()->revoked_at);
        $return(2, true); // الثاني يعود، والأول فُتح فيُلغى
        $this->assertSame('available', DigitalCode::where('hint', '2222')->value('status'));
        $this->assertSame('void', DigitalCode::where('hint', '1111')->value('status'));
        $this->assertSame(1, DigitalGoods::stockOf($p));
        $this->get(route('digital.show', $rows[0]->token))->assertOk()->assertSee('ملغى');
        $this->assertTrue(DigitalCode::where('hint', '2222')->first()->logs->pluck('action')->contains('restocked'));
    }

    public function test_file_product_delivers_a_signed_limited_download_and_refuses_return_after_use(): void
    {
        Storage::fake('local');
        $p = $this->product('file', ['digital_max_downloads' => 1, 'digital_link_days' => 3]);
        $this->actingAs($this->owner)->post(route('digital.upload', $p), ['file' => UploadedFile::fake()->createWithContent('guide.pdf', '%PDF-1.4 test')])->assertSessionHasNoErrors();
        $p->refresh();
        Storage::disk('local')->assertExists($p->digital['file']);
        $this->assertSame('guide.pdf', $p->digital['file_name']);
        $inv = Invoice::findOrFail($this->sell($p, 1)->json('id'));
        $d = DigitalDelivery::where('invoice_id', $inv->id)->sole();
        $this->assertSame([1, true], [$d->max_downloads, $d->expires_at->isFuture()]);
        $page = $this->get(route('digital.show', $d->token))->assertOk()->assertSee('تحميل')->assertSee('guide.pdf', false);
        // بلا توقيع = مرفوض
        $this->get(route('digital.download', $d->token))->assertForbidden();
        $url = URL::temporarySignedRoute('digital.download', now()->addMinutes(10), ['token' => $d->token]);
        $this->get($url)->assertOk()->assertDownload('guide.pdf');
        $this->assertSame(1, $d->fresh()->downloads);
        $this->get($url)->assertRedirect(route('digital.show', $d->token));
        $this->assertSame(1, $d->fresh()->downloads);
        // حُمِّل: لا مرتجع
        $this->actingAs($this->owner)->post(route('invoices.returns', $inv), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $inv->items()->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'],
        ])->assertSessionHasErrors('items');
        $this->assertSame(0, Invoice::where('original_invoice_id', $inv->id)->count());
    }

    public function test_license_product_generates_keys_from_the_pattern(): void
    {
        $p = $this->product('license', ['digital_pattern' => 'SBL-XXXX-9999']);
        $inv = Invoice::findOrFail($this->sell($p, 2)->json('id'));
        $keys = DigitalDelivery::where('invoice_id', $inv->id)->get()->map->secret();
        $this->assertCount(2, $keys->unique());
        $keys->each(fn ($k) => $this->assertMatchesRegularExpression('/^SBL-[A-Z2-9]{4}-\d{4}$/', $k));
        $this->assertNull(DB::table('digital_deliveries')->where('invoice_id', $inv->id)->where('license_key', 'like', 'SBL-%')->first()); // مشفّر
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'x', 'sku' => 'LX', 'type' => 'digital', 'digital_kind' => 'license', 'digital_pattern' => 'abc', 'unit' => 'حبة', 'price' => 5])->assertSessionHasErrors('digital_pattern');
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'x', 'sku' => 'LY', 'type' => 'digital', 'unit' => 'حبة', 'price' => 5])->assertSessionHasErrors('digital_kind');
    }

    public function test_store_order_of_digital_items_is_delivered_after_payment_and_email_and_invoice_follow(): void
    {
        Mail::fake();
        Bus::fake([SendMailMessage::class]);
        $this->mailbox();
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'digi-shop', 'name' => 'متجر رقمي', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $p = $this->product('codes');
        $p->update(['tax_rate_id' => null, 'vat_rate' => null]);
        $this->import($p, "AAAA-1111\nBBBB-2222");
        $customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'نورة', 'phone' => '0551112299', 'email' => 'noura@example.com']);
        // الكتالوج يعرض الرصيد والسلة كلها رقمية
        $this->get(route('store.checkout', $store->slug))->assertOk()->assertSee('\u0022digital\u0022:true', false);
        $this->postJson(route('store.order', $store->slug), ['name' => 'نورة', 'phone' => '0551112299', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $p->id, 'quantity' => 3]], 'payment' => 'card'])
            ->assertUnprocessable()->assertJsonValidationErrors('items'); // أكثر من الرموز المتاحة
        $res = $this->postJson(route('store.order', $store->slug), ['name' => 'نورة', 'phone' => '0551112299', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payment' => 'card'])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->assertSame(['digital', $customer->id], [$order->fulfilment, $order->party_id]);
        $this->assertSame(0, DigitalDelivery::count()); // لا تسليم قبل الدفع
        $this->confirmCard($order);
        $pay = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->get($res->json('url'))->assertOk();
        $this->postJson('/payments/simulator/'.$pay->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.pay.result', [$order->public_token, $pay->public_id]));
        $d = DigitalDelivery::where('online_order_id', $order->id)->sole();
        $this->assertSame('sold', $d->code->status); // BUG-5113: صدرت فاتورته آليًا فور الدفع (الوردية مفتوحة)
        // TAS-3561: البريد من بريد المتجر المربوط، والرمز لا يُحفظ في نصه (BUG-5113: يُقرأ وقت الإرسال، بلا رابط)
        $m = MailMessage::where('kind', 'digital')->sole();
        $this->assertSame(['noura@example.com'], $m->recipients);
        $this->assertEquals([['type' => 'digital', 'id' => $d->id, 'name' => $p->label()]], $m->attachments); // MySQL JSON يعيد ترتيب المفاتيح
        $this->assertStringNotContainsString('http', $m->body);
        $this->assertStringNotContainsString((string) $d->secret(), $m->body);
        $this->assertNotNull($d->fresh()->emailed_at);
        Bus::assertDispatched(SendMailMessage::class);
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('منتجاتك الرقمية')->assertSee($d->url(), false)->assertDontSee(route('store.cancel', $order->public_token))
            ->assertSee('وأُرسلت إلى بريدك');
        // صفحة الطلب عند التاجر: المشتريات الرقمية وإرسالها بواتساب برسالة جاهزة
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('data-order-digital', false)->assertSee('wa.me/966551112299', false)->assertDontSee('data-mail-missing', false);
        // العميل لا يلغي بعد التسليم
        $this->post(route('store.cancel', $order->public_token))->assertSessionHas('error');
        $this->assertNotSame('cancelled', $order->fresh()->status);
        // صفحة «مشترياتي الرقمية» للعميل المسجّل
        $this->get(route('store.digital', $store->slug))->assertRedirect();
        $this->withSession(['store_customer.'.$store->establishment_id.'.id' => $customer->id])->get(route('store.digital', $store->slug))->assertOk()->assertSee($p->name)->assertSee($d->url(), false);
        // BUG-5113: لا تجهيز ينتظره، فيكتمل بفاتورته آليًا من صندوق الفرع المفتوح، والفاتورة تنقل الرمز نفسه إلى «مباع» بلا رمز جديد
        $inv = Invoice::where('online_order_id', $order->id)->sole();
        $this->assertSame(['completed', $inv->id], [$order->fresh()->status, $order->fresh()->invoice_id]);
        $this->assertSame([$inv->id, 'sold'], [$d->fresh()->invoice_id, $d->fresh()->code->status]);
        $this->assertSame(1, DigitalDelivery::where('product_id', $p->id)->count());
        $this->assertSame(1, DigitalGoods::stockOf($p));
    }

    public function test_delivery_method_is_shown_per_product_and_email_only_when_a_mailbox_is_connected(): void
    {
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'digi-ways', 'name' => 'متجر رقمي', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $p = $this->product('file');
        $page = fn () => $this->get(route('store.product', [$store->slug, $p->public_id]))->assertOk();
        $edit = fn (string $send) => ['name' => $p->name, 'sku' => $p->sku, 'type' => 'digital', 'digital_kind' => 'file', 'unit' => 'حبة', 'price' => 50, 'cost' => 0, 'is_active' => 1, 'digital_send' => $send];
        // الافتراضي البريد، ولا بريد مربوط: لا يُوعد العميل بالبريد، ولا نصوص الشحن والاستلام
        $this->assertSame('default', $p->formValues()['digital_send']);
        $page()->assertSee('ملف يصلك فور تأكيد الدفع')->assertDontSee('يصل كذلك إلى بريدك')->assertSee('التوصيل والاسترجاع')
            ->assertDontSee('الاستلام من الفرع الذي تختاره')->assertDontSee('توصيل بشركة شحن')->assertSee('رابط التحميل صالح 7 أيام، ويُحمَّل 5 مرات.');
        $this->actingAs($this->owner)->get(route('digital.index'))->assertOk()->assertSee('data-mail-missing', false)->assertSee(route('mail-accounts.index'), false)->assertSee('البريد غير مربوط');
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('data-dsend-mail', false);
        // بعد ربط البريد يظهر للعميل، ويختفي التنبيه
        $this->mailbox();
        $page()->assertSee('يصل كذلك إلى بريدك الإلكتروني')->assertDontSee('واتساب على رقم جوالك');
        $this->actingAs($this->owner)->get(route('digital.index'))->assertDontSee('data-mail-missing', false);
        $this->actingAs($this->owner)->get(route('products'))->assertDontSee('data-dsend-mail', false);
        // لكل منتج طريقته: واتساب وحده
        $this->actingAs($this->owner)->put(route('products.update', $p), $edit('whatsapp'))->assertSessionHasNoErrors();
        $this->assertSame('whatsapp', $p->fresh()->digital['send']);
        $page()->assertSee('يرسله المتجر كذلك إلى واتساب')->assertDontSee('يصل كذلك إلى بريدك');
        // «حسب إعداد المتجر» يمسح اختيار المنتج، ويتبع إعداد المنشأة
        $this->actingAs($this->owner)->put(route('products.update', $p), $edit('default'))->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('send', $p->fresh()->digital ?? []);
        $this->actingAs($this->owner)->put(route('digital.settings'), ['digital_send' => 'page'])->assertSessionHasNoErrors();
        $this->assertSame('page', DigitalGoods::send($p->fresh()));
        $page()->assertSee('ملف يصلك فور تأكيد الدفع')->assertDontSee('يصل كذلك إلى بريدك')->assertDontSee('واتساب على رقم جوالك');
        $this->actingAs($this->owner)->put(route('digital.settings'), ['digital_send' => 'fax'])->assertSessionHasErrors('digital_send');
        // الكاشير بلا صلاحية الإعدادات لا يغيّر الافتراضي
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->get()->first(fn ($u) => ! $u->can('settings'));
        if ($cashier) {
            $this->actingAs($cashier)->put(route('digital.settings'), ['digital_send' => 'both'])->assertForbidden();
        }
    }

    public function test_manual_email_needs_a_connected_mailbox_and_goes_out_from_it(): void
    {
        Bus::fake([SendMailMessage::class]);
        $p = $this->product('license', ['digital_pattern' => 'XXXX-9999']);
        $inv = Invoice::findOrFail($this->sell($p, 1)->json('id'));
        $d = DigitalDelivery::where('invoice_id', $inv->id)->sole();
        $this->actingAs($this->owner)->post(route('digital.email', $d), ['email' => 'buyer@example.com'])->assertSessionHasErrors('email');
        $this->assertSame(0, MailMessage::count());
        $box = $this->mailbox();
        $this->actingAs($this->owner)->post(route('digital.email', $d), ['email' => 'buyer@example.com'])->assertSessionHasNoErrors();
        $m = MailMessage::where('kind', 'digital')->sole();
        $this->assertSame([$box->id, ['buyer@example.com'], $this->owner->id], [$m->mail_account_id, $m->recipients, $m->user_id]);
        $this->assertSame('digital', $m->attachments[0]['type']);
        $this->assertStringNotContainsString((string) $d->secret(), $m->body);
    }

    public function test_digital_email_attaches_the_file_shows_the_code_and_embeds_the_logo_without_links(): void
    {
        // BUG-5113 (طلب حسن 26/12): الملف مرفق لا رابط، والرمز في بطاقة، والشعار مضمَّن، واتجاه عربي على كل عنصر
        Storage::fake('local');
        \App\Mailbox\MailService::$transport = $smtp = new class extends \Symfony\Component\Mailer\Transport\AbstractTransport
        {
            public array $sent = [];

            protected function doSend(\Symfony\Component\Mailer\SentMessage $message): void
            {
                $this->sent[] = $message->getOriginalMessage();
            }

            public function __toString(): string
            {
                return 'fake://';
            }
        };
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        Storage::disk('local')->put('logos/test.png', $png);
        $est = $this->owner->establishment;
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/test.png']])]);
        $this->mailbox();
        $file = $this->product('file');
        $this->actingAs($this->owner)->post(route('digital.upload', $file), ['file' => UploadedFile::fake()->createWithContent('شهادة.pdf', '%PDF-1.4 cert')])->assertSessionHasNoErrors();
        $code = $this->product('license', ['digital_pattern' => 'XXXX-9999']);
        $d1 = DigitalDelivery::where('invoice_id', $this->sell($file->fresh(), 1)->json('id'))->sole();
        $d2 = DigitalDelivery::where('invoice_id', $this->sell($code, 1)->json('id'))->sole();
        $this->assertTrue(app(DigitalGoods::class)->email(collect([$d1, $d2]), 'buyer@example.com', 'هاء | HAA'));
        $m = MailMessage::where('kind', 'digital')->sole();
        $this->assertSame('sent', $m->fresh()->status);
        $email = $smtp->sent[0];
        $html = $email->getHtmlBody();
        $parts = collect($email->getAttachments());
        $pdf = $parts->first(fn ($a) => $a->getFilename() === 'شهادة.pdf');
        $this->assertNotNull($pdf);
        $this->assertSame('%PDF-1.4 cert', $pdf->getBody());
        $this->assertTrue($parts->contains(fn ($a) => $a->getFilename() === 'logo' && $a->getMediaType() === 'image'));
        $this->assertStringContainsString('src="cid:logo"', $html);
        $this->assertStringContainsString((string) $d2->secret(), $html);
        $this->assertStringContainsString((string) $d2->secret(), $email->getTextBody());
        $this->assertStringContainsString('<td dir="rtl"', $html);
        $this->assertStringNotContainsString($d1->url(), $html);
        $this->assertStringNotContainsString((string) $d2->secret(), $m->fresh()->body);
        $this->assertStringEndsWith('@'.parse_url(config('app.url'), PHP_URL_HOST), $m->message_id); // لا ‎@lfeen.test (نطاق المرسل)
        \App\Mailbox\MailService::$transport = null;
    }

    public function test_mail_direction_follows_the_body_language_not_any_non_ascii_character(): void
    {
        // BUG-5113: الشرطة «—» أو اسم متجر عربي في رسالة إنجليزية كانا يجعلانها rtl
        $html = fn (string $body) => view('mail.outbound', ['message' => new MailMessage(['body' => $body, 'attachments' => []]), 'account' => new MailAccount(['from_name' => 'هاء']), 'est' => null])->render();
        $this->assertStringContainsString('<html lang="en" dir="ltr">', $html('Thank you for buying from هاء — here are your digital purchases.'));
        $this->assertStringContainsString('<html lang="ar" dir="rtl">', $html('شكرًا لشرائك من HAA، وهذه مشترياتك الرقمية.'));
    }

    /** BUG-5129: لا استلام للمنتج الرقمي، فلا يُقبل له الدفع عند الاستلام ولو لم تبقَ طريقة غيره */
    public function test_a_digital_goods_cart_cannot_be_paid_on_delivery(): void
    {
        $p = $this->product('codes');
        $this->import($p, "AAAA-1111\nBBBB-2222");
        $store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'digi-cod', 'name' => 'متجر', 'require_login' => false, 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        $order = ['name' => 'ليان', 'phone' => '0551112277', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $p->id, 'quantity' => 1]]];

        $this->get(route('store.checkout', $store->slug))->assertOk()->assertSee('data-digital-nopay', false)->assertSee('DIGITAL_NOPAY', false);
        $this->postJson(route('store.order', $store->slug), $order)->assertUnprocessable()
            ->assertJsonValidationErrors(['payment' => 'المنتجات الرقمية تُدفع إلكترونيًا']);
        $this->postJson(route('store.order', $store->slug), [...$order, 'payment' => 'on_delivery'])->assertUnprocessable()->assertJsonValidationErrors('payment');
        $this->assertSame(0, OnlineOrder::where('online_store_id', $store->id)->count());

        // مع الدفع الإلكتروني يُقبل الطلب وينتظر الدفع
        $store->update(['addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $this->postJson(route('store.order', $store->slug), [...$order, 'payment' => 'card'])->assertCreated();
        $this->assertSame('pending_payment', OnlineOrder::where('online_store_id', $store->id)->sole()->status);
    }

    public function test_cancelling_a_paid_store_order_returns_unopened_codes(): void
    {
        $p = $this->product('codes');
        $this->import($p, 'AAAA-1111');
        $store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'digi-two', 'name' => 'متجر', 'require_login' => false, 'is_active' => true, 'pickup' => true, 'delivery' => false, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $this->postJson(route('store.order', $store->slug), ['name' => 'ليان', 'phone' => '0551112277', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payment' => 'card'])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $order->forceFill(['status' => 'new', 'payment_method' => null])->save(); // سُدِّد في الفرع
        app(DigitalGoods::class)->deliverOrder($order);
        $this->assertSame(0, DigitalGoods::stockOf($p));
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'cancel']), ['reason' => 'طلب العميل'])->assertSessionHasNoErrors();
        $this->assertSame(1, DigitalGoods::stockOf($p));
        $this->assertNotNull(DigitalDelivery::where('online_order_id', $order->id)->value('revoked_at'));
    }

    public function test_pages_report_and_low_stock_alert(): void
    {
        $p = $this->product('codes', ['digital_low_at' => 1]);
        $this->import($p, "AAAA-1111\nBBBB-2222");
        $this->assertNotContains('digital_low', array_column(Alerts::for($this->owner->fresh()), 'key'));
        $this->sell($p, 1)->assertCreated();
        Alerts::forget($this->owner);
        $this->assertContains('digital_low', array_column(Alerts::for($this->owner->fresh()), 'key'));
        $this->actingAs($this->owner)->get(route('digital.index'))->assertOk()->assertSee($p->name)->assertSee('قاربت على النفاد');
        $this->actingAs($this->owner)->get(route('reports.show', 'sales-digital'))->assertOk()->assertSee($p->name);
        $code = DigitalCode::where('product_id', $p->id)->where('status', 'available')->sole();
        $this->actingAs($this->owner)->post(route('digital.void', $code->id), ['note' => 'تالف'])->assertSessionHasNoErrors();
        $this->assertSame('void', $code->fresh()->status);
        $this->assertSame(0, DigitalGoods::stockOf($p));
        // الصنف الرقمي لا يُرى لمنشأة أخرى
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            \App\Support\Addons::enableFor($other->establishment, 'digital_goods'); // بالإضافة مفعّلة يبقى الصنف مخفيًا عنها
            $this->actingAs($other)->get(route('digital.product', $p))->assertNotFound();
        }
    }
}
