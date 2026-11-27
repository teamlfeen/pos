<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosPriceCheckTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_pos_has_price_check_dialog_and_shortcut(): void
    {
        $register = CashRegister::whereHas('openSession')->first();

        $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()
            ->assertSee('id="priceDlg"', false)
            ->assertSee('F11: priceCheck', false)
            ->assertSeeInOrder(['اختصارات لوحة المفاتيح', 'مرتجع / استبدال', 'فحص السعر والتوفر']);
    }

    public function test_availability_lists_every_location_with_stock_and_reservations(): void
    {
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('sku', '!=', 'DELIVERY')->whereNull('parent_id')->where('has_variants', false)->firstOrFail();
        $locations = Location::whereHas('branch', fn ($b) => $b->where('establishment_id', $this->owner->establishment_id))->where('is_active', true)->orderBy('id')->take(2)->get();
        $this->assertCount(2, $locations);

        DB::table('stock_levels')->where('product_id', $product->id)->delete();
        DB::table('stock_levels')->insert([
            ['location_id' => $locations[0]->id, 'product_id' => $product->id, 'quantity' => 7, 'reorder_level' => 0],
            ['location_id' => $locations[1]->id, 'product_id' => $product->id, 'quantity' => 3.5, 'reorder_level' => 0],
        ]);

        $res = $this->actingAs($this->owner)->getJson(route('pos.availability', $product))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $rows = collect($res->json('locations'));
        $this->assertSame([$locations[0]->id, $locations[1]->id], $rows->pluck('location_id')->all());
        $this->assertEquals(7, $rows[0]['quantity']);
        $this->assertEquals(3.5, $rows[1]['available']);
        $this->assertSame($locations[0]->branch->name, $rows[0]['branch']);
        $this->assertEquals(10.5, $res->json('total'));
    }

    public function test_locations_without_stock_are_hidden(): void
    {
        $product = Product::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
        DB::table('stock_levels')->where('product_id', $product->id)->delete();

        $this->actingAs($this->owner)->getJson(route('pos.availability', $product))->assertOk()
            ->assertJsonPath('locations', [])->assertJsonPath('total', 0);
    }

    public function test_other_establishment_product_is_not_found(): void
    {
        $est = Establishment::first()->replicate();
        $est->save();
        $product = Product::where('establishment_id', $this->owner->establishment_id)->firstOrFail()->replicate();
        $product->establishment_id = $est->id;
        $product->save();

        $this->actingAs($this->owner)->getJson(route('pos.availability', $product))->assertNotFound();
    }

    public function test_user_without_sell_permission_is_refused(): void
    {
        $user = User::where('establishment_id', $this->owner->establishment_id)->get()->first(fn ($u) => ! $u->can('sell'));
        $this->assertNotNull($user, 'السيدر لازم يكون فيه مستخدم بدون صلاحية بيع');
        $product = Product::where('establishment_id', $this->owner->establishment_id)->firstOrFail();

        $this->actingAs($user)->getJson(route('pos.availability', $product))->assertNotFound();
    }
}
