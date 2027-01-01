<?php

namespace Tests\Feature;

use App\Mail\AccountNotice;
use App\Models\AccountChange;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\AccountSecurity;
use Database\Seeders\DatabaseSeeder;
use App\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** تغيير بيانات الدخول من «حسابي» ومن لوحة المنصة (TAS-3051) */
class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::query()->where('role', 'owner')->whereNotNull('establishment_id')->firstOrFail();
        $this->owner->forceFill(['password' => 'Old@12345', 'phone' => '0500000001'])->save();
        Mail::fake();
    }

    private function codeFor(string $field): string
    {
        return (string) session('account_debug_code.'.$field);
    }

    public function test_account_page_shows_login_data_sessions_and_menu_link(): void
    {
        $this->actingAs($this->owner)->get(route('me.account'))->assertOk()
            ->assertSee('data-account-login', false)->assertSee($this->owner->email)
            ->assertSee('data-account-sessions', false)->assertSee('data-account-log', false);
        $this->actingAs($this->owner)->get(route('preferences'))->assertSee('data-account-link', false);
    }

    public function test_email_change_needs_password_then_code_to_new_email_and_notifies_old(): void
    {
        $old = $this->owner->email;
        $this->actingAs($this->owner)->post(route('me.account.request', 'email'), ['value' => 'new@owner.test', 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($this->owner)->post(route('me.account.request', 'email'), ['value' => 'New@Owner.test', 'current_password' => 'Old@12345'])
            ->assertRedirect(route('me.account'));
        Mail::assertSent(AccountNotice::class, fn ($m) => $m->hasTo('new@owner.test') && $m->code !== null);
        $this->assertSame($old, $this->owner->fresh()->email); // لا يتغير قبل الرمز
        $this->actingAs($this->owner)->get(route('me.account'))->assertSee('data-pending="email"', false);

        // خارج الجهاز الحالي: جلسة أخرى وتوكن تطبيق تُحذفان بعد التأكيد
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $this->owner->id, 'payload' => '', 'last_activity' => time()]);
        $this->owner->createToken('staff-app');

        $this->actingAs($this->owner)->post(route('me.account.confirm', 'email'), ['code' => $this->codeFor('email')])
            ->assertRedirect(route('me.account'))->assertSessionHas('status');
        $u = $this->owner->fresh();
        $this->assertSame('new@owner.test', $u->email);
        $this->assertNotNull($u->email_verified_at);
        $this->assertFalse(DB::table('sessions')->where('id', 'other-device')->exists());
        $this->assertSame(0, $u->tokens()->count());
        Mail::assertSent(AccountNotice::class, fn ($m) => $m->hasTo($old) && $m->code === null);
        $this->assertDatabaseHas('account_changes', ['user_id' => $u->id, 'change_type' => 'email', 'actor' => 'self', 'old_value' => $old, 'new_value' => 'new@owner.test']);
    }

    public function test_email_or_phone_used_by_another_account_is_rejected(): void
    {
        $other = User::query()->whereKeyNot($this->owner->id)->firstOrFail();
        $other->forceFill(['phone' => '+966500000777'])->save();

        $this->actingAs($this->owner)->post(route('me.account.request', 'email'), ['value' => strtoupper($other->email), 'current_password' => 'Old@12345'])
            ->assertSessionHasErrors(['value' => __('هذا البريد مستخدم في حساب آخر.')]);
        $this->actingAs($this->owner)->post(route('me.account.request', 'phone'), ['value' => '0500000777', 'current_password' => 'Old@12345'])
            ->assertSessionHasErrors(['value' => __('هذا الجوال مستخدم في حساب آخر.')]);
        $this->actingAs($this->owner)->post(route('me.account.request', 'phone'), ['value' => '12345', 'current_password' => 'Old@12345'])
            ->assertSessionHasErrors('value');
    }

    public function test_phone_change_by_sms_code_with_attempt_limit(): void
    {
        $this->actingAs($this->owner)->post(route('me.account.request', 'phone'), ['value' => '+966 58 135 7924', 'current_password' => 'Old@12345'])
            ->assertRedirect(route('me.account'));
        $row = DB::table('contact_change_codes')->where('user_id', $this->owner->id)->where('field', 'phone')->first();
        $this->assertSame('0581357924', $row->value);

        // إعادة الإرسال قبل دقيقة مرفوضة
        $this->actingAs($this->owner)->post(route('me.account.resend', 'phone'))->assertSessionHasErrors('code');

        for ($i = 0; $i < AccountSecurity::MAX_ATTEMPTS; $i++) {
            $this->actingAs($this->owner)->post(route('me.account.confirm', 'phone'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        // بعد استنفاد المحاولات لا يقبل حتى الرمز الصحيح
        $hash = hash_hmac('sha256', '123456', (string) config('app.key'));
        DB::table('contact_change_codes')->where('id', $row->id)->update(['code_hash' => $hash]);
        $this->actingAs($this->owner)->post(route('me.account.confirm', 'phone'), ['code' => '123456'])
            ->assertSessionHasErrors(['code' => __('انتهت صلاحية الرمز — اطلب رمزًا جديدًا.')]);
        $this->assertSame('0500000001', $this->owner->fresh()->phone);

        // طلب جديد بعد دقيقة ثم الرمز الصحيح
        $this->travel(2)->minutes();
        $this->actingAs($this->owner)->post(route('me.account.resend', 'phone'))->assertSessionHasNoErrors();
        DB::table('contact_change_codes')->where('id', $row->id)->update(['code_hash' => $hash]);
        $this->actingAs($this->owner)->post(route('me.account.confirm', 'phone'), ['code' => '١٢٣٤٥٦'])->assertSessionHasNoErrors();
        $u = $this->owner->fresh();
        $this->assertSame('0581357924', $u->phone);
        $this->assertNotNull($u->phone_verified_at);
        $this->assertDatabaseHas('account_changes', ['user_id' => $u->id, 'change_type' => 'phone', 'new_value' => '0581357924']);
    }

    public function test_password_change_requires_current_and_logs_out_other_devices(): void
    {
        $this->actingAs($this->owner)->post(route('me.account.password'), ['current_password' => 'nope', 'password' => 'New@12345', 'password_confirmation' => 'New@12345'])
            ->assertSessionHasErrors('current_password');
        $this->actingAs($this->owner)->post(route('me.account.password'), ['current_password' => 'Old@12345', 'password' => 'Old@12345', 'password_confirmation' => 'Old@12345'])
            ->assertSessionHasErrors('password');

        DB::table('sessions')->insert(['id' => 'tablet', 'user_id' => $this->owner->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($this->owner)->post(route('me.account.password'), ['current_password' => 'Old@12345', 'password' => 'New@12345', 'password_confirmation' => 'New@12345'])
            ->assertRedirect(route('me.account'))->assertSessionHasNoErrors();
        $u = $this->owner->fresh();
        $this->assertTrue(Hash::check('New@12345', $u->password));
        $this->assertFalse(DB::table('sessions')->where('id', 'tablet')->exists());
        Mail::assertSent(AccountNotice::class, fn ($m) => $m->hasTo($u->email));
        $this->assertDatabaseHas('account_changes', ['user_id' => $u->id, 'change_type' => 'password', 'actor' => 'self']);
    }

    public function test_account_page_is_card_based_with_security_and_preferences(): void
    {
        $this->actingAs($this->owner)->get(route('me.account'))->assertOk()
            ->assertSee('data-account-profile', false)->assertSee('data-account-security', false)->assertSee('data-account-2fa', false)
            ->assertSee('data-account-logout-all', false)->assertSee('data-account-prefs', false)->assertSee('data-theme-switch', false)
            ->assertSee('data-account-lang', false)->assertSee('id="dlg-password"', false)->assertSee(__('تسجيل الخروج من جميع الأجهزة'));
    }

    public function test_remove_one_browser_device_keeps_the_others_and_this_one(): void
    {
        $ua = 'Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 Chrome/120.0 Safari/537.36';
        DB::table('sessions')->insert([
            ['id' => 'laptop-x', 'user_id' => $this->owner->id, 'payload' => '', 'user_agent' => $ua, 'last_activity' => time()],
            ['id' => 'tablet-y', 'user_id' => $this->owner->id, 'payload' => '', 'user_agent' => null, 'last_activity' => time()],
        ]);
        $key = AccountSecurity::sessionKey('laptop-x');
        $this->assertStringNotContainsString('laptop-x', $key);
        $token = $this->owner->remember_token;

        $this->actingAs($this->owner)->get(route('me.account'))->assertSee(route('me.account.end-session', $key), false)->assertDontSee('laptop-x');
        $this->actingAs($this->owner)->post(route('me.account.end-session', $key))->assertRedirect(route('me.account'))->assertSessionHas('status');

        $this->assertFalse(DB::table('sessions')->where('id', 'laptop-x')->exists());
        $this->assertTrue(DB::table('sessions')->where('id', 'tablet-y')->exists());
        $this->assertNotSame($token, $this->owner->fresh()->remember_token); // «تذكرني» لا يعيده
        $this->assertDatabaseHas('account_changes', ['user_id' => $this->owner->id, 'change_type' => 'session', 'new_value' => 'Windows · Chrome']);

        // مكرر أو مجهول: رسالة لا خطأ، ومفتاح بصيغة خاطئة 404
        $this->actingAs($this->owner)->post(route('me.account.end-session', $key))->assertSessionHas('error');
        $this->actingAs($this->owner)->post('/me/account/sessions/not-a-key/end')->assertNotFound();
    }

    public function test_cannot_remove_another_users_device(): void
    {
        $other = User::query()->where('id', '!=', $this->owner->id)->firstOrFail();
        DB::table('sessions')->insert(['id' => 'their-phone', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($this->owner)->post(route('me.account.end-session', AccountSecurity::sessionKey('their-phone')))->assertSessionHas('error');
        $this->assertTrue(DB::table('sessions')->where('id', 'their-phone')->exists());
    }

    public function test_logout_other_devices_button(): void
    {
        DB::table('sessions')->insert(['id' => 'phone-browser', 'user_id' => $this->owner->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($this->owner)->post(route('me.account.logout-others'), ['current_password' => 'Old@12345'])->assertSessionHasNoErrors();
        $this->assertFalse(DB::table('sessions')->where('id', 'phone-browser')->exists());
        $this->assertDatabaseHas('account_changes', ['user_id' => $this->owner->id, 'change_type' => 'sessions']);
    }

    public function test_admin_edits_owner_with_reason_logs_and_notifies(): void
    {
        $admin = PlatformAdmin::query()->firstOrFail();
        $store = $this->owner->establishment;
        $old = $this->owner->email;
        $this->owner->forceFill(['email_verified_at' => now(), 'phone_verified_at' => now()])->save();

        $this->actingAs($admin, 'platform')->put(route('admin.stores.owner', $store), ['name' => 'مالك جديد', 'email' => $old, 'phone' => '0500000001'])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin, 'platform')->put(route('admin.stores.owner', $store), [
            'name' => 'مالك جديد', 'email' => 'moved@owner.test', 'phone' => '+966500000002', 'reason' => 'طلب المالك من الدعم',
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $u = $this->owner->fresh();
        $this->assertSame(['مالك جديد', 'moved@owner.test', '0500000002'], [$u->name, $u->email, $u->phone]);
        $this->assertNull($u->email_verified_at);
        $this->assertNull($u->phone_verified_at);
        $this->assertSame(3, AccountChange::query()->where('user_id', $u->id)->where('actor', 'platform')->where('reason', 'طلب المالك من الدعم')->count());
        Mail::assertSent(AccountNotice::class, fn ($m) => $m->hasTo($old));
        Mail::assertSent(AccountNotice::class, fn ($m) => $m->hasTo('moved@owner.test') && $m->url !== null);

        // البريد المكرر مرفوض
        $other = User::query()->whereKeyNot($u->id)->firstOrFail();
        $this->actingAs($admin, 'platform')->put(route('admin.stores.owner', $store), ['name' => 'x', 'email' => $other->email, 'phone' => '', 'reason' => 'تجربة'])
            ->assertSessionHasErrors('email');

        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $store))->assertOk()
            ->assertSee('data-owner-actions', false)->assertSee('طلب المالك من الدعم')->assertSee('data-owner-email="unverified"', false);
    }

    public function test_admin_sends_password_link_and_verification_never_sets_password(): void
    {
        Notification::fake();
        $admin = PlatformAdmin::query()->firstOrFail();
        $store = $this->owner->establishment;
        $hash = $this->owner->password;

        $this->actingAs($admin, 'platform')->post(route('admin.stores.owner.password-link', $store), ['reason' => 'نسي كلمة المرور'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->owner, ResetPassword::class);
        $this->assertSame($hash, $this->owner->fresh()->password);
        $this->assertDatabaseHas('account_changes', ['user_id' => $this->owner->id, 'change_type' => 'password_link', 'reason' => 'نسي كلمة المرور']);

        $this->owner->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($admin, 'platform')->post(route('admin.stores.owner.verification', $store), ['reason' => 'لم تصله الرسالة'])->assertSessionHasNoErrors();
        $url = null;
        Mail::assertSent(AccountNotice::class, function ($m) use (&$url) {
            $url = $m->url;

            return $m->hasTo($this->owner->email) && $m->url !== null;
        });
        $this->get($url)->assertRedirect(route('login'));
        $this->assertNotNull($this->owner->fresh()->email_verified_at);

        // رابط بتوقيع مزوّر، أو لبريد تغيّر، مرفوض
        $this->get(route('account.verify-email', ['user' => $this->owner, 'hash' => sha1('x')]))->assertForbidden();
        $stale = URL::temporarySignedRoute('account.verify-email', now()->addDay(), ['user' => $this->owner, 'hash' => sha1('old@mail.test')]);
        $this->get($stale)->assertRedirect(route('login'))->assertSessionHas('error');
    }
}
