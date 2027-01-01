<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** إيقاف المستخدم ينهي جلسته المفتوحة و«تذكرني» (BUG-4574) */
class DeactivatedUserSessionTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cashier = User::query()->where('role', '!=', 'owner')->whereNotNull('establishment_id')->where('is_active', true)->firstOrFail();
    }

    public function test_open_session_of_deactivated_user_is_logged_out_on_next_request(): void
    {
        $this->actingAs($this->cashier)->get('/')->assertOk();

        $this->cashier->update(['is_active' => false]);

        foreach (['/', route('me.account')] as $url) {
            $this->actingAs($this->cashier->fresh())->get($url)
                ->assertRedirect(route('login'))->assertSessionHas('error', __('الحساب موقوف.'));
            $this->assertGuest('web');
        }
    }

    public function test_json_request_of_deactivated_user_gets_401(): void
    {
        $this->cashier->update(['is_active' => false]);

        $this->actingAs($this->cashier->fresh())->getJson('/')->assertStatus(401)->assertJson(['message' => __('الحساب موقوف.')]);
    }

    public function test_deactivation_deletes_browser_sessions_and_cycles_remember_token(): void
    {
        $this->cashier->forceFill(['remember_token' => 'old-token'])->save();
        DB::table('sessions')->insert(['id' => 'open-session', 'user_id' => $this->cashier->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

        $this->cashier->update(['is_active' => false]);

        $this->assertDatabaseMissing('sessions', ['user_id' => $this->cashier->id]);
        $this->assertNotSame('old-token', $this->cashier->fresh()->remember_token);
    }

    public function test_active_user_is_not_affected(): void
    {
        $this->actingAs($this->cashier)->get(route('me.account'))->assertOk();
        $this->assertAuthenticatedAs($this->cashier, 'web');
    }
}
