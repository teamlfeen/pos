<?php

namespace Tests\Feature;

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
        return User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('تسجيل الدخول');
    }

    public function test_login_with_seeded_owner(): void
    {
        $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->owner());
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_all_pages_render(): void
    {
        $this->actingAs($this->owner());

        $this->get('/')->assertOk()->assertSee('صافي المبيعات');
        $this->get('/settings')->assertOk()->assertSee('الفرع الرئيسي - العليا')->assertSee('مستودع المرتجعات')->assertSee('إلكترونيات');
        $this->get('/settings/registers')->assertOk()->assertSee('60000001')->assertSee('مصرف الراجحي - الحساب الجاري');
        $this->get('/cash?method=card')->assertOk()->assertSee('845.50');
        $found = $this->get('/products?q='.urlencode('شاحن'))->assertOk()->assertSee('شاحن سريع')->viewData('products');
        $this->assertSame(['شاحن سريع 25 واط'], $found->pluck('name')->all());
        $this->get('/parties?type=companies')->assertOk()->assertSee('شركة الأفق')->assertDontSee('محمد العتيبي');
        $this->get('/settings/accounts')->assertOk()->assertSee('البنك الأهلي - المبيعات');
        $this->get('/settings/roles')->assertOk()->assertSee('أمين مستودع');
        $this->get('/settings/users')->assertOk()->assertSee('cashier@sabeel.test');
    }

    public function test_settings_area_is_hidden_from_regular_staff(): void
    {
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get('/')->assertOk()->assertDontSee('الإعدادات');
        foreach (['/settings', '/settings/registers', '/settings/accounts', '/settings/users', '/settings/roles'] as $url) {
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
        $other = User::factory()->create(['establishment_id' => null]);
        $other->forceFill(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id])->save();

        $this->actingAs($other)->post('/cash', [
            'cash_register_id' => CashRegister::first()->id, 'direction' => 'out', 'method' => 'cash',
            'category' => 'expense', 'amount' => 10,
        ])->assertSessionHasErrors('cash_register_id');
    }
}
