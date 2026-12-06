<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** حد لعدد الاستعلامات في الصفحات الأساسية (يمنع رجوع N+1)، وصفحة الأصناف لا تُضمِّن كل أصناف المخزون */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function queries(string $url): int
    {
        $this->actingAs($this->owner->fresh())->get($url)->assertOk(); // الأول يملأ الكاش القصير
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner->fresh())->get($url)->assertOk();
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $n;
    }

    public function test_main_pages_stay_within_a_query_budget(): void
    {
        foreach (['dashboard' => 60, 'pos' => 25, 'invoices.index' => 25, 'products' => 50, 'reports.index' => 15] as $route => $budget) {
            $n = $this->queries(route($route));
            $this->assertLessThanOrEqual($budget, $n, "$route: $n استعلامًا");
        }
    }

    public function test_invoice_list_does_not_query_per_row(): void
    {
        $register = \App\Models\CashRegister::whereHas('openSession')->firstOrFail();
        $p = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_batches', false)->where('has_variants', false)->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $p->id], ['quantity' => 100]);
        $sell = fn () => $this->actingAs($this->owner->fresh())->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 1000]],
        ])->assertSuccessful();

        $sell();
        $before = $this->queries(route('invoices.index'));
        foreach (range(1, 8) as $i) {
            $sell();
        }
        $this->assertSame(9, Invoice::where('establishment_id', $this->owner->establishment_id)->count());
        $this->assertSame($before, $this->queries(route('invoices.index')));
    }

    public function test_product_page_loads_component_products_on_demand(): void
    {
        $p = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->orderBy('name')->firstOrFail();
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('products\\/stock-options', false)->assertDontSee('"cost":', false);
        $this->actingAs($this->owner)->getJson(route('products.stock-options'))->assertOk()
            ->assertJsonFragment(['id' => $p->id, 'name' => $p->name, 'unit' => __(Product::unitLabel($p->unit)), 'sellable' => (bool) $p->is_sellable])->assertJsonMissingPath('0.public_id');

        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other)->getJson(route('products.stock-options'))->assertJsonMissing(['id' => $p->id, 'name' => $p->name]);
        }
    }
}
