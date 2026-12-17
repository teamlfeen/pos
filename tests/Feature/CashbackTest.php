<?php

namespace Tests\Feature;

use App\Accounting\LedgerAudit;
use App\Models\CashbackTransaction;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Cashback;
use App\Wallet\CustomerWallet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الكاش باك (TAS-3373): الكسب والاستعمال والانتهاء والمرتجع بقيد مستقل عن النقاط */
class CashbackTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-11 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل الكاش باك', 'code' => 'C-CB', 'is_customer' => true]);
        $this->product = Product::where('type', 'stock')->where('track_batches', false)->first();
        $this->product->update(['price' => 115, 'cost' => 60]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 50]);
    }

    private function configure(array $extra = []): void
    {
        $this->actingAs($this->owner)->put(route('loyalty.cashback'), $extra + [
            'enabled' => 1, 'rate' => 10, 'max_per_invoice' => 0, 'max_redeem_pct' => 50, 'expiry_days' => 30,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function sale(array $payments, int $qty = 2, ?int $party = null)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $party ?? $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
            'payments' => $payments,
        ]);
    }

    private function balance(string $key): float
    {
        $a = LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', $key)->firstOrFail();
        $q = JournalLine::where('ledger_account_id', $a->id);

        return $a->natural((float) $q->sum('debit'), (float) $q->sum('credit'));
    }

    private function assertBooks(float $liability): void
    {
        $this->assertEqualsWithDelta($liability, (float) $this->customer->fresh()->cashback_balance, 0.001, 'رصيد العميل');
        $this->assertEqualsWithDelta($liability, $this->balance('cashback_liability'), 0.001, 'ح/التزام الكاش باك');
        // لا خلط مع النقاط: ح/التزام النقاط يطابق دفعات النقاط وحدها
        $this->assertEqualsWithDelta(\App\Services\Loyalty::liability($this->owner->establishment_id), $this->balance('loyalty_liability'), 0.001, 'ح/التزام النقاط');
        JournalEntry::with('lines')->get()->each(fn ($e) => $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, $e->number));
        $check = collect(LedgerAudit::run($this->owner->establishment_id))->firstWhere('key', 'cashback_liability');
        $this->assertTrue($check['ok'], 'accounting:check');
    }

    public function test_earn_use_return_and_expire_keep_balance_and_books_in_sync(): void
    {
        $this->configure();

        // الكسب: 10% من 230 = 23 (مصروف الكاش باك ↔ التزامه)
        $first = $this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated()->assertJson(['cashback_earned' => 23, 'cashback_balance' => 23]);
        $this->assertEqualsWithDelta(23, $this->balance('cashback_expense'), 0.001);
        $this->assertBooks(23);
        $this->get(route('invoices.print', Invoice::find($first->json('id'))))->assertOk()->assertSee('كاش باك');

        // الحدود: فوق الرصيد، وفوق 50% من الفاتورة، وعميل بلا رصيد
        $this->sale([['method' => 'cashback', 'amount' => 30], ['method' => 'cash', 'amount' => 200]])->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->configure(['max_redeem_pct' => 10]);
        $this->sale([['method' => 'cashback', 'amount' => 20], ['method' => 'cash', 'amount' => 95]], 1)->assertUnprocessable()->assertJsonValidationErrors('payments'); // الحد 11.50
        $this->configure();
        $other = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل آخر', 'code' => 'C-CB2', 'is_customer' => true]);
        $this->sale([['method' => 'cashback', 'amount' => 5], ['method' => 'cash', 'amount' => 225]], 2, $other->id)->assertUnprocessable();

        // الاستعمال: 23 كاش باك و207 نقدًا، والكسب على الجزء النقدي فقط (20.70)
        $second = $this->sale([['method' => 'cashback', 'amount' => 23], ['method' => 'cash', 'amount' => 207]])->assertCreated()
            ->assertJson(['cashback_earned' => 20.7, 'cashback_balance' => 20.7]);
        $invoice = Invoice::find($second->json('id'));
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertEqualsWithDelta(30, (float) $invoice->vat, 0.001); // الضريبة على كامل الفاتورة
        $this->assertBooks(20.7);

        // مرتجع نصف الفاتورة: 11.50 ترجع كاش باك و103.50 نقدًا، ويُلغى نصف المكتسب (10.35)
        $item = $invoice->items()->first();
        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'], 'reason' => 'تغيير رأي',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $note = Invoice::where('kind', 'credit_note')->latest('id')->first();
        $this->assertEqualsWithDelta(11.5, (float) $note->payments()->where('method', 'cashback')->sum('amount'), 0.001);
        $this->assertEqualsWithDelta(103.5, (float) $note->payments()->where('method', 'cash')->sum('amount'), 0.001);
        $this->assertEqualsWithDelta(-10.35, (float) CashbackTransaction::where(['invoice_id' => $note->id, 'type' => 'reverse'])->value('amount'), 0.001);
        $this->assertBooks(21.85);
        $this->assertEqualsWithDelta(33.35, $this->balance('cashback_expense'), 0.001);

        // يظهر في ملف العميل، و«محفظتي» وبطاقته
        $this->get(route('parties.show', $this->customer))->assertOk()->assertSee('الكاش باك')->assertSee('21.85');
        $card = CustomerWallet::card($this->customer->fresh()->setRelation('establishment', Establishment::find($this->owner->establishment_id)));
        $this->assertEqualsWithDelta(21.85, $card['cashback'], 0.001);

        $this->get(route('loyalty.index'))->assertOk()->assertSee('الالتزام القائم (ح/2112)')->assertSee('21.85');
        $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('data-cashback="21.85"', false);

        // بعد 31 يومًا: كل الدفعات تنتهي ويُعكس المصروف
        Carbon::setTestNow(now()->addDays(31));
        $this->artisan('cashback:expire')->assertSuccessful();
        $this->assertBooks(0);
        $this->assertEqualsWithDelta(33.35 - 21.85, $this->balance('cashback_expense'), 0.001);

        // إعادة الترحيل تعطي النتيجة نفسها
        app(\App\Accounting\Ledger::class)->rebuild($this->owner->establishment_id);
        $this->assertBooks(0);
    }

    public function test_concurrent_sale_cannot_spend_cashback_already_spent(): void
    {
        $this->configure();
        $this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated()->assertJson(['cashback_balance' => 23]);
        $count = Invoice::count();
        // بيع متزامن تحقق من رصيد قديم قبل أن يقفل العميل: الخصم بعد القفل يرفضه ولا يصير الرصيد سالبًا
        $this->partialMock(Cashback::class, fn ($m) => $m->shouldReceive('check')->andReturnNull());
        $this->sale([['method' => 'cashback', 'amount' => 50], ['method' => 'cash', 'amount' => 180]])
            ->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->assertEqualsWithDelta(23, (float) $this->customer->fresh()->cashback_balance, 0.001);
        $this->assertSame($count, Invoice::count());
    }

    public function test_product_and_category_rates_cap_and_manual_adjustment(): void
    {
        // نسبة التصنيف 20%، ثم نسبة الصنف 1% تغلبها، والحد الأعلى للفاتورة
        $this->configure(['categories' => [['id' => $this->product->category_id, 'rate' => 20]]]);
        $this->sale([['method' => 'cash', 'amount' => 115]], 1)->assertCreated()->assertJson(['cashback_earned' => 23]);
        $this->configure(['max_per_invoice' => 10, 'categories' => [['id' => $this->product->category_id, 'rate' => 20]]]);
        $this->sale([['method' => 'cash', 'amount' => 115]], 1)->assertCreated()->assertJson(['cashback_earned' => 10]);
        $this->configure(['products' => [['id' => $this->product->id, 'rate' => 1]], 'categories' => [['id' => $this->product->category_id, 'rate' => 20]]]);
        $this->sale([['method' => 'cash', 'amount' => 115]], 1)->assertCreated()->assertJson(['cashback_earned' => 1.15]);
        $this->assertBooks(34.15);

        // تعديل يدوي: إضافة، وخصم أكثر من الرصيد مرفوض
        $this->actingAs($this->owner)->post(route('parties.cashback', $this->customer), ['direction' => 'add', 'amount' => 5, 'note' => 'تعويض'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('parties.cashback', $this->customer), ['direction' => 'deduct', 'amount' => 999, 'note' => 'خطأ'])->assertSessionHasErrors('amount');
        $this->assertBooks(39.15);

        // BUG-4296: خصمان يدويان متزامنان بـ 30 من رصيد 39.15، كل منهما قرأ الرصيد قبل أن يُحفظ الآخر
        $stale = Party::find($this->customer->id);
        app(\App\Services\Cashback::class)->adjust(Party::find($this->customer->id), -30, 'خصم أول', $this->owner);
        try {
            app(\App\Services\Cashback::class)->adjust($stale, -30, 'خصم ثانٍ', $this->owner);
            $this->fail('الخصم الثاني جعل الرصيد سالبًا');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }
        $this->assertBooks(9.15);
    }

    public function test_disabled_store_earns_nothing_hides_it_and_rejects_payment(): void
    {
        $this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated()->assertJson(['cashback_earned' => 0]);
        $this->customer->update(['cashback_balance' => 50]); // رصيد قديم قبل إيقاف البرنامج
        $this->sale([['method' => 'cashback', 'amount' => 10], ['method' => 'cash', 'amount' => 220]])->assertUnprocessable()->assertJsonValidationErrors('payments');
        $card = CustomerWallet::card($this->customer->fresh()->setRelation('establishment', Establishment::find($this->owner->establishment_id)));
        $this->assertNull($card['cashback']);
        $this->assertSame(0, CashbackTransaction::count());
    }

    public function test_expiry_does_not_deduct_cashback_spent_while_it_runs(): void
    {
        $this->configure();
        $this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated()->assertJson(['cashback_balance' => 23]);
        Carbon::setTestNow(now()->addDays(31));
        // بيع استبدل الرصيد بعد أن قرأ أمر الانتهاء الدفعات وقبل أن يقفل العميل (BUG-4339)
        $spent = false;
        CashbackTransaction::retrieved(function (CashbackTransaction $lot) use (&$spent) {
            if (! $spent && (float) $lot->remaining > 0) {
                $spent = true;
                DB::table('cashback_transactions')->where('id', $lot->id)->update(['remaining' => 0]);
                DB::table('parties')->where('id', $lot->party_id)->decrement('cashback_balance', (float) $lot->remaining);
            }
        });
        $this->assertSame(0.0, (float) app(Cashback::class)->expire());
        $this->assertTrue($spent);
        $this->assertEqualsWithDelta(0, (float) $this->customer->fresh()->cashback_balance, 0.001);
        $this->assertSame(0, CashbackTransaction::where('type', 'expire')->count());
    }
}
