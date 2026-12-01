<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Services\CategoryTree;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** رأس المتجر بصف واحد والبحث السريع بالقسم (TAS-2773) */
class StoreHeaderSearchTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'search-shop', 'name' => 'متجر البحث', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'require_login' => false]);
        $this->product = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereNotNull('category_id')->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->pluck('product_id'))->firstOrFail();
        $this->product->update(['name' => 'زعفران فاخر نادر', 'price' => 40]);
    }

    private function url(string $name, array $params = []): string
    {
        return route('store.'.$name, [$this->store->slug, ...$params], false);
    }

    public function test_header_is_one_row_with_categories_search_and_mobile_menu(): void
    {
        $html = $this->get($this->url('show'))->assertOk()
            ->assertSee('data-store-header', false)->assertSee('data-cats-nav', false)->assertSee('data-cats-menu', false)
            ->assertSee('data-search-open', false)->assertSee('id="storeSearch"', false)->assertSee('id="storeMenu"', false)
            ->assertSee('data-search-cat', false)->assertSee('كل الأقسام')
            ->assertSee($this->product->category->label())->getContent();
        // لا صف ثانٍ للتصنيفات تحت الرأس
        $header = substr($html, strpos($html, 'data-store-header'), strpos($html, '</header>') - strpos($html, 'data-store-header'));
        $this->assertSame(1, substr_count($header, '<nav'), 'شريط واحد فيه الأقسام');
        $this->assertStringNotContainsString('<form', $header, 'البحث في النافذة لا في الرأس');

        // الصفحات التي لا تحمّل الكتالوج (السياسات) فيها الأقسام أيضًا
        $this->get($this->url('policies'))->assertOk()->assertSee('data-cats-nav', false)->assertSee($this->product->category->label());
    }

    public function test_quick_search_returns_instant_results_limited_to_the_chosen_category(): void
    {
        $cat = $this->product->category->public_id;
        $res = $this->getJson($this->url('search', ['q' => 'زعفران']))->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('items.0.name', 'زعفران فاخر نادر')
            ->assertJsonStructure(['total', 'url', 'items' => [['name', 'url', 'img', 'price', 'category', 'out']]]);
        $this->assertStringContainsString('40.00', $res->json('items.0.price'));
        $this->assertStringContainsString('/s/search-shop/products?q=', $res->json('url'));

        // القسم الصحيح يجده، وقسم آخر لا
        $this->getJson($this->url('search', ['q' => 'زعفران', 'c' => $cat]))->assertJsonPath('total', 1)->assertJsonPath('url', fn ($u) => str_contains($u, 'c='.$cat));
        $other = DB::table('categories')->where('establishment_id', $this->store->establishment_id)->whereNotIn('id', CategoryTree::ancestorIds($this->product->category_id))->value('public_id'); // ليس القسم ولا أحد آبائه
        $this->getJson($this->url('search', ['q' => 'زعفران', 'c' => $other]))->assertJsonPath('total', 0)->assertJsonCount(0, 'items');

        // القسم وحده يعرض أصنافه (8 على الأكثر)، وصفحة النتائج تقبل البحث والقسم معًا
        $this->assertLessThanOrEqual(8, count($this->getJson($this->url('search', ['c' => $cat]))->json('items')));
        $this->get($this->url('products', ['q' => 'زعفران', 'c' => $cat]))->assertOk()->assertSee('زعفران فاخر نادر');
    }
}
