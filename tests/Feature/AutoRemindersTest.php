<?php

namespace Tests\Feature;

use App\Models\CustomerReminder;
use App\Models\MessageLog;
use App\Models\Party;
use App\Models\PlatformSetting;
use App\Models\RentalContract;
use App\Models\User;
use App\Services\AutoReminders;
use App\Services\MessageCredits;
use App\Support\Addons;
use Carbon\CarbonInterface;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Once;
use Tests\TestCase;

/** التذكير الآلي باستلام المؤجَّر وإرجاعه، برسالة أو اتصال آلي من رصيد الرسائل (TAS-2883) */
class AutoRemindersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        Addons::enableFor($this->owner->establishment, 'rental');
        PlatformSetting::put('messaging', ['price' => ['sms' => 0.1, 'whatsapp' => 0.06, 'call' => 0.3], 'cost' => ['sms' => 0.04, 'whatsapp' => 0.03, 'call' => 0.2],
            'basic_daily' => 10, 'low_alert' => 5, 'packs' => [['amount' => 50, 'bonus' => 0]]]);
    }

    private function contract(string $status, CarbonInterface $starts, CarbonInterface $ends, string $phone = '0551112233'): RentalContract
    {
        $est = $this->owner->establishment;
        $party = Party::create(['establishment_id' => $est->id, 'is_customer' => true, 'name' => 'عميل التأجير', 'phone' => $phone]);

        return RentalContract::create(['establishment_id' => $est->id, 'branch_id' => $this->owner->branchIds()->first(), 'party_id' => $party->id,
            'number' => 'R-'.random_int(1000, 9999), 'status' => $status, 'starts_at' => $starts, 'ends_at' => $ends]);
    }

    private function rules(array $return, array $pickup = ['on' => '0', 'channel' => 'sms', 'hours' => 24, 'attempts' => 1]): void
    {
        $this->actingAs($this->owner)->put('/settings/message-credits/reminders', ['r' => ['rental_return' => $return, 'rental_pickup' => $pickup]])
            ->assertSessionHasNoErrors()->assertRedirect(route('message-credits.show').'#reminders');
    }

    public function test_return_reminder_is_sent_once_inside_its_window_and_charged(): void
    {
        MessageCredits::move($this->owner->establishment, 'grant', 1);
        $this->rules(['on' => '1', 'channel' => 'sms', 'hours' => 24, 'attempts' => 1]);
        $soon = $this->contract('active', now()->subDay(), now()->addHours(20));
        $later = $this->contract('active', now()->subDay(), now()->addHours(30));
        $returned = $this->contract('returned', now()->subDay(), now()->addHours(5));

        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertSame([$soon->id], CustomerReminder::where('status', 'sent')->pluck('subject_id')->all());
        $this->assertSame('rental_return', MessageLog::sole()->kind);
        $this->assertEqualsWithDelta(0.9, MessageCredits::balance($this->owner->establishment), 0.0001);
        $this->assertStringContainsString($soon->number, AutoReminders::text('rental_return', $soon, 'sms'));

        // مرة واحدة لكل عقد
        $this->artisan('reminders:send');
        $this->assertSame(1, MessageLog::count());
        // يدخل العقد الثاني نافذته بعد 7 ساعات
        $this->travel(7)->hours();
        $this->artisan('reminders:send');
        $this->assertSame([$soon->id, $later->id], CustomerReminder::where('status', 'sent')->orderBy('id')->pluck('subject_id')->all());
        $this->assertNull(CustomerReminder::where('subject_id', $returned->id)->first());
    }

    public function test_calls_are_retried_and_blocked_reminders_wait_for_balance(): void
    {
        $this->rules(['on' => '1', 'channel' => 'call', 'hours' => 12, 'attempts' => 3], ['on' => '1', 'channel' => 'sms', 'hours' => 6, 'attempts' => 1]);
        $c = $this->contract('active', now()->subDay(), now()->addHours(10));
        $pick = $this->contract('reserved', now()->addHours(4), now()->addDays(2));

        // بلا رصيد: لا يُحسب محاولة، ويُعاد بعد ساعة
        AutoReminders::run();
        $r = CustomerReminder::where('subject_id', $c->id)->sole();
        $this->assertSame(['pending', 0, 'no_balance', 'call'], [$r->status, $r->attempts, $r->last_reason, $r->channel]);

        MessageCredits::move($this->owner->establishment, 'grant', 5);
        $this->travel(61)->minutes();
        Log::spy();
        AutoReminders::run();
        Log::shouldHaveReceived('info')->withArgs(fn ($m) => str_starts_with($m, 'CALL to 0551112233'))->once();
        $this->assertSame('sent', $r->fresh()->status);
        $this->assertSame('sent', CustomerReminder::where('subject_id', $pick->id)->value('status'));
        $this->assertEqualsWithDelta(4.6, MessageCredits::balance($this->owner->establishment), 0.0001); // 0.3 للمكالمة و0.1 للرسالة
        $this->assertEqualsCanonicalizing(['call', 'sms'], MessageLog::where('status', 'sent')->pluck('channel')->all());
    }

    public function test_failed_calls_stop_after_the_set_attempts_and_passed_events_expire(): void
    {
        MessageCredits::move($this->owner->establishment, 'grant', 5);
        $this->rules(['on' => '1', 'channel' => 'call', 'hours' => 12, 'attempts' => 2]);
        $c = $this->contract('active', now()->subDay(), now()->addHours(11));
        config(['services.calls.driver' => 'log']);
        $this->app->detectEnvironment(fn () => 'production'); // مزوّد غير مضبوط على الإنتاج: المكالمة تتعذر

        AutoReminders::run();
        $this->assertSame([1, 'pending'], [CustomerReminder::sole()->attempts, CustomerReminder::sole()->status]);
        $this->assertSame('send_failed', CustomerReminder::sole()->last_reason);
        $this->app->detectEnvironment(fn () => 'testing');

        // العقد أُرجع قبل المحاولة التالية: ينتهي التذكير بلا مكالمة
        $c->update(['status' => 'returned']);
        $this->travel(31)->minutes();
        AutoReminders::run();
        $this->assertSame('expired', CustomerReminder::sole()->status);
    }

    public function test_settings_need_the_rental_addon_and_validate_values(): void
    {
        $this->actingAs($this->owner)->get('/settings/message-credits')->assertOk()->assertSee('data-reminders', false)->assertSee('تذكير بإرجاع المؤجَّر');
        $this->put('/settings/message-credits/reminders', ['r' => ['rental_return' => ['on' => '1', 'channel' => 'fax', 'hours' => 5, 'attempts' => 9], 'rental_pickup' => ['channel' => 'sms', 'hours' => 24, 'attempts' => 1]]])
            ->assertSessionHasErrors(['r.rental_return.channel', 'r.rental_return.hours', 'r.rental_return.attempts']);

        $est = $this->owner->establishment->fresh();
        // بلا الإيجار تبقى قاعدة المواعيد وحدها (TAS-2981)، وبلا الإضافتين يختفي القسم
        $est->update(['addons' => array_values(array_diff(Addons::enabled($est), ['rental']))]);
        Once::flush();
        $this->owner->unsetRelation('establishment'); // المستخدم نفسه في الطلبات التالية
        $this->get('/settings/message-credits')->assertOk()->assertSee('data-rule="appointment"', false)->assertDontSee('data-rule="rental_return"', false);
        $est->update(['addons' => array_values(array_diff(Addons::enabled($est), ['rental', 'appointments']))]);
        Once::flush();
        $this->owner->unsetRelation('establishment');
        $this->get('/settings/message-credits')->assertOk()->assertDontSee('data-reminders', false);
        $this->put('/settings/message-credits/reminders', [])->assertNotFound();
    }
}
