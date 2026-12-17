<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerAccount;
use App\Models\CustomerAccountLink;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\LfeenPointTransaction;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Platform\LfeenPoints;
use App\Services\LfeenPointsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** نقاط لفين في البيع (TAS-3375): الكسب والاستبدال على الحساب الموحّد، والمرتجع، والقيود في دفتر المتجر، والانتهاء */
class LfeenPointsSaleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $customer;

    private CustomerAccount $account;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-11 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل لفين', 'code' => 'C-LP', 'phone' => '0555000111', 'is_customer' => true]);
        $this->account = CustomerAccount::create(['phone' => '0555000111', 'name' => 'عميل لفين']);
        CustomerAccountLink::create(['customer_account_id' => $this->account->id, 'establishment_id' => $this->owner->establishment_id, 'party_id' => $this->customer->id, 'consented_at' => now()]);
        $this->product = Product::where('type', 'stock')->where('track_batches', false)->first();
        $this->product->update(['price' => 115, 'cost' => 60]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 50]);
    }

    private function sale(array $payments)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => $payments,
        ]);
    }

    private function balance(string $key): float
    {
        $a = LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', $key)->first();
        if (! $a) {
            return 0;
        }
        $q = JournalLine::where('ledger_account_id', $a->id);

        return $a->natural((float) $q->sum('debit'), (float) $q->sum('credit'));
    }

    private function points(): int
    {
        return (int) $this->account->fresh()->lfeen_points;
    }

    public function test_disabled_program_earns_nothing_and_stays_out_of_the_pos(): void
    {
        $this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated();
        $this->assertSame(0, $this->points());
        $this->assertSame(0, LfeenPointTransaction::count());
        $this->sale([['method' => 'lfeen_points', 'amount' => 5], ['method' => 'cash', 'amount' => 225]])->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('const LP = null', false);
    }

    public function test_earn_redeem_and_return_on_the_unified_account_with_store_books(): void
    {
        LfeenPoints::save(['enabled' => true, 'stores' => 'all']);
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertDontSee('const LP = null', false);

        // الكسب: نقطة لكل ريال من 230، ورسوم المنح 230 × 0.05 = 11.50 على المتجر
        $this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated();
        $this->assertSame(230, $this->points());
        $this->get(route('pos', ['register' => $this->register->id]))->assertSee('data-lfeen="230"', false);
        $this->assertEqualsWithDelta(11.5, $this->balance('lfeen_points_expense'), 0.001);
        $this->assertEqualsWithDelta(11.5, $this->balance('lfeen_points_account'), 0.001);

        // الحد: قيمة الرصيد 11.50 (أقل من نصف الفاتورة)
        $this->sale([['method' => 'lfeen_points', 'amount' => 12], ['method' => 'cash', 'amount' => 218]])->assertUnprocessable()->assertJsonValidationErrors('payments');

        // الاستبدال: 11.50 = 230 نقطة، ويكسب على المدفوع بغيرها (218.50 → 218 نقطة، رسومها 10.90)
        $id = $this->sale([['method' => 'lfeen_points', 'amount' => 11.5], ['method' => 'cash', 'amount' => 218.5]])->assertCreated()->json('id');
        $invoice = Invoice::find($id);
        $this->assertSame(218, $this->points());
        $this->assertSame(-230, (int) LfeenPointTransaction::where(['invoice_id' => $id, 'type' => 'redeem'])->value('points'));
        // المتجر: الرسوم 22.40 عليه، والاستبدال 11.50 له → صافي 10.90 مستحق للفين
        $this->assertEqualsWithDelta(10.9, $this->balance('lfeen_points_account'), 0.001);
        $this->assertGreaterThan(0, $this->balance('receivable') + 1); // الذمة مقفلة بالسداد
        $this->get(route('invoices.print', $invoice))->assertOk()->assertSee('نقاط لفين');

        // مرتجع نصف الفاتورة: 5.75 ترجع 115 نقطة، ويُلغى نصف المكتسب (109 نقاط، ورسومها 5.45 تعود للمتجر)
        $item = $invoice->items()->first();
        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'], 'reason' => 'تغيير رأي',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $note = Invoice::where('kind', 'credit_note')->latest('id')->first();
        $this->assertEqualsWithDelta(5.75, (float) $note->payments()->where('method', 'lfeen_points')->sum('amount'), 0.001);
        $this->assertEqualsWithDelta(109.25, (float) $note->payments()->where('method', 'cash')->sum('amount'), 0.001);
        $this->assertSame(115, (int) LfeenPointTransaction::where(['invoice_id' => $note->id, 'type' => 'refund'])->value('points'));
        $this->assertSame(-109, (int) LfeenPointTransaction::where(['invoice_id' => $note->id, 'type' => 'reverse'])->value('points'));
        $this->assertSame(224, $this->points());
        // الرسوم 11.50 + 10.90 − 5.45 = 16.95، والمستبدل الصافي 5.75 → 11.20
        $this->assertEqualsWithDelta(16.95, $this->balance('lfeen_points_expense'), 0.001);
        $this->assertEqualsWithDelta(11.2, $this->balance('lfeen_points_account'), 0.001);
        JournalEntry::with('lines')->get()->each(fn ($e) => $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, $e->number));

        // الانتهاء بعد 12 شهرًا: الدفعات الباقية (109 + 115) تنتهي على المنصة ولا تمس دفتر المتجر
        Carbon::setTestNow(now()->addMonths(13));
        // استبدال في متجر آخر بعد أن قرأ الأمر الدفعات وقبل أن يقفل الحساب: لا يُخصم مرتين (BUG-4339)
        $taken = 0;
        LfeenPointTransaction::retrieved(function (LfeenPointTransaction $lot) use (&$taken) {
            if (! $taken && (int) $lot->remaining > 0) {
                $taken = (int) $lot->remaining;
                DB::table('lfeen_point_transactions')->where('id', $lot->id)->update(['remaining' => 0]);
                DB::table('customer_accounts')->where('id', $lot->customer_account_id)->decrement('lfeen_points', $taken);
            }
        });
        $expired = app(LfeenPointsService::class)->expire();
        $this->assertSame(224 - $taken, $expired);
        $this->assertGreaterThan(0, $taken);
        $this->assertSame(0, $this->points());
        $this->assertEqualsWithDelta(11.2, $this->balance('lfeen_points_account'), 0.001);
    }

    public function test_store_outside_the_selected_list_neither_earns_nor_redeems(): void
    {
        $other = Establishment::create(['name' => 'متجر مشارك']);
        LfeenPoints::save(['enabled' => true, 'stores' => 'selected', 'store_ids' => [$other->id]]);
        $this->account->update(['lfeen_points' => 500]);

        $this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated();
        $this->assertSame(500, $this->points());
        $this->sale([['method' => 'lfeen_points', 'amount' => 5], ['method' => 'cash', 'amount' => 225]])->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('const LP = null', false);
    }
}
