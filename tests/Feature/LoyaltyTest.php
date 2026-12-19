<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\LoyaltyTransaction;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Loyalty;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LoyaltyTest extends TestCase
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
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل الولاء', 'code' => 'C-LOY', 'is_customer' => true]);
        $this->product = Product::where('type', 'stock')->where('track_batches', false)->first();
        $this->product->update(['price' => 115, 'cost' => 60]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 50]);

        $this->actingAs($this->owner)->put(route('loyalty.update'), [
            'enabled' => 1, 'earn_rate' => 1, 'point_value' => 0.1, 'min_redeem' => 50, 'max_redeem_pct' => 50, 'expiry_months' => 12,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function sale(array $payments, ?int $party = null, int $qty = 2)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $party ?? $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
            'payments' => $payments,
        ]);
    }

    private function balance(string $key, ?int $partyId = null): float
    {
        $a = LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', $key)->firstOrFail();
        $q = JournalLine::where('ledger_account_id', $a->id)->when($partyId, fn ($q) => $q->where('party_id', $partyId));

        return $a->natural((float) $q->sum('debit'), (float) $q->sum('credit'));
    }

    private function assertLiabilityMatches(float $expected): void
    {
        $this->assertEqualsWithDelta($expected, Loyalty::liability($this->owner->establishment_id), 0.001, 'دفعات النقاط');
        $this->assertEqualsWithDelta($expected, $this->balance('loyalty_liability'), 0.001, 'ح/التزام النقاط');
        JournalEntry::with('lines')->get()->each(fn ($e) => $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, $e->number));
    }

    public function test_earn_redeem_return_adjust_and_expire_keep_balance_and_books_in_sync(): void
    {
        // كسب: 230 ريال = 230 نقطة بقيمة 23 ريال (مصروف مقابل التزام)
        $first = $this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated()->assertJson(['points_earned' => 230, 'points_balance' => 230]);
        $this->assertSame(230, $this->customer->fresh()->loyalty_points);
        $this->assertEqualsWithDelta(23, $this->balance('loyalty_expense'), 0.001);
        $this->assertLiabilityMatches(23);
        $this->get(route('invoices.print', \App\Models\Invoice::find($first->json('id'))))->assertOk()->assertSee('نقاط الولاء')->assertSee('230');

        // حدود الاستبدال: بدون عميل، وفوق 50% من الفاتورة، وفوق الرصيد
        $this->sale([['method' => 'points', 'amount' => 10], ['method' => 'cash', 'amount' => 220]], Party::where('is_customer', true)->where('id', '!=', $this->customer->id)->value('id'))
            ->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->sale([['method' => 'points', 'amount' => 116], ['method' => 'cash', 'amount' => 114]])->assertUnprocessable()->assertJsonValidationErrors('payments');

        // استبدال كل الرصيد (23 ريال = 230 نقطة)، والكسب على الجزء النقدي فقط (207)
        $second = $this->sale([['method' => 'points', 'amount' => 23], ['method' => 'cash', 'amount' => 207]])->assertCreated()
            ->assertJson(['points_earned' => 207, 'points_balance' => 207]);
        $invoice = Invoice::find($second->json('id'));
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertEqualsWithDelta(230, (float) $invoice->paid, 0.001);
        $this->assertEqualsWithDelta(30, (float) $invoice->vat, 0.001); // الضريبة على كامل الفاتورة
        $this->assertLiabilityMatches(20.7);
        $this->assertEqualsWithDelta(0, $this->balance('receivable', $this->customer->id), 0.001);

        // مرتجع نصف الفاتورة: 11.5 ترجع نقاط (115 نقطة) و103.5 نقدًا، ويُلغى 104 من النقاط المكتسبة
        $item = $invoice->items()->first();
        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'], 'reason' => 'تغيير رأي',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $note = Invoice::where('kind', 'credit_note')->latest('id')->first();
        $this->assertEqualsWithDelta(11.5, (float) $note->payments()->where('method', 'points')->sum('amount'), 0.001);
        $this->assertEqualsWithDelta(103.5, (float) $note->payments()->where('method', 'cash')->sum('amount'), 0.001);
        $this->assertSame(115, (int) LoyaltyTransaction::where(['invoice_id' => $note->id, 'type' => 'refund'])->value('points'));
        $this->assertSame(-104, (int) LoyaltyTransaction::where(['invoice_id' => $note->id, 'type' => 'reverse'])->value('points'));
        $this->assertSame(218, $this->customer->fresh()->loyalty_points);
        $this->assertLiabilityMatches(21.8);
        $this->assertEqualsWithDelta(0, $this->balance('receivable', $this->customer->id), 0.001);

        // تعديل يدوي: إضافة، وخصم أكثر من الرصيد مرفوض
        $this->actingAs($this->owner)->post(route('parties.loyalty', $this->customer), ['direction' => 'add', 'points' => 50, 'note' => 'تعويض'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('parties.loyalty', $this->customer), ['direction' => 'deduct', 'points' => 999, 'note' => 'خطأ'])->assertSessionHasErrors('points');
        $this->assertSame(268, $this->customer->fresh()->loyalty_points);
        $this->assertLiabilityMatches(26.8);
        $this->get(route('parties.show', $this->customer))->assertOk()->assertSee('نقاط الولاء')->assertSee('تعويض');
        $this->get(route('loyalty.index'))->assertOk()->assertSee('26.80');

        // بعد سنة وشهر: كل الدفعات تنتهي ويرجع المصروف
        Carbon::setTestNow(now()->addMonths(13));
        $this->artisan('loyalty:expire')->assertSuccessful();
        $this->assertSame(0, $this->customer->fresh()->loyalty_points);
        $this->assertSame(-268, (int) LoyaltyTransaction::where('type', 'expire')->sum('points'));
        $this->assertLiabilityMatches(0);
        $this->assertEqualsWithDelta(0, Loyalty::liability($this->owner->establishment_id), 0.001);

        // إعادة الترحيل تعطي نفس النتيجة
        app(\App\Accounting\Ledger::class)->rebuild($this->owner->establishment_id);
        $this->assertLiabilityMatches(0);
    }

    public function test_concurrent_sale_cannot_spend_points_already_spent(): void
    {
        $this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated()->assertJson(['points_balance' => 230]);
        $count = Invoice::count();
        // بيع متزامن تحقق من رصيد قديم (300 نقطة) قبل أن يقفل العميل: الخصم بعد القفل يرفضه ولا يصير الرصيد سالبًا
        $this->partialMock(Loyalty::class, fn ($m) => $m->shouldReceive('pointsFor')->andReturn(300));
        $this->sale([['method' => 'points', 'amount' => 30], ['method' => 'cash', 'amount' => 200]])
            ->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->assertSame(230, $this->customer->fresh()->loyalty_points);
        $this->assertSame($count, Invoice::count());
    }

    public function test_minimum_balance_fifo_expiry_and_disabled_program(): void
    {
        $this->sale([['method' => 'cash', 'amount' => 115]], null, 1)->assertCreated()->assertJson(['points_earned' => 115]);
        // أقل رصيد للاستبدال 200
        $this->actingAs($this->owner)->put(route('loyalty.update'), ['enabled' => 1, 'earn_rate' => 1, 'point_value' => 0.1, 'min_redeem' => 200, 'max_redeem_pct' => 100, 'expiry_months' => 12]);
        $this->sale([['method' => 'points', 'amount' => 5], ['method' => 'cash', 'amount' => 110]], null, 1)->assertUnprocessable();

        // بعد 6 شهور يكسب 115 جديدة، والاستبدال ياخذ من الأقدم انتهاءً
        Carbon::setTestNow(now()->addMonths(6));
        $this->sale([['method' => 'cash', 'amount' => 115]], null, 1)->assertCreated();
        $this->sale([['method' => 'points', 'amount' => 15], ['method' => 'cash', 'amount' => 100]], null, 1)->assertCreated();
        $lots = LoyaltyTransaction::where('party_id', $this->customer->id)->where('type', 'earn')->orderBy('id')->pluck('remaining')->all();
        $this->assertSame([0, 80, 100], $lots); // 150 نقطة: كل الأولى (115) ثم 35 من الثانية
    }

    public function test_disabled_program_earns_nothing_and_rejects_points(): void
    {
        $this->actingAs($this->owner)->put(route('loyalty.update'), ['earn_rate' => 1, 'point_value' => 0.1, 'min_redeem' => 0, 'max_redeem_pct' => 50, 'expiry_months' => 0]);
        $this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated()->assertJson(['points_earned' => 0]);
        $this->sale([['method' => 'points', 'amount' => 1], ['method' => 'cash', 'amount' => 229]])->assertUnprocessable();
        $this->assertSame(0, LoyaltyTransaction::count());
    }

    public function test_expiry_does_not_deduct_points_spent_while_it_runs(): void
    {
        $this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated();
        $earned = $this->customer->fresh()->loyalty_points;
        $this->assertGreaterThan(0, $earned);
        Carbon::setTestNow(now()->addMonths(13));
        // بيع استبدل النقاط بعد أن قرأ أمر الانتهاء الدفعات وقبل أن يقفل العميل (BUG-4339)
        $spent = false;
        LoyaltyTransaction::retrieved(function (LoyaltyTransaction $lot) use (&$spent) {
            if (! $spent && (int) $lot->remaining > 0) {
                $spent = true;
                DB::table('loyalty_transactions')->where('id', $lot->id)->update(['remaining' => 0]);
                DB::table('parties')->where('id', $lot->party_id)->decrement('loyalty_points', (int) $lot->remaining);
            }
        });
        $this->assertSame(0, app(Loyalty::class)->expire());
        $this->assertTrue($spent);
        $this->assertSame(0, $this->customer->fresh()->loyalty_points);
        $this->assertSame(0, LoyaltyTransaction::where('type', 'expire')->count());
    }
}
