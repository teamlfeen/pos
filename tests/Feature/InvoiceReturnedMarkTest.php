<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Services\ReturnService;
use App\Support\InvoicePdf;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** ختم «مرتجعة» الشفاف على الفاتورة المطبوعة المرتجعة كلها أو بعضها (طلب حسن 03/12) */
class InvoiceReturnedMarkTest extends TestCase
{
    use RefreshDatabase;

    public function test_printed_invoice_carries_the_returned_stamp_only_after_a_return(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $product = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $product->update(['price' => 50]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $product->id], ['quantity' => 100]);
        $this->actingAs($owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'items' => [['product_id' => $product->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertCreated();
        $invoice = Invoice::where('kind', 'sale')->latest('id')->firstOrFail();

        $this->get(route('invoices.print', $invoice))->assertOk()->assertDontSee('data-returned-mark', false);

        $returns = app(ReturnService::class);
        $returns->create($invoice, $register, ['items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash']], $owner);
        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('data-returned-mark="partial"', false)->assertSee('مرتجعة جزئيًا');
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal', 'width' => 80]))->assertOk()->assertSee('data-returned-mark="partial"', false);

        $returns->create($invoice->fresh(), $register, ['items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash']], $owner);
        $this->assertSame('full', $invoice->fresh()->returnState());
        $this->get(route('invoices.print', $invoice))->assertOk()->assertSee('data-returned-mark="full"', false)->assertSee('RETURNED');
        // إشعار الدائن نفسه لا يحمل الختم
        $this->get(route('invoices.print', Invoice::where('kind', 'credit_note')->latest('id')->first()))->assertOk()->assertDontSee('data-returned-mark', false);
        $this->assertStringStartsWith('%PDF', InvoicePdf::render($invoice->fresh()));
    }
}
