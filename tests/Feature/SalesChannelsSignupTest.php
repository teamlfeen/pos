<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Establishment;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Platform\Onboarding;
use App\Platform\ServicePricing;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * قنوات البيع 2/8 (TAS-3921): التسجيل يسأل «أين تبيع؟» باختيار متعدد، ومنه تُبنى قنوات الفرع الأول والخدمات،
 * ولوحة التحكم تعرض قسمًا لكل قناة، وخطوات البداية لكل قناة، ولا «فروع» لمتجر إلكتروني وحده.
 */
class SalesChannelsSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['platform.signup_enabled' => true]);
    }

    private function signUp(string $mode, array $channels, string $email): Establishment
    {
        $this->signupStore(['store_name' => 'متجر القنوات', 'owner_name' => 'سعد', 'email' => $email, 'phone' => '0551234567', 'terms' => '1',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'until' => 'setup'])
            ->assertOk()->assertSee('أين تبيع؟')->assertSee('name="channels[]" value="menu"', false);
        $this->post(route('signup.complete'), ['business_mode' => $mode, 'channels' => $channels, 'plan' => Plan::SINGLE, 'cycle' => 'yearly'])
            ->assertSessionHasNoErrors()->assertRedirect();

        return User::where('email', $email)->firstOrFail()->establishment;
    }

    public function test_store_only_has_no_physical_branch_and_its_dashboard_never_says_branch(): void
    {
        $est = $this->signUp('retail', ['store'], 'store@channels.test');
        $branch = $est->branches()->first();
        $this->assertSame(['store'], $branch->salesChannels());
        $this->assertTrue($branch->isCloud());
        $this->assertSame(['store'], $est->subscription->services);

        $owner = User::where('email', 'store@channels.test')->firstOrFail();
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertSee('data-channel-cards="store"', false)->assertSee('طلبات جديدة')->assertSee('مستحقات الدفع الإلكتروني')
            ->assertDontSee('data-channel-cards="shop"', false)->assertDontSee('data-channel-cards="menu"', false)
            ->assertDontSee('كل الفروع')->assertDontSee('المبيعات حسب الفرع')->assertSee('المبيعات حسب المتجر')
            ->assertDontSee('طلبات فواتير بانتظار الصندوق');

        $steps = Onboarding::for($est->fresh())->steps();
        $this->assertArrayNotHasKey('branch', $steps);
        $this->assertSame(['متجرك الإلكتروني', 'أول طلب'], [$steps['channel']['title'], $steps['sale']['title']]);
        $this->assertStringNotContainsString('الصندوق', $steps['activity']['hint']);
        $this->actingAs($owner)->get(route('onboarding', 'channel'))->assertOk()->assertSee('فتح المتجر')->assertDontSee('تصميم المنيو');
    }

    public function test_menu_only_restaurant_gets_menu_cards_and_steps_without_a_point_of_sale(): void
    {
        $est = $this->signUp('restaurant', ['menu'], 'menu@channels.test');
        $this->assertSame(['menu'], $est->branches()->first()->salesChannels());
        $this->assertSame(['menu'], $est->subscription->services);
        $this->assertSame(0, DiningTable::where('establishment_id', $est->id)->count());

        $owner = User::where('email', 'menu@channels.test')->firstOrFail();
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertSee('data-channel-cards="menu"', false)->assertSee('بانتظار التجهيز')
            ->assertDontSee('data-channel-cards="store"', false)->assertDontSee('data-channel-cards="shop"', false);

        $flow = Onboarding::for($est->fresh());
        $this->assertSame('menu', $flow->firstSale());
        $this->assertSame('المنيو الإلكتروني', $flow->steps()['channel']['title']);
        $this->actingAs($owner)->get(route('onboarding', 'channel'))->assertOk()->assertSee('تصميم المنيو')->assertDontSee('فتح المتجر');
    }

    public function test_shop_and_store_shows_both_sections_and_the_point_of_sale_first_sale(): void
    {
        $est = $this->signUp('retail', ['shop', 'store'], 'mixed@channels.test');
        $branch = $est->branches()->first();
        $this->assertSame(['shop', 'store'], $branch->salesChannels());
        $this->assertFalse($branch->isCloud());
        $this->assertSame(['pos', 'store'], $est->subscription->services);

        $this->actingAs(User::where('email', 'mixed@channels.test')->firstOrFail())->get(route('dashboard'))->assertOk()
            ->assertSee('data-channel-cards="store"', false)->assertSee('data-channel-cards="shop"', false)
            ->assertSee('الورديات المفتوحة')->assertSee('كل الفروع');

        $steps = Onboarding::for($est->fresh())->steps();
        $this->assertSame(['متجرك الإلكتروني', 'أول عملية بيع'], [$steps['channel']['title'], $steps['sale']['title']]);
        $this->assertArrayHasKey('branch', $steps);
    }

    public function test_shop_only_is_not_invited_to_open_a_store_or_menu(): void
    {
        $est = $this->signUp('retail', ['shop'], 'shop@channels.test');
        $this->assertSame(['shop'], $est->branches()->first()->salesChannels());
        $this->assertSame(['pos'], $est->subscription->services);
        $this->assertArrayNotHasKey('channel', Onboarding::for($est->fresh())->steps());
    }

    public function test_at_least_one_channel_is_required(): void
    {
        $this->signupStore(['store_name' => 'بلا قناة', 'owner_name' => 'سعد', 'email' => 'none@channels.test', 'phone' => '0551234567', 'terms' => '1',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'until' => 'setup']);
        $this->post(route('signup.complete'), ['business_mode' => 'retail', 'channels' => [], 'plan' => Plan::SINGLE, 'cycle' => 'yearly'])
            ->assertSessionHasErrors('site_type');
        $this->post(route('signup.complete'), ['business_mode' => 'retail', 'channels' => ['kiosk'], 'plan' => Plan::SINGLE, 'cycle' => 'yearly'])
            ->assertSessionHasErrors('channels.0');
        $this->assertNull(User::where('email', 'none@channels.test')->first());
    }

    public function test_platform_admin_creates_a_store_with_its_channels(): void
    {
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->post(route('admin.stores.store'), [
            'store_name' => 'متجر المنصة', 'owner_name' => 'منى', 'email' => 'admin-store@channels.test', 'password' => 'Secret123',
            'plan_id' => Plan::query()->value('id'), 'cycle' => 'yearly', 'trial_days' => 0, 'business_mode' => 'retail', 'channels' => ['store'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $branch = Branch::where('establishment_id', User::where('email', 'admin-store@channels.test')->value('establishment_id'))->firstOrFail();
        $this->assertSame(['store'], $branch->salesChannels());
        $this->assertTrue($branch->isCloud());
    }

    public function test_channels_map_to_services_and_back_to_the_old_place_of_sale(): void
    {
        $this->assertSame(['pos', 'menu'], ServicePricing::forChannels('restaurant', ['shop', 'menu']));
        $this->assertSame('both', ServicePricing::sellsFrom(['shop', 'menu'], 'restaurant'));
        $this->assertSame('online', ServicePricing::sellsFrom(['store'], 'retail'));
        $this->assertSame('home', ServicePricing::sellsFrom(['menu'], 'retail'));
        $this->assertSame('online', ServicePricing::sellsFrom(['menu'], 'restaurant'));
        $this->assertSame(['shop', 'menu'], ServicePricing::channelsFromSells('both', 'restaurant'));
        $this->assertSame(['store'], ServicePricing::channelsFromSells('online', 'retail'));
        $this->assertSame(['menu'], ServicePricing::channelsFromSells('home', 'retail'));
    }
}
