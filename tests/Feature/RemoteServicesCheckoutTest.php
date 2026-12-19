<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\MessageLog;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\OrderDeliverable;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** متجر خدمات بلا استلام ولا توصيل: الخدمة المنفّذة عن بُعد لا تعلق في خطوة الاستلام، وتُطلب بتسليم عن بُعد */
class RemoteServicesCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
    }

    private function store(bool $pickup, bool $delivery): OnlineStore
    {
        return OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'srv-'.Str::lower(Str::random(6)), 'name' => 'متجر خدمات', 'is_active' => true, 'pickup' => $pickup, 'delivery' => $delivery]);
    }

    private function product(string $type, ?string $way = null): Product
    {
        $sku = 'SV-'.Str::upper(Str::random(5));
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'إعداد أسئلة '.$sku, 'sku' => $sku, 'type' => $type, 'unit' => 'حبة', 'price' => 100, 'cost' => 0, 'is_active' => 1])->assertSessionHasNoErrors();
        $p = Product::where('sku', $sku)->firstOrFail();
        if ($way) {
            $p->update(['order_form' => ['settings' => ['delivery' => $way]]]);
        }

        return $p->fresh();
    }

    private function order(OnlineStore $store, Product $p, string $fulfilment = 'pickup')
    {
        return $this->postJson(route('store.order', $store->slug), ['name' => 'حسن', 'phone' => '0551112233', 'fulfilment' => $fulfilment, 'consent' => 1, 'items' => [['product_id' => $p->id, 'quantity' => 1]]]);
    }

    private function remote(OnlineStore $store, Product $p): bool
    {
        return (bool) collect($this->get(route('store.checkout', $store->slug))->assertOk()->viewData('products'))->firstWhere('id', $p->id)['remote'];
    }

    public function test_service_in_a_store_without_pickup_or_delivery_is_ordered_for_remote_delivery(): void
    {
        $store = $this->store(false, false);
        $service = $this->product('service');
        $this->assertTrue($this->remote($store, $service));
        $res = $this->order($store, $service)->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->assertSame('digital', $order->fulfilment);
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('بلا استلام ولا توصيل: يتابع المتجر طلبك معك');

        // الصنف المخزني يحتاج استلامًا أو توصيلًا، فلا يُقبل في هذا المتجر
        $item = $this->product('stock');
        $this->assertFalse($this->remote($store, $item));
        $this->order($store, $item)->assertUnprocessable()->assertJsonValidationErrors('fulfilment');
    }

    public function test_store_with_pickup_keeps_the_choice_unless_the_service_is_delivered_remotely(): void
    {
        $store = $this->store(true, false);
        $plain = $this->product('service');
        $this->assertFalse($this->remote($store, $plain));
        $this->order($store, $plain)->assertCreated();
        $this->assertSame('pickup', OnlineOrder::latest('id')->first()->fulfilment);

        foreach (['online', 'digital'] as $way) {
            $session = $this->product('service', $way);
            $this->assertTrue($this->remote($store, $session));
            $this->order($store, $session)->assertCreated();
            $this->assertSame('digital', OnlineOrder::latest('id')->first()->fulfilment);
        }

        // خدمة تُستلم من المتجر تبقى على الاستلام
        $this->assertFalse($this->remote($store, $this->product('service', 'pickup')));
    }
    public function test_merchant_delivers_a_file_a_link_and_text_that_the_customer_finds_on_the_order_page(): void
    {
        Storage::fake('local');
        $store = $this->store(false, false);
        $this->order($store, $this->product('service'))->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $show = fn () => $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk();
        $show()->assertSee('تسليم العمل للعميل')->assertSee('data-deliver-empty', false)->assertSee('id="dlg-deliver"', false);
        $add = fn (array $d) => $this->actingAs($this->owner)->from(route('online-orders.show', $order))->post(route('online-orders.deliverables.store', $order), $d);

        $add(['kind' => 'file', 'file' => UploadedFile::fake()->createWithContent('questions.pdf', '%PDF-1.4 test'), 'name' => 'الأسئلة النهائية'])->assertSessionHasNoErrors();
        $add(['kind' => 'link', 'link' => 'https://drive.example.com/f/1', 'note' => 'المجلد كاملًا'])->assertSessionHasNoErrors();
        $add(['kind' => 'text', 'body' => "السؤال الأول\nالسؤال الثاني", 'name' => 'نص الأسئلة'])->assertSessionHasNoErrors();
        // الحقل المطلوب حسب النوع، والرابط https فقط، والملف من الأنواع المسموحة
        $add(['kind' => 'file'])->assertSessionHasErrors('file');
        $add(['kind' => 'link', 'link' => 'http://x.example.com'])->assertSessionHasErrors('link');
        $add(['kind' => 'text', 'body' => ''])->assertSessionHasErrors('body');
        $add(['kind' => 'file', 'file' => UploadedFile::fake()->createWithContent('run.exe', 'MZ')])->assertSessionHasErrors('file');
        $this->assertSame(['file', 'link', 'text'], OrderDeliverable::where('online_order_id', $order->id)->orderBy('id')->pluck('kind')->all());
        // تنبيه واحد للعميل وإن سُلِّم أكثر من شيء
        $this->assertSame(1, MessageLog::where('kind', 'order_delivered')->where('establishment_id', $order->establishment_id)->count());

        $track = $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('ما سلّمه المتجر لطلبك')->assertSee('الأسئلة النهائية')
            ->assertSee('https://drive.example.com/f/1', false)->assertSee('السؤال الثاني')->assertSee('data-copy-text', false);
        $file = OrderDeliverable::where('online_order_id', $order->id)->where('kind', 'file')->sole();
        $this->get(route('store.deliverable', $file->token))->assertOk();
        $this->assertStringContainsString('.pdf', $this->get(route('store.deliverable', $file->token))->headers->get('content-disposition'));
        $show()->assertSee('نص الأسئلة')->assertDontSee('data-deliver-empty', false);

        // الحذف يزيل الملف من القرص ومن صفحة العميل
        $this->actingAs($this->owner)->delete(route('online-orders.deliverables.destroy', [$order, $file->id]))->assertRedirect();
        Storage::disk('local')->assertMissing($file->path);
        $this->get(route('store.track', $order->public_token))->assertDontSee('الأسئلة النهائية');

        // طلب ملغي لا يُسلَّم له شيء
        $order->update(['status' => 'cancelled']);
        $add(['kind' => 'text', 'body' => 'x'])->assertSessionHasErrors('kind');
    }

    public function test_another_establishment_cannot_deliver_to_the_order(): void
    {
        $store = $this->store(false, false);
        $this->order($store, $this->product('service'))->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->get()->first(fn ($u) => $u->can('sell'));
        if (! $other) {
            $this->markTestSkipped('لا توجد منشأة أخرى في البيانات التجريبية');
        }
        $this->actingAs($other)->post(route('online-orders.deliverables.store', $order), ['kind' => 'text', 'body' => 'x'])->assertForbidden();
        $this->assertSame(0, OrderDeliverable::count());
    }
}
