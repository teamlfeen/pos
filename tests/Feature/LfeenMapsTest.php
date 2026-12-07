<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\User;
use App\Services\LfeenMaps;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** TAS-3206: خرائط لفين — جذر maps.lfeen.com خريطة لفروع كل المنشآت التي نشرت صفحة فروعها، وبياناتها، وخريطة الموقع */
class LfeenMapsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private Branch $jeddah;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->est->forceFill(['name' => 'شركة قهوة الصباح المحدودة', 'brand_name' => 'قهوة الصباح', 'brand_name_en' => 'Morning Coffee'])->save();
        $this->jeddah = Branch::where(['establishment_id' => $this->est->id, 'code' => 'JED'])->firstOrFail();
        $this->jeddah->update(['address' => ['city' => 'جدة', 'district' => 'الروضة', 'street' => 'شارع الأمير سلطان', 'building_number' => '7001'], 'lat' => 21.56, 'lng' => 39.15,
            'menu_layout' => ['hours' => ['on' => true, 'days' => [0, 1, 2, 3, 4, 5, 6], 'periods' => [['from' => '08:00', 'to' => '23:00']]]]]);
    }

    private function publish(array $data = []): void
    {
        $this->actingAs($this->owner)->put(route('branches-page-settings.update'), $data + [
            'on' => 1, 'branches_slug' => 'morning-coffee', 'view' => 'both', 'shown' => [$this->jeddah->id],
        ])->assertSessionHasNoErrors();
        auth()->logout();
    }

    public function test_data_lists_only_published_pages_with_the_brand_and_shown_branches(): void
    {
        $this->getJson('/places.json')->assertOk()->assertJsonPath('brands', [])->assertJsonPath('places', []);
        // الحفظ يمسح التخزين المؤقت، فتظهر المنشأة فورًا
        $this->publish();
        $res = $this->getJson('/places.json?l=ar')->assertOk()->assertHeader('Cache-Control', 'max-age=300, public');
        $res->assertJsonCount(1, 'brands')->assertJsonPath('brands.0.name', 'قهوة الصباح')->assertJsonPath('brands.0.slug', 'morning-coffee');
        $res->assertJsonCount(1, 'places')->assertJsonPath('places.0.id', $this->jeddah->public_id)->assertJsonPath('places.0.city', 'جدة')
            ->assertJsonPath('places.0.district', 'الروضة')->assertJsonPath('places.0.lat', 21.56)->assertJsonPath('places.0.h.periods.0.from', '08:00')
            ->assertJsonPath('places.0.url', url('/b/morning-coffee/'.$this->jeddah->public_id))->assertJsonPath('cities', ['جدة']);
        $this->assertNotNull($res->json('places.0.sector'));
        $this->assertArrayHasKey($res->json('places.0.sector'), $res->json('sectors'));
        // الاسم القانوني لا يظهر أبدًا (طلب حسن 07/12)
        $this->assertStringNotContainsString('المحدودة', $res->getContent());
        // الإنجليزية: الاسم الظاهر بالإنجليزية
        $this->getJson('/places.json?l=en')->assertJsonPath('brands.0.name', 'Morning Coffee');
    }

    public function test_unpublished_suspended_and_cloud_branches_are_hidden(): void
    {
        $this->publish();
        $this->jeddah->update(['site_type' => 'cloud']);
        LfeenMaps::forget();
        $this->getJson('/places.json')->assertJsonCount(0, 'places');
        $this->jeddah->update(['site_type' => 'store']);
        $this->est->subscription()->update(['status' => 'suspended']);
        LfeenMaps::forget();
        $this->getJson('/places.json')->assertJsonCount(0, 'brands');
        $this->est->subscription()->update(['status' => 'active']);
        $this->publish(['on' => 0]);
        $this->getJson('/places.json')->assertJsonCount(0, 'brands');
    }

    public function test_map_page_renders_filters_and_crawlable_brand_links(): void
    {
        Carbon::setTestNow('2026-12-08 12:00');
        $this->publish();
        $page = $this->get('/places')->assertOk();
        $page->assertSee('data-lfeen-maps', false)->assertSee('data-q', false)->assertSee('data-open-now', false)->assertSee('data-nearest', false)
            ->assertSee('<option value="جدة">جدة</option>', false)
            ->assertSee('href="'.url('/b/morning-coffee').'"', false)->assertSee('قهوة الصباح')
            ->assertSee('<link rel="canonical" href="'.route('lfeen-maps.index').'">', false)
            ->assertDontSee('المحدودة');
        $this->get('/places?lang=en')->assertRedirect();
        $this->get('/places')->assertOk()->assertSee('lang="en"', false)->assertSee('Morning Coffee');
    }

    public function test_maps_domain_root_is_the_map_and_sitemap_lists_pages(): void
    {
        config(['brand.hosts' => ['pos' => 'pos.lfeen.com', 'store' => 'store.lfeen.com', 'menu' => 'menu.lfeen.com', 'maps' => 'maps.lfeen.com']]);
        $this->publish();
        $page = 'https://maps.lfeen.com/'.rawurlencode('فروع').'/morning-coffee';
        $this->get('https://maps.lfeen.com/')->assertOk()->assertSee('data-lfeen-maps', false)
            ->assertSee('<link rel="canonical" href="https://maps.lfeen.com/">', false)->assertSee('href="'.$page.'"', false);
        $this->get('https://maps.lfeen.com/places.json')->assertOk()->assertJsonPath('brands.0.url', $page);
        // المسار الداخلي والخريطة على نطاق اللوحة إلى الجذر
        $this->get('https://maps.lfeen.com/places')->assertRedirect('https://maps.lfeen.com/')->assertStatus(301);
        $this->get('https://pos.lfeen.com/places?q=x')->assertRedirect('https://maps.lfeen.com/?q=x')->assertStatus(301);
        // زر اللغة يعود إلى الجذر
        $this->get('https://maps.lfeen.com/?lang=en')->assertRedirect('https://maps.lfeen.com/places');
        $this->get('https://maps.lfeen.com/')->assertOk()->assertSee('lang="en"', false);

        $xml = $this->get('https://maps.lfeen.com/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->getContent();
        $this->assertStringContainsString('<loc>https://maps.lfeen.com/</loc>', $xml);
        $this->assertStringContainsString('<loc>'.$page.'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.$page.'/'.$this->jeddah->public_id.'</loc>', $xml);
    }
}
