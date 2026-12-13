<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerGoalReward;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\CustomerGoals;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الولاء بالزيارات (TAS-3407): زيارة واحدة في اليوم مهما تعددت الفواتير، بحد أدنى بالفاتورة أو بمجموع اليوم، والمرتجع يلغي الزيارة إن نزل تحت الحد */
class LoyaltyDailyVisitsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $customer;

    private Product $coffee;

    private Product $cake;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        DB::table('promotions')->delete();
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل المقهى', 'is_customer' => true]);
        [$this->coffee, $this->cake] = Product::where('type', 'stock')->where('track_batches', false)->whereDoesntHave('units')->whereDoesntHave('branchPrices')->take(2)->get()->all();
        $this->coffee->update(['price' => 10]);
        $this->cake->update(['price' => 1000]);
        DB::table('stock_levels')->where('location_id', $this->register->location_id)->whereIn('product_id', [$this->coffee->id, $this->cake->id])->update(['quantity' => 100]);
        $this->actingAs($this->owner)->put(route('loyalty.update'), [
            'enabled' => 1, 'earn_rate' => 1, 'point_value' => 0.1, 'min_redeem' => 50, 'max_redeem_pct' => 50, 'expiry_months' => 12,
        ])->assertSessionHasNoErrors();
    }

    private function sale(Product $p, int $qty = 1): Invoice
    {
        return Invoice::findOrFail($this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id,
            'items' => [['product_id' => $p->id, 'quantity' => $qty]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ])->assertCreated()->json('id'));
    }

    private function goal(array $extra = []): array
    {
        $this->post(route('loyalty.goals.store'), $extra + ['metric' => 'visits', 'name' => 'بطاقة القهوة', 'amount' => 3, 'min' => 20, 'period' => 'lifetime', 'type' => 'voucher', 'reward' => 15, 'active' => 1, 'per_day' => 1])
            ->assertSessionHasNoErrors();

        return CustomerGoals::all($this->owner->establishment->fresh())[0];
    }

    private function visits(array $g): int
    {
        return (int) CustomerGoals::measure($this->customer->fresh(), $g);
    }

    public function test_one_visit_per_day_however_many_invoices_and_rewards_after_n_days(): void
    {
        $g = $this->goal();
        $this->assertTrue($g['per_day']);
        $this->assertSame('invoice', $g['min_basis']);

        // يوم واحد: فاتورة بألف ريال وفاتورتان أخريان = زيارة واحدة
        $this->sale($this->cake);
        $this->sale($this->cake);
        $this->sale($this->coffee, 3);
        $this->assertSame(1, $this->visits($g));
        $p = CustomerGoals::progressAll($this->customer->fresh())[0];
        $this->assertTrue($p['today']['counted']);

        // أيام متفرقة: كل يوم زيارة، والثالثة تكمل البطاقة
        Carbon::setTestNow(now()->addDay());
        $this->sale($this->coffee, 3);
        $this->assertSame(2, $this->visits($g));
        Carbon::setTestNow(now()->addDays(5));
        $this->assertSame(0, CustomerGoalReward::count());
        $this->sale($this->coffee, 3);
        $this->assertSame(3, $this->visits($g));
        $this->assertSame(1, CustomerGoalReward::where('reward_type', 'voucher')->count());

        // بلا «زيارة واحدة يوميًا» تُحسب كل فاتورة (السلوك القديم)
        $this->put(route('loyalty.goals.update', $g['key']), ['metric' => 'visits', 'amount' => 3, 'min' => 20, 'period' => 'lifetime', 'type' => 'voucher', 'reward' => 15, 'active' => 1, 'per_day' => 0])->assertSessionHasNoErrors();
        $this->assertSame(5, $this->visits(CustomerGoals::all($this->owner->establishment->fresh())[0]));
    }

    public function test_minimum_per_invoice_or_per_day_total(): void
    {
        // بالفاتورة الواحدة: فاتورتان بـ 11.5 (10 + الضريبة) في اليوم لا تبلغان 20
        $g = $this->goal();
        $this->sale($this->coffee);
        $this->sale($this->coffee);
        $this->assertSame(0, $this->visits($g));
        $this->assertFalse(CustomerGoals::progressAll($this->customer->fresh())[0]['today']['counted']);

        // بمجموع اليوم: الفاتورتان معًا تبلغان الحد = زيارة واحدة
        $this->put(route('loyalty.goals.update', $g['key']), ['metric' => 'visits', 'amount' => 3, 'min' => 20, 'period' => 'lifetime', 'type' => 'voucher', 'reward' => 15, 'active' => 1, 'per_day' => 1, 'min_basis' => 'day'])->assertSessionHasNoErrors();
        $g = CustomerGoals::all($this->owner->establishment->fresh())[0];
        $this->assertSame('day', $g['min_basis']);
        $this->assertSame(1, $this->visits($g));
        $this->get(route('loyalty.index'))->assertOk()->assertSee('زيارة واحدة يوميًا')->assertSee('مشتريات اليوم 20 ر.س فأكثر');
    }

    public function test_a_return_cancels_the_visit_when_the_day_falls_under_the_minimum(): void
    {
        $g = $this->goal(['min_basis' => 'day']);
        $a = $this->sale($this->coffee);
        $this->sale($this->coffee);
        $this->assertSame(1, $this->visits($g));

        $item = $a->items()->first();
        $this->post(route('invoices.returns', $a), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'], 'reason' => 'تغيير رأي',
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->visits($g), 'نزل مجموع اليوم تحت الحد فأُلغيت الزيارة');
    }

    public function test_visits_show_on_the_receipt_and_the_customer_card(): void
    {
        $this->goal();
        $inv = $this->sale($this->coffee, 3);

        $this->get(route('invoices.print', [$inv, 'format' => 'thermal']))->assertOk()->assertSee('بطاقة القهوة')->assertSee('1/3');
        $this->get(route('parties.show', $this->customer))->assertOk()->assertSee('بطاقة القهوة');
        $this->getJson(route('pos.goal', ['party' => $this->customer->id]))->assertOk()
            ->assertJsonPath('goal.per_day', true)->assertJsonPath('goal.today.counted', true);
    }

    /** بيع فيه سطر استبدال مكافأة «صنف مجاني» */
    private function redeemSale(int $rewardId, float $qty = 1, ?int $productId = null)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id,
            'items' => [['product_id' => $this->cake->id, 'quantity' => 1], ['product_id' => $productId ?? $this->coffee->id, 'quantity' => $qty, 'goal_reward_id' => $rewardId]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ]);
    }

    public function test_a_free_item_reward_is_kept_and_redeemed_once_at_the_pos(): void
    {
        $g = $this->goal(['type' => 'item', 'reward' => 1, 'reward_product_id' => $this->coffee->id]);
        $this->assertSame(['item', $this->coffee->id], [$g['type'], $g['product_id']]);
        $this->assertStringContainsString($this->coffee->name, CustomerGoals::rewardLabel($g));
        $this->post(route('loyalty.goals.update', $g['key']), ['_method' => 'PUT', 'metric' => 'visits', 'amount' => 3, 'period' => 'lifetime', 'type' => 'item', 'reward' => 1, 'active' => 1])
            ->assertSessionHasErrors('reward_product_id');

        // ثلاثة أيام: تكتمل البطاقة فتُحفظ المكافأة معلّقة (لا قسيمة ولا نقاط)
        foreach ([0, 1, 1] as $d) {
            Carbon::setTestNow(now()->addDays($d));
            $last = $this->sale($this->coffee, 3);
        }
        $r = CustomerGoalReward::sole();
        $this->assertSame(['item', $this->coffee->id, 1.0, null], [$r->reward_type, $r->product_id, (float) $r->quantity, $r->gift_card_id]);
        $this->getJson(route('pos.goal', ['party' => $this->customer->id]))->assertOk()
            ->assertJsonPath('free_items.0.id', $r->id)->assertJsonPath('free_items.0.product_id', $this->coffee->id);
        $this->get(route('parties.show', $this->customer))->assertOk()->assertSee('مكافآت بانتظار الاستبدال');
        $this->assertStringContainsString('مجانًا', CustomerGoals::visitsText($this->customer->fresh()));

        // صنف آخر أو كمية أكبر: مرفوض
        $this->redeemSale($r->id, 1, $this->cake->id)->assertUnprocessable();
        $this->redeemSale($r->id, 2)->assertUnprocessable();

        // الاستبدال: السطر بلا سعر، والمكافأة مستبدلة بالفاتورة، ولا تُستبدل مرة ثانية
        $inv = Invoice::findOrFail($this->redeemSale($r->id)->assertCreated()->json('id'));
        $free = $inv->items()->where('customer_goal_reward_id', $r->id)->sole();
        $this->assertSame([0.0, 0.0], [(float) $free->line_total, (float) $free->unit_price]);
        $this->assertSame($inv->id, $r->fresh()->redeemed_invoice_id);
        $this->assertSame([], CustomerGoals::pendingItems($this->customer->fresh()));
        $this->redeemSale($r->id)->assertUnprocessable();

        // عميل آخر لا يستبدل مكافأة غيره
        $other = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'آخر', 'is_customer' => true]);
        $r2 = CustomerGoalReward::create(['establishment_id' => $this->owner->establishment_id, 'party_id' => $this->customer->id, 'goal_key' => $g['key'], 'period_key' => 'x', 'cycle' => 9,
            'goal_amount' => 3, 'reward_type' => 'item', 'product_id' => $this->coffee->id, 'quantity' => 1, 'invoice_id' => $last->id]);
        $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'party_id' => $other->id,
            'items' => [['product_id' => $this->coffee->id, 'quantity' => 1, 'goal_reward_id' => $r2->id]], 'payments' => [['method' => 'cash', 'amount' => 100]]])->assertUnprocessable();

        // إرجاع الفاتورة التي استحقت المكافأة قبل استبدالها يلغيها
        $item = $last->items()->first();
        $this->post(route('invoices.returns', $last), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'], 'reason' => 'تغيير رأي',
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($r2->fresh()->cancelled_at);
    }
}
