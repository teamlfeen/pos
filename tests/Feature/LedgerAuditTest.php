<?php

namespace Tests\Feature;

use App\Accounting\LedgerAudit;
use App\Models\Party;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LedgerAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_books_reconcile_and_a_mismatch_is_reported(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $est = $owner->establishment_id;

        $checks = collect(LedgerAudit::run($est))->keyBy('key');
        $this->assertSame([], $checks->where('ok', false)->keys()->all(), json_encode($checks->where('ok', false)->values(), JSON_UNESCAPED_UNICODE));
        $this->artisan('accounting:check', ['establishment' => $est])->assertExitCode(0);
        $this->actingAs($owner)->get(route('accounting.home'))->assertOk()->assertSee('سلامة الدفاتر')->assertSee('كل الفحوص سليمة');

        // رصيد طرف اتعدل من غير قيد ⇒ فحص الذمم يطلع الفرق
        Party::where('establishment_id', $est)->where('is_customer', true)->first()->increment('balance', 50);
        // وقيد مختل
        $line = DB::table('journal_lines')->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')->where('e.establishment_id', $est)->where('journal_lines.debit', '>', 0)->value('journal_lines.id');
        DB::table('journal_lines')->where('id', $line)->increment('debit', 1);

        $checks = collect(LedgerAudit::run($est))->keyBy('key');
        $this->assertFalse($checks['parties']['ok']);
        $this->assertEqualsWithDelta(-50, $checks['parties']['diff'], 0.001);
        $this->assertFalse($checks['entries']['ok']);
        $this->artisan('accounting:check', ['establishment' => $est])->assertExitCode(1);
    }
}
