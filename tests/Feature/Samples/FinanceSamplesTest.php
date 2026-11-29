<?php

namespace Tests\Feature\Samples;

use App\Models\Establishment;
use App\Models\User;
use App\Support\PrintTemplates;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** معاينة قوالب المستندات المالية على عيّنات في الذاكرة: تُعرض بكل مقاس وبالشعار، ولا تُحفظ منها صفوف */
class FinanceSamplesTest extends TestCase
{
    use RefreshDatabase;

    private const DOCS = [
        'voucher' => 'RV-2026-000045',
        'deposit' => 'DEP-2026-000012',
        'account_transfer' => 'TRF-2026-000007',
        'statement' => 'INV-2026-000117',
        'journal_entry' => 'JV-2026-000231',
        'z_report' => 'سُلّم النقد إلى المدير',
    ];

    private const TABLES = ['cash_movements', 'parties', 'customer_deposits', 'customer_deposit_uses', 'invoices', 'account_transfers',
        'financial_accounts', 'journal_entries', 'journal_lines', 'ledger_accounts', 'register_sessions', 'cash_registers', 'branches'];

    private User $owner;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->est = $this->owner->establishment;
    }

    private function counts(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }

    public function test_every_finance_sample_renders_in_each_format_with_the_logo_without_saving_anything(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('logos/t.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        $s = $this->est->settings ?? [];
        $s['invoice'] = ['logo' => 'logos/t.png'] + ($s['invoice'] ?? []);
        $this->est->update(['settings' => $s]);

        $before = $this->counts();
        foreach (self::DOCS as $doc => $sample) {
            foreach (array_keys(PrintTemplates::formatsOf($doc)) as $f) {
                $this->actingAs($this->owner)->get(route('print-templates.sample', [$doc, (string) $f]))->assertOk()
                    ->assertSee($sample)->assertSee($this->est->name)
                    ->assertSee('class="pb-logo"', false);
            }
        }
        $this->assertSame($before, $this->counts());
        $this->get(route('print-templates.sample', ['deposit', '80']))->assertNotFound();
    }

    public function test_party_documents_show_the_sample_party(): void
    {
        foreach (['voucher', 'deposit', 'statement', 'journal_entry'] as $doc) {
            $this->actingAs($this->owner)->get(route('print-templates.sample', [$doc, 'a4']))->assertOk()->assertSee('شركة الأفق التجارية')->assertSee('1,250.00');
        }
    }
}
