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

class PosPaymentLayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_split_payments_live_in_the_payment_dialog_and_lines_have_unit_and_price_columns(): void
    {
        $register = CashRegister::whereHas('openSession')->first();
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()->getContent();

        $dialog = substr($html, strpos($html, 'id="payDlg"'), strpos($html, '</dialog>', strpos($html, 'id="payDlg"')) - strpos($html, 'id="payDlg"'));
        // طرق الدفع في حقل اختيار واحد (TAS-2900)، والبطاقة والنقاط والعربون في آخر قائمته، ولا زر «تقسيم»: المبلغ الأقل يُكمل بطريقة أخرى تلقائيًا
        foreach (['id="pays"', 'id="tRest"', 'id="qPick"', 'id="qList"', 'id="giftBtn"', 'id="depBtn"', 'id="ptsBtn"', 'id="qCardAmt"', 'id="qTrAmt"', 'id="qPre"', 'يُكمَل بطريقة أخرى'] as $needle) {
            $this->assertStringContainsString($needle, $dialog);
        }
        $this->assertStringNotContainsString('تقسيم المبلغ', $dialog);
        $this->assertStringContainsString('class="sar', substr($dialog, strpos($dialog, 'id="qChangeL"')));
        $this->assertSame(1, substr_count($html, 'id="pays"'));
        $this->assertStringContainsString('id="note"', $html);
        $this->assertStringContainsString('<th class="w-28">الوحدة</th><th class="w-20 text-end">السعر</th><th class="w-28 text-center">الكمية</th>', $html);
    }

    public function test_payment_dialog_offers_only_available_methods_with_add_another_and_a_note(): void
    {
        $register = CashRegister::whereHas('openSession')->first();
        $est = $this->owner->establishment;
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()->getContent();
        $dialog = substr($html, strpos($html, 'id="payDlg"'), strpos($html, '</dialog>', strpos($html, 'id="payDlg"')) - strpos($html, 'id="payDlg"'));
        foreach (['id="qAddPay"', 'id="qNote"', 'id="qAccRow"'] as $needle) {
            $this->assertStringContainsString($needle, $dialog);
        }
        // الحسابات بنوعها تذهب للشاشة: كل مزود «اشترِ الآن وادفع لاحقًا» زر مستقل
        $this->assertStringContainsString('"type":"bnpl"', $html);
        $this->assertStringNotContainsString('اختياري)', substr($dialog, strpos($dialog, 'id="qTrRefL"'), 80));

        // إضافة بطاقات الهدايا غير مفعّلة ← لا يظهر زرها
        $est->update(['addons' => ['loyalty']]);
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->getContent();
        $this->assertStringNotContainsString('id="giftBtn"', $html);
    }

    public function test_invoice_note_is_saved_and_printed(): void
    {
        $register = CashRegister::whereHas('openSession')->first();
        $product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $product->id], ['quantity' => 10]);

        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id,
            'notes' => 'يسلّم مع الكرتون',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 5000]],
        ])->assertCreated();
        $invoice = Invoice::latest('id')->first();
        $this->assertSame('يسلّم مع الكرتون', $invoice->notes);

        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertSee('يسلّم مع الكرتون');
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertSee('ملاحظة: يسلّم مع الكرتون');
    }
}
