<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\InvoiceRequest;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** وضع شاشة البيع إعداد للصندوق، وشريط الطلبات (المعلقة، وطلبات الموظفين، وطلبات المتجر) في نقطة البيع */
class PosScreenModeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
    }

    private function registerData(array $more = []): array
    {
        return $more + $this->register->only(['branch_id', 'department_id', 'location_id', 'cash_account_id', 'code', 'name', 'printer_type']) + ['is_active' => 1];
    }

    public function test_new_register_defaults_to_keyboard_and_owner_switches_it_to_touch(): void
    {
        $this->assertSame('keys', $this->register->pos_mode);
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('let TOUCH = false;', false)->assertDontSee('data-mode="touch"', false);

        $this->put(route('manage.update', ['register', $this->register->id]), $this->registerData(['pos_mode' => 'touch']))->assertSessionHasNoErrors();
        $this->assertSame('touch', $this->register->fresh()->pos_mode);
        $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('let TOUCH = true;', false);

        // تعديل الصندوق بلا الحقل لا يغيّر الوضع، والقيمة غير المعروفة تُرفض
        $this->put(route('manage.update', ['register', $this->register->id]), $this->registerData(['name' => 'صندوق 1']))->assertSessionHasNoErrors();
        $this->assertSame('touch', $this->register->fresh()->pos_mode);
        $this->put(route('manage.update', ['register', $this->register->id]), $this->registerData(['pos_mode' => 'tablet']))->assertSessionHasErrors('pos_mode');
    }

    /** TAS-3280: طريقة الدفع التي تبدأ بها نافذة الدفع لكل صندوق */
    public function test_register_default_payment_method_reaches_the_pos(): void
    {
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('x.k === "cash"', false);
        $this->put(route('manage.update', ['register', $this->register->id]), $this->registerData(['default_pay' => 'card']))->assertSessionHasNoErrors();
        $this->assertSame('card', $this->register->fresh()->default_pay);
        $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('x.k === "card"', false);
        // تعديل الصندوق بلا الحقل يبقيه، والقيمة غير المعروفة تُرفض
        $this->put(route('manage.update', ['register', $this->register->id]), $this->registerData(['name' => 'صندوق 1']))->assertSessionHasNoErrors();
        $this->assertSame('card', $this->register->fresh()->default_pay);
        $this->put(route('manage.update', ['register', $this->register->id]), $this->registerData(['default_pay' => 'credit']))->assertSessionHasErrors('default_pay');
        $this->get(route('registers'))->assertOk()->assertSee('name="default_pay"', false);
    }

    public function test_registers_page_shows_the_screen_mode_field(): void
    {
        $this->actingAs($this->owner)->get(route('registers'))->assertOk()
            ->assertSee('name="pos_mode"', false)->assertSee('شاشة البيع');
    }

    public function test_pos_has_buttons_for_held_invoices_and_staff_requests(): void
    {
        InvoiceRequest::where('cash_register_id', $this->register->id)->delete();
        $res = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk();
        $res->assertSeeInOrder(['الفواتير المعلقة', 'طلبات الموظفين', 'طلبات المتجر الإلكتروني'])
            ->assertSee('id="staffDlg"', false)->assertSee('لا توجد طلبات من الموظفين الآن.');

        $req = InvoiceRequest::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'cash_register_id' => $this->register->id,
            'number' => 'REQ-T-1', 'requested_by' => $this->owner->id, 'status' => 'pending', 'items' => [['product_id' => Product::where('establishment_id', $this->owner->establishment_id)->value('id'), 'quantity' => 1]]]);
        $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee($req->number)->assertDontSee('لا توجد طلبات من الموظفين الآن.');
    }
}
