<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Support\InvoicePdf;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** خط Cairo (خط lfeen.com): ملفات محلية، وفي الواجهة والطباعة وPDF */
class AppFontTest extends TestCase
{
    use RefreshDatabase;

    public function test_font_files_are_hosted_locally(): void
    {
        foreach (['arabic', 'latin', 'latin-ext'] as $f) {
            $this->assertFileExists(public_path("fonts/cairo/$f.woff2"));
        }
        $this->assertFileExists(resource_path('fonts/cairo/Cairo-Regular.ttf'));
        $this->assertFileExists(resource_path('fonts/cairo/Cairo-Bold.ttf'));
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString("font-family: 'Cairo'", $css);
        $this->assertStringContainsString('font-display: swap', $css);
    }

    public function test_app_and_print_pages_use_cairo(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->first();
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->first();
        DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);
        $invoice = Invoice::findOrFail($this->actingAs($owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ])->assertCreated()->json('id'));

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertSee('/fonts/cairo/arabic.woff2', false);

        $this->actingAs($owner)->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()
            ->assertSee("url('/fonts/cairo/arabic.woff2')", false)
            ->assertSee("'Cairo'", false)
            ->assertDontSee('IBM Plex', false);
    }

    public function test_pdf_embeds_cairo(): void
    {
        $pdf = InvoicePdf::fromHtml('<p>فاتورة ضريبية مبسطة</p><p><b>الإجمالي</b></p>', 'test');

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('Cairo', $pdf);
        $this->assertStringNotContainsString('XBRiyaz', $pdf);
    }
}
