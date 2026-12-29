<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** إغلاق الوردية من تطبيق الموظف (TAS-3705): طرق الدفع الفعلية، وحركات الصندوق، وعدّ الفئات بإعداد التاجر، وتقرير Z برقم وباركود */
class ShiftCloseTest extends TestCase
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

    private function sell(array $payments): void
    {
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/sales', [
            'cash_register_id' => $this->register->id, 'client_uuid' => (string) Str::uuid(),
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'payments' => $payments,
        ])->assertCreated();
    }

    private function total(): float
    {
        return (float) $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/pos/total', [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ])->json('data.total');
    }

    private function shift(): array
    {
        return $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/registers/'.$this->register->id.'/session')->assertOk()->json('data');
    }

    private function setPolicy(bool $denominations): void
    {
        $est = $this->owner->establishment;
        $settings = $est->settings ?? [];
        $settings['policies']['pos']['shift_denominations'] = $denominations;
        $est->update(['settings' => $settings]);
    }

    public function test_the_shift_shows_each_payment_way_used_and_the_other_drawer_movements(): void
    {
        $tabby = FinancialAccount::create(['establishment_id' => $this->owner->establishment_id, 'type' => 'bnpl', 'name' => 'تابي', 'is_active' => true, 'all_branches' => true]);
        $total = $this->total();
        $this->sell([['method' => 'cash', 'amount' => $total]]);
        $this->sell([['method' => 'transfer', 'amount' => $total, 'financial_account_id' => $tabby->id, 'reference' => 'TB-1']]);
        $session = $this->register->openSession;
        // المصروف بنوعه (TAS-4134): بلا نوع = «مصروف — أخرى»
        $before = collect($this->shift()['session']['summary']['movements'])->firstWhere('label', 'مصروف — أخرى') ?? ['out' => 0, 'count' => 0];
        CashMovement::create([
            'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'cash_register_id' => $this->register->id,
            'register_session_id' => $session->id, 'direction' => 'out', 'method' => 'cash', 'amount' => 35, 'financial_account_id' => $this->register->cash_account_id,
            'category' => 'expense', 'description' => 'ماء للمحل', 'user_id' => $this->owner->id,
        ]);

        $summary = $this->shift()['session']['summary'];
        $byLabel = collect($summary['payments'])->keyBy('label');
        $this->assertEquals($total, $byLabel['نقد']['net']);
        $this->assertEquals($total, $byLabel['تابي']['net']);
        $this->assertSame(1, $byLabel['تابي']['count']);
        $this->assertArrayNotHasKey('شبكة', $byLabel->all()); // لا تُعرض طريقة لم تُستخدم
        $expense = collect($summary['movements'])->firstWhere('label', 'مصروف — أخرى');
        $this->assertSame('expense', $expense['category']);
        $this->assertEquals($before['out'] + 35, $expense['out']);
        $this->assertSame($before['count'] + 1, $expense['count']);
        $this->assertNull(collect($summary['movements'])->firstWhere('category', 'sale')); // البيع في طرق الدفع لا هنا
    }

    public function test_close_by_denominations_returns_the_z_number_and_the_report_has_its_barcode(): void
    {
        $this->sell([['method' => 'cash', 'amount' => $this->total()]]);
        $s = $this->shift();
        $this->assertFalse($s['count_denominations']);
        $this->assertContains(500, $s['denominations']);

        $closed = $this->postJson('/api/v1/sessions/'.$s['session']['key'].'/close', ['denominations' => ['500' => 1, '50' => 2, '1' => 0]])
            ->assertOk()->json('data');
        $this->assertEquals(600, $closed['counted_cash']);
        $this->assertEquals(round(600 - $s['session']['summary']['expected_cash'], 2), $closed['difference']);
        $this->assertMatchesRegularExpression('/^Z-[A-Z0-9-]+-\d{5}$/', $closed['number']);

        $this->app['auth']->forgetGuards();
        $this->get($closed['print']['url'])->assertOk()->assertSee($closed['number'])->assertSee('data:image/svg+xml', false)
            ->assertSee('500')->assertSee('نقد');

        // التسلسل لكل صندوق: الوردية التالية تأخذ الرقم التالي
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/registers/'.$this->register->id.'/session', ['opening_cash' => 100])->assertCreated();
        $next = $this->register->fresh()->openSession->zNumber();
        $this->assertSame((int) substr($closed['number'], -5) + 1, (int) substr($next, -5));
    }

    public function test_when_the_merchant_requires_denominations_a_typed_total_is_refused(): void
    {
        $this->setPolicy(true);
        $s = $this->shift();
        $this->assertTrue($s['count_denominations']);

        $this->postJson('/api/v1/sessions/'.$s['session']['key'].'/close', ['counted_cash' => 100])
            ->assertUnprocessable()->assertJsonValidationErrors('denominations');
        $this->assertNotNull($this->register->fresh()->openSession);

        $this->postJson('/api/v1/sessions/'.$s['session']['key'].'/close', ['denominations' => ['100' => 3]])->assertOk()->assertJsonPath('data.counted_cash', 300);
    }

    public function test_the_web_close_follows_the_same_setting_and_the_merchant_saves_it(): void
    {
        $this->actingAs($this->owner)->put(route('sales-policies.update', 'pos'), ['credit' => 1, 'bnpl' => 1, 'customer_prompt' => 'off', 'shift_denominations' => 1])
            ->assertSessionHasNoErrors();
        $this->assertTrue($this->owner->establishment->fresh()->settings['policies']['pos']['shift_denominations']);

        $session = $this->register->openSession;
        $this->actingAs($this->owner)->get(route('sessions.show', $session))->assertOk()->assertSee('data-counted', false)->assertSee('readonly', false);
        $this->actingAs($this->owner)->post(route('sessions.close', $session), ['counted_cash' => 50])->assertSessionHasErrors('denominations');
        $this->assertTrue($session->fresh()->isOpen());
    }
}
