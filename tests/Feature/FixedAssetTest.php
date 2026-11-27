<?php

namespace Tests\Feature;

use App\Accounting\Ledger;
use App\Accounting\Statements;
use App\Models\CashMovement;
use App\Models\Department;
use App\Models\DepreciationRun;
use App\Models\FinancialAccount;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FixedAssetTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function bal(string $key, ?int $departmentId = null): float
    {
        $a = LedgerAccount::where('system_key', $key)->firstOrFail();
        $q = JournalLine::where('ledger_account_id', $a->id)->when($departmentId, fn ($q) => $q->where('department_id', $departmentId));

        return $a->natural((float) (clone $q)->sum('debit'), (float) (clone $q)->sum('credit'));
    }

    private function assertBalanced(): void
    {
        $this->assertEqualsWithDelta((float) JournalLine::sum('debit'), (float) JournalLine::sum('credit'), 0.001);
        $this->assertTrue((new Statements($this->owner->establishment_id))->balanceSheet('2026-11-25')['balanced'], 'الميزانية متوازنة');
    }

    public function test_purchase_depreciation_disposal_and_books(): void
    {
        $bank = FinancialAccount::where('type', 'bank')->where('is_active', true)->first();
        $bankBefore = (float) $bank->balance;
        $dept = Department::first();
        $this->actingAs($this->owner);

        $this->post(route('accounting.assets.store'), [
            'name' => 'نظام كاميرات', 'category' => 'equipment', 'department_id' => $dept->id, 'acquired_on' => '2026-09-10', 'depreciation_start' => '2026-09',
            'cost' => 12000, 'vat' => 1800, 'salvage_value' => 0, 'useful_life_months' => 24, 'funding' => 'account', 'financial_account_id' => $bank->id,
            'supplier_name' => 'مؤسسة الأمان', 'supplier_invoice' => 'S-881',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $asset = FixedAsset::firstOrFail();
        $this->assertStringStartsWith('FA', $asset->code);
        $this->assertSame($dept->branch_id, $asset->branch_id, 'الفرع من القسم');
        $this->assertSame(500.0, $asset->monthly());
        $this->assertEqualsWithDelta($bankBefore - 13800, (float) $bank->fresh()->balance, 0.001);
        $move = CashMovement::where('source_type', 'fixed_asset')->firstOrFail();
        $this->assertSame(0, JournalEntry::where(['source_type' => 'cash_movement', 'source_id' => $move->id])->count(), 'الحركة ما لها قيد مكرر');
        $this->assertEqualsWithDelta(12000, $this->bal('asset_equipment'), 0.001);
        $this->assertSame('2026-09-10', JournalEntry::where('source_kind', 'asset_purchase')->first()->entry_date->toDateString());

        // الإهلاك: ما يترحّل للمستقبل، ويرحّل كل الأشهر الناقصة
        $this->post(route('accounting.assets.depreciate'), ['month' => '2026-12'])->assertSessionHasErrors('month');
        $this->post(route('accounting.assets.depreciate'), ['month' => '2026-11'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-09', '2026-10', '2026-11'], DepreciationRun::orderBy('month')->pluck('month')->all());
        $this->assertEqualsWithDelta(1500, $asset->fresh()->accumulated(), 0.001);
        $this->assertEqualsWithDelta(1500, $this->bal('depreciation', $dept->id), 0.001, 'الإهلاك على القسم');
        $this->assertEqualsWithDelta(-1500, $this->bal('accumulated_depreciation'), 0.001);
        $this->post(route('accounting.assets.depreciate'), ['month' => '2026-11'])->assertSessionHasNoErrors();
        $this->assertSame(3, DepreciationRun::count(), 'ما يتكرر');

        // أصل قائم: بداية إهلاكه بعد آخر ترحيل، والقيمة الدفترية للأرصدة الافتتاحية
        $opening = $this->bal('opening_equity');
        $this->post(route('accounting.assets.store'), ['name' => 'ديكور المعرض', 'category' => 'improvements', 'acquired_on' => '2025-01-01', 'depreciation_start' => '2026-10',
            'cost' => 50000, 'useful_life_months' => 60, 'funding' => 'opening', 'opening_accumulated' => 18000])->assertSessionHasErrors('depreciation_start');
        $this->post(route('accounting.assets.store'), ['name' => 'ديكور المعرض', 'category' => 'improvements', 'acquired_on' => '2025-01-01', 'depreciation_start' => '2026-12',
            'cost' => 50000, 'useful_life_months' => 60, 'funding' => 'opening', 'opening_accumulated' => 60000])->assertSessionHasErrors('opening_accumulated');
        $this->post(route('accounting.assets.store'), ['name' => 'ديكور المعرض', 'category' => 'improvements', 'acquired_on' => '2025-01-01', 'depreciation_start' => '2026-12',
            'cost' => 50000, 'useful_life_months' => 60, 'funding' => 'opening', 'opening_accumulated' => 18000])->assertSessionHasNoErrors();
        $decor = FixedAsset::where('name', 'ديكور المعرض')->first();
        $this->assertEqualsWithDelta(32000, $decor->bookValue(), 0.001);
        $this->assertEqualsWithDelta($opening + 32000, $this->bal('opening_equity'), 0.001);
        $this->assertEqualsWithDelta(-19500, $this->bal('accumulated_depreciation'), 0.001);
        $this->assertBalanced();

        // البيع بربح: القيمة الدفترية 10500 والبيع 11000
        $this->post(route('accounting.assets.dispose', $asset), ['disposal_type' => 'sale', 'disposed_on' => '2026-11-20', 'disposal_amount' => 11000])->assertSessionHasErrors('disposal_account_id');
        $this->post(route('accounting.assets.dispose', $asset), ['disposal_type' => 'sale', 'disposed_on' => '2026-11-20', 'disposal_amount' => 11000, 'disposal_account_id' => $bank->id])->assertSessionHasNoErrors();
        $asset->refresh();
        $this->assertSame('disposed', $asset->status);
        $this->assertEqualsWithDelta(0, $this->bal('asset_equipment'), 0.001);
        $this->assertEqualsWithDelta(500, $this->bal('gain_on_disposal'), 0.001);
        $this->assertEqualsWithDelta(-18000, $this->bal('accumulated_depreciation'), 0.001, 'باقي إهلاك الديكور فقط');
        $this->assertEqualsWithDelta($bankBefore - 13800 + 11000, (float) $bank->fresh()->balance, 0.001);
        $this->post(route('accounting.assets.dispose', $asset), ['disposal_type' => 'scrap', 'disposed_on' => '2026-11-21'])->assertSessionHasErrors('disposed_on');
        // آخر ترحيل فيه استبعاد → ما يتحذف
        $this->delete(route('accounting.assets.runs.destroy', DepreciationRun::where('month', '2026-11')->first()))->assertSessionHasErrors('run');
        $this->delete(route('accounting.assets.runs.destroy', DepreciationRun::where('month', '2026-10')->first()))->assertSessionHasErrors('run');

        // إعادة الترحيل ثابتة
        $debit = (float) JournalLine::sum('debit');
        app(Ledger::class)->rebuild($this->owner->establishment_id);
        $this->assertEqualsWithDelta($debit, (float) JournalLine::sum('debit'), 0.001);
        $this->assertBalanced();

        foreach ([route('accounting.assets'), route('accounting.assets', ['status' => 'all', 'category' => 'equipment']), route('accounting.assets.show', $asset), route('accounting.assets.show', $decor),
            route('accounting.entries.show', JournalEntry::where('source_kind', 'asset_disposal')->first())] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('accounting.assets.show', $asset))->assertSee('ربح الاستبعاد')->assertSee('نظام كاميرات');
        $this->get(route('accounting.assets.show', $decor))->assertSee('متوقع');
        $this->put(route('accounting.assets.update', $decor), ['name' => 'ديكور المعرض الرئيسي', 'department_id' => $dept->id])->assertSessionHasNoErrors();
        $this->assertSame($dept->branch_id, $decor->fresh()->branch_id);
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->get(route('accounting.assets'))->assertForbidden();
    }

    public function test_disposal_needs_previous_depreciation_and_scrap_books_loss(): void
    {
        $cash = FinancialAccount::where('type', 'cash')->where('is_active', true)->orderByDesc('balance')->first();
        $this->actingAs($this->owner)->post(route('accounting.assets.store'), ['name' => 'خزنة', 'category' => 'furniture', 'acquired_on' => '2026-09-01',
            'cost' => (float) $cash->balance + 100, 'useful_life_months' => 12, 'funding' => 'account', 'financial_account_id' => $cash->id])->assertSessionHasErrors('financial_account_id');
        $cash = FinancialAccount::where('type', 'bank')->where('is_active', true)->first();
        $this->actingAs($this->owner)->post(route('accounting.assets.store'), ['name' => 'طابعة', 'category' => 'equipment', 'acquired_on' => '2026-09-01',
            'cost' => 1200, 'useful_life_months' => 12, 'funding' => 'account', 'financial_account_id' => $cash->id])->assertSessionHasNoErrors();
        $p = FixedAsset::firstOrFail();
        $this->post(route('accounting.assets.dispose', $p), ['disposal_type' => 'scrap', 'disposed_on' => '2026-11-10'])->assertSessionHasErrors('disposed_on');
        $this->post(route('accounting.assets.depreciate'), ['month' => '2026-10']);
        $this->post(route('accounting.assets.dispose', $p), ['disposal_type' => 'scrap', 'disposed_on' => '2026-11-10'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(1000, $this->bal('loss_on_disposal'), 0.001, 'الخسارة = القيمة الدفترية');
        // شهر الاستبعاد ما عاد يُهلك بعده
        $this->post(route('accounting.assets.depreciate'), ['month' => '2026-11']);
        $this->assertEqualsWithDelta(300, $p->fresh()->accumulated(), 0.001, 'أُهلك شهر الاستبعاد فقط');
        $this->assertBalanced();
    }
}
