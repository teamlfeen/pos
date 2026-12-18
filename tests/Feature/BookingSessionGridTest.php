<?php

namespace Tests\Feature;

use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\User;
use App\Platform\DemoAccounts;
use App\Services\Bookings;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** المواعيد المتتالية (طلب حسن #16 على TAS-3619): جلسة 30 دقيقة وفاصل 15 = موعد كل 45 دقيقة، والنادي يبدأ بها */
class BookingSessionGridTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_club_offers_back_to_back_sessions_with_the_provider_gap_and_any_business_can_choose_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $r = app(DemoAccounts::class)->create('gym', 'Secret123', ['as' => 'session-grid']);
        $owner = User::where('email', $r['email'])->sole();
        $est = $owner->establishment;
        $p = AppointmentProvider::where('establishment_id', $est->id)->where('is_active', true)->firstOrFail();
        $service = $p->services()->firstOrFail();
        $service->update(['duration' => 30]);
        $p->update(['gap' => 15]);
        $date = CarbonImmutable::now(Bookings::tz())->addDays(3)->toDateString();
        $gaps = fn (array $t) => array_values(array_unique(array_map(fn ($a, $b) => CarbonImmutable::parse($a)->diffInMinutes(CarbonImmutable::parse($b)), array_slice($t, 0, -1), array_slice($t, 1))));

        $this->assertSame(0, Bookings::settings($est)['step']);
        $slots = app(Bookings::class)->slots($p, $service, $date);
        $this->assertGreaterThan(2, count($slots));
        $this->assertContains(45.0, array_map('floatval', $gaps($slots)));
        $this->assertNotContains(15.0, array_map('floatval', $gaps($slots)));

        // اختيار التاجر من إعدادات الحجز يبقى كما هو
        $this->actingAs($owner)->get(route('appointments.setup', ['tab' => 'policy']))->assertOk()->assertSee('نهاية الجلسة والفاصل بعدها');
        Bookings::save($est, ['step' => 15] + Bookings::settings($est->fresh()));
        $this->assertSame(15, Bookings::settings($est->fresh())['step']);
        $this->assertContains(15.0, array_map('floatval', $gaps(app(Bookings::class)->slots($p->fresh(), $service, $date))));
    }
}
