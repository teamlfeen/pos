<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\GoogleMaps;
use App\Support\MapLink;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** مواقع الفروع على خريطة Google في المتجر، ومفتاحها من لوحة المنصة (TAS-2777) */
class StoreBranchMapTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'AIzaSyTestKey_0123456789abcdefghij';

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'map-shop', 'name' => 'متجر الخريطة', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'require_login' => false]);
    }

    private function url(string $name): string
    {
        return route('store.'.$name, [$this->store->slug], false);
    }

    private function admin(): static
    {
        return $this->actingAs(PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail(), 'platform');
    }

    public function test_coordinates_come_from_map_links_and_short_links_are_followed(): void
    {
        $this->assertSame([24.7136, 46.6753], MapLink::coords('https://www.google.com/maps?q=24.7136,46.6753'));
        $this->assertSame([21.5433, 39.1728], MapLink::coords('https://www.google.com/maps/place/x/@21.5433,39.1728,17z'));
        $this->assertSame([26.4207, 50.0888], MapLink::coords('https://www.google.com/maps/place/x/@1.0,2.0,17z/data=!3m1!4b1!4m6!3m5!1s0x0:0x0!8m2!3d26.4207!4d50.0888'));
        $this->assertSame([24.7, 46.6], MapLink::coords('https://maps.apple.com/?ll=24.7,46.6'));
        $this->assertNull(MapLink::coords('https://maps.app.goo.gl/AbC'));
        $this->assertNull(MapLink::coords('https://www.google.com/maps?q=95.1,46.2'));

        Http::fake(['maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/place/x/@24.75,46.7,17z'])]);
        $this->assertSame([24.75, 46.7], MapLink::resolve('https://maps.app.goo.gl/AbC'));
        $this->assertNull(MapLink::resolve('https://evil.example/@24.1,46.1'));
    }

    public function test_branch_saves_its_coordinates_and_locates_short_links_and_addresses_in_the_queue(): void
    {
        $b = Branch::where('establishment_id', $this->store->establishment_id)->firstOrFail();
        $b->update(['map_url' => 'https://www.google.com/maps?q=24.7136,46.6753']);
        $this->assertSame([24.7136, 46.6753], [$b->fresh()->lat, $b->fresh()->lng]);

        Http::fake(['maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/place/x/@21.5,39.2,17z'])]);
        $b->update(['map_url' => 'https://maps.app.goo.gl/Short1']);
        $this->assertSame([21.5, 39.2], [$b->fresh()->lat, $b->fresh()->lng]);

        // العنوان وحده: بلا مفتاح لا اتصال، ومع المفتاح عبر Geocoding API
        $other = Branch::create(['establishment_id' => $this->store->establishment_id, 'name' => 'فرع العنوان', 'code' => 'MAP-ADR', 'is_active' => true, 'address' => ['street' => 'طريق الملك فهد', 'district' => 'العليا', 'city' => 'الرياض']]);
        $this->assertNull($other->fresh()->lat);
        PlatformSetting::put('maps', ['key' => Crypt::encryptString(self::KEY)]);
        Http::fake(['maps.googleapis.com/maps/api/geocode/*' => Http::response(['status' => 'OK', 'results' => [['geometry' => ['location' => ['lat' => 24.69, 'lng' => 46.68]]]]])]);
        (new \App\Jobs\LocateBranch($other->id))->handle();
        $this->assertSame([24.69, 46.68], [$other->fresh()->lat, $other->fresh()->lng]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'geocode') && $r['key'] === self::KEY);
    }

    public function test_platform_admin_saves_the_key_encrypted_and_can_remove_it(): void
    {
        $this->get(route('admin.maps.edit'))->assertRedirect();
        $this->admin()->get(route('admin.maps.edit'))->assertOk()->assertSee('مفتاح Google Maps')->assertSee('موقوفة');
        $this->admin()->put(route('admin.maps.update'), ['key' => 'not a key!'])->assertSessionHasErrors('key');
        $this->admin()->put(route('admin.maps.update'), ['key' => self::KEY])->assertSessionHas('status');

        $raw = json_encode(DB::table('platform_settings')->where('key', 'maps')->value('value'));
        $this->assertStringNotContainsString(self::KEY, $raw);
        $this->assertSame(self::KEY, GoogleMaps::key());
        $this->admin()->get(route('admin.maps.edit'))->assertOk()->assertSee('تعمل')->assertDontSee(self::KEY);

        $this->admin()->put(route('admin.maps.update'), ['remove' => 1])->assertSessionHas('status');
        $this->assertFalse(GoogleMaps::enabled());
    }

    public function test_without_a_key_the_store_keeps_directions_links_and_lists_branches(): void
    {
        $this->store->branch->update(['map_url' => 'https://www.google.com/maps?q=24.7136,46.6753']);
        $this->get($this->url('show'))->assertOk()->assertSee('data-directions', false)->assertDontSee('data-branches-link', false);
        $this->get($this->url('branches'))->assertOk()->assertSee('مواقع الفروع')->assertSee($this->store->branch->name)
            ->assertDontSee('id="branchMap"', false)->assertDontSee('maps.googleapis.com/maps/api/js', false)->assertDontSee('data-map-type', false)->assertDontSee('data-map-wrap', false);
    }

    public function test_with_a_key_the_store_shows_branch_locations_on_a_google_map(): void
    {
        PlatformSetting::put('maps', ['key' => Crypt::encryptString(self::KEY)]);
        $this->store->branch->update(['map_url' => 'https://www.google.com/maps?q=24.7136,46.6753']);
        $est = $this->store->establishment_id;
        $hidden = Branch::create(['establishment_id' => $est, 'name' => 'فرع مخفي', 'code' => 'MAP-HID', 'is_active' => true, 'map_url' => 'https://www.google.com/maps?q=21.5,39.2']);
        $off = Branch::create(['establishment_id' => $est, 'name' => 'فرع معطل', 'code' => 'MAP-OFF', 'is_active' => false]);
        $jeddah = Branch::create(['establishment_id' => $est, 'name' => 'فرع جدة', 'code' => 'MAP-JED', 'is_active' => true, 'phone' => '0500000001', 'map_url' => 'https://www.google.com/maps?q=21.5433,39.1728']);
        $this->store->update(['design' => ['hidden_branches' => [$hidden->id]] + $this->store->designed()]);

        $this->get($this->url('show'))->assertOk()->assertSee('data-branches-link', false)->assertDontSee('data-share-location', false);
        $html = $this->get($this->url('branches'))->assertOk()
            ->assertSee('id="branchMap"', false)->assertSee('maps.googleapis.com/maps/api/js', false)->assertSee(self::KEY, false)
            ->assertSee('data-branch="'.$this->store->branch_id.'"', false)->assertSee('data-branch="'.$jeddah->id.'"', false)->assertSee('الفرع الرئيسي للمتجر')
            ->assertDontSee('فرع مخفي')->assertDontSee('فرع معطل')->assertSee('21.5433', false)->assertSee('data-nearest', false)->assertSee('3 فروع')->getContent();
        // فرع المتجر أولًا
        $this->assertLessThan(strpos($html, 'data-branch="'.$jeddah->id.'"'), strpos($html, 'data-branch="'.$this->store->branch_id.'"'));
        // TAS-2803: أزرار نمط الخريطة الأربعة ويُحفظ الاختيار، والخريطة ثابتة في الجوال، والربط بين العلامة والبطاقة في الاتجاهين
        foreach (['roadmap', 'satellite', 'terrain', 'hybrid'] as $type) {
            $this->assertStringContainsString('data-map-type="'.$type.'"', $html);
        }
        $this->assertStringContainsString("localStorage.setItem('store.mapType', type)", $html);
        $this->assertStringContainsString('data-map-wrap', $html);
        $this->assertStringContainsString('markers[id]?.pulse()', $html);
        $this->assertStringContainsString('items(b.id).scrollIntoView', $html);

        $this->get($this->url('branches').'?lang=en');
        $this->get($this->url('branches'))->assertOk()->assertSee('Branch locations')->assertSee('Main store branch')->assertSee('3 branches')
            ->assertSee('Map style')->assertSee('Satellite')->assertSee('Terrain')->assertSee('Hybrid');
    }

    /** طلبا حسن #120 و#121: رابط «الاتجاهات» في نافذة فرع الاستلام يفتح، وعلامة الفرع فيها العلامة التجارية والمسافة بلا حد */
    public function test_branch_pins_show_the_brand_and_distance_and_pickup_directions_links_are_not_cancelled(): void
    {
        PlatformSetting::put('maps', ['key' => Crypt::encryptString(self::KEY)]);
        $this->store->establishment->update(['brand_name' => 'سبيل']);
        $html = $this->get($this->url('branches'))->assertOk()->getContent();
        $this->assertStringContainsString('BRAND = "\u0633\u0628\u064a\u0644"', $html);
        $this->assertStringContainsString('branch-pin__km', $html);
        $this->assertDoesNotMatchRegularExpression('/\.branch-pin \{[^}]*border: 1px/', $html);

        // معالج النقر في النافذة لا يُرجع false (كان يلغي فتح روابط «الاتجاهات»)
        $cart = $this->get($this->url('cart'))->assertOk()->getContent();
        $this->assertStringContainsString('d.onclick = e => { if (e.target === d) d.close(); };', $cart);
        $this->assertStringNotContainsString('d.onclick = e => e.target === d && d.close()', $cart);
    }
}
