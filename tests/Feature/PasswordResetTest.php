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

        $this->post('/forgot-password', ['email' => 'trial@sabeel.test'])->assertSessionHas('sent');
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

    public function test_clear_result_for_sent_unknown_inactive_throttled_and_failed(): void
    {
        Notification::fake();
        User::where('email', 'cashier@sabeel.test')->update(['is_active' => false]);
        $this->from('/forgot-password')->followingRedirects()->post('/forgot-password', ['email' => ' Trial@Sabeel.test'])->assertSee('أُرسل الرابط بنجاح')->assertSee('trial@sabeel.test');
        $this->post('/forgot-password', ['email' => 'trial@sabeel.test'])->assertSessionHasErrors(['email' => 'أرسلنا رابطًا لهذا البريد قبل قليل. افتح بريدك، أو انتظر دقيقة ثم اطلب رابطًا جديدًا.']);
        $this->post('/forgot-password', ['email' => 'nobody@x.test'])->assertSessionHasErrors('email')->assertSessionHas('unknown');
        $this->from('/forgot-password')->followingRedirects()->post('/forgot-password', ['email' => 'nobody@x.test'])->assertSee('لا يوجد حساب مفعّل بهذا البريد')->assertSee('تسجيل متجر جديد');
        $this->post('/forgot-password', ['email' => 'cashier@sabeel.test'])->assertSessionHasErrors('email');
        Notification::assertSentTimes(ResetPassword::class, 1);
    }

    public function test_mail_failure_is_reported_instead_of_a_false_success(): void
    {
        $this->mock(\Illuminate\Contracts\Notifications\Dispatcher::class)->shouldReceive('send')->andThrow(new \RuntimeException('smtp down'));
        $this->post('/forgot-password', ['email' => 'trial@sabeel.test'])->assertSessionHasErrors(['email' => 'تعذّر إرسال الرسالة الآن. أعد المحاولة بعد قليل، أو تواصل مع الدعم.'])->assertSessionMissing('sent');
    }

    public function test_wrong_token_is_rejected(): void
    {
        $this->post('/reset-password', ['token' => 'bad', 'email' => 'trial@sabeel.test', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'])
            ->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('Trial@123', User::where('email', 'trial@sabeel.test')->first()->password));
    }
}
