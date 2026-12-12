<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** وضع السائح (TAS-2716): فاتورة بلا ضريبة على السلع غير المستثناة، وإضافة تُفعّل من الإضافات */
class TouristSaleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $goods;

    private Product $food;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'manager@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->first();
        $est = $this->owner->establishment;
        $est->update(['vat_number' => $est->vat_number ?: '300000000000003', 'prices_include_vat' => true, 'addons' => ['tourist', 'promotions']]);
        DB::table('promotions')->update(['is_active' => false]);
        $pick = fn () => Product::where('establishment_id', $est->id)->where('type', 'stock')->where('branch_pricing', false)->where('track_serials', false)
            ->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')->whereNull('tax_rate_id');
        $this->goods = $pick()->first();
        $this->food = $pick()->whereKeyNot($this->goods->id)->first();
        $cat = Category::create(['establishment_id' => $est->id, 'name' => 'أغذية الاختبار']);
        $this->goods->update(['price' => 115, 'category_id' => null]);
        $this->food->update(['price' => 23, 'category_id' => $cat->id]);
        foreach ([$this->goods, $this->food] as $p) {
            DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $p->id], ['quantity' => 50]);
        }
    }

    private function sale(array $extra = [], ?array $items = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => $items ?? [['product_id' => $this->goods->id, 'quantity' => 1], ['product_id' => $this->food->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 500]],
        ] + $extra);
    }

    private function tourist(): array
    {
        return ['tourist' => ['name' => 'John Smith', 'passport' => 'ab123456', 'nationality' => 'GB']];
    }

    public function test_tourist_pays_goods_without_vat_and_excluded_items_keep_it(): void
    {
        $this->actingAs($this->owner)->put(route('tourist.update'), ['min_total' => 0, 'nationality_required' => 1, 'categories' => [$this->food->category_id]])->assertRedirect();
        $this->assertTrue((bool) $this->food->category->fresh()->tourist_excluded);

        $this->sale($this->tourist())->assertCreated();
        $inv = Invoice::with('items')->latest('id')->first();
        // السلعة 115 شاملة → 100 بلا ضريبة، والغذاء المستثنى 23 بضريبته 3
        $this->assertEquals(123.0, (float) $inv->total);
        $this->assertEquals(3.0, (float) $inv->vat);
        $goods = $inv->items->firstWhere('product_id', $this->goods->id);
        $this->assertSame('Z', $goods->tax_category);
        $this->assertSame('VATEX-SA-32', $goods->tax_exemption_code);
        $this->assertEquals(0.0, (float) $goods->vat);
        $this->assertSame('S', $inv->items->firstWhere('product_id', $this->food->id)->tax_category);
        $this->assertSame(['name' => 'John Smith', 'passport' => 'AB123456', 'nationality' => 'GB'], $inv->tourist());
        $this->assertSame('John Smith', $inv->buyer_name);

        // بلا وضع السائح: الفاتورة العادية بضريبتها
        $this->sale()->assertCreated();
        $this->assertEquals(138.0, (float) Invoice::latest('id')->first()->total);

        // الفاتورة تعرض بيانات السائح
        $this->actingAs($this->owner)->get(route('invoices.show', $inv))->assertOk()->assertSee('سائح')->assertSee('AB123456');
    }

    public function test_product_and_service_exclusions_and_validation(): void
    {
        $this->actingAs($this->owner)->post(route('tourist.products.add'), ['products' => [$this->goods->id]])->assertRedirect();
        $this->assertTrue((bool) $this->goods->fresh()->tourist_excluded);
        // كل الأصناف مستثناة → لا فاتورة سائح
        $this->sale($this->tourist(), [['product_id' => $this->goods->id, 'quantity' => 1]])->assertStatus(422)->assertJsonValidationErrors('tourist');
        $this->actingAs($this->owner)->delete(route('tourist.products.remove', $this->goods))->assertRedirect();

        // الخدمة تبقى عليها الضريبة دائمًا
        $this->food->update(['type' => 'service']);
        $this->sale($this->tourist())->assertCreated();
        $this->assertEquals(3.0, (float) Invoice::latest('id')->first()->vat);

        // البيانات الناقصة والسعودي والحد الأدنى
        $this->sale(['tourist' => ['name' => 'X', 'passport' => '']])->assertStatus(422)->assertJsonValidationErrors(['tourist.passport', 'tourist.nationality']);
        $this->sale(['tourist' => ['name' => 'X', 'passport' => 'P1', 'nationality' => 'SA']])->assertStatus(422)->assertJsonValidationErrors('tourist.nationality');
        $this->actingAs($this->owner)->put(route('tourist.update'), ['min_total' => 500, 'nationality_required' => 0])->assertRedirect();
        $this->sale(['tourist' => ['name' => 'X', 'passport' => 'P1']])->assertStatus(422)->assertJsonValidationErrors('tourist');
    }

    public function test_addon_must_be_enabled(): void
    {
        $this->actingAs($this->owner)->get(route('tourist.index'))->assertOk()->assertSee('تصنيفات تبقى عليها الضريبة');
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('id="tourBtn"', false);

        $this->owner->establishment->update(['addons' => ['promotions']]);
        $this->owner = $this->owner->fresh();
        $this->sale($this->tourist())->assertStatus(422)->assertJsonValidationErrors('tourist');
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertDontSee('id="tourBtn"', false);
        $this->actingAs($this->owner)->get(route('tourist.index'))->assertRedirect();
    }
}
