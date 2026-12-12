<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** صفحة طلب العميل (TAS-2783): المنتجات بصورها، وإلغاء بعضها قبل التجهيز مع إعادة حساب الإجمالي والتوصيل */
class StoreOrderEditTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'edit-shop', 'name' => 'متجر التعديل', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'delivery_fee' => 15, 'free_delivery_over' => 120]);
        [$this->a, $this->b] = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $register->location_id)->pluck('product_id'))->orderBy('id')->take(2)->get()->all();
        foreach ([[$this->a, 100], [$this->b, 40]] as [$p, $price]) {
            $p->update(['price' => $price, 'tax_rate_id' => null, 'vat_rate' => null, 'no_discount' => true]);
            DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $p->id], ['quantity' => 50]);
        }
    }

    private function place(array $items, string $fulfilment = 'delivery'): OnlineOrder
    {
        $this->postJson(route('store.order', $this->store->slug), [
            'name' => 'منى', 'phone' => '0553334455', 'fulfilment' => $fulfilment, 'address' => 'الرياض، حي العليا', 'consent' => 1,
            'items' => array_map(fn ($x) => ['product_id' => $x[0]->id, 'quantity' => $x[1]], $items),
        ])->assertCreated();

        return OnlineOrder::with('items')->latest('id')->first();
    }

    private function line(OnlineOrder $o, Product $p): int
    {
        return $o->items->firstWhere('product_id', $p->id)->id;
    }

    public function test_track_page_shows_products_with_images_and_the_cancel_controls(): void
    {
        $o = $this->place([[$this->a, 1], [$this->b, 2]]);
        $this->a->forceFill(['image_path' => null])->save();

        $this->get(route('store.track', $o->public_token))->assertOk()
            ->assertSee('data-track-items', false)->assertSee('data-item="'.$this->line($o, $this->a).'"', false)
            ->assertSee($this->a->label())->assertSee($this->b->sku)
            ->assertSee('data-edit-items aria-expanded', false)->assertSee('name="items['.$this->line($o, $this->b).']"', false)
            // داخل تصميم المتجر: رأسه ومسار التنقل
            ->assertSee('data-cart-link', false)->assertSee('data-track-links', false)->assertSee('data-track-summary', false);
    }

    public function test_single_product_order_only_reduces_its_quantity_and_all_items_become_cancel_order(): void
    {
        // #47: منتج واحد بكمية 3 — الإلغاء الجزئي يقلّل الكمية حتى 2 فقط، وزر الطلب اسمه «إلغاء الطلب»
        $o = $this->place([[$this->b, 3]]);
        $line = $this->line($o, $this->b);
        $this->get(route('store.track', $o->public_token))->assertOk()
            ->assertSee('data-edit-items aria-expanded', false)
            ->assertSee('name="items['.$line.']" class="input !w-auto !py-1" data-cancel-qty data-all="3"', false)
            ->assertSee('<option value="2">2</option>', false)->assertDontSee('<option value="3">', false)->assertDontSee('الكل (3)')
            ->assertSee('data-cancel-order', false)->assertSee('>إلغاء الطلب</button>', false)->assertDontSee('إلغاء الطلب كله')
            ->assertSee('function', false)->assertSee('allPicked', false);

        // طلب بأكثر من منتج: «الكل» متاح لكل سطر، واختيار كل المنتجات يتحول في الصفحة إلى إلغاء الطلب
        $m = $this->place([[$this->a, 1], [$this->b, 2]]);
        $this->get(route('store.track', $m->public_token))->assertSee('الكل (2)')->assertSee('data-cancel-all-hint', false);
    }

    public function test_cancelling_some_items_recalculates_the_total_and_delivery(): void
    {
        // 100 + 2×40 = 180 بتوصيل مجاني (فوق 120)
        $o = $this->place([[$this->a, 1], [$this->b, 2]]);
        $this->assertEquals(180.0, (float) $o->total);
        $this->assertEquals(0.0, (float) $o->delivery_fee);

        // إلغاء قطعة من الثاني: 140 وما زال التوصيل مجانيًا
        $this->post(route('store.cancel-items', $o->public_token), ['items' => [$this->line($o, $this->b) => 1]])->assertSessionHas('status');
        $o->refresh()->load('items');
        $this->assertEquals(140.0, (float) $o->total);
        $this->assertEquals(1.0, (float) $o->items->firstWhere('product_id', $this->b->id)->quantity);
        $this->assertCount(1, $o->removed_items);
        $this->assertEquals(40.0, $o->removed_items[0]['amount']);

        // إلغاء الثاني كله: 100 أقل من حد المجاني فيُضاف التوصيل (115) ولا يزيد على الإجمالي السابق
        $this->post(route('store.cancel-items', $o->public_token), ['items' => [$this->line($o, $this->b) => 1]])->assertSessionHas('status');
        $o->refresh()->load('items');
        $this->assertEquals(100.0, (float) $o->subtotal);
        $this->assertEquals(15.0, (float) $o->delivery_fee);
        $this->assertEquals(115.0, (float) $o->total);
        $this->assertCount(1, $o->items);
        $this->assertCount(2, $o->removed_items);
        $this->get(route('store.track', $o->public_token))->assertSee('منتجات ألغيتها')->assertSee('data-removed', false);
        // والتاجر يراها في صفحة الطلب
        $this->actingAs($this->owner)->get(route('online-orders.show', $o))->assertOk()->assertSee('ألغى العميل قبل التجهيز')->assertSee('data-removed-items', false);
    }

    public function test_cancel_rules(): void
    {
        $o = $this->place([[$this->a, 1], [$this->b, 1]], 'pickup');

        // لا شيء مختار، أو كل المنتجات
        $this->post(route('store.cancel-items', $o->public_token), ['items' => [$this->line($o, $this->a) => 0]])->assertSessionHas('error', 'اختر منتجًا واحدًا على الأقل لإلغائه.');
        $this->post(route('store.cancel-items', $o->public_token), ['items' => [$this->line($o, $this->a) => 1, $this->line($o, $this->b) => 1]])->assertSessionHas('error', 'لإلغاء كل المنتجات ألغِ الطلب كله.');

        // الحد الأدنى للطلب
        $this->store->update(['min_order' => 120]);
        $this->post(route('store.cancel-items', $o->public_token), ['items' => [$this->line($o, $this->a) => 1]])->assertSessionHas('error', fn ($m) => str_contains($m, 'الحد الأدنى'));
        $this->store->update(['min_order' => 0]);

        // سطر من طلب آخر لا يُلمس
        $other = $this->place([[$this->a, 1], [$this->b, 1]], 'pickup');
        $this->post(route('store.cancel-items', $o->public_token), ['items' => [$this->line($other, $this->a) => 1]])->assertSessionHas('error');
        $this->assertCount(2, $other->refresh()->items);

        // بعد بدء التجهيز لا يُعدّل من صفحة العميل
        $this->actingAs($this->owner)->post(route('online-orders.action', [$o, 'accept']))->assertSessionHasNoErrors();
        auth()->logout();
        $this->post(route('store.cancel-items', $o->public_token), ['items' => [$this->line($o, $this->a) => 1]])->assertSessionHas('error', 'بدأ الفرع تجهيز طلبك — للتعديل تواصل مع الفرع.');
        $this->assertEquals(140.0, (float) $o->refresh()->total);
        $this->get(route('store.track', $o->public_token))->assertDontSee('data-edit-items aria-expanded', false);
    }

    public function test_account_orders_page_has_the_side_menu_status_tabs_and_order_cards(): void
    {
        $o = $this->place([[$this->a, 1], [$this->b, 2]], 'pickup');
        $this->place([[$this->a, 1]], 'pickup');
        $code = $this->postJson(route('store.login.code', $this->store->slug), ['phone' => '0553334455'])->json('debug_code');
        $this->postJson(route('store.login.verify', $this->store->slug), ['phone' => '0553334455', 'code' => $code])->assertJsonPath('ok', true);
        $this->post(route('store.cancel', $o->public_token))->assertSessionHas('status');

        $this->get(route('store.orders', $this->store->slug))->assertOk()
            ->assertSee('data-account-nav', false)->assertSee('data-nav="pending"', false)->assertSee('data-nav="favorites"', false)->assertSee('تسجيل الخروج')
            ->assertSee('data-order-tab="all"', false)->assertSee('data-order="'.$o->number.'"', false)
            ->assertSeeInOrder(['الملغاة', '1']);
        // تبويب الملغاة فيه الطلب الملغي فقط، وتبويب بانتظار الدفع فارغ
        $this->get(route('store.orders', [$this->store->slug, 'status' => 'cancelled']))->assertSee('data-order="'.$o->number.'"', false)->assertViewHas('orders', fn ($p) => $p->total() === 1);
        $this->get(route('store.orders', [$this->store->slug, 'status' => 'pending']))->assertSee('لا توجد طلبات في هذا التبويب')->assertSee('aria-current="page"', false);
        // المفضلة داخل الحساب للعميل المسجّل
        $this->get(route('store.favorites', $this->store->slug))->assertOk()->assertSee('data-account-nav', false);
    }

    public function test_store_policy_decides_what_the_customer_may_change_and_notes_reach_the_merchant(): void
    {
        $o = $this->place([[$this->a, 1], [$this->b, 1]], 'pickup');
        $track = route('store.track', $o->public_token);

        // السياسة الافتراضية: الإلغاء الجزئي والكلي والملاحظة كلها متاحة
        $this->get($track)->assertSee('data-edit-items aria-expanded', false)->assertSee('>إلغاء الطلب</button>', false)->assertSee('data-note-form', false);

        // الملاحظة تصل التاجر بوقتها
        $this->post(route('store.note', $o->public_token), ['note' => 'اتصل قبل الوصول'])->assertSessionHas('status', 'أرسلنا ملاحظتك إلى المتجر.');
        $this->assertSame('اتصل قبل الوصول', $o->refresh()->customer_notes[0]['text']);
        $this->get($track)->assertSee('اتصل قبل الوصول')->assertSee('data-customer-note', false);
        $this->actingAs($this->owner)->get(route('online-orders.show', $o))->assertSee('ملاحظات العميل')->assertSee('اتصل قبل الوصول');
        auth()->logout();

        // المتجر يمنع الثلاثة: تختفي من الصفحة ويرفضها الخادم
        $this->store->update(['customer_cancel_items' => false, 'customer_cancel_order' => false, 'customer_notes' => false]);
        $this->get($track)->assertDontSee('data-edit-items aria-expanded', false)->assertDontSee('>إلغاء الطلب</button>', false)->assertDontSee('data-note-form', false)
            ->assertSee('اتصل قبل الوصول'); // ما أُرسل يبقى ظاهرًا
        $this->post(route('store.cancel-items', $o->public_token), ['items' => [$this->line($o, $this->a) => 1]])->assertSessionHas('error', fn ($m) => str_contains($m, 'سياسة المتجر'));
        $this->post(route('store.cancel', $o->public_token))->assertSessionHas('error', fn ($m) => str_contains($m, 'سياسة المتجر'));
        $this->post(route('store.note', $o->public_token), ['note' => 'ملاحظة ثانية'])->assertSessionHas('error');
        $this->assertSame('new', $o->refresh()->status);
        $this->assertCount(2, $o->items);
        $this->assertCount(1, $o->customer_notes);

        // إعدادات المتجر تحفظ السياسة
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $this->store->only(['name', 'slug', 'branch_id', 'location_id']) + ['pickup' => 1, 'customer_cancel_items' => 1, 'customer_cancel_order' => 0, 'customer_notes' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($this->store->refresh()->customer_cancel_items);
        $this->assertFalse($this->store->customer_cancel_order);
        $this->assertTrue($this->store->customer_notes);
    }
}
