<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\InvoiceRequest;
use App\Models\Product;
use App\Models\User;
use App\Services\InvoiceRequestService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** طلب الفاتورة من تطبيق الموظف: إلغاؤه أو رفضه بنسخة قديمة لا يكتب «ملغى» فوق طلب حصّله الكاشير وصدرت فاتورته */
class InvoiceRequestRaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_cancel_or_reject_on_a_stale_copy_keeps_an_accepted_request_accepted(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $product = Product::where('establishment_id', $register->branch->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $product->id], ['quantity' => 50]);
        $svc = app(InvoiceRequestService::class);

        foreach (['cancel', 'reject'] as $op) {
            $req = $svc->submit($register, ['items' => [['product_id' => $product->id, 'quantity' => 1]]], $owner);
            $stale = InvoiceRequest::find($req->id); // قرأه الموظف قبل أن يحصّله الكاشير
            $invoice = $svc->accept($req, [['method' => 'cash', 'amount' => 100000]], $owner);
            try {
                $op === 'cancel' ? $svc->cancel($stale, $owner) : $svc->reject($stale, 'سبب', $owner);
                $this->fail("$op كتب فوق طلب محصّل");
            } catch (ValidationException) {
            }
            $req->refresh();
            $this->assertSame(['accepted', $invoice->id], [$req->status, $req->invoice_id]);
        }
    }
}
