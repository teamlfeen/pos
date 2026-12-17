<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CreditLimitTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل الآجل', 'code' => 'C-CL', 'is_customer' => true, 'credit_limit' => 1000]);
        $this->product = Product::where('type', 'stock')->where('track_batches', false)->first();
        $this->product->update(['price' => 200, 'cost' => 100]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 50]);
    }

    private function sale(float $credit, int $qty = 3)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
            'payments' => [['method' => 'credit', 'amount' => $credit]],
        ]);
    }

    public function test_sale_over_the_credit_limit_is_rejected(): void
    {
        $this->sale(600)->assertCreated();
        $this->sale(600)->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->assertEqualsWithDelta(600, (float) $this->customer->fresh()->balance, 0.001);
    }

    public function test_concurrent_credit_sale_cannot_exceed_the_limit(): void
    {
        $count = Invoice::count();
        // بيع آجل آخر للعميل نفسه اكتمل بعد أن قرأ هذا البيع الرصيد (0) وقبل أن يقفل العميل
        $done = false;
        Party::retrieved(function (Party $p) use (&$done) {
            if (! $done && $p->id === $this->customer->id) {
                $done = true;
                DB::table('parties')->where('id', $p->id)->update(['balance' => 600]);
            }
        });
        $this->sale(600)->assertUnprocessable()->assertJsonValidationErrors('payments');
        $this->assertTrue($done);
        $this->assertSame($count, Invoice::count());
    }
}
