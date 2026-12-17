<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Location $warehouse;

    private Party $supplier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->first();
        $this->warehouse = Location::where('branch_id', $register->branch_id)->where('type', 'warehouse')->first();
        $this->supplier = Party::where('is_supplier', true)->first();
        $this->product = Product::where('type', 'stock')->first();
    }

    private function stock(): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $this->warehouse->id, 'product_id' => $this->product->id])->value('quantity');
    }

    /** شراء 10 × 50 آجل (575 شامل الضريبة) */
    private function purchase(): Purchase
    {
        $this->actingAs($this->owner)->post(route('purchases.store'), [
            'party_id' => $this->supplier->id, 'location_id' => $this->warehouse->id, 'supplier_invoice_number' => 'SUP-77',
            'items' => [['product_id' => $this->product->id, 'quantity' => 10, 'unit_cost' => 50]],
        ])->assertSessionHasNoErrors();

        return Purchase::where('kind', 'purchase')->latest('id')->first();
    }

    public function test_returning_a_line_in_parts_returns_its_whole_total_to_the_supplier(): void
    {
        // 3 × 33.3333 = 100 + 15 ضريبة: مردودها وحدة وحدة = 115 كاملة، لا 3 × 38.33
        $this->actingAs($this->owner)->post(route('purchases.store'), [
            'party_id' => $this->supplier->id, 'location_id' => $this->warehouse->id, 'supplier_invoice_number' => 'SUP-78',
            'items' => [['product_id' => $this->product->id, 'quantity' => 3, 'unit_cost' => 33.3333]],
        ])->assertSessionHasNoErrors();
        $purchase = Purchase::where('kind', 'purchase')->latest('id')->first();
        $balance = (float) $this->supplier->fresh()->balance;
        foreach (range(1, 3) as $i) {
            $this->post(route('purchases.returns', $purchase), ['lines' => [$purchase->items->first()->id => 1], 'reason' => 'damaged', 'refund_method' => 'credit'])
                ->assertSessionHasNoErrors();
        }
        $returns = Purchase::where('original_purchase_id', $purchase->id)->get();

        $this->assertEqualsWithDelta(115, $returns->sum('total'), 0.001);
        $this->assertEqualsWithDelta(15, $returns->sum('vat'), 0.001);
        $this->assertEqualsWithDelta(100, $returns->sum('subtotal'), 0.001);
        $this->assertEqualsWithDelta($balance + 115, (float) $this->supplier->fresh()->balance, 0.001);
    }

    public function test_return_on_credit_deducts_stock_and_reduces_supplier_due(): void
    {
        $purchase = $this->purchase();
        $item = $purchase->items->first();
        $stock = $this->stock();
        $balance = (float) $this->supplier->fresh()->balance;

        $this->get(route('purchases.show', $purchase))->assertOk()->assertSee('مردود مشتريات')->assertSee('SUP-77');
        $this->post(route('purchases.returns', $purchase), ['lines' => [$item->id => 4], 'reason' => 'damaged', 'refund_method' => 'credit', 'supplier_reference' => 'CN-5'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $return = Purchase::where('kind', 'purchase_return')->latest('id')->first();
        $this->assertStringStartsWith('PR-', $return->number);
        $this->assertSame($purchase->id, $return->original_purchase_id);
        $this->assertEqualsWithDelta(230, (float) $return->total, 0.001); // 4 × 50 + 15%
        $this->assertEqualsWithDelta(30, (float) $return->vat, 0.001);
        $this->assertSame($stock - 4, $this->stock());
        $this->assertEqualsWithDelta($balance + 230, (float) $this->supplier->fresh()->balance, 0.001);
        $this->assertSame('credit', $return->payment_status);

        // المتبقي 6 فقط
        $this->post(route('purchases.returns', $purchase), ['lines' => [$item->id => 7], 'reason' => 'excess', 'refund_method' => 'credit'])->assertSessionHasErrors('lines');
        $this->assertEquals([$item->id => 4.0], $purchase->returnedQuantities());

        $this->get(route('purchases.show', $return))->assertOk()->assertSee($purchase->number)->assertSee('تالف');
        $this->get(route('purchases.voucher', $return))->assertOk()->assertSee('إشعار مردود مشتريات')->assertSee('CN-5');
        $this->get(route('purchases.voucher', $purchase))->assertOk()->assertSee('فاتورة مشتريات');
        // مستحق الموردين في القائمة ينقص بمرتجع الرصيد
        $this->get(route('purchases.index', ['q' => $return->number]))->assertOk()->assertSee($return->number);
        $due = $this->get(route('purchases.index'))->viewData('stats')['due'];
        $this->assertGreaterThanOrEqual(0, $due);
        // لا مردود من مردود
        $this->post(route('purchases.returns', $return), ['lines' => [$return->items->first()->id => 1], 'reason' => 'other', 'refund_method' => 'credit'])->assertSessionHasErrors('lines');
    }

    public function test_cash_and_transfer_refunds_post_money_in(): void
    {
        $purchase = $this->purchase();
        $item = $purchase->items->first();
        $register = CashRegister::where('branch_id', $this->warehouse->branch_id)->first();
        $cashBefore = (float) $register->cashAccount->balance;

        $this->post(route('purchases.returns', $purchase), ['lines' => [$item->id => 2], 'reason' => 'wrong', 'refund_method' => 'cash', 'cash_register_id' => $register->id])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta($cashBefore + 115, (float) $register->cashAccount->fresh()->balance, 0.001);
        $m = CashMovement::where('source_type', 'purchase')->latest('id')->first();
        $this->assertSame('in', $m->direction);
        $this->assertSame('purchase', $m->category);

        $bank = FinancialAccount::where('type', 'bank')->first();
        $bankBefore = (float) $bank->balance;
        $this->post(route('purchases.returns', $purchase), ['lines' => [$item->id => 1], 'reason' => 'quality', 'refund_method' => 'transfer', 'financial_account_id' => $bank->id, 'reference' => 'TRX-9'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta($bankBefore + 57.5, (float) $bank->fresh()->balance, 0.001);
        $this->post(route('purchases.returns', $purchase), ['lines' => [$item->id => 1], 'reason' => 'quality', 'refund_method' => 'transfer'])->assertSessionHasErrors('financial_account_id');
    }

    public function test_return_cannot_exceed_stock_and_cashier_is_forbidden(): void
    {
        $purchase = $this->purchase();
        $item = $purchase->items->first();
        DB::table('stock_levels')->where(['location_id' => $this->warehouse->id, 'product_id' => $this->product->id])->update(['quantity' => 3]);
        $this->post(route('purchases.returns', $purchase), ['lines' => [$item->id => 5], 'reason' => 'excess', 'refund_method' => 'credit'])->assertSessionHasErrors('items');
        $this->assertSame(0, Purchase::where('kind', 'purchase_return')->count());

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('purchases.show', $purchase))->assertForbidden();
        $this->actingAs($cashier)->post(route('purchases.returns', $purchase), ['lines' => [$item->id => 1], 'reason' => 'other', 'refund_method' => 'credit'])->assertForbidden();
    }
}
