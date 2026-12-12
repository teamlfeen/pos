<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2862: تصميم المتجر بقسمين، الجوال وسطح المكتب، لكل منهما إعداداته، والمشترك في «عام» */
class StoreDesignDevicesTest extends TestCase
{
    use RefreshDatabase;

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    private const MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15';

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'dev-shop', 'name' => 'متجر الأجهزة', 'is_active' => true, 'pickup' => true,
            // تصميم قديم قبل الأقسام: مشترك للجهازين
            'design' => ['sections' => [['key' => 'all', 'on' => true, 'title' => 'تشكيلتنا']], 'listing' => ['cols_mobile' => 2], 'checkout' => ['layout' => 'stacked']]]);
        $cat = Category::create(['establishment_id' => $est, 'name' => 'عطور']);
        Product::create(['establishment_id' => $est, 'sku' => 'DEV-1', 'name' => 'عطر', 'price' => 10, 'category_id' => $cat->id, 'type' => 'service', 'is_active' => true]);
    }

    private function saveSections(?string $device, string $title)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), array_filter([
            'device' => $device, 'tab' => 'home', 'sections' => [['key' => 'all', 'on' => 1, 'title' => $title], ['key' => 'categories', 'on' => 0]],
        ]));
    }

    public function test_existing_design_is_shared_by_both_devices_until_one_changes(): void
    {
        $base = $this->store->designed();
        $this->assertSame($base, $this->store->designed('mobile'));
        $this->assertSame($base, $this->store->designed('desktop'));
        $this->assertFalse($this->store->hasDeviceDesign('mobile'));
        $this->get('/s/dev-shop', ['User-Agent' => self::IPHONE])->assertOk()->assertSee('تشكيلتنا');
        $this->get('/s/dev-shop', ['User-Agent' => self::MAC])->assertOk()->assertSee('تشكيلتنا');
    }

    public function test_each_device_saves_on_its_own(): void
    {
        $this->saveSections('mobile', 'للجوال')->assertSessionHasNoErrors()
            ->assertRedirect(route('online-stores.design', [$this->store, 'device' => 'mobile', 'tab' => 'home']));
        $store = $this->store->fresh();
        $this->assertTrue($store->hasDeviceDesign('mobile'));
        $this->assertFalse($store->hasDeviceDesign('desktop'));
        $this->assertSame('للجوال', $store->designed('mobile')['sections'][0]['title']);
        $this->assertSame('تشكيلتنا', $store->designed('desktop')['sections'][0]['title']);
        // المشترك لم يتغير، والجوال يحمل بقية إعداداته من المشترك
        $this->assertSame('تشكيلتنا', $store->designed()['sections'][0]['title']);
        $this->assertSame(2, $store->designed('mobile')['listing']['cols_mobile'] ?? 2);

        $this->saveSections('desktop', 'للشاشات الكبيرة')->assertSessionHasNoErrors();
        $store->refresh();
        $this->assertSame('للشاشات الكبيرة', $store->designed('desktop')['sections'][0]['title']);
        $this->assertSame('للجوال', $store->designed('mobile')['sections'][0]['title']);
        $this->assertArrayNotHasKey('bottomnav', $store->design['devices']['desktop']); // شريط التنقل السفلي للجوال وحده

        // الزائر يرى إعدادات جهازه، و?device= للمعاينة
        $this->get('/s/dev-shop', ['User-Agent' => self::IPHONE])->assertOk()->assertSee('للجوال')->assertDontSee('للشاشات الكبيرة');
        $this->get('/s/dev-shop', ['User-Agent' => self::MAC])->assertOk()->assertSee('للشاشات الكبيرة')->assertDontSee('للجوال');
        $this->get('/s/dev-shop?device=mobile', ['User-Agent' => self::MAC])->assertOk()->assertSee('للجوال');
    }

    public function test_general_section_saves_shared_settings_without_touching_devices(): void
    {
        $this->saveSections('mobile', 'للجوال');
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['co_form' => 1, 'co' => ['layout' => 'split', 'flow' => 'open']])
            ->assertSessionHasNoErrors()->assertRedirect(route('online-stores.design', [$this->store, 'device' => 'general']));
        $store = $this->store->fresh();
        $this->assertSame('split', $store->designed('mobile')['checkout']['layout']);
        $this->assertSame('split', $store->designed('desktop')['checkout']['layout']);
        $this->assertSame('للجوال', $store->designed('mobile')['sections'][0]['title']);
        $this->assertSame('تشكيلتنا', $store->designed('desktop')['sections'][0]['title']);
    }

    public function test_copy_from_the_other_device_and_reset_to_shared(): void
    {
        $this->saveSections('desktop', 'للشاشات الكبيرة');
        $this->actingAs($this->owner)->put(route('online-stores.design.device', $this->store), ['device' => 'mobile', 'action' => 'copy'])
            ->assertRedirect(route('online-stores.design', [$this->store, 'device' => 'mobile']))->assertSessionHas('status');
        $store = $this->store->fresh();
        $this->assertSame('للشاشات الكبيرة', $store->designed('mobile')['sections'][0]['title']);

        $this->put(route('online-stores.design.device', $this->store), ['device' => 'mobile', 'action' => 'reset'])->assertSessionHasNoErrors();
        $store->refresh();
        $this->assertFalse($store->hasDeviceDesign('mobile'));
        $this->assertSame('تشكيلتنا', $store->designed('mobile')['sections'][0]['title']);

        $this->put(route('online-stores.design.device', $this->store), ['device' => 'tablet', 'action' => 'copy'])->assertSessionHasErrors('device');
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other)->put(route('online-stores.design.device', $this->store), ['device' => 'mobile', 'action' => 'reset'])->assertNotFound();
        }
    }

    public function test_a_banner_image_stays_while_another_device_uses_it(): void
    {
        Storage::fake('local');
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => 'desktop', 'hero_form' => 1,
            'sections' => [['key' => 'banners', 'on' => 1]], 'banners' => [['file' => UploadedFile::fake()->image('b.jpg', 1600, 600), 'title' => 'الشتاء']]])->assertSessionHasNoErrors();
        $image = $this->store->fresh()->designed('desktop')['banners'][0]['image'];
        $this->put(route('online-stores.design.device', $this->store), ['device' => 'mobile', 'action' => 'copy']);

        // الجوال يحذف البنر، وسطح المكتب ما زال يستعمله
        $this->put(route('online-stores.design.update', $this->store), ['device' => 'mobile', 'hero_form' => 1, 'sections' => [['key' => 'banners', 'on' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame([], $this->store->fresh()->designed('mobile')['banners']);
        Storage::disk('local')->assertExists($image);
        $this->get(route('store.banner', ['slug' => 'dev-shop', 'file' => basename($image)]))->assertOk();

        // وحين لا يستعمله أي جهاز يُحذف
        $this->put(route('online-stores.design.update', $this->store), ['device' => 'desktop', 'hero_form' => 1, 'sections' => [['key' => 'banners', 'on' => 1]]]);
        Storage::disk('local')->assertMissing($image);
    }

    public function test_design_page_has_three_sections(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('online-stores.design', $this->store))->assertOk()->assertSee('data-design-devices', false)
            ->assertSee('سطح المكتب')->assertSee('الجوال')->assertSee('عام')->assertSee('id="panel-home"', false)->assertDontSee('id="panel-nav"', false)
            ->assertSee('انسخ من الجوال')->assertSee('data-device-preview="desktop"', false)->assertSee('?device=desktop', false)->assertDontSee('name="co_form"', false);
        $this->get(route('online-stores.design', [$this->store, 'device' => 'mobile']))->assertOk()->assertSee('id="panel-nav"', false)
            ->assertSee('انسخ من سطح المكتب')->assertSee('name="device" value="mobile"', false)->assertDontSee('أعِده إلى المشترك');
        $this->get(route('online-stores.design', [$this->store, 'device' => 'general']))->assertOk()->assertSee('name="co_form"', false)
            ->assertSee('name="featured_form"', false)->assertDontSee('id="sections"', false)->assertDontSee('data-device-preview', false);

        $this->saveSections('mobile', 'للجوال');
        $this->get(route('online-stores.design', [$this->store, 'device' => 'mobile']))->assertSee('أعِده إلى المشترك')->assertSee('value="للجوال"', false);
        $this->get(route('online-stores.design', [$this->store, 'device' => 'desktop']))->assertSee('value="تشكيلتنا"', false)->assertDontSee('value="للجوال"', false);
    }
}
