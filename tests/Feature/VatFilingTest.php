<?php

namespace Tests\Feature;

use App\Accounting\VatFiling;
use App\Models\FinancialAccount;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Models\VatReturn;
use App\Services\FixedAssetService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class VatFilingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        // بيع نقدي (ضريبة مخرجات)
        $register = \App\Models\CashRegister::whereHas('openSession')->first();
        $p = \App\Models\Product::where('type', 'stock')->first();
        $p->update(['price' => 115, 'cost' => 60]);
        \Illuminate\Support\Facades\DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $p->id])->update(['quantity' => 20]);
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'items' => [['product_id' => $p->id, 'quantity' => 4]], 'payments' => [['method' => 'cash', 'amount' => 460]],
        ])->assertCreated();
        // أصل ثابت بضريبة مدخلات يدخل الإقرار
        app(FixedAssetService::class)->create(['name' => 'جهاز', 'category' => 'equipment', 'acquired_on' => '2026-11-15', 'cost' => 2000, 'vat' => 300,
            'useful_life_months' => 24, 'funding' => 'account', 'financial_account_id' => FinancialAccount::where('type', 'bank')->value('id')], $this->owner);
        Carbon::setTestNow(Carbon::parse('2027-01-05 10:00', config('app.display_timezone')));
    }

    private function bal(string $key, string $to = '2100-01-01'): float
    {
        $a = LedgerAccount::where('system_key', $key)->first();
        $q = JournalLine::join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')->where('ledger_account_id', $a->id)->where('e.entry_date', '<=', $to);

        return $a->natural((float) (clone $q)->sum('debit'), (float) (clone $q)->sum('credit'));
    }

    public function test_return_matches_books_filing_settles_vat_and_payment_clears_it(): void
    {
        $svc = app(VatFiling::class);
        $s = $svc->summary($this->owner, '2026-10-01', '2026-12-31');
        $this->assertGreaterThan(0, $s['output']);
        $this->assertGreaterThanOrEqual(300, $s['input'], 'ضريبة الأصل الثابت ضمن المدخلات');
        $this->assertEqualsWithDelta(0, $s['diff'], 0.01, 'الإقرار = الدفاتر');
        $this->assertEqualsWithDelta(0, $svc->summary($this->owner, '2026-11-01', '2026-11-30')['diff'], 0.01);

        $this->actingAs($this->owner)->get(route('accounting.vat'))->assertOk()->assertSee('الربع الرابع 2026')->assertSee('مطابق')->assertSee('تسجيل التقديم');
        $this->get(route('accounting.vat', ['frequency' => 'monthly']))->assertOk()->assertSee('نوفمبر 2026');
        // فترة جارية ما تنقدّم
        $this->post(route('accounting.vat.file'), ['frequency' => 'quarterly', 'period_start' => '2027-01-01', 'filed_on' => '2027-01-05'])->assertSessionHasErrors('period');

        $out = $this->bal('vat_output', '2026-12-31');
        $in = $this->bal('vat_input', '2026-12-31');
        $this->post(route('accounting.vat.file'), ['frequency' => 'quarterly', 'period_start' => '2026-10-01', 'filed_on' => '2027-01-04', 'reference' => 'VAT-Q4-777', 'lock' => 1])
            ->assertSessionHasNoErrors()->assertRedirect();
        $r = VatReturn::firstOrFail();
        $this->assertEqualsWithDelta($s['net'], (float) $r->net, 0.01);
        $this->assertEqualsWithDelta(0, $this->bal('vat_output', '2026-12-31'), 0.001, '2102 تصفّر');
        $this->assertEqualsWithDelta(0, $this->bal('vat_input', '2026-12-31'), 0.001, '1130 تصفّر');
        $this->assertEqualsWithDelta($out - $in, $this->bal('vat_payable'), 0.001);
        $this->assertSame('2026-12-31', substr($this->owner->establishment->fresh()->books_locked_until, 0, 10));
        $this->post(route('accounting.vat.file'), ['frequency' => 'quarterly', 'period_start' => '2026-10-01', 'filed_on' => '2027-01-04'])->assertSessionHasErrors('period');
        // الملخص بعد التقديم ما يتأثر بقيد التسوية
        $this->assertEqualsWithDelta(0, $svc->summary($this->owner, '2026-10-01', '2026-12-31')['diff'], 0.01);

        $bank = FinancialAccount::where('type', 'bank')->first();
        $before = (float) $bank->balance;
        $net = $r->booksNet();
        $this->post(route('accounting.vat.pay', $r), ['financial_account_id' => $bank->id, 'amount' => abs($net) + 10, 'paid_on' => '2027-01-05'])->assertSessionHasErrors('amount');
        $this->post(route('accounting.vat.pay', $r), ['financial_account_id' => $bank->id, 'amount' => abs($net), 'paid_on' => '2027-01-05', 'reference' => 'SADAD-1'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta($before - $net, (float) $bank->fresh()->balance, 0.001, 'سداد يطلع، والمسترد يدخل');
        $this->assertSame($net > 0 ? 'out' : 'in', $r->payments()->first()->direction);
        $this->assertEqualsWithDelta(0, $this->bal('vat_payable'), 0.001, '2106 تصفّر بالسداد');
        $this->assertEqualsWithDelta(0, $r->fresh()->load('payments')->outstanding(), 0.001);
        $this->delete(route('accounting.vat.undo', $r))->assertSessionHasErrors('return');
        $this->get(route('accounting.vat'))->assertOk()->assertSee('مقدّم ومسوّى')->assertSee('VAT-Q4-777');
        $this->get(route('reports.show', ['vat-return', 'from' => '2026-10-01', 'to' => '2026-12-31']))->assertOk();

        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->get(route('accounting.vat'))->assertForbidden();
    }

    /** BUG-4278: سداد سجّله طلب متزامن بعد أن حمّل هذا الطلب الإقرار يُحسب من الصف المقفول، فلا يتكرر السداد */
    public function test_payment_recorded_by_a_concurrent_request_is_not_paid_again(): void
    {
        $svc = app(VatFiling::class);
        $r = $svc->file($this->owner, 'quarterly', '2026-10-01', ['filed_on' => '2027-01-04']);
        $stale = VatReturn::find($r->id); // كما حمّله طلب السداد الثاني من المسار
        $bank = FinancialAccount::where('type', 'bank')->first();
        $open = abs($r->booksNet());
        $once = false;
        VatReturn::retrieved(function (VatReturn $v) use (&$once, $svc, $bank, $open) {
            if (! $once) {
                $once = true; // الطلب الأول ينتهي من السداد قبل أن يقرأ هذا الإقرار
                $svc->pay(VatReturn::find($v->id), $bank->id, $open, '2027-01-05', $this->owner, 'SADAD-1');
            }
        });

        try {
            $svc->pay($stale, $bank->id, $open, '2027-01-05', $this->owner, 'SADAD-2');
            $this->fail('paid the return twice');
        } catch (\Illuminate\Validation\ValidationException $e) {
            // (السداد «المتزامن» هنا داخل معاملة هذا الطلب فيُلغى معه؛ في الواقع يُحفظ في طلبه، وقبل الإصلاح كان يُسجَّل السدادان)
            $this->assertSame('الإقرار مسوّى بالكامل.', collect($e->errors())->flatten()->first());
        }
    }

    public function test_undo_restores_lock_and_removes_settlement(): void
    {
        $this->actingAs($this->owner)->post(route('accounting.vat.file'), ['frequency' => 'monthly', 'period_start' => '2026-11-01', 'filed_on' => '2027-01-02', 'lock' => 1])->assertSessionHasNoErrors();
        $r = VatReturn::firstOrFail();
        $this->assertEqualsWithDelta(0, $this->bal('vat_output', '2026-11-30'), 0.001);
        $this->delete(route('accounting.vat.undo', $r))->assertSessionHasNoErrors();
        $this->assertSame(0, VatReturn::count());
        $this->assertNull($this->owner->establishment->fresh()->books_locked_until);
        $this->assertEqualsWithDelta(0, $this->bal('vat_payable'), 0.001);
        $this->assertGreaterThan(0, $this->bal('vat_output', '2026-11-30'));
    }
}
