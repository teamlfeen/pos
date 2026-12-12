<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\PaymentTerminal;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** طريقة دفع «شبكة» تُضاف بلا جهاز: تظهر في نقطة البيع «شبكة يدوية» للفروع التي ليس فيها جهاز (طلب حسن 02/12) */
class NetworkAccountManualTerminalTest extends TestCase
{
    use RefreshDatabase;

    public function test_network_payment_method_without_a_device_shows_card_in_pos(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->first();
        PaymentTerminal::where('branch_id', $register->branch_id)->delete();

        $this->actingAs($owner)->post(route('manage.store', 'account'), ['type' => 'network', 'name' => 'شبكة الراجحي', 'is_active' => 1, 'req' => ['inherit' => 1]])->assertSessionHasNoErrors();

        $account = FinancialAccount::where('name', 'شبكة الراجحي')->firstOrFail();
        $manual = PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)->sole();
        $this->assertSame($account->id, $manual->settlement_account_id);
        $this->assertSame('manual', $manual->integration);
        $this->actingAs($owner)->get(route('pos', ['register' => $register->id]))->assertOk()
            ->assertSee('<option value="'.$manual->id.'">'.e('شبكة الراجحي'), false);

        // فرع فيه جهاز مفعّل لا يُضاف له جهاز يدوي، والحفظ مرة ثانية لا يكرر
        $this->assertSame(0, PaymentTerminal::where('branch_id', '!=', $register->branch_id)->where('terminal_id', 'M'.$account->id)->count());
        $account->update(['name' => 'شبكة الراجحي']);
        $this->assertSame(1, PaymentTerminal::where('terminal_id', 'M'.$account->id)->count());
    }
}
