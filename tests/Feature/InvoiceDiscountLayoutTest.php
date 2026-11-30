<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Product;
use App\Models\User;
use App\Support\InvoiceView;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الخصم في الفاتورة حسب الأصول (قبل الخصم، والخصم، وبعده، ثم الضريبة)، واسم بطاقة الدفع بنوعها (طلبا حسن #107 و#109) */
class InvoiceDiscountLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_discounted_invoice_shows_before_discount_discount_and_after_discount_in_print(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->first();
        $p = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->firstOrFail();
        $p->update(['price' => 115, 'no_discount' => false]);
        \Illuminate\Support\Facades\DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $p->id], ['quantity' => 50]);
        $res = $this->actingAs($owner)->postJson(route('pos.store'), ['cash_register_id' => $register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 2, 'price' => 115, 'discount' => 23]], 'payments' => [['method' => 'cash', 'amount' => 1000]]])->assertCreated();
        $invoice = Invoice::with('items')->findOrFail($res->json('id'));
        $split = InvoiceView::discountSplit($invoice);
        $this->assertNotNull($split);
        $this->assertEqualsWithDelta((float) $invoice->subtotal, $split['after'], 0.001);
        $this->assertEqualsWithDelta($split['before'] - $split['after'], $split['discount'], 0.011);
        $this->assertGreaterThan(0, $split['discount']);
        foreach (['thermal', 'a4'] as $format) {
            $this->get(route('invoices.print', [$invoice, 'format' => $format]))->assertOk()->assertSeeInOrder(['الإجمالي قبل الخصم', 'الخصم', 'بعد الخصم', 'ضريبة القيمة المضافة']);
        }
        // بلا خصم لا تظهر الأسطر
        $plain = Invoice::with('items')->findOrFail($this->postJson(route('pos.store'), ['cash_register_id' => $register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 1000]]])->assertCreated()->json('id'));
        $this->assertNull(InvoiceView::discountSplit($plain));
        $this->get(route('invoices.print', [$plain, 'format' => 'thermal']))->assertOk()->assertDontSee('الإجمالي قبل الخصم');
    }

    public function test_card_payment_is_named_by_its_type(): void
    {
        $methods = ['gift_card' => 'بطاقة هدية', 'cash' => 'نقد'];
        foreach (['gift' => 'بطاقة هدية', 'credit' => 'رصيد استرجاع', 'promo' => 'قسيمة ترويجية'] as $type => $label) {
            $pay = (new InvoicePayment(['method' => 'gift_card']))->setRelation('giftCard', new GiftCard(['type' => $type]));
            $this->assertSame($label, $pay->methodLabel($methods));
        }
        $this->assertSame('نقد', (new InvoicePayment(['method' => 'cash']))->setRelation('giftCard', null)->methodLabel($methods));
    }
}
