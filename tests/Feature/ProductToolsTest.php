<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\ProductLog;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\TableRequests;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** TAS-3752: صفحة المنتجات — التكرار، وقنوات العرض، وتتبع المنتج، والتعديل الجماعي، والصلاحيات */
class ProductToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $est;

    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->est = $this->owner->establishment_id;
        $this->cat = Category::create(['establishment_id' => $this->est, 'name' => 'مشروبات']);
    }

    private function product(string $sku, array $attrs = []): Product
    {
        return Product::create($attrs + ['establishment_id' => $this->est, 'sku' => $sku, 'name' => 'قهوة '.$sku, 'price' => 20, 'cost' => 8,
            'category_id' => $this->cat->id, 'type' => 'stock', 'unit' => 'pcs', 'is_active' => true, 'is_sellable' => true]);
    }

    public function test_duplicate_copies_everything_but_identity_stock_and_barcodes(): void
    {
        Storage::fake('local');
        $p = $this->product('DUP-1', ['name_en' => 'Coffee', 'rating_avg' => 4.5, 'rating_count' => 3, 'hidden_channels' => ['menu']]);
        $img = 'product-images/'.$this->est.'/'.$p->id.'-abcdefghij.webp';
        Storage::disk('local')->put($img, 'img');
        $p->forceFill(['image_path' => $img, 'gallery' => [$img]])->saveQuietly();
        $unit = $p->units()->create(['establishment_id' => $this->est, 'name' => 'كرتون', 'factor' => 12, 'price' => 200, 'barcode' => '6281000000011']);
        $p->barcodes()->create(['establishment_id' => $this->est, 'barcode' => '6281000000028', 'quantity' => 1]);
        $extra = Category::create(['establishment_id' => $this->est, 'name' => 'هدايا']);
        $p->extraCategories()->sync([$extra->id]);
        $location = CashRegister::firstOrFail()->location_id;
        DB::table('stock_levels')->insert(['product_id' => $p->id, 'location_id' => $location, 'quantity' => 15, 'reorder_level' => 0]);

        $this->actingAs($this->owner)->post(route('products.duplicate', $p))->assertRedirect()->assertSessionHas('status');

        $copy = Product::where('establishment_id', $this->est)->where('name', 'قهوة DUP-1 (نسخة)')->firstOrFail();
        $this->assertNotSame($p->sku, $copy->sku);
        $this->assertNotSame($p->public_id, $copy->public_id);
        $this->assertSame('Coffee (Copy)', $copy->name_en);
        $this->assertFalse($copy->is_active); // موقوفة حتى يراجعها التاجر
        $this->assertSame(20.0, (float) $copy->price);
        $this->assertSame(['menu'], $copy->hidden_channels);
        $this->assertSame(0, (int) $copy->rating_count);
        $this->assertSame([$extra->id], $copy->extraCategories()->pluck('categories.id')->all());
        // الوحدة بلا باركود، ولا باركود ولا مخزون
        $cu = $copy->units()->first();
        $this->assertSame('كرتون', $cu->name);
        $this->assertNull($cu->barcode);
        $this->assertNotSame($unit->id, $cu->id);
        $this->assertSame(0, $copy->barcodes()->count());
        $this->assertSame(0, DB::table('stock_levels')->where('product_id', $copy->id)->count());
        // الصورة ملف جديد برقم النسخة
        $this->assertNotSame($img, $copy->image_path);
        $this->assertStringContainsString('/'.$copy->id.'-', $copy->image_path);
        Storage::disk('local')->assertExists($copy->image_path);
        Storage::disk('local')->assertExists($copy->gallery[0]);
        // سجل النسخة يذكر أصلها
        $this->assertSame('duplicated', ProductLog::where('product_id', $copy->id)->value('action'));
        $this->assertStringContainsString('DUP-1', (string) ProductLog::where('product_id', $copy->id)->value('note'));
    }

    public function test_duplicate_copies_variants_with_new_skus(): void
    {
        $parent = $this->product('VAR-P', ['has_variants' => true, 'variant_options' => [['name' => 'الحجم', 'values' => ['صغير', 'كبير']]]]);
        $this->product('VAR-S', ['parent_id' => $parent->id, 'name' => 'قهوة VAR-P صغير', 'price' => 15]);
        $this->product('VAR-L', ['parent_id' => $parent->id, 'name' => 'قهوة VAR-P كبير', 'price' => 25]);

        $this->actingAs($this->owner)->post(route('products.duplicate', $parent))->assertRedirect();

        $copy = Product::withTemplates()->where('establishment_id', $this->est)->where('name', 'قهوة VAR-P (نسخة)')->firstOrFail();
        $this->assertTrue((bool) $copy->has_variants);
        $kids = Product::where('parent_id', $copy->id)->orderBy('price')->get();
        $this->assertSame(['قهوة VAR-P (نسخة) صغير', 'قهوة VAR-P (نسخة) كبير'], $kids->pluck('name')->all());
        $this->assertCount(2, $kids->pluck('sku')->diff(['VAR-S', 'VAR-L']));
        // المتغير لا يُكرَّر وحده
        $this->post(route('products.duplicate', Product::where('sku', 'VAR-S')->first()))->assertNotFound();
    }

    public function test_channels_hide_the_product_from_store_menu_and_pos(): void
    {
        $p = $this->product('CH-1');
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['establishment_id' => $this->est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'channels-shop', 'name' => 'متجر القنوات', 'is_active' => true, 'pickup' => true]);
        $inStore = fn () => OnlineOrderService::catalogQuery($store)->whereKey($p->id)->exists();
        $inMenu = fn () => collect(app(TableRequests::class)->menu($register->branch->fresh()))->pluck('items')->flatten(1)->contains('id', $p->id);
        $inPos = fn () => collect($this->get(route('pos', ['register' => $register->id]))->assertOk()->viewData('products'))->contains('id', $p->id);
        $this->actingAs($this->owner);
        $this->assertTrue($inStore());
        $this->assertTrue($inMenu());
        $this->assertTrue($inPos());

        // نقطة البيع فقط
        $this->put(route('products.channels', $p), ['channels' => ['pos']])->assertRedirect()->assertSessionHas('status');
        $this->assertSame(['store', 'menu'], $p->fresh()->hidden_channels);
        $this->assertFalse($inStore());
        $this->assertFalse($inMenu());
        $this->assertTrue($inPos());

        // كل القنوات = null (لا قيد)، وبلا أي قناة يختفي من نقطة البيع وAPI التطبيق
        $this->put(route('products.channels', $p), ['channels' => ['pos', 'store', 'menu']])->assertRedirect();
        $this->assertNull($p->fresh()->hidden_channels);
        $this->put(route('products.channels', $p), [])->assertRedirect();
        $this->assertFalse($inPos());
        Sanctum::actingAs($this->owner);
        $this->assertFalse(collect($this->getJson('/api/v1/products?register_id='.$register->id)->assertOk()->json('data'))->contains('id', $p->id));

        // قناة مجهولة تُرفض، والسجل يحفظ التغيير
        $this->actingAs($this->owner)->put(route('products.channels', $p), ['channels' => ['tiktok']])->assertSessionHasErrors('channels.0');
        $this->assertTrue(ProductLog::where('product_id', $p->id)->where('action', 'updated')->get()->contains(fn ($l) => isset($l->changes['hidden_channels'])));
    }

    public function test_product_window_sets_channels_and_keeps_hidden_ones_it_does_not_offer(): void
    {
        $p = $this->product('CH-W', ['hidden_channels' => ['menu']]);
        $offered = array_keys(\App\Http\Controllers\ProductToolsController::availableChannels($this->owner->establishment));
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('data-product-channels', false)->assertSee('name="channels_form"', false);
        $form = fn (array $extra) => $extra + ['name' => $p->name, 'sku' => $p->sku, 'type' => 'stock', 'unit' => 'pcs', 'price' => 20, 'cost' => 8, 'is_active' => 1, 'channels_form' => 1];

        // نافذة الصنف (TAS-3771): إلغاء المتجر وحده يبقيه في نقطة البيع
        $this->put(route('products.update', $p), $form(['channels' => array_values(array_diff($offered, ['store']))]))->assertSessionHasNoErrors();
        $hidden = $p->fresh()->hidden_channels;
        $this->assertContains('store', $hidden);
        $this->assertNotContains('pos', $hidden);
        // قناة لا تعرضها النافذة (منيو بلا إضافة المطعم) تبقى مخفية كما كانت
        if (! in_array('menu', $offered, true)) {
            $this->assertContains('menu', $hidden);
        }
        $this->assertSame(array_values(array_diff(array_keys(Product::CHANNELS), $hidden)), $p->fresh()->formValues()['channels']);

        // بلا channels_form (الإضافة السريعة والنوافذ القديمة) لا تتغير القنوات
        $this->put(route('products.update', $p), array_diff_key($form([]), ['channels_form' => 1]))->assertSessionHasNoErrors();
        $this->assertSame($hidden, $p->fresh()->hidden_channels);
        $this->put(route('products.update', $p), $form(['channels' => ['tiktok']]))->assertSessionHasErrors('channels.0');
    }

    public function test_bulk_actions_update_only_own_selected_products(): void
    {
        $a = $this->product('BK-1');
        $b = $this->product('BK-2', ['price' => 50]);
        $other = $this->product('BK-3');
        $foreignEst = \App\Models\Establishment::where('id', '!=', $this->est)->value('id');
        $this->actingAs($this->owner);
        $ids = [$a->public_id, $b->public_id];

        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'deactivate'])->assertRedirect()->assertSessionHas('status');
        $this->assertFalse($a->fresh()->is_active);
        $this->assertFalse($b->fresh()->is_active);
        $this->assertTrue($other->fresh()->is_active);
        $this->assertSame('bulk', ProductLog::where('product_id', $a->id)->latest('id')->value('action'));

        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'price', 'price_mode' => 'percent', 'price_value' => 10])->assertRedirect();
        $this->assertSame([22.0, 55.0], [(float) $a->fresh()->price, (float) $b->fresh()->price]);
        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'price', 'price_mode' => 'amount', 'price_value' => -30])->assertRedirect();
        $this->assertSame([0.0, 25.0], [(float) $a->fresh()->price, (float) $b->fresh()->price]); // لا سعر سالب

        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'channels', 'channels' => ['pos']])->assertRedirect();
        $this->assertSame(['store', 'menu'], $b->fresh()->hidden_channels);

        $new = Category::create(['establishment_id' => $this->est, 'name' => 'عروض']);
        $this->post(route('products.bulk'), ['ids' => [$a->public_id], 'action' => 'category', 'category_id' => $new->id, 'category_mode' => 'add'])->assertRedirect();
        $this->assertSame($this->cat->id, $a->fresh()->category_id);
        $this->assertSame([$new->id], $a->extraCategories()->pluck('categories.id')->all());
        $this->post(route('products.bulk'), ['ids' => [$b->public_id], 'action' => 'category', 'category_id' => $new->id])->assertRedirect();
        $this->assertSame($new->id, $b->fresh()->category_id);

        // تصنيف منشأة أخرى، وصنف منشأة أخرى، وبلا تحديد
        if ($foreignEst) {
            $fc = Category::create(['establishment_id' => $foreignEst, 'name' => 'غريب']);
            $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'category', 'category_id' => $fc->id])->assertSessionHasErrors('category_id');
            $fp = Product::create(['establishment_id' => $foreignEst, 'sku' => 'FX-1', 'name' => 'غريب', 'price' => 5, 'type' => 'service', 'is_active' => true]);
            $this->post(route('products.bulk'), ['ids' => [$fp->public_id], 'action' => 'deactivate'])->assertNotFound();
            $this->assertTrue($fp->fresh()->is_active);
        }
        $this->post(route('products.bulk'), ['action' => 'activate'])->assertSessionHasErrors('ids');
    }

    public function test_bulk_preorder_turns_on_with_date_and_deposit_then_off(): void
    {
        $a = $this->product('PO-1');
        $b = $this->product('PO-2', ['preorder_limit' => 5]);
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee("openBulk('preorder')", false)->assertSee('id="bulkPreEta"', false);
        $ids = [$a->public_id, $b->public_id];

        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'preorder', 'preorder' => 1, 'preorder_pay' => 'deposit'])->assertSessionHasErrors('preorder_deposit');
        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'preorder', 'preorder' => 1, 'preorder_eta' => '2027-01-15', 'preorder_pay' => 'deposit', 'preorder_deposit' => 30])->assertSessionHas('status');
        foreach ([$a, $b] as $p) {
            $p->refresh();
            $this->assertTrue($p->preorder);
            $this->assertSame('2027-01-15', $p->preorder_eta->toDateString());
            $this->assertSame(['deposit', 30], [$p->preorder_pay, $p->preorder_deposit]);
        }
        $this->assertSame(5.0, (float) $b->preorder_limit); // الحد الأقصى لكل صنف لا يتغير

        $this->post(route('products.bulk'), ['ids' => [$a->public_id], 'action' => 'preorder', 'preorder' => 0])->assertSessionHas('status');
        $this->assertFalse($a->fresh()->preorder);
        $this->assertTrue($b->fresh()->preorder);
    }

    public function test_track_page_shows_sales_stock_reviews_and_history(): void
    {
        $p = $this->product('TR-1');
        $this->actingAs($this->owner)->put(route('products.channels', $p), ['channels' => ['pos']]);
        $p->update(['price' => 24]);

        $res = $this->get(route('products.track', $p))->assertOk()
            ->assertSee('تتبع المنتج')->assertSee('قنوات العرض')->assertSee('سجل التعديلات')->assertSee('حركة المخزون')->assertSee('الطلبات الإلكترونية');
        $res->assertSeeInOrder(['السعر', '20', '24']);
        $this->assertSame(0.0, $res->viewData('stats')['qty']);

        // صفحة الأصناف: قائمة «المزيد» وعمود التحديد وتنبيه غير المصنفة
        $this->product('NC-1', ['category_id' => null]);
        $this->get(route('products'))->assertOk()->assertSee(route('products.track', $p))->assertSee(route('products.duplicate', $p))
            ->assertSee('data-pick', false)->assertSee('data-uncategorized', false);
        $this->get(route('products', ['category' => 'none']))->assertOk()->assertSee('NC-1')->assertDontSee('#TR-1');
    }

    public function test_tools_need_stock_permission(): void
    {
        $p = $this->product('PERM-1');
        $cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        $this->assertFalse($cashier->can('stock'));
        $this->actingAs($cashier);
        $this->post(route('products.duplicate', $p))->assertForbidden();
        $this->put(route('products.channels', $p), ['channels' => []])->assertForbidden();
        $this->post(route('products.bulk'), ['ids' => [$p->public_id], 'action' => 'deactivate'])->assertForbidden();
        $this->get(route('products.track', $p))->assertNotFound();
        $this->assertTrue($p->fresh()->is_active);
        $this->assertNull($p->fresh()->hidden_channels);
    }
    public function test_bulk_stock_sets_adds_and_zeroes_with_an_adjustment_per_item(): void
    {
        // TAS-3771: تعديل المخزون جماعيًا في موقع واحد، بحركة تسوية لكل صنف كالجرد الفردي
        $loc = CashRegister::whereHas('openSession')->firstOrFail()->location_id;
        [$a, $b] = [$this->product('ST-A'), $this->product('ST-B')];
        $svc = $this->product('ST-S', ['type' => 'service']);
        DB::table('stock_levels')->insert(['product_id' => $a->id, 'location_id' => $loc, 'quantity' => 7]);
        $ids = [$a->public_id, $b->public_id, $svc->public_id];
        $qty = fn (Product $p) => (float) DB::table('stock_levels')->where(['product_id' => $p->id, 'location_id' => $loc])->value('quantity');
        $this->actingAs($this->owner);

        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'stock', 'stock_location_id' => $loc, 'stock_mode' => 'set', 'stock_value' => 12])->assertRedirect()->assertSessionHas('status', 'عُدّل 2 صنف.');
        $this->assertSame([12.0, 12.0], [$qty($a), $qty($b)]);
        $this->assertSame(0, DB::table('stock_levels')->where('product_id', $svc->id)->count());
        $this->assertSame(2, DB::table('stock_movements')->whereIn('product_id', [$a->id, $b->id])->where('reason', 'adjustment')->count());

        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'stock', 'stock_location_id' => $loc, 'stock_mode' => 'add', 'stock_value' => -20])->assertRedirect();
        $this->assertSame([0.0, 0.0], [$qty($a), $qty($b)]);
        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'stock', 'stock_location_id' => $loc, 'stock_mode' => 'add', 'stock_value' => 3])->assertRedirect();
        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'stock', 'stock_location_id' => $loc, 'stock_mode' => 'zero'])->assertRedirect()->assertSessionHas('status', 'عُدّل 2 صنف.');
        $this->assertSame([0.0, 0.0], [$qty($a), $qty($b)]);

        // التحقق: الموقع من فروع المستخدم، والرصيد لا يكون سالبًا، والكمية مطلوبة إلا للتصفير
        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'stock', 'stock_location_id' => 999999, 'stock_mode' => 'set', 'stock_value' => 1])->assertSessionHasErrors('stock_location_id');
        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'stock', 'stock_location_id' => $loc, 'stock_mode' => 'set', 'stock_value' => -1])->assertSessionHasErrors('stock_value');
        $this->post(route('products.bulk'), ['ids' => $ids, 'action' => 'stock', 'stock_location_id' => $loc, 'stock_mode' => 'add'])->assertSessionHasErrors('stock_value');
        $this->get(route('products'))->assertOk()->assertSee('<option value="stock">', false)->assertSee('name="stock_mode"', false);
    }
}
