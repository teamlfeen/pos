<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\User;
use App\Services\DashboardFigures;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** BUG-5123: الدفع الإلكتروني (حساب store_* من StorePayments::account) طريقة مستقلة في الوردية وتقرير Z ولوحة التحكم والتقرير، لا «تحويل» */
class ShiftOnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        $this->product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->first();
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 50]);
    }

    private function account(string $type, string $name, ?string $key = null): FinancialAccount
    {
        return FinancialAccount::create(['establishment_id' => $this->owner->establishment_id, 'type' => $type, 'name' => $name, 'system_key' => $key, 'is_active' => true, 'all_branches' => true]);
    }

    private function sell(FinancialAccount $to, string $ref): float
    {
        $total = (float) $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/total', [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->json('data.total');
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/sales', [
            'cash_register_id' => $this->register->id, 'client_uuid' => (string) Str::uuid(),
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'transfer', 'amount' => $total, 'financial_account_id' => $to->id, 'reference' => $ref]],
        ])->assertCreated();

        return $total;
    }

    public function test_online_payments_have_their_own_line_apart_from_bank_transfers(): void
    {
        $sessions = app(RegisterSessionService::class);
        $session = $this->register->openSession;
        $before = $sessions->summary($session)['methods'];
        $this->assertArrayNotHasKey('online', $before, 'بلا دفع إلكتروني لا يظهر سطره');

        $bank = $this->account('bank', 'الراجحي');
        $online = $this->account('wallet', 'محفظة مدفوعات المتجر الإلكتروني', 'store_wallet');
        $t1 = $this->sell($bank, 'TR-1');
        $t2 = $this->sell($online, 'APPLEPAY SBP1');

        $summary = $sessions->summary($session->fresh());
        $this->assertEqualsWithDelta($before['transfer']['in'] + $t1, $summary['methods']['transfer']['in'], 0.01);
        $this->assertEqualsWithDelta($t2, $summary['methods']['online']['in'], 0.01);
        $this->assertSame(['cash', 'card', 'transfer', 'online'], array_keys($summary['methods']));
        $labels = collect($summary['payments'])->pluck('label');
        $this->assertContains('دفع إلكتروني', $labels);
        $this->assertContains('الراجحي', $labels);
        $this->assertNotContains('محفظة مدفوعات المتجر الإلكتروني', $labels);

        $this->actingAs($this->owner)->get(route('sessions.show', $session))->assertOk()->assertSeeInOrder(['حسب طريقة الدفع', 'تحويل', 'دفع إلكتروني']);
        $this->actingAs($this->owner)->get(route('sessions.report', $session))->assertOk()->assertSee('دفع إلكتروني');

        $figures = new DashboardFigures($this->owner->establishment_id, collect([$this->register->branch_id]));
        $by = $figures->byMethod(now()->startOfDay(), now()->endOfDay());
        $this->assertEqualsWithDelta($t2, (float) $by->where('method', 'online')->where('direction', 'in')->sum('t'), 0.01);
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('دفع إلكتروني');
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/merchant/dashboard')->assertOk()
            ->assertJsonFragment(['method' => 'online', 'label' => 'دفع إلكتروني']);

        $this->actingAs($this->owner)->get(route('reports.show', ['key' => 'sales-by-payment']))->assertOk()->assertSee('دفع إلكتروني');
    }
}
