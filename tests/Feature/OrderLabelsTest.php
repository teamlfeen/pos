<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\KitchenStation;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\User;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ملصقات الطلب (TAS-3948): ملصق لكل كوب وعلبة بترقيم «1 من 4» على مستوى الطلب، واسم العميل، وباركود الطلب */
class OrderLabelsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    /** @var array<string, Product> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مقهى الملصقات', 'owner_name' => 'سالم', 'email' => 'lb@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'lb@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $est = $this->owner->establishment_id;
        $drinks = Category::create(['establishment_id' => $est, 'name' => 'المشروبات الساخنة']);
        $food = Category::create(['establishment_id' => $est, 'name' => 'المخبوزات']);
        $water = Category::create(['establishment_id' => $est, 'name' => 'المعلبات', 'skip_kitchen' => true]);
        foreach ([['L1', 'لاتيه', $drinks], ['C1', 'كرواسون', $food], ['W1', 'مياه', $water]] as [$sku, $name, $cat]) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'service', 'unit' => 'حبة', 'price' => 10, 'is_active' => 1])->assertSessionHasNoErrors();
            $this->p[$sku] = Product::where(['establishment_id' => $est, 'sku' => $sku])->firstOrFail();
            $this->p[$sku]->update(['category_id' => $cat->id]);
        }
    }

    private function enable(array $extra = []): void
    {
        $this->actingAs($this->owner)->put(route('restaurant.stations.labels'), ['on' => 1, 'size' => '58x40', 'seal' => 1, 'logo' => 1] + $extra)->assertSessionHasNoErrors();
    }

    private function send(array $lines, ?RestaurantOrder $order = null): \Illuminate\Testing\TestResponse
    {
        $body = ['cash_register_id' => $this->register->id, 'service' => 'pickup', 'total' => 0,
            'delivery' => ['name' => 'سارة', 'phone' => '0501234567'],
            'items' => array_map(fn ($sku, $q) => ['product_id' => $this->p[$sku]->id, 'quantity' => $q], array_keys($lines), $lines)];

        return $order
            ? $this->actingAs($this->owner)->putJson(route('restaurant.orders.update', $order), $body + ['revision' => $order->revision])
            : $this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), $body);
    }

    private function order(): RestaurantOrder
    {
        return RestaurantOrder::where('branch_id', $this->register->branch_id)->latest('id')->firstOrFail();
    }

    public function test_three_cups_and_one_box_print_four_numbered_labels_with_name_and_barcode(): void
    {
        $this->enable();
        $r = $this->send(['L1' => 3, 'C1' => 1, 'W1' => 2])->assertCreated();
        $order = $this->order();
        $this->assertSame(route('order-labels.order', $order), $r->json('labels_url'));

        $page = $this->actingAs($this->owner)->get(route('order-labels.order', $order))->assertOk();
        $html = $page->getContent();
        // المياه في تصنيف جاهز: بلا ملصق، فالأكواب الثلاثة والعلبة 4 ملصقات، وملصق إغلاق الكيس للاستلام
        $this->assertSame(4, substr_count($html, 'data-pack='));
        $this->assertSame(3, substr_count($html, 'data-pack="cup"'));
        $this->assertSame(1, substr_count($html, 'data-pack="box"'));
        foreach (range(1, 4) as $n) {
            $page->assertSee($n.' من 4');
        }
        $page->assertSee('سارة')->assertSee('لاتيه')->assertSee('كرواسون')->assertDontSee('مياه')->assertSee('data-label="seal"', false)->assertSee('4 قطع');
        $this->assertSame(5, substr_count($html, '<svg xmlns="http://www.w3.org/2000/svg" viewBox'), 'باركود على كل ملصق وعلى ختم الإغلاق');
        $page->assertSee('size: 58mm 40mm', false);
        $this->actingAs($this->owner)->get(route('order-labels.order', [$order, 'size' => '50x30']))->assertOk()->assertSee('size: 50mm 30mm', false);
    }

    public function test_packaging_per_category_and_settings_are_saved(): void
    {
        $food = $this->p['C1']->category_id;
        $this->enable(['packaging' => [$food => 'none', $this->p['W1']->category_id => 'bag']]);
        $s = $this->owner->establishment->fresh()->settings['order_labels'];
        $this->assertTrue($s['on']);
        $this->assertSame('none', Category::find($food)->packaging);

        $this->send(['L1' => 1, 'C1' => 2, 'W1' => 1])->assertCreated();
        $html = $this->actingAs($this->owner)->get(route('order-labels.order', $this->order()))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-pack="cup"'));
        $this->assertSame(1, substr_count($html, 'data-pack="bag"'));
        $this->assertSame(0, substr_count($html, 'data-pack="box"'));
        $this->assertStringContainsString('2 من 2', $html);
    }

    public function test_a_later_addition_prints_only_its_own_labels_with_the_last_numbers(): void
    {
        $this->enable();
        $this->send(['L1' => 2])->assertCreated();
        $order = $this->order();
        $this->send(['L1' => 3, 'C1' => 1], $order)->assertOk();
        $ticket = KitchenTicket::where('restaurant_order_id', $order->id)->where('seq', 2)->firstOrFail();

        $page = $this->actingAs($this->owner)->get(route('order-labels.ticket', $ticket))->assertOk();
        $this->assertSame(2, substr_count($page->getContent(), 'data-pack='));
        $page->assertSee('3 من 4')->assertSee('4 من 4')->assertDontSee('1 من 4')->assertDontSee('data-label="seal"', false);
    }

    public function test_a_kitchen_station_prints_only_its_items_keeping_order_numbers(): void
    {
        $this->enable();
        $this->actingAs($this->owner)->post(route('restaurant.stations.store'), ['name' => 'البار', 'receive' => 'screen', 'categories' => [$this->p['L1']->category_id]])->assertSessionHasNoErrors();
        $bar = KitchenStation::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
        $this->send(['C1' => 1, 'L1' => 2])->assertCreated();

        $page = $this->actingAs($this->owner)->get(route('order-labels.order', [$this->order(), 'station' => $bar->id]))->assertOk();
        $this->assertSame(2, substr_count($page->getContent(), 'data-pack="cup"'));
        $page->assertSee('2 من 3')->assertSee('3 من 3')->assertDontSee('كرواسون');

        // شاشة القسم تعرف رابط ملصقات تذكرتها ورمز الطلب للمسح
        $feed = $this->actingAs($this->owner)->getJson(route('kitchen.feed', ['station' => $bar->id]))->assertOk();
        $t = collect($feed->json('tickets'))->firstWhere('kitchen_station_id', $bar->id);
        $this->assertSame('O'.$this->order()->id, $t['code']);
        $this->assertStringContainsString('/labels', $t['labels_url']);
    }

    public function test_scanning_the_label_barcode_marks_the_order_ready_then_served(): void
    {
        $this->enable();
        $this->send(['L1' => 1])->assertCreated();
        $order = $this->order();
        $this->actingAs($this->owner)->postJson(route('kitchen.scan'), ['code' => 'O'.$order->id])->assertOk()->assertJsonPath('status', 'ready');
        $this->assertSame('ready', KitchenTicket::where('restaurant_order_id', $order->id)->first()->status);
        $this->actingAs($this->owner)->postJson(route('kitchen.scan'), ['code' => 'O'.$order->id])->assertOk()->assertJsonPath('status', 'served');
        $this->actingAs($this->owner)->postJson(route('kitchen.scan'), ['code' => 'O999999'])->assertNotFound();
    }

    public function test_labels_are_off_by_default_and_hidden_from_other_stores(): void
    {
        $r = $this->send(['L1' => 1])->assertCreated();
        $this->assertNull($r->json('labels_url'));
        $order = $this->order();
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->signupStore([
            'store_name' => 'متجر آخر', 'owner_name' => 'خالد', 'email' => 'other@food.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->actingAs(User::where('email', 'other@food.test')->first())->get(route('order-labels.order', $order))->assertNotFound();
    }

    public function test_a_direct_takeaway_sale_prints_its_labels_from_the_pos_once(): void
    {
        $this->enable(['pos_auto' => 1]);
        $items = [['product_id' => $this->p['L1']->id, 'quantity' => 2], ['product_id' => $this->p['C1']->id, 'quantity' => 1]];
        $r = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 100]],
            'restaurant' => ['service' => 'takeaway', 'items' => $items],
        ])->assertCreated();
        $invoice = \App\Models\Invoice::where('number', $r->json('number'))->firstOrFail();
        $this->assertSame(route('order-labels.invoice', $invoice), $r->json('labels_url'));
        $this->assertStringContainsString('autoprint=1', (string) $r->json('labels_auto'));

        $page = $this->actingAs($this->owner)->get($r->json('labels_url'))->assertOk();
        $page->assertSee('1 من 3')->assertSee('3 من 3')->assertSee('#'.$this->order()->number)->assertSee('سفري');

        // دفع طلب أُرسل للمطبخ من قبل لا يطبع ملصقاته مرة ثانية (طُبعت مع إرساله)
        $sent = $this->send(['L1' => 1])->assertCreated();
        $this->assertNotNull($sent->json('labels_auto'));
        $order = $this->order();
        $paid = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->p['L1']->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 100]],
            'restaurant' => ['order_id' => $order->id, 'revision' => $order->revision, 'service' => 'pickup', 'delivery' => ['name' => 'سارة', 'phone' => '0501234567'], 'items' => [['product_id' => $this->p['L1']->id, 'quantity' => 1]]],
        ])->assertCreated();
        $this->assertNotNull($paid->json('labels_url'));
        $this->assertNull($paid->json('labels_auto'));
    }

    public function test_settings_preview_shows_the_sample_order(): void
    {
        $this->actingAs($this->owner)->get(route('restaurant.stations.index'))->assertOk()->assertSee('ملصقات الطلب');
        $this->actingAs($this->owner)->get(route('restaurant.stations.labels.preview'))->assertOk()->assertSee('1 من 4')->assertSee('4 من 4');
    }
}
