<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Support\MenuDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** «اصنع علبتك» في المنيو (TAS-4283): أصناف قسم واحد على سير المخبز، والوعاء علبة كوكيز، والعلبة تُضاف إلى سلة المنيو */
class MenuBuilderBlockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private Category $cookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مخبز العلب', 'owner_name' => 'سالم', 'email' => 'box@cookies.test', 'phone' => '0501112388',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'box@cookies.test')->first();
        $est = $this->owner->establishment_id;
        $this->branch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est))->first()->branch;
        $this->cookies = Category::create(['establishment_id' => $est, 'name' => 'كوكيز طازج', 'name_en' => 'Fresh cookies']);
        $packs = Category::create(['establishment_id' => $est, 'name' => 'بكجات']);
        $this->actingAs($this->owner);
        foreach ([['كوكيز ريد فلفت', 'RV', 7, $this->cookies], ['كوكيز ماتشا', 'MT', 6, $this->cookies], ['كوكيز بالصوص', 'SC', 8, $this->cookies], ['بكج مفرزن', 'PK', 47, $packs]] as [$name, $sku, $price, $cat]) {
            $this->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'service', 'unit' => 'حبة', 'price' => $price, 'is_active' => 1, 'category_id' => $cat->id])->assertSessionHasNoErrors();
        }
        auth()->logout();
        // الصوص إجباري: لا يُضاف مباشرة فلا يظهر على السير
        $sauce = ModifierGroup::create(['establishment_id' => $est, 'name' => 'الصوص', 'min_select' => 1, 'max_select' => 1, 'is_active' => true]);
        $sauce->options()->create(['name' => 'نوتيلا', 'price' => 0]);
        Product::where(['establishment_id' => $est, 'sku' => 'SC'])->first()->modifierGroups()->attach($sauce->id);
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function form(array $over = []): array
    {
        $d = MenuDesign::preset('classic');

        return array_replace_recursive([
            'template' => $d['template'], 'mode' => $d['mode'], 'font' => $d['font'], 'font_head' => $d['font_head'], 'radius' => $d['radius'], 'shadow' => $d['shadow'],
            'cats' => $d['cats'], 'items' => $d['items'],
            'light' => collect($d['light'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'dark' => collect($d['dark'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'cover' => ['on' => 0, 'logo' => 1, 'height' => 'md', 'overlay' => 40],
            'show' => array_map('intval', $d['show']), 'badges' => array_map('intval', $d['badges']),
        ], $over);
    }

    private function menu(string $query = '')
    {
        return $this->followingRedirects()->get(route('branch.menu', $this->branch->fresh()->menu_token ?: tap($this->branch)->renewMenuToken()->menu_token).$query)->assertOk();
    }

    private function sku(string $sku): int
    {
        return Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => $sku])->value('id');
    }

    public function test_block_is_hidden_until_a_category_is_picked_and_joins_saved_orders(): void
    {
        $d = MenuDesign::defaults($this->owner->establishment);
        $this->assertNull($d['builder']['category']);
        $this->assertSame(['cookie', 'belt'], [$d['builder']['shape'], $d['builder']['stage']]);
        // ترتيب محفوظ قبل الكتلة: تُدرج قبل «شبكة الأقسام» كما في الترتيب الافتراضي
        $order = MenuDesign::clean(['order' => ['menu', 'offers', 'cats']])['order'];
        $this->assertSame(['menu', 'offers', 'builder', 'cats'], array_values(array_intersect($order, ['menu', 'offers', 'builder', 'cats'])));
        $this->menu()->assertDontSee('data-menu-builder', false);
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->assertSee('name="builder[category]"', false)->assertSee('علبة كوكيز بفواصل وغطاء شفاف')->assertSee('سير مخبز يدور فوق الوعاء');
    }

    public function test_conveyor_shows_only_direct_items_of_the_category_with_the_cookie_box(): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['builder' => ['category' => $this->cookies->id, 'title' => 'اصنع علبة الكوكيز', 'title_en' => 'Build your cookie box',
            'text' => 'اسحب الكوكيز إلى العلبة', 'shape' => 'cookie', 'stage' => 'belt', 'slots' => 4, 'till' => 'receipt', 'fill' => 'any']]))->assertSessionHasNoErrors();
        auth()->logout();
        $d = MenuDesign::defaults($this->owner->establishment->fresh())['builder'];
        $this->assertSame([$this->cookies->id, 'cookie', 'belt', 4, 'receipt', 'any'], [$d['category'], $d['shape'], $d['stage'], $d['slots'], $d['till'], $d['fill']]);

        $html = $this->menu()->assertSee('data-menu-builder', false)->assertSee('data-bk-belt', false)->assertSee('class="bk-ck"', false)
            ->assertSee('اصنع علبة الكوكيز')->assertSee('اسحب الكوكيز إلى العلبة')->assertSee('data-slots="4"', false)->assertSee('data-fill="any"', false)
            ->assertSee('data-note="ضمن «اصنع علبة الكوكيز»"', false)->assertSee('window.Cart = {', false)->getContent();
        // الصنف بإضافة إجبارية، وصنف القسم الآخر، لا يظهران على السير
        $this->assertStringContainsString('data-bk-item="'.$this->sku('RV').'"', $html);
        $this->assertStringContainsString('data-bk-item="'.$this->sku('MT').'"', $html);
        $this->assertStringNotContainsString('data-bk-item="'.$this->sku('SC').'"', $html);
        $this->assertStringNotContainsString('data-bk-item="'.$this->sku('PK').'"', $html);
        $this->menu('?lang=en')->assertSee('Build your cookie box');
    }

    public function test_validation_rejects_another_establishments_category_and_unknown_shapes(): void
    {
        $other = Category::where('establishment_id', '!=', $this->owner->establishment_id)->value('id');
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['builder' => ['category' => $other ?: 999999, 'shape' => 'barrel', 'stage' => 'rocket', 'slots' => 7]]))
            ->assertSessionHasErrors(['builder.category', 'builder.shape', 'builder.stage', 'builder.slots']);
        // التصميم المحفوظ يرفض القيم المجهولة أيضًا
        $d = MenuDesign::clean(['builder' => ['category' => 'x', 'shape' => 'barrel', 'stage' => 'rocket', 'slots' => 7]])['builder'];
        $this->assertSame([null, 'cookie', 'belt', 6], [$d['category'], $d['shape'], $d['stage'], $d['slots']]);
    }
}
