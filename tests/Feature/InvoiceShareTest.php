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

/** رسالة الفاتورة للعميل باسم البراند والفرع مع ملف PDF مرفق، وطيّ السايد بار في نقطة البيع */
class InvoiceShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_share_message_uses_brand_and_branch_and_the_pdf_is_attached_not_linked(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $owner->establishment->update(['brand_name' => 'في آي بي']);
        $register = CashRegister::whereHas('openSession')->first();
        $product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->first();
        DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $product->id])->update(['quantity' => 50]);

        $data = $this->actingAs($owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ])->assertCreated()->json();
        $invoice = Invoice::findOrFail($data['id']);
        $lines = explode("\n", $data['share_text']);
        $message = implode("\n", array_slice($lines, 0, -1));

        $this->assertStringContainsString('في آي بي – '.$register->branch->name, $message);
        $this->assertStringNotContainsString($owner->establishment->name, $message);
        $this->assertStringNotContainsString('http', $message);
        $this->assertStringContainsString('مرفق فاتورتك رقم '.$invoice->number, $message);
        $this->assertStringContainsString('download=1', $data['download_pdf_url']);
        $this->get($data['download_pdf_url'])->assertOk()->assertHeader('content-type', 'application/pdf');

        // صفحة الفاتورة: زر الإرسال بالملف، والرسالة نفسها
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('data-wa-pdf', false)->assertSee('إرسال PDF عبر واتساب');

        // نقطة البيع تطوي السايد بار تلقائيًا، وباقي الصفحات حسب اختيار المستخدم
        $this->get(route('pos'))->assertOk()->assertSee('if (true || localStorage.navRail', false);
        $this->get(route('dashboard'))->assertOk()->assertSee('if (false || localStorage.navRail', false);
    }
}
