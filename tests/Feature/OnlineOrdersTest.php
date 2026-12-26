<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\MessageLog;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\User;
use App\Services\MessageCredits;
use App\Services\OnlineOrderService;
use App\Services\PriceLists;
use App\Services\Reservations;
use App\Support\Alerts;
use App\Support\OrderUpdates;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OnlineOrdersTest extends TestCase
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
        $this->withoutMiddleware(ThrottleRequests::class); // حد الطلبات (6 بالدقيقة) يتجرب في test_order_is_throttled
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'test-shop', 'name' => 'متجر التجربة', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->pluck('product_id'))->firstOrFail();
        $this->product->update(['price' => 40, 'tax_rate_id' => null, 'vat_rate' => null]);
        $this->setStock(5);
        $this->store->update(['min_order' => 20, 'delivery_fee' => 15, 'free_delivery_over' => 300]);
    }

    private function setStock(float $qty): void
    {
        DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $this->product->id])->update(['quantity' => $qty]);
    }

    private function order(float $qty = 2, array $more = [])
    {
        return $this->postJson(route('store.order', $this->store->slug), $more + [
            'name' => 'سارة', 'phone' => '+966 55 111 2233', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
        ]);
    }

    public function test_store_page_lists_products_with_price_and_stock(): void
    {
        $this->get(route('store.show', $this->store->slug))->assertOk()->assertSee($this->store->name)->assertSee($this->product->name)->assertSee('الدفع عند الاستلام');
        $this->get('/s/no-such-store')->assertNotFound();
    }

    public function test_store_sells_at_the_online_price_and_the_shop_keeps_its_own_price(): void
    {
        PriceLists::setOnline($this->product, 45);

        $page = $this->get(route('store.show', $this->store->slug))->assertOk();
        $this->assertSame(45.0, (float) collect($page->viewData('products'))->firstWhere('id', $this->product->id)['price']);
        $item = [['product_id' => $this->product->id, 'quantity' => 2]];
        $this->assertEquals(90, $this->postJson(route('store.quote', $this->store->slug), ['items' => $item, 'fulfilment' => 'pickup'])->json('subtotal'));
        $order = OnlineOrder::where('number', $this->order()->assertCreated()->json('number'))->firstOrFail();
        $this->assertEquals(90, $order->total);

        // الصنف بلا سعر أونلاين يُباع بسعر المحل
        PriceLists::setOnline($this->product, null);
        $this->assertEquals(80, $this->postJson(route('store.quote', $this->store->slug), ['items' => $item, 'fulfilment' => 'pickup'])->json('subtotal'));
    }

    public function test_quote_adds_delivery_fee_until_the_free_threshold(): void
    {
        $item = [['product_id' => $this->product->id, 'quantity' => 2]];
        $q = $this->postJson(route('store.quote', $this->store->slug), ['items' => $item, 'fulfilment' => 'delivery'])->assertOk();
        $this->assertEquals(80, $q->json('subtotal'));
        $this->assertEquals(15, $q->json('delivery'));
        $this->assertEquals(95, $q->json('total'));
        $this->assertEquals(0, $this->postJson(route('store.quote', $this->store->slug), ['items' => $item, 'fulfilment' => 'pickup'])->json('delivery'));
        $this->store->update(['free_delivery_over' => 80]);
        $this->assertEquals(0, $this->postJson(route('store.quote', $this->store->slug), ['items' => $item, 'fulfilment' => 'delivery'])->json('delivery'));
    }

    public function test_placing_an_order_creates_the_customer_by_phone_and_a_tracking_link(): void
    {
        $res = $this->order()->assertCreated();
        $order = OnlineOrder::where('number', $res->json('number'))->firstOrFail();
        $this->assertStringStartsWith('WEB-', $order->number);
        $this->assertSame('0551112233', $order->customer_phone);
        $this->assertSame('new', $order->status);
        $this->assertEquals(80, $order->total);
        $this->assertSame('0551112233', $order->party->phone);
        $res->assertJsonPath('url', route('store.track', $order->public_token));
        $this->get($res->json('url'))->assertOk()->assertSee($order->number)->assertSee('استلمنا طلبك');

        // نفس الجوال = نفس العميل
        $this->order(1, ['name' => 'سارة م'])->assertCreated();
        $this->assertSame(1, Party::where('phone', '0551112233')->count());
    }

    public function test_order_validation(): void
    {
        $this->order(2, ['phone' => '12345'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->order(2, ['fulfilment' => 'delivery'])->assertUnprocessable()->assertJsonValidationErrors('address');
        $this->order(0.25)->assertUnprocessable()->assertJsonValidationErrors('items'); // أقل من الحد الأدنى 20
        $this->order(6)->assertUnprocessable()->assertJsonValidationErrors('items'); // المتوفر 5
        $this->order(2, ['website' => 'http://spam'])->assertUnprocessable();
        $this->store->update(['delivery' => false]);
        $this->order(2, ['fulfilment' => 'delivery', 'address' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('fulfilment');
        $this->store->update(['is_active' => false]);
        $this->order()->assertUnprocessable()->assertJsonValidationErrors('store');
        $this->assertSame(0, OnlineOrder::count());
    }

    public function test_sidebar_shows_the_count_of_new_orders(): void
    {
        $this->order()->assertCreated();
        $this->order(1, ['phone' => '0551112244'])->assertCreated();
        Alerts::forget($this->owner);
        $html = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#'.preg_quote(route('online-orders.index'), '#').'"[^>]*>.*?<span class="nav-count"[^>]*>2</span>#s', $html);
        $this->assertStringContainsString('aria-label="طلبان بانتظار الإجراء"', $html);

        // القبول يُخرجه من العدد
        $this->actingAs($this->owner)->post(route('online-orders.action', [OnlineOrder::latest('id')->first(), 'accept']))->assertRedirect();
        $this->assertStringContainsString('aria-label="طلب واحد بانتظار الإجراء"', $this->actingAs($this->owner)->get(route('dashboard'))->getContent());
    }

    /** TAS-3280: رسائل حالة الطلب للعميل تُرسل للحالة المفعّلة فقط، بنص التاجر ومتغيراته */
    public function test_order_status_messages_follow_the_store_settings(): void
    {
        MessageCredits::move($this->owner->establishment, 'grant', 5);
        $sent = fn () => MessageLog::where(['establishment_id' => $this->owner->establishment_id, 'kind' => 'order_status'])->count();

        // الافتراضي مطفأ: القبول لا يرسل شيئًا
        $order = OnlineOrder::where('number', $this->order(1)->json('number'))->first();
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertRedirect();
        $this->assertSame(0, $sent());

        // التاجر يفعّل «جاهز للاستلام» بنصه، ويبقى القبول مطفأ
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $this->store->only(['name', 'slug', 'branch_id', 'location_id', 'stock_source']) + ['pickup' => 1, 'delivery' => 1, 'is_active' => 1,
            'order_updates' => ['accepted' => ['on' => 0, 'text' => ''], 'ready' => ['on' => 1, 'text' => 'أهلًا {name}، طلبك {number} جاهز في {store} بمبلغ {total}: {url}'], 'out_for_delivery' => ['on' => 1, 'text' => '']]])
            ->assertSessionHasNoErrors();
        $conf = OrderUpdates::settings($this->store->fresh());
        $this->assertTrue($conf['ready']['on']);
        $this->assertFalse($conf['accepted']['on']);
        $this->assertSame(__(OrderUpdates::STATUSES['out_for_delivery'][2]), $conf['out_for_delivery']['text']); // الفارغ = النص الافتراضي

        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'ready']))->assertRedirect();
        $this->assertSame('ready', $order->fresh()->status);
        $this->assertSame(1, $sent());
        $text = OrderUpdates::render($order->fresh(), $conf['ready']['text']);
        $this->assertStringStartsWith('أهلًا سارة، طلبك '.$order->number.' جاهز في متجر التجربة بمبلغ 40.00 ر.س: http', $text);
        $this->assertStringContainsString($order->public_token, $text);

        // حفظ المتجر من مكان لا يرسل الرسائل لا يمسحها
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $this->store->only(['name', 'slug', 'branch_id', 'location_id', 'stock_source']) + ['pickup' => 1, 'delivery' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(OrderUpdates::settings($this->store->fresh())['ready']['on']);
    }

    public function test_accepting_reserves_stock_and_cancelling_releases_it(): void
    {
        $order = OnlineOrder::where('number', $this->order(4)->json('number'))->first();
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertRedirect();
        $this->assertSame('accepted', $order->fresh()->status);

        // البيع من الرف ما ياخذ المحجوز، والطلب الثاني يشوف المتاح بعد الحجز
        $sell = fn (float $q) => $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => $q]], 'payments' => [['method' => 'cash', 'amount' => 40 * $q]]]);
        $sell(2)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->order(2)->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'cancel']), ['reason' => 'الصنف تالف'])->assertRedirect();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('store', $order->fresh()->cancelled_by);
        $sell(2)->assertCreated();
    }

    public function test_store_reserves_on_order_by_default_and_rejection_releases_it(): void
    {
        $this->assertSame('order', $this->store->fresh()->reserveOn());
        $order = OnlineOrder::where('number', $this->order(4)->json('number'))->first();
        $this->assertTrue($order->holds_stock);
        $this->assertSame('new', $order->status);
        // الكمية محجوزة قبل القبول: لا تُباع من الرف ولا لعميل آخر
        $this->assertEquals(4, Reservations::reserved($this->store->location_id)[$this->product->id]);
        $this->order(2)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertStringContainsString('كميتها محجوزة', json_encode(Alerts::for($this->owner), JSON_UNESCAPED_UNICODE));
        // القبول لا يرفض طلبًا حجز كميته
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();
        $this->assertSame('accepted', $order->fresh()->status);
        $this->post(route('online-orders.action', [$order, 'cancel']), ['reason' => 'نفد'])->assertRedirect();
        $this->assertSame([], Reservations::reserved($this->store->location_id));

        // رفض طلب جديد يفك حجزه
        $second = OnlineOrder::where('number', $this->order(5)->json('number'))->first();
        $this->assertEquals(5, Reservations::reserved($this->store->location_id)[$this->product->id]);
        $this->post(route('online-orders.action', [$second, 'cancel']), ['reason' => 'رفض'])->assertRedirect();
        $this->assertSame([], Reservations::reserved($this->store->location_id));
    }

    public function test_reserve_on_accept_keeps_the_old_flow(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $this->store->only(['name', 'slug', 'branch_id', 'location_id', 'stock_source']) + ['pickup' => 1, 'is_active' => 1, 'reserve_on' => 'accept'])
            ->assertSessionHasNoErrors();
        $this->assertSame('accept', $this->store->fresh()->reserve_on);
        $order = OnlineOrder::where('number', $this->order(4)->json('number'))->first();
        $this->assertFalse($order->holds_stock);
        $this->assertSame([], Reservations::reserved($this->store->location_id));
        $this->order(2)->assertCreated(); // قبل القبول يُقبل طلب آخر بالكمية نفسها
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertOk()->assertSee('name="reserve_on"', false);
    }

    public function test_platform_can_lock_the_reservation_and_hide_it_from_merchants(): void
    {
        $this->store->update(['reserve_on' => 'accept']);
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.store-settings.edit'))->assertOk()->assertSee('حجز الكمية لطلبات المتجر');
        $this->put(route('admin.store-settings.update'), ['reserve' => 'order'])->assertSessionHasNoErrors();
        $this->assertSame('order', OnlineStore::reserveLock());
        $this->assertSame('order', $this->store->fresh()->reserveOn());

        // التاجر لا يرى الخيار، وما يرسله لا يغيّر شيئًا
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertOk()->assertDontSee('name="reserve_on"', false);
        $this->put(route('online-stores.update', $this->store), $this->store->only(['name', 'slug', 'branch_id', 'location_id', 'stock_source']) + ['pickup' => 1, 'is_active' => 1, 'reserve_on' => 'accept'])->assertSessionHasNoErrors();
        $this->assertTrue(OnlineOrder::where('number', $this->order(2)->json('number'))->first()->holds_stock);

        $this->actingAs($admin, 'platform')->put(route('admin.store-settings.update'), ['reserve' => 'merchant'])->assertSessionHasNoErrors();
        $this->assertNull(OnlineStore::reserveLock());
        $this->assertSame('accept', $this->store->fresh()->reserveOn()); // اختيار التاجر المحفوظ يعود
    }

    public function test_platform_can_lock_the_reservation_for_one_store_only(): void
    {
        // TAS-2879: التثبيت لمتجر منشأة بعينها من صفحتها في لوحة المنصة (ضوابط المنشأة)، ويتقدم على العام
        $this->store->update(['reserve_on' => 'order']);
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $est = $this->store->establishment;
        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $est))->assertOk()->assertSee('حجز كمية طلبات المتجر الإلكتروني');
        $this->put(route('admin.stores.pos-controls', $est), ['c' => ['online_reserve' => 'accept'], 'reason' => 'متجر مرتجعات كثيرة'])->assertSessionHasNoErrors();
        $this->assertSame('accept', $this->store->fresh()->reserveOn());
        $this->assertNull(OnlineStore::reserveLock()); // بقية المتاجر يختار تجارها

        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertOk()->assertDontSee('name="reserve_on"', false);
        $this->put(route('online-stores.update', $this->store), $this->store->only(['name', 'slug', 'branch_id', 'location_id', 'stock_source']) + ['pickup' => 1, 'is_active' => 1, 'reserve_on' => 'order'])->assertSessionHasNoErrors();
        $this->assertFalse(OnlineOrder::where('number', $this->order(2)->json('number'))->first()->holds_stock);

        // يتقدم على التثبيت العام، وفتحه يعيد اختيار التاجر
        PlatformSetting::put('online_reserve', ['lock' => 'order']);
        $this->assertSame('accept', $this->store->fresh()->reserveOn());
        $this->actingAs($admin, 'platform')->put(route('admin.stores.pos-controls', $est), ['c' => ['online_reserve' => ''], 'reason' => 'إلغاء التثبيت'])->assertSessionHasNoErrors();
        $this->assertSame('order', $this->store->fresh()->reserveOn());
        PlatformSetting::put('online_reserve', null);
        $this->assertSame('order', $this->store->fresh()->reserveOn());
    }

    public function test_pos_turns_the_order_into_an_invoice_at_the_ordered_price_with_delivery(): void
    {
        $order = OnlineOrder::where('number', $this->order(2, ['fulfilment' => 'delivery', 'address' => 'حي النرجس'])->json('number'))->first();
        $this->assertEquals(95, $order->total);
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'ready']))->assertRedirect();
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'dispatch']))->assertRedirect();
        $this->assertSame('out_for_delivery', $order->fresh()->status);

        $this->product->update(['price' => 99]); // تغيّر السعر بعد الطلب: العميل يدفع اللي شافه
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id, 'online' => $order->id]))->assertOk()->assertSee($order->number)->assertSee('w'.$order->id)
            ->assertSee('const AUTO_REQ = "w'.$order->id.'"', false); // الطلب لا تحل محله فاتورة محفوظة على الجهاز (BUG-4381)
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertSee('const AUTO_REQ = null', false);

        $res = $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => 100]]])->assertCreated();
        $invoice = Invoice::findOrFail($res->json('id'));
        $this->assertEquals(95, $invoice->total);
        $this->assertSame($order->id, $invoice->online_order_id);
        $this->assertTrue($invoice->items->contains('name', 'رسوم التوصيل'));
        $this->assertEquals(3, (float) DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $this->product->id])->value('quantity'));
        $fresh = $order->fresh();
        $this->assertSame('completed', $fresh->status);
        $this->assertSame($invoice->id, $fresh->invoice_id);
        $this->assertSame([], Reservations::reserved($this->store->location_id));

        // مرة ثانية ما تتفوتر
        $this->actingAs($this->owner)->postJson(route('online-orders.invoice', $order), ['cash_register_id' => $this->register->id, 'payments' => [['method' => 'cash', 'amount' => 100]]])->assertUnprocessable();
        $this->get(route('store.track', $order->public_token))->assertSee('عرض الفاتورة الضريبية');

        // التقرير: الطلب المكتمل برقم فاتورته، والفلتر بالحالة
        $this->actingAs($this->owner)->get(route('reports.show', ['online-orders', 'range' => 'today']))->assertOk()->assertSee($order->number)->assertSee($invoice->number)->assertSee('مبيعات المكتمل');
        $this->actingAs($this->owner)->get(route('reports.show', ['online-orders', 'range' => 'today', 'order_status' => 'cancelled']))->assertOk()->assertDontSee($order->number);
    }

    public function test_pos_shows_the_online_order_as_an_order_card_not_an_invoice(): void
    {
        $order = OnlineOrder::where('number', $this->order(2)->json('number'))->first();
        $res = $this->actingAs($this->owner)->getJson(route('pos.ping', ['register' => $this->register->id]))->assertOk()
            ->assertJsonPath('online.0.fulfilment_label', 'استلام من الفرع')->assertJsonPath('online.0.paid', false)
            ->assertJsonPath('online.0.items_count', 1)->assertJsonPath('online.0.lines.0.name', $this->product->name)
            ->assertJsonPath('online.0.show_url', route('online-orders.show', $order));
        // زر «قبول الطلب» في البطاقة يرسل إلى إجراء الطلب نفسه، والطلب يبقى بلا فاتورة
        $this->post(str_replace('__A__', 'accept', $res->json('online.0.action_url')))->assertRedirect();
        $this->assertSame('accepted', $order->fresh()->status);
        $this->assertNull($order->fresh()->invoice_id);
        $this->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('طلبات المتجر الإلكتروني')->assertSee('id="onlineDlg"', false)->assertDontSee('id="onlineBox"', false);
    }

    public function test_order_is_throttled(): void
    {
        $this->withMiddleware(ThrottleRequests::class);
        foreach (range(1, 6) as $i) {
            $this->order(2, ['phone' => '12'])->assertUnprocessable();
        }
        $this->order()->assertStatus(429);
    }

    public function test_customer_can_cancel_only_before_preparation(): void
    {
        $a = OnlineOrder::where('number', $this->order(1)->json('number'))->first();
        $this->post(route('store.cancel', $a->public_token))->assertRedirect();
        $this->assertSame('customer', $a->fresh()->cancelled_by);

        $b = OnlineOrder::where('number', $this->order(1)->json('number'))->first();
        $this->actingAs($this->owner)->post(route('online-orders.action', [$b, 'accept']));
        auth()->logout();
        $this->post(route('store.cancel', $b->public_token))->assertSessionHas('error');
        $this->assertSame('accepted', $b->fresh()->status);
    }

    public function test_staff_screens_and_store_settings(): void
    {
        $order = OnlineOrder::where('number', $this->order(1)->json('number'))->first();
        $this->actingAs($this->owner)->get(route('online-orders.index'))->assertOk()->assertSee($order->number);
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()->assertSee('قبول وبدء التجهيز')
            ->assertDontSee('list="cn-reasons"', false)->assertSee('العنوان خارج نطاق التوصيل'); // أسباب الإلغاء أزرار لا قائمة datalist
        // BUG-4254: جدول الأصناف بحشوة أضيق على الجوال فلا يُقص عمود الإجمالي
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertSee('<table class="table max-sm:[&_:is(th,td)]:px-1.5" data-order-items>', false);
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk();
        $this->assertContains('online_new', array_column(Alerts::for($this->owner), 'key'));
        // نقطة البيع تسحب الطلبات المفتوحة مع ping (تنبيه بدون إعادة تحميل)
        $this->actingAs($this->owner)->getJson(route('pos.ping', ['register' => $this->register->id]))->assertOk()
            ->assertJsonPath('online.0.number', $order->number)->assertJsonPath('online.0.key', 'w'.$order->id)->assertJsonPath('online.0.status_label', 'جديد');
        $this->actingAs($this->owner)->getJson(route('pos.ping'))->assertOk()->assertJsonMissingPath('online');
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertOk()->assertSee($this->store->url());

        $data = ['name' => 'متجر جديد', 'slug' => 'Bad Slug', 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id, 'pickup' => 1];
        $this->actingAs($this->owner)->post(route('online-stores.store'), $data)->assertSessionHasErrors('slug');
        $this->actingAs($this->owner)->post(route('online-stores.store'), ['slug' => $this->store->slug] + $data)->assertSessionHasErrors('slug');
        $this->actingAs($this->owner)->post(route('online-stores.store'), ['slug' => 'new-shop', 'pickup' => 0] + $data)->assertSessionHasErrors('pickup');
        // كل متجر إلكتروني فرع مستقل (TAS-3866): لا يُنشأ على فرع محل، بل على فرع جديد باسمه
        $this->actingAs($this->owner)->post(route('online-stores.store'), ['slug' => 'new-shop', 'is_active' => 1] + $data)->assertSessionHasErrors('branch_id');
        $this->actingAs($this->owner)->post(route('online-stores.store'), ['slug' => 'new-shop', 'is_active' => 1, 'branch_id' => 'new'] + $data)->assertRedirect(route('online-stores.index'));
        $this->get('/s/new-shop')->assertOk();

        // موظف بدون صلاحية البيع
        $employee = User::where('email', 'employee@lfeen.test')->first();
        $this->actingAs($employee)->get(route('online-orders.index'))->assertForbidden();
        $this->actingAs($employee)->post(route('online-orders.action', [$order, 'accept']))->assertForbidden();
    }

    public function test_delivery_zones_set_fee_minimum_and_eta(): void
    {
        $this->actingAs($this->owner)->post(route('online-stores.zones.store', $this->store), ['name' => 'شمال الرياض', 'cities' => ['الرياض'], 'areas' => 'الملقا، الياسمين', 'fee' => 25, 'min_order' => 100, 'free_over' => 150, 'eta_minutes' => 45, 'is_active' => 1])->assertRedirect();
        $this->post(route('online-stores.zones.store', $this->store), ['name' => 'الحي القريب', 'cities' => ['الرياض'], 'fee' => 0, 'is_active' => 1])->assertRedirect();
        $this->post(route('online-stores.zones.store', $this->store), ['name' => 'الحي القريب', 'cities' => ['الرياض'], 'fee' => 5])->assertSessionHasErrors('name');
        [$north, $near] = [$this->store->zones()->where('name', 'شمال الرياض')->first(), $this->store->zones()->where('name', 'الحي القريب')->first()];
        auth()->logout();

        $this->get(route('store.show', $this->store->slug))->assertOk()->assertSee('مجاني لبعض المناطق');
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('شمال الرياض');
        $item = fn ($q) => [['product_id' => $this->product->id, 'quantity' => $q]];
        // بدون منطقة: الرسوم ما تنحسب والإرسال يطلب المنطقة
        $q = $this->postJson(route('store.quote', $this->store->slug), ['items' => $item(2), 'fulfilment' => 'delivery'])->assertOk();
        $this->assertTrue($q->json('zone_required'));
        $this->assertEquals(0, $q->json('delivery'));
        $this->order(2, ['fulfilment' => 'delivery', 'address' => 'شارع 1'])->assertUnprocessable()->assertJsonValidationErrors('zone_id');
        // المنطقة البعيدة: حدها الأدنى 100 ورسومها 25، ومجانية فوق 150
        $q = $this->postJson(route('store.quote', $this->store->slug), ['items' => $item(2), 'fulfilment' => 'delivery', 'zone_id' => $north->id]);
        $this->assertEquals(25, $q->json('delivery'));
        $this->assertEquals(100, $q->json('min_order'));
        $this->assertEquals(150, $q->json('free_over'));
        $this->order(2, ['fulfilment' => 'delivery', 'address' => 'شارع 1', 'zone_id' => $north->id])->assertUnprocessable()->assertJsonValidationErrors('items');
        $res = $this->order(3, ['fulfilment' => 'delivery', 'address' => 'شارع 1', 'zone_id' => $north->id])->assertCreated();
        $order = OnlineOrder::where('number', $res->json('number'))->first();
        $this->assertSame($north->id, $order->zone_id);
        $this->assertSame('شمال الرياض', $order->zone_name);
        $this->assertSame(45, (int) $order->eta_minutes);
        $this->assertEquals(25, $order->delivery_fee);
        $this->assertEquals(145, $order->total);
        $this->assertEquals(0, $this->postJson(route('store.quote', $this->store->slug), ['items' => $item(4), 'fulfilment' => 'delivery', 'zone_id' => $north->id])->json('delivery'));
        // المنطقة المجانية بحد المتجر (20)، والاستلام ما يحتاج منطقة
        $this->assertEquals(0, $this->postJson(route('store.quote', $this->store->slug), ['items' => $item(1), 'fulfilment' => 'delivery', 'zone_id' => $near->id])->json('delivery'));
        $this->order(1)->assertCreated();
        // منطقة من متجر ثاني أو متوقفة مرفوضة
        $near->update(['is_active' => false]);
        $this->order(1, ['fulfilment' => 'delivery', 'address' => 'شارع 1', 'zone_id' => $near->id])->assertUnprocessable()->assertJsonValidationErrors('zone_id');

        // الفاتورة فيها رسوم المنطقة
        $this->actingAs($this->owner);
        $invoice = app(OnlineOrderService::class)->invoice($order, $this->register, [['method' => 'cash', 'amount' => 145]], $this->owner);
        $this->assertEquals(145, $invoice->total);
        $this->assertStringContainsString('شمال الرياض', $invoice->notes);

        // حذف منطقة عليها طلبات = إيقاف، وبدون طلبات = حذف
        $this->delete(route('online-stores.zones.destroy', [$this->store, $north]))->assertRedirect();
        $this->assertFalse($north->fresh()->is_active);
        $this->delete(route('online-stores.zones.destroy', [$this->store, $near]))->assertRedirect();
        $this->assertNull($near->fresh());
        $this->get(route('shipping.zones', ['store' => $this->store->public_id]))->assertOk()->assertSee('شمال الرياض');
    }

    public function test_delivery_keeps_the_exact_location_from_gps_or_a_pasted_maps_link(): void
    {
        $this->setStock(20); // ثلاثة طلبات بقطعتين، وكل طلب يحجز كميته عند وصوله
        $gps = OnlineOrder::where('number', $this->order(2, ['fulfilment' => 'delivery', 'lat' => 24.7136123, 'lng' => 46.6752987])->json('number'))->first();
        $this->assertEqualsWithDelta(24.7136123, $gps->lat, 1e-6);
        $this->assertSame('الموقع المحدد على الخريطة', $gps->address);
        $this->assertSame('https://www.google.com/maps/search/?api=1&query=24.713612,46.675299', $gps->mapUrl());

        $link = OnlineOrder::where('number', $this->order(2, ['fulfilment' => 'delivery', 'address' => 'حي الملقا https://www.google.com/maps/place/x/@24.8001234,46.6107654,17z'])->json('number'))->first();
        $this->assertEqualsWithDelta(46.6107654, $link->lng, 1e-6);
        $this->assertTrue($link->hasPin());

        $text = OnlineOrder::where('number', $this->order(2, ['fulfilment' => 'delivery', 'address' => 'حي النرجس، شارع 12'])->json('number'))->first();
        $this->assertFalse($text->hasPin());
        $this->assertStringContainsString(rawurlencode('حي النرجس'), $text->mapUrl());

        $pickup = OnlineOrder::where('number', $this->order(2, ['lat' => 24.7, 'lng' => 46.6])->json('number'))->first();
        $this->assertNull($pickup->lat); // الاستلام من الفرع ما يحتاج موقع

        $this->order(2, ['fulfilment' => 'delivery', 'lat' => 95, 'lng' => 46.6])->assertUnprocessable()->assertJsonValidationErrors('lat');
        $this->order(2, ['fulfilment' => 'delivery', 'lat' => 24.7])->assertUnprocessable()->assertJsonValidationErrors('lng');

        $this->actingAs($this->owner)->get(route('online-orders.show', $gps))->assertOk()->assertSee('الموقع الدقيق');
        $this->get(route('store.track', $gps->public_token))->assertOk()->assertSee('موقعك المحدد');
    }
}
