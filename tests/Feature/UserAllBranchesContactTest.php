<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserInvitation;
use App\Services\BranchChannels;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** نافذة المستخدم: «كل الفروع» بلا اختيار فرع، والبريد أو الجوال يكفي أحدهما، وحقول المحل لمن يبيع منه (TAS-4274) */
class UserAllBranchesContactTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        Notification::fake();
    }

    private function add(array $data)
    {
        $role = Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'كاشير'])->first();

        return $this->actingAs($this->owner)->post(route('users.store'), $data + ['name' => 'ليان', 'role_id' => $role->id, 'is_active' => 1]);
    }

    public function test_all_branches_needs_no_branch_and_covers_every_branch(): void
    {
        $this->add(['email' => 'layan@store.test', 'all_branches' => 1])->assertSessionHasNoErrors();
        $user = User::where('email', 'layan@store.test')->firstOrFail();

        $this->assertTrue($user->all_branches);
        $this->assertCount(0, $user->branches);
        $all = Branch::where('establishment_id', $this->owner->establishment_id)->pluck('id')->sort()->values();
        $this->assertEquals($all, $user->branchIds()->sort()->values());
        $this->actingAs($this->owner)->get(route('users.index'))->assertOk()->assertSee('كل الفروع');
    }

    public function test_without_all_branches_a_branch_is_still_required(): void
    {
        $this->add(['email' => 'layan@store.test', 'all_branches' => 0])->assertSessionHasErrors('branches');

        $branch = Branch::where('establishment_id', $this->owner->establishment_id)->value('id');
        $this->add(['email' => 'layan@store.test', 'all_branches' => 0, 'branches' => [$branch]])->assertSessionHasNoErrors();
        $user = User::where('email', 'layan@store.test')->firstOrFail();
        $this->assertFalse($user->all_branches);
        $this->assertEquals([$branch], $user->branchIds()->all());
    }

    public function test_phone_only_user_is_added_without_invitation_and_signs_in_by_phone(): void
    {
        $this->add(['phone' => '0551234274', 'all_branches' => 1])->assertSessionHasNoErrors()->assertSessionMissing('invite_link');
        $user = User::where('phone', '0551234274')->firstOrFail();

        $this->assertNull($user->email);
        Notification::assertNotSentTo($user, UserInvitation::class);
        $this->assertTrue(\App\Services\LoginSecurity::find(User::class, '0551234274')?->is($user));
        $this->actingAs($this->owner)->get(route('users.index'))->assertOk()->assertSee('0551234274')
            ->assertDontSee(route('users.invite', $user), false)->assertDontSee('بانتظار التفعيل');
    }

    public function test_email_only_user_gets_the_invitation(): void
    {
        $this->add(['email' => 'layan@store.test', 'all_branches' => 1])->assertSessionHasNoErrors()->assertSessionHas('invite_link');
        $user = User::where('email', 'layan@store.test')->firstOrFail();
        $this->assertNull($user->phone);
        Notification::assertSentTo($user, UserInvitation::class);
    }

    public function test_neither_email_nor_phone_is_rejected(): void
    {
        $this->add(['all_branches' => 1])->assertSessionHasErrors(['email', 'phone']);
        $this->assertFalse(User::where('name', 'ليان')->exists());
    }

    public function test_phone_only_user_needs_an_unused_phone(): void
    {
        User::where('email', 'admin@lfeen.test')->update(['phone' => '0551234274']);
        $this->add(['phone' => '+966551234274', 'all_branches' => 1])->assertSessionHasErrors('phone');
        // ومع البريد يُقبل كما كان
        $this->add(['phone' => '0551234274', 'email' => 'layan@store.test', 'all_branches' => 1])->assertSessionHasNoErrors();
    }

    public function test_store_only_channel_hides_shop_fields_and_keeps_saved_values(): void
    {
        $est = $this->owner->establishment;
        $branch = Branch::where('establishment_id', $est->id)->first();
        $register = CashRegister::where('branch_id', $branch->id)->first();
        $this->add(['email' => 'layan@store.test', 'branches' => [$branch->id], 'cash_register_ids' => [$register->id], 'pos_pin' => '4274'])->assertSessionHasNoErrors();
        $user = User::where('email', 'layan@store.test')->firstOrFail();
        $this->actingAs($this->owner)->get(route('users.index'))->assertSee('name="pos_pin"', false)->assertSee('name="cash_register_ids[]"', false);

        Branch::where('establishment_id', $est->id)->update(['channels' => json_encode(['store'])]);
        BranchChannels::forget();
        $this->actingAs($this->owner)->get(route('users.index'))->assertOk()
            ->assertDontSee('name="pos_pin"', false)->assertDontSee('name="cash_register_ids[]"', false)->assertSee('name="custody_limit"', false);

        // الحفظ من النافذة بلا حقول المحل لا يمسح المحفوظ منها
        $this->actingAs($this->owner)->put(route('users.update', $user), ['name' => 'ليان', 'email' => 'layan@store.test', 'role_id' => $user->role_id, 'all_branches' => 1, 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertEquals([$register->id], $user->cash_register_ids);
        $this->assertNotNull($user->pos_pin);
        $this->assertTrue($user->all_branches);
    }
}
