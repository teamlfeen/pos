<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\GymPlan;
use App\Models\Party;
use App\Models\User;
use App\Platform\DemoAccounts;
use App\Services\GymMemberships;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** نوع فرع النادي (رجالي، نسائي، مختلط) وفئة صالته، وقصر الباقة على فئات صالات (TAS-3623) */
class GymBranchTypeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private Branch $branch;

    private GymPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $r = app(DemoAccounts::class)->create('gym', 'Secret123', ['as' => 'branch-type']);
        $this->owner = User::where('email', $r['email'])->sole();
        $this->est = $this->owner->establishment;
        $this->branch = Branch::where('establishment_id', $this->est->id)->where('site_type', '!=', 'cloud')->orderBy('id')->firstOrFail();
        $this->plan = GymPlan::where('establishment_id', $this->est->id)->where('category', 'رجال')->where('name', 'شهري')->sole();
    }

    private function member(string $phone, ?string $gender): Party
    {
        return Party::create(['establishment_id' => $this->est->id, 'name' => 'عضو '.$phone, 'phone' => $phone, 'is_customer' => true, 'gender' => $gender]);
    }

    private function saveBranch(array $club)
    {
        return $this->actingAs($this->owner)->from(route('branches.index'))
            ->put(route('manage.update', ['branch', $this->branch->id]), ['code' => $this->branch->code, 'name' => $this->branch->name, 'activity_id' => $this->branch->activity_id, 'is_active' => 1] + $club);
    }

    public function test_the_branch_page_sets_the_club_type_and_tier_shown_on_the_branches_list_and_the_portal(): void
    {
        $this->actingAs($this->owner)->get(route('branches.index'))->assertOk()->assertSee('name="club_gender"', false)->assertSee('name="club_tier"', false);
        $this->saveBranch(['club_gender' => 'kids'])->assertSessionHasErrors('club_gender');
        $this->saveBranch(['club_gender' => 'female', 'club_tier' => 'premium'])->assertSessionHasNoErrors();
        $this->assertEquals(['female', 'premium'], [$this->branch->refresh()->club_gender, $this->branch->club_tier]);
        $this->actingAs($this->owner)->get(route('branches.index'))->assertSee('data-club-type', false)->assertSee('نسائي')->assertSee('بريميوم');

        auth()->logout();
        $slug = GymMemberships::portal($this->est)->slug;
        $this->followingRedirects()->get(route('store.membership', [$slug], false))->assertOk()->assertSee('data-branch-type', false)->assertSee('نسائي');
        $this->followingRedirects()->get(route('store.membership', [$slug, 'lang' => 'en'], false))->assertOk()->assertSee('Women')->assertSee('Premium');
    }

    public function test_reception_refuses_a_member_of_the_other_gender_and_a_plan_of_the_other_tier(): void
    {
        $gym = app(GymMemberships::class);
        $man = $gym->subscribe($this->plan, $this->member('0550002001', 'male'), ['source' => 'pos'], $this->owner);
        $this->branch->update(['club_gender' => 'male', 'club_tier' => 'economy']);
        $this->assertTrue($gym->manualCheckin($man, $this->branch->id, $this->owner)->allowed);

        $this->branch->update(['club_gender' => 'female']);
        $c = $gym->manualCheckin($man->refresh(), $this->branch->id, $this->owner);
        $this->assertEquals([false, 'gender'], [$c->allowed, $c->reason]);

        // مختلط يستقبل الجميع، والباقة المقصورة على بريميوم لا تدخل صالة اقتصادية
        $this->branch->update(['club_gender' => 'mixed']);
        $this->plan->update(['tiers' => ['premium']]);
        $c = $gym->manualCheckin($man->refresh(), $this->branch->id, $this->owner);
        $this->assertEquals([false, 'tier'], [$c->allowed, $c->reason]);
        $this->branch->update(['club_tier' => 'premium']);
        $this->assertTrue($gym->manualCheckin($man->refresh(), $this->branch->id, $this->owner)->allowed);
    }

    public function test_the_sale_refuses_a_plan_or_member_that_does_not_fit_a_single_gender_branch(): void
    {
        $gym = app(GymMemberships::class);
        $this->branch->update(['club_gender' => 'female']);
        $women = GymPlan::where('establishment_id', $this->est->id)->where('gender', 'female')->firstOrFail();

        // باقة الرجال لا تُباع في فرع نسائي، وباقة النساء لا تُباع فيه لعضو رجل
        foreach ([[$this->plan, $this->member('0550002002', null)], [$women, $this->member('0550002003', 'male')]] as [$plan, $party]) {
            try {
                $gym->subscribe($plan, $party, ['source' => 'pos', 'branch_id' => $this->branch->id], $this->owner);
                $this->fail('sold');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('نسائي', $e->errors()['party_id'][0]);
            }
        }
        $this->assertNotNull($gym->subscribe($women, $this->member('0550002004', 'female'), ['source' => 'pos', 'branch_id' => $this->branch->id], $this->owner)->id);
        // البوابة دفعت، فلا تُرفض العضوية بفرع متجرها
        $this->assertNotNull($gym->subscribe($this->plan, $this->member('0550002005', 'male'), ['source' => 'online', 'branch_id' => $this->branch->id], null)->id);
    }

    public function test_a_plan_is_limited_to_lounge_tiers_from_the_plans_page_and_shown_on_the_portal_card(): void
    {
        $base = $this->plan->only(['name', 'name_en', 'category', 'category_en', 'gender', 'period', 'period_unit', 'price']) + ['is_active' => 1, 'online' => 1];
        $this->actingAs($this->owner)->put(route('gym.plans.update', $this->plan), ['tiers' => ['vip']] + $base)->assertSessionHasErrors('tiers.0');
        $this->actingAs($this->owner)->put(route('gym.plans.update', $this->plan), ['tiers' => ['standard', 'premium']] + $base)->assertSessionHasNoErrors();
        $this->assertEquals(['standard', 'premium'], $this->plan->refresh()->tiers);
        $this->actingAs($this->owner)->get(route('gym.plans'))->assertOk()->assertSee('name="tiers[]"', false)->assertSee('صالات قياسية وبريميوم');

        // كل الفئات مختارة = بلا قيد
        $this->actingAs($this->owner)->put(route('gym.plans.update', $this->plan), ['tiers' => array_keys(Branch::CLUB_TIERS)] + $base);
        $this->assertNull($this->plan->refresh()->tiers);

        $this->plan->update(['tiers' => ['premium']]);
        auth()->logout();
        $slug = GymMemberships::portal($this->est)->slug;
        $this->followingRedirects()->get(route('store.membership', [$slug], false))->assertOk()->assertSee('data-plan-tiers', false)->assertSee('صالات بريميوم');
        $this->followingRedirects()->get(route('store.membership', [$slug, 'lang' => 'en'], false))->assertOk()->assertSee('Premium lounges');
    }
}
