<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\PosVoid;
use App\Models\Product;
use App\Models\User;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosVoidLogTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
        $this->product = Product::where('establishment_id', $this->cashier->establishment_id)->first();
    }

    private function send(array $events, ?CashRegister $register = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->cashier)->postJson(route('pos.voids'), ['cash_register_id' => ($register ?? $this->register)->id, 'events' => $events]);
    }

    public function test_events_are_recorded_on_the_open_shift_and_resending_is_ignored(): void
    {
        $events = [
            ['id' => 'a1', 'action' => 'line_removed', 'product_id' => $this->product->id, 'item' => $this->product->name, 'quantity' => 2, 'amount' => 46, 'at' => now()->subMinutes(5)->toIso8601String()],
            ['id' => 'a2', 'action' => 'sale_cleared', 'lines' => 3, 'quantity' => 4, 'amount' => 120.5, 'reason' => 'العميل غيّر رأيه'],
        ];
        $this->send($events)->assertOk()->assertJsonPath('saved', 2);
        $this->send($events)->assertOk()->assertJsonPath('saved', 0); // نفس المعرّفات من جهاز رجع أونلاين

        $this->assertSame(2, PosVoid::count());
        $v = PosVoid::where('client_id', 'a1')->first();
        $this->assertSame($this->register->openSession->id, $v->register_session_id);
        $this->assertSame($this->cashier->id, $v->user_id);
        $this->assertSame($this->product->id, $v->product_id);
        $this->assertTrue($v->occurred_at->lt(now()->subMinutes(4)));

        $summary = app(RegisterSessionService::class)->summary($this->register->openSession);
        $this->assertSame(['count' => 2, 'amount' => 166.5, 'cleared' => 1], $summary['voids']);
    }

    public function test_foreign_register_product_and_bad_times_are_not_trusted(): void
    {
        $other = CashRegister::whereNotIn('branch_id', $this->cashier->branchIds())->first();
        if ($other) {
            $this->send([['id' => 'x', 'action' => 'sale_cleared']], $other)->assertNotFound();
        }
        $this->send([['id' => 'b1', 'action' => 'nope']])->assertStatus(422);

        $foreign = Product::where('establishment_id', '!=', $this->cashier->establishment_id)->value('id') ?? 999999;
        $this->send([['id' => 'b2', 'action' => 'qty_reduced', 'product_id' => $foreign, 'quantity' => 1, 'amount' => 5, 'at' => now()->addDay()->toIso8601String()]])->assertOk();
        $v = PosVoid::where('client_id', 'b2')->first();
        $this->assertNull($v->product_id);
        $this->assertTrue($v->occurred_at->lte(now())); // وقت مستقبلي من الجهاز = وقت الاستلام

        // الجهاز يرسل UTC (toISOString) والوقت ينحفظ بتوقيت التطبيق
        $this->send([['id' => 'b3', 'action' => 'line_removed', 'at' => now()->subMinutes(3)->utc()->format('Y-m-d\\TH:i:s.v\\Z')]])->assertOk();
        $this->assertEqualsWithDelta(3, PosVoid::where('client_id', 'b3')->first()->occurred_at->diffInMinutes(now()), 0.1);
    }

    public function test_report_lists_events_and_compares_by_cashier(): void
    {
        $this->send([
            ['id' => 'c1', 'action' => 'line_removed', 'item' => 'قهوة · حبة', 'quantity' => 1, 'amount' => 10],
            ['id' => 'c2', 'action' => 'sale_cleared', 'lines' => 2, 'amount' => 30, 'reason' => 'خطأ إدخال'],
        ])->assertOk();
        $owner = User::where('email', 'admin@sabeel.test')->first();

        $this->actingAs($owner)->get(route('reports.show', 'pos-voids'))->assertOk()
            ->assertSee('قهوة · حبة')->assertSee('مسح الفاتورة')->assertSee('خطأ إدخال')->assertSee('2 صنف');
        $this->actingAs($owner)->get(route('reports.show', ['pos-voids', 'void_view' => 'cashier']))->assertOk()
            ->assertSee($this->cashier->name)->assertSee('نسبة الإلغاء');
        $this->actingAs($owner)->get(route('reports.show', ['pos-voids', 'void_action' => 'line_removed']))->assertOk()
            ->assertSee('قهوة · حبة')->assertDontSee('خطأ إدخال');
        $this->actingAs($owner)->get(route('sessions.show', $this->register->openSession))->assertOk()->assertSee('إلغاءات قبل الإصدار ←')->assertSee('2 حدث');
    }

    public function test_pos_screen_has_the_clear_dialog(): void
    {
        $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('id="clrDlg"', false)->assertSee(route('pos.voids'));
    }
}
