<?php

namespace Tests\Feature;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Platform\AdminNav;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TAS-3448: مسح لوحة المنصة بالإنجليزية: كل صفحة تفتح، ونصوص الواجهة المكتشفة في المسح مترجمة */
class AdminPortalEnglishTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->actingAs($this->admin, 'platform')->post(route('locale'), ['locale' => 'en']);
    }

    public function test_every_admin_page_opens_in_english(): void
    {
        foreach (collect(AdminNav::groups())->flatten(1) as [$route]) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('admin.security'))->assertOk();
    }

    public function test_services_subtitle_library_descriptions_and_plan_options_are_english(): void
    {
        $this->get(route('admin.services.index'))->assertOk()->assertSee('One-time services bought for delivery')->assertDontSee('خدمات تُشترى مرة');
        \App\Models\ProductLibrary::create(['key' => 'cafe-t', 'name' => 'مقهى', 'name_en' => 'Café', 'description' => 'القهوة الساخنة والباردة والشاي والمعجنات', 'kinds' => ['cafe'], 'is_active' => true]);
        $this->get(route('admin.libraries.index'))->assertOk()->assertSee('Hot and iced coffee, tea and pastries')->assertDontSee('slate-500">القهوة الساخنة', false);
        $this->get(route('admin.stores.index'))->assertOk()->assertSee('>All-in-one</option>', false)->assertDontSee('>الاشتراك الكامل</option>', false);
    }

    public function test_store_record_tabs_and_welcome_credit_are_english(): void
    {
        $store = User::where('email', 'admin@sabeel.test')->firstOrFail()->establishment;
        \App\Services\MessageCredits::move($store, 'grant', 10, 'رصيد ترحيبي');
        $this->get(route('admin.stores.show', $store))->assertOk()
            ->assertSeeInOrder(['Overview', 'Channels and branches', 'Subscription and add-ons', 'Settings', 'History'])
            ->assertSee('Welcome credit')->assertDontSee('رصيد ترحيبي')
            ->assertSee("Owner's ID")->assertDontSee('ID of');
        $this->assertSame('Accepted', __('مقبول'));
    }
}
