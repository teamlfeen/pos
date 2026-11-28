<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Support\Tafqeet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** فاتورة A4 ثنائية اللغة: البائع والمشتري، والجدول، والإجمالي بالحروف، والنص النظامي، وPDF والرابط العام */
class InvoiceA4Test extends TestCase
{
    use RefreshDatabase;

    private function sell(?Party $party): Invoice
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->first();
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->first();
        DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);
        $party?->forceFill(['establishment_id' => $owner->establishment_id])->save();
        $total = round((float) $product->price * 2, 2);
        $id = $this->actingAs($owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'party_id' => $party?->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => $total + 100]],
        ])->assertCreated()->json('id');

        return Invoice::findOrFail($id);
    }

    public function test_a4_invoice_is_bilingual_with_seller_buyer_totals_in_words_and_legal_note(): void
    {
        $company = new Party(['kind' => 'company', 'name' => 'شركة الاختبار للمقاولات', 'code' => 'C-A4', 'is_customer' => true, 'vat_number' => '310000000000003', 'cr_number' => '1010334455']);
        $invoice = $this->sell($company);

        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()
            ->assertSee('البائع')->assertSee('Seller')->assertSee('المشتري')->assertSee('Buyer')
            ->assertSee($invoice->number)->assertSee($invoice->establishment->vat_number)->assertSee('شركة الاختبار للمقاولات')->assertSee('310000000000003')
            ->assertSee('Taxable')->assertSee('الإجمالي شامل الضريبة')->assertSee('Total incl. VAT')
            ->assertSee(Tafqeet::sar((float) $invoice->total))
            ->assertSee('للمادة 53')->assertSee('Article 53');

        $pdf = $this->get(route('invoices.pdf', $invoice))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_public_link_shows_simplified_invoice_for_walk_in_customer(): void
    {
        $invoice = $this->sell(null);
        $this->assertSame('simplified', $invoice->type);

        auth()->logout();
        $this->get(route('invoices.public', $invoice->public_token))->assertOk()
            ->assertSee('فاتورة ضريبية مبسطة')->assertSee('Simplified Tax Invoice')->assertSee('This simplified tax invoice')
            ->assertSee('عميل نقدي');
    }
}
