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

/** TAS-3950: قائمة المتجر على الجوال لوحة سفلية بمقبض سحب، فيها زر بارز يضبطه التاجر، والأقسام وفروعها داخلها */
class StoreMobileMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'wear', 'name' => 'متجر الأزياء', 'is_active' => true, 'pickup' => true]);
        $this->cat = Category::create(['establishment_id' => $est, 'name' => 'تخفيضات الموسم']);
        $sub = Category::create(['establishment_id' => $est, 'name' => 'قمصان', 'parent_id' => $this->cat->id]);
        Product::create(['establishment_id' => $est, 'sku' => 'W-1', 'name' => 'قميص قطن', 'price' => 79, 'category_id' => $sub->id, 'type' => 'service', 'is_active' => true]);
    }

    private function save(array $menu)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['bnav_form' => 1, 'menu' => $menu, 'tab' => 'nav',
            'sections' => [['key' => 'all', 'on' => 1]]]);
    }

    public function test_menu_is_a_bottom_sheet_by_default_with_categories_first(): void
    {
        $html = $this->get('/s/wear')->assertOk()->getContent();
        $this->assertStringContainsString('data-menu-style="sheet"', $html);
        $this->assertStringContainsString('store-sheet', $html);
        $this->assertStringContainsString('data-sheet-grab><div', $html);
        $this->assertStringNotContainsString('data-menu-cta', $html);
        // الأقسام قبل روابط الرئيسية، وسهم القسم يفتح فروعه داخل اللوحة
        $menu = substr($html, strpos($html, 'id="storeMenu"'));
        $this->assertLessThan(strpos($menu, __('الرئيسية')), strpos($menu, 'data-menu-cats'));
        $this->assertStringContainsString('data-cat-open="'.$this->cat->public_id.'"', $menu);
    }

    public function test_merchant_sets_a_coloured_button_to_a_category(): void
    {
        $this->save(['style' => 'sheet', 'cta_on' => 1, 'cta_label' => 'عروض نهاية السنة', 'cta_label_en' => 'Year-end sale', 'brand_color' => 0, 'cta_color' => '#C2410C',
            'cta_kind' => 'category', 'cta_target' => $this->cat->public_id])->assertSessionHasNoErrors()->assertRedirect();
        $m = $this->store->fresh()->designed()['menu'];
        $this->assertSame(['style' => 'sheet', 'cta_on' => true, 'cta_label' => 'عروض نهاية السنة', 'cta_label_en' => 'Year-end sale', 'cta_color' => '#c2410c',
            'cta_kind' => 'category', 'cta_target' => $this->cat->public_id], $m);

        $html = $this->get('/s/wear')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#href="[^"]*c='.$this->cat->public_id.'"[^>]*style="background:\#c2410c;color:\#[0-9a-f]{6}"[^>]*data-menu-cta>#', $html);
        $this->assertStringContainsString('عروض نهاية السنة', $html);
        $this->followingRedirects()->get('/s/wear?lang=en')->assertOk()->assertSee('Year-end sale');
    }

    public function test_button_without_text_shows_its_destination_name_and_brand_colour(): void
    {
        $this->save(['cta_on' => 1, 'brand_color' => 1, 'cta_color' => '#123456', 'cta_kind' => 'category', 'cta_target' => $this->cat->public_id])->assertSessionHasNoErrors();
        $this->assertNull($this->store->fresh()->designed()['menu']['cta_color']);
        $html = $this->get('/s/wear')->getContent();
        $this->assertMatchesRegularExpression('#class="[^"]*bg-accent-600 text-on-accent"\s+data-menu-cta>.*?تخفيضات الموسم#s', $html);
    }

    public function test_button_needs_a_valid_destination(): void
    {
        $this->save(['cta_on' => 1, 'cta_label' => 'عرض', 'cta_kind' => 'category', 'cta_target' => ''])->assertSessionHasErrors('menu.cta_target');
        $this->save(['cta_on' => 1, 'cta_label' => 'عرض', 'cta_kind' => 'url', 'cta_target' => 'javascript:alert(1)'])->assertSessionHasErrors('menu.cta_target');
        $this->save(['cta_on' => 1, 'cta_label' => 'عرض', 'cta_kind' => 'nope'])->assertSessionHasErrors('menu.cta_kind');
        // وجهة حُذفت لاحقًا: الزر لا يظهر
        $this->save(['cta_on' => 1, 'cta_label' => 'عرض', 'cta_kind' => 'category', 'cta_target' => $this->cat->public_id])->assertSessionHasNoErrors();
        $this->cat->update(['public_id' => 'gone123']);
        $this->assertStringNotContainsString('data-menu-cta', $this->get('/s/wear')->getContent());
    }

    public function test_side_menu_keeps_the_old_drawer(): void
    {
        $this->save(['style' => 'side', 'cta_on' => 1, 'cta_label' => 'الجديد', 'cta_kind' => 'products'])->assertSessionHasNoErrors();
        $html = $this->get('/s/wear')->getContent();
        $this->assertStringContainsString('data-menu-style="side"', $html);
        $this->assertStringNotContainsString('data-sheet-grab><div', $html);
        $this->assertStringContainsString('data-menu-cta>', $html);
    }

    public function test_design_page_shows_the_menu_settings(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'mobile', 'tab' => 'nav']))->assertOk()
            ->assertSee('data-menu-form', false)->assertSee('name="menu[cta_label]"', false)->assertSee(__('قائمة الجوال'));
    }
}
