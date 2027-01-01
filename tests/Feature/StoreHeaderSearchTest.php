<?php

namespace Tests\Feature;

use App\Models\Brand;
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
        $owner = User::where('email', 'admin@lfeen.test')->first();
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

    /** TAS-2867: الهمزات والتاء المربوطة والألف المقصورة، والأخطاء الإملائية، والماركة، وتمييز الكلمة */
    public function test_search_tolerates_hamza_spelling_mistakes_and_matches_brands(): void
    {
        $brand = Brand::create(['establishment_id' => $this->store->establishment_id, 'name' => 'الأصيل']);
        $this->product->update(['name' => 'قهوة إثيوبية مُختارة', 'brand_id' => $brand->id]);
        $find = fn (string $q) => $this->getJson($this->url('search', ['q' => $q]))->assertOk();

        foreach (['قهوه', 'اثيوبيه', 'إثيوبيّة', 'مختاره قهوة', 'القهوه'] as $q) {
            $find($q)->assertJsonPath('items.0.name', 'قهوة إثيوبية مُختارة')->assertJsonPath('fuzzy', false);
        }
        // خطأ إملائي بحرف واحد (وبحرفين للكلمة الطويلة): نتائج قريبة مع التنبيه
        $find('اثيوبيا')->assertJsonPath('items.0.name', 'قهوة إثيوبية مُختارة')->assertJsonPath('fuzzy', true);
        $find('قهوى')->assertJsonPath('items.0.name', 'قهوة إثيوبية مُختارة');
        // الكلمة القصيرة لا تتسامح (تفاديًا للنتائج العشوائية)
        $find('قهو')->assertJsonPath('total', fn ($n) => $n >= 1);
        $find('زقز')->assertJsonPath('total', 0)->assertJsonPath('suggest', fn ($s) => is_array($s));

        // الماركة بالهمزة أو بدونها: اقتراح الماركة ومنتجاتها
        $res = $find('اصيل')->assertJsonPath('brands.0.name', 'الأصيل')->assertJsonPath('items.0.name', 'قهوة إثيوبية مُختارة');
        $this->assertStringContainsString('q=', $res->json('brands.0.url'));
        $this->assertSame([[2, 4]], $res->json('brands.0.hl'), 'التمييز على «أصيل» في الاسم كما كُتب');

        // التمييز في اسم المنتج بمواضع الأحرف الأصلية (مع التشكيل)
        $this->assertSame([[0, 4], [13, 7]], $find('قهوه مختاره')->json('items.0.hl'));

        // القسم المطابق يُقترح
        $catName = $this->product->category->label();
        $find($catName)->assertJsonPath('cats.0.name', $catName)->assertJsonPath('total', fn ($n) => $n >= 1); // ومنتجاته في النتائج
        // «ال» اختيارية دون أن تُحذف من التمييز: «الإثيوبية» تجد «إثيوبية» وتميّزها كاملة
        $this->assertSame([[5, 7]], $find('الاثيوبيه')->json('items.0.hl'));

        // صفحة النتائج تطبق القواعد نفسها
        $this->get($this->url('products', ['q' => 'اثيوبيه']))->assertOk()->assertSee('قهوة إثيوبية مُختارة');
    }

    /** TAS-2867: قبل الكتابة: الأقسام بصورها والأكثر مبيعًا، والنافذة تملأ شاشة الجوال */
    public function test_search_start_returns_categories_and_popular_products(): void
    {
        // بلا صورة ولا أيقونة لا يظهر القسم في مربعات البحث (TAS-3778)
        $top = $this->product->category->parent ?? $this->product->category;
        $top->update(['icon' => null, 'image_path' => null]);
        $this->assertNotContains($top->label(), array_column($this->getJson($this->url('search'))->json('cats'), 'name'));
        $top->update(['icon' => 'basket']);

        $res = $this->getJson($this->url('search'))->assertOk()->assertJsonPath('start', true)
            ->assertJsonStructure(['total', 'url', 'items' => [['name', 'url', 'img', 'price', 'out']], 'cats' => [['name', 'img', 'count', 'url']]]);
        $this->assertLessThanOrEqual(6, count($res->json('items')));
        $this->assertContains($this->product->category->parent?->label() ?? $this->product->category->label(), array_column($res->json('cats'), 'name'));

        $this->get($this->url('show'))->assertOk()->assertSee('data-search-body', false)->assertSee('data-recent-key="store-search:search-shop"', false)
            ->assertSee('h-dvh', false)->assertSee('data-search-close', false);
    }
}
