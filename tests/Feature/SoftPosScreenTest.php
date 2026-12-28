<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\DisplayPairing;
use App\Models\Invoice;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\TerminalTransaction;
use App\Models\User;
use App\Payments\Terminals\TerminalManager;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** الدفع اللاتلامسي (SoftPOS) من خلف شاشة العميل عبر «هلا» و«شور باي» (TAS-3614) */
class SoftPosScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashRegister $register;

    private PaymentTerminal $terminal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
        $this->terminal = PaymentTerminal::where('branch_id', $this->register->branch_id)->where('integration', 'integrated')->first()
            ?? PaymentTerminal::where('branch_id', $this->register->branch_id)->firstOrFail();
        $this->terminal->update(['integration' => 'integrated', 'driver' => 'screen_simulator', 'cash_register_id' => $this->register->id, 'is_active' => true]);
    }

    private function screen(?CashRegister $register = null, bool $online = true): DisplayPairing
    {
        return DisplayPairing::create([
            'cash_register_id' => ($register ?? $this->register)->id, 'origin' => 'pos', 'status' => 'paired', 'paired_at' => now(),
            'token' => Str::random(40), 'secret' => Str::random(48), 'last_seen_at' => $online ? now() : now()->subMinutes(10),
        ]);
    }

    private function start(float $amount = 80)
    {
        return $this->actingAs($this->cashier)->postJson(route('terminals.bridge.start', $this->terminal), ['cash_register_id' => $this->register->id, 'amount' => $amount]);
    }

    private function sell(float $amount, ?string $uuid)
    {
        $p = Product::first();
        $p->update(['price' => $amount]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 10]);

        return $this->actingAs($this->cashier)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => $amount, 'payment_terminal_id' => $this->terminal->id, 'terminal_transaction' => $uuid]]]);
    }

    public function test_amount_goes_to_the_customer_screen_and_the_approved_result_issues_the_invoice(): void
    {
        $screen = $this->screen();
        $this->assertTrue(app(TerminalManager::class)->runsOnScreen($this->terminal));

        $start = $this->start(80)->assertOk()->assertJsonPath('terminal.mode', 'screen')->assertJsonPath('minor', 8000);
        $uuid = $start->json('uuid');
        $this->getJson($start->json('status_url'))->assertJson(['status' => 'pending', 'claimed' => false]);
        // بانتظار الشاشة لا تصدر الفاتورة
        $this->sell(80, $uuid)->assertUnprocessable()->assertJsonValidationErrors('payments');
        auth()->logout();

        // الشاشة ترى المبلغ في حالتها (ولو لم تتغير السلة)، ثم تلتقطه
        $pay = $this->getJson(route('screens.state', $screen->secret))->assertOk()
            ->assertJsonPath('pay.uuid', $uuid)->assertJsonPath('pay.minor', 8000)->assertJsonPath('pay.provider.simulator', true)->json('pay');
        $this->postJson($pay['claim_url'], ['nfc' => 'on', 'app' => 'lfeen'])->assertOk();
        $this->actingAs($this->cashier)->getJson($start->json('status_url'))->assertJson(['claimed' => true]);
        // بعد أن بدأ العميل لا يلغيها الكاشير
        $this->postJson($start->json('cancel_url'))->assertStatus(409)->assertJsonPath('status', 'pending');
        auth()->logout();

        $this->postJson($pay['result_url'], ['status' => 'approved', 'rrn' => '998877665544', 'auth_code' => '123456', 'card_scheme' => 'MADA', 'masked_pan' => '446404******4242', 'amount' => 80])
            ->assertOk()->assertJson(['approved' => true]);
        // إعادة الإرسال بعد انقطاع لا تكرر الحركة
        $this->postJson($pay['result_url'], ['status' => 'approved', 'rrn' => '998877665544'])->assertOk();
        $this->assertSame(1, CashMovement::where('reference', '998877665544')->count());
        $tx = TerminalTransaction::where('uuid', $uuid)->first();
        $this->assertSame(['approved', 'screen', $screen->id, 'on'], [$tx->status, $tx->raw['via'], $tx->raw['screen'], $tx->raw['device']['nfc']]);
        // انتهت العملية فتختفي من الشاشة التي كانت تعرضها
        $this->getJson(route('screens.state', ['secret' => $screen->secret, 'pay' => $uuid]))->assertOk()->assertJsonPath('pay', null);

        $this->actingAs($this->cashier)->getJson($start->json('status_url'))->assertJson(['status' => 'approved', 'rrn' => '998877665544']);
        $res = $this->sell(80, $uuid)->assertCreated();
        $payment = Invoice::find($res->json('id'))->payments->first();
        $this->assertSame('998877665544', $payment->reference);
        $this->assertSame('invoice', CashMovement::find($payment->cash_movement_id)->source_type);
        $this->sell(80, $uuid)->assertUnprocessable();
    }

    public function test_declined_and_customer_cancelled_results_do_not_issue_an_invoice(): void
    {
        $screen = $this->screen();
        $invoices = Invoice::count();
        $moves = CashMovement::where('payment_terminal_id', $this->terminal->id)->count();
        foreach (['declined' => ['response_code' => '51', 'message' => 'الرصيد غير كافٍ'], 'cancelled' => ['message' => 'ألغى العميل الدفع من الشاشة.']] as $status => $extra) {
            $uuid = $this->start(30)->json('uuid');
            $pay = $this->getJson(route('screens.state', $screen->secret))->json('pay');
            $this->postJson($pay['claim_url'])->assertOk();
            $this->postJson($pay['result_url'], ['status' => $status] + $extra)->assertOk()->assertJson(['approved' => false, 'status' => $status]);
            $this->sell(30, $uuid)->assertUnprocessable()->assertJsonValidationErrors('payments');
        }
        $this->assertSame($moves, CashMovement::where('payment_terminal_id', $this->terminal->id)->count());
        $this->assertSame($invoices, Invoice::count());
    }

    public function test_cashier_cancels_before_the_customer_starts_and_the_screen_drops_it(): void
    {
        $screen = $this->screen();
        $start = $this->start(25);
        $this->postJson($start->json('cancel_url'))->assertOk()->assertJsonPath('status', 'cancelled');
        auth()->logout();
        $pay = $start->json('uuid');
        $this->getJson(route('screens.state', ['secret' => $screen->secret, 'pay' => $pay]))->assertOk()->assertJsonPath('pay', null);
        $this->postJson(route('screens.pay.claim', [$screen->secret, $pay]))->assertStatus(409);
    }

    public function test_one_screen_claims_and_other_screens_or_registers_cannot_touch_it(): void
    {
        $a = $this->screen();
        $b = $this->screen();
        $other = CashRegister::where('id', '!=', $this->register->id)->first();
        $c = $this->screen($other);
        $uuid = $this->start(40)->json('uuid');
        auth()->logout();

        $this->getJson(route('screens.state', $c->secret))->assertNoContent();
        $this->postJson(route('screens.pay.claim', [$c->secret, $uuid]))->assertNotFound();
        $this->postJson(route('screens.pay.claim', [$a->secret, $uuid]))->assertOk();
        // الشاشة الثانية للصندوق نفسه لا تراها ولا تلتقطها ولا ترسل نتيجتها
        $this->getJson(route('screens.state', $b->secret))->assertNoContent();
        $this->postJson(route('screens.pay.claim', [$b->secret, $uuid]))->assertStatus(409);
        $this->postJson(route('screens.pay.result', [$b->secret, $uuid]), ['status' => 'approved', 'rrn' => '1'])->assertStatus(409);
        // بدأ العميل الدفع: محاولة جديدة لا تُفتح بل تُنتظر هذه (TAS-4036)، ومبلغ مخصوم مختلف لا يُسجَّل مقبولًا
        $this->start(50)->assertStatus(409)->assertJsonPath('pending.uuid', $uuid);
        auth()->logout();
        $this->postJson(route('screens.pay.result', [$a->secret, $uuid]), ['status' => 'approved', 'rrn' => '3', 'amount' => 4])->assertJsonPath('status', 'failed');
        // نتيجة بلا التقاط مرفوضة
        $uuid2 = $this->start(50)->assertOk()->json('uuid');
        auth()->logout();
        $this->postJson(route('screens.pay.result', [$a->secret, $uuid2]), ['status' => 'approved', 'rrn' => '2'])->assertStatus(409);
    }

    public function test_start_needs_an_online_screen_and_an_activated_provider(): void
    {
        // لا شاشة متصلة بالصندوق
        $this->start()->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->screen(online: false);
        $this->start()->assertUnprocessable();
        $this->screen();
        $this->start()->assertOk();

        // «هلا» و«شور باي» بلا عقد Intent من المزوّد: غير مفعّلين ولا يُرسل إليهما شيء
        foreach (['hala', 'surepay'] as $driver) {
            $this->terminal->update(['driver' => $driver]);
            config(["softpos.providers.$driver.action" => null]);
            $this->start()->assertUnprocessable()->assertJsonValidationErrors('amount');
            config(["softpos.providers.$driver.package" => 'sa.provider.softpos', "softpos.providers.$driver.action" => 'sa.provider.softpos.PURCHASE']);
            $res = $this->start(12.5)->assertOk()->assertJsonPath('terminal.mode', 'screen');
            auth()->logout();
            $screen = DisplayPairing::where('cash_register_id', $this->register->id)->where('last_seen_at', '>=', now()->subMinute())->first();
            $this->getJson(route('screens.state', $screen->secret))
                ->assertJsonPath('pay.uuid', $res->json('uuid'))
                ->assertJsonPath('pay.provider.intent.action', 'sa.provider.softpos.PURCHASE')
                ->assertJsonPath('pay.provider.simulator', false)
                ->assertJsonPath('pay.provider.terminal_id', $this->terminal->terminal_id);
            $this->actingAs($this->cashier)->postJson($res->json('cancel_url'))->assertJsonPath('status', 'cancelled');
        }
    }

    public function test_screen_simulator_is_hidden_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->assertArrayNotHasKey('screen_simulator', TerminalManager::available());
        $this->assertArrayHasKey('hala', TerminalManager::available());
        $this->assertArrayHasKey('surepay', TerminalManager::available());
        $this->assertFalse(app(TerminalManager::class)->runsOnScreen($this->terminal));
        $this->app['env'] = 'testing';
    }
}
