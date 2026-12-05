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
use Tests\TestCase;

/** TAS-2821: رأس صفحة القسم وزر الرجوع، والبحث داخل القسم، وشريط الترتيب والتصفية، والتبديل بين الشبكة والقائمة بتحكم التاجر */
class StoreCategoryPageTest extends TestCase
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
        $other = Category::create(['establishment_id' => $est, 'name' => 'رياضة']);
        $mk = fn ($sku, $name, $cat) => Product::create(['establishment_id' => $est, 'sku' => $sku, 'name' => $name, 'price' => 50, 'tax_rate_id' => null, 'vat_rate' => 0,
            'category_id' => $cat->id, 'type' => 'service', 'is_active' => true]);
        $mk('CAP', 'قبعة صيفية', $this->wear);
        $mk('RUN', 'حذاء صيفي', $this->shoes);
        $mk('BOOT', 'حذاء شتوي', $this->shoes);
        $mk('BALL', 'كرة صيفية', $other);
    }

    private function design(array $ls)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['tab' => 'listing', 'ls_form' => 1, 'ls' => $ls, 'sections' => [['key' => 'all', 'on' => 1]]]);
    }

    private function names($res): array
    {
        return collect($res->viewData('page')->items())->pluck('name')->sort()->values()->all();
    }

    public function test_header_shows_category_name_count_and_back_to_parent_or_home(): void
    {
        $this->get('/s/wear/products?c='.$this->shoes->public_id)->assertOk()
            ->assertSee('data-cat-head', false)->assertSee('max-lg:sticky max-lg:top-[calc(var(--store-top-h,0px)+var(--closed-h,0px))]', false)->assertSee('data-cat-sticky', false)->assertSee('<h1 class="truncate text-xl font-bold sm:text-2xl">أحذية</h1>', false)->assertSee('2 منتج')
            ->assertViewHas('back', fn ($url) => str_contains($url, 'c='.$this->wear->public_id));
        $this->get('/s/wear/products?c='.$this->wear->public_id)->assertViewHas('back', $this->store->url());
        $this->get('/s/wear/products?q='.urlencode('صيفي'))->assertViewHas('back', $this->store->url())->assertSee('نتائج البحث عن «صيفي»');
    }

    public function test_category_page_hides_the_store_top_bar_on_mobile_while_the_bottom_nav_shows(): void
    {
        $head = fn ($res) => preg_match('/<header class="([^"]*)" data-store-header>/', $res->getContent(), $m) ? $m[1] : '';
        $this->assertStringContainsString('max-lg:hidden', $head($this->get('/s/wear/products?c='.$this->shoes->public_id)->assertOk()));
        $this->assertStringNotContainsString('max-lg:hidden', $head($this->get('/s/wear')->assertOk()));
        // بلا شريط سفلي يبقى الشريط العلوي للتنقل
        $this->store->update(['design' => ['bottomnav' => ['on' => false]] + (array) $this->store->design]);
        $this->assertStringNotContainsString('max-lg:hidden', $head($this->get('/s/wear/products?c='.$this->shoes->public_id)->assertOk()));
    }

    public function test_search_inside_a_category_stays_in_it_and_its_subcategories(): void
    {
        $res = $this->get('/s/wear/products?c='.$this->wear->public_id.'&q='.urlencode('صيفي'))->assertOk();
        $this->assertSame(['حذاء صيفي', 'قبعة صيفية'], $this->names($res), 'كرة صيفية في قسم آخر لا تظهر');
        $res->assertSee('<h1 class="truncate text-xl font-bold sm:text-2xl">الأزياء</h1>', false)->assertSee('نتائج «صيفي»')
            ->assertSee('data-in-cat-search', false)->assertSee('placeholder="ابحث في الأزياء"', false)
            ->assertSee('<input type="hidden" name="c" value="'.$this->wear->public_id.'">', false)->assertSee('مسح البحث')
            ->assertViewHas('back', fn ($url) => str_contains($url, 'c='.$this->wear->public_id) && ! str_contains($url, 'q='));
        $this->get('/s/wear/products')->assertSee('placeholder="ابحث في كل المنتجات"', false);
    }

    public function test_toolbar_sort_dropdown_filter_button_and_view_toggle_by_default(): void
    {
        $this->get('/s/wear/products?c='.$this->wear->public_id)->assertOk()
            ->assertSee('data-toolbar="plain"', false)->assertSee('ترتيب حسب:')->assertSee('data-sort', false)
            ->assertSee('data-view-toggle', false)->assertSee('data-view="grid"', false)->assertSee('store-view:wear', false)
            ->assertSee('data-view-btn="list"', false);
    }

    public function test_merchant_controls_search_default_view_toggle_and_toolbar_style(): void
    {
        $this->design(['search' => 0, 'view' => 'list', 'view_toggle' => 0, 'toolbar' => 'boxed'])->assertSessionHasNoErrors();
        $ls = $this->store->fresh()->designed()['listing'];
        $this->assertSame([false, 'list', false, 'boxed'], [$ls['search'], $ls['view'], $ls['view_toggle'], $ls['toolbar']]);

        $this->get('/s/wear/products?c='.$this->wear->public_id)->assertOk()
            ->assertDontSee('data-in-cat-search', false)->assertDontSee('data-view-toggle', false)->assertDontSee('store-view:', false)
            ->assertSee('data-view="list"', false)->assertSee('data-toolbar="boxed"', false);

        $this->design(['view' => 'table', 'toolbar' => 'big'])->assertSessionHasErrors(['ls.view', 'ls.toolbar']);
    }

    public function test_old_designs_keep_defaults_and_design_page_shows_the_new_controls(): void
    {
        $ls = OnlineStore::listingDesign(['sort' => 'new']);
        $this->assertSame([true, 'grid', true, 'plain'], [$ls['search'], $ls['view'], $ls['view_toggle'], $ls['toolbar']]);

        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'listing']))->assertOk()
            ->assertSee('رأس الصفحة وشريط الأدوات')->assertSee('name="ls[view]"', false)->assertSee('name="ls[toolbar]"', false)
            ->assertSee('data-pv-search', false)->assertSee('data-pv-toggle', false);
    }

    public function test_english_labels(): void
    {
        $this->get('/s/wear/products?lang=en&c='.$this->shoes->public_id)->assertRedirect();
        $this->get('/s/wear/products?c='.$this->shoes->public_id)->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)->assertSee('Sort by:')->assertSee('List view')->assertSee('aria-label="Back"', false)->assertSee('Search in');
    }
}
