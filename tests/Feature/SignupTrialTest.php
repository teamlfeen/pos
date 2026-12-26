<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionEnding;
use App\Notifications\TrialEnded;
use App\Platform\SubscriptionBilling;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** التجربة المجانية 3 أيام عند التسجيل من /signup، ثم التذكير والدفع عند نهايتها (TAS-3386) */
class SignupTrialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function signup(array $over = []): TestResponse
    {
        return $this->signupStore($over + [
            'store_name' => 'متجر التجربة', 'owner_name' => 'ريم', 'email' => 'trial-new@store.test', 'phone' => '0501119988',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'yearly', 'terms' => '1', 'business_mode' => 'retail',
        ]);
    }

    private function owner(): User
    {
        return User::where('email', 'trial-new@store.test')->firstOrFail();
    }

    private function sub(): Subscription
    {
        return Subscription::where('establishment_id', $this->owner()->establishment_id)->firstOrFail();
    }

    public function test_signup_starts_a_three_day_trial_without_payment(): void
    {
        $this->freezeTime();
        $this->signup()->assertRedirect(route('onboarding', 'identity'))
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'تجربتك المجانية مستمرة 3 أيام'));
        $sub = $this->sub();
        $this->assertSame(['trial', 'yearly'], [$sub->status, $sub->cycle]);
        $this->assertSame(now()->addDays(3)->getTimestamp(), $sub->trial_ends_at->getTimestamp());
        $this->assertSame(0, $this->owner()->establishment->subscriptionPayments()->count());
        $this->get('/pos')->assertOk();
    }

    public function test_trial_store_is_blocked_at_the_end_and_asked_to_pay(): void
    {
        $this->signup();
        $this->sub()->update(['trial_ends_at' => now()->subMinute()]);

        $this->get('/pos')->assertRedirect(route('subscription.show'))->assertSessionHas('error', 'انتهت تجربتك المجانية. ادفع الاشتراك لتتابع العمل، وبياناتك محفوظة كما هي.');
        $this->getJson('/api/v1/me')->assertStatus(402);
        $this->get(route('subscription.show'))->assertOk()->assertSee('منتهٍ')->assertSee('ادفع الاشتراك')
            ->assertSee('انتهت تجربتك المجانية. ادفع الاشتراك لتعود إلى العمل فورًا');
    }

    public function test_reminder_the_day_before_then_one_notice_when_the_trial_ends(): void
    {
        Notification::fake();
        $this->signup();
        $owner = $this->owner();

        // يوم التسجيل: لا تذكير بعد
        $this->artisan('platform:remind')->assertSuccessful();
        Notification::assertNothingSentTo($owner);

        $this->travelTo(now()->addDays(2)->addHours(2));
        $this->artisan('platform:remind');
        Notification::assertSentToTimes($owner, SubscriptionEnding::class, 1);

        $this->travelTo(now()->addDay());
        $this->artisan('platform:remind');
        $this->artisan('platform:remind');
        Notification::assertSentToTimes($owner, TrialEnded::class, 1);
        Notification::assertSentTo($owner, TrialEnded::class, function (TrialEnded $n, array $channels) use ($owner) {
            $mail = $n->toMail($owner);

            return $channels === ['mail', 'database'] && $mail->actionUrl === route('subscription.show')
                && str_contains(implode(' ', $mail->introLines), 'انتهت التجربة المجانية لمتجر «متجر التجربة»');
        });
        Notification::assertSentToTimes($owner, SubscriptionEnding::class, 1);
    }

    public function test_no_trial_notice_after_payment_or_for_an_old_trial(): void
    {
        Notification::fake();
        $this->signup();
        $owner = $this->owner();
        $this->sub()->update(['status' => 'active', 'ends_at' => now()->addYear(), 'trial_ends_at' => now()->subDay()]);
        $this->artisan('platform:remind');
        $this->sub()->update(['status' => 'trial', 'trial_ends_at' => now()->subDays(10)]);
        $this->artisan('platform:remind');
        Notification::assertNotSentTo($owner, TrialEnded::class);
    }

    public function test_paying_during_the_trial_keeps_the_remaining_days(): void
    {
        $this->freezeTime();
        $this->signup();
        $sub = $this->sub();
        $end = $sub->trial_ends_at->copy();

        $this->travel(1)->days();
        $p = app(SubscriptionBilling::class)->record($sub, ['plan_id' => $sub->plan_id, 'cycle' => 'yearly', 'periods' => 1, 'amount' => 990, 'method' => 'transfer']);
        $sub->refresh();
        $this->assertSame('active', $sub->status);
        $this->assertSame($end->getTimestamp(), $p->period_from->getTimestamp());
        $this->assertSame($end->copy()->addYear()->getTimestamp(), $sub->ends_at->getTimestamp());
        $this->assertSame(now()->getTimestamp(), $sub->started_at->getTimestamp()); // الضمان من لحظة الدفع
    }

    public function test_signup_without_trial_days_keeps_the_payment_window(): void
    {
        config(['platform.signup_trial_days' => 0]);
        $this->signup();
        $sub = $this->sub();
        $this->assertSame('pending', $sub->status);
        $this->assertSame($sub->plan_id, $sub->requested_plan_id);
    }

    public function test_public_pages_present_the_trial_in_both_languages(): void
    {
        $this->get(route('welcome'))->assertOk()->assertSee('تجربة مجانية 3 أيام')->assertSee('ابدأ تجربتك المجانية 3 أيام')->assertSee('جرّب مجانًا')
            ->assertSee('هل توجد تجربة مجانية؟')->assertDontSee('لماذا لا توجد تجربة مجانية');
        $this->get(route('welcome.en'))->assertOk()->assertSee('Start your free trial — 3 days')->assertSee('Is there a free trial?')
            ->assertSee('Free trial: 3 days')->assertDontSee('Why is there no free trial');
        $this->get('/en/welcome')->assertStatus(301)->assertRedirect('/en');
        $this->get('/terms')->assertOk()->assertSee('بتجربة مجانية مدتها 3 أيام')->assertDontSee('لا توجد تجربة مجانية');
        $this->get('/en/terms')->assertOk()->assertSee('free trial of 3 days')->assertDontSee('There is no free trial');
        $this->get('/made-with-lfeen')->assertOk()->assertSee('تجربة مجانية 3 أيام')->assertSee('ابدأ متجرك مجانًا');
        $this->get('/en/made-with-lfeen')->assertOk()->assertSee('Free trial: 3 days')->assertSee('Start your free trial');
    }
}
