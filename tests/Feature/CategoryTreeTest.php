<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Services\CategoryTree;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** TAS-2798: صورة لكل تصنيف، وتصنيف أب، وتداخل بلا حد بجدول إغلاق، والفلترة بالتصنيف تشمل فروعه */
class CategoryTreeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment_id;
    }

    /** سلسلة من n تصنيفات، كل واحد تحت السابق */
    private function chain(int $n, string $prefix = 'مستوى'): array
    {
        $out = [];
        $parent = null;
        for ($i = 1; $i <= $n; $i++) {
            $parent = Category::create(['establishment_id' => $this->est, 'name' => "$prefix $i", 'parent_id' => $parent?->id]);
            $out[] = $parent;
        }

        return $out;
    }

    private function product(string $sku, ?Category $category): Product
    {
        return Product::create(['establishment_id' => $this->est, 'sku' => $sku, 'name' => 'صنف '.$sku, 'price' => 10, 'category_id' => $category?->id, 'type' => 'service', 'is_active' => true]);
    }

    public function test_existing_categories_are_backfilled_and_every_category_links_to_itself(): void
    {
        $count = Category::count();
        $this->assertGreaterThan(0, $count);
        $this->assertSame($count, DB::table('category_closure')->where('depth', 0)->count());
        $this->assertSame(0, DB::table('category_closure')->whereColumn('ancestor_id', 'descendant_id')->where('depth', '>', 0)->count());
    }

    public function test_deep_tree_keeps_depth_and_subtree_in_one_query(): void
    {
        $levels = $this->chain(12);
        $this->assertSame(11, $levels[11]->fresh()->depth);
        $this->assertSame(array_reverse(array_map(fn ($c) => $c->id, $levels)), CategoryTree::ancestorIds($levels[11]->id));
        $this->assertCount(12, DB::table('category_closure')->where('ancestor_id', $levels[0]->id)->get());
        $this->assertSame(range(1, 12), CategoryTree::breadcrumb($levels[11])->pluck('name')->map(fn ($n) => (int) substr($n, -2))->all());

        $leaf = $this->product('DEEP-1', $levels[11]);
        $mid = $this->product('MID-1', $levels[5]);
        // استعلام الفروع واحد مهما كان العمق: تصنيف قريب وتصنيف أعمق بست مستويات يكلّفان العدد نفسه
        $count = function (Category $c) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $ids = Product::whereIn('category_id', Category::subtree($c->id))->pluck('id')->all();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return [$ids, $n];
        };
        [$top, $nTop] = $count($levels[0]);
        [$deep, $nDeep] = $count($levels[6]);
        $this->assertEqualsCanonicalizing([$leaf->id, $mid->id], $top);
        $this->assertSame([$leaf->id], $deep);
        $this->assertSame(1, $nTop);
        $this->assertSame($nTop, $nDeep);
    }

    public function test_moving_a_branch_rewrites_paths_and_depths_in_a_transaction(): void
    {
        [$food, $dairy, $cheese] = $this->chain(3, 'أغذية');
        $drinks = Category::create(['establishment_id' => $this->est, 'name' => 'مشروبات']);
        $p = $this->product('CHEESE-1', $cheese);

        $this->actingAs($this->owner)->put(route('categories.update', $dairy), ['name' => $dairy->name, 'parent_id' => $drinks->id])->assertSessionHasNoErrors();
        $this->assertSame([$cheese->id, $dairy->id, $drinks->id], CategoryTree::ancestorIds($cheese->id));
        $this->assertSame([1, 2], [$dairy->fresh()->depth, $cheese->fresh()->depth]);
        $this->assertFalse(Category::subtree($food->id)->where('descendant_id', $cheese->id)->exists());
        $this->assertSame([$p->id], Product::whereIn('category_id', Category::subtree($drinks->id))->pluck('id')->all());

        // إلى الجذر
        $this->put(route('categories.update', $dairy), ['name' => $dairy->name, 'parent_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame([0, 1], [$dairy->fresh()->depth, $cheese->fresh()->depth]);
        $this->assertSame([$cheese->id, $dairy->id], CategoryTree::ancestorIds($cheese->id));
        $this->assertSame(Category::count(), DB::table('category_closure')->where('depth', 0)->count());
    }

    public function test_a_category_cannot_become_its_own_parent_or_child(): void
    {
        [$a, $b, $c] = $this->chain(3);
        $this->actingAs($this->owner);
        $this->put(route('categories.update', $a), ['name' => $a->name, 'parent_id' => $a->id])->assertSessionHasErrors('parent_id');
        $this->put(route('categories.update', $a), ['name' => $a->name, 'parent_id' => $c->id])->assertSessionHasErrors('parent_id');
        $this->assertNull($a->fresh()->parent_id);
        // والحماية في النموذج نفسه (الاستيراد أو أي مسار آخر)
        $this->expectException(ValidationException::class);
        $a->update(['parent_id' => $b->id]);
    }

    public function test_parent_from_another_establishment_is_rejected_and_parent_with_children_is_not_deleted(): void
    {
        $other = Category::create(['establishment_id' => Establishment::where('id', '!=', $this->est)->value('id'), 'name' => 'غيرنا']);
        $this->actingAs($this->owner)->post(route('categories.store'), ['name' => 'جديد', 'parent_id' => $other->id])->assertSessionHasErrors('parent_id');

        [$a, $b] = $this->chain(2);
        $this->delete(route('categories.destroy', $a))->assertSessionHas('error');
        $this->assertModelExists($a);
        $this->delete(route('categories.destroy', $b))->assertSessionHas('status');
        $this->delete(route('categories.destroy', $a))->assertSessionHas('status');
        $this->assertSame(0, DB::table('category_closure')->whereIn('descendant_id', [$a->id, $b->id])->count());
    }

    public function test_category_image_is_stored_as_webp_shown_and_removed(): void
    {
        Storage::fake('local');
        $this->actingAs($this->owner)->post(route('categories.store'), ['name' => 'عطور', 'image' => UploadedFile::fake()->image('p.png', 1200, 900)])->assertSessionHasNoErrors();
        $cat = Category::where(['establishment_id' => $this->est, 'name' => 'عطور'])->firstOrFail();
        $this->assertStringEndsWith('.webp', $cat->image_path);
        Storage::disk('local')->assertExists($cat->image_path);
        [$w] = getimagesizefromstring(Storage::disk('local')->get($cat->image_path));
        $this->assertSame(480, $w);
        $this->get($cat->imageUrl())->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get(route('products'))->assertOk()->assertSee($cat->imageUrl(), false);

        $this->post(route('categories.store'), ['name' => 'ليس صورة', 'image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('image');

        $old = $cat->image_path;
        $this->put(route('categories.update', $cat), ['name' => 'عطور', 'remove_image' => 1])->assertSessionHasNoErrors();
        $this->assertNull($cat->fresh()->image_path);
        Storage::disk('local')->assertMissing($old);
    }

    public function test_filters_include_subcategories_in_products_api_pos_and_promotions(): void
    {
        [$food, $dairy, $cheese] = $this->chain(3, 'غذاء');
        $p = $this->product('CHS-9', $cheese);
        $this->actingAs($this->owner);

        // شاشة الأصناف
        $this->get(route('products', ['category' => $food->id]))->assertOk()->assertSee('CHS-9');

        // نقطة البيع: سلسلة التصنيف للتنقل والعروض
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $pos = collect($this->get(route('pos', ['register' => $register->id]))->assertOk()->viewData('products'))->firstWhere('id', $p->id);
        $this->assertSame([$cheese->id, $dairy->id, $food->id], $pos['cat_ids']);
        $this->assertSame([$food->id, $food->name], $pos['cpath'][0]);

        // عرض على التصنيف الأب يشمل الأصناف في فروعه
        $promo = new Promotion(['scope' => 'categories', 'category_ids' => [$food->id]]);
        $this->assertTrue($promo->appliesTo($p));
        $this->assertFalse((new Promotion(['scope' => 'categories', 'category_ids' => [Category::create(['establishment_id' => $this->est, 'name' => 'أخرى'])->id]]))->appliesTo($p));

        // API: الشجرة وفلتر الفروع
        Sanctum::actingAs($this->owner);
        $cats = collect($this->getJson('/api/v1/categories')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame([$dairy->id, 2], [$cats[$cheese->id]['parent_id'], $cats[$cheese->id]['depth']]);
        $this->assertSame('غذاء 1 › غذاء 2 › غذاء 3', $cats[$cheese->id]['path']);
        $ids = collect($this->getJson('/api/v1/products?register_id='.$register->id.'&category_id='.$food->id)->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($p->id));
    }

    public function test_price_list_rule_on_a_parent_category_applies_to_subcategories(): void
    {
        [$food, , $cheese] = $this->chain(3, 'تموين');
        $p = $this->product('PL-1', $cheese);
        $list = PriceList::create(['establishment_id' => $this->est, 'name' => 'قائمة الشجرة', 'code' => 'TREE', 'is_active' => true]);
        $list->items()->create(['category_id' => $food->id, 'adjust_pct' => -10, 'min_quantity' => 1]);
        $this->assertSame('category', $list->fresh('items')->priceFor($p, null, 1, 100.0)['source']);
        $this->assertEqualsWithDelta(90.0, $list->fresh('items')->priceFor($p, null, 1, 100.0)['price'], 0.001);
    }

    public function test_store_filters_by_parent_category_and_shows_the_full_breadcrumb(): void
    {
        [$food, $dairy, $cheese] = $this->chain(3, 'بقالة');
        $p = $this->product('STORE-CH', $cheese);
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['establishment_id' => $this->est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'tree-shop', 'name' => 'متجر الشجرة', 'is_active' => true, 'pickup' => true]);

        $page = $this->get(route('store.products', [$store->slug, 'c' => $food->public_id], false))->assertOk();
        $this->assertTrue(collect($page->viewData('page')->items())->contains(fn ($t) => in_array($p->id, $t['ids'], true)));
        $this->get(route('store.products', [$store->slug, 'c' => $dairy->public_id], false))->assertOk()->assertSeeInOrder(['بقالة 1', 'بقالة 2', 'صنف STORE-CH']);
        $this->get(route('store.product', [$store->slug, $p->public_id], false))->assertOk()->assertSeeInOrder(['بقالة 1', 'بقالة 2', 'بقالة 3', 'صنف STORE-CH']);
    }
}
