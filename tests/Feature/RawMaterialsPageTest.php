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
            ->assertSee('حليب الخامة')->assertSee('كوب الخامة')->assertSee('منظف الخامة')->assertDontSee('ماء للبيع')
            ->assertDontSee('data-peek="'.route('products.show', $latte).'"', false)
            // جدول الخامات: لا سعر بيع ولا «+ صنف»، و«تدخل في» تذكر الصنف الذي يستخدم الحليب
            ->assertSee(__('تدخل في'))->assertSee('data-used-in', false)->assertSee('لاتيه للبيع')->assertDontSee('<th class="text-end">'.__('السعر').'</th>', false)
            ->assertSee('id="dlg-material"', false)->assertSee(__('ابحث باسم الخامة أو رمزها أو الباركود'))
            // النافذة أقسام في تابات جانبية لا تمرير طويل، و«الشراء» للتكلفة اليدوية فقط
            ->assertSee('data-when="costing!=components"', false)
            ->assertSee('data-add-material', false)->assertSee('data-materials-stats', false)->assertDontSee('data-materials-hint', false)
            ->assertSee('aria-current="page"', false);
        $this->assertMatchesRegularExpression('/id="dlg-material"[^>]*data-sec-tabs\s+data-sec-side/', $this->get(route('products.materials'))->getContent());
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('products.materials'), '/').'"[^>]*class="nav-link[^"]*active/', $page->getContent());
        $this->assertSame([3, 1], [$page->viewData('summary')['products'], $page->viewData('summary')['manufactured']]);

        // فلتر نوع الخامة: غير المحدد مكوّن
        // (أسماء الخامات في قائمة مكونات النافذة أيضًا، فالفحص على صفوف الجدول)
        $names = fn (array $q) => $this->get(route('products.materials', $q))->assertOk()->viewData('products')->pluck('name')->all();
        $this->assertSame(['حليب الخامة'], $names(['kind' => 'ingredient']));
        $this->assertSame(['كوب الخامة'], $names(['kind' => 'packaging']));

        // الصنف الذي أُلغي عنه «يُباع» ينتقل إلى المواد الخام
        $water->forceFill(['is_sellable' => false])->save();
        $this->get(route('products.materials'))->assertSee('ماء للبيع');
        $this->get(route('products'))->assertDontSee('ماء للبيع');
    }

    public function test_material_dialog_creates_and_edits_only_material_fields(): void
    {
        $loc = \App\Models\Location::whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $sup = \App\Models\Party::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'مورد الألبان', 'is_supplier' => true]);
        $this->actingAs($this->owner)->post(route('products.materials.store'), [
            'name' => 'حليب طازج', 'material_kind' => 'ingredient', 'costing' => 'manual', 'unit' => 'مل', 'cost' => '0.01', 'purchase_unit' => 'كرتون', 'purchase_factor' => '12000',
            'preferred_supplier_id' => $sup->id, 'storage' => 'chilled', 'is_active' => 1, 'opening_location_id' => $loc->id, 'opening_qty' => '24000', 'reorder_level' => '6000',
        ])->assertSessionHasNoErrors()->assertSessionHas('status');
        $milk = Product::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'حليب طازج'])->firstOrFail();
        // خامة: مخزنية غير معروضة للبيع، برمز مولَّد ووحدة شراء ورصيد أول وحد طلب
        $this->assertSame(['stock', false, 'chilled', $sup->id], [$milk->type, (bool) $milk->is_sellable, $milk->storage, $milk->preferred_supplier_id]);
        $this->assertMatchesRegularExpression('/^M\d{5}$/', $milk->sku);
        $this->assertSame(['كرتون', 12000.0], [$milk->units()->first()->name, (float) $milk->units()->first()->factor]);
        $level = \DB::table('stock_levels')->where(['product_id' => $milk->id, 'location_id' => $loc->id])->first();
        $this->assertSame([24000.0, 6000.0], [(float) $level->quantity, (float) $level->reorder_level]);

        // الصفحة: النوع والمورد ووحدة الشراء في الصف، وقيمة الرصيد بالتكلفة
        $this->get(route('products.materials'))->assertOk()->assertSee('مورد الألبان')->assertSee(__('تُشترى بـ:unit (:n :base)', ['unit' => 'كرتون', 'n' => 12000, 'base' => 'مل']))->assertSee('240.00');

        // التعديل لا يلمس ما ضُبط من نافذة الصنف الكاملة (الوصف هنا)
        $milk->forceFill(['description' => 'وصف من كل الإعدادات'])->save();
        $this->put(route('products.materials.update', $milk), [
            'name' => 'حليب طازج كامل الدسم', 'sku' => $milk->sku, 'material_kind' => 'ingredient', 'costing' => 'manual', 'unit' => 'مل', 'cost' => '0.012', 'purchase_unit' => '', 'storage' => 'ambient', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $milk->refresh();
        $this->assertSame(['حليب طازج كامل الدسم', 'وصف من كل الإعدادات', null, 0], [$milk->name, $milk->description, $milk->storage, $milk->units()->count()]);

        // وحدة الشراء بلا معامل مرفوضة، وصنف البيع لا يُعدَّل من نافذة الخامة
        $this->post(route('products.materials.store'), ['name' => 'سكر', 'material_kind' => 'ingredient', 'costing' => 'manual', 'unit' => 'جرام', 'purchase_unit' => 'كيس'])->assertSessionHasErrors('purchase_factor');
        $water = $this->add('ماء معبأ', ['type' => 'stock', 'is_sellable' => 1, 'price' => 2]);
        $this->put(route('products.materials.update', $water), ['name' => 'ماء', 'material_kind' => 'ingredient', 'costing' => 'manual', 'unit' => 'حبة'])->assertStatus(422);

        // ⋮ «أمر شراء» يفتح الأمر بسطر الخامة ووحدة شرائها
        $milk->units()->create(['establishment_id' => $milk->establishment_id, 'name' => 'كرتون', 'factor' => 12000, 'is_default_purchase' => true]);
        $unit = $milk->units()->first();
        $this->get(route('purchase-orders.create', ['product' => $milk->id]))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows === [['product_id' => $milk->id, 'unit_id' => $unit->id, 'quantity' => 1]]);
    }

    public function test_material_cost_from_components(): void
    {
        $m = fn (array $p) => $this->actingAs($this->owner)->post(route('products.materials.store'), $p + ['material_kind' => 'ingredient', 'is_active' => 1])->assertSessionHasNoErrors();
        $m(['name' => 'طماطم', 'unit' => 'جرام', 'costing' => 'manual', 'cost' => '0.004']);
        $m(['name' => 'زيت', 'unit' => 'مل', 'costing' => 'manual', 'cost' => '0.01']);
        $find = fn ($n) => Product::where(['establishment_id' => $this->owner->establishment_id, 'name' => $n])->firstOrFail();
        [$tomato, $oil] = [$find('طماطم'), $find('زيت')];
        $sup = \App\Models\Party::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'مورد', 'is_supplier' => true]);

        // صلصة تُحضَّر عندنا: التكلفة مجموع المكونات لكل جرام، ولا مورد ولا وحدة شراء
        $m(['name' => 'صلصة البيتزا', 'unit' => 'جرام', 'costing' => 'components', 'cost' => '9', 'preferred_supplier_id' => $sup->id, 'purchase_unit' => 'سطل', 'purchase_factor' => '5000',
            'components' => [['component_id' => $tomato->id, 'quantity' => '0.8'], ['component_id' => $oil->id, 'quantity' => '0.05'], ['component_id' => '', 'quantity' => '']]]);
        $sauce = $find('صلصة البيتزا');
        $this->assertSame([true, false, null, 0, 0.0037], [(bool) $sauce->in_house, (bool) $sauce->is_purchasable, $sauce->preferred_supplier_id, $sauce->units()->count(), round((float) $sauce->cost, 4)]);
        $this->assertEqualsCanonicalizing([$tomato->id, $oil->id], $sauce->components()->pluck('products.id')->all());
        $this->assertSame('components', $sauce->load('components', 'units', 'barcodes')->materialValues()['costing']);
        $this->get(route('products.materials'))->assertSee('data-made-here', false)->assertSee('data-cost-components', false);

        // بلا مكوّن مرفوض، والعودة إلى «يدوية» تفصل المكونات وتعيد الشراء
        $this->post(route('products.materials.store'), ['name' => 'عجينة', 'material_kind' => 'ingredient', 'unit' => 'جرام', 'costing' => 'components', 'components' => [['component_id' => '', 'quantity' => '']]])->assertSessionHasErrors('components');
        $this->put(route('products.materials.update', $sauce), ['name' => 'صلصة البيتزا', 'material_kind' => 'ingredient', 'unit' => 'جرام', 'costing' => 'manual', 'cost' => '0.005', 'is_active' => 1])->assertSessionHasNoErrors();
        $sauce->refresh();
        $this->assertSame([false, true, 0, 0.005], [(bool) $sauce->in_house, (bool) $sauce->is_purchasable, $sauce->components()->count(), (float) $sauce->cost]);
    }

    public function test_empty_materials_page_speaks_of_materials(): void
    {
        $this->actingAs($this->owner)->get(route('products.materials'))->assertOk()
            ->assertSee(__('لا توجد خامات بعد'))->assertDontSee(__('لا توجد أصناف بعد'))->assertDontSee(__('لتبدأ البيع'));
    }

    public function test_products_page_without_materials_shows_no_hint(): void
    {
        $this->add('عصير للبيع', ['type' => 'stock', 'is_sellable' => 1, 'price' => 5]);
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('عصير للبيع')->assertDontSee('data-materials-hint', false);
        $this->get(route('products.materials'))->assertOk()->assertDontSee('عصير للبيع')->assertSee(__('المواد الخام'));
    }
}
