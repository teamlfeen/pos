<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\GymCheckin;
use App\Models\GymMembership;
use App\Models\GymMembershipLog;
use App\Models\GymPlan;
use App\Models\OnlineOrder;
use App\Models\Party;
use App\Models\User;
use App\Platform\DemoAccounts;
use App\Services\GymMemberships;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** تفاصيل باقة النادي (TAS-3621): الفئة العمرية، والمرافق المشمولة، والخدمات المجانية رصيدًا للعضو */
class GymPlanDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private GymPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $r = app(DemoAccounts::class)->create('gym', 'Secret123', ['as' => 'plan-details']);
        $this->owner = User::where('email', $r['email'])->sole();
        $this->est = $this->owner->establishment;
        $this->plan = GymPlan::where('establishment_id', $this->est->id)->where('category', 'رجال')->where('name', 'شهري')->sole();
    }

    /** حفظ الباقة من النافذة بقيمها الحالية مع تفاصيل جديدة */
    private function savePlan(array $details): TestResponse
    {
        $base = $this->plan->only(['name', 'name_en', 'category', 'category_en', 'gender', 'period', 'period_unit', 'price', 'visits', 'freeze_days', 'freeze_times', 'pt_sessions'])
            + ['is_active' => 1, 'online' => 1];

        return $this->actingAs($this->owner)->put(route('gym.plans.update', $this->plan), $details + $base);
    }

    private function member(string $phone, ?string $birth): Party
    {
        return Party::create(['establishment_id' => $this->est->id, 'name' => 'عضو '.$phone, 'phone' => $phone, 'is_customer' => true, 'birth_date' => $birth]);
    }

    public function test_a_plan_has_an_age_range_included_facilities_and_free_services_shown_in_admin_and_on_the_portal(): void
    {
        $this->savePlan(['min_age' => 30, 'max_age' => 16])->assertSessionHasErrors('max_age');
        $this->savePlan(['facilities' => ['spa']])->assertSessionHasErrors('facilities.0');

        $this->savePlan(['min_age' => 16, 'max_age' => 60, 'facilities' => ['gym', 'cardio'], 'perks' => ['inbody' => 2, 'diet' => 1, 'guest' => 0, 'x' => 5]])->assertSessionHasNoErrors();
        $this->plan->refresh();
        $this->assertEquals([16, 60, ['gym', 'cardio'], ['inbody' => 2, 'diet' => 1]], [$this->plan->min_age, $this->plan->max_age, $this->plan->facilities, $this->plan->perks]);

        // كل المرافق مختارة = بلا قيد
        $this->savePlan(['min_age' => 16, 'max_age' => 60, 'facilities' => array_keys(GymMemberships::CATALOG['facilities']), 'perks' => ['inbody' => 2, 'diet' => 1]]);
        $this->assertNull($this->plan->refresh()->facilities);
        $this->savePlan(['min_age' => 16, 'max_age' => 60, 'facilities' => ['gym', 'cardio'], 'perks' => ['inbody' => 2, 'diet' => 1]]);

        $this->actingAs($this->owner)->get(route('gym.plans'))->assertOk()
            ->assertSee('من 16 إلى 60 سنة')->assertSee('صالة الحديد، صالة اللياقة')->assertSee('2 × قياس InBody')->assertSee('name="perks[inbody]"', false)->assertSee('id="catalog"', false);

        auth()->logout();
        $slug = GymMemberships::portal($this->est)->slug;
        $this->followingRedirects()->get(route('store.membership', [$slug], false))->assertOk()
            ->assertSee('data-plan-free', false)->assertSee('2 × قياس InBody')->assertSee('برنامج غذائي')->assertSee('صالة الحديد')->assertSee('من 16 إلى 60 سنة');
        $this->followingRedirects()->get(route('store.membership', [$slug, 'lang' => 'en'], false))->assertOk()
            ->assertSee('2 × InBody scan')->assertSee('Weights hall');
    }

    public function test_the_age_range_is_checked_when_selling_at_the_desk_and_before_paying_on_the_portal(): void
    {
        $this->plan->update(['min_age' => 18, 'max_age' => 40]);
        $gym = app(GymMemberships::class);

        foreach ([[null, 'أضف تاريخ ميلاد العضو'], [now()->subYears(15)->toDateString(), 'عمر العضو 15 سنة']] as $i => [$birth, $msg]) {
            try {
                $gym->subscribe($this->plan, $this->member('055000100'.$i, $birth), ['source' => 'pos'], $this->owner);
                $this->fail('يجب رفض العمر');
            } catch (ValidationException $e) {
                $this->assertStringContainsString($msg, $e->errors()['party_id'][0]);
            }
        }
        $ok = $gym->subscribe($this->plan, $this->member('0550001009', now()->subYears(25)->toDateString()), ['source' => 'pos'], $this->owner);
        $this->assertSame('active', $ok->status);

        // البوابة: يُطلب تاريخ الميلاد مرة ويُحفظ، والعمر خارج الفئة يُرفض قبل إنشاء الطلب
        $p = $this->member('0557001122', null);
        $slug = GymMemberships::portal($this->est)->slug;
        $this->postJson(route('store.login.code', [$slug], false), ['phone' => '0557001122'])->assertOk();
        $this->postJson(route('store.login.verify', [$slug], false), ['phone' => '0557001122', 'code' => '111111'])->assertOk();
        $this->get(route('store.membership.join', [$slug, $this->plan->public_id], false))->assertOk()->assertSee('name="birth_date"', false)->assertSee('من 18 إلى 40 سنة');
        $this->post(route('store.membership.subscribe', [$slug, $this->plan->public_id], false), ['payment' => 'card', 'consent' => 1])->assertSessionHasErrors('birth_date');
        $this->post(route('store.membership.subscribe', [$slug, $this->plan->public_id], false), ['payment' => 'card', 'consent' => 1, 'birth_date' => now()->subYears(50)->toDateString()])
            ->assertSessionHasErrors('birth_date');
        $this->assertSame(50, $p->refresh()->birth_date->age);
        $this->assertSame(0, OnlineOrder::where('party_id', $p->id)->count());
        $this->get(route('store.membership.join', [$slug, $this->plan->public_id], false))->assertDontSee('name="birth_date"', false)->assertSee('data-age-problem', false);
        // بعد الرفض: الرسالة مرة واحدة، وزر الدفع معطّل لأن الرفض معروف قبل الضغط (TAS-3622)
        $this->from(route('store.membership.join', [$slug, $this->plan->public_id], false))
            ->post(route('store.membership.subscribe', [$slug, $this->plan->public_id], false), ['payment' => 'card', 'consent' => 1])->assertSessionHasErrors('birth_date');
        $html = $this->get(route('store.membership.join', [$slug, $this->plan->public_id], false))->getContent();
        $this->assertSame(1, substr_count($html, 'عمر العضو 50 سنة'));
        $this->assertMatchesRegularExpression('/<button class="btn btn-primary w-full[^"]*"\s+disabled/', $html);
    }

    public function test_reception_at_a_facility_admits_only_plans_that_include_it(): void
    {
        $this->plan->update(['facilities' => ['gym', 'cardio']]);
        $m = app(GymMemberships::class)->subscribe($this->plan, $this->member('0551112233', null), ['source' => 'manual'], $this->owner);
        $this->actingAs($this->owner);

        $this->get(route('gym.reception', ['facility' => 'pool']))->assertOk()->assertSee('id="rc-facility"', false);
        $this->postJson(route('gym.reception.checkin', $m))->assertOk()->assertJsonPath('allowed', false)->assertJsonPath('reason', __('الباقة لا تشمل هذا المرفق'))->assertJsonPath('today', $today = GymMemberships::visitsToday($this->est));

        // رد الدخول يحمل عداد «زيارات اليوم» فتتحدث البطاقة في مكانها، والدخول المتكرر لا يزيده (TAS-3622)
        $this->get(route('gym.reception', ['facility' => 'cardio']))->assertOk()->assertSee('data-today', false);
        $this->postJson(route('gym.reception.checkin', $m))->assertJsonPath('allowed', true)->assertJsonPath('today', $today + 1);
        // اسم الفرع بالإنجليزية في شاشات النادي (TAS-3618)
        \App\Models\Branch::where('establishment_id', $this->est->id)->update(['contact_info' => ['name_en' => 'Al Malqa Branch']]);
        $this->withSession(['locale' => 'en'])->get(route('gym.checkins'))->assertOk()->assertSee('Al Malqa Branch');
        $this->withSession(['locale' => 'ar'])->get(route('gym.reception', ['facility' => '']))->assertOk();
        $this->postJson(route('gym.reception.checkin', $m))->assertJsonPath('allowed', true)->assertJsonPath('today', $today + 1);
        $this->assertSame([null, 'cardio', 'pool'], GymCheckin::where('gym_membership_id', $m->id)->orderByDesc('id')->pluck('facility')->all());
    }

    public function test_old_generated_history_lines_become_templates_shown_in_the_viewer_language(): void
    {
        $this->plan->update(['perks' => ['inbody' => 2]]);
        $m = app(GymMemberships::class)->subscribe($this->plan, $this->member('0553334466', null), ['source' => 'manual'], $this->owner);
        $migration = require database_path('migrations/2027_04_30_000000_add_meta_to_gym_membership_logs.php');
        $migration->down();
        $rows = [['perk_used', 'قياس InBody (1 من 2)'], ['pt_used', 'موعد APT-0007'], ['pt_returned', 'إلغاء الموعد APT-0007'], ['cancelled', 'سفر']];
        foreach ($rows as [$action, $note]) {
            \DB::table('gym_membership_logs')->insert(['gym_membership_id' => $m->id, 'action' => $action, 'note' => $note, 'by' => 'staff', 'created_at' => now()]);
        }
        $migration->up();

        $logs = GymMembershipLog::where('gym_membership_id', $m->id)->whereIn('action', ['perk_used', 'pt_used', 'pt_returned', 'cancelled'])->orderBy('id')->get();
        $this->assertSame('inbody', $logs[0]->meta['perk']);
        $this->assertSame(['قياس InBody (1 من 2)', 'موعد APT-0007', 'إلغاء الموعد APT-0007', 'سفر'], $logs->map->noteText()->all());
        app()->setLocale('en');
        $this->assertSame(['InBody scan (1 of 2)', 'Appointment APT-0007', 'Appointment APT-0007 cancelled', 'سفر'], $logs->map->noteText()->all());
        app()->setLocale('ar');
    }

    public function test_free_services_become_a_member_balance_used_from_the_member_file_and_added_on_renewal(): void
    {
        $this->plan->update(['perks' => ['inbody' => 2, 'diet' => 1]]);
        $gym = app(GymMemberships::class);
        $p = $this->member('0553334455', null);
        $m = $gym->subscribe($this->plan, $p, ['source' => 'manual'], $this->owner);
        $this->assertSame(['total' => 2, 'used' => 0, 'name' => 'قياس InBody'], array_intersect_key($m->perks['inbody'], array_flip(['total', 'used', 'name'])));

        $this->actingAs($this->owner)->get(route('gym.show', $m))->assertOk()->assertSee('data-perks', false)->assertSee('استُخدم 0 من 2');
        $this->post(route('gym.perk', $m), ['perk' => 'diet'])->assertSessionHasNoErrors();
        $this->post(route('gym.perk', $m), ['perk' => 'diet'])->assertSessionHasErrors('perk');
        $this->post(route('gym.perk', $m), ['perk' => 'nope'])->assertSessionHasErrors('perk');
        $this->assertSame(1, $m->refresh()->perks['diet']['used']);
        $this->assertSame(1, GymMembershipLog::where('gym_membership_id', $m->id)->where('action', 'perk_used')->count());
        // سطر السجل والشارة بلغة العارض لا بلغة من نفّذ الإجراء (TAS-3622)
        $this->get(route('gym.show', $m))->assertSee('برنامج غذائي (1 من 1)')->assertSee('استُنفدت');
        $this->withSession(['locale' => 'en'])->get(route('gym.show', $m))->assertSee('Nutrition plan (1 of 1)')->assertSee('Used up')->assertDontSee('(1 من 1)');
        $this->withSession(['locale' => 'ar']);

        // التمديد يضيف رصيد الباقة إلى ما بقي، واسم الخدمة محفوظ ولو عدّل النادي قائمته
        $this->put(route('gym.catalog'), ['facilities' => [['key' => 'gym', 'name' => 'صالة الحديد']],
            'perks' => [['key' => 'inbody', 'name' => 'قياس تكوين الجسم', 'name_en' => 'Body scan'], ['key' => '', 'name' => 'منشفة'], ['key' => 'diet', 'name' => '']]])->assertSessionHasNoErrors();
        $catalog = GymMemberships::catalog($this->est->refresh());
        $this->assertSame(['gym'], array_keys($catalog['facilities']));
        $this->assertSame('قياس تكوين الجسم', $catalog['perks']['inbody']['name']);
        $this->assertCount(2, $catalog['perks']);
        $m = $gym->subscribe($this->plan->refresh(), $p, ['source' => 'manual'], $this->owner);
        $this->assertSame([4, 0], [$m->perks['inbody']['total'], $m->perks['inbody']['used']]);
        $this->assertSame([1, 1], [$m->perks['diet']['total'], $m->perks['diet']['used']]); // حُذفت من القائمة فلا يُضاف لها، ويبقى رصيدها
        $this->assertSame(1, GymMembership::where('party_id', $p->id)->count());

        // البوابة تعرض الرصيد للعضو
        auth()->logout();
        $slug = GymMemberships::portal($this->est)->slug;
        $this->postJson(route('store.login.code', [$slug], false), ['phone' => '0553334455'])->assertOk();
        $this->postJson(route('store.login.verify', [$slug], false), ['phone' => '0553334455', 'code' => '111111'])->assertOk();
        $this->followingRedirects()->get(route('store.membership', [$slug], false))->assertOk()->assertSee('بقي 4 من 4');
    }
}
