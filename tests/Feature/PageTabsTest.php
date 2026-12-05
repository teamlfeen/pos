<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageTabsTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_page_and_product_dialog_use_tabs(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $reg = \App\Models\CashRegister::whereHas('openSession')->whereIn('branch_id', $owner->branchIds())->first();
        $p = \App\Models\Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        \Illuminate\Support\Facades\DB::table('stock_levels')->updateOrInsert(['location_id' => $reg->location_id, 'product_id' => $p->id], ['quantity' => 50]);
        $this->actingAs($owner)->postJson(route('pos.store'), ['cash_register_id' => $reg->id, 'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 99999]]])->assertCreated();

        $inv = Invoice::where('kind', 'sale')->latest('id')->firstOrFail();
        $this->get(route('invoices.show', $inv))->assertOk()->assertSee('data-tabs="invoice"', false)
            ->assertSee('data-panel="zatca"', false)->assertSee('data-invoice-payments', false)->assertSee('id="dlg-return"', false);
        $this->get(route('products'))->assertOk()->assertSee('data-sec-tabs', false);
    }
}
