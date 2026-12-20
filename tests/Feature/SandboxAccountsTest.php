<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerAccount;
use App\Models\Establishment;
use App\Models\Marketer;
use App\Models\MessageLog;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PlatformAdmin;
use App\Models\PreviewLink;
use App\Models\User;
use App\Platform\DemoStores;
use App\Platform\Sandbox;
use App\Services\AccountSecurity;
use App\Services\Outbox;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3182: حساب التجربة لا يرسل شيئًا إلى شخص حقيقي ورموزه 111111، وروابط التجربة من لوحة المنصة وبوابة المسوّق */
class SandboxAccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
    }

    /** متجر منشأة التجربة ومتجر حقيقي لمنشأة أخرى */
    private function stores(): array
    {
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $demo = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'sand-shop', 'name' => 'متجر التجربة', 'is_active' => true, 'pickup' => true, 'require_login' => false]);
        $this->owner->establishment->forceFill(['is_demo' => true])->save();
        $realEst = Establishment::where('id', '!=', $this->owner->establishment_id)->where('is_demo', false)->firstOrFail();
        $realBranch = $realEst->branches()->orderBy('id')->firstOrFail();
        $real = OnlineStore::create(['establishment_id' => $realEst->id, 'branch_id' => $realBranch->id, 'location_id' => $realBranch->locations()->orderBy('id')->value('id'),
            'slug' => 'real-shop', 'name' => 'متجر حقيقي', 'is_active' => true, 'pickup' => true, 'require_login' => false]);

        return [$demo, $real];
    }

    public function test_messages_from_a_sandbox_business_never_leave_and_cost_nothing(): void
    {
        $est = $this->owner->establishment;
        $est->forceFill(['is_demo' => true])->save();
        $this->assertTrue(Outbox::send($est->id, '0551112233', 'رسالة', 'chat_reply'));
        $this->assertSame('sandbox', MessageLog::latest('id')->value('status'));
        $this->assertSame(0.0, (float) MessageLog::latest('id')->value('cost'));

        // إشعارات مستخدميه تبقى داخل النظام: البريد يُمنع وقاعدة البيانات تمر
        $n = new \App\Notifications\ResetPassword('t');
        $this->assertFalse(Event::until(new NotificationSending($this->owner, $n, 'mail')));
        $this->assertNull(Event::until(new NotificationSending($this->owner, $n, 'database')));
        $real = User::where('establishment_id', '!=', $est->id)->whereNotNull('establishment_id')->firstOrFail();
        $this->assertNull(Event::until(new NotificationSending($real, $n, 'mail')));
    }

    public function test_store_customers_of_a_sandbox_store_enter_with_111111_without_touching_any_real_account(): void
    {
        [$demo, $real] = $this->stores();
        $realAccount = CustomerAccount::create(['phone' => '0551112233', 'name' => 'عميل حقيقي']);

        $this->postJson(route('store.login.code', $demo->slug), ['phone' => '0551112233'])->assertOk()
            ->assertJson(['sandbox' => true, 'debug_code' => Sandbox::CODE, 'length' => 6, 'resend' => 0]);
        $this->assertSame(0, MessageLog::count(), 'لا رسالة');
        $this->postJson(route('store.login.verify', $demo->slug), ['phone' => '0551112233', 'code' => '1111'])->assertJsonValidationErrors('code');
        $this->postJson(route('store.login.verify', $demo->slug), ['phone' => '0551112233', 'code' => Sandbox::CODE])->assertOk()->assertJson(['need_name' => true]);
        $this->postJson(route('store.login.name', $demo->slug), ['name' => 'زائر التجربة', 'email' => 'v@example.com'])->assertOk()->assertJson(['ok' => true]);

        // سجل عميل في منشأة التجربة وحدها، بلا حساب منصة جديد، والحساب الحقيقي لم يتغير ولم يُربط
        $party = Party::where('establishment_id', $demo->establishment_id)->where('phone', '0551112233')->sole();
        $this->assertSame('زائر التجربة', $party->name);
        $this->assertSame(1, CustomerAccount::where('phone', '0551112233')->count());
        $this->assertSame('عميل حقيقي', $realAccount->fresh()->name);
        $this->assertDatabaseMissing('customer_account_links', ['customer_account_id' => $realAccount->id]);
        $this->assertSame($party->id, \App\Services\StoreCustomers::current($demo->establishment_id)?->id);
        // ولا يُعد دخولًا في المتجر الحقيقي، ولا يصلح رمز التجربة فيه
        $this->assertNull(\App\Services\StoreCustomers::current($real->establishment_id));
        $this->postJson(route('store.login.verify', $real->slug), ['phone' => '0551112233', 'code' => '1111'])->assertJsonValidationErrors('code');
        $this->postJson(route('store.login.code', $real->slug), ['phone' => '0559998877'])->assertOk()->assertJson(['length' => 4])->assertJsonMissing(['sandbox' => true]);
    }

    public function test_sandbox_users_get_111111_for_two_step_login_and_contact_changes_without_any_message(): void
    {
        config(['auth.two_factor.default' => true]);
        $this->owner->establishment->forceFill(['is_demo' => true])->save();
        Mail::fake();
        $before = MessageLog::count();

        $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123'])->assertRedirect(route('login.verify'));
        $this->assertSame($before, MessageLog::count());
        $this->get(route('login.verify'))->assertOk()->assertSee(__('حساب تجربة: لا تُرسل رسائل، والرمز:'))->assertSee('<b dir="ltr">111111</b>', false);
        $this->post(route('login.verify.submit'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->post(route('login.verify.submit'), ['code' => Sandbox::CODE])->assertRedirect();
        $this->assertAuthenticatedAs($this->owner);

        // BUG-4399: والتطبيق (API v1) كذلك — التحدي يحمل 111111 ويقبله
        auth()->logout();
        $tf = $this->postJson('/api/v1/auth/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123', 'device_name' => 'qa', 'device_id' => 'd-4399', 'platform' => 'android'])
            ->assertStatus(422)->assertJsonPath('code', 'TWO_FACTOR_REQUIRED')->assertJsonPath('two_factor.debug_code', Sandbox::CODE)->json('two_factor');
        $this->postJson('/api/v1/auth/two-factor', ['challenge' => $tf['challenge'], 'code' => Sandbox::CODE])->assertOk()->assertJsonStructure(['access_token']);
        $this->assertSame($before, MessageLog::count());

        $this->assertSame(Sandbox::CODE, AccountSecurity::requestChange($this->owner->fresh(), 'email', 'new-owner@example.com'));
        Mail::assertNothingSent();
        $this->assertSame($before, MessageLog::count());
    }

    public function test_demo_accounts_and_preview_links_are_sandbox_accounts_with_test_payments(): void
    {
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->post(route('admin.preview-links.store'), ['kind' => 'mobiles', 'attachments' => ['menu'], 'duration' => 'day'])->assertSessionHasNoErrors();
        $link = PreviewLink::latest('id')->firstOrFail();
        $this->assertTrue($link->establishment->is_demo);
        $this->assertFalse(OnlineStore::where('establishment_id', $link->establishment_id)->exists(), 'المنيو وحده لا يُنشئ متجرًا');
        $this->assertSame('test', \App\Platform\PaymentEnv::kind($link->establishment->fresh()));

        $this->actingAs($admin, 'platform')->post(route('admin.preview-links.store'), ['kind' => 'mobiles', 'attachments' => ['store'], 'duration' => 'day'])->assertSessionHasNoErrors();
        $store = OnlineStore::where('establishment_id', PreviewLink::latest('id')->value('establishment_id'))->sole();
        $this->assertEqualsCanonicalizing(DemoStores::STORE_ADDONS, array_values(array_intersect(DemoStores::STORE_ADDONS, (array) $store->addons)));

        $this->get(route('admin.preview-links.index'))->assertOk()->assertSee('data-preview-creator', false)->assertSee($admin->name);
    }

    public function test_an_approved_marketer_creates_trial_links_within_limits_and_signups_from_them_are_credited(): void
    {
        $m = Marketer::create(['name' => 'منى المسوقة', 'phone' => '0555777000', 'code' => 'MONA1', 'status' => 'approved', 'is_active' => true]);
        $pending = Marketer::create(['name' => 'سعد', 'phone' => '0555777001', 'code' => 'SAAD1', 'status' => 'pending', 'is_active' => true]);
        $form = ['kind' => 'mobiles', 'attachments' => ['store'], 'duration' => 'week', 'note' => 'محل الجوالات'];

        $this->withSession(['marketer_id' => $pending->id])->post(route('marketer.previews.store'), $form)->assertForbidden();
        $this->withSession(['marketer_id' => $m->id])->post(route('marketer.previews.store'), ['duration' => 'month'] + $form)->assertSessionHasErrors('duration');
        $this->withSession(['marketer_id' => $m->id])->post(route('marketer.previews.store'), $form)->assertRedirect(route('marketer.home').'#previews')->assertSessionHasNoErrors();

        $link = PreviewLink::latest('id')->firstOrFail();
        $this->assertSame($m->id, (int) $link->marketer_id);
        $this->assertNull($link->created_by);
        $this->assertTrue($link->establishment->is_demo);
        $this->assertTrue($link->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));

        $html = $this->withSession(['marketer_id' => $m->id])->get(route('marketer.home'))->assertOk()
            ->assertSee('data-marketer-preview="'.$link->id.'"', false)->assertSee('محل الجوالات')->assertSee(rawurlencode($link->url()), false)->getContent();
        $this->assertStringContainsString('id="dlg-mk-preview"', $html);

        // داخل التجربة: شريط حساب التجربة وزر الاشتراك برابط المسوّق وفئة النشاط
        $this->get($link->url())->assertRedirect();
        $this->get(route('dashboard'))->assertOk()->assertSee('data-demo-bar', false)->assertSee('111111')
            ->assertSee(route('marketer.ref', ['code' => 'MONA1', 'type' => 'retail']), false);
        $this->get(route('marketer.ref', ['code' => 'MONA1', 'type' => 'retail']))->assertRedirect(route('signup', ['type' => 'retail']))->assertCookie(\App\Platform\Marketing::COOKIE);

        // الحد: MARKETER_ACTIVE رابطًا صالحًا معًا
        PreviewLink::whereKey($link->id)->update(['created_at' => now()]);
        foreach (range(2, PreviewLink::MARKETER_ACTIVE) as $i) {
            PreviewLink::create(['kind' => 'mobiles', 'profile' => 'mobiles', 'attachments' => ['store'], 'secret' => str_repeat((string) ($i % 10), 40), 'user_id' => $link->user_id,
                'establishment_id' => $link->establishment_id, 'expires_at' => now()->addDay(), 'marketer_id' => $m->id]);
        }
        $this->withSession(['marketer_id' => $m->id])->post(route('marketer.previews.store'), $form)->assertSessionHasErrors('kind');

        // يوقف رابطه فقط
        $other = Marketer::create(['name' => 'آخر', 'phone' => '0555777002', 'code' => 'OTHR1', 'status' => 'approved', 'is_active' => true]);
        $this->withSession(['marketer_id' => $other->id])->post(route('marketer.previews.stop', $link))->assertNotFound();
        $this->withSession(['marketer_id' => $m->id])->post(route('marketer.previews.stop', $link))->assertRedirect();
        $this->assertSame('disabled', $link->fresh()->state());

        // لوحة المنصة تعرض منشئه
        $this->actingAs(PlatformAdmin::query()->firstOrFail(), 'platform')->get(route('admin.preview-links.index'))->assertOk()->assertSee('منى المسوقة');
    }
}
