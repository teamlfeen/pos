<?php

namespace Tests\Feature;

use App\Accounting\Ledger;
use App\Accounting\Statements;
use App\Models\CashMovement;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FiscalYearTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    /** صافي أرصدة الإيرادات والمصروفات حتى تاريخ (بعد الإقفال لازم صفر) */
    private function profitAndLossThrough(string $date, ?int $branchId = null): float
    {
        return (float) JournalLine::join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts as a', 'a.id', '=', 'journal_lines.ledger_account_id')
            ->whereIn('a.type', ['revenue', 'expense'])->where('e.entry_date', '<=', $date)
            ->when($branchId, fn ($q) => $q->where('journal_lines.branch_id', $branchId))
            ->selectRaw('COALESCE(SUM(journal_lines.debit - journal_lines.credit), 0) s')->value('s');
    }

    private function retained(): float
    {
        $a = LedgerAccount::where('system_key', 'retained_earnings')->first();

        return $a->natural((float) JournalLine::where('ledger_account_id', $a->id)->sum('debit'), (float) JournalLine::where('ledger_account_id', $a->id)->sum('credit'));
    }

    public function test_close_year_moves_profit_to_retained_earnings_locks_books_and_tracks_document_changes(): void
    {
        $estId = $this->owner->establishment_id;
        $tz = config('app.display_timezone');
        $end = now($tz)->subDays(7)->toDateString();
        $rentMove = CashMovement::where('category', 'expense')->orderBy('id')->first();
        $rentMove->forceFill(['created_at' => now($tz)->subDays(12)])->save();
        app(Ledger::class)->sync('cash_movement', $rentMove->id);

        $st = new Statements($estId);
        $before = $st->incomeStatement('1900-01-01', $end)['netProfit'];
        $this->assertNotEquals(0.0, $before);
        $this->actingAs($this->owner)->get(route('accounting.years', ['end' => $end]))->assertOk()->assertSee('إقفال السنة')->assertSee(number_format(abs($before), 2));

        // لازم تأكيد، وما تنقفل سنة بتاريخ مستقبلي
        $this->post(route('accounting.years.close'), ['end_date' => $end])->assertSessionHasErrors('confirm');
        $this->post(route('accounting.years.close'), ['end_date' => now($tz)->addDay()->toDateString(), 'confirm' => 1])->assertSessionHasErrors('end_date');

        $this->post(route('accounting.years.close'), ['end_date' => $end, 'name' => 'FY-TEST', 'confirm' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $year = FiscalYear::firstOrFail();
        $this->assertEqualsWithDelta($before, (float) $year->net_profit, 0.01);
        $this->assertEqualsWithDelta(0, $this->profitAndLossThrough($end), 0.001, 'الإيرادات والمصروفات تصفّرت');
        foreach (\App\Models\Branch::pluck('id') as $b) {
            $this->assertEqualsWithDelta(0, $this->profitAndLossThrough($end, $b), 0.001, 'لكل فرع');
        }
        $this->assertEqualsWithDelta($before, $this->retained(), 0.01);
        $this->assertSame($end, substr($this->owner->establishment->fresh()->books_locked_until, 0, 10));
        $entry = JournalEntry::where('kind', 'closing')->firstOrFail();
        $this->assertSame($end, $entry->entry_date->toDateString());

        // القوائم: قائمة الدخل للسنة ما تتأثر بقيد الإقفال، والميزانية متوازنة وأرباح الفترة = بعد النهاية فقط
        $this->assertEqualsWithDelta($before, $st->incomeStatement('1900-01-01', $end)['netProfit'], 0.01);
        $bs = $st->balanceSheet(now($tz)->toDateString());
        $this->assertTrue($bs['balanced']);
        $after = $st->incomeStatement(now($tz)->subDays(6)->toDateString(), now($tz)->toDateString())['netProfit'];
        $this->assertEqualsWithDelta($after, $bs['earnings'], 0.01);
        $tb = $st->trialBalance('1900-01-01', now($tz)->toDateString(), true);
        $this->assertEqualsWithDelta($tb['totals']['closing_debit'], $tb['totals']['closing_credit'], 0.001);

        // قيد يدوي في السنة المقفلة مرفوض، وقيد الإقفال ما ينعكس
        $rent = LedgerAccount::where('system_key', 'expense_rent')->first();
        $cash = LedgerAccount::whereNotNull('financial_account_id')->first();
        $this->post(route('accounting.entries.store'), ['entry_date' => $end, 'description' => 'x', 'lines' => [
            ['ledger_account_id' => $rent->id, 'debit' => 5], ['ledger_account_id' => $cash->id, 'credit' => 5],
        ]])->assertSessionHasErrors('entry_date');
        $this->post(route('accounting.entries.reverse', $entry), ['reason' => 'x'])->assertSessionHasErrors('entry');
        $this->get(route('accounting.entries.show', $entry))->assertOk()->assertSee('إقفال السنة المالية FY-TEST')->assertDontSee('عكس القيد');

        // مستند تلقائي داخل السنة اتعدّل → قيد الإقفال يتحدّث
        $rentMove->update(['amount' => (float) $rentMove->amount + 300]);
        app(Ledger::class)->sync('cash_movement', $rentMove->id);
        $this->assertEqualsWithDelta(0, $this->profitAndLossThrough($end), 0.001);
        $this->assertEqualsWithDelta($before - 300, (float) $year->fresh()->net_profit, 0.01);
        $this->assertSame($entry->number, JournalEntry::where('kind', 'closing')->value('number'), 'نفس رقم القيد');

        // إعادة الترحيل تحافظ على الإقفال
        app(Ledger::class)->rebuild($estId);
        $this->assertEqualsWithDelta(0, $this->profitAndLossThrough($end), 0.001);
        $this->assertSame(1, JournalEntry::where('kind', 'closing')->count());

        // سنة ثانية لازم تبدأ بعد الأولى
        $this->post(route('accounting.years.close'), ['end_date' => now($tz)->subDays(9)->toDateString(), 'confirm' => 1])->assertSessionHasErrors('end_date');

        // الفتح: ينحذف القيد ويرجع الإقفال لما كان
        $this->delete(route('accounting.years.reopen', $year))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(0, FiscalYear::count());
        $this->assertSame(0, JournalEntry::where('kind', 'closing')->count());
        $this->assertNull($this->owner->establishment->fresh()->books_locked_until);
        $this->assertEqualsWithDelta(0, $this->retained(), 0.001);
    }

    public function test_only_owner_closes_and_only_latest_year_reopens(): void
    {
        $tz = config('app.display_timezone');
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('accounting.years'))->assertForbidden();

        $this->actingAs($this->owner)->post(route('accounting.years.close'), ['end_date' => now($tz)->subDays(10)->toDateString(), 'name' => 'A', 'confirm' => 1])->assertSessionHasNoErrors();
        $this->post(route('accounting.years.close'), ['end_date' => now($tz)->subDays(3)->toDateString(), 'name' => 'B', 'confirm' => 1])->assertSessionHasNoErrors();
        $a = FiscalYear::where('name', 'A')->first();
        $b = FiscalYear::where('name', 'B')->first();
        $this->assertSame($a->end_date->copy()->addDay()->toDateString(), $b->start_date->toDateString());
        $this->assertEqualsWithDelta(0, $this->profitAndLossThrough($b->end_date->toDateString()), 0.001);
        $this->delete(route('accounting.years.reopen', $a))->assertSessionHasErrors('year');
        $this->get(route('accounting.years'))->assertOk()->assertSee('السنة A')->assertSee('السنة B');
        $this->delete(route('accounting.years.reopen', $b))->assertSessionHasNoErrors();
        $this->assertSame($a->end_date->toDateString(), substr($this->owner->establishment->fresh()->books_locked_until, 0, 10));
    }
}
