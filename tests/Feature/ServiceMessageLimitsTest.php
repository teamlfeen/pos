<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\MessageLog;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\MessageCredits;
use App\Services\Outbox;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** حدود الرسائل الأساسية حسب خدمات الاشتراك وفروعه، وحد الرقم الواحد في الساعة (TAS-3498) */
class ServiceMessageLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        PlatformSetting::put('messaging', ['price' => ['sms' => 0.1, 'whatsapp' => 0.06, 'call' => 0.3], 'cost' => ['sms' => 0.04, 'whatsapp' => 0.03, 'call' => 0.2],
            'basic_daily' => 300, 'basic_tiers' => [['daily' => 2, 'monthly' => 3], ['daily' => 4, 'monthly' => 6], ['daily' => 6, 'monthly' => 10]],
            'basic_branch' => ['daily' => 1, 'monthly' => 2], 'phone_hourly' => 5]);
    }

    private function owner(): User
    {
        return User::where('email', 'admin@sabeel.test')->first();
    }

    private function services(array $keys): void
    {
        Subscription::query()->updateOrCreate(['establishment_id' => $this->owner()->establishment_id], ['services' => $keys] + (Subscription::query()->where('establishment_id', $this->owner()->establishment_id)->exists() ? [] : ['plan_id' => \App\Models\Plan::current()->id, 'cycle' => 'yearly', 'status' => 'active']));
    }

    public function test_limits_follow_services_and_branches(): void
    {
        $est = $this->owner()->establishment;
        $branches = Branch::query()->where('establishment_id', $est->id)->count();
        $this->services(['pos']);
        $this->assertSame(['daily' => 2 + ($branches - 1), 'monthly' => 3 + 2 * ($branches - 1)], MessageCredits::basicLimits($est->id));
        $this->services(['pos', 'store', 'menu']);
        $this->assertSame(['daily' => 6 + ($branches - 1), 'monthly' => 10 + 2 * ($branches - 1)], MessageCredits::basicLimits($est->id));
        // الاشتراك القديم بالباقة: الحد اليومي العام، بلا حد شهري
        Subscription::query()->where('establishment_id', $est->id)->update(['services' => null]);
        $this->assertSame(['daily' => 300, 'monthly' => null], MessageCredits::basicLimits($est->id));
    }

    public function test_after_the_limit_basic_messages_use_the_balance_and_the_monthly_limit_counts(): void
    {
        $est = $this->owner()->establishment;
        Branch::query()->where('establishment_id', $est->id)->orderBy('id')->skip(1)->take(100)->get()->each->delete(); // فرع واحد
        $this->services(['pos']);
        $phones = ['0550000001', '0550000002', '0550000003', '0550000004'];
        $this->assertTrue(Outbox::send($est, $phones[0], 'c', 'login_code'));
        $this->assertTrue(Outbox::send($est, $phones[1], 'c', 'login_code'));
        // الحد اليومي (2) انتهى والرصيد صفر: تُمنع ولا تُرسل مجانًا
        $this->assertFalse(Outbox::send($est, $phones[2], 'c', 'login_code'));
        MessageCredits::move($est, 'grant', 1);
        $this->assertTrue(Outbox::send($est, $phones[2], 'c', 'login_code'));
        $this->assertEqualsWithDelta(0.1, (float) MessageLog::query()->latest('id')->value('cost'), 0.0001);

        // اليوم التالي: الحد الشهري (3) يبقى منه رسالة واحدة مجانية
        $this->travelTo(now(config('app.display_timezone'))->startOfMonth()->addDays(1)->setTime(12, 0));
        MessageLog::query()->update(['created_at' => now()->subDay()]);
        $this->assertTrue(Outbox::send($est, $phones[3], 'c', 'login_code'));
        $this->assertSame(0.0, (float) MessageLog::query()->latest('id')->value('cost'));
        $this->assertTrue(Outbox::send($est, $phones[3], 'c', 'login_code'));
        $this->assertGreaterThan(0, (float) MessageLog::query()->latest('id')->value('cost'));
        $this->actingAs($this->owner())->get('/settings/message-credits')->assertOk()->assertSee('data-basic-limits', false);
    }

    public function test_one_number_gets_at_most_five_codes_an_hour(): void
    {
        $est = $this->owner()->establishment;
        $this->services(['pos', 'store', 'menu']);
        MessageCredits::move($est, 'grant', 10);
        foreach (range(1, 5) as $i) {
            $this->assertTrue(Outbox::send($est, '0559999999', 'c'.$i, 'login_code'));
        }
        $this->assertFalse(Outbox::send($est, '0559999999', 'c6', 'login_code'));
        $this->assertSame('phone_limit', MessageLog::query()->latest('id')->value('reason'));
        $this->assertTrue(Outbox::send($est, '0558888888', 'x', 'login_code'));
        $this->travel(61)->minutes();
        $this->assertTrue(Outbox::send($est, '0559999999', 'c7', 'login_code'));
    }

    public function test_platform_admin_edits_the_limits(): void
    {
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->first();
        $this->actingAs($admin, 'platform')->get('/admin/messaging')->assertOk()->assertSee('data-basic-tiers', false);
        $this->put('/admin/messaging', [
            'price' => ['sms' => '0.08', 'whatsapp' => '0.06', 'call' => '0.3'], 'cost' => ['sms' => '0.04', 'whatsapp' => '0.03', 'call' => '0.2'],
            'basic_daily' => '300', 'low_alert' => '10', 'welcome' => '0', 'packs' => [['amount' => '100', 'bonus' => '0']],
            'basic_tiers' => [['daily' => '25', 'monthly' => '350'], ['daily' => '45', 'monthly' => '650'], ['daily' => '65', 'monthly' => '1100']],
            'basic_branch' => ['daily' => '12', 'monthly' => '120'], 'phone_hourly' => '4',
        ])->assertSessionHasNoErrors();
        $s = MessageCredits::settings();
        $this->assertSame([25, 1100, 12, 4], [$s['basic_tiers'][0]['daily'], $s['basic_tiers'][2]['monthly'], $s['basic_branch']['daily'], $s['phone_hourly']]);
    }

    public function test_login_code_over_the_number_limit_opens_the_code_screen_with_the_reason(): void
    {
        $owner = $this->owner();
        $owner->forceFill(['two_factor' => 'sms', 'phone' => $owner->phone ?: '0551230000'])->save();
        $this->assertSame('sms', \App\Services\LoginSecurity::method($owner->fresh()));
        foreach (range(1, 5) as $i) {
            MessageLog::create(['establishment_id' => null, 'kind' => 'login_code', 'tier' => 'basic', 'channel' => 'sms', 'phone' => \App\Services\AccountSecurity::phone($owner->phone),
                'cost' => 0, 'platform_cost' => 0, 'status' => 'sent', 'created_at' => now()->subMinutes(10)]);
        }
        // للمالك بريد، فلا يبقى في صفحة الدخول: شاشة الرمز بالسبب ومنها «رمز على البريد» (مراجعة TAS-3101)
        $this->from('/login')->post('/login', ['via' => 'email', 'email' => $owner->email, 'password' => 'Admin@123'])
            ->assertRedirect(route('login.verify'))->assertSessionHasNoErrors();
        $this->get(route('login.verify'))->assertOk()->assertSee('أُرسلت رموز كثيرة إلى رقمك خلال الساعة الأخيرة — انتظر قليلًا أو اختر طريقة تحقق أخرى.');
        $this->assertGuest();
    }
}
