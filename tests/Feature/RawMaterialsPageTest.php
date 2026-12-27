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

    public function test_material_dialog_creates_and_edits_only_material_fields(): void
    {
        $loc = \App\Models\Location::whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $sup = \App\Models\Party::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'مورد الألبان', 'is_supplier' => true]);
        $this->actingAs($this->owner)->post(route('products.materials.store'), [
            'name' => 'حليب طازج', 'material_kind' => 'ingredient', 'unit' => 'مل', 'cost' => '0.01', 'purchase_unit' => 'كرتون', 'purchase_factor' => '12000',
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
            'name' => 'حليب طازج كامل الدسم', 'sku' => $milk->sku, 'material_kind' => 'ingredient', 'unit' => 'مل', 'cost' => '0.012', 'purchase_unit' => '', 'storage' => 'ambient', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $milk->refresh();
        $this->assertSame(['حليب طازج كامل الدسم', 'وصف من كل الإعدادات', null, 0], [$milk->name, $milk->description, $milk->storage, $milk->units()->count()]);

        // وحدة الشراء بلا معامل مرفوضة، وصنف البيع لا يُعدَّل من نافذة الخامة
        $this->post(route('products.materials.store'), ['name' => 'سكر', 'material_kind' => 'ingredient', 'unit' => 'جرام', 'purchase_unit' => 'كيس'])->assertSessionHasErrors('purchase_factor');
        $water = $this->add('ماء معبأ', ['type' => 'stock', 'is_sellable' => 1, 'price' => 2]);
        $this->put(route('products.materials.update', $water), ['name' => 'ماء', 'material_kind' => 'ingredient', 'unit' => 'حبة'])->assertStatus(422);

        // ⋮ «أمر شراء» يفتح الأمر بسطر الخامة ووحدة شرائها
        $milk->units()->create(['establishment_id' => $milk->establishment_id, 'name' => 'كرتون', 'factor' => 12000, 'is_default_purchase' => true]);
        $unit = $milk->units()->first();
        $this->get(route('purchase-orders.create', ['product' => $milk->id]))->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows === [['product_id' => $milk->id, 'unit_id' => $unit->id, 'quantity' => 1]]);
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
