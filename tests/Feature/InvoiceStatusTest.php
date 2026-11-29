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

class InvoiceStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_badge_partial_then_full_return_hides_the_return_button_and_print_menu(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->where('price', '>', 0)->first();
        DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);
        $invoice = Invoice::find($this->actingAs($owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'items' => [['product_id' => $product->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => 100000]],
        ])->assertCreated()->json('id'));
        $item = $invoice->items()->first();

        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('مدفوعة')->assertSee('data-menu', false)->assertSee('مرتجع (إشعار دائن)');
        $return = fn () => $this->post(route('invoices.returns', $invoice), ['cash_register_id' => $register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'], 'reason' => 'إرجاع'])->assertSessionHasNoErrors();
        $return();
        $this->assertSame('partial', $invoice->fresh()->returnState());
        $this->get(route('invoices.show', $invoice))->assertSee('مرتجعة جزئيًا')->assertSee('مرتجع (إشعار دائن)');
        // النافذة المنبثقة من قائمة الفواتير: الشارة ومرتجعاتها
        $note = Invoice::where('original_invoice_id', $invoice->id)->firstOrFail();
        $this->get(route('invoices.show', $invoice), ['X-Peek' => '1'])->assertOk()->assertSee('مرتجعة جزئيًا')->assertSee('المرتجعات')->assertSee($note->number)->assertSee('الصافي بعد المرتجعات');
        $return();
        $this->get(route('invoices.show', $invoice), ['X-Peek' => '1'])->assertOk()->assertSee('مرتجعة بالكامل');
        $this->assertSame('full', $invoice->fresh()->returnState());
        $this->get(route('invoices.show', $invoice))->assertSee('مرتجعة بالكامل')->assertDontSee('مرتجع (إشعار دائن)');
        $this->get(route('invoices.index'))->assertOk()->assertSee('مرتجعة بالكامل');
    }
}
