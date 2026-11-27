<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\User;
use App\Services\PartyStatement;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartyOpeningBalanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->actingAs($this->owner);
    }

    private function lineSum(Party $p, string $key): float
    {
        $acc = LedgerAccount::where('establishment_id', $p->establishment_id)->where('system_key', $key)->value('id');
        $entry = JournalEntry::with('lines')->where(['source_type' => 'party', 'source_id' => $p->id, 'source_kind' => 'party_opening'])->first();

        return $entry ? round((float) $entry->lines->where('ledger_account_id', $acc)->sum(fn ($l) => (float) $l->debit - (float) $l->credit), 2) : 0.0;
    }

    public function test_customer_opening_balance_sets_balance_statement_and_ledger(): void
    {
        $this->post(route('parties.store'), ['role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'عميل قديم',
            'national_id' => '1012345678', 'birth_date' => '1990-05-01',
            'opening_amount' => 750, 'opening_side' => 'debit', 'opening_balance_on' => now()->subMonth()->toDateString()])->assertSessionHasNoErrors();
        $p = Party::where('name', 'عميل قديم')->firstOrFail();
        $this->assertSame('750.00', $p->balance);
        $this->assertSame('1012345678', $p->national_id);
        $this->assertSame('1990-05-01', $p->birth_date->toDateString());
        $this->assertSame(750.0, $this->lineSum($p, 'receivable'));
        $this->assertSame(-750.0, $this->lineSum($p, 'opening_equity'));
        $first = PartyStatement::rows($p)->first();
        $this->assertSame(['رصيد افتتاحي', 750.0, 750.0], [$first['desc'], $first['debit'], $first['balance']]);

        // تعديل الافتتاحي يعدّل الرصيد بالفرق فقط، والقيد يتحدث
        $p->increment('balance', 100); // حركة لاحقة
        $this->put(route('parties.update', $p), ['role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'عميل قديم', 'opening_amount' => 500, 'opening_side' => 'debit'])->assertSessionHasNoErrors();
        $this->assertSame('600.00', $p->fresh()->balance);
        $this->assertSame(500.0, $this->lineSum($p->fresh(), 'receivable'));

        // تصفيره يحذف القيد
        $this->put(route('parties.update', $p), ['role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'عميل قديم', 'opening_amount' => ''])->assertSessionHasNoErrors();
        $this->assertSame('100.00', $p->fresh()->balance);
        $this->assertFalse(JournalEntry::where(['source_type' => 'party', 'source_id' => $p->id])->exists());

        $this->post(route('parties.store'), ['role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'x', 'national_id' => '999'])->assertSessionHasErrors('national_id');
    }

    public function test_supplier_credit_opening_goes_to_payable_and_survives_rebuild(): void
    {
        $this->post(route('parties.store'), ['role' => 'supplier', 'is_supplier' => 1, 'is_customer' => 0, 'kind' => 'company', 'name' => 'مورد قديم', 'vat_number' => '300000000000003',
            'address' => ['additional_number' => '1234'], 'opening_amount' => 2000, 'opening_side' => 'credit'])->assertSessionHasNoErrors();
        $s = Party::where('name', 'مورد قديم')->firstOrFail();
        $this->assertSame('-2000.00', $s->balance);
        $this->assertSame('1234', $s->address['additional_number']);
        $this->assertSame(-2000.0, $this->lineSum($s, 'payable'));

        app(\App\Accounting\Ledger::class)->rebuild($s->establishment_id);
        $this->assertSame(-2000.0, $this->lineSum($s, 'payable'));
        $this->get(route('parties.show', $s))->assertOk()->assertSee('رصيد افتتاحي');
    }
}
