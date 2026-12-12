<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\OnlineStore;
use App\Models\User;
use App\Support\MapLink;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** موقع الفرع على الخريطة (TAS-2744): حقل map_url، وزرّا «الاتجاهات» و«مشاركة الموقع» في المنيو والمتجر وتتبع الطلب */
class BranchMapLinkTest extends TestCase
{
    use RefreshDatabase;

    private const LINK = 'https://maps.app.goo.gl/AbCdEf123';

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Http::fake(['maps.app.goo.gl/*' => \Illuminate\Support\Facades\Http::response('', 302, ['Location' => 'https://www.google.com/maps/place/x/@24.7136,46.6753,17z'])]);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_only_https_map_links_or_coordinates_are_accepted(): void
    {
        foreach ([self::LINK, 'https://www.google.com/maps/place/x/@24.7,46.6,17z', 'https://goo.gl/maps/xyz', 'https://maps.apple.com/?ll=24.7,46.6', 'https://maps.google.com/?q=1,2'] as $ok) {
            $this->assertSame($ok, MapLink::normalize($ok), $ok);
        }
        $this->assertSame('https://www.google.com/maps?q=24.7136,46.6753', MapLink::normalize(' 24.7136, 46.6753 '));
        $this->assertSame('https://www.google.com/maps?q=24.7136,46.6753', MapLink::normalize('24.7136، 46.6753'));
        $this->assertNull(MapLink::normalize('  '));
        foreach (['http://maps.app.goo.gl/x', 'https://evil.com/maps', 'https://goo.gl/abc', 'javascript:alert(1)', 'https://www.google.com/search?q=x', 'https://user@maps.app.goo.gl/x', '95, 46', 'بجوار البنك'] as $bad) {
            $this->assertFalse(MapLink::normalize($bad), $bad);
        }
        $this->assertSame(self::LINK, MapLink::find('بجوار البنك الأهلي — '.self::LINK.'.'));
        $this->assertNull(MapLink::find('https://evil.com/maps/x فقط'));
    }

    public function test_branch_dialog_saves_validates_and_normalizes_the_map_link(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $branch = Branch::where('establishment_id', $owner->establishment_id)->orderBy('id')->first();
        $form = fn (array $over) => array_merge(['code' => $branch->code, 'name' => $branch->name, 'is_active' => 1], $over);

        $this->actingAs($owner)->put(route('manage.update', ['branch', $branch->id]), $form(['map_url' => 'https://evil.com/maps/x']))->assertSessionHasErrors('map_url');
        $this->actingAs($owner)->put(route('manage.update', ['branch', $branch->id]), $form(['map_url' => '24.7136, 46.6753']))->assertSessionHasNoErrors();
        $this->assertSame('https://www.google.com/maps?q=24.7136,46.6753', $branch->fresh()->map_url);
        $this->actingAs($owner)->put(route('manage.update', ['branch', $branch->id]), $form(['map_url' => '']))->assertSessionHasNoErrors();
        $this->assertNull($branch->fresh()->map_url);

        $this->actingAs($owner)->get(route('branches.index'))->assertOk()->assertSee('name="map_url"', false);
    }

    public function test_menu_store_and_tracking_show_directions_and_share(): void
    {
        // منيو فرع المطعم: الرابط المحفوظ بدل البحث بالعنوان، في أيقونة الموقع بين أيقونات التواصل
        // (منيو الطلب بلا شريط سفلي منذ TAS-3234، فلا زرّا «الاتجاهات» و«مشاركة الموقع» فيه)
        $food = User::where('email', 'restaurant@sabeel.test')->first();
        $fb = Branch::where('establishment_id', $food->establishment_id)->orderBy('id')->first();
        $fb->update(['map_url' => self::LINK]);
        $this->get(route('branch.menu', $fb->menu_token ?: tap($fb)->renewMenuToken()->menu_token))->assertOk()
            ->assertSee('href="'.self::LINK.'"', false)->assertSee('data-contact="map"', false);

        // المتجر الإلكتروني (استلام من الفرع): بلا رابط محفوظ يُبنى رابط بحث من العنوان، ومعه الرابط المحفوظ
        $est = User::where('email', 'admin@sabeel.test')->first()->establishment;
        $est->forceFill(['addons' => null])->save();
        $store = OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $est->branches()->value('id'), 'location_id' => $est->locations()->value('locations.id'),
            'name' => 'متجر التجربة', 'slug' => 'map-shop', 'is_active' => true, 'pickup' => true])->load('branch');
        $store->branch->update(['map_url' => null]);
        $html = $this->get(route('store.show', $store->slug))->assertOk()->getContent();
        if ($store->branch->directionsUrl()) {
            $this->assertStringContainsString('google.com/maps/search', $html);
        }
        $store->branch->update(['map_url' => self::LINK]);
        $this->get(route('store.show', $store->slug))->assertOk()->assertSee('href="'.self::LINK.'"', false)->assertSee('data-share-location', false);
    }

    public function test_migration_moves_map_links_out_of_the_address_note(): void
    {
        $branches = Branch::orderBy('id')->take(2)->get();
        $branches[0]->update(['address' => ['note' => 'مجمع الياسمين، بجوار البنك — '.self::LINK], 'map_url' => null]);
        $branches[1]->update(['address' => ['note' => 'https://evil.com/maps/x'], 'map_url' => null]);
        $migration = require database_path('migrations/2026_12_01_070000_add_map_url_to_branches.php');
        $migration->down();
        $migration->up();

        $this->assertSame(self::LINK, $branches[0]->fresh()->map_url);
        $this->assertSame('مجمع الياسمين، بجوار البنك', $branches[0]->fresh()->address['note']);
        $this->assertNull($branches[1]->fresh()->map_url);
        $this->assertSame('https://evil.com/maps/x', $branches[1]->fresh()->address['note']);
    }
}
