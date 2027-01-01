<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function owner(): User
    {
        return User::where('email', 'admin@lfeen.test')->first();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertOk()->assertSee('الأسعار'); // الزائر يرى الصفحة الرئيسية للمنصة
        $this->get('/products')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('تسجيل الدخول');
    }

    public function test_login_with_seeded_owner(): void
    {
        $this->post('/login', ['email' => 'admin@lfeen.test', 'password' => 'Admin@123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->owner());
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->post('/login', ['email' => 'admin@lfeen.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_all_pages_render(): void
    {
        $this->actingAs($this->owner());

        $this->get('/')->assertOk()->assertSee('صافي المبيعات');
        $this->get('/settings')->assertOk()->assertSee('التجزئة')->assertSee('data-documents', false);
        $this->get('/settings/domains')->assertOk()->assertSee('data-domain-purpose="main"', false);
        $this->get('/settings/sales-policies')->assertOk()->assertSee('data-policy="returns"', false);
        $this->get('/settings/branches')->assertOk()->assertSee('الفرع الرئيسي - العليا');
        $main = Branch::where('name', 'الفرع الرئيسي - العليا')->firstOrFail();
        $this->get('/settings/branches/'.$main->public_id, ['X-Peek' => '1'])->assertOk()->assertSee('مستودع المرتجعات')->assertSee('إلكترونيات');
        $this->get('/settings/registers')->assertOk()->assertSee('60000001')->assertSee('مصرف الراجحي - الحساب الجاري');
        $this->get('/cash?method=card')->assertOk()->assertSee('845.50');
        $found = $this->get('/products?q='.urlencode('شاحن'))->assertOk()->assertSee('شاحن سريع')->viewData('products');
        $this->assertSame(['شاحن سريع 25 واط'], $found->pluck('name')->all());
        $this->get('/customers?tab=companies')->assertOk()->assertSee('شركة الأفق')->assertDontSee('محمد العتيبي');
        $this->get('/settings/accounts')->assertRedirect('/settings/payment-methods'); // الرابط القديم للحسابات المالية
        $this->get('/settings/payment-methods')->assertOk()->assertSee('البنك الأهلي - المبيعات')->assertSee('id="pm-bank"', false)->assertSee('الآيبان / الرقم')->assertDontSee('حساب تسوية')->assertDontSee('حساب التسوية'); // جدول لكل نوع، وبلا عبارة «حساب التسوية» (TAS-4133)
        $this->get('/settings/roles')->assertOk()->assertSee('أمين مستودع');
        $this->get('/settings/users')->assertOk()->assertSee('cashier@lfeen.test');
    }

    public function test_dashboard_chart_filters(): void
    {
        $this->actingAs($this->owner());
        $r = $this->get('/?c_range=custom&c_from=2026-01-01&c_to=2026-03-31&c_metric=profit')->assertOk()->assertSee('مجمل الربح — أسبوعي');
        $this->assertSame('2026-01-01', $r->viewData('chartFilters')['from']);
        $this->get('/?c_range=year&c_group=month')->assertOk()->assertSee('شهري');
        $week = $this->get('/?c_range=week&c_group=day')->assertOk()->viewData('chart');
        $this->assertLessThanOrEqual(7, $week->count());
        // مجموع الرسم = مؤشرات الصفحة لنفس الفترة
        $month = $this->get('/?range=month&c_range=month')->assertOk();
        $this->assertEqualsWithDelta($month->viewData('current')['net'], $month->viewData('chart')->sum('net'), 0.01);
        $this->get('/?c_range=custom&c_from=garbage')->assertOk();
    }

    public function test_list_pages_have_cards_and_filters(): void
    {
        $this->actingAs($this->owner());
        $today = now(config('app.display_timezone'))->toDateString();
        $this->get('/purchases?payment=unpaid&from=2020-01-01&to='.$today)->assertOk()->assertSee('غير مدفوع للموردين')->assertSee('data-date-range', false);
        $this->get('/transfers?from_location=1&product=1')->assertOk()->assertSee('بين الفروع');
        $this->get('/sessions?status=open')->assertOk()->assertSee('ورديات مفتوحة الآن');
        $this->get('/invoice-requests?status=pending&q=REQ')->assertOk()->assertSee('بانتظار الصندوق');
        $this->get('/parties')->assertRedirect(route('customers'));
        $this->get('/parties?type=suppliers')->assertRedirect(route('suppliers'));
        $this->get('/suppliers')->assertOk()->assertSee('مستحق علينا')->assertSee('إجمالي المشتريات')->assertSee('مؤسسة التوريدات الحديثة')->assertDontSee('محمد العتيبي');
        $this->get('/customers')->assertOk()->assertSee('مستحق لنا')->assertSee('حد الائتمان')->assertSee('محمد العتيبي')->assertDontSee('مؤسسة التوريدات الحديثة');
        $this->get('/products?low=1')->assertOk()->assertSee('قيمة المخزون (بالتكلفة)');
        $this->get('/stock-orders?from=bad&to=2026-13-40')->assertOk();
        $sessions = $this->get('/sessions?status=open')->viewData('sessions');
        $this->assertTrue($sessions->every(fn ($s) => $s->closed_at === null));
    }

    public function test_settings_home_shows_section_cards_with_counts(): void
    {
        $this->actingAs($this->owner())->get('/settings/home')->assertOk()
            ->assertSee('كل إعدادات المنشأة في مكان واحد')
            ->assertSee('الصناديق وأجهزة الشبكة')->assertSee('جهاز شبكة')
            ->assertSee('الأدوار والصلاحيات');
    }

    public function test_settings_area_is_hidden_from_regular_staff(): void
    {
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->actingAs($cashier)->get('/')->assertOk()->assertDontSee('الإعدادات');
        foreach (['/settings', '/settings/home', '/settings/registers', '/settings/payment-methods', '/settings/users', '/settings/roles'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_card_movement_goes_to_terminal_settlement_account(): void
    {
        $register = CashRegister::with('terminals')->first();
        $terminal = $register->terminals->first();

        $this->actingAs($this->owner())->post('/cash', [
            'cash_register_id' => $register->id, 'direction' => 'in', 'method' => 'card',
            'category' => 'deposit', 'amount' => 250, 'payment_terminal_id' => $terminal->id,
        ])->assertRedirect('/cash');

        $movement = CashMovement::latest('id')->first();
        $this->assertSame($terminal->settlement_account_id, $movement->financial_account_id);
        $this->assertSame($terminal->id, $movement->payment_terminal_id);
        $this->assertNotNull($movement->register_session_id);
    }

    public function test_transfer_requires_reference_and_account(): void
    {
        $register = CashRegister::first();
        $this->actingAs($this->owner());

        $this->post('/cash', [
            'cash_register_id' => $register->id, 'direction' => 'in', 'method' => 'transfer',
            'category' => 'deposit', 'amount' => 100,
        ])->assertSessionHasErrors('reference');

        $this->post('/cash', [
            'cash_register_id' => $register->id, 'direction' => 'in', 'method' => 'transfer',
            'category' => 'deposit', 'amount' => 100, 'reference' => 'TRX-1',
        ])->assertSessionHasErrors('financial_account_id');

        $bank = FinancialAccount::where('type', 'bank')->first();
        $this->post('/cash', [
            'cash_register_id' => $register->id, 'direction' => 'in', 'method' => 'transfer',
            'category' => 'deposit', 'amount' => 100, 'reference' => 'TRX-1', 'financial_account_id' => $bank->id,
        ])->assertRedirect('/cash');
        $this->assertSame($bank->id, CashMovement::latest('id')->first()->financial_account_id);
    }

    public function test_cannot_use_register_of_another_establishment(): void
    {
        $other = User::factory()->create(['establishment_id' => null, 'role' => 'owner']);
        $other->forceFill(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id])->save();

        $this->actingAs($other)->post('/cash', [
            'cash_register_id' => CashRegister::first()->id, 'direction' => 'out', 'method' => 'cash',
            'category' => 'expense', 'amount' => 10,
        ])->assertSessionHasErrors('cash_register_id');
    }
}
