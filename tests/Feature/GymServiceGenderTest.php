<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\GymMembership;
use App\Models\GymPlan;
use App\Models\Party;
use App\Models\User;
use App\Platform\DemoAccounts;
use App\Services\GymMemberships;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** ملاحظتا المراجع على TAS-3622: الخدمة المخصصة لجنس (حصص السيدات لا تظهر للرجال ولا تُحجز لهم)، وصفحة الموعد تبقى على نطاق البوابة */
class GymServiceGenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['brand.hosts' => ['pos' => 'pos.lfeen.com', 'store' => 'store.lfeen.com', 'fit' => 'fit.lfeen.com']]);
    }

    /** نادي المعاينة، ومشترك داخل بوابته على fit */
    private function portal(string $phone, ?string $gender): array
    {
        $r = app(DemoAccounts::class)->create('gym', 'Secret123', ['as' => 'gender-'.$phone]);
        $est = User::where('email', $r['email'])->sole()->establishment;
        $slug = GymMemberships::portal($est)->slug;
        $this->postJson(route('store.login.code', [$slug], false), ['phone' => $phone])->assertOk();
        $this->postJson(route('store.login.verify', [$slug], false), ['phone' => $phone, 'code' => '111111'])->assertOk();
        $this->postJson(route('store.login.name', [$slug], false), ['name' => 'عضو الاختبار', 'email' => 'm'.$phone.'@example.com'])->assertOk();
        $party = Party::where('establishment_id', $est->id)->where('phone', $phone)->sole();
        $party->update(['gender' => $gender]);

        return [$est, $slug, $party];
    }

    public function test_service_dialog_saves_who_the_service_is_for(): void
    {
        $owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->actingAs($owner)->post(route('appointments.setup.services.store'), ['name' => 'زومبا', 'duration' => 60, 'price' => 40, 'modes' => 'in_person',
            'prepay' => 'none', 'is_active' => 1, 'gender' => 'female'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post(route('appointments.setup.services.store'), ['name' => 'سباحة', 'duration' => 60, 'price' => 40, 'modes' => 'in_person',
            'prepay' => 'none', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['female', 'any'], BookableService::whereIn('name', ['زومبا', 'سباحة'])->orderBy('id')->pluck('gender')->all());
        $this->actingAs($owner)->post(route('appointments.setup.services.store'), ['name' => 'خطأ', 'duration' => 60, 'price' => 0, 'modes' => 'in_person',
            'prepay' => 'none', 'gender' => 'kids'])->assertSessionHasErrors('gender');
        $this->actingAs($owner)->get(route('appointments.setup', ['tab' => 'services']))->assertOk()->assertSee(__('للنساء'))->assertSee('id="sv-gender"', false);
    }

    public function test_women_only_class_is_hidden_from_a_man_in_the_portal_and_refused_by_the_server(): void
    {
        [$est, $slug, $man] = $this->portal('0551112233', 'male');
        $yoga = BookableService::where('establishment_id', $est->id)->where('gym_cover', 'members')->sole();
        $this->get("https://fit.lfeen.com/{$slug}/book")->assertOk()->assertSee($yoga->name);

        $yoga->update(['gender' => 'female']);
        $this->get("https://fit.lfeen.com/{$slug}/book")->assertOk()->assertDontSee($yoga->name);

        // الخادم يرفض حجزها له حتى لو أُرسل الطلب مباشرة
        $provider = AppointmentProvider::whereHas('services', fn ($q) => $q->whereKey($yoga->id))->sole();
        $day = GymMemberships::today()->addDay()->toDateString();
        $this->post("https://fit.lfeen.com/booking/{$est->public_id}", ['service' => $yoga->public_id, 'provider' => $provider->public_id, 'mode' => 'in_person',
            'date' => $day, 'time' => '18:00', 'customer_name' => $man->name, 'customer_phone' => $man->phone])->assertSessionHasErrors('service');
        $this->assertSame(0, Appointment::where('bookable_service_id', $yoga->id)->where('party_id', $man->id)->count());
    }

    public function test_member_gender_comes_from_the_profile_or_the_plan_of_an_active_membership_and_a_visitor_is_not_blocked(): void
    {
        [$est, , $member] = $this->portal('0552223344', null);
        $yoga = BookableService::where('establishment_id', $est->id)->where('gym_cover', 'members')->sole();
        $yoga->update(['gender' => 'female']);
        $this->assertNull(GymMemberships::memberGender($member));
        $this->assertFalse(GymMemberships::genderMismatch($yoga, $member)); // الجنس غير معروف: لا يُمنع

        $men = GymPlan::where('establishment_id', $est->id)->where('gender', 'male')->firstOrFail();
        GymMembership::create(['establishment_id' => $est->id, 'party_id' => $member->id, 'gym_plan_id' => $men->id, 'status' => 'active',
            'number' => 'GM-T-1', 'token' => str_repeat('t', 40), 'starts_on' => GymMemberships::today()->subDay()->toDateString(), 'ends_on' => GymMemberships::today()->addMonth()->toDateString()]);
        $this->assertSame('male', GymMemberships::memberGender($member->fresh()));
        $this->assertTrue(GymMemberships::genderMismatch($yoga, $member->fresh()));

        $member->update(['gender' => 'female']); // ملفه يُقدَّم على الباقة
        $this->assertFalse(GymMemberships::genderMismatch($yoga, $member->fresh()));
    }

    public function test_booking_from_the_portal_lands_on_the_appointment_page_on_the_portal_host(): void
    {
        [$est, $slug, $man] = $this->portal('0553334455', 'male');
        $pt = BookableService::where('establishment_id', $est->id)->where('gym_cover', 'pt')->sole();
        $provider = AppointmentProvider::whereHas('services', fn ($q) => $q->whereKey($pt->id))->sole();
        $day = GymMemberships::today()->addDays(2)->toDateString();

        $res = $this->post("https://fit.lfeen.com/booking/{$est->public_id}", ['service' => $pt->public_id, 'provider' => $provider->public_id, 'mode' => 'in_person',
            'date' => $day, 'time' => '08:00', 'customer_name' => $man->name, 'customer_phone' => $man->phone])->assertSessionHasNoErrors();
        $a = Appointment::where('bookable_service_id', $pt->id)->where('party_id', $man->id)->sole();
        $res->assertRedirect('https://fit.lfeen.com/ap/'.$a->token);
        $this->get('https://fit.lfeen.com/ap/'.$a->token)->assertOk()->assertSee('data-fit-header', false)->assertSee($a->number);
    }
}
