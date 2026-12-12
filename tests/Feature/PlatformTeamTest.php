<?php

namespace Tests\Feature;

use App\Mail\AccountNotice;
use App\Models\Conversation;
use App\Models\PlatformAdmin;
use App\Models\PlatformDepartment;
use App\Models\PlatformRole;
use App\Models\PlatformTeamChange;
use App\Models\User;
use App\Platform\AdminAccess;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** فريق المنصة (TAS-3177): الأقسام والأدوار والمستخدمون، وحماية كل مسار في /admin بصلاحيته، وإسناد التذاكر */
class PlatformTeamTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
    }

    private function member(string $role, string $email = 'cs@lfeen.test'): PlatformAdmin
    {
        $r = PlatformRole::where('name', $role)->firstOrFail();

        return PlatformAdmin::create(['name' => 'عضو '.$role, 'email' => $email, 'password' => 'Secret#12345', 'role_id' => $r->id, 'department_id' => $r->department_id]);
    }

    public function test_default_departments_and_roles_exist_and_existing_admins_keep_full_access(): void
    {
        $this->assertSame(['الإدارة العامة', 'خدمة العملاء', 'المبيعات والاشتراكات', 'المالية', 'التقنية والتكاملات'], PlatformDepartment::orderBy('sort')->pluck('name')->all());
        $this->assertTrue($this->owner->hasFullAccess());
        $this->assertSame('الإدارة العامة', $this->owner->department->name);
        $this->assertTrue(PlatformRole::where('name', 'مدير المنصة')->value('is_system'));
    }

    public function test_every_admin_route_belongs_to_an_area_or_is_open(): void
    {
        $missing = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('auth:platform', $r->gatherMiddleware(), true))
            ->map(fn ($r) => $r->getName())
            ->filter(fn ($name) => AdminAccess::areaOf($name) === null)->values()->all();
        $this->assertSame([], $missing, 'مسارات بلا مجال: '.implode(', ', $missing));
        $this->assertSame('billing', AdminAccess::areaOf('admin.stores.refund'));
        $this->assertSame('stores', AdminAccess::areaOf('admin.stores.show'));
        $this->assertSame('messaging', AdminAccess::areaOf('admin.stores.message-credits'));
        $this->assertSame('', AdminAccess::areaOf('admin.security.totp'));
    }

    public function test_customer_service_agent_sees_only_their_pages(): void
    {
        $agent = $this->member('موظف خدمة العملاء');
        $this->actingAs($agent, 'platform');

        $this->get(route('admin.support.index'))->assertOk()->assertDontSee('data-admin-view-only', false);
        $this->get(route('admin.stores.index'))->assertOk()->assertSee('data-admin-view-only', false);
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee(route('admin.support.index'), false)->assertDontSee(route('admin.plans.index'), false)
            ->assertDontSee(route('admin.team.index'), false)->assertDontSee('data-admin-revenue', false)
            ->assertDontSee('الإيراد الشهري المتكرر');
        $this->get(route('admin.plans.index'))->assertForbidden();
        $this->get(route('admin.team.index'))->assertForbidden();
        $this->get(route('admin.store-payments.index'))->assertForbidden();
        $this->post(route('admin.stores.store'), ['name' => 'x'])->assertForbidden();
    }

    public function test_adding_a_member_sends_an_invite_that_sets_the_password(): void
    {
        Mail::fake();
        $cs = PlatformDepartment::where('name', 'خدمة العملاء')->first();
        $role = PlatformRole::where('name', 'موظف خدمة العملاء')->first();
        $this->actingAs($this->owner, 'platform')->post(route('admin.team.admins.store'), [
            'name' => 'ريم', 'email' => 'Reem@Lfeen.test', 'job_title' => 'أخصائية خدمة عملاء', 'department_id' => $cs->id, 'role_id' => $role->id,
        ])->assertRedirect()->assertSessionHas('invite_url');

        $reem = PlatformAdmin::where('email', 'reem@lfeen.test')->firstOrFail();
        $this->assertTrue($reem->isInvited());
        $this->assertSame($role->id, $reem->role_id);
        Mail::assertSent(AccountNotice::class, fn ($m) => $m->hasTo('reem@lfeen.test'));
        $this->assertSame(['created', 'invited'], PlatformTeamChange::where('subject_id', $reem->id)->orderBy('id')->pluck('action')->all());

        $url = session('invite_url')[1];
        auth('platform')->logout();
        $this->get($url)->assertOk()->assertSee('خدمة العملاء');
        $this->post($url, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($url, ['password' => 'Strong#Pass123', 'password_confirmation' => 'Strong#Pass123'])->assertRedirect(route('admin.login'));
        $reem->refresh();
        $this->assertNotNull($reem->password_set_at);
        $this->assertNull($reem->invite_token);
        $this->get($url)->assertOk()->assertSee('الرابط غير صالح'); // لمرة واحدة
    }

    public function test_the_role_must_fit_the_department(): void
    {
        $sales = PlatformRole::where('name', 'مسؤول مبيعات')->first();
        $cs = PlatformDepartment::where('name', 'خدمة العملاء')->first();
        $this->actingAs($this->owner, 'platform')->post(route('admin.team.admins.store'), [
            'name' => 'سالم', 'email' => 'salem@lfeen.test', 'department_id' => $cs->id, 'role_id' => $sales->id,
        ])->assertSessionHasErrors('role_id');
    }

    public function test_a_team_manager_cannot_grant_more_than_they_have(): void
    {
        $lead = $this->member('مشرف خدمة العملاء', 'lead@lfeen.test');
        $lead->role->update(['permissions' => ['team' => 'manage'] + $lead->role->permissions]);
        $this->actingAs($lead->refresh(), 'platform');
        $mgmt = PlatformDepartment::where('name', 'الإدارة العامة')->first();
        $full = PlatformRole::where('full_access', true)->first();

        $this->post(route('admin.team.admins.store'), ['name' => 'س', 'email' => 's@lfeen.test', 'department_id' => $mgmt->id, 'role_id' => $full->id])->assertSessionHasErrors('role_id');
        $this->put(route('admin.team.admins.update', $this->owner->id), ['name' => 'x', 'email' => $this->owner->email, 'department_id' => $mgmt->id, 'role_id' => $full->id])->assertForbidden();
        $this->post(route('admin.team.roles.store'), ['name' => 'دور', 'full_access' => 1])->assertForbidden();
        // ويضيف موظف خدمة عملاء لأن صلاحياته ضمن صلاحياته
        $agent = PlatformRole::where('name', 'موظف خدمة العملاء')->first();
        $this->post(route('admin.team.admins.store'), ['name' => 'ع', 'email' => 'a@lfeen.test', 'department_id' => $agent->department_id, 'role_id' => $agent->id])->assertSessionHasNoErrors();
    }

    public function test_the_last_full_admin_and_self_are_protected(): void
    {
        $this->actingAs($this->owner, 'platform');
        $agent = PlatformRole::where('name', 'موظف خدمة العملاء')->first();
        $this->post(route('admin.team.admins.toggle', $this->owner->id))->assertSessionHas('error');
        $this->put(route('admin.team.admins.update', $this->owner->id), ['name' => 'x', 'email' => $this->owner->email, 'department_id' => $agent->department_id, 'role_id' => $agent->id])->assertSessionHasErrors('role_id');
        $this->assertTrue($this->owner->fresh()->hasFullAccess());

        $full = PlatformRole::where('full_access', true)->first();
        $this->put(route('admin.team.roles.update', $full->id), ['name' => $full->name, 'full_access' => 0, 'perms' => ['support' => 'view']]);
        $this->assertTrue($full->fresh()->full_access); // دور النظام يبقى كاملًا
        $this->delete(route('admin.team.roles.destroy', $full->id))->assertSessionHas('error');
    }

    public function test_a_disabled_admin_is_signed_out_and_their_tickets_are_released(): void
    {
        $agent = $this->member('موظف خدمة العملاء');
        $est = \App\Models\Establishment::query()->value('id');
        $c = Conversation::create(['establishment_id' => $est, 'channel' => 'support', 'subject' => 'مشكلة', 'status' => 'open', 'assigned_admin_id' => $agent->id]);

        $this->actingAs($this->owner, 'platform')->post(route('admin.team.admins.toggle', $agent->id))->assertSessionHas('status');
        $this->assertFalse($agent->fresh()->is_active);
        $this->assertNull($c->fresh()->assigned_admin_id);
        $this->assertSame('disabled', PlatformTeamChange::latest('id')->value('action'));

        $this->actingAs($agent->fresh(), 'platform')->get(route('admin.support.index'))->assertRedirect(route('admin.login'));
        $this->assertGuest('platform');
    }

    public function test_full_admin_manages_roles_and_departments(): void
    {
        $this->actingAs($this->owner, 'platform');
        $this->post(route('admin.team.departments.store'), ['name' => 'الامتثال', 'description' => 'الأنظمة والبيانات'])->assertSessionHasNoErrors();
        $dept = PlatformDepartment::where('name', 'الامتثال')->firstOrFail();
        $this->post(route('admin.team.roles.store'), ['name' => 'مسؤول الامتثال', 'department_id' => $dept->id, 'perms' => []])->assertSessionHasErrors('perms');
        $this->post(route('admin.team.roles.store'), ['name' => 'مسؤول الامتثال', 'department_id' => $dept->id, 'perms' => ['data_requests' => 'manage', 'stores' => 'view', 'nope' => 'manage']])->assertSessionHasNoErrors();
        $role = PlatformRole::where('name', 'مسؤول الامتثال')->firstOrFail();
        $this->assertEquals(['data_requests' => 'manage', 'stores' => 'view'], $role->permissions); // MySQL يرتب مفاتيح JSON

        foreach (array_keys(\App\Http\Controllers\Admin\TeamController::TABS) as $tab) {
            $this->get(route('admin.team.index', ['tab' => $tab]))->assertOk()->assertSee('الامتثال');
        }
        $this->delete(route('admin.team.departments.destroy', $dept->id))->assertSessionHas('status');
        $this->assertNull($role->fresh()->department_id);
    }

    public function test_tickets_are_assigned_to_whoever_replies_and_filtered_by_assignee(): void
    {
        $agent = $this->member('موظف خدمة العملاء');
        $est = \App\Models\Establishment::query()->value('id');
        $c = Conversation::create(['establishment_id' => $est, 'channel' => 'support', 'subject' => 'لا تعمل الطابعة', 'status' => 'open', 'last_sender' => 'merchant', 'last_message_at' => now()]);

        $this->actingAs($agent, 'platform')->post(route('admin.support.reply', $c), ['body' => 'نراجعها الآن'])->assertRedirect();
        $this->assertSame($agent->id, $c->fresh()->assigned_admin_id);
        $this->get(route('admin.support.index', ['tab' => 'open', 'assigned' => 'me']))->assertOk()->assertSee('لا تعمل الطابعة');
        $this->get(route('admin.support.index', ['tab' => 'open', 'assigned' => 'none']))->assertOk()->assertDontSee('لا تعمل الطابعة');

        // لا يُسند إلى من لا يدير التذاكر
        $accountant = $this->member('محاسب', 'acc@lfeen.test');
        $this->put(route('admin.support.update', $c), ['status' => 'open', 'priority' => 'normal', 'category' => array_key_first(Conversation::CATEGORIES), 'assigned_admin_id' => $accountant->id])->assertSessionHasErrors('assigned_admin_id');
    }

    public function test_notifications_go_to_the_concerned_department(): void
    {
        $accountant = $this->member('محاسب', 'acc@lfeen.test');
        $agent = $this->member('موظف خدمة العملاء');
        $to = AdminAccess::recipients('store_payments')->pluck('id');
        $this->assertTrue($to->contains($accountant->id));
        $this->assertTrue($to->contains($this->owner->id));
        $this->assertFalse($to->contains($agent->id));
    }
}
