<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerGoalReward;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\LoyaltyTransaction;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\CustomerGoals;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerGoalsTest extends TestCase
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
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل الهدف', 'code' => 'C-GOAL', 'is_customer' => true]);
        $this->product = Product::where('type', 'stock')->where('track_batches', false)->first();
        $this->product->update(['price' => 115, 'cost' => 60]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 100]);
        $this->settings('points', 200);
    }

    private function settings(string $type, float $reward, float $goal = 500, string $period = 'month'): void
    {
        $this->actingAs($this->owner)->put(route('loyalty.update'), [
            'enabled' => 1, 'earn_rate' => 1, 'point_value' => 0.1, 'min_redeem' => 50, 'max_redeem_pct' => 50, 'expiry_months' => 12,
            'goal_amount' => $goal, 'goal_period' => $period, 'goal_reward_type' => $type, 'goal_reward' => $reward,
        ])->assertSessionHasNoErrors();
    }

    private function sale(int $qty)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ])->assertCreated();
    }

    private function spent(): float
    {
        return CustomerGoals::spent($this->customer, 'month');
    }

    public function test_rewards_each_completed_goal_once_with_points_or_voucher_and_books_balance(): void
    {
        $r = $this->sale(2);
        $this->assertLessThan(500, $this->spent());
        $this->assertSame(0, CustomerGoalReward::count());
        $this->assertSame([], $r->json('goal_rewards'));
        $p = CustomerGoals::progress($this->customer->fresh());
        $this->assertEqualsWithDelta(500 - $this->spent(), $p['remaining'], 0.01);
        $this->getJson(route('pos.goal', ['party' => $this->customer->id]))->assertOk()->assertJsonPath('goal.goal', 500);

        // تجاوز الهدف: مكافأة واحدة بالنقاط (قيد مستقل)
        $r = $this->sale(3);
        $this->assertSame(1, CustomerGoalReward::count());
        $this->assertNotEmpty($r->json('goal_rewards'));
        $tx = LoyaltyTransaction::where('party_id', $this->customer->id)->where('type', 'goal')->firstOrFail();
        $this->assertSame(200, (int) $tx->points);
        $this->assertNull($tx->invoice_id);

        // هدف ثانٍ في الشهر نفسه
        $invoice = Invoice::find($this->sale(4)->json('id'));
        $expected = (int) floor($this->spent() / 500);
        $this->assertSame($expected, CustomerGoalReward::count());
        $this->assertSame($expected, CustomerGoalReward::max('cycle'));

        // المرتجع يُنقص المشتريات ولا يكرر المكافأة ولا يسحبها
        $item = $invoice->items()->first();
        $this->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'], 'reason' => 'تغيير رأي',
        ])->assertSessionHasNoErrors();
        $this->assertLessThan($expected * 500 + 500, $this->spent());
        $this->assertSame($expected, CustomerGoalReward::count());

        // المكافأة قسيمة: بطاقة ترويجية باسم العميل
        $this->settings('voucher', 50);
        $before = CustomerGoalReward::count();
        while (CustomerGoalReward::count() === $before) {
            $this->sale(2);
        }
        $last = CustomerGoalReward::latest('id')->first();
        $this->assertSame('voucher', $last->reward_type);
        $card = GiftCard::findOrFail($last->gift_card_id);
        $this->assertSame([$this->customer->id, 'promo', 50.0], [$card->party_id, $card->type, (float) $card->balance]);

        // الشهر التالي يبدأ من الصفر
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00', config('app.display_timezone')));
        $this->assertSame(0.0, $this->spent());
        $this->sale(1);
        $this->assertSame(0, CustomerGoalReward::where('period_key', '2026-12')->count());

        // الدفاتر متوازنة
        JournalEntry::with('lines')->get()->each(fn ($e) => $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, $e->number));
        // التزام النقاط في الدفاتر = دفعات النقاط القائمة (المخزون هنا معدّل مباشرة في الإعداد فلا نشغّل الفحص الكامل)
        $liab = \App\Models\LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', 'loyalty_liability')->firstOrFail();
        $lines = \App\Models\JournalLine::where('ledger_account_id', $liab->id);
        $this->assertEqualsWithDelta(\App\Services\Loyalty::liability($this->owner->establishment_id), $liab->natural((float) (clone $lines)->sum('debit'), (float) (clone $lines)->sum('credit')), 0.001);
        $this->get(route('parties.show', $this->customer))->assertOk()->assertSee(__('هدف الشراء'));
    }

    public function test_voucher_reward_prints_with_the_invoice_thermal_a4_and_pdf(): void
    {
        $this->settings('voucher', 50);
        $invoice = Invoice::find($this->sale(5)->json('id'));
        $card = CustomerGoalReward::where('invoice_id', $invoice->id)->firstOrFail()->giftCard;
        $this->assertSame('promo', $card->type);

        foreach (['thermal', 'a4'] as $format) {
            $this->get(route('invoices.print', [$invoice, 'format' => $format]))->assertOk()
                ->assertSee('قسيمة شراء — مكافأة هدف الشراء')->assertSee($card->displayCode())->assertSee('50.00');
        }
        $this->assertStringStartsWith('%PDF', $this->get(route('invoices.pdf', [$invoice, 'format' => '80']))->getContent());
        $this->assertStringStartsWith('%PDF', $this->get(route('invoices.pdf', $invoice))->getContent());

        // فاتورة بلا مكافأة لا يظهر فيها شيء
        $plain = Invoice::find($this->sale(1)->json('id'));
        $this->get(route('invoices.print', [$plain, 'format' => 'thermal']))->assertOk()->assertDontSee('مكافأة هدف الشراء');
    }

    public function test_return_cancels_the_goal_voucher_and_deducts_its_used_part_from_the_refund(): void
    {
        $this->settings('voucher', 50);
        $invoice = Invoice::find($this->sale(5)->json('id')); // 575 ≥ 500 → قسيمة 50
        $card = CustomerGoalReward::where('invoice_id', $invoice->id)->firstOrFail()->giftCard;

        // استُخدم 30 من القسيمة في فاتورة أخرى
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'gift_card', 'amount' => 30, 'gift_card' => $card->code, 'gift_card_pin' => $card->pin], ['method' => 'cash', 'amount' => 85]],
        ])->assertCreated();
        $this->assertEqualsWithDelta(20, (float) $card->fresh()->balance, 0.001);

        // أول مرتجع: تُلغى القسيمة (الباقي 20 يعكس المصروف)، ويُخصم المستخدم 30 من الرد
        $item = $invoice->items()->first();
        $this->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'], 'reason' => 'إرجاع',
        ])->assertSessionHasNoErrors();
        $note = Invoice::where('original_invoice_id', $invoice->id)->latest('id')->firstOrFail();
        $this->assertSame('cancelled', $card->fresh()->status);
        $this->assertEqualsWithDelta(30, (float) $note->payments()->where('method', 'voucher_clawback')->sum('amount'), 0.001);
        $this->assertEqualsWithDelta((float) $note->total - 30, (float) $note->payments()->where('method', 'cash')->sum('amount'), 0.001);
        $this->assertSame('paid', $note->payment_status);
        $this->get(route('invoices.show', $note))->assertOk()->assertSee('خصم قسيمة مستخدمة');

        // المرتجع الثاني لا يخصم مرة أخرى
        $this->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'], 'reason' => 'إرجاع',
        ])->assertSessionHasNoErrors();
        $second = Invoice::where('original_invoice_id', $invoice->id)->latest('id')->firstOrFail();
        $this->assertSame(0, $second->payments()->where('method', 'voucher_clawback')->count());

        JournalEntry::with('lines')->get()->each(fn ($e) => $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, $e->number));
        // ذمة العميل صفر: الرد والخصم يغطيان الإشعار، ومصروف القسائم صافيه صفر (50 إصدار − 20 إلغاء − 30 استرداد)
        $promo = \App\Models\LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', 'gift_card_promo')->firstOrFail();
        $pl = \App\Models\JournalLine::where('ledger_account_id', $promo->id);
        $this->assertEqualsWithDelta(0, (float) (clone $pl)->sum('debit') - (float) (clone $pl)->sum('credit'), 0.001);
    }

    public function test_several_goals_for_a_date_range_and_per_invoice(): void
    {
        $this->settings('points', 200, 0); // بلا الهدف القديم
        $this->assertSame([], CustomerGoals::all($this->owner->establishment->fresh()));
        $add = fn (array $g) => $this->actingAs($this->owner)->post(route('loyalty.goals.store'), $g + ['active' => 1])->assertSessionHasNoErrors();
        // فاتورة واحدة 250 فأكثر ← 30 نقطة، وفترة 20–30 نوفمبر بمبلغ 500 ← قسيمة 25، وفترة انتهت لا تُحسب
        $add(['name' => 'فاتورة كبيرة', 'amount' => 250, 'period' => 'invoice', 'type' => 'points', 'reward' => 30]);
        $add(['name' => 'أسبوع العروض', 'amount' => 500, 'period' => 'range', 'from' => '2026-11-20', 'to' => '2026-11-30', 'type' => 'voucher', 'reward' => 25]);
        $add(['amount' => 100, 'period' => 'range', 'from' => '2026-10-01', 'to' => '2026-10-31', 'type' => 'points', 'reward' => 5]);
        $this->actingAs($this->owner)->post(route('loyalty.goals.store'), ['amount' => 100, 'period' => 'range', 'type' => 'points', 'reward' => 5])->assertSessionHasErrors(['from', 'to']);
        $goals = CustomerGoals::all($this->owner->establishment->fresh());
        $this->assertSame(['g1', 'g2', 'g3'], array_column($goals, 'key'));

        $this->sale(1); // 115: لا شيء
        $this->assertSame(0, CustomerGoalReward::count());
        $r = $this->sale(3); // 345: الفاتورة تبلغ 250، والمجموع 460 دون 500
        $this->assertCount(1, $r->json('goal_rewards'));
        $this->assertStringContainsString('30 نقطة', $r->json('goal_rewards.0'));
        $r = $this->sale(1); // 115: المجموع 575 يكمل هدف الفترة، والفاتورة دون 250
        $this->assertCount(1, $r->json('goal_rewards'));
        $this->assertStringContainsString('25', $r->json('goal_rewards.0'));
        $this->assertSame(['g1', 'g2'], CustomerGoalReward::orderBy('id')->pluck('goal_key')->all());
        $this->assertSame(0, CustomerGoalReward::where('goal_key', 'g3')->count());

        // تقدّم العميل لكل هدف فعّال، ونقطة البيع تعرض الأقرب
        $all = CustomerGoals::progressAll($this->customer->fresh());
        $this->assertSame(['g1', 'g2'], array_column($all, 'key'));
        $this->actingAs($this->owner)->get(route('parties.show', $this->customer))->assertOk()->assertSee('أسبوع العروض')->assertSee('فاتورة كبيرة');
        $this->actingAs($this->owner)->get(route('loyalty.index'))->assertOk()->assertSee('أسبوع العروض')->assertSee('مكافآت صُرفت: 1');

        // حفظ القواعد لا يمس الأهداف، والتعديل والحذف
        $this->actingAs($this->owner)->put(route('loyalty.update'), ['enabled' => 1, 'earn_rate' => 2, 'point_value' => 0.1, 'min_redeem' => 50, 'max_redeem_pct' => 50, 'expiry_months' => 12])->assertSessionHasNoErrors();
        $this->assertCount(3, CustomerGoals::all($this->owner->establishment->fresh()));
        $this->actingAs($this->owner)->put(route('loyalty.goals.update', 'g1'), ['amount' => 300, 'period' => 'invoice', 'type' => 'points', 'reward' => 40, 'active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(CustomerGoals::all($this->owner->establishment->fresh())[0]['active']);
        $this->actingAs($this->owner)->delete(route('loyalty.goals.destroy', 'g3'))->assertRedirect();
        $this->assertSame(['g1', 'g2'], array_column(CustomerGoals::all($this->owner->establishment->fresh()), 'key'));
    }

    public function test_goal_off_when_amount_zero_or_loyalty_disabled(): void
    {
        $this->settings('points', 200, 0);
        $this->sale(10);
        $this->assertSame(0, CustomerGoalReward::count());
        $this->assertNull(CustomerGoals::progress($this->customer->fresh()));
        $this->getJson(route('pos.goal', ['party' => $this->customer->id]))->assertOk()->assertJsonPath('goal', null);
    }
}
