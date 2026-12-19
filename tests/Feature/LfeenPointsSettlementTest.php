<?php

namespace Tests\Feature;

use App\Accounting\LedgerAudit;
use App\Models\CashRegister;
use App\Models\CustomerAccount;
use App\Models\CustomerAccountLink;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\LfeenPointTransaction;
use App\Models\LfeenSettlement;
use App\Models\Party;
use App\Models\PlatformAdmin;
use App\Models\Product;
use App\Models\User;
use App\Platform\LfeenPoints;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تسوية نقاط لفين الشهرية مع المتجر (TAS-3375): الإعداد والدفع من /admin، وقيد التصفية في دفتر المتجر، وكشف المتجر */
class LfeenPointsSettlementTest extends TestCase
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
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل لفين', 'code' => 'C-LP', 'phone' => '0555000111', 'is_customer' => true]);
        $account = CustomerAccount::create(['phone' => '0555000111', 'name' => 'عميل لفين']);
        CustomerAccountLink::create(['customer_account_id' => $account->id, 'establishment_id' => $this->owner->establishment_id, 'party_id' => $this->customer->id, 'consented_at' => now()]);
        $this->product = Product::where('type', 'stock')->where('track_batches', false)->first();
        $this->product->update(['price' => 115, 'cost' => 60]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 50]);
    }

    private function sale(array $payments): void
    {
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]], 'payments' => $payments,
        ])->assertCreated();
    }

    private function balance(string $key): float
    {
        $a = LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', $key)->first();
        $q = JournalLine::where('ledger_account_id', $a->id);

        return $a->natural((float) $q->sum('debit'), (float) $q->sum('credit'));
    }

    private function audit(): array
    {
        return collect(LedgerAudit::run($this->owner->establishment_id))->firstWhere('key', 'lfeen_points');
    }

    public function test_monthly_settlement_paid_from_admin_clears_the_store_account(): void
    {
        $est = $this->owner->establishment_id;
        $this->actingAs($this->owner)->get(route('accounting.lfeen-points'))->assertNotFound();
        LfeenPoints::save(['enabled' => true, 'stores' => 'all']);

        // ديسمبر: كسب 230 (رسوم 11.50)، ثم استبدال 11.50 وكسب 218 (رسوم 10.90) → الصافي 11.50 − 22.40 = −10.90 على المتجر
        $this->sale([['method' => 'cash', 'amount' => 230]]);
        $this->sale([['method' => 'lfeen_points', 'amount' => 11.5], ['method' => 'cash', 'amount' => 218.5]]);
        $this->assertEqualsWithDelta(10.9, $this->balance('lfeen_points_account'), 0.001);
        $this->assertTrue($this->audit()['ok']);
        $this->get(route('accounting.lfeen-points'))->assertOk()->assertSee('data-lfeen-statement', false)->assertSee('نقاط لفين');

        // أول يناير: الأمر الشهري يُعدّ تسوية ديسمبر، وتكراره لا ينشئ أخرى
        Carbon::setTestNow(Carbon::parse('2027-01-01 01:10', config('app.display_timezone')));
        $this->sale([['method' => 'cash', 'amount' => 230]]); // يناير: لا تدخل تسوية ديسمبر
        $this->artisan('lfeen-points:settle')->expectsOutput('تسويات نقاط لفين: 1')->assertSuccessful();
        $s = LfeenSettlement::where('establishment_id', $est)->sole();
        $this->assertSame(3, LfeenPointTransaction::where('lfeen_settlement_id', $s->id)->count());
        $this->artisan('lfeen-points:settle')->assertSuccessful();
        $this->assertSame(1, LfeenSettlement::where('establishment_id', $est)->count());
        $this->assertSame('2026-12-01', $s->period_start->toDateString());
        $this->assertSame('LPS-202612-'.$est, $s->number);
        $this->assertSame(448, $s->issued_points);
        $this->assertEqualsWithDelta(22.4, (float) $s->issued_fee, 0.001);
        $this->assertSame(230, $s->redeemed_points);
        $this->assertEqualsWithDelta(11.5, (float) $s->redeemed_value, 0.001);
        $this->assertEqualsWithDelta(-10.9, (float) $s->net, 0.001);
        $this->assertSame(3, LfeenPointTransaction::where('lfeen_settlement_id', $s->id)->count());
        $this->assertSame(1, LfeenPointTransaction::whereNull('lfeen_settlement_id')->where('type', 'earn')->count());

        // إدارة لفين تسجّل الدفع: يُصفّى 2113 بالصافي مقابل حساب المتجر، والفحص يبقى سليمًا
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.lfeen-points.index'))->assertOk()->assertSee($s->number)->assertSee('data-lfeen-settlement-pay', false);
        $this->actingAs($admin, 'platform')->post(route('admin.lfeen-points.pay', $s), ['reference' => 'TRX-991'])->assertRedirect()->assertSessionHas('status');
        $s->refresh();
        $this->assertSame('paid', $s->status);
        $this->assertNotNull($s->financial_account_id);
        $this->assertSame($admin->id, $s->paid_by_admin_id);
        // بقي في الحساب رسوم كسب يناير فقط (11.50)
        $this->assertEqualsWithDelta(11.5, $this->balance('lfeen_points_account'), 0.001);
        $this->assertTrue($this->audit()['ok']);
        $this->assertEqualsWithDelta(11.5, -$this->audit()['actual'], 0.001);

        // لا يُدفع مرتين، والإعداد اليدوي لشهر مستقبلي مرفوض
        $this->actingAs($admin, 'platform')->post(route('admin.lfeen-points.pay', $s), ['reference' => 'TRX-992'])->assertSessionHas('error');
        $this->actingAs($admin, 'platform')->post(route('admin.lfeen-points.settle'), ['month' => '2027-03'])->assertSessionHasErrors('month');

        // إعادة الترحيل تعيد قيد التسوية نفسه
        app(\App\Accounting\Ledger::class)->rebuild($est);
        $this->assertEqualsWithDelta(11.5, $this->balance('lfeen_points_account'), 0.001);

        // يناير من /admin يدويًا، وكشف المتجر يعرض التسويتين
        $this->actingAs($admin, 'platform')->post(route('admin.lfeen-points.settle'), ['month' => '2027-01'])->assertSessionHas('status');
        $this->assertSame(2, LfeenSettlement::where('establishment_id', $est)->count());
        $this->actingAs($this->owner)->get(route('accounting.lfeen-points'))->assertOk()->assertSee('LPS-202612-'.$est)->assertSee('LPS-202701-'.$est)->assertSee('TRX-991');
    }
}
