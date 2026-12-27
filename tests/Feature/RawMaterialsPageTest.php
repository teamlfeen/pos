<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** المواد الخام في صفحة مستقلة ورابط في القائمة الجانبية (BUG-5156، طلب حسن 27/12)، و«الأصناف والمخزون» لأصناف البيع وحدها */
class RawMaterialsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مقهى المواد الخام', 'owner_name' => 'هند', 'email' => 'raw@cafe.test', 'phone' => '0501116655',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'raw@cafe.test')->first();
    }

    private function add(string $name, array $p): Product
    {
        $this->actingAs($this->owner)->post(route('products.store'), $p + ['name' => $name, 'sku' => 'S'.crc32($name), 'unit' => 'حبة', 'price' => 0, 'is_active' => 1])->assertSessionHasNoErrors();

        return Product::where(['establishment_id' => $this->owner->establishment_id, 'name' => $name])->firstOrFail();
    }

    public function test_raw_materials_have_their_own_page_and_sidebar_link(): void
    {
        $milk = $this->add('حليب الخامة', ['type' => 'stock', 'is_sellable' => 0, 'unit' => 'مل']);
        $this->add('كوب الخامة', ['type' => 'stock', 'is_sellable' => 0, 'material_kind' => 'packaging']);
        $this->add('منظف الخامة', ['type' => 'stock', 'is_sellable' => 0, 'material_kind' => 'supplies']);
        $water = $this->add('ماء للبيع', ['type' => 'stock', 'is_sellable' => 1, 'price' => 2]);
        $latte = $this->add('لاتيه للبيع', ['type' => 'made', 'price' => 15]);
        $this->put(route('products.components', $latte), ['components' => [['component_id' => $milk->id, 'quantity' => 200]]])->assertSessionHasNoErrors();

        // الأصناف والمخزون: أصناف البيع فقط، ودليل إلى صفحة الخامات بعددها
        $this->actingAs($this->owner)->get(route('products'))->assertOk()
            ->assertSee('ماء للبيع')->assertSee('لاتيه للبيع')->assertDontSee('#'.$milk->sku)->assertDontSee('منظف الخامة')
            ->assertSee('data-materials-hint', false)->assertSee(route('products.materials'), false);

        // المواد الخام: الخامات وحدها بأرقامها، وزر «+ خامة»، والرابط نشط في القائمة الجانبية
        $page = $this->get(route('products.materials'))->assertOk()
            ->assertSee('حليب الخامة')->assertSee('كوب الخامة')->assertSee('منظف الخامة')->assertDontSee('ماء للبيع')->assertDontSee('لاتيه للبيع')
            ->assertSee('data-add-material', false)->assertSee('data-materials-stats', false)->assertDontSee('data-materials-hint', false)
            ->assertSee('aria-current="page"', false);
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('products.materials'), '/').'"[^>]*class="nav-link[^"]*active/', $page->getContent());
        $this->assertSame([3, 1], [$page->viewData('summary')['products'], $page->viewData('summary')['manufactured']]);

        // فلتر نوع الخامة: غير المحدد مكوّن
        $this->get(route('products.materials', ['kind' => 'ingredient']))->assertOk()->assertSee('حليب الخامة')->assertDontSee('كوب الخامة')->assertDontSee('منظف الخامة');
        $this->get(route('products.materials', ['kind' => 'packaging']))->assertOk()->assertSee('كوب الخامة')->assertDontSee('حليب الخامة');

        // الصنف الذي أُلغي عنه «يُباع» ينتقل إلى المواد الخام
        $water->forceFill(['is_sellable' => false])->save();
        $this->get(route('products.materials'))->assertSee('ماء للبيع');
        $this->get(route('products'))->assertDontSee('ماء للبيع');
    }

    public function test_products_page_without_materials_shows_no_hint(): void
    {
        $this->add('عصير للبيع', ['type' => 'stock', 'is_sellable' => 1, 'price' => 5]);
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('عصير للبيع')->assertDontSee('data-materials-hint', false);
        $this->get(route('products.materials'))->assertOk()->assertDontSee('عصير للبيع')->assertSee(__('المواد الخام'));
    }
}
