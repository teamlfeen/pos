<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Product;
use App\Models\User;
use App\Support\ScaleBarcode;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** باركود الميزان إضافة: لا يظهر ولا يعمل إلا لمن فعّلها، وإخفاؤه لا يغيّر الأصناف الموزونة */
class ScaleAddonTest extends TestCase
{
    use RefreshDatabase;

    public function test_scale_shows_and_works_only_with_its_addon(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $est = $owner->establishment;
        $est->update(['addons' => ['promotions'], 'settings' => array_merge($est->settings ?? [], ['scale' => ['enabled' => true, 'prefix' => '2', 'plu_digits' => 5, 'mode' => 'weight']])]);
        $p = Product::create(['establishment_id' => $est->id, 'name' => 'جبن موزون', 'sku' => 'CH-KG', 'type' => 'stock', 'unit' => 'kg', 'price' => 40, 'cost' => 25, 'is_weighed' => true, 'scale_code' => '77']);

        $this->assertFalse(ScaleBarcode::settings($est->fresh())['enabled']);
        $this->actingAs($owner)->get(route('sales-policies.index'))->assertOk()->assertDontSee('باركود الميزان')->assertDontSee('name="scale[prefix]"', false);
        $this->get(route('products'))->assertOk()->assertDontSee('name="is_weighed"', false);
        $register = CashRegister::whereHas('openSession')->first();
        $this->get(route('pos', ['register' => $register->id]))->assertOk()->assertSee('"enabled":false', false);

        // تعديل الصنف بلا خانتي الميزان يُبقي وزنه ورقمه
        $this->put(route('products.update', $p), ['name' => 'جبن موزون', 'sku' => 'CH-KG', 'type' => 'stock', 'unit' => 'kg', 'price' => 42, 'cost' => 25, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame([true, '77'], [(bool) $p->fresh()->is_weighed, $p->fresh()->scale_code]);

        $est->update(['addons' => ['promotions', 'scale']]);
        $this->assertTrue(ScaleBarcode::settings($est->fresh())['enabled']);
        $this->get(route('sales-policies.index'))->assertOk()->assertSee('باركود الميزان')->assertSee('name="scale[prefix]"', false);
        $this->get(route('products'))->assertOk()->assertSee('name="is_weighed"', false);
    }
}
