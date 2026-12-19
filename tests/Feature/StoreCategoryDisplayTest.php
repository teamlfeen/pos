<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Support\MenuDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-3059: طريقة عرض الأقسام في المتجر (القسم وحده أو كل الأقسام بالتمرير)، وأيقونات التواصل بألوان المنصات */
class StoreCategoryDisplayTest extends TestCase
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
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'oil-shop', 'name' => 'متجر الزيوت', 'is_active' => true, 'pickup' => true]);
        // الزيوت (بلا منتجات مباشرة) ← زيوت طبخ ← زيت زيتون، والزيوت ← زيوت شعر
        $this->oils = Category::create(['establishment_id' => $est, 'name' => 'الزيوت']);
        $this->cooking = Category::create(['establishment_id' => $est, 'name' => 'زيوت طبخ', 'parent_id' => $this->oils->id]);
        $this->olive = Category::create(['establishment_id' => $est, 'name' => 'زيت زيتون', 'parent_id' => $this->cooking->id]);
        $this->hair = Category::create(['establishment_id' => $est, 'name' => 'زيوت شعر', 'parent_id' => $this->oils->id]);
        foreach ([['OIL-1', $this->olive], ['OIL-2', $this->olive], ['OIL-3', $this->cooking], ['OIL-4', $this->hair]] as [$sku, $cat]) {
            Product::create(['establishment_id' => $est, 'sku' => $sku, 'name' => 'منتج '.$sku, 'price' => 10, 'category_id' => $cat->id, 'type' => 'service', 'is_active' => true]);
        }
    }

    private function design(array $data)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), $data + ['sections' => [['key' => 'categories', 'on' => 1], ['key' => 'all', 'on' => 1]]]);
    }

    private function section($sections, Category $c): ?array
    {
        return $sections->firstWhere('cat', $c->public_id);
    }

    public function test_single_mode_is_the_default_and_opens_the_category_alone(): void
    {
        $this->assertSame('single', $this->store->designed()['listing']['cats_mode']);
        $res = $this->get('/s/oil-shop/products?c='.$this->cooking->public_id)->assertOk()->assertDontSee('data-scroll-cats', false);
        $this->assertNull($res->viewData('sections'));
        $this->assertSame(['منتج OIL-1', 'منتج OIL-2', 'منتج OIL-3'], collect($res->viewData('page')->items())->pluck('name')->sort()->values()->all());
    }

    public function test_scroll_mode_lists_every_category_on_one_page_in_tree_order(): void
    {
        $this->design(['tab' => 'listing', 'ls_form' => 1, 'ls' => ['cats_mode' => 'nope']])->assertSessionHasErrors('ls.cats_mode');
        $this->design(['tab' => 'listing', 'ls_form' => 1, 'ls' => ['cats_mode' => 'scroll']])->assertSessionHasNoErrors();
        $this->assertSame('scroll', $this->store->fresh()->designed()['listing']['cats_mode']);

        $res = $this->get('/s/oil-shop/products')->assertOk()->assertSee('data-scroll-cats', false)->assertSee('data-section="'.$this->olive->public_id.'"', false);
        $sections = $res->viewData('sections');
        // القسم بلا منتجات مباشرة لا يظهر وحده، والأب قبل فروعه، وكل قسم بمنتجاته المباشرة فقط
        $this->assertNull($this->section($sections, $this->oils));
        $order = $sections->pluck('cat')->all();
        $this->assertLessThan(array_search($this->olive->public_id, $order, true), array_search($this->cooking->public_id, $order, true));
        $this->assertSame(['منتج OIL-3'], $this->section($sections, $this->cooking)['tiles']->pluck('name')->all());
        $this->assertSame(['منتج OIL-1', 'منتج OIL-2'], $this->section($sections, $this->olive)['tiles']->pluck('name')->all());
        $this->assertSame('الزيوت › زيوت طبخ', $this->section($sections, $this->olive)['path']);
        $this->assertNull($res->viewData('scrollTo'));

        // رابط قسم يفتح الصفحة نفسها عنده، والأب بلا منتجات مباشرة يفتح عند أول فروعه بترتيب الشجرة (زيوت شعر قبل زيوت طبخ أبجديًا)
        $this->assertSame($this->olive->public_id, $this->get('/s/oil-shop/products?c='.$this->olive->public_id)->viewData('scrollTo'));
        $this->assertSame($this->hair->public_id, $this->get('/s/oil-shop/products?c='.$this->oils->public_id)->viewData('scrollTo'));

        // البحث، و«عرض الكل» لقسم (one=1)، يبقيان صفحة نتائج عادية
        $this->assertNull($this->get('/s/oil-shop/products?q=OIL')->viewData('sections'));
        $one = $this->get('/s/oil-shop/products?one=1&c='.$this->hair->public_id)->assertOk();
        $this->assertNull($one->viewData('sections'));
        $this->assertSame(['منتج OIL-4'], collect($one->viewData('page')->items())->pluck('name')->all());
    }

    public function test_scroll_sections_are_capped_with_a_view_all_link(): void
    {
        $this->design(['tab' => 'listing', 'ls_form' => 1, 'ls' => ['cats_mode' => 'scroll']])->assertSessionHasNoErrors();
        for ($i = 1; $i <= OnlineStore::SCROLL_SECTION_MAX; $i++) {
            Product::create(['establishment_id' => $this->owner->establishment_id, 'sku' => 'HAIR-'.$i, 'name' => 'شعر '.$i, 'price' => 5, 'category_id' => $this->hair->id, 'type' => 'service', 'is_active' => true]);
        }
        $res = $this->get('/s/oil-shop/products')->assertOk()->assertSee('data-section-all', false);
        $hair = $this->section($res->viewData('sections'), $this->hair);
        $this->assertSame(OnlineStore::SCROLL_SECTION_MAX + 1, $hair['total']);
        $this->assertCount(OnlineStore::SCROLL_SECTION_MAX, $hair['tiles']);
    }

    public function test_footer_social_icons_use_platform_colors_by_default_or_a_single_color(): void
    {
        $footer = ['social' => ['instagram' => 'https://instagram.com/oil', 'snapchat' => 'https://snapchat.com/add/oil'], 'contact' => ['whatsapp' => '0559998877', 'email' => 'hi@oil.sa']];
        $this->design(['footer_form' => 1, 'footer' => $footer + ['social_style' => 'neon']])->assertSessionHasErrors('footer.social_style');
        $this->design(['footer_form' => 1, 'footer' => $footer])->assertSessionHasNoErrors();
        $this->assertSame('brand', $this->store->fresh()->designed()['footer']['social_style']);
        $this->get('/s/oil-shop')->assertOk()->assertSee('data-brand="instagram"', false)->assertSee('background:#fffc00', false)
            ->assertSee('data-brand="whatsapp"', false)->assertSee('data-brand="email"', false);

        $this->design(['footer_form' => 1, 'footer' => $footer + ['social_style' => 'mono']])->assertSessionHasNoErrors();
        $this->get('/s/oil-shop')->assertOk()->assertSee('https://instagram.com/oil', false)->assertDontSee('data-brand=', false);
    }

    public function test_design_page_shows_both_settings(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'desktop']))->assertOk()
            ->assertSee('data-ls-cats-mode', false)->assertSee('name="ls[cats_mode]" value="scroll"', false);
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'footer']))->assertOk()
            ->assertSee('data-social-style', false)->assertSee('name="footer[social_style]" value="mono"', false)->assertSee('data-brand="snapchat"', false);
    }

    public function test_menu_contact_icons_style(): void
    {
        $this->assertSame('brand', MenuDesign::clean([])['contact']['style']);
        $this->assertSame('accent', MenuDesign::clean(['contact' => ['style' => 'accent']])['contact']['style']);
        $this->assertSame('brand', MenuDesign::clean(['contact' => ['style' => 'x']])['contact']['style']);
    }
}
