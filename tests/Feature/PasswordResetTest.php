<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPassword;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_reset_link_and_new_password(): void
    {
        Notification::fake();
        $user = User::where('email', 'trial@sabeel.test')->first();
        $this->get('/login')->assertSee('نسيت كلمة المرور؟');
        $this->get('/forgot-password')->assertOk();

        $this->post('/forgot-password', ['email' => 'trial@sabeel.test'])->assertSessionHas('status');
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use (&$token, $user) {
            $token = $n->token;
            $mail = $n->toMail($user);

            return str_contains($mail->actionUrl, '/reset-password/') && $mail->subject !== '';
        });

        $user->createToken('app');
        $this->get('/reset-password/'.$token.'?email=trial@sabeel.test')->assertOk()->assertSee('trial@sabeel.test')->assertDontSee('id="email"', false);
        $this->get('/reset-password/'.$token)->assertOk()->assertSee('id="email"', false); // رابط بلا بريد: الخانة تظهر
        $this->post('/reset-password', ['token' => $token, 'email' => 'trial@sabeel.test', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])
            ->assertRedirect('/login')->assertSessionHas('status');
        $this->assertTrue(Hash::check('NewPass123', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());

        // الرابط لا يُستخدم مرتين
        $this->post('/reset-password', ['token' => $token, 'email' => 'trial@sabeel.test', 'password' => 'Other1234', 'password_confirmation' => 'Other1234'])
            ->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'trial@sabeel.test', 'password' => 'NewPass123'])->assertRedirect('/');
    }

    public function test_same_answer_for_unknown_or_inactive_email(): void
    {
        Notification::fake();
        User::where('email', 'cashier@sabeel.test')->update(['is_active' => false]);
        $this->post('/forgot-password', ['email' => 'trial@sabeel.test'])->assertSessionHas('status');
        $this->post('/forgot-password', ['email' => 'nobody@x.test'])->assertSessionHas('status', session('status'));
        $this->post('/forgot-password', ['email' => 'cashier@sabeel.test'])->assertSessionHas('status');
        Notification::assertSentTimes(ResetPassword::class, 1);
    }

    public function test_wrong_token_is_rejected(): void
    {
        $this->post('/reset-password', ['token' => 'bad', 'email' => 'trial@sabeel.test', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])
            ->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('Trial@123', User::where('email', 'trial@sabeel.test')->first()->password));
    }
}
