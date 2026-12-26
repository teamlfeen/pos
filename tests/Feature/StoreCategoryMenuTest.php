<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2788: قائمة الأقسام بالشجرة والصور، والتنقل إلى الفروع، والبحث المتقدم، ومكان الزر، وقوالب قسم الأقسام وألوانه */
class StoreCategoryMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Category $oils;

    private Category $cooking;

    private Category $olive;

    private Category $hair;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'oil-shop', 'name' => 'متجر الزيوت', 'is_active' => true, 'pickup' => true]);
        // الزيوت ← زيوت طبخ ← زيت زيتون، والزيوت ← زيوت شعر، وزيوت سيارات بلا منتجات
        $this->oils = Category::create(['establishment_id' => $est, 'name' => 'الزيوت']);
        $this->cooking = Category::create(['establishment_id' => $est, 'name' => 'زيوت طبخ', 'parent_id' => $this->oils->id]);
        $this->olive = Category::create(['establishment_id' => $est, 'name' => 'زيت زيتون', 'parent_id' => $this->cooking->id]);
        $this->hair = Category::create(['establishment_id' => $est, 'name' => 'زيوت شعر', 'parent_id' => $this->oils->id]);
        Category::create(['establishment_id' => $est, 'name' => 'زيوت سيارات', 'parent_id' => $this->oils->id]);
        foreach ([['OIL-1', $this->olive], ['OIL-2', $this->olive], ['OIL-3', $this->cooking], ['OIL-4', $this->hair]] as [$sku, $cat]) {
            Product::create(['establishment_id' => $est, 'sku' => $sku, 'name' => 'منتج '.$sku, 'price' => 10, 'category_id' => $cat->id, 'type' => 'service', 'is_active' => true]);
        }
    }

    private function node($cats, Category $c): ?array
    {
        return collect($cats)->firstWhere('cat', $c->public_id);
    }

    private function saveDesign(array $catrow)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['catrow_form' => 1, ...$catrow,
            'sections' => [['key' => 'categories', 'on' => 1], ['key' => 'all', 'on' => 1]]]);
    }

    public function test_tree_counts_include_subcategories_and_hides_empty_categories(): void
    {
        $cats = $this->get('/s/oil-shop')->assertOk()->viewData('cats');

        $this->assertSame(['parent' => '', 'depth' => 0, 'count' => 4, 'children' => 2], array_intersect_key($this->node($cats, $this->oils), array_flip(['parent', 'depth', 'count', 'children'])));
        $this->assertSame(['parent' => $this->oils->public_id, 'depth' => 1, 'count' => 3, 'children' => 1], array_intersect_key($this->node($cats, $this->cooking), array_flip(['parent', 'depth', 'count', 'children'])));
        $this->assertSame('الزيوت › زيوت طبخ › زيت زيتون', $this->node($cats, $this->olive)['path']);
        $this->assertSame(2, $this->node($cats, $this->olive)['count']);
        $this->assertNull(collect($cats)->firstWhere('name', 'زيوت سيارات'), 'قسم بلا منتجات لا يظهر');
        // الأب قبل فروعه
        $order = collect($cats)->pluck('cat')->all();
        $this->assertLessThan(array_search($this->olive->public_id, $order, true), array_search($this->cooking->public_id, $order, true));
    }

    public function test_pages_without_the_catalog_build_the_same_tree(): void
    {
        $full = $this->get('/s/oil-shop')->viewData('cats');
        $this->store->pages()->create(['slug' => 'about', 'title' => 'من نحن', 'body' => 'نص']);
        $light = $this->get('/s/oil-shop/page/about')->assertOk()->viewData('cats');

        foreach ([$this->oils, $this->cooking, $this->olive, $this->hair] as $c) {
            $this->assertSame($this->node($full, $c)['count'], $this->node($light, $c)['count'], $c->name);
        }
    }

    public function test_header_menu_lists_categories_under_each_other_with_subcategory_panels_and_advanced_search(): void
    {
        $html = $this->get('/s/oil-shop')->assertOk()->getContent();

        $this->assertStringContainsString('data-cat-panel=""', $html);
        $this->assertStringContainsString('data-cat-panel="'.$this->oils->public_id.'"', $html);
        $this->assertStringContainsString('data-cat-open="'.$this->oils->public_id.'"', $html);
        $this->assertStringContainsString('data-cat-back="'.$this->oils->public_id.'"', $html); // من زيوت طبخ إلى الزيوت
        $this->assertStringContainsString('كل الزيوت', $html);
        $this->assertStringNotContainsString('data-cat-open="'.$this->olive->public_id.'"', $html); // بلا فروع
        $this->assertStringContainsString('id="catSearch"', $html);
        $this->assertStringContainsString('data-key="الزيوت › زيوت طبخ › زيت زيتون"', $html);
        $this->assertStringContainsString('بحث متقدم في الأقسام', $html);
    }

    public function test_menu_opens_on_the_current_category_level(): void
    {
        $html = $this->get('/s/oil-shop/products?c='.$this->cooking->public_id)->assertOk()->getContent();
        // لوحة زيوت طبخ ظاهرة، ولوحة الجذر مخفية
        $this->assertMatchesRegularExpression('/data-cat-panel="'.$this->cooking->public_id.'"\s*>/', $html);
        $this->assertMatchesRegularExpression('/data-cat-panel=""\s+hidden/', $html);
    }

    public function test_category_page_shows_its_subcategories_and_a_leaf_shows_none(): void
    {
        $this->get('/s/oil-shop/products?c='.$this->oils->public_id)->assertOk()->assertSee('data-subcats', false)->assertSeeInOrder(['data-subcats', 'زيوت شعر', 'زيوت طبخ']);
        $this->get('/s/oil-shop/products?c='.$this->olive->public_id)->assertOk()->assertDontSee('data-subcats', false);
    }

    public function test_category_image_is_used_and_logo_is_the_fallback(): void
    {
        $this->oils->forceFill(['image_path' => 'category-images/1/'.$this->oils->id.'-abcdefghij.webp'])->save();
        $cats = $this->get('/s/oil-shop')->viewData('cats');

        $this->assertStringContainsString('/media/categories/'.$this->oils->id.'-abcdefghij.webp', $this->node($cats, $this->oils)['img']);
        $this->assertNull($this->node($cats, $this->hair)['img']);
    }

    public function test_owner_picks_layout_colour_subcategories_and_menu_position(): void
    {
        $this->saveDesign(['catrow_layout' => 'overlay', 'catrow_tone' => 'custom', 'catrow_color' => '#1E3A8A', 'catrow_subs' => 1, 'catrow_nav' => 'end', 'catrow_nav_top' => 0])
            ->assertSessionHasNoErrors();
        $row = $this->store->fresh()->designed()['catrow'];
        $this->assertSame(['overlay', 'custom', '#1e3a8a', true, 'end', false], [$row['layout'], $row['tone'], $row['color'], $row['subs'], $row['nav'], $row['nav_top']]);

        $html = $this->get('/s/oil-shop')->assertOk()->getContent();
        $this->assertStringContainsString('data-layout="overlay"', $html);
        $this->assertStringContainsString('background-color: #1e3a8a; color: #ffffff', $html);
        $this->assertStringContainsString('data-cats-pos="end"', $html);
        $this->assertStringNotContainsString('data-top-cat', $html);
        // مع الفروع: زيت زيتون بطاقة في قسم الأقسام
        $this->assertMatchesRegularExpression('/store-cat-card.*زيت زيتون/s', $html);

        $this->saveDesign(['catrow_layout' => 'chips', 'catrow_tone' => 'brand', 'catrow_subs' => 0, 'catrow_nav' => 'hidden'])->assertSessionHasNoErrors();
        $html = $this->get('/s/oil-shop')->assertOk()->getContent();
        $this->assertStringContainsString('data-layout="chips"', $html);
        $this->assertStringNotContainsString('data-cats-nav', $html);
        $this->assertStringContainsString('data-menu-cats', $html); // قائمة الجوال تبقى

        // طلب حسن #96: بلا إطار ولا ظل ولا خلفية، الصورة واسم القسم فقط
        $this->saveDesign(['catrow_layout' => 'row', 'catrow_tone' => 'none'])->assertSessionHasNoErrors();
        $html = $this->get('/s/oil-shop')->assertOk()->getContent();
        $this->assertStringContainsString('data-tone="none"', $html);
        $this->assertDoesNotMatchRegularExpression('/store-cat-img[^"]*(border-slate-200|group-hover:shadow-md)/', $html);
    }

    /** TAS-2922: صورة القسم تملأ الشكل أو تظهر كاملة بهامش، وبلا صورة يملؤه الشعار مقصوصًا بلا خلفية (لا شعار صغير في دائرة) */
    public function test_category_images_fill_the_shape_and_the_logo_fallback_is_trimmed(): void
    {
        Storage::fake('local');
        // شعار JPG: دائرة على خلفية بيضاء بهامش واسع
        $img = imagecreatetruecolor(300, 300);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagefilledellipse($img, 150, 150, 120, 120, imagecolorallocate($img, 20, 110, 60));
        ob_start();
        imagejpeg($img, null, 95);
        Storage::disk('local')->put('logos/haa.jpg', (string) ob_get_clean());
        $est = $this->owner->establishment;
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/haa.jpg']])]);

        $this->saveDesign(['catrow_layout' => 'row', 'catrow_shape' => 'circle'])->assertSessionHasNoErrors();
        $this->assertSame('cover', $this->store->fresh()->designed()['catrow']['fit']);
        $fill = $est->fresh()->logoFill();
        $this->assertTrue($fill['square']);
        $html = $this->get('/s/oil-shop')->assertOk()->getContent();
        $this->assertStringContainsString('src="'.e($fill['url']).'"', $html);
        $this->assertMatchesRegularExpression('/class="h-full w-full object-contain transition group-hover:scale-105" data-cr-logo/', $html); // بلا هامش ولا شفافية
        $this->assertStringNotContainsString('h-1/2 w-1/2', $html);

        $png = imagecreatefromstring($this->get($fill['url'])->assertOk()->assertHeader('Content-Type', 'image/png')->getContent());
        $this->assertEqualsWithDelta(120, imagesx($png), 4); // الهامش الأبيض مقصوص
        $this->assertSame(127, (imagecolorat($png, 0, 0) >> 24) & 0x7F); // والخلفية شفافة

        $this->saveDesign(['catrow_fit' => 'contain'])->assertSessionHasNoErrors();
        $this->assertSame('contain', $this->store->fresh()->designed()['catrow']['fit']);
        $this->saveDesign(['catrow_fit' => 'stretch'])->assertSessionHasErrors('catrow_fit');
    }

    public function test_design_rejects_unknown_layout_and_bad_colour(): void
    {
        $this->saveDesign(['catrow_layout' => 'carousel', 'catrow_color' => 'red', 'catrow_nav' => 'middle'])->assertSessionHasErrors(['catrow_layout', 'catrow_color', 'catrow_nav']);
    }

    public function test_design_page_lists_the_tree_with_paths_and_css_class_names(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'categories']))->assertOk()
            ->assertSee('data-cr-css-help', false)->assertSee('.store-cats-btn')->assertSee('name="catrow_layout"', false)
            ->assertSeeInOrder(['زيوت طبخ', 'الزيوت']); // الفرع ومساره
    }

    public function test_english_store_translates_the_menu(): void
    {
        $this->followingRedirects()->get('/s/oil-shop?lang=en')->assertOk()->assertSee('Advanced category search')->assertSee('Search categories…');
    }

    /** مراجعة TAS-3764: شكل الجوال لزائر الجوال، والجهاز من تلميح Sec-CH-UA-Mobile حين يُرسل وإلا من معرّف المتصفح */
    public function test_mobile_category_shape_follows_the_visitor_device(): void
    {
        $this->saveDesign(['catrow_layout' => 'row', 'catrow_shape' => 'circle'])->assertSessionHasNoErrors();
        $design = $this->store->fresh()->design;
        $design['devices']['mobile']['catrow'] = ['shape' => 'wide'] + ($design['catrow'] ?? []);
        $this->store->forceFill(['design' => $design])->save();
        $shape = fn (array $headers) => $this->withHeaders($headers)->get('/s/oil-shop')->assertOk()->viewData('design')['catrow']['shape'];

        $desktop = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36';
        $android = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Mobile Safari/537.36';
        $this->assertSame('wide', $shape(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1']));
        $this->assertSame('wide', $shape(['User-Agent' => $android]));
        $this->assertSame('circle', $shape(['User-Agent' => $desktop]));
        $this->assertSame('wide', $shape(['User-Agent' => $desktop, 'Sec-CH-UA-Mobile' => '?1']));
        $this->assertSame('circle', $shape(['User-Agent' => $android, 'Sec-CH-UA-Mobile' => '?0'])); // «عرض سطح المكتب» في متصفح الجوال
    }
}
