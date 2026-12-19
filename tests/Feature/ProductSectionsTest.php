<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** أقسام نافذة الصنف حسب نشاط المنشأة (TAS-3048) */
class ProductSectionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    /** يجعل أنشطة المنشأة الفعّالة هي المطلوبة فقط ([mode, kind]…) */
    private function activities(array ...$acts): void
    {
        $est = $this->owner->establishment_id;
        DB::table('activities')->where('establishment_id', $est)->update(['is_active' => false]);
        foreach ($acts as [$mode, $kind]) {
            $id = Activity::where(['establishment_id' => $est, 'kind' => $kind])->value('id')
                ?? DB::table('activities')->insertGetId(['establishment_id' => $est, 'name' => $kind, 'mode' => $mode, 'kind' => $kind, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('activities')->where('id', $id)->update(['is_active' => true]);
        }
    }

    private function dialog()
    {
        return $this->actingAs($this->owner)->get(route('products'))->assertOk();
    }

    public function test_grocery_activity_sees_grocery_details_without_the_menu(): void
    {
        $this->activities(['retail', 'supermarket']);

        $this->dialog()->assertSee('name="grocery_form"', false)->assertSee('name="net_amount"', false)->assertSee('name="nutrition_energy"', false)
            ->assertSee('name="allergens[]"', false)->assertSee('id="videoBox"', false)
            ->assertDontSee('name="menu_form"', false)->assertDontSee('name="allergens_form"', false);
    }

    public function test_electronics_store_sees_neither_grocery_nor_menu(): void
    {
        $this->activities(['retail', 'electronics']);

        $this->dialog()->assertDontSee('name="grocery_form"', false)->assertDontSee('name="net_amount"', false)
            ->assertDontSee('name="allergens[]"', false)->assertDontSee('name="menu_form"', false)
            ->assertSee('name="store_form"', false)->assertSee('id="videoBox"', false); // الفيديو في قسم المتجر
    }

    public function test_restaurant_sees_the_menu_with_allergens_and_no_grocery_details(): void
    {
        $this->activities(['restaurant', 'cafe']);

        $this->dialog()->assertSee('name="menu_form"', false)->assertSee('name="calories"', false)
            ->assertSee('name="allergens_form"', false)->assertSee('name="allergens[]"', false)
            ->assertDontSee('name="grocery_form"', false)->assertDontSee('name="net_amount"', false)->assertDontSee('name="nutrition_energy"', false);
    }

    public function test_restaurant_with_a_grocery_activity_sees_both(): void
    {
        $this->activities(['restaurant', 'cafe'], ['retail', 'minimarket']);

        $this->dialog()->assertSee('name="menu_form"', false)->assertSee('name="grocery_form"', false)
            ->assertDontSee('name="allergens_form"', false); // المسببات في قسم البقالة مرة واحدة
    }

    public function test_hidden_sections_keep_saved_values(): void
    {
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $product->forceFill(['allergens' => ['milk'], 'net_amount' => 500, 'net_unit' => 'g', 'pack_count' => 6, 'nutrition' => ['energy' => 520], 'menu_tags' => ['new'], 'calories' => 300])->save();
        $values = collect($product->load('units', 'barcodes', 'branchPrices', 'components')->formValues())
            ->only(['name', 'name_en', 'sku', 'type', 'unit', 'price', 'cost', 'category_id'])->all();

        // نشاط بلا قسم بقالة ولا منيو: الحفظ لا يمسح شيئًا
        $this->actingAs($this->owner)->put(route('products.update', $product), $values + ['is_active' => 1])->assertSessionHasNoErrors();
        $p = $product->refresh();
        $this->assertSame(['milk'], $p->allergens);
        $this->assertEquals(6, $p->pack_count);
        $this->assertEquals(['energy' => 520], $p->nutrition);
        $this->assertSame(['new'], $p->menu_tags);
        $this->assertEquals(300, $p->calories);

        // المطعم: المسببات من قسم قائمة الطعام، وتفاصيل البقالة باقية
        $this->put(route('products.update', $product), $values + ['is_active' => 1, 'menu_form' => 1, 'menu_tags' => ['new'], 'allergens_form' => 1, 'allergens' => ['gluten', 'eggs']])->assertSessionHasNoErrors();
        $p = $product->refresh();
        $this->assertSame(['gluten', 'eggs'], $p->allergens);
        $this->assertEquals(500, $p->net_amount);
        $this->assertEquals(['energy' => 520], $p->nutrition);
    }
}
