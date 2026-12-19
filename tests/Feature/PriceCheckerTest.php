<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\PriceChecker;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** معاينة الأسعار للعملاء (TAS-2902) */
class PriceCheckerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment;
        $est->update(['addons' => array_values(array_unique([...Addons::enabled($est), 'price_checker']))]);
        $this->branch = Branch::where('establishment_id', $est->id)->orderBy('id')->firstOrFail();
        $this->product = Product::where('establishment_id', $est->id)->where('type', 'stock')->where('is_active', true)->firstOrFail();
        $this->product->update(['price' => 100, 'sku' => 'PC-TEST-1']);
        DB::table('product_barcodes')->insert(['establishment_id' => $est->id, 'product_id' => $this->product->id, 'barcode' => '6281234567890']);
    }

    /** جهاز مربوط: يعيد secret الشاشة */
    private function pairedDevice(): string
    {
        $this->actingAs($this->owner)->post(route('price-checkers.store'), ['name' => 'ممر الألبان', 'branch_id' => $this->branch->id])->assertSessionHasNoErrors();
        $device = PriceChecker::sole();
        auth()->logout();
        $res = $this->post(route('pc.pair'), ['code' => $device->pair_code]);
        $device->refresh();
        $res->assertRedirect(route('pc.screen', $device->secret));

        return $device->secret;
    }

    public function test_device_pairs_with_the_code_once_and_shows_the_branch_screen(): void
    {
        $this->actingAs($this->owner)->post(route('price-checkers.store'), ['name' => 'ممر الألبان', 'branch_id' => $this->branch->id])->assertRedirect(route('price-checkers.index'));
        $device = PriceChecker::sole();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $device->pair_code);
        $this->actingAs($this->owner)->get(route('price-checkers.index'))->assertOk()->assertSee($device->pair_code)->assertSee('data-pc-pairing', false);
        $this->actingAs($this->owner)->getJson(route('price-checkers.status', $device))->assertJson(['paired' => false, 'open' => true]);

        auth()->logout();
        $this->post(route('pc.pair'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('pc.pair'), ['code' => $device->pair_code])->assertRedirect();
        $device->refresh();
        $this->assertTrue($device->isPaired());
        $this->assertNull($device->pair_code);
        // الرمز لا يُستخدم مرتين
        $this->post(route('pc.pair'), ['code' => (string) $device->getOriginal('pair_code')])->assertSessionHasErrors('code');

        $this->get(route('pc.screen', $device->secret))->assertOk()->assertSee($this->branch->name)->assertSee('data-pc-screen', false);
        $this->assertTrue($device->fresh()->isOnline());
        $this->actingAs($this->owner)->get(route('price-checkers.index'))->assertOk()->assertSee('متصل');
    }

    public function test_qr_link_pairs_and_expired_codes_are_refused(): void
    {
        $this->actingAs($this->owner)->post(route('price-checkers.store'), ['name' => 'المدخل', 'branch_id' => $this->branch->id]);
        $device = PriceChecker::sole();
        $this->travel(16)->minutes();
        auth()->logout();
        $this->get(route('pc.pair.link', $device->pair_token))->assertStatus(410);

        $this->travelBack();
        $this->actingAs($this->owner)->post(route('price-checkers.reissue', $device))->assertRedirect();
        $device->refresh();
        auth()->logout();
        $this->get(route('pc.pair.link', $device->pair_token))->assertRedirect(route('pc.screen', $device->fresh()->secret));
    }

    public function test_scan_shows_price_with_vat_offer_and_stock(): void
    {
        $secret = $this->pairedDevice();
        $locations = DB::table('locations')->where('branch_id', $this->branch->id)->where('is_sellable', true)->pluck('id');
        DB::table('stock_levels')->where('product_id', $this->product->id)->whereIn('location_id', $locations)->update(['quantity' => 0]);
        DB::table('stock_levels')->where('product_id', $this->product->id)->where('location_id', $locations->first())->update(['quantity' => 3]);
        $est = $this->owner->establishment->fresh();
        $gross = $est->prices_include_vat ? 100.0 : 115.0;

        $r = $this->getJson(route('pc.lookup', [$secret, 'code' => '6281234567890']))->assertOk();
        $this->assertSame($this->product->name, $r->json('name'));
        $this->assertEqualsWithDelta($gross, $r->json('price'), 0.01);
        $this->assertSame('low', $r->json('stock'));
        $this->assertNull($r->json('offer'));

        Promotion::create(['establishment_id' => $est->id, 'name' => 'خصم الأسبوع', 'type' => 'percent', 'value' => 10, 'is_active' => true, 'scope' => 'all']);
        $r = $this->getJson(route('pc.lookup', [$secret, 'code' => 'PC-TEST-1']))->assertOk();
        $this->assertSame('خصم الأسبوع', $r->json('offer.name'));
        $this->assertEqualsWithDelta($gross * 0.9, $r->json('offer.price'), 0.02);
        $this->getJson(route('pc.ping', $secret))->assertOk()->assertJsonPath('offers.0.name', 'خصم الأسبوع');

        $this->getJson(route('pc.lookup', [$secret, 'code' => '0000000000000']))->assertNotFound();
        $this->assertSame(2, PriceChecker::sole()->scans);
    }

    public function test_unlinking_or_turning_the_addon_off_stops_the_screen_and_other_stores_cannot_touch_devices(): void
    {
        $secret = $this->pairedDevice();
        $device = PriceChecker::sole();
        $stranger = User::where('role', 'owner')->where('establishment_id', '!=', $this->owner->establishment_id)->firstOrFail();
        $this->actingAs($stranger)->delete(route('price-checkers.destroy', $device))->assertNotFound();

        $est = $this->owner->establishment;
        $est->update(['addons' => array_values(array_diff(Addons::enabled($est), ['price_checker']))]);
        auth()->logout();
        $this->get(route('pc.screen', $secret))->assertStatus(410);
        $est->update(['addons' => [...Addons::enabled($est->fresh()), 'price_checker']]);
        $this->get(route('pc.screen', $secret))->assertOk();

        $this->actingAs($this->owner)->delete(route('price-checkers.destroy', $device))->assertRedirect();
        auth()->logout();
        $this->get(route('pc.screen', $secret))->assertStatus(410);
        $this->getJson(route('pc.ping', $secret))->assertStatus(410);
    }

    public function test_welcome_settings_are_saved_and_shown(): void
    {
        $secret = $this->pairedDevice();
        $this->actingAs($this->owner)->put(route('price-checkers.settings'), ['message_ar' => 'أهلًا بك في سوقنا', 'message_en' => 'Welcome to our market', 'offers' => 0, 'seconds' => 12])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get(route('pc.screen', $secret))->assertOk()->assertSee('أهلًا بك في سوقنا')->assertSee('Welcome to our market')->assertSee('const SECONDS = 12;', false);
        $this->getJson(route('pc.ping', $secret))->assertJsonPath('offers', []);
    }
}
