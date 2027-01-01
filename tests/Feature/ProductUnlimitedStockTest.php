<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «كمية غير محدودة» للصنف الجاهز (TAS-3771): يُباع بلا رصيد ولا فحص كمية، ويبقى «جاهزًا» لا «يُحضَّر عندنا» */
class ProductUnlimitedStockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        DB::table('promotions')->update(['is_active' => false]);
    }

    private function form(array $more = []): array
    {
        return $more + ['name' => 'عطر من المورد', 'sku' => 'SUP-OUD', 'type' => 'stock', 'unit' => 'حبة', 'price' => 115, 'cost' => 60, 'is_active' => 1, 'unlimited_stock' => 1];
    }

    public function test_ready_product_with_unlimited_quantity_sells_in_pos_and_store_without_stock(): void
    {
        $this->actingAs($this->owner)->post(route('products.store'), $this->form())->assertSessionHasNoErrors();
        $p = Product::where('establishment_id', $this->owner->establishment_id)->where('sku', 'SUP-OUD')->firstOrFail();
        $this->assertSame(['stock', false, true, false], [$p->type, (bool) $p->in_house, $p->unlimited_stock, $p->isStocked()]);
        $this->assertTrue($p->formValues()['unlimited_stock']);
        $this->get(route('products'))->assertOk()->assertSee('كمية غير محدودة');

        // البيع بلا رصيد ولا حركة مخزون
        $this->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 3]], 'payments' => [['method' => 'cash', 'amount' => 345]]])->assertSuccessful();
        $this->assertDatabaseMissing('stock_movements', ['product_id' => $p->id]);
        $this->assertSame(0, DB::table('stock_levels')->where('product_id', $p->id)->where('quantity', '<>', 0)->count());

        // المتجر: متاح ويُضاف إلى السلة، لا «نفدت الكمية»
        $store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'unl-shop', 'name' => 'متجر المورد', 'is_active' => true, 'pickup' => true]);
        $page = $this->get(route('store.product', [$store->slug, $p->public_id], false))->assertOk();
        $this->assertMatchesRegularExpression('~<div id="buyBar"[^>]*class="buy-bar[^"]*"~', $page->getContent());
        $this->assertDoesNotMatchRegularExpression('~<div id="buyBar"[^>]*class="[^"]*bb-out~', $page->getContent());

        // إلغاؤه يعيده صنفًا برصيد
        $this->put(route('products.update', $p), $this->form(['unlimited_stock' => 0]))->assertSessionHasNoErrors();
        $this->assertTrue($p->fresh()->isStocked());
        $this->assertMatchesRegularExpression('~<div id="buyBar"[^>]*class="[^"]*bb-out~', $this->get(route('store.product', [$store->slug, $p->public_id], false))->getContent());
    }

    public function test_only_ready_products_keep_the_option(): void
    {
        $this->actingAs($this->owner)->post(route('products.store'), $this->form(['type' => 'made', 'track_stock' => 1]))->assertSessionHasNoErrors();
        $p = Product::where('establishment_id', $this->owner->establishment_id)->where('sku', 'SUP-OUD')->firstOrFail();
        $this->assertSame(['stock', true, false, true], [$p->type, (bool) $p->in_house, $p->unlimited_stock, $p->isStocked()]);

        $p->update(['unlimited_stock' => true, 'in_house' => false]);
        $this->put(route('products.update', $p), $this->form(['type' => 'service', 'unlimited_stock' => 1]))->assertSessionHasNoErrors();
        $this->assertFalse($p->fresh()->unlimited_stock);
    }
}
