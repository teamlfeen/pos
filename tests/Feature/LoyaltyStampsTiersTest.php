<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerGoalReward;
use App\Models\Invoice;
use App\Models\LoyaltyTransaction;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\CustomerGoals;
use App\Services\Loyalty;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** أنواع برنامج الولاء: بطاقة الأختام (زيارات أو أصناف) ومستويات العملاء */
class LoyaltyStampsTiersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $customer;

    private Product $product;

    private Product $other;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        DB::table('promotions')->delete();
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل الأختام', 'code' => 'C-STAMP', 'is_customer' => true]);
        [$this->product, $this->other] = Product::where('type', 'stock')->where('track_batches', false)->whereDoesntHave('units')->whereDoesntHave('branchPrices')->take(2)->get()->all();
        $this->product->update(['price' => 100]);
        $this->other->update(['price' => 50]);
        DB::table('stock_levels')->where('location_id', $this->register->location_id)->whereIn('product_id', [$this->product->id, $this->other->id])->update(['quantity' => 100]);
        $this->actingAs($this->owner)->put(route('loyalty.update'), [
            'enabled' => 1, 'earn_rate' => 1, 'point_value' => 0.1, 'min_redeem' => 50, 'max_redeem_pct' => 50, 'expiry_months' => 12,
        ])->assertSessionHasNoErrors();
    }

    private function sale(array $lines)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id,
            'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1]], $lines),
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ])->assertCreated();
    }

    public function test_visits_stamp_card_rewards_every_n_invoices_above_the_minimum(): void
    {
        $this->post(route('loyalty.goals.store'), ['metric' => 'visits', 'amount' => 3, 'min' => 60, 'period' => 'invoice', 'type' => 'voucher', 'reward' => 20, 'active' => 1])
            ->assertSessionHasErrors('period');
        $this->post(route('loyalty.goals.store'), ['metric' => 'visits', 'name' => 'بطاقة الزيارات', 'amount' => 3, 'min' => 60, 'per_day' => 0, 'period' => 'lifetime', 'type' => 'voucher', 'reward' => 20, 'active' => 1])
            ->assertSessionHasNoErrors();

        $this->sale([[$this->other, 1]]); // 57.5 مع الضريبة أو 50: أقل من 60 فلا تُحسب
        $this->sale([[$this->product, 1]]);
        $this->sale([[$this->product, 1]]);
        $p = CustomerGoals::progress($this->customer->fresh());
        $this->assertSame('visits', $p['metric']);
        $this->assertEquals(2, $p['into']);
        $this->assertSame(3, $p['stamps']);
        $this->assertSame(0, CustomerGoalReward::count());

        $r = $this->sale([[$this->product, 1]]);
        $this->assertStringContainsString('اكتملت بطاقة الأختام: قسيمة 20.00', $r->json('goal_rewards.0'));
        $this->assertSame(1, CustomerGoalReward::where('reward_type', 'voucher')->count());
        $this->assertEquals(0, CustomerGoals::progress($this->customer->fresh())['into']); // تبدأ بطاقة جديدة
        $this->get(route('parties.show', $this->customer))->assertOk()->assertSee('بطاقة الزيارات')->assertSee('اكتملت 1 بطاقة');
    }

    public function test_items_stamp_card_counts_only_scoped_products_and_returns_reduce_it(): void
    {
        $this->post(route('loyalty.goals.store'), ['metric' => 'items', 'amount' => 5, 'period' => 'lifetime', 'scope' => 'products', 'type' => 'points', 'reward' => 300, 'active' => 1])
            ->assertSessionHasErrors('product_ids');
        $this->post(route('loyalty.goals.store'), ['metric' => 'items', 'amount' => 5, 'period' => 'lifetime', 'scope' => 'products', 'product_ids' => [$this->product->id], 'type' => 'points', 'reward' => 300, 'active' => 1])
            ->assertSessionHasNoErrors();
        $goal = CustomerGoals::all($this->owner->establishment->fresh())[0];
        $this->assertSame([$this->product->id], $goal['ids']);

        $this->sale([[$this->product, 3], [$this->other, 10]]);
        $this->assertEquals(3, CustomerGoals::measure($this->customer, $goal));
        $r = $this->sale([[$this->product, 2]]);
        $this->assertStringContainsString('300 نقطة', $r->json('goal_rewards.0'));
        $this->get(route('loyalty.index'))->assertOk()->assertSee('بطاقة 5 قطع');
    }

    public function test_tiers_give_automatic_discount_and_point_multiplier(): void
    {
        $this->post(route('loyalty.tiers.store'), ['name' => 'بلا ميزة', 'min' => 100])->assertSessionHasErrors('discount');
        $this->post(route('loyalty.tiers.store'), ['name' => 'فضي', 'min' => 100, 'multiplier' => 2])->assertSessionHasNoErrors();
        $this->post(route('loyalty.tiers.store'), ['name' => 'ذهبي', 'min' => 1000, 'discount' => 10, 'multiplier' => 3])->assertSessionHasNoErrors();
        $this->post(route('loyalty.tiers.store'), ['name' => 'مكرر', 'min' => 1000, 'discount' => 5])->assertSessionHasErrors('min');

        // قبل أي شراء: بلا مستوى
        $first = Invoice::find($this->sale([[$this->product, 1]])->json('invoice.id') ?? Invoice::latest('id')->value('id'));
        $this->assertNull($first->items()->first()->promotion_name);
        $earned = LoyaltyTransaction::where('invoice_id', $first->id)->value('points');
        $this->assertSame((int) floor((float) $first->total), $earned);

        // بعدها فضي: النقاط مضاعفة بلا خصم
        $this->assertSame('فضي', Loyalty::tierFor($this->customer->fresh())['name']);
        $second = Invoice::latest('id')->find($this->sale([[$this->product, 1]]) ? Invoice::latest('id')->value('id') : null);
        $this->assertSame((int) floor((float) $second->total * 2), LoyaltyTransaction::where('invoice_id', $second->id)->value('points'));

        // ذهبي: خصم 10% تلقائي على السطر ونقاط × 3
        $this->sale([[$this->product, 10]]);
        $this->assertSame('ذهبي', Loyalty::tierFor($this->customer->fresh())['name']);
        $this->sale([[$this->product, 1]]);
        $line = Invoice::latest('id')->first()->items()->first();
        $this->assertSame('خصم ذهبي', $line->promotion_name);
        $this->assertNull($line->promotion_id);
        $this->assertEqualsWithDelta(10.0, (float) $line->promotion_discount, 0.01); // 10% من سعر 100

        $pos = $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('data-tier="ذهبي"', false);
        $this->assertSame('ذهبي', $pos->viewData('partyTiers')[$this->customer->id]['name']);
        $this->get(route('parties.show', $this->customer))->assertSee('★ ذهبي');
        $this->get(route('loyalty.index'))->assertOk()->assertSee('مستويات العملاء')->assertSee('النقاط × 3');
    }
}
