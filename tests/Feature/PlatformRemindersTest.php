<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PlatformEvent;
use App\Notifications\SubscriptionEnding;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PlatformRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function trialOwner(): User
    {
        return User::where('email', 'trial@sabeel.test')->first();
    }

    private function sub(User $owner): Subscription
    {
        return Subscription::where('establishment_id', $owner->establishment_id)->first();
    }

    public function test_owner_is_reminded_once_three_days_before_trial_ends(): void
    {
        Notification::fake();
        $owner = $this->trialOwner();
        $sub = $this->sub($owner);
        $sub->update(['status' => 'trial', 'trial_ends_at' => now()->addDays(5)]);

        $this->artisan('platform:remind')->assertSuccessful();
        Notification::assertNotSentTo($owner, SubscriptionEnding::class);

        $sub->update(['trial_ends_at' => now()->addDays(3)]);
        $this->artisan('platform:remind')->assertSuccessful();
        Notification::assertSentTo($owner, SubscriptionEnding::class, function (SubscriptionEnding $n, array $channels) use ($owner) {
            $mail = $n->toMail($owner);

            return $channels === ['mail', 'database']
                && str_contains($n->title(), 'فترة التجربة') && str_contains($n->title(), '3 أيام')
                && str_contains($mail->subject, 'تنتهي') && $mail->actionUrl === route('subscription.show');
        });

        // مرة واحدة لنفس تاريخ الانتهاء
        $this->artisan('platform:remind')->assertSuccessful();
        Notification::assertSentToTimes($owner, SubscriptionEnding::class, 1);
    }

    public function test_renewed_period_gets_a_new_reminder_and_staff_are_not_notified(): void
    {
        Notification::fake();
        $owner = $this->trialOwner();
        $sub = $this->sub($owner);
        $staff = User::create(['establishment_id' => $owner->establishment_id, 'name' => 'موظف', 'email' => 'staff-r@store.test', 'role' => 'cashier', 'password' => 'Secret123']);
        $sub->update(['status' => 'active', 'ends_at' => now()->addDays(2)]);

        $this->artisan('platform:remind');
        $this->artisan('platform:remind');
        Notification::assertSentToTimes($owner, SubscriptionEnding::class, 1);
        Notification::assertNotSentTo($staff, SubscriptionEnding::class);

        $sub->update(['ends_at' => now()->addMonth()->addDays(2)]);
        $this->travel(1)->months();
        $this->artisan('platform:remind');
        Notification::assertSentToTimes($owner, SubscriptionEnding::class, 2);
    }

    public function test_no_reminder_for_endless_suspended_or_already_expired(): void
    {
        Notification::fake();
        $owner = $this->trialOwner();
        $sub = $this->sub($owner);

        foreach ([['status' => 'active', 'ends_at' => null], ['status' => 'suspended', 'ends_at' => now()->addDay()], ['status' => 'trial', 'trial_ends_at' => now()->subDay()]] as $state) {
            $sub->update($state);
            $this->artisan('platform:remind');
        }
        Notification::assertNothingSent();
    }

    public function test_reminder_shows_in_the_bell_and_opens_subscription_page(): void
    {
        $owner = $this->trialOwner();
        $this->sub($owner)->update(['status' => 'trial', 'trial_ends_at' => now()->addDay()]);
        $this->artisan('platform:remind');

        $n = $owner->fresh()->unreadNotifications()->first();
        $this->assertSame('subscription', $n->data['ref_type']);
        $this->assertStringContainsString('غدًا', $n->data['title']);
        $this->actingAs($owner)->get('/')->assertSee($n->data['title'])->assertSee('المتبقي يوم واحد');
        $this->actingAs($owner)->get(route('my-notifications.open', $n->id))->assertRedirect(route('subscription.show'));
    }

    public function test_days_text_is_proper_arabic(): void
    {
        $this->assertSame(['يوم واحد', 'يومان', '3 أيام', '10 أيام', '11 يومًا', '14 يومًا'], array_map(Subscription::daysText(...), [1, 2, 3, 10, 11, 14]));
    }

    public function test_platform_admins_are_emailed_on_signup_and_plan_request(): void
    {
        Notification::fake();
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->first();
        $off = PlatformAdmin::create(['name' => 'موقوف', 'email' => 'off@sabeel.test', 'password' => 'Secret123', 'is_active' => false]);

        $this->post('/signup', [
            'store_name' => 'متجر التنبيه', 'owner_name' => 'سارة', 'email' => 'alert@store.test', 'phone' => '0501112299', 'city' => 'جدة',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => 'basic', 'cycle' => 'monthly', 'terms' => '1',
        ])->assertRedirect(route('dashboard'));
        Notification::assertSentTo($admin, PlatformEvent::class, function (PlatformEvent $n) use ($admin) {
            $mail = $n->toMail($admin);

            return $n->store->name === 'متجر التنبيه' && str_contains(implode(' ', $mail->introLines), 'alert@store.test')
                && $mail->actionUrl === route('admin.stores.show', $n->store);
        });

        $plan = Plan::where('code', '!=', 'basic')->where('is_active', true)->first();
        $this->post(route('subscription.request'), ['plan_id' => $plan->id, 'cycle' => 'yearly'])->assertRedirect();
        Notification::assertSentToTimes($admin, PlatformEvent::class, 2);
        Notification::assertSentTo($admin, PlatformEvent::class, fn (PlatformEvent $n) => str_contains(implode(' ', $n->toMail($admin)->introLines), $plan->name));
        Notification::assertNotSentTo($off, PlatformEvent::class);
    }
}
