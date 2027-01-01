<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** نافذة الصنف في المنيو (TAS-3642): المشاركة، والسعرات، ومسببات الحساسية، والحقائق الغذائية لكل حصة يدخلها التاجر */
class MenuItemFactsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private Product $sandwich;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الحقائق', 'owner_name' => 'سالم', 'email' => 'facts@food.test', 'phone' => '0501113642',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'facts@food.test')->first();
        $est = $this->owner->establishment_id;
        $this->branch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est))->first()->branch;
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'ساندويش الفرنسي', 'sku' => 'FR1', 'type' => 'service', 'unit' => 'حبة', 'price' => 32, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->sandwich = Product::where(['establishment_id' => $est, 'sku' => 'FR1'])->firstOrFail();
    }

    private function values(): array
    {
        return collect($this->sandwich->load('units', 'barcodes', 'branchPrices', 'components')->formValues())
            ->only(['name', 'name_en', 'sku', 'type', 'unit', 'price', 'cost', 'category_id'])->all() + ['is_active' => 1];
    }

    /** النص كما يكتبه @js داخل JSON.parse: علامات التنصيص \u0022 والعربية كما هي */
    private static function js(mixed $v): string
    {
        return str_replace('"', '\u0022', json_encode($v, JSON_UNESCAPED_UNICODE));
    }

    private function menu()
    {
        return $this->get(route('branch.menu', $this->branch->fresh()->menu_token ?: tap($this->branch)->renewMenuToken()->menu_token))->assertOk();
    }

    public function test_restaurant_item_dialog_has_nutrition_facts_per_serving(): void
    {
        $this->get(route('products'))->assertOk()->assertSee('name="nutrition_form"', false)
            ->assertSee('name="nutrition_trans"', false)->assertSee('name="nutrition_cholesterol"', false)->assertSee('name="nutrition_sodium"', false)
            ->assertSee('name="nutrition_added_sugars"', false)->assertSee('name="nutrition_caffeine"', false)
            ->assertDontSee('name="nutrition_energy"', false) // السعرات من حقلها في قسم المنيو
            ->assertSee(__('الحقائق الغذائية لكل حصة (اختياري)'));
    }

    public function test_saving_facts_from_the_menu_section_keeps_grocery_energy_and_clears_when_emptied(): void
    {
        $this->sandwich->forceFill(['nutrition' => ['energy' => 410]])->save();

        $this->put(route('products.update', $this->sandwich), $this->values() + ['menu_form' => 1, 'calories' => 20, 'allergens_form' => 1, 'allergens' => ['gluten', 'sesame'],
            'nutrition_form' => 1, 'nutrition_fat' => '12.5', 'nutrition_trans' => '0', 'nutrition_sodium' => 640, 'nutrition_caffeine' => '', 'nutrition_protein' => 18])->assertSessionHasNoErrors();
        $p = $this->sandwich->refresh();
        $this->assertSame(['gluten', 'sesame'], $p->allergens);
        $this->assertEquals(20, $p->calories);
        $this->assertEquals(['energy' => 410, 'fat' => 12.5, 'trans' => 0, 'sodium' => 640, 'protein' => 18], $p->nutrition);
        $this->assertSame(['ملغ', 'غ'], [collect($p->nutritionRows())->firstWhere('code', 'sodium')['unit'], collect($p->nutritionRows())->firstWhere('code', 'fat')['unit']]);

        // بلا قسم الحقائق في الطلب تبقى كما هي، وتفريغ الحقول يمسحها (عدا الطاقة)
        $this->put(route('products.update', $this->sandwich), $this->values())->assertSessionHasNoErrors();
        $this->assertEquals(640, $this->sandwich->refresh()->nutrition['sodium']);
        $this->put(route('products.update', $this->sandwich), $this->values() + ['nutrition_form' => 1])->assertSessionHasNoErrors();
        $this->assertEquals(['energy' => 410], $this->sandwich->refresh()->nutrition);
        $this->sandwich->forceFill(['nutrition' => null])->save();
        $this->put(route('products.update', $this->sandwich), $this->values() + ['nutrition_form' => 1])->assertSessionHasNoErrors();
        $this->assertNull($this->sandwich->refresh()->nutrition);

        $this->put(route('products.update', $this->sandwich), $this->values() + ['nutrition_form' => 1, 'nutrition_sodium' => -5])->assertSessionHasErrors('nutrition_sodium');
    }

    public function test_menu_item_carries_facts_and_the_dialog_offers_share_and_the_facts_line(): void
    {
        $this->sandwich->forceFill(['calories' => 20, 'allergens' => ['gluten'], 'nutrition' => ['fat' => 0, 'cholesterol' => 15, 'caffeine' => 0]])->save();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');

        $res = $this->menu()->assertSee('id="mShare"', false)->assertSee('data-gal-close', false)->assertSee('id="mFacts"', false)
            ->assertSee(__('مشاركة الصنف'))->assertSee(self::js(__('لكل حصة')), false)
            ->assertSee(self::js(__('الحساسية')), false)->assertSee(self::js(__('اختيار واحد')), false);
        $html = $res->getContent();
        $this->assertStringContainsString('\u0022cal\u0022:20', $html);
        $this->assertStringContainsString('\u0022allergens\u0022:[\u0022gluten\u0022]', $html);
        $this->assertStringContainsString(self::js(['code' => 'cholesterol', 'name' => 'الكوليسترول', 'value' => 15, 'unit' => 'ملغ']), $html);
        // الصفر قيمة مكتوبة تظهر في الجدول
        $this->assertStringContainsString(self::js(['code' => 'caffeine', 'name' => 'الكافيين', 'value' => 0, 'unit' => 'ملغ']), $html);

        // صنف بلا حقائق: لا مفاتيح لها في بياناته فلا يظهر سطرها
        $this->sandwich->forceFill(['allergens' => null, 'nutrition' => null])->save();
        $html = $this->menu()->getContent();
        $this->assertStringNotContainsString('\u0022code\u0022:\u0022cholesterol\u0022', $html);
        $this->assertStringNotContainsString('\u0022allergens\u0022:[\u0022gluten\u0022]', $html);
    }

    public function test_english_menu_labels(): void
    {
        $this->sandwich->forceFill(['nutrition' => ['sodium' => 640]])->save();
        auth()->logout();

        $res = $this->withHeader('Accept-Language', 'en')->menu()->assertSee('Share item');
        foreach (['Nutrition facts', 'Allergies', 'Per serving', 'Choose one', 'Item link copied'] as $t) {
            $res->assertSee(self::js($t), false);
        }
        $this->assertStringContainsString(self::js(['code' => 'sodium', 'name' => 'Sodium', 'value' => 640, 'unit' => 'mg']), $res->getContent());
    }
}
