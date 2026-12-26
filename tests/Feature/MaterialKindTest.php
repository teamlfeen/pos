<?php

namespace Tests\Feature;

use App\Models\ModifierOption;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** نوع الخامة (TAS-3963، طلب حسن 26/12): المكوّن في الوصفات والإضافات، والتغليف في الوصفة فقط، ومستهلكات التشغيل لا تدخل أيهما */
class MaterialKindTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مقهى الخامات', 'owner_name' => 'ريم', 'email' => 'kinds@cafe.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'kinds@cafe.test')->first();
    }

    private function add(string $sku, array $p): Product
    {
        $this->actingAs($this->owner)->post(route('products.store'), $p + ['name' => $sku, 'sku' => $sku, 'unit' => 'حبة', 'price' => 0, 'is_active' => 1])->assertSessionHasNoErrors();

        return Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => $sku])->firstOrFail();
    }

    private function group(array $options)
    {
        return $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), ['name' => 'خيارات', 'kind' => 'multiple', 'options' => $options]);
    }

    public function test_each_material_kind_is_used_only_where_it_belongs(): void
    {
        $milk = $this->add('MILK', ['type' => 'stock', 'is_sellable' => 0, 'unit' => 'مل']);
        $cup = $this->add('CUP', ['type' => 'stock', 'is_sellable' => 0, 'material_kind' => 'packaging']);
        $bigCup = $this->add('BIGCUP', ['type' => 'stock', 'is_sellable' => 0, 'material_kind' => 'packaging']);
        $soap = $this->add('SOAP', ['type' => 'stock', 'is_sellable' => 0, 'material_kind' => 'supplies']);
        // صنف معروض للبيع لا نوع خامة له، ونافذة التعديل تعرض نوع الخامة المحفوظ
        $water = $this->add('WATER', ['type' => 'stock', 'is_sellable' => 1, 'material_kind' => 'packaging', 'price' => 2]);
        $this->assertSame([null, 'packaging', 'supplies', null], [$milk->material_kind, $cup->material_kind, $soap->material_kind, $water->material_kind]);
        $this->assertSame('packaging', $cup->formValues()['material_kind']);
        $this->assertSame('ingredient', $milk->formValues()['material_kind']);

        // الوصفة: المكوّن والتغليف، ولا مستهلكات تشغيل، وقائمة المكونات في النافذة بلا المستهلكات
        $latte = $this->add('LATTE', ['type' => 'made', 'price' => 15]);
        $ids = collect($this->actingAs($this->owner)->getJson(route('products.stock-options'))->assertOk()->json())->pluck('id');
        $this->assertTrue($ids->contains($milk->id) && $ids->contains($cup->id) && ! $ids->contains($soap->id));
        $this->put(route('products.components', $latte), ['components' => [['component_id' => $milk->id, 'quantity' => 200], ['component_id' => $soap->id, 'quantity' => 1]]])
            ->assertSessionHasErrors('components');
        $this->put(route('products.components', $latte), ['components' => [['component_id' => $milk->id, 'quantity' => 200], ['component_id' => $cup->id, 'quantity' => 1]]])
            ->assertSessionHasNoErrors();
        $this->assertCount(2, $latte->fresh()->components);

        // الإضافات: المكوّن يُضاف، والتغليف لا يُضاف على الوصفة، ومستهلكات التشغيل لا تُختار
        $this->group([['name' => 'كوب إضافي', 'product_id' => $cup->id, 'quantity' => 1]])->assertSessionHasErrors('options');
        $this->group([['name' => 'منظف', 'product_id' => $soap->id, 'quantity' => 1]])->assertSessionHasErrors('options');
        $this->assertFalse(ModifierOption::whereIn('name', ['كوب إضافي', 'منظف'])->exists());
        $this->group([['name' => 'حليب إضافي', 'product_id' => $milk->id, 'quantity' => 50], ['name' => 'كوب كبير', 'product_id' => $bigCup->id, 'replaces_id' => $cup->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame([$bigCup->id, $cup->id], [ModifierOption::where('name', 'كوب كبير')->value('product_id'), ModifierOption::where('name', 'كوب كبير')->value('replaces_id')]);

        // نافذة الإضافات تعرض التغليف في مجموعته، ولا تعرض المستهلكات
        $this->get(route('restaurant.modifiers.index'))->assertOk()
            ->assertViewHas('parts', fn ($parts) => $parts->contains('id', $cup->id) && $parts->firstWhere('id', $cup->id)->materialKind() === 'packaging' && ! $parts->contains('id', $soap->id));

        // تحويل الخامة إلى صنف معروض للبيع يلغي نوعها
        $this->put(route('products.update', $cup), ['name' => 'CUP', 'sku' => 'CUP', 'type' => 'stock', 'unit' => 'حبة', 'price' => 1, 'is_active' => 1, 'is_sellable' => 1])->assertSessionHasNoErrors();
        $this->assertNull($cup->fresh()->material_kind);
    }
}
