<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\RegisterSession;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** نقطة البيع تبدأ باختيار الصندوق، والفتح بجرد فئات الدرج، وصلاحية فتح الصناديق، والقفل، والطباعة الفورية */
class PosRegistersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $closed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->closed = CashRegister::where('is_active', true)->whereDoesntHave('openSession')->firstOrFail();
    }

    private function userWithRole(string $role): User
    {
        $user = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'مستخدم '.$role, 'email' => 'u'.md5($role).'@test.sa', 'role' => 'employee',
            'role_id' => Role::where('establishment_id', $this->owner->establishment_id)->where('name', $role)->value('id'), 'password' => 'Pass@1234']);
        $user->branches()->attach($this->closed->branch_id);

        return $user;
    }

    public function test_invoice_type_moves_to_the_payment_dialog_and_follows_the_customer(): void
    {
        $open = CashRegister::whereHas('openSession')->firstOrFail();
        $this->actingAs($this->owner)->get(route('pos', ['register' => $open->id]))->assertOk()
            ->assertSee('<input type="hidden" id="type" value="simplified">', false) // لا اختيار للنوع في السلة
            ->assertSee('id="qType"', false)->assertSee(__('فاتورة ضريبية (B2B)'))
            ->assertSee('data-kind="company"', false);
    }

    public function test_pos_starts_with_the_register_picker(): void
    {
        $open = CashRegister::whereHas('openSession')->firstOrFail();
        $this->actingAs($this->owner)->get(route('pos'))->assertOk()
            ->assertSee('data-register="'.$open->id.'"', false)->assertSee('data-register="'.$this->closed->id.'"', false)
            ->assertSee(route('pos', ['register' => $open->id]), false)
            ->assertSee('data-open-register="'.$this->closed->id.'"', false)
            ->assertSee('name="denominations[500]"', false);
        // صندوق محدد يفتح شاشة البيع، والمغلق فيها زر الفتح بجرد الدرج
        $this->get(route('pos', ['register' => $this->closed->id]))->assertOk()->assertSee(route('pos', ['open' => $this->closed->id]), false);
    }

    public function test_opening_counts_the_drawer_by_denomination(): void
    {
        $this->actingAs($this->owner)->post(route('sessions.open', $this->closed), ['opening_cash' => 999, 'denominations' => ['100' => 2, '50' => 1, '1' => 3, '0.5' => 2, '7' => 4, '0.1' => 5, '0.05' => 6]])
            ->assertRedirect(route('pos', ['register' => $this->closed->id]));
        $s = RegisterSession::where('cash_register_id', $this->closed->id)->whereNull('closed_at')->firstOrFail();
        $this->assertEquals(254.0, (float) $s->opening_cash); // 200 + 50 + 3 + 1 (الفئة 7 غير معروفة، والهللات الصغيرة 0.10 و0.05 لا تُعدّ)
        $this->assertSame([100, 50, 1, 0.5], array_column($s->opening_denominations, 'value'));
        $this->get(route('sessions.show', $s))->assertOk()->assertSee('جرد الافتتاح');

        // بلا فئات: المبلغ المكتوب
        $other = CashRegister::where('is_active', true)->whereDoesntHave('openSession')->firstOrFail();
        $this->post(route('sessions.open', $other), ['opening_cash' => 150])->assertRedirect();
        $this->assertEquals(150.0, (float) $other->fresh()->openSession->opening_cash);
    }

    public function test_only_users_with_the_permission_open_or_close_registers(): void
    {
        $hall = $this->userWithRole('موظف صالة');
        $this->actingAs($hall)->post(route('sessions.open', $this->closed), ['opening_cash' => 0])->assertForbidden();
        $this->assertNull($this->closed->fresh()->openSession);

        $cashier = $this->userWithRole('كاشير');
        $this->assertTrue($cashier->can('open-registers'));
        $this->actingAs($cashier)->post(route('sessions.open', $this->closed), ['opening_cash' => 0])->assertRedirect();
        $session = $this->closed->fresh()->openSession;
        $this->assertNotNull($session);
        $this->actingAs($hall)->post(route('sessions.close', $session), ['counted_cash' => 0])->assertForbidden();
        $this->actingAs($hall)->get(route('sessions.show', $session))->assertOk()->assertDontSee('id="close-form"', false);
    }

    public function test_owner_locks_a_register_so_no_shift_opens_until_unlocked(): void
    {
        $this->actingAs($this->owner)->post(route('registers.lock', $this->closed), ['reason' => 'صيانة الدرج'])->assertRedirect();
        $this->assertTrue($this->closed->fresh()->is_locked);
        $this->get(route('pos'))->assertOk()->assertSee('صيانة الدرج')->assertDontSee('data-open-register="'.$this->closed->id.'"', false);

        $cashier = $this->userWithRole('كاشير');
        $this->actingAs($cashier)->post(route('sessions.open', $this->closed), ['opening_cash' => 0])->assertSessionHasErrors('cash_register_id');
        $this->actingAs($cashier)->post(route('registers.unlock', $this->closed))->assertForbidden();

        $this->actingAs($this->owner)->post(route('registers.unlock', $this->closed))->assertRedirect();
        $this->assertFalse($this->closed->fresh()->is_locked);
        $this->actingAs($cashier)->post(route('sessions.open', $this->closed), ['opening_cash' => 0])->assertSessionHasNoErrors();
    }

    public function test_auto_print_setting_and_test_page(): void
    {
        $data = $this->closed->only(['branch_id', 'department_id', 'location_id', 'cash_account_id', 'code', 'name', 'printer_type']) + ['is_active' => 1, 'auto_print' => 1];
        $this->actingAs($this->owner)->put(route('manage.update', ['register', $this->closed->id]), $data)->assertSessionHasNoErrors();
        $this->assertTrue($this->closed->fresh()->auto_print);
        $this->get(route('pos', ['register' => $this->closed->id]))->assertOk()->assertSee('const AUTO_PRINT = true;', false);
        $this->get(route('registers'))->assertOk()->assertSee(route('registers.test-print', $this->closed), false);
        $this->get(route('registers.test-print', $this->closed))->assertOk()->assertSee('اختبار الطباعة')->assertSee('print()', false);
    }

    public function test_payment_dialog_offers_ignoring_halalas(): void
    {
        $open = CashRegister::whereHas('openSession')->firstOrFail();
        $this->actingAs($this->owner)->get(route('pos', ['register' => $open->id]))->assertOk()
            ->assertSee('id="fracBtn"', false)->assertSee('function ignoreFraction()', false);
    }
}
