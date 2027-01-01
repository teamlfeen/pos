<?php

namespace Tests\Feature;

use App\Jobs\SendMailMessage;
use App\Models\CashRegister;
use App\Models\DigitalDelivery;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** الطلب الرقمي (BUG-5113): يختار العميل طريقة الاستلام، ويصل فور الدفع بلا مراحل تجهيز، ويكتمل بفاتورته */
class DigitalDeliveryChoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Mail::fake();
        Storage::fake('local');
        Bus::fake([SendMailMessage::class]);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'digi-choice', 'name' => 'متجر رقمي', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        MailAccount::create(['establishment_id' => $this->owner->establishment_id, 'provider' => 'gmail', 'from_name' => 'المتجر', 'from_address' => 'sales@lfeen.test',
            'username' => 'sales@lfeen.test', 'secret' => 'x', 'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'is_active' => true]);
    }

    /** منتج ملف، ومرفوع ملفه ما لم يُطلب غير ذلك */
    private function file(string $send = 'default', string $prep = 'ready', bool $upload = true): Product
    {
        $sku = 'DF-'.Str::upper(Str::random(5));
        $this->actingAs($this->owner)->post(route('products.store'), [
            'name' => 'ملف '.$sku, 'sku' => $sku, 'type' => 'digital', 'digital_kind' => 'file', 'unit' => 'حبة', 'price' => 10, 'cost' => 0, 'is_active' => 1, 'digital_send' => $send, 'digital_prep' => $prep,
        ])->assertSessionHasNoErrors();
        $p = Product::where('sku', $sku)->firstOrFail();
        if ($upload) {
            $this->post(route('digital.upload', $p), ['file' => UploadedFile::fake()->createWithContent('kwl.pdf', '%PDF-1.4 KWL')])->assertSessionHasNoErrors();
        }
        auth()->logout();

        return $p->fresh();
    }

    private function order(Product $p, array $extra = [], string $phone = '0551113344')
    {
        return $this->postJson(route('store.order', $this->store->slug), $extra + ['name' => 'هند', 'phone' => $phone, 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payment' => 'card']);
    }

    private function pay(OnlineOrder $order): void
    {
        $this->confirmCard($order);
        $pay = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->postJson('/payments/simulator/'.$pay->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.pay.result', [$order->public_token, $pay->public_id]));
    }

    public function test_customer_chooses_email_and_the_paid_order_is_delivered_and_completed_without_preparation_steps(): void
    {
        $p = $this->file();
        // الطرق المتاحة تصل إلى صفحة الدفع ليختار العميل منها
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('\u0022dways\u0022:[\u0022page\u0022,\u0022email\u0022]', false)->assertSee('data-digital-ways', false)
            // زر «متابعة» في خطوة التسليم يبقى بعد كتابة الطرق في جسمها، وإلا علق العميل عندها (طلب حسن 26/12)
            ->assertSee('data-step-foot', false)->assertSee("body.append(foot)", false)->assertSee('const DAUTO = DIGITAL && !DPICK && !NEED_MAIL', false);
        // البريد يحتاج عنوانًا صحيحًا
        $this->order($p, ['digital_send' => 'email', 'digital_email' => 'not-an-email'])->assertUnprocessable()->assertJsonValidationErrors('digital_email');
        // واتساب لم يتحه المتجر لهذا المنتج
        $this->order($p, ['digital_send' => 'whatsapp'])->assertUnprocessable()->assertJsonValidationErrors('digital_send');
        $this->order($p, ['digital_send' => 'email', 'digital_email' => 'Hind@Example.com'])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->assertSame(['digital', 'email', 'hind@example.com'], [$order->fulfilment, $order->digital_send, $order->digital_email]);
        $this->assertSame('hind@example.com', $order->party->email); // العميل بلا بريد في ملفه: يُحفظ له
        $this->pay($order);

        $d = DigitalDelivery::where('online_order_id', $order->id)->sole();
        $this->assertSame(['hind@example.com'], MailMessage::where('kind', 'digital')->sole()->recipients);
        $this->assertNotNull($d->fresh()->emailed_at);
        // لا تجهيز: الفاتورة آليًا من صندوق الفرع المفتوح والطلب مكتمل
        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertNotNull($order->invoice_id);
        $this->assertStringContainsString('تسليم رقمي', $order->invoice->notes);
        $this->assertSame(['new', 'completed'], array_column($order->timeline(), 0));
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('شكرًا لك! تم التسليم.')->assertSee($d->url(), false)
            ->assertDontSee('قيد التنفيذ')->assertDontSee('جاهز للتسليم')->assertDontSee('سنؤكده خلال دقائق')->assertDontSee('غلّف المنتج هدية')
            ->assertSeeInOrder(['data-track-digital', 'data-track-items'], false);
    }

    /** BUG-5244 (طلب حسن 29/12): من اختار «صفحة الطلب فقط» لا يُطلب منه بريد، والبريد إجباري لطريقة البريد وحدها */
    public function test_page_only_needs_no_email_but_the_email_way_does(): void
    {
        $p = $this->file();
        $this->order($p, ['digital_send' => 'email'], '0551113344')->assertUnprocessable()->assertJsonValidationErrors('digital_email');
        $this->order($p, ['digital_send' => 'page'], '0551113344')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->assertSame(['page', null], [$order->digital_send, $order->digital_email]);
        $this->assertNull($order->party->email);
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('data-dmail-hint', false)->assertDontSee('placeholder="name@example.com" required', false);
    }

    public function test_without_an_open_shift_the_order_waits_for_its_invoice_but_the_customer_sees_it_delivered(): void
    {
        $p = $this->file();
        RegisterSession::query()->update(['closed_at' => now()]);
        $this->assertFalse(CashRegister::whereHas('openSession')->exists());
        // البريد اختياري لصفحة الطلب، وإن كُتب فيجب أن يكون صحيحًا (BUG-5244)
        $this->order($p, ['digital_send' => 'page', 'digital_email' => 'not-an-email'], '0551113355')->assertUnprocessable()->assertJsonValidationErrors('digital_email');
        $this->order($p, ['digital_send' => 'page', 'digital_email' => 'hind5@example.com'], '0551113355')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        // يُحفظ في ملفه، لكنه اختار صفحة الطلب: لا بريد
        $this->assertSame(['page', 'hind5@example.com'], [$order->digital_send, $order->party->email]);
        $this->pay($order);

        $order->refresh();
        $this->assertSame(['new', null], [$order->status, $order->invoice_id]);
        $this->assertSame(0, MailMessage::where('kind', 'digital')->count());
        $this->assertNotNull($order->digitalDelivered());
        $this->assertSame('completed', $order->stage());
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('data-digital-done', false)->assertSee('سُلِّمت مشترياتك الرقمية، وتجدها أدناه.')
            ->assertDontSee('سنؤكده خلال دقائق')->assertDontSee('قيد التنفيذ')->assertSee('سؤال عن المنتج، أو مشكلة في التحميل');
        // التاجر يرى اختيار العميل ويفوتره حين يفتح الوردية
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('data-digital-choice', false)->assertSee('صفحة الطلب فقط');
    }

    public function test_whatsapp_choice_is_shown_to_the_merchant_and_orders_without_a_choice_keep_the_profile_email(): void
    {
        $p = $this->file('both');
        Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'هند', 'phone' => '0551113366', 'email' => 'hind@example.com']);
        $this->order($p, ['digital_send' => 'whatsapp', 'digital_email' => 'hind@example.com'], '0551113366')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->pay($order);
        $this->assertSame(0, MailMessage::where('kind', 'digital')->count()); // اختار واتساب لا البريد
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('ويرسلها المتجر إلى واتساب على رقم جوالك');
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('واتساب — أرسلها إليه من الزر أعلاه')->assertSee('wa.me/966551113366', false);
        auth()->logout();

        // واجهة لا تسأل (التطبيق): كما ضبطه المتجر، إلى بريد ملف العميل
        $this->order($p, [], '0551113366')->assertCreated();
        $legacy = OnlineOrder::latest('id')->first();
        $this->assertNull($legacy->digital_send);
        $this->pay($legacy);
        $this->assertSame(['hind@example.com'], MailMessage::where('kind', 'digital')->sole()->recipients);
    }

    public function test_a_product_set_to_be_prepared_or_an_order_with_a_note_waits_for_the_store_and_its_invoice_delivers_and_emails(): void
    {
        // التاجر يحدد الجاهزية من نافذة المنتج
        $p = $this->file('default', 'prepare');
        $this->assertSame('prepare', $p->digital['prep']);
        $this->assertSame('prepare', $p->formValues()['digital_prep']);
        $this->get(route('store.product', [$this->store->slug, $p->public_id]))->assertOk()->assertSee('يجهّزه المتجر بعد طلبك')->assertDontSee('ملف يصلك فور تأكيد الدفع');
        $this->order($p, ['digital_send' => 'email', 'digital_email' => 'hind@example.com'], '0551113377')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->pay($order);
        $order->refresh();
        // لا تسليم ولا بريد ولا فاتورة: يمر بمراحل التنفيذ
        $this->assertSame(['new', null, 0, 0], [$order->status, $order->invoice_id, DigitalDelivery::where('online_order_id', $order->id)->count(), MailMessage::where('kind', 'digital')->count()]);
        $this->assertSame(['new', 'accepted', 'ready', 'completed'], array_column($order->timeline(), 0));
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('ويجهّزه المتجر ثم يسلّمك منتجاتك الرقمية')->assertSee('قيد التنفيذ')->assertDontSee('data-digital-done', false);
        // التاجر يكمله بالفاتورة: يُسلَّم الملف ويُرسل إلى البريد الذي اختاره العميل
        $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => (float) $order->total]]])->assertCreated();
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(1, DigitalDelivery::where('online_order_id', $order->id)->count());
        $this->assertSame(['hind@example.com'], MailMessage::where('kind', 'digital')->sole()->recipients);
        auth()->logout();

        // منتج جاهز، لكن العميل كتب ملاحظة: لا يُعد جاهزًا
        $ready = $this->file();
        $this->order($ready, ['digital_send' => 'page', 'digital_email' => 'hind8@example.com', 'notes' => 'أضيفوا اسم المدرسة في الغلاف'], '0551113388')->assertCreated();
        $noted = OnlineOrder::latest('id')->first();
        $this->pay($noted);
        $this->assertSame(['new', 0], [$noted->fresh()->status, DigitalDelivery::where('online_order_id', $noted->id)->count()]);

        // ملف لم يُرفع بعد: لا يُسلَّم فورًا
        $empty = $this->file('default', 'ready', false);
        $this->order($empty, ['digital_send' => 'page', 'digital_email' => 'hind9@example.com'], '0551113399')->assertCreated();
        $pending = OnlineOrder::latest('id')->first();
        $this->pay($pending);
        $this->assertSame(['new', 0], [$pending->fresh()->status, DigitalDelivery::where('online_order_id', $pending->id)->count()]);
    }

    public function test_the_store_download_button_downloads_the_file_directly(): void
    {
        $p = $this->file();
        $this->order($p, ['digital_send' => 'page', 'digital_email' => 'hind@example.com'], '0551113300')->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->pay($order);
        $d = DigitalDelivery::where('online_order_id', $order->id)->sole();
        // زر «تحميل» في صفحات المتجر يحوّل إلى الرابط الموقّع فيبدأ التحميل بلا صفحة وسيطة (طلب حسن)
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee($d->url().'?download=1', false);
        $to = $this->get(route('digital.show', $d->token).'?download=1')->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/dl/'.$d->token.'/file?', $to);
        $this->get($to)->assertOk()->assertDownload();
        $this->assertSame(1, $d->fresh()->downloads);
        // بلا ?download=1 تبقى صفحة التسليم كما هي
        $this->get(route('digital.show', $d->token))->assertOk()->assertSee('data-download', false);
    }
}
