<?php

namespace Tests\Feature;

use App\Models\AccountTransfer;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Support\Tafqeet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function banks(): array
    {
        return FinancialAccount::where('type', 'bank')->orderBy('id')->take(2)->get()->all();
    }

    public function test_transfer_moves_balance_records_fee_as_expense_and_prints_voucher(): void
    {
        [$a, $b] = $this->banks();
        $a->update(['balance' => 5000]);
        $b->update(['balance' => 100]);

        $this->actingAs($this->owner)->post(route('account-transfers.store'), [
            'from_account_id' => $a->id, 'to_account_id' => $b->id, 'amount' => 1200.5, 'fee' => 4.5, 'reference' => 'SARIE-1', 'notes' => 'تجميع',
        ])->assertRedirect(route('account-transfers.index'))->assertSessionHasNoErrors();

        $t = AccountTransfer::latest('id')->first();
        $this->assertStringStartsWith('AT-', $t->number);
        $this->assertSame('3795.00', $a->fresh()->balance); // 5000 - 1200.5 - 4.5
        $this->assertSame('1300.50', $b->fresh()->balance);
        $this->assertSame(3, $t->movements()->count());
        $this->assertSame(4.5, (float) $t->movements()->where('category', 'expense')->value('amount'));

        $this->get(route('account-transfers.index'))->assertOk()->assertSee($t->number)->assertSee('SARIE-1');
        $this->get(route('account-transfers.voucher', $t))->assertOk()->assertSee('سند تحويل بين الحسابات')
            ->assertSee(Tafqeet::sar(1200.5));
    }

    public function test_cancel_reverses_movements_and_keeps_the_record(): void
    {
        [$a, $b] = $this->banks();
        $a->update(['balance' => 1000]);
        $b->update(['balance' => 0]);
        $this->actingAs($this->owner)->post(route('account-transfers.store'), ['from_account_id' => $a->id, 'to_account_id' => $b->id, 'amount' => 400, 'fee' => 10]);
        $t = AccountTransfer::latest('id')->first();

        $this->put(route('account-transfers.cancel', $t), [])->assertSessionHasErrors('reason');
        $this->put(route('account-transfers.cancel', $t), ['reason' => 'خطأ'])->assertSessionHasNoErrors();

        $this->assertSame('1000.00', $a->fresh()->balance);
        $this->assertSame('0.00', $b->fresh()->balance);
        $this->assertTrue($t->fresh()->isCancelled());
        $this->assertSame(6, $t->movements()->count());
        $this->put(route('account-transfers.cancel', $t), ['reason' => 'مرة ثانية'])->assertSessionHasErrors('transfer');
        // المصروف الصافي للرسوم بعد الإلغاء = صفر في تقرير المصروفات
        $this->get(route('reports.show', ['key' => 'expenses']))->assertOk();
    }

    public function test_cash_cannot_go_negative_and_same_account_is_rejected(): void
    {
        $cash = FinancialAccount::where('type', 'cash')->first();
        [$bank] = $this->banks();
        $cash->update(['balance' => 50]);
        $this->actingAs($this->owner)->post(route('account-transfers.store'), ['from_account_id' => $cash->id, 'to_account_id' => $bank->id, 'amount' => 60])
            ->assertSessionHasErrors('amount');
        $this->post(route('account-transfers.store'), ['from_account_id' => $bank->id, 'to_account_id' => $bank->id, 'amount' => 10])
            ->assertSessionHasErrors('to_account_id');
        $this->assertSame(0, AccountTransfer::count());
    }

    public function test_depositing_register_cash_reduces_expected_cash_of_the_open_shift(): void
    {
        $register = CashRegister::whereHas('openSession')->with('openSession', 'cashAccount')->first();
        $sessions = app(RegisterSessionService::class);
        $before = (float) $sessions->summary($register->openSession)['expected_cash'];
        $account = FinancialAccount::find($register->cash_account_id);
        $account->update(['balance' => 1000]);
        [$bank] = $this->banks();

        $this->actingAs($this->owner)->post(route('account-transfers.store'), ['from_account_id' => $account->id, 'to_account_id' => $bank->id, 'amount' => 200])
            ->assertSessionHasNoErrors();
        $m = CashMovement::where('source_type', 'account_transfer')->where('direction', 'out')->first();
        $this->assertSame($register->openSession->id, $m->register_session_id);
        $this->assertEqualsWithDelta($before - 200, (float) $sessions->summary($register->openSession)['expected_cash'], 0.001);
    }

    public function test_staff_without_cash_permission_cannot_transfer(): void
    {
        [$a, $b] = $this->banks();
        $user = User::where('email', 'employee@sabeel.test')->first(); // موظف التطبيق: طلب فواتير فقط
        $this->assertFalse($user->can('manage-cash'));
        $this->actingAs($user)->get(route('account-transfers.index'))->assertForbidden();
        $this->post(route('account-transfers.store'), ['from_account_id' => $a->id, 'to_account_id' => $b->id, 'amount' => 1])->assertForbidden();
    }

    public function test_tafqeet_reads_amounts_in_arabic(): void
    {
        $this->assertSame('فقط ثلاثة آلاف وخمسمائة ريال سعودي وخمسة وعشرون هللة لا غير', Tafqeet::sar(3500.25));
        $this->assertSame('فقط ألفان ريال سعودي لا غير', Tafqeet::sar(2000));
        $this->assertSame('فقط اثنا عشر ألف ومائة وواحد ريال سعودي لا غير', Tafqeet::sar(12101));
    }
}
