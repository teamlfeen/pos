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

/** وصف الصنف تحت اسمه: في نقطة البيع والفاتورة (يُحفظ وقت البيع) */
class ItemDescriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_description_is_kept_on_the_invoice_line_and_printed(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'manager@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->whereIn('branch_id', $user->branchIds())->first();
        $product = Product::where('establishment_id', $user->establishment_id)->where('type', 'stock')->where('track_serials', false)
            ->where('track_batches', false)->where('has_variants', false)->first();
        $product->update(['description' => "شريط مزدوج الجوانب\nللتثبيت الدائم"]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $product->id], ['quantity' => 50]);

        $this->actingAs($user)->get(route('pos', ['register' => $register->id]))->assertOk()->assertSee(trim(json_encode('شريط مزدوج الجوانب'), '"'), false); // بيانات الشاشة JSON

        $this->postJson(route('pos.store'), ['cash_register_id' => $register->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 9999]]])->assertCreated();
        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertSame("شريط مزدوج الجوانب\nللتثبيت الدائم", $invoice->items->first()->description);

        // تعديل الصنف لاحقًا لا يغيّر الفاتورة الصادرة
        $product->update(['description' => 'وصف جديد']);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('للتثبيت الدائم');
        $this->get(route('invoices.print', $invoice))->assertOk()->assertSee('شريط مزدوج الجوانب');
        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('شريط مزدوج الجوانب<br />', false)->assertDontSee('وصف جديد');
    }
}
