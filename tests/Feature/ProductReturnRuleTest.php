<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-3606: قاعدة الاسترجاع لكل صنف تسبق سياسة المنشأة: «لا يُسترجع»، أو «ضمان استرجاع خاص» بمدة */
class ProductReturnRuleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        $this->product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
    }

    private function sale(int $age = 0): Invoice
    {
        $this->product->update(['price' => 50]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 20]);
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertCreated()->json('id');
        $invoice = Invoice::findOrFail($id);
        $invoice->forceFill(['issued_at' => now()->subDays($age)])->save();

        return $invoice->fresh();
    }

    private function returnAs(User $user, Invoice $invoice)
    {
        return $this->actingAs($user->fresh())->postJson(route('pos.returns.store'), [
            'cash_register_id' => $this->register->id, 'invoice_id' => $invoice->id,
            'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'],
        ]);
    }

    private function saveRule(array $data)
    {
        $v = $this->product->fresh()->formValues();

        return $this->actingAs($this->owner)->from(route('products'))->put(route('products.update', $this->product), [
            'name' => $v['name'], 'sku' => $v['sku'], 'type' => 'stock', 'unit' => $v['unit'], 'price' => 50, 'is_active' => 1,
        ] + $data);
    }

    public function test_the_dialog_saves_the_rule_and_days_only_with_a_custom_guarantee(): void
    {
        $this->saveRule(['return_rule' => 'days'])->assertSessionHasErrors('return_days');
        $this->saveRule(['return_rule' => 'days', 'return_days' => 3])->assertSessionHasNoErrors();
        $this->assertSame(['days', 3], [$this->product->fresh()->return_rule, $this->product->fresh()->return_days]);
        $this->assertSame('days', $this->product->fresh()->formValues()['return_rule']);

        $this->saveRule(['return_rule' => 'none', 'return_days' => 3])->assertSessionHasNoErrors();
        $this->assertSame(['none', null], [$this->product->fresh()->return_rule, $this->product->fresh()->return_days]);

        $this->saveRule(['return_rule' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->product->fresh()->return_rule);

        // نافذة بلا الحقل (الإضافة السريعة) لا تغيّر القاعدة
        $this->product->update(['return_rule' => 'none']);
        $this->saveRule([])->assertSessionHasNoErrors();
        $this->assertSame('none', $this->product->fresh()->return_rule);

        $this->saveRule(['return_rule' => 'always'])->assertSessionHasErrors('return_rule');
    }

    public function test_a_non_returnable_item_is_refused_even_within_the_store_period(): void
    {
        $this->product->update(['return_rule' => 'none']);
        $invoice = $this->sale();

        $this->returnAs($this->cashier, $invoice)->assertUnprocessable()->assertJsonValidationErrors('invoice');
        // صاحب صلاحية الموافقة يتجاوزها
        $this->returnAs($this->owner, $invoice)->assertCreated();
    }

    public function test_a_custom_guarantee_accepts_returns_within_its_days_even_when_the_store_refuses_returns(): void
    {
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'returns'), ['enabled' => 0])->assertSessionHasNoErrors();
        $this->product->update(['return_rule' => 'days', 'return_days' => 3]);

        $this->returnAs($this->cashier, $this->sale(2))->assertCreated();
        $late = $this->returnAs($this->cashier, $this->sale(5))->assertUnprocessable();
        $this->assertStringContainsString('ضمان الاسترجاع', $late->json('errors.invoice.0'));

        // والصنف بلا قاعدة يتبع سياسة المنشأة (لا تقبل المرتجع)
        $this->product->update(['return_rule' => null, 'return_days' => null]);
        $this->returnAs($this->cashier, $this->sale())->assertUnprocessable();
    }

    public function test_the_custom_guarantee_overrides_a_longer_store_period(): void
    {
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'returns'), ['enabled' => 1, 'days' => 14])->assertSessionHasNoErrors();
        $this->product->update(['return_rule' => 'days', 'return_days' => 0]);

        $this->returnAs($this->cashier, $this->sale(0))->assertCreated();
        $this->returnAs($this->cashier, $this->sale(1))->assertUnprocessable();
    }

    public function test_the_product_dialog_shows_the_returns_section_for_every_store(): void
    {
        $this->actingAs($this->owner)->get(route('products'))->assertOk()
            ->assertSee('data-returns', false)->assertSee('name="return_rule"', false)->assertSee(__('ضمان استرجاع خاص بالصنف'));
    }
}
