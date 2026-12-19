<?php

namespace Tests\Feature;

use App\Models\ApiSession;
use App\Models\CashRegister;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** تبديل الموظف على جهاز الكاشير المشترك برمزه السريع (TAS-3624) */
class ApiPinSwitchTest extends TestCase
{
    use RefreshDatabase;

    private User $employee;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->employee = User::where('email', 'employee@sabeel.test')->firstOrFail();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->firstOrFail();
        $this->cashier->update(['pos_pin' => '4821']);
    }

    private function as(string $token, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson($uri, $data, ['Authorization' => 'Bearer '.$token]);
    }

    private function login(): array
    {
        return $this->postJson('/api/v1/auth/login', ['email' => 'employee@sabeel.test', 'password' => 'Employee@123', 'device_name' => 'lfeen-tablet', 'device_id' => 'tab-1', 'platform' => 'android'])->assertOk()->json();
    }

    public function test_the_pin_opens_a_session_for_its_owner_on_the_same_device_and_ends_the_previous_one(): void
    {
        $first = $this->login();
        $this->as($first['access_token'], '/api/v1/auth/switch', ['pin' => '0000'])->assertStatus(422)->assertJsonValidationErrors('pin');

        $switched = $this->as($first['access_token'], '/api/v1/auth/switch', ['pin' => '4821'])->assertOk()->json();
        $this->assertSame($this->cashier->id, $switched['user']['id']);
        $session = ApiSession::where('public_id', $switched['session_id'])->first();
        $this->assertSame(['tab-1', 'lfeen-tablet', 'android'], [$session->device_id, $session->device_name, $session->platform]);
        $this->assertNotNull(ApiSession::where('public_id', $first['session_id'])->value('revoked_at'));
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$first['access_token']])->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$switched['access_token']])->assertOk()->assertJsonPath('user.id', $this->cashier->id);
    }

    public function test_register_access_sale_permission_and_attempt_limit(): void
    {
        $t = $this->login()['access_token'];
        $foreign = CashRegister::whereNotIn('id', CashRegister::forUser($this->cashier)->select('id'))->first();
        if ($foreign) {
            $this->as($t, '/api/v1/auth/switch', ['pin' => '4821', 'cash_register_id' => $foreign->id])->assertStatus(422);
        }
        $own = CashRegister::forUser($this->cashier)->firstOrFail();
        $other = User::where('establishment_id', '!=', $this->cashier->establishment_id)->firstOrFail();
        $other->update(['pos_pin' => '7310']);
        $this->as($t, '/api/v1/auth/switch', ['pin' => '7310'])->assertStatus(422); // رمز موظف منشأة أخرى لا يعمل هنا

        for ($i = 0; $i < 5; $i++) {
            $this->as($t, '/api/v1/auth/switch', ['pin' => '1111']);
        }
        $this->as($t, '/api/v1/auth/switch', ['pin' => '4821', 'cash_register_id' => $own->id])->assertStatus(422);
        $this->assertStringContainsString('محاولات كثيرة', $this->as($t, '/api/v1/auth/switch', ['pin' => '4821'])->json('errors.pin.0'));
    }
}
