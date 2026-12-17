<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerDeposit;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Services\QuotationService;
use App\Services\Reservations;
use App\Support\Tafqeet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QuotationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession', 'branch')->whereHas('openSession')->first();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل العرض', 'code' => 'C-QT', 'phone' => '0551234567', 'is_customer' => true]);
        $this->product = Product::where('type', 'stock')->where('is_active', true)->whereDoesntHave('units')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 10]);
        DB::table('promotions')->delete(); // الأسعار ثابتة في الاختبار
    }

    private function onHand(): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->value('quantity');
    }

    private function quote(float $qty = 4, array $extra = []): Quotation
    {
        $this->actingAs($this->owner)->post(route('quotations.store'), $extra + [
            'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id, 'party_id' => $this->customer->id,
            'valid_until' => '2026-12-05', 'items' => [['product_id' => $this->product->id, 'quantity' => $qty, 'description' => 'لون أسود']],
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Quotation::latest('id')->firstOrFail();
    }

    private function sell(float $qty)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
            'payments' => [['method' => 'cash', 'amount' => 99999]],
        ]);
    }

    public function test_quote_prices_like_pos_and_customer_accepts_from_public_link(): void
    {
        $q = $this->quote(3);
        $this->assertStringStartsWith('QT-', $q->number);
        $this->assertSame('draft', $q->status);
        $this->assertSame('لون أسود', $q->items->first()->description);
        $this->assertEqualsWithDelta($this->product->salePrice(null, $this->register->branch_id) * 3, (float) $q->total, 0.01);

        $this->get(route('quotations.show', $q))->assertOk()->assertSee($q->number)->assertSee('عميل العرض');
        $this->get(route('quotations.print', $q))->assertOk()->assertSee('عرض سعر')->assertSee(Tafqeet::sar((float) $q->total));
        $this->get(route('quotations.pdf', $q))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('quotations.index'))->assertOk()->assertSee($q->number);

        // المسودة ما تنفتح للعامة
        auth()->logout();
        $this->get(route('quotations.public', $q->public_token))->assertNotFound();

        $this->actingAs($this->owner)->post(route('quotations.send', $q))->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('quotations.public', $q->public_token))->assertOk()->assertSee('أوافق على العرض');
        $this->get(route('quotations.public.pdf', $q->public_token))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post(route('quotations.public.respond', $q->public_token), ['decision' => 'accept'])->assertSessionHasNoErrors();
        $q->refresh();
        $this->assertSame('accepted', $q->status);
        $this->assertSame('link', $q->accepted_via);
        // ما يقدر يرد مرة ثانية
        $this->post(route('quotations.public.respond', $q->public_token), ['decision' => 'reject'])->assertSessionHasErrors('quotation');
        $this->assertStringContainsString('wa.me/966551234567', $q->whatsappUrl());
    }

    public function test_sales_order_reserves_stock_and_blocks_other_sales(): void
    {
        $q = $this->quote(7);
        $this->post(route('quotations.confirm', $q), ['delivery_on' => '2026-11-30'])->assertSessionHasNoErrors();
        $q->refresh();
        $this->assertSame('ordered', $q->status);
        $this->assertStringStartsWith('SO-', $q->order_number);
        $this->assertSame(7.0, Reservations::reserved($this->register->location_id)[$this->product->id]);

        // الرصيد 10 والمحجوز 7: نقطة البيع تبيع 3 فقط
        $this->sell(4)->assertStatus(422)->assertJsonFragment(['items' => ['«'.$this->product->name.'»: المتاح للبيع 3 فقط — محجوز 7 لأوامر بيع وطلبات إلكترونية قائمة.']]);
        $this->sell(3)->assertCreated();
        $this->assertSame(7.0, $this->onHand());

        // أمر ثاني ما يقدر يحجز أكثر من المتاح (صفر الآن)
        $q2 = $this->quote(1);
        $this->post(route('quotations.confirm', $q2))->assertSessionHasErrors('items');
        $this->assertSame('draft', $q2->fresh()->status);

        // أمر البيع ما يتعدل، والإلغاء يفك الحجز
        $this->get(route('quotations.edit', $q))->assertRedirect(route('quotations.show', $q));
        $this->post(route('quotations.cancel', $q), ['reason' => 'ألغى العميل'])->assertSessionHasNoErrors();
        $this->assertSame([], Reservations::reserved($this->register->location_id));
        $this->post(route('quotations.confirm', $q2))->assertSessionHasNoErrors();
    }

    public function test_order_invoice_uses_locked_prices_and_the_order_deposit_first(): void
    {
        $q = $this->quote(2);
        $this->post(route('quotations.confirm', $q))->assertSessionHasNoErrors();
        $total = (float) $q->fresh()->total;

        // عربون عام قديم + عربون على الأمر نفسه
        $this->post(route('deposits.store'), ['party_id' => $this->customer->id, 'amount' => 50, 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->post(route('deposits.store'), ['party_id' => $this->customer->id, 'quotation_id' => $q->id, 'amount' => 100, 'cash_register_id' => $this->register->id, 'method' => 'cash'])
            ->assertRedirect(route('quotations.show', $q));
        $orderDep = CustomerDeposit::where('quotation_id', $q->id)->firstOrFail();

        // تغيّر سعر الصنف بعد العرض: الفاتورة بسعر العرض
        $this->product->update(['price' => (float) $this->product->price + 100]);

        $this->post(route('quotations.invoice', $q), ['cash_register_id' => $this->register->id, 'deposit_amount' => 100, 'method' => 'cash', 'tendered' => 5000])->assertSessionHasNoErrors();
        $q->refresh();
        $invoice = $q->invoice;
        $this->assertSame('invoiced', $q->status);
        $this->assertEqualsWithDelta($total, (float) $invoice->total, 0.001);
        $this->assertSame($q->id, $invoice->quotation_id);
        $this->assertSame('used', $orderDep->fresh()->status); // عربون الأمر خُصم أولًا
        $this->assertSame('open', CustomerDeposit::whereNull('quotation_id')->where('party_id', $this->customer->id)->first()->status);
        $this->assertEqualsWithDelta(100, (float) $invoice->payments()->where('method', 'deposit')->sum('amount'), 0.001);
        $this->assertSame(8.0, $this->onHand());
        $this->assertSame([], Reservations::reserved($this->register->location_id));
        $this->post(route('quotations.invoice', $q), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasErrors('quotation');
    }

    public function test_expired_quote_cannot_be_confirmed_and_duplicate_reprices(): void
    {
        $q = $this->quote(1);
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', config('app.display_timezone')));
        $this->assertSame('expired', $q->fresh()->displayStatus());
        $this->post(route('quotations.confirm', $q))->assertSessionHasErrors('quotation');
        $this->post(route('quotations.accept', $q))->assertSessionHasErrors('quotation');
        $this->get(route('quotations.index', ['tab' => 'expired']))->assertOk()->assertSee($q->number);

        $this->post(route('quotations.duplicate', $q))->assertSessionHasNoErrors();
        $copy = Quotation::latest('id')->first();
        $this->assertSame($q->id, $copy->source_id);
        $this->assertSame('draft', $copy->status);
        $this->assertTrue($copy->valid_until->toDateString() > '2026-12-10');
    }

    public function test_price_override_needs_permission_and_walk_in_customer_is_allowed(): void
    {
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $official = $this->product->salePrice(null, $this->register->branch_id);
        $this->actingAs($cashier)->post(route('quotations.store'), [
            'branch_id' => $this->register->branch_id, 'buyer_name' => 'زائر', 'buyer_phone' => '0500000000',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'price' => 1]],
        ])->assertSessionHasNoErrors();
        $q = Quotation::latest('id')->first();
        $this->assertNull($q->party_id);
        $this->assertEqualsWithDelta($official, (float) $q->total, 0.01); // السعر المعدّل تجاهلناه

        $this->actingAs($this->owner)->postJson(route('quotations.preview'), ['branch_id' => $this->register->branch_id, 'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'price' => 10]]])
            ->assertOk()->assertJsonPath('lines.0.list_price', 10);

        // موظف بدون صلاحية العروض
        $employee = User::where('email', 'employee@sabeel.test')->first();
        $this->actingAs($employee)->get(route('quotations.index'))->assertForbidden();
    }

    public function test_partial_delivery_invoices_part_and_keeps_the_rest_reserved(): void
    {
        $q = $this->quote(6, ['items' => [['product_id' => $this->product->id, 'quantity' => 6, 'discount' => 6]]]);
        $this->post(route('quotations.confirm', $q))->assertSessionHasNoErrors();
        $item = $q->items()->first();
        $total = (float) $q->fresh()->total;

        // أكثر من الباقي مرفوض
        $this->post(route('quotations.invoice', $q), ['cash_register_id' => $this->register->id, 'method' => 'cash', 'partial' => 1, 'quantities' => [$item->id => 7]])->assertSessionHasErrors('quantities');

        $this->post(route('quotations.invoice', $q), ['cash_register_id' => $this->register->id, 'method' => 'cash', 'partial' => 1, 'quantities' => [$item->id => 2]])->assertSessionHasNoErrors();
        $q->refresh();
        $first = $q->invoice;
        $this->assertSame('ordered', $q->status);
        $this->assertEqualsWithDelta($total / 3, (float) $first->total, 0.02); // الخصم توزّع بنسبة الكمية
        $this->assertSame(4.0, Reservations::reserved($this->register->location_id)[$this->product->id]);
        $this->assertSame(8.0, $this->onHand());
        $this->get(route('quotations.show', $q))->assertOk()->assertSee('تسليم جزئي')->assertSee($first->number);

        // الباقي كامل يقفل الأمر
        $this->post(route('quotations.invoice', $q), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $q->refresh();
        $this->assertSame('invoiced', $q->status);
        $this->assertSame(2, $q->invoices()->count());
        $this->assertEqualsWithDelta($total, (float) $q->invoices()->sum('total'), 0.02);
        $this->assertSame([], Reservations::reserved($this->register->location_id));
    }

    public function test_cancelling_a_partly_delivered_order_closes_the_rest(): void
    {
        $q = $this->quote(5);
        $this->post(route('quotations.confirm', $q));
        $this->post(route('quotations.invoice', $q), ['cash_register_id' => $this->register->id, 'method' => 'cash', 'partial' => 1, 'quantities' => [$q->items()->first()->id => 1]])->assertSessionHasNoErrors();
        $this->post(route('quotations.cancel', $q), ['reason' => 'اكتفى العميل'])->assertSessionHasNoErrors();
        $q->refresh();
        $this->assertSame('invoiced', $q->status);
        $this->assertStringContainsString('اكتفى العميل', $q->close_reason);
        $this->assertSame([], Reservations::reserved($this->register->location_id));
    }

    public function test_any_quote_converts_to_draft_sales_order_without_reserving_then_confirms(): void
    {
        $q = $this->quote(4);
        $this->actingAs($this->owner)->post(route('quotations.to-order', $q))->assertRedirect(route('quotations.show', $q));
        $q->refresh();
        $this->assertSame('order_draft', $q->status);
        $this->assertStringStartsWith('SO-', $q->order_number);
        $this->assertNotNull($q->drafted_at);
        // المسودة ما تحجز: الكاشير يقدر يبيع الكمية
        $this->assertSame(0.0, (float) (Reservations::available($this->register->location_id, [$this->product->id])[$this->product->id]['reserved']));

        // تتعدل وتبقى أمر مسودة بنفس الرقم
        $this->put(route('quotations.update', $q), [
            'party_id' => $this->customer->id, 'location_id' => $this->register->location_id, 'after' => 'order',
            'items' => [['product_id' => $this->product->id, 'quantity' => 6]],
        ])->assertSessionHasNoErrors();
        $number = $q->order_number;
        $q->refresh();
        $this->assertSame('order_draft', $q->status);
        $this->assertSame($number, $q->order_number);
        $this->assertEquals(6, (float) $q->items->first()->quantity);

        $this->get(route('quotations.show', $q))->assertOk()->assertSee('أمر بيع مسودة')->assertSee('تأكيد الأمر وحجز الكميات')->assertSee('data-tab="delivery"', false);
        $this->get(route('quotations.index', ['tab' => 'order_draft']))->assertOk()->assertSee($number);

        // ما تنفوتر قبل التأكيد
        $this->post(route('quotations.invoice', $q), ['cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasErrors('quotation');

        $this->post(route('quotations.confirm', $q), ['location_id' => $this->register->location_id])->assertSessionHasNoErrors();
        $q->refresh();
        $this->assertSame('ordered', $q->status);
        $this->assertSame($number, $q->order_number);
        $this->assertEquals(6, Reservations::available($this->register->location_id, [$this->product->id])[$this->product->id]['reserved']);
        $this->get(route('quotations.edit', $q))->assertRedirect(route('quotations.show', $q));
    }

    public function test_expired_quote_still_converts_and_new_order_can_be_saved_directly(): void
    {
        $q = $this->quote(2);
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00', config('app.display_timezone')));
        $this->assertSame('expired', $q->fresh()->displayStatus());
        $this->actingAs($this->owner)->post(route('quotations.to-order', $q))->assertSessionHasNoErrors();
        $this->assertSame('order_draft', $q->fresh()->status);
        $this->assertFalse($q->fresh()->isExpired());

        // إعادة التحويل أو تحويل أمر مؤكد مرفوض
        $this->post(route('quotations.to-order', $q))->assertSessionHasErrors('quotation');

        $this->get(route('quotations.create', ['as' => 'order']))->assertOk()->assertSee('id="wsBar"', false)->assertSee('أمر بيع جديد')->assertSee('حفظ كأمر بيع مسودة');
        $this->post(route('quotations.store'), [
            'branch_id' => $this->register->branch_id, 'party_id' => $this->customer->id, 'after' => 'order',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $new = Quotation::latest('id')->first();
        $this->assertSame('order_draft', $new->status);
        $this->assertNotNull($new->order_number);
    }

    public function test_delivery_address_comes_from_the_customers_own_addresses_and_is_snapshotted(): void
    {
        $home = PartyAddress::create(['party_id' => $this->customer->id, 'kind' => 'address', 'label' => 'البيت', 'city' => 'الرياض', 'district' => 'الملقا', 'is_default' => true]);
        $stranger = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'آخر', 'code' => 'C-QX', 'is_customer' => true]);
        $foreign = PartyAddress::create(['party_id' => $stranger->id, 'kind' => 'address', 'label' => 'عنوان غيره']);

        $q = $this->quote(2, ['delivery_address_id' => $home->id]);
        $this->assertSame($home->id, $q->delivery_address_id);
        $this->assertStringContainsString('البيت — الرياض، الملقا', $q->delivery_address);
        $home->update(['city' => 'جدة']);
        $this->assertStringContainsString('الرياض', $q->fresh()->delivery_address); // المستند يحتفظ بنصه
        $this->get(route('quotations.edit', $q))->assertOk()->assertSee('q-addr', false)->assertSee('عنوان التسليم');

        $copy = app(QuotationService::class)->duplicate($q, $this->owner);
        $this->assertSame($home->id, $copy->delivery_address_id); // النسخة تاخذ نفس العنوان (بنصه الحالي)
        $this->assertStringContainsString('جدة', $copy->delivery_address);

        $q2 = $this->quote(1, ['delivery_address_id' => $foreign->id]);
        $this->assertNull($q2->delivery_address_id);
    }

    public function test_order_keeps_customer_ref_payment_terms_and_salesperson_and_prints_delivery_status(): void
    {
        $seller = User::where('establishment_id', $this->owner->establishment_id)->where('id', '!=', $this->owner->id)->where('is_active', true)->firstOrFail();
        // الآجل يحتاج مدة، ويحتاج عميلًا مسجلًا
        $this->actingAs($this->owner)->post(route('quotations.store'), ['branch_id' => $this->register->branch_id, 'party_id' => $this->customer->id, 'payment_terms' => 'credit',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertSessionHasErrors('payment_days');
        $this->post(route('quotations.store'), ['branch_id' => $this->register->branch_id, 'buyer_name' => 'زائر', 'payment_terms' => 'credit', 'payment_days' => 30,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertSessionHasErrors('payment_terms');

        $q = $this->quote(6, ['customer_ref' => 'PO-7781', 'payment_terms' => 'credit', 'payment_days' => 30, 'advance_percent' => 20, 'salesperson_id' => $seller->id]);
        $this->assertSame('PO-7781', $q->customer_ref);
        $this->assertSame(30, $q->payment_days);
        $this->assertNull($q->advance_percent); // النسبة للدفعة المقدمة فقط
        $this->assertSame($seller->id, $q->salesperson_id);
        $this->assertSame('آجل 30 يومًا من تاريخ الفاتورة', $q->paymentTermsText());

        $this->post(route('quotations.to-order', $q))->assertSessionHasNoErrors();
        $this->post(route('quotations.confirm', $q))->assertSessionHasNoErrors();
        $item = $q->items()->first();
        $this->post(route('quotations.invoice', $q), ['cash_register_id' => $this->register->id, 'method' => 'cash', 'partial' => 1, 'quantities' => [$item->id => 2]])->assertSessionHasNoErrors();

        $this->get(route('quotations.show', $q))->assertOk()->assertSee('PO-7781')->assertSee('آجل 30 يومًا من تاريخ الفاتورة')->assertSee($seller->name);
        $this->get(route('quotations.print', $q))->assertOk()->assertSee('مرجع العميل')->assertSee('PO-7781')->assertSee('المسلّم')->assertSee('المتبقي')
            ->assertSee('استلمت الأصناف أعلاه كاملة')->assertSee('المندوب: '.$seller->name, false);

        // العرض قبل أن يصير أمرًا: بلا إقرار استلام
        $offer = $this->quote(1, ['payment_terms' => 'advance', 'advance_percent' => 30]);
        $this->assertSame('دفعة مقدمة 30% والباقي عند الاستلام', $offer->paymentTermsText());
        $this->get(route('quotations.print', $offer))->assertOk()->assertDontSee('استلمت الأصناف أعلاه كاملة')->assertSee('دفعة مقدمة 30% والباقي عند الاستلام');
    }

    public function test_accept_on_a_stale_copy_does_not_revive_a_cancelled_quotation(): void
    {
        $q = $this->quote();
        $stale = Quotation::find($q->id);
        // الموظف ألغى العرض بعد أن فتح العميل رابطه وقبل أن يضغط «قبول» (BUG-4339)
        Quotation::whereKey($q->id)->update(['status' => 'cancelled']);
        try {
            app(QuotationService::class)->accept($stale);
            $this->fail('قُبل عرض ملغى');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('quotation', $e->errors());
        }
        $this->assertSame('cancelled', $q->fresh()->status);
    }
}
