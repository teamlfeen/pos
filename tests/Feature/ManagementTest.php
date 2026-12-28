<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
    }

    public function test_cash_account_belongs_to_a_branch_and_others_are_private_or_shared(): void
    {
        $this->actingAs($this->owner);
        [$main, $jed] = Branch::where('establishment_id', $this->owner->establishment_id)->orderBy('id')->take(2)->get()->all();

        // النقدية بلا فرع مرفوضة، ولا تكون «لكل الفروع» حتى لو أُرسل ذلك
        $this->post(route('manage.store', 'account'), ['type' => 'cash', 'name' => 'نقدية عامة', 'is_active' => 1])->assertSessionHasErrors('branch_id');
        $this->post(route('manage.store', 'account'), ['type' => 'cash', 'name' => 'نقدية جدة 2', 'branch_id' => $jed->id, 'all_branches' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertFalse(FinancialAccount::where('name', 'نقدية جدة 2')->first()->all_branches);

        // البنك: بلا فرع = للكل، وبفرع خاص به أو لكل الفروع
        $bank = ['type' => 'bank', 'bank_name' => 'الراجحي', 'iban' => 'SA0380000000608010167519', 'is_active' => 1];
        $this->post(route('manage.store', 'account'), $bank + ['name' => 'بنك عام'])->assertSessionHasNoErrors();
        $this->post(route('manage.store', 'account'), $bank + ['name' => 'بنك جدة', 'branch_id' => $jed->id, 'all_branches' => 0])->assertSessionHasNoErrors();
        $this->post(route('manage.store', 'account'), $bank + ['name' => 'بنك جدة المشترك', 'branch_id' => $jed->id, 'all_branches' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(FinancialAccount::where('name', 'بنك عام')->first()->all_branches);
        $this->assertFalse(FinancialAccount::where('name', 'بنك جدة')->first()->all_branches);

        // حسابات الفرع الرئيسي: العامة والمشتركة، لا الخاصة بجدة
        $names = FinancialAccount::where('establishment_id', $main->establishment_id)->forBranches([$main->id])->pluck('name');
        $this->assertContains('بنك عام', $names);
        $this->assertContains('بنك جدة المشترك', $names);
        $this->assertNotContains('بنك جدة', $names);
        $this->assertNotContains('نقدية جدة 2', $names);

        // صندوق الفرع الرئيسي لا يأخذ نقدية فرع جدة
        $this->post(route('manage.store', 'register'), [
            'branch_id' => $main->id, 'location_id' => $main->locations()->where('type', 'showroom')->value('id'),
            'cash_account_id' => FinancialAccount::where('name', 'نقدية جدة 2')->value('id'), 'code' => 'POSX', 'name' => 'صندوق', 'printer_type' => 'thermal80', 'is_active' => 1,
        ])->assertSessionHasErrors('cash_account_id');

        // الشبكة واشتر الآن وادفع لاحقًا: بمزودها وبلا آيبان، ولكل منهما مجموعة في دليل الحسابات
        $this->post(route('manage.store', 'account'), ['type' => 'network', 'name' => 'مدى — جيديا', 'bank_name' => 'جيديا', 'iban' => 'SA0380000000608010167519', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post(route('manage.store', 'account'), ['type' => 'bnpl', 'name' => 'تابي', 'bank_name' => 'تابي', 'account_number' => 'M-55', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertNull(FinancialAccount::where('name', 'مدى — جيديا')->value('iban'));
        foreach (['network' => '1106', 'bnpl' => '1107'] as $type => $group) {
            $ledger = \App\Accounting\Chart::forFinancial(FinancialAccount::where('type', $type)->where('establishment_id', $main->establishment_id)->firstOrFail());
            $this->assertStringStartsWith($group, $ledger->code);
        }
        $this->assertContains('bnpl', FinancialAccount::TRANSFER_TYPES);

        $this->get(route('accounts'))->assertOk()->assertSee('خاص بهذا الفرع')->assertSee('اشترِ الآن وادفع لاحقًا (تابي وتمارا)')->assertSee('مشترك مع كل الفروع');
    }

    public function test_owner_builds_branch_with_locations_register_terminal_and_account(): void
    {
        $this->actingAs($this->owner);
        $this->post(route('manage.store', 'branch'), ['code' => 'DMM', 'name' => 'فرع الدمام', 'is_active' => 1])->assertSessionHasNoErrors();
        $branch = Branch::where('code', 'DMM')->firstOrFail();

        // الفرع الفعلي يأخذ معرضًا افتراضيًا (TAS-3532)، والمستودع يُضاف يدويًا
        $this->assertSame(['showroom'], $branch->locations()->pluck('type')->all());
        $this->post(route('manage.store', 'location'), ['branch_id' => $branch->id, 'type' => 'warehouse', 'code' => 'WH1', 'name' => 'مستودع', 'is_sellable' => 0, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, $branch->locations()->count());

        $this->post(route('manage.store', 'account'), ['type' => 'bank', 'name' => 'بنك الرياض', 'iban' => 'SA12', 'is_active' => 1])->assertSessionHasErrors('iban');
        $this->post(route('manage.store', 'account'), ['type' => 'cash', 'name' => 'نقدية الدمام', 'branch_id' => $branch->id, 'is_active' => 1])->assertSessionHasNoErrors();
        // البنك يطلب اسمه والآيبان، والنقدية تُحفظ بلا بيانات بنكية
        $this->post(route('manage.store', 'account'), ['type' => 'bank', 'name' => 'بنك الرياض', 'is_active' => 1])->assertSessionHasErrors(['iban', 'bank_name']);
        $this->post(route('manage.store', 'account'), ['type' => 'bank', 'name' => 'بنك الرياض', 'bank_name' => 'بنك الرياض', 'iban' => 'SA03 8000 0000 6080 1016 7519', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post(route('manage.store', 'account'), ['type' => 'cash', 'name' => 'نقدية جدة', 'branch_id' => $branch->id, 'bank_name' => 'أي شيء', 'iban' => 'SA0380000000608010167519', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertNull(FinancialAccount::where('name', 'نقدية جدة')->value('iban'));
        $cash = FinancialAccount::where('name', 'نقدية الدمام')->first();
        $bank = FinancialAccount::where('name', 'بنك الرياض')->first();

        $this->post(route('manage.store', 'register'), [
            'branch_id' => $branch->id, 'location_id' => $branch->locations()->where('type', 'showroom')->value('id'),
            'cash_account_id' => $cash->id, 'code' => 'POS1', 'name' => 'صندوق 1', 'printer_type' => 'thermal58', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $register = CashRegister::where('branch_id', $branch->id)->firstOrFail();

        // الجهاز المربوط يحتاج مزود
        $terminal = ['branch_id' => $branch->id, 'cash_register_id' => $register->id, 'settlement_account_id' => $bank->id, 'name' => 'جيديا 1', 'terminal_id' => '70000001', 'integration' => 'integrated', 'is_active' => 1];
        $this->post(route('manage.store', 'terminal'), $terminal)->assertSessionHasErrors('driver');
        $this->post(route('manage.store', 'terminal'), $terminal + ['driver' => 'geidea', 'connection' => ['host' => '192.168.1.60', 'port' => 6000]])->assertSessionHasNoErrors();
        $t = PaymentTerminal::where('terminal_id', '70000001')->firstOrFail();
        $this->assertSame($bank->id, $t->settlement_account_id);
        $this->assertSame('192.168.1.60', $t->connection['host']);
        // رقم الجهاز المكرر برسالة عربية باسم الحقل، لا «terminal id»
        $this->post(route('manage.store', 'terminal'), $terminal + ['driver' => 'geidea', 'connection' => ['host' => '192.168.1.61', 'port' => 6000]])
            ->assertSessionHasErrors(['terminal_id' => 'قيمة رقم الجهاز TID مستخدمة من قبل.']);

        // تعديل بدون connection ما يمسح البيانات المشفّرة
        $this->put(route('manage.update', ['terminal', $t->id]), ['name' => 'جيديا الدمام'] + $terminal + ['driver' => 'geidea'])->assertSessionHasNoErrors();
        $this->assertSame('192.168.1.60', $t->fresh()->connection['host']);
        $this->assertSame('جيديا الدمام', $t->fresh()->name);

        // تعديل حقل واحد يدمج مع المحفوظ (مفتاح API لا يُعرض في النموذج)، وwss يُفعَّل ويُلغى من الخانة
        $t->update(['connection' => $t->connection + ['api_key' => 'secret']]);
        $this->put(route('manage.update', ['terminal', $t->id]), ['name' => 'جيديا الدمام'] + $terminal + ['driver' => 'geidea', 'connection' => ['port' => 7000, 'secure' => '1']])->assertSessionHasNoErrors();
        $this->assertSame(['host' => '192.168.1.60', 'port' => 7000, 'api_key' => 'secret', 'secure' => true], $t->fresh()->connection);
        $this->put(route('manage.update', ['terminal', $t->id]), ['name' => 'جيديا الدمام'] + $terminal + ['driver' => 'geidea', 'connection' => ['secure' => '0']])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('secure', $t->fresh()->connection);
        $this->get(route('registers'))->assertSee('connection[secure]', false);

        // ما يقدر يربط صندوق بموقع فرع ثاني
        $other = Branch::where('code', 'JED')->first()->locations()->value('id');
        $this->post(route('manage.store', 'register'), ['branch_id' => $branch->id, 'location_id' => $other, 'cash_account_id' => $cash->id, 'code' => 'POS2', 'name' => 'x', 'printer_type' => 'a4'])->assertSessionHasErrors('location_id');

        $this->get(route('structure'))->assertOk()->assertSee('فرع الدمام');
        $this->get(route('registers'))->assertOk()->assertSee('جيديا الدمام')->assertSee('بنك الرياض');
    }

    public function test_cashier_cannot_manage_structure(): void
    {
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->actingAs($cashier)->post(route('manage.store', 'branch'), ['code' => 'X', 'name' => 'x'])->assertForbidden();
        $this->actingAs($cashier)->post(route('products.store'), ['name' => 'x'])->assertForbidden();
    }

    public function test_product_with_carton_barcode_and_stock_count(): void
    {
        $this->actingAs($this->owner)->post(route('products.store'), [
            'name' => 'مياه 330مل', 'sku' => 'W330', 'type' => 'stock', 'unit' => 'حبة', 'price' => 1.5,
            'barcodes' => "6281000000011\n6281000000028×24", 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $p = Product::where('sku', 'W330')->firstOrFail();
        $this->assertEquals([1, 24], $p->barcodes->sortBy('quantity')->pluck('quantity')->map(fn ($q) => (float) $q)->values()->all());

        // باركود مكرر لصنف ثاني
        $this->post(route('products.store'), ['name' => 'مياه صحية', 'sku' => 'Y1', 'type' => 'stock', 'unit' => 'حبة', 'price' => 1, 'barcodes' => '6281000000011'])->assertSessionHasErrors('barcodes');

        $location = Branch::first()->locations()->first();
        $this->put(route('products.adjust', $p), ['location_id' => $location->id, 'counted' => 48, 'reorder_level' => 12])->assertSessionHasNoErrors();
        $this->assertEquals(48, DB::table('stock_levels')->where(['product_id' => $p->id, 'location_id' => $location->id])->value('quantity'));
        $this->assertSame('adjustment', DB::table('stock_movements')->where('product_id', $p->id)->value('reason'));
    }

    public function test_customer_receipt_reduces_balance_and_records_cash(): void
    {
        $party = Party::where('kind', 'company')->where('is_customer', true)->first();
        $party->update(['balance' => 500]);
        $register = CashRegister::whereHas('openSession')->first();
        $bank = FinancialAccount::where('type', 'bank')->first();

        $this->actingAs($this->owner)->post(route('parties.payment', $party), [
            'direction' => 'in', 'cash_register_id' => $register->id, 'method' => 'transfer', 'amount' => 300,
            'financial_account_id' => $bank->id, 'reference' => 'TRX-55',
        ])->assertSessionHasNoErrors();

        $this->assertSame('200.00', $party->fresh()->balance);
        $m = CashMovement::where('category', 'customer_payment')->firstOrFail();
        $this->assertSame($bank->id, $m->financial_account_id);
        $this->get(route('parties.show', $party))->assertOk()->assertSee('TRX-55');

        // الرقم الضريبي اختياري للشركة (الفاتورة الضريبية تشترطه عند البيع)، وإن كُتب فـ15 رقمًا
        $this->post(route('parties.store'), ['kind' => 'company', 'name' => 'شركة بدون رقم ضريبي', 'is_customer' => 1])->assertSessionHasNoErrors();
        $this->post(route('parties.store'), ['kind' => 'company', 'name' => 'شركة برقم ناقص', 'is_customer' => 1, 'vat_number' => '3100'])->assertSessionHasErrors('vat_number');
        $this->postJson(route('parties.quick'), ['type' => 'supplier', 'kind' => 'company', 'name' => 'مورد سريع بلا رقم'])->assertCreated()->assertJsonPath('party.vat_number', null);
    }

    public function test_custom_role_controls_what_user_can_do(): void
    {
        $this->actingAs($this->owner)->post(route('roles.store'), ['name' => 'مشرف مستودع', 'permissions' => ['stock', 'reports']])->assertSessionHasNoErrors();
        $role = Role::where('name', 'مشرف مستودع')->firstOrFail();
        $this->post(route('roles.store'), ['name' => 'x', 'permissions' => ['hack']])->assertSessionHasErrors('permissions.0');

        $branch = Branch::first();
        $this->post(route('users.store'), [
            'name' => 'سالم', 'email' => 'salem@lfeen.test', 'password' => 'Salem1234',
            'role_id' => $role->id, 'branches' => [$branch->id], 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $salem = User::where('email', 'salem@lfeen.test')->firstOrFail();
        $this->assertTrue($salem->can('stock'));
        $this->assertFalse($salem->can('sell'));
        $this->assertSame([$branch->id], $salem->branchIds()->all());

        $this->actingAs($salem)->postJson(route('pos.store'), ['cash_register_id' => 1, 'items' => [['product_id' => 1, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 1]]])->assertForbidden();
        $this->actingAs($salem)->get(route('users.index'))->assertForbidden();

        // إيقاف المستخدم يمنع صلاحياته
        $this->actingAs($this->owner)->put(route('users.update', $salem), ['name' => 'سالم', 'email' => 'salem@lfeen.test', 'role_id' => $role->id, 'branches' => [$branch->id], 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($salem->fresh()->can('stock'));
        $this->actingAs($this->owner)->get(route('users.index'))->assertOk()->assertSee('مشرف مستودع');
    }

    public function test_owner_edits_own_details_without_a_role(): void
    {
        // نافذة المستخدم تعرف المالك فتخفي الدور والفروع والصناديق (#22)، والحفظ بلا دور ولا فروع يمر
        $this->actingAs($this->owner)->get(route('users.index'))->assertOk()->assertSee('data-staff-only', false)->assertSee('"owner":true')->assertSee('فلا يُحدَّد له دور');
        $this->put(route('users.update', $this->owner), ['name' => 'مالك سبيل', 'email' => $this->owner->email, 'phone' => '0555000111'])->assertSessionHasNoErrors();
        $this->assertSame(['مالك سبيل', '0555000111'], [$this->owner->fresh()->name, $this->owner->fresh()->phone]);
        $this->assertTrue($this->owner->fresh()->isOwner());
    }

    public function test_employee_can_be_bound_to_specific_registers(): void
    {
        $branch = \App\Models\Branch::where('establishment_id', $this->owner->establishment_id)->whereHas('cashRegisters', null, '>=', 2)->firstOrFail();
        [$r1, $r2] = $branch->cashRegisters()->orderBy('id')->take(2)->get()->all();
        $role = \App\Models\Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'كاشير'])->first();
        $this->actingAs($this->owner)->get(route('users.index'))->assertOk()->assertSee('name="cash_register_ids[]"', false);
        $this->actingAs($this->owner)->post(route('users.store'), [
            'name' => 'كاشير الصندوق', 'email' => 'bound@lfeen.test', 'password' => 'Bound1234', 'role_id' => $role->id,
            'branches' => [$branch->id], 'cash_register_ids' => [$r1->id], 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $u = User::where('email', 'bound@lfeen.test')->first();
        $this->assertSame([$r1->id], $u->cash_register_ids);
        $this->assertTrue($u->canUseRegister($r1));
        $this->assertFalse($u->canUseRegister($r2));

        // نقطة البيع: الصندوق الآخر ممنوع في البيع وفي شاشة البيع
        $this->actingAs($u)->get(route('pos', ['register' => $r2->id]))->assertOk()->assertDontSee('const register = '.$r2->id.',', false);
        $this->actingAs($u)->postJson(route('pos.store'), ['cash_register_id' => $r2->id, 'items' => [['product_id' => \App\Models\Product::where('establishment_id', $u->establishment_id)->value('id'), 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 1000]]])->assertNotFound();

        // صندوق من فرع آخر يُرفض، وبلا اختيار = كل صناديق فروعه
        $other = \App\Models\CashRegister::where('branch_id', '!=', $branch->id)->first();
        $this->actingAs($this->owner)->put(route('users.update', $u), ['name' => $u->name, 'email' => $u->email, 'role_id' => $role->id, 'branches' => [$branch->id], 'cash_register_ids' => [$other->id], 'is_active' => 1])->assertSessionHasErrors('cash_register_ids.0');
        $this->actingAs($this->owner)->put(route('users.update', $u), ['name' => $u->name, 'email' => $u->email, 'role_id' => $role->id, 'branches' => [$branch->id], 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertNull($u->fresh()->cash_register_ids);
        $this->assertTrue($u->fresh()->canUseRegister($r2));
    }
}
