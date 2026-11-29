<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserInvitation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** المستخدم الجديد لا تُكتب له كلمة مرور: تصله دعوة بالبريد يعيّن منها كلمة مروره */
class UserInvitationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        Notification::fake();
    }

    private function addUser(array $extra = [])
    {
        $role = Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'كاشير'])->first();

        return $this->actingAs($this->owner)->post(route('users.store'), [
            'name' => 'ليان', 'email' => 'layan@store.test', 'role_id' => $role->id,
            'branches' => [Branch::where('establishment_id', $this->owner->establishment_id)->value('id')], 'is_active' => 1,
        ] + $extra);
    }

    private function inviteUrl(User $user): string
    {
        $url = null;
        Notification::assertSentTo($user, UserInvitation::class, function ($n) use (&$url) {
            $url = $n->url;

            return true;
        });

        return $url;
    }

    public function test_new_user_gets_an_invitation_and_sets_own_password(): void
    {
        $this->addUser(['password' => 'Typed12345'])->assertSessionHasNoErrors()->assertSessionHas('invite_link');
        $user = User::where('email', 'layan@store.test')->firstOrFail();
        $this->assertTrue($user->isPendingInvite());
        $this->assertNotNull($user->invited_at);
        $this->assertFalse(\Hash::check('Typed12345', $user->password)); // ما يكتبه المدير يُتجاهل
        $this->actingAs($this->owner)->get(route('users.index'))->assertOk()->assertSee('بانتظار التفعيل')->assertSee('رابط تفعيل «ليان»')
            ->assertDontSee('name="password"', false);

        $url = $this->inviteUrl($user);
        $mail = (new UserInvitation($url, $this->owner->name, 'متجر'))->toMail($user);
        $this->assertStringContainsString('دعوة للانضمام', $mail->subject);

        auth()->logout();
        $token = basename(parse_url($url, PHP_URL_PATH));
        // TAS-2684: البريد من الرابط في حقل مخفي، بلا خانة ظاهرة
        $this->get($url)->assertOk()->assertSee('تفعيل حسابك')->assertSee('مرحبًا ليان')
            ->assertSee('<input type="hidden" name="email"', false)->assertDontSee('id="email"', false);
        $this->post(route('invite.accept'), ['token' => $token, 'email' => $user->email, 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post(route('invite.accept'), ['token' => $token, 'email' => $user->email, 'password' => 'Layan12345', 'password_confirmation' => 'Layan12345'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertFalse($user->isPendingInvite());
        $this->assertTrue(\Hash::check('Layan12345', $user->password));

        // الرابط لمرة واحدة
        auth()->logout();
        $this->get($url)->assertOk()->assertSee('رابط الدعوة غير صالح');
        $this->post(route('invite.accept'), ['token' => $token, 'email' => $user->email, 'password' => 'Other12345', 'password_confirmation' => 'Other12345'])->assertSessionHasErrors('email');
    }

    public function test_invitation_expires_after_seven_days_and_can_be_resent(): void
    {
        $this->addUser()->assertSessionHasNoErrors();
        $user = User::where('email', 'layan@store.test')->firstOrFail();
        $old = $this->inviteUrl($user);
        $this->travel(8)->days();
        auth()->logout();
        $this->get($old)->assertSee('رابط الدعوة غير صالح');

        $this->actingAs($this->owner)->post(route('users.invite', $user))->assertSessionHas('status', fn ($s) => str_contains($s, 'أُعيد إرسال الدعوة'));
        Notification::assertSentToTimes($user, UserInvitation::class, 2);
        $this->actingAs($this->owner)->get(route('users.index'))->assertSee('إعادة إرسال الدعوة');
    }

    public function test_only_user_managers_of_the_same_store_can_invite_and_inactive_users_cannot_accept(): void
    {
        $this->addUser()->assertSessionHasNoErrors();
        $user = User::where('email', 'layan@store.test')->firstOrFail();
        $url = $this->inviteUrl($user);

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->post(route('users.invite', $user))->assertForbidden();

        $user->update(['is_active' => false]);
        auth()->logout();
        $this->get($url)->assertSee('رابط الدعوة غير صالح');
        $token = basename(parse_url($url, PHP_URL_PATH));
        $this->post(route('invite.accept'), ['token' => $token, 'email' => $user->email, 'password' => 'Layan12345', 'password_confirmation' => 'Layan12345'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertTrue($user->fresh()->isPendingInvite());
    }

    public function test_active_user_gets_a_set_password_link_and_existing_users_are_not_pending(): void
    {
        $this->assertFalse($this->owner->isPendingInvite());
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($this->owner)->post(route('users.invite', $cashier))->assertSessionHas('status', fn ($s) => str_contains($s, 'رابط تعيين كلمة المرور'));
        $url = $this->inviteUrl($cashier);
        $this->assertStringContainsString('تعيين كلمة المرور', (new UserInvitation($url))->toMail($cashier)->subject);
    }

    public function test_hr_new_account_is_invited_without_password(): void
    {
        $role = Role::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
        $this->actingAs($this->owner)->post(route('hr.employees.store'), [
            'name' => 'سعد', 'gender' => 'male', 'nationality' => 'SA', 'branch_id' => Branch::where('establishment_id', $this->owner->establishment_id)->value('id'),
            'employment_type' => 'full_time', 'status' => 'active', 'hire_date' => '2026-11-01', 'id_type' => 'national_id',
            'basic_salary' => 4000, 'annual_leave_days' => 21, 'shift_start' => '09:00', 'shift_end' => '17:00',
            'user_id' => 'new', 'account_email' => 'saad@store.test', 'account_role_id' => $role->id,
        ])->assertSessionHasNoErrors();
        $user = User::where('email', 'saad@store.test')->firstOrFail();
        $this->assertTrue($user->isPendingInvite());
        Notification::assertSentTo($user, UserInvitation::class);
    }
}
