<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\PosApproval;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosDiscountApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private User $manager;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->manager = User::where('email', 'manager@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
        $this->product = Product::where('establishment_id', $this->cashier->establishment_id)->where('type', 'stock')
            ->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        $this->product->update(['price' => 100]);
        DB::table('promotions')->update(['is_active' => false]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
    }

    private function sale(float $discount, ?string $token = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'discount' => $discount]],
            'payments' => [['method' => 'cash', 'amount' => 500]],
            'approval_token' => $token,
        ]);
    }

    private function approve(string $pin, float $percent): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->cashier)->postJson(route('pos.approve'), ['cash_register_id' => $this->register->id, 'pin' => $pin, 'percent' => $percent, 'amount' => 50, 'reason' => 'عميل دائم']);
    }

    public function test_cashier_discount_within_role_limit_needs_no_approval(): void
    {
        $this->assertEquals(10, $this->cashier->roleModel->max_discount_percent);
        $this->sale(20)->assertCreated(); // 20 من 200 = 10%
        $this->assertNull(Invoice::latest('id')->first()->discount_approved_by);
    }

    public function test_discount_above_limit_is_rejected_without_manager_approval(): void
    {
        $this->sale(50)->assertStatus(422)->assertJsonPath('errors.approval_token.0', 'الخصم 25% أعلى من حدك (10%) — يحتاج موافقة المدير.');
    }

    public function test_manager_pin_approves_once_and_is_recorded_on_the_invoice(): void
    {
        $token = $this->approve('1234', 25)->assertOk()->assertJsonPath('approver', 'مشرف الفرع')->json('token');

        $this->sale(50, $token)->assertCreated();
        $invoice = Invoice::latest('id')->first();
        $this->assertSame($this->manager->id, $invoice->discount_approved_by);
        $approval = PosApproval::first();
        $this->assertSame($invoice->id, $approval->invoice_id);
        $this->assertNotNull($approval->used_at);

        // نفس الموافقة ما تنفع لفاتورة ثانية
        $this->sale(50, $token)->assertStatus(422);

        $this->actingAs($this->manager)->get(route('invoices.show', $invoice))->assertOk()->assertSee('خصم بموافقة مشرف الفرع');
    }

    public function test_approval_covers_only_the_approved_percent(): void
    {
        $token = $this->approve('1234', 15)->json('token');
        $this->sale(50, $token)->assertStatus(422)->assertJsonPath('errors.approval_token.0', 'الخصم تغيّر بعد الموافقة: وافق المدير على 15% والفاتورة فيها 25%.');
    }

    public function test_wrong_pin_own_pin_and_approver_limits_are_rejected(): void
    {
        $this->approve('9999', 25)->assertStatus(422)->assertJsonPath('errors.pin.0', 'الرمز غير صحيح.');

        // الكاشير ما يوافق لنفسه حتى لو عنده رمز
        $this->cashier->update(['pos_pin' => '5555']);
        $this->approve('5555', 25)->assertStatus(422)->assertJsonPath('errors.pin.0', 'الرمز غير صحيح.');

        // حد المدير نفسه
        $this->manager->roleModel->update(['max_discount_percent' => 20]);
        $this->approve('1234', 25)->assertStatus(422)->assertJsonPath('errors.pin.0', 'حد «مشرف الفرع» 20% أقل من الخصم المطلوب (25%).');

        // بدون صلاحية الموافقة
        $this->manager->roleModel->update(['max_discount_percent' => null, 'permissions' => ['sell', 'discount']]);
        $this->approve('1234', 25)->assertStatus(422)->assertJsonPath('errors.pin.0', '«مشرف الفرع» ليست لديه صلاحية الموافقة في هذا الفرع.');
        $this->assertSame(0, PosApproval::count());
    }

    public function test_pin_attempts_are_throttled(): void
    {
        foreach (range(1, 5) as $i) {
            $this->approve('0000', 25)->assertStatus(422);
        }
        $this->approve('1234', 25)->assertStatus(422)->assertJsonPath('errors.pin.0', fn ($m) => str_starts_with($m, 'محاولات كثيرة'));
    }

    public function test_role_without_discount_permission_has_zero_limit(): void
    {
        $this->cashier->roleModel->update(['permissions' => ['sell', 'manage-cash']]);
        $this->sale(2)->assertStatus(422)->assertJsonPath('errors.approval_token.0', 'الخصم 1% أعلى من حدك (0%) — يحتاج موافقة المدير.');
        $token = $this->approve('1234', 1)->json('token');
        $this->sale(2, $token)->assertCreated();
    }

    public function test_owner_has_no_limit(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $this->actingAs($owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'discount' => 150]],
            'payments' => [['method' => 'cash', 'amount' => 500]],
        ])->assertCreated();
    }

    public function test_users_and_roles_screens_manage_pin_and_limit(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->first();
        // الدور الأساسي ثابت: حد الخصم يُضبط في دور خاص
        $this->actingAs($owner)->post(route('roles.store'), ['name' => 'كاشير الفرع', 'permissions' => ['pos.view', 'pos.create', 'discount'], 'max_discount_percent' => 5])->assertSessionHasNoErrors();
        $role = Role::where('establishment_id', $owner->establishment_id)->where('name', 'كاشير الفرع')->firstOrFail();
        $this->assertEquals(5, $role->max_discount_percent);
        $this->assertTrue($role->users()->doesntExist() && in_array('discount', $role->permissions, true) && in_array('sell', $role->permissions, true));

        $payload = fn (array $x) => ['name' => 'كاشير الفرع الرئيسي', 'email' => 'cashier@sabeel.test', 'role_id' => $role->id, 'branches' => $this->cashier->branches->pluck('id')->all(), 'is_active' => 1, ...$x];
        // رمز مستخدم عند المشرف
        $this->actingAs($owner)->from(route('users.index'))->put(route('users.update', $this->cashier), $payload(['pos_pin' => '1234']))->assertSessionHasErrors('pos_pin');
        $this->actingAs($owner)->put(route('users.update', $this->cashier), $payload(['pos_pin' => '4321']))->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('4321', $this->cashier->fresh()->pos_pin));
        // فاضي = بدون تغيير، والحذف صريح
        $this->actingAs($owner)->put(route('users.update', $this->cashier), $payload([]))->assertSessionHasNoErrors();
        $this->assertNotNull($this->cashier->fresh()->pos_pin);
        $this->actingAs($owner)->put(route('users.update', $this->cashier), $payload(['clear_pin' => 1]))->assertSessionHasNoErrors();
        $this->assertNull($this->cashier->fresh()->pos_pin);

        $this->actingAs($owner)->get(route('roles.index'))->assertOk()->assertSeeInOrder(['حد الخصم', 'كاشير', '5% على السطر']);
        $this->actingAs($owner)->get(route('users.index'))->assertOk()->assertSee('🔑 رمز موافقة');
    }

    public function test_report_lists_approvals(): void
    {
        $token = $this->approve('1234', 25)->json('token');
        $this->sale(50, $token)->assertCreated();
        $this->approve('1234', 12);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $this->actingAs($owner)->get(route('reports.show', 'discount-approvals'))->assertOk()
            ->assertSee('مشرف الفرع')->assertSee('عميل دائم')->assertSee('استُخدمت')->assertSee('سارية');
    }
}
