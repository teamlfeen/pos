<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchasePaymentModeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $supplier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->first();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('is_purchasable', true)->first();
        $this->actingAs($this->owner);
    }

    private function buy(array $extra, ?Location $location = null): Purchase
    {
        $location ??= Location::whereIn('branch_id', $this->owner->branchIds())->where('type', 'warehouse')->first();
        $this->post(route('purchases.store'), [
            'party_id' => $this->supplier->id, 'location_id' => $location->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_cost' => 100]],
        ] + $extra)->assertSessionHasNoErrors();

        return Purchase::where('kind', 'purchase')->latest('id')->first();
    }

    public function test_form_offers_cash_transfer_and_pay_later(): void
    {
        $this->get(route('purchases.index'))->assertOk()->assertSee('name="pay_mode"', false)->assertSee('ادفع لاحقًا');
    }

    /** منشأة بلا أصناف مخزنية قابلة للشراء (مطعم جديد): الصفحة تفتح وسطر الشراء لا يقرأ صنفًا غير موجود */
    public function test_page_opens_without_purchasable_products(): void
    {
        Product::where('establishment_id', $this->owner->establishment_id)->update(['is_purchasable' => false]);
        $this->get(route('purchases.index'))->assertOk()
            ->assertSee('const pProducts = []', false)
            ->assertSee("if (!p) { us.innerHTML = ''; cost.value = ''; return; }", false);
    }

    public function test_pay_later_ignores_any_amounts_and_keeps_everything_on_credit(): void
    {
        $register = CashRegister::whereIn('branch_id', $this->owner->branchIds())->first();
        $p = $this->buy(['pay_mode' => 'later', 'cash_register_id' => $register->id, 'payments' => [['method' => 'cash', 'amount' => 50]]]);
        $this->assertSame('unpaid', $p->payment_status);
        $this->assertEquals(0, (float) $p->paid);
        $this->assertSame(0, CashMovement::where('source_type', $p->getMorphClass())->where('source_id', $p->id)->count());
    }

    public function test_cash_can_come_from_a_register_in_another_branch(): void
    {
        $registers = CashRegister::whereIn('branch_id', $this->owner->branchIds())->where('is_active', true)->get();
        $location = Location::whereIn('branch_id', $this->owner->branchIds())->where('type', 'warehouse')->first();
        $other = $registers->first(fn ($r) => $r->branch_id !== $location->branch_id);
        $this->assertNotNull($other, 'السيدر فيه أكثر من فرع بصناديق');

        $p = $this->buy(['pay_mode' => 'cash', 'cash_register_id' => $other->id, 'payments' => [['method' => 'cash', 'amount' => 100]]], $location);
        $this->assertSame('partial', $p->payment_status);
        $m = CashMovement::where('source_type', $p->getMorphClass())->where('source_id', $p->id)->sole();
        $this->assertSame([$other->id, $other->branch_id, 'cash'], [$m->cash_register_id, $m->branch_id, $m->method]);
    }
}
