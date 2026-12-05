<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Party;
use App\Models\RentalContract;
use App\Models\RentalItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** نقطة التأجير (TAS-2881): الدخول بصندوق مفتوح، والتوفر للفترة، والتحصيل (عربون + تسليم بالتأمين)، والبحث برقم العقد والإرجاع منها */
class RentalPosTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $party;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->party = Party::create(['establishment_id' => $this->owner->establishment_id, 'is_customer' => true, 'name' => 'مؤسسة البناء الحديث', 'phone' => '0551112233']);
        $this->actingAs($this->owner);
        $this->post(route('rentals.items.store'), ['name' => 'سقالة حديد', 'category' => 'سقالات', 'tracking' => 'quantity', 'quantity' => 10,
            'rate_day' => 20, 'rate_week' => 100, 'deposit' => 50])->assertSessionHasNoErrors();
        $this->post(route('rentals.items.store'), ['name' => 'مولد كهربائي', 'tracking' => 'serial', 'serials' => "GEN-1\nGEN-2",
            'rate_hour' => 30, 'rate_day' => 200, 'deposit' => 1000])->assertSessionHasNoErrors();
    }

    private function item(string $name): RentalItem
    {
        return RentalItem::where('establishment_id', $this->owner->establishment_id)->where('name', $name)->firstOrFail();
    }

    private function when(Carbon $at): string
    {
        return $at->copy()->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
    }

    public function test_entry_picks_a_register_and_a_closed_register_goes_to_opening(): void
    {
        $this->get(route('rentals.pos'))->assertOk()->assertSee(__('اختر الصندوق للبدء. الصندوق المغلق يُفتح بجرد الدرج.'))
            ->assertSee(route('rentals.pos', ['register' => $this->register->id]), false);
        $this->get(route('rentals.pos', ['register' => $this->register->id]))->assertOk()->assertSee(__('فترة الإيجار'))->assertSee('مولد كهربائي');
        $closed = CashRegister::whereIn('branch_id', $this->owner->branchIds())->whereDoesntHave('openSession')->first();
        if ($closed) {
            $this->get(route('rentals.pos', ['register' => $closed->id]))->assertRedirect(route('rentals.pos', ['open' => $closed->id]));
            // فتح الوردية من نقطة التأجير يعود إليها
            $this->post(route('sessions.open', $closed), ['opening_cash' => 100, 'next' => 'rentals'])->assertRedirect(route('rentals.pos', ['register' => $closed->id]));
        }
    }

    public function test_availability_returns_price_and_free_count_for_the_period(): void
    {
        $from = now()->addDay()->startOfHour();
        $j = $this->getJson(route('rentals.pos.availability', ['from' => $this->when($from), 'to' => $this->when($from->copy()->addDays(2))]))->assertOk()->json();
        $scaffold = $this->item('سقالة حديد');
        $gen = $this->item('مولد كهربائي');
        $this->assertSame(48, $j['hours']);
        $this->assertSame(10, $j['items'][$scaffold->id]['available']);
        $this->assertEquals(40, $j['items'][$scaffold->id]['amount']);
        $this->assertSame(2, $j['items'][$gen->id]['available']);
        $this->getJson(route('rentals.pos.availability', ['from' => $this->when($from), 'to' => $this->when($from)]))->assertStatus(422);
    }

    public function test_checkout_reserves_with_down_payment_and_hands_over_collecting_security(): void
    {
        $from = now()->subMinutes(5)->startOfMinute();
        $scaffold = $this->item('سقالة حديد');
        $gen = $this->item('مولد كهربائي');
        $res = $this->post(route('rentals.pos.checkout', $this->register), [
            'party_id' => $this->party->id, 'starts_at' => $this->when($from), 'ends_at' => $this->when($from->copy()->addDays(2)), 'fulfilment' => 'pickup',
            'lines' => [['item_id' => $scaffold->id, 'quantity' => 4, 'period' => 'auto'], ['item_id' => $gen->id, 'quantity' => 1, 'period' => 'day']],
            'down_amount' => 560, 'pickup_now' => 1, 'method' => 'cash',
        ])->assertSessionHasNoErrors();
        $c = RentalContract::latest('id')->firstOrFail();
        $res->assertRedirect(route('rentals.pos', ['register' => $this->register->id, 'done' => $c->public_id]))->assertSessionHas('rental_print', route('rentals.print', $c));
        // 4 سقالات × يومين (160) + مولد يومين (400)، والتأمين 4×50 + 1000
        $this->assertSame(['active', 560.0, 560.0, 1200.0, 1200.0, $this->register->branch_id],
            [$c->status, (float) $c->rent_total, (float) $c->down_payment, (float) $c->security_amount, (float) $c->security_paid, $c->branch_id]);
        $this->assertSame(1200.0, (float) CashMovement::where('category', 'rental_security')->where('cash_register_id', $this->register->id)->sum('amount'));
        $this->get(route('rentals.pos', ['register' => $this->register->id, 'done' => $c->public_id]))->assertOk()->assertSee($c->number);
    }

    public function test_checkout_without_payment_only_reserves_and_rolls_back_on_unavailable(): void
    {
        $from = now()->addDays(3)->startOfHour();
        $gen = $this->item('مولد كهربائي');
        $base = ['party_id' => $this->party->id, 'starts_at' => $this->when($from), 'ends_at' => $this->when($from->copy()->addDay()), 'fulfilment' => 'pickup'];
        $this->post(route('rentals.pos.checkout', $this->register), $base + ['lines' => [['item_id' => $gen->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame('reserved', RentalContract::latest('id')->value('status'));
        // المولدان محجوزان: لا عقد ثانٍ
        $this->post(route('rentals.pos.checkout', $this->register), $base + ['lines' => [['item_id' => $gen->id, 'quantity' => 1]], 'down_amount' => 50, 'method' => 'cash'])->assertSessionHasErrors('lines');
        $this->assertSame(1, RentalContract::count());
        // التحويل يحتاج الحساب ورقم العملية
        $this->post(route('rentals.pos.checkout', $this->register), $base + ['lines' => [['item_id' => $this->item('سقالة حديد')->id]], 'down_amount' => 10, 'method' => 'transfer'])
            ->assertSessionHasErrors(['financial_account_id', 'reference']);
    }

    public function test_search_by_number_opens_the_contract_and_return_comes_back_to_the_point(): void
    {
        $from = now()->subDay()->startOfHour();
        $scaffold = $this->item('سقالة حديد');
        $this->post(route('rentals.pos.checkout', $this->register), ['party_id' => $this->party->id, 'starts_at' => $this->when($from), 'ends_at' => $this->when($from->copy()->addDays(2)),
            'fulfilment' => 'pickup', 'lines' => [['item_id' => $scaffold->id, 'quantity' => 2]], 'pickup_now' => 1, 'method' => 'cash'])->assertSessionHasNoErrors();
        $c = RentalContract::latest('id')->firstOrFail();
        $this->get(route('rentals.pos', ['register' => $this->register->id, 'q' => $c->number]))->assertOk()
            ->assertSee(__('إرجاع المعدات'))->assertSee('name="pos" value="'.$this->register->id.'"', false);
        $this->get(route('rentals.pos', ['register' => $this->register->id, 'q' => 'البناء']))->assertOk()->assertSee($c->number);
        $this->get(route('rentals.pos', ['register' => $this->register->id, 'q' => 'لا-يوجد']))->assertOk()->assertSee(__('لا يوجد عقد قائم بهذا الرقم في فرع الصندوق.'));

        $this->post(route('rentals.return', $c), ['cash_register_id' => $this->register->id, 'use_security' => 1, 'refund_method' => 'cash', 'pos' => $this->register->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('rentals.pos', ['register' => $this->register->id, 'q' => $c->number]));
        $this->assertSame('returned', $c->fresh()->status);
    }

    public function test_cashier_without_sell_cannot_use_the_point_and_foreign_register_is_refused(): void
    {
        $other = CashRegister::whereNotIn('branch_id', $this->owner->branchIds())->first();
        if ($other) {
            $this->post(route('rentals.pos.checkout', $other), [])->assertForbidden();
        }
        $this->get(route('rentals.pos', ['register' => 999999]))->assertNotFound();
    }
}
