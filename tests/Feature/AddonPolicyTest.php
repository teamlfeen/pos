<?php

namespace Tests\Feature;

use App\Models\AddonEvent;
use App\Models\AddonPolicyChange;
use App\Models\AddonPrice;
use App\Models\AddonSubscription;
use App\Models\OnlineStore;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Platform\StoreProvisioner;
use App\Support\AddonFit;
use App\Support\AddonPolicy;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Once;
use Tests\TestCase;

/**
 * سياسة الإضافات من المنصة (TAS-3074): متاحة للجميع، أو للمنشآت الحالية فقط، أو موقوفة (مع إبقاء المشتركين أو لا)،
 * والتجربة والشارة والملاحظة، وسجل التغييرات، وأثرها في صفحة الإضافات والقائمة والتفعيل والاشتراك والتجديد والتسجيل الجديد.
 */
class AddonPolicyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        Http::fake();
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::query()->firstOrFail();
    }

    private function policy(string $key, array $data)
    {
        $res = $this->actingAs($this->admin(), 'platform')->put(route('admin.addons.policy', $key), $data + ['keep_subscribers' => 1, 'allow_trial' => 1]);
        Once::flush();

        return $res;
    }

    public function test_the_platform_saves_each_setting_and_logs_who_changed_what(): void
    {
        $this->policy('warranty', ['availability' => 'existing', 'available_before' => '2026-12-01 10:00', 'badge' => 'beta', 'notice' => 'ستنتقل إلى الباقة المتقدمة', 'notice_en' => 'Moving to the advanced plan'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $p = AddonPolicy::of('warranty');
        $this->assertSame('existing', $p['state']);
        $this->assertSame('2026-12-01 10:00', $p['before']->timezone(config('app.display_timezone'))->format('Y-m-d H:i'));
        $this->assertSame('beta', $p['badge']);

        $log = AddonPolicyChange::where('addon_key', 'warranty')->sole();
        $this->assertSame($this->admin()->id, $log->platform_admin_id);
        $this->assertSame(['all', 'existing'], $log->changes['availability']);
        $this->assertSame([null, 'beta'], $log->changes['badge']);

        // الحفظ بلا تغيير لا يُسجَّل، وللمنشآت الحالية يحتاج تاريخًا
        $this->policy('warranty', ['availability' => 'existing', 'available_before' => '2026-12-01 10:00', 'badge' => 'beta', 'notice' => 'ستنتقل إلى الباقة المتقدمة', 'notice_en' => 'Moving to the advanced plan'])->assertSessionHas('status');
        $this->assertSame(1, AddonPolicyChange::count());
        $this->policy('hr', ['availability' => 'existing', 'available_before' => ''])->assertSessionHasErrors('available_before');
        $this->policy('hr', ['availability' => 'paused'])->assertSessionHasErrors('availability');

        // السجل في لوحة المنصة، والأسعار القائمة لا تتأثر
        $this->actingAs($this->admin(), 'platform')->get(route('admin.addons.index', ['tab' => 'log']))->assertOk()
            ->assertSee('data-policy-log', false)->assertSee('للمنشآت الحالية فقط')->assertSee('تجريبية');
        $this->actingAs($this->admin(), 'platform')->get(route('admin.addons.index'))->assertOk()->assertSee('data-policy="warranty" data-state="existing"', false);
        $this->assertSame('free', AddonPrice::where('addon_key', 'warranty')->value('model'));
    }

    public function test_an_addon_stopped_by_the_platform_stops_for_everyone_and_cannot_be_enabled(): void
    {
        $est = $this->owner->establishment;
        $est->update(['addons' => ['promotions', 'loyalty']]);
        $this->assertTrue(Addons::on($est->fresh(), 'loyalty'));

        $this->policy('loyalty', ['availability' => 'off', 'keep_subscribers' => 0]);
        $est = $est->fresh();
        $this->assertFalse(Addons::on($est, 'loyalty'));
        $this->assertFalse(Addons::routeOn($est, 'loyalty.index'));

        $this->actingAs($this->owner->fresh());
        $html = $this->get(route('addons.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-addon-key="loyalty"[\s\S]*?data-addon-suspended/', $html); // المفعّلة تظهر موقوفة ليُزيلها
        $this->put(route('addons.update', 'loyalty'), ['on' => 0])->assertSessionHas('status');
        $this->put(route('addons.update', 'loyalty'), ['on' => 1])->assertSessionHas('error', '«برنامج الولاء» غير متاحة لمنشأتك الآن.');
        $this->assertNotContains('loyalty', $est->fresh()->addons);
        $this->assertStringNotContainsString('data-addon-key="loyalty"', $this->get(route('addons.index'))->getContent());

        // وتعود بإتاحتها
        $this->policy('loyalty', ['availability' => 'all']);
        $this->actingAs($this->owner->fresh())->put(route('addons.update', 'loyalty'), ['on' => 1])->assertSessionHas('status');
        $this->assertTrue(Addons::on($est->fresh(), 'loyalty'));
    }

    public function test_existing_only_keeps_current_establishments_and_hides_it_from_new_ones(): void
    {
        $est = $this->owner->establishment;
        $est->update(['addons' => ['promotions', 'gift_cards']]);
        $this->policy('gift_cards', ['availability' => 'existing', 'available_before' => now()->addMinute()->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]);
        $this->assertTrue(Addons::on($est->fresh(), 'gift_cards'));
        $this->assertTrue(AddonPolicy::offered($est->fresh(), 'gift_cards'));

        // منشأة جديدة بعد القرار: لا تبدأ بها، ولا تراها، ولا تفعّلها
        $this->travel(5)->minutes();
        $new = app(StoreProvisioner::class)->create(['store_name' => 'متجر جديد', 'owner_name' => 'م', 'email' => 'new@x.test', 'password' => 'Secret123'], Plan::firstOrFail());
        $nest = $new->establishment;
        $this->assertFalse(AddonPolicy::offered($nest, 'gift_cards'));
        $this->assertNotContains('gift_cards', AddonFit::split($nest)['fit']);
        $this->actingAs($new)->put(route('addons.update', 'gift_cards'), ['on' => 1])->assertSessionHas('error');
        $this->assertFalse(Addons::on($nest->fresh(), 'gift_cards'));
        $this->assertStringNotContainsString('data-addon-key="gift_cards"', $this->actingAs($new)->get(route('addons.index'))->getContent());

        // المنشأة القديمة بلا قائمة (null = الكل) تبقى عليها
        $est->update(['addons' => null]);
        $this->assertTrue(Addons::on($est->fresh(), 'gift_cards'));
    }

    public function test_signup_starters_skip_addons_the_platform_limited_or_stopped(): void
    {
        $this->policy('promotions', ['availability' => 'existing', 'available_before' => now()->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]);
        $est = app(StoreProvisioner::class)->create(['store_name' => 'بقالة', 'owner_name' => 'م', 'email' => 'g@x.test', 'password' => 'Secret123'], Plan::firstOrFail())->establishment;
        $this->assertNotContains('promotions', $est->addons);
    }

    public function test_paid_subscribers_keep_a_stopped_addon_until_the_end_without_renewal(): void
    {
        $est = $this->owner->establishment;
        AddonPrice::query()->updateOrCreate(['addon_key' => 'hr'], ['model' => 'recurring', 'price_monthly' => 49, 'price_yearly' => 0]);
        $est->update(['addons' => ['promotions', 'hr']]);
        $sub = AddonSubscription::create(['establishment_id' => $est->id, 'addon_key' => 'hr', 'cycle' => 'monthly', 'price' => 49, 'ends_at' => now()->addHours(2), 'auto_renew' => true]);
        Once::flush();
        $this->assertTrue(Addons::on($est->fresh(), 'hr'));

        $this->policy('hr', ['availability' => 'off', 'keep_subscribers' => 1, 'notice' => 'تتوقف الإضافة نهاية الشهر']);
        $this->assertTrue(Addons::on($est->fresh(), 'hr'), 'المشترك يبقى حتى نهاية اشتراكه');
        $html = $this->actingAs($this->owner->fresh())->get(route('addons.index'))->assertOk()->getContent();
        $this->assertStringContainsString('تتوقف الإضافة نهاية الشهر', $html);
        $this->assertStringContainsString('تعمل حتى نهاية اشتراكك الحالي ولا تتجدد.', $html);

        $this->artisan('billing:renew');
        $sub->refresh();
        $this->assertFalse($sub->auto_renew);
        $this->assertSame('renew_stopped', AddonEvent::where('addon_key', 'hr')->latest('id')->value('event'));
        Http::assertNothingSent();

        $this->travel(3 + 24 * (int) config('platform.grace_days'))->hours(); // بعد نهاية الاشتراك ومهلة السماح
        Once::flush();
        $this->assertFalse(Addons::on($est->fresh(), 'hr'));

        // بلا إبقاء المشتركين: تتوقف فورًا
        $sub->update(['ends_at' => now()->addMonth()]);
        $this->policy('hr', ['availability' => 'off', 'keep_subscribers' => 0]);
        $this->assertFalse(Addons::on($est->fresh(), 'hr'));
    }

    public function test_trial_switch_badge_and_notice_reach_the_merchant_in_their_language(): void
    {
        AddonPrice::query()->updateOrCreate(['addon_key' => 'hr'], ['model' => 'recurring', 'price_monthly' => 49, 'price_yearly' => 0, 'trial_days' => 14]);
        Once::flush();
        $est = $this->owner->establishment;
        $est->update(['addons' => ['promotions']]);
        $this->assertTrue(Addons::canTrial($est->fresh(), 'hr'));

        $this->policy('hr', ['availability' => 'all', 'allow_trial' => 0, 'badge' => 'new', 'notice' => 'مزايا جديدة للرواتب', 'notice_en' => 'New payroll features']);
        $this->assertFalse(Addons::canTrial($est->fresh(), 'hr'));
        $this->actingAs($this->owner->fresh())->post(route('addons.trial', 'hr'))->assertSessionHas('error');

        $this->get(route('addons.index'))->assertOk()->assertSee('data-addon-badge', false)->assertSee('جديدة')->assertSee('مزايا جديدة للرواتب');
        $owner = $this->owner->fresh();
        $owner->forceFill(['ui_prefs' => ['locale' => 'en'] + ($owner->ui_prefs ?? [])])->save();
        $this->actingAs($owner->fresh())->get(route('addons.index'))->assertOk()->assertSee('New payroll features')->assertDontSee('مزايا جديدة للرواتب');
    }

    public function test_a_stopped_store_addon_leaves_the_stores_and_cannot_be_turned_on(): void
    {
        $est = $this->owner->establishment;
        $register = \App\Models\CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'policy-shop', 'name' => 'متجر', 'is_active' => true, 'pickup' => true, 'addons' => ['store_coupons']]);
        $this->assertTrue(Addons::storeOn($store->fresh(), 'store_coupons'));

        $this->policy('store_coupons', ['availability' => 'off', 'keep_subscribers' => 0]);
        $this->assertFalse(Addons::storeOn($store->fresh(), 'store_coupons'));
        $store->update(['addons' => []]);
        $this->actingAs($this->owner->fresh())->put(route('online-stores.addons.update', [$store, 'store_coupons']), ['on' => 1])->assertSessionHas('error');
        $this->assertNotContains('store_coupons', (array) $store->fresh()->addons);
    }
}
