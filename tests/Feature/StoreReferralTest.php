<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\StoreReferral;
use App\Models\User;
use App\Platform\MadeWithLfeen;
use App\Platform\StoreReferrals;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** إحالة التاجر (TAS-3951): الرابط ورمزه، والتسجيل منه، والاحتساب عند أول دفعة، وضمان الاسترداد، والشهر المجاني، والصرف النقدي */
class StoreReferralTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $referred;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        Cache::flush();
        Notification::fake();
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->referred = User::where('email', 'trial@lfeen.test')->firstOrFail()->establishment;
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
    }

    private function referredByOwner(): StoreReferral
    {
        $this->referred->forceFill(['referred_by_establishment_id' => $this->owner->establishment_id])->save();

        return StoreReferrals::signed($this->referred);
    }

    private function pay(Establishment $est, string $method = 'transfer', float $amount = 1000): void
    {
        $this->actingAs($this->admin(), 'platform')->post(route('admin.stores.payment', $est), [
            'plan_id' => Plan::current()->id, 'cycle' => 'yearly', 'periods' => 1, 'amount' => $amount, 'method' => $method, 'reference' => 'T-'.uniqid(),
        ])->assertSessionHasNoErrors();
    }

    public function test_the_owner_gets_a_link_with_qr_and_the_link_leads_to_signup_with_the_referrer_brand_only(): void
    {
        $page = $this->actingAs($this->owner)->get(route('referrals.show'))->assertOk()
            ->assertSee('data-referral-link', false)->assertSee('data-referral-qr', false)->assertSee('<svg', false)->assertSee('wa.me/?text=', false);
        $est = $this->owner->establishment->fresh();
        $this->assertMatchesRegularExpression('/^[a-z2-9]{7}$/', $est->referral_code);
        $page->assertSee('/join/'.$est->referral_code);
        $this->assertSame($est->referral_code, StoreReferrals::code($est), 'الرمز ثابت');

        auth()->logout();
        $this->get('/join/zzzzzzz')->assertRedirect(route('signup'))->assertCookieMissing(MadeWithLfeen::COOKIE);
        $this->get('/join/'.strtoupper($est->referral_code).'?lang=en')->assertRedirect(route('signup', ['lang' => 'en']))->assertCookie(MadeWithLfeen::COOKIE, (string) $est->id);

        // صفحة التسجيل تذكر العلامة التجارية فقط، ولا شيء إن لم تكن له علامة
        $est->forceFill(['brand_name' => null, 'brand_name_en' => null])->save();
        $this->withCredentials()->withCookie(MadeWithLfeen::COOKIE, (string) $est->id)->get(route('signup'))->assertOk()->assertDontSee('data-referrer', false)->assertDontSee($est->name);
        $est->forceFill(['brand_name' => 'قهوة الحي'])->save();
        $this->withCredentials()->withCookie(MadeWithLfeen::COOKIE, (string) $est->id)->get(route('signup'))->assertOk()
            ->assertSee('data-referrer', false)->assertSee('قهوة الحي');
    }

    public function test_signing_up_through_the_link_appears_in_the_referrer_history(): void
    {
        $est = $this->owner->establishment;
        $this->withCredentials()->withCookie(MadeWithLfeen::COOKIE, (string) $est->id)->signupStore([
            'store_name' => 'متجر من الإحالة', 'owner_name' => 'ريم', 'email' => 'ref@store.test', 'phone' => '0501112399',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'yearly', 'terms' => '1', 'business_mode' => 'retail',
        ])->assertSessionHasNoErrors();
        $new = User::where('email', 'ref@store.test')->firstOrFail()->establishment;
        $ref = StoreReferral::where('referred_id', $new->id)->firstOrFail();
        $this->assertSame([$est->id, 'signed'], [$ref->referrer_id, $ref->state()]);

        auth()->logout();
        $this->actingAs($this->owner)->get(route('referrals.show'))->assertOk()->assertSee(__('سجّل ولم يدفع'));
    }

    public function test_first_payment_is_held_through_the_guarantee_then_a_free_month_is_added(): void
    {
        $ref = $this->referredByOwner();
        $this->pay($this->referred);
        $ref->refresh();
        $this->assertSame(['pending', 'month', 1], [$ref->state(), $ref->reward, $ref->months]);
        $this->assertTrue($ref->available_at->between(now()->addDays(29), now()->addDays(31)));

        // دفعة ثانية لا تحتسب إحالة أخرى، ولا يُضاف شيء قبل انتهاء الضمان
        $this->pay($this->referred);
        $this->assertSame(1, StoreReferral::count());
        $this->assertSame(0, StoreReferrals::grantDue());

        $sub = $this->owner->establishment->subscription;
        $sub->update(['status' => 'active', 'ends_at' => now()->addDays(10)]);
        $before = $sub->fresh()->ends_at;
        $ref->update(['available_at' => now()->subMinute()]);
        $this->assertSame('due', $ref->fresh()->state());
        $this->artisan('referrals:grant')->assertSuccessful();
        $ref->refresh();
        $this->assertSame('granted', $ref->state());
        $this->assertSame($before->copy()->addMonthNoOverflow()->toDateTimeString(), $sub->fresh()->ends_at->toDateTimeString());
        $this->assertSame($sub->fresh()->ends_at->toDateTimeString(), $ref->granted_until->toDateTimeString());
        $this->assertSame(0, StoreReferrals::grantDue(), 'لا يُضاف مرتين');

        $this->actingAs($this->owner)->get(route('referrals.show'))->assertOk()->assertSee(__('أُضيف الشهر'))->assertSee(__('شهر واحد'));
    }

    public function test_cash_reward_waits_for_the_guarantee_and_is_paid_by_the_admin(): void
    {
        $this->actingAs($this->owner)->put(route('referrals.reward'), ['reward' => 'bogus'])->assertSessionHasErrors('reward');
        $this->put(route('referrals.reward'), ['reward' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('cash', $this->owner->establishment->fresh()->referral_reward);
        $this->get(route('referrals.show'))->assertSee('data-referral-bank', false);

        $ref = $this->referredByOwner();
        $this->pay($this->referred);
        $ref->refresh();
        $this->assertSame(['pending', 'cash', '50.00'], [$ref->state(), $ref->reward, $ref->amount]);

        $admin = $this->actingAs($this->admin(), 'platform');
        $admin->post(route('admin.referrals.pay', $ref), ['reference' => 'TRX-1'])->assertSessionHas('error');
        $this->assertSame('pending', $ref->fresh()->status);

        $ref->update(['available_at' => now()->subMinute()]);
        $admin->get(route('admin.referrals.index'))->assertOk()->assertSee('data-referral-pay', false)->assertSee($this->referred->name);
        $admin->post(route('admin.referrals.pay', $ref), ['reference' => ''])->assertSessionHasErrors('reference');
        $admin->post(route('admin.referrals.pay', $ref), ['reference' => 'TRX-1'])->assertSessionHas('status');
        $this->assertSame(['paid', 'TRX-1'], [$ref->fresh()->state(), $ref->fresh()->paid_reference]);
        $admin->post(route('admin.referrals.pay', $ref), ['reference' => 'TRX-2'])->assertSessionHas('error');
        $admin->get(route('admin.referrals.index', ['state' => 'paid']))->assertOk()->assertSee('TRX-1');

        $this->actingAs($this->owner)->get(route('referrals.show'))->assertOk()->assertSee(__('صُرف المبلغ'));
    }

    public function test_a_refund_in_the_guarantee_cancels_the_reward_and_free_payments_do_not_count(): void
    {
        $ref = $this->referredByOwner();
        $this->pay($this->referred, 'free', 0);
        $this->assertSame('signed', $ref->fresh()->state());

        $this->pay($this->referred);
        $this->referred->subscription->fresh()->update(['cancel_requested_at' => now(), 'cancel_refund' => true, 'cancel_reason' => 'x']);
        $this->actingAs($this->admin(), 'platform')->post(route('admin.stores.refund', $this->referred), ['amount' => 1000, 'reference' => 'R-1'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $ref->fresh()->state());
        $ref->update(['available_at' => now()->subMinute()]);
        $this->assertSame(0, StoreReferrals::grantDue());
    }

    public function test_only_the_owner_sees_the_page_and_it_is_in_the_menu(): void
    {
        $routes = fn (User $u) => collect(\App\Support\Navigation::groups($u, true))->flatten(1)->pluck(0)->filter()->all();
        $this->assertContains('referrals.show', $routes($this->owner));
        $staff = User::where('establishment_id', $this->owner->establishment_id)->where('id', '!=', $this->owner->id)->get()->first(fn ($u) => ! $u->isOwner());
        if ($staff) {
            $this->assertNotContains('referrals.show', $routes($staff));
            $this->actingAs($staff)->get(route('referrals.show'))->assertForbidden();
        }
        $this->actingAs($this->admin(), 'platform')->get(route('admin.referrals.index', ['state' => 'signed']))->assertOk()->assertSee(__('إحالات التجار'));
    }
}
