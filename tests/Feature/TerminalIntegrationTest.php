<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\PaymentTerminal;
use App\Models\TerminalTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TerminalIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function integrated(): PaymentTerminal
    {
        return PaymentTerminal::where('integration', 'integrated')->first();
    }

    public function test_approved_charge_records_card_movement_on_terminal_account(): void
    {
        $terminal = $this->integrated();

        $this->actingAs($this->owner)->post(route('terminals.charge', $terminal), ['amount' => 150.25])
            ->assertSessionHas('status');

        $tx = TerminalTransaction::latest('id')->first();
        $this->assertSame('approved', $tx->status);
        $this->assertNotNull($tx->rrn);

        $movement = CashMovement::find($tx->cash_movement_id);
        $this->assertSame('card', $movement->method);
        $this->assertSame('150.25', $movement->amount);
        $this->assertSame($terminal->settlement_account_id, $movement->financial_account_id);
        $this->assertSame($tx->rrn, $movement->reference);
    }

    public function test_declined_and_timeout_do_not_record_money(): void
    {
        $terminal = $this->integrated();
        $before = CashMovement::count();

        $this->actingAs($this->owner)->post(route('terminals.charge', $terminal), ['amount' => 20.13])
            ->assertSessionHasErrors('amount');
        $this->post(route('terminals.charge', $terminal), ['amount' => 20.99])
            ->assertSessionHasErrors('amount');

        $this->assertSame(['declined', 'timeout'], TerminalTransaction::orderBy('id')->pluck('status')->all());
        $this->assertSame($before, CashMovement::count());
    }

    public function test_manual_terminal_cannot_be_charged(): void
    {
        $manual = PaymentTerminal::where('integration', 'manual')->first();

        $this->actingAs($this->owner)->post(route('terminals.charge', $manual), ['amount' => 10])
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, TerminalTransaction::count());
    }

    public function test_provider_without_driver_fails_safely(): void
    {
        $terminal = $this->integrated();
        $terminal->update(['driver' => 'stc_pay']);

        $this->actingAs($this->owner)->post(route('terminals.charge', $terminal), ['amount' => 10])
            ->assertSessionHasErrors('amount');
        $this->assertSame('failed', TerminalTransaction::first()->status);

        // هلا وشور باي يعملان من خلف شاشة العميل (TAS-3614)، فلا يرسل الخادم إليهما شيئًا
        $terminal->update(['driver' => 'surepay']);
        $this->post(route('terminals.charge', $terminal), ['amount' => 10])->assertSessionHasErrors('amount');
        $this->assertSame(1, TerminalTransaction::count());
    }

    public function test_local_terminal_is_not_charged_from_the_server(): void
    {
        $terminal = $this->integrated();
        $terminal->update(['driver' => 'geidea']);

        $this->actingAs($this->owner)->post(route('terminals.charge', $terminal), ['amount' => 10])
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, TerminalTransaction::count());
    }

    public function test_connection_settings_are_encrypted_at_rest(): void
    {
        $terminal = $this->integrated();
        $raw = \DB::table('payment_terminals')->where('id', $terminal->id)->value('connection');

        $this->assertStringNotContainsString('192.168', $raw);
        $this->assertSame(6000, $terminal->connection['port']);
    }

    public function test_cannot_charge_terminal_of_another_establishment(): void
    {
        $other = User::factory()->create(['role' => 'owner']);
        $other->forceFill(['establishment_id' => \App\Models\Establishment::create(['name' => 'أخرى'])->id])->save();

        $this->actingAs($other)->post(route('terminals.charge', $this->integrated()), ['amount' => 10])
            ->assertNotFound();
    }
}
