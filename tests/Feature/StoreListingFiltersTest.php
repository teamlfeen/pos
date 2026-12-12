<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-2756: التنقل بين الأقسام (زر، أو شريط، أو قائمة جانبية)، وفلاتر صفحة الأقسام والبحث وترتيبها، وتصميم الصفحة */
class StoreListingFiltersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Category $wear;

    private Category $shoes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'wear', 'name' => 'متجر الأزياء', 'is_active' => true, 'pickup' => true]);
        $this->wear = Category::create(['establishment_id' => $est, 'name' => 'الأزياء']);
        $this->shoes = Category::create(['establishment_id' => $est, 'name' => 'أحذية', 'parent_id' => $this->wear->id]);
        $nike = Brand::resolve($est, 'Nike');
        $puma = Brand::resolve($est, 'Puma');
        $mk = fn ($sku, $name, $price, $brand, $extra = []) => Product::create(array_replace(['establishment_id' => $est, 'sku' => $sku, 'name' => $name, 'price' => $price, 'tax_rate_id' => null, 'vat_rate' => 0,
            'category_id' => $this->shoes->id, 'brand_id' => $brand, 'type' => 'service', 'is_active' => true], $extra));
        $mk('CAP', 'قبعة', 40, $puma, ['category_id' => $this->wear->id]);
        $mk('BAG', 'حقيبة', 120, null, ['category_id' => $this->wear->id]);
        // حذاء بمتغيرين: أسود وأبيض
        $run = Product::withTemplates()->create(['establishment_id' => $est, 'sku' => 'RUN', 'name' => 'حذاء جري', 'price' => 200, 'tax_rate_id' => null, 'vat_rate' => 0, 'category_id' => $this->shoes->id,
            'brand_id' => $nike, 'type' => 'service', 'is_active' => true, 'has_variants' => true, 'variant_options' => [['name' => 'اللون', 'values' => ['أسود', 'أبيض']]]]);
        $mk('RUN-01', 'حذاء جري — أسود', 200, $nike, ['parent_id' => $run->id, 'variant_values' => ['اللون' => 'أسود']]);
        $mk('RUN-02', 'حذاء جري — أبيض', 220, $nike, ['parent_id' => $run->id, 'variant_values' => ['اللون' => 'أبيض']]);
        $mk('SLIP', 'شبشب', 60, $puma);
    }

    /** صفحة قسم الأزياء (وفروعه) حتى لا تدخل أصناف بيانات التجربة */
    private function list(string $qs = '')
    {
        return $this->get('/s/wear/products?c='.$this->wear->public_id.($qs !== '' ? '&'.$qs : ''));
    }

    private function names($res): array
    {
        return collect($res->viewData('page')->items())->pluck('name')->sort()->values()->all();
    }

    private function design(array $data)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), $data + ['sections' => [['key' => 'all', 'on' => 1]]])->assertSessionHasNoErrors();
    }

    public function test_facets_list_price_range_brands_and_variant_values_with_counts(): void
    {
        $facets = $this->list()->assertOk()->viewData('facets');

        $this->assertSame(['min' => 40.0, 'max' => 220.0], $facets['price']);
        $this->assertSame(['Nike' => 1, 'Puma' => 2], $facets['brands']);
        $this->assertSame(['اللون' => ['أبيض' => 1, 'أسود' => 1]], $facets['options']);
        $this->assertNull($facets['stock'], 'لا فلتر توفر حين لا يوجد منتج نافد');
    }

    public function test_filters_narrow_results_and_unknown_values_are_ignored(): void
    {
        $this->assertSame(['شبشب', 'قبعة'], $this->names($this->list('brand[]=Puma')));
        $this->assertSame(['حذاء جري', 'شبشب'], $this->names($this->list('brand[]=Puma&brand[]=Nike&min=50')));
        // مدى سعر المتغيرات 200–220 يتقاطع مع 210 فأكثر
        $this->assertSame(['حذاء جري'], $this->names($this->list('min=210')));
        $this->assertSame(['حذاء جري'], $this->names($this->list(http_build_query(['o' => ['اللون' => ['أبيض']]]))));
        $this->assertSame(['حذاء جري', 'شبشب'], $this->names($this->get('/s/wear/products?c='.$this->shoes->public_id)));
        $res = $this->list(http_build_query(['brand' => ['Adidas'], 'o' => ['المقاس' => ['42']]]));
        $this->assertCount(4, $res->viewData('page')->items());
        $this->assertSame(0, $res->viewData('chosenCount'));

        $res = $this->list(http_build_query(['brand' => ['Puma'], 'o' => ['اللون' => ['أبيض']], 'max' => 100]))->assertOk();
        $this->assertSame(3, $res->viewData('chosenCount'));
        $this->assertSame([], $this->names($res));
        $res->assertSee('مسح الكل')->assertSee('لا توجد منتجات تطابق البحث');
    }

    public function test_sort_options_and_merchant_default_sort_and_page_size(): void
    {
        $this->assertSame(['قبعة', 'شبشب', 'حقيبة', 'حذاء جري'], collect($this->list('sort=price_asc')->viewData('page')->items())->pluck('name')->all());
        $this->assertSame('best', $this->list('sort=best')->assertOk()->viewData('sort'));

        $this->design(['tab' => 'listing', 'ls_form' => 1, 'ls' => ['sort' => 'price_desc', 'per_page' => 12, 'cols' => 4, 'cols_mobile' => 1, 'filters' => ['price' => 1, 'brand' => 0, 'stock' => 1, 'options' => 1], 'subcats' => 0]]);
        $ls = $this->store->fresh()->designed()['listing'];
        $this->assertSame(['sort' => 'price_desc', 'cols' => 4, 'cols_mobile' => 1, 'one_width' => 'md', 'one_layout' => 'stack', 'per_page' => 12, 'filters' => ['price' => true, 'brand' => false, 'stock' => true, 'options' => true, 'rating' => false, 'cats' => false], 'subcats' => false, 'quick' => false, 'search' => false, 'view' => 'grid', 'view_toggle' => false, 'toolbar' => 'plain', 'cats_mode' => 'single', 'card' => OnlineStore::cardDesign([])], $ls);

        $res = $this->list();
        $this->assertSame('حذاء جري', $res->viewData('page')->items()[0]['name']);
        $this->assertSame(12, $res->viewData('page')->perPage());
        $this->assertSame([], $res->viewData('facets')['brands'], 'فلتر الماركة متوقف');
        $res->assertSee('grid-cols-1', false)->assertDontSee('data-subcats', false);
    }

    public function test_listing_design_rejects_invalid_values(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'ls_form' => 1, 'ls' => ['cols' => 9, 'sort' => 'random']])
            ->assertSessionHasErrors(['ls.cols', 'ls.sort']);
    }

    public function test_desktop_aside_and_mobile_filter_sheet(): void
    {
        $this->list()->assertOk()
            ->assertSee('data-aside', false)->assertSee('data-filter-form="side"', false)->assertSee('data-filter-form="sheet"', false)
            ->assertSee('id="filtersDlg"', false)->assertSee('عرض النتائج')->assertDontSee('data-side-cats', false);
    }

    public function test_menu_type_button_bar_and_sidebar(): void
    {
        // الافتراضي: زر «الأقسام» في الرأس، بلا شريط ولا شجرة جانبية
        $this->list()->assertSee('data-cats-nav', false)->assertDontSee('data-cats-bar', false);

        $this->design(['tab' => 'categories', 'catrow_form' => 1, 'catrow_menu' => 'bar']);
        $this->assertSame('bar', $this->store->fresh()->designed()['catrow']['menu']);
        $this->get('/s/wear')->assertOk()->assertSee('data-cats-bar', false)->assertSee('data-bar-more', false)->assertSee('كل الأزياء')->assertDontSee('data-cats-nav', false);

        $this->design(['tab' => 'categories', 'catrow_form' => 1, 'catrow_menu' => 'sidebar']);
        // في صفحة القسم: شجرة جانبية والقسم المفتوح ومساره مفتوحان، وبلا زر في الرأس
        $res = $this->get('/s/wear/products?c='.$this->shoes->public_id)->assertOk()->assertSee('data-side-cats', false)->assertDontSee('data-cats-nav', false);
        $this->assertSame([$this->wear->public_id], $this->openPathFrom($res), 'الأب مفتوح');
        $this->assertMatchesRegularExpression('/c='.$this->shoes->public_id.'"[^>]*aria-current="page"/', $res->getContent());
        // وفي غيرها يبقى الزر
        $this->get('/s/wear')->assertSee('data-cats-nav', false)->assertDontSee('data-side-cats', false);

        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'catrow_form' => 1, 'catrow_menu' => 'mega'])->assertSessionHasErrors('catrow_menu');
    }

    private function openPathFrom($res): array
    {
        preg_match_all('/<details\s+open\s+class="group\/t">\s*<summary[^>]*>\s*<a href="[^"]*c=([^"&]+)/u', $res->getContent(), $m);

        return $m[1];
    }

    public function test_appearance_preview_follows_the_menu_type(): void
    {
        $this->design(['tab' => 'categories', 'catrow_form' => 1, 'catrow_menu' => 'sidebar']);
        $this->actingAs($this->owner)->get(route('appearance.index', ['surface' => 'store']))->assertOk()->assertSee('data-pv-menu="sidebar"', false);
        $this->design(['tab' => 'categories', 'catrow_form' => 1, 'catrow_menu' => 'bar']);
        $this->actingAs($this->owner)->get(route('appearance.index', ['surface' => 'store']))->assertSee('data-pv-menu="bar"', false);
    }

    public function test_design_page_shows_listing_tab(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'listing']))->assertOk()
            ->assertSee('صفحة الأقسام والبحث')->assertSee('data-ls-preview', false)->assertSee('name="catrow_menu"', false);
    }
}
