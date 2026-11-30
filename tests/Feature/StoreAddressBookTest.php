<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** دفتر عناوين عميل المتجر ونافذة العنوان بالخريطة في الإتمام (TAS-2772) */
class StoreAddressBookTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    private Product $product;

    private Party $customer;

    private const HOME = ['label' => 'المنزل', 'short_address' => 'rrra1234', 'region' => 'الرياض', 'city' => 'الرياض', 'district' => 'الملقا', 'street' => 'طريق أنس بن مالك',
        'building' => '8228', 'additional_number' => '2121', 'postal_code' => '13521', 'details' => 'عمارة بيضاء، الدور الثاني', 'lat' => 24.8123456, 'lng' => 46.6012345];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'addr-shop', 'name' => 'متجر العناوين', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'delivery_fee' => 0, 'require_login' => false]);
        $this->product = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->where('quantity', '>', 5)->pluck('product_id'))->firstOrFail();
        $this->customer = Party::create(['establishment_id' => $owner->establishment_id, 'kind' => 'individual', 'code' => 'C-ADDR', 'name' => 'عميلة العناوين', 'phone' => '0551112244', 'is_customer' => true]);
    }

    private function url(string $name, array $params = []): string
    {
        return route('store.'.$name, [$this->store->slug, ...$params], false);
    }

    private function signIn(): void
    {
        $this->withSession(['store_customer.'.$this->store->establishment_id.'.id' => $this->customer->id]);
    }

    private function order(array $extra): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('store.order', $this->store->slug, false), ['name' => 'ضيف', 'phone' => '0559998877', 'fulfilment' => 'delivery', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]] + $extra);
    }

    public function test_guest_cannot_use_the_address_book(): void
    {
        $this->postJson($this->url('addresses.store'), self::HOME)->assertUnauthorized();
    }

    public function test_customer_adds_edits_sets_default_and_deletes_addresses(): void
    {
        $this->signIn();
        $first = $this->postJson($this->url('addresses.store'), self::HOME)->assertCreated()->json('address');
        $this->assertTrue($first['is_default']); // أول عنوان افتراضي تلقائيًا
        $this->assertSame('RRRA1234', $first['short_address']);
        $this->assertSame('2121', $first['additional_number']);
        $this->assertEqualsWithDelta(24.8123456, $first['lat'], 0.0000001);
        $this->assertStringContainsString('الملقا', $first['line']);

        $work = $this->postJson($this->url('addresses.store'), ['label' => 'المكتب', 'city' => 'الرياض', 'district' => 'العليا', 'is_default' => true])->assertCreated();
        $this->assertSame('المكتب', $work->json('addresses.0.label')); // الافتراضي أولًا
        $this->assertFalse(PartyAddress::where('public_id', $first['id'])->value('is_default'));

        $this->putJson($this->url('addresses.update', [$first['id']]), ['label' => 'بيت العائلة'] + self::HOME)->assertOk()->assertJsonPath('address.label', 'بيت العائلة');
        $this->postJson($this->url('addresses.default', [$first['id']]))->assertOk()->assertJsonPath('addresses.0.id', $first['id']);

        $list = $this->deleteJson($this->url('addresses.destroy', [$first['id']]))->assertOk()->json('addresses');
        $this->assertCount(1, $list);
        $this->assertTrue($list[0]['is_default']); // العنوان الباقي يصير الافتراضي
    }

    public function test_address_rules_short_code_and_district_or_pin(): void
    {
        $this->signIn();
        $this->postJson($this->url('addresses.store'), ['short_address' => 'AB12'] + self::HOME)->assertJsonValidationErrors('short_address');
        $this->postJson($this->url('addresses.store'), ['additional_number' => '12'] + self::HOME)->assertJsonValidationErrors('additional_number');
        $this->postJson($this->url('addresses.store'), ['label' => 'بلا حي', 'city' => 'جدة'])->assertJsonValidationErrors('district');
        $this->postJson($this->url('addresses.store'), ['label' => 'بالخريطة', 'city' => 'جدة', 'lat' => 21.5, 'lng' => 39.2])->assertCreated();
        $this->postJson($this->url('addresses.store'), ['city' => 'جدة', 'district' => 'الروضة'])->assertJsonValidationErrors('label');
    }

    public function test_customer_cannot_touch_another_customers_address(): void
    {
        $other = Party::create(['establishment_id' => $this->store->establishment_id, 'kind' => 'individual', 'code' => 'C-OTH', 'name' => 'آخر', 'phone' => '0551110000', 'is_customer' => true]);
        $theirs = PartyAddress::create(['party_id' => $other->id, 'kind' => 'address', 'label' => 'بيته', 'city' => 'جدة', 'district' => 'الروضة', 'is_default' => true]);
        $this->signIn();
        $this->putJson($this->url('addresses.update', [$theirs->public_id]), self::HOME)->assertNotFound();
        $this->deleteJson($this->url('addresses.destroy', [$theirs->public_id]))->assertNotFound();
        $this->order(['address_id' => $theirs->public_id])->assertJsonValidationErrors('address_id');
    }

    public function test_order_copies_the_saved_address_and_keeps_it_after_the_book_changes(): void
    {
        $this->signIn();
        $id = $this->postJson($this->url('addresses.store'), self::HOME)->json('address.id');
        $this->order(['address_id' => $id])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->assertSame($this->customer->id, $order->party_id);
        $this->assertStringContainsString('الملقا', $order->address);
        $this->assertStringContainsString('RRRA1234', $order->address);
        $this->assertEqualsWithDelta(46.6012345, $order->lng, 0.0000001);
        $this->assertSame('8228', $order->address_meta['building']);
        $this->assertSame('عمارة بيضاء، الدور الثاني', $order->address_meta['details']);

        $this->putJson($this->url('addresses.update', [$id]), ['district' => 'النرجس'] + self::HOME)->assertOk();
        $order->refresh();
        $this->assertStringContainsString('الملقا', $order->address);
        $this->assertSame('الملقا', $order->address_meta['district']);
    }

    public function test_guest_order_sends_the_address_fields_and_signed_in_new_address_is_saved_to_the_book(): void
    {
        $this->order(['addr' => self::HOME])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->assertStringContainsString('طريق أنس بن مالك', $order->address);
        $this->assertSame('RRRA1234', $order->address_meta['short_address']);
        $this->assertSame(0, PartyAddress::where('party_id', $order->party_id)->count()); // الضيف بلا دفتر

        $this->order(['addr' => ['label' => 'x', 'city' => 'الرياض']])->assertJsonValidationErrors('addr.district');

        $this->signIn();
        $this->order(['addr' => self::HOME])->assertCreated();
        $this->assertSame(1, $this->customer->deliveryAddresses()->count());
    }

    public function test_pickup_ignores_address_fields(): void
    {
        $this->postJson(route('store.order', $this->store->slug, false), ['name' => 'ضيف', 'phone' => '0559998877', 'fulfilment' => 'pickup', 'consent' => 1, 'addr' => ['label' => 'x'],
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertCreated();
        $order = OnlineOrder::latest('id')->first();
        $this->assertNull($order->address);
        $this->assertNull($order->address_meta);
    }

    public function test_checkout_shows_saved_address_cards_and_the_map_dialog_instead_of_text_fields(): void
    {
        $this->signIn();
        $this->postJson($this->url('addresses.store'), self::HOME)->assertCreated();
        $html = $this->get($this->url('checkout'))->assertOk()->getContent();
        $this->assertStringContainsString('id="addrList"', $html);
        $this->assertStringContainsString('id="addrDlg"', $html);
        $this->assertStringContainsString('RRRA1234', $html);
        foreach (['id="c-city"', 'id="c-addr"', 'id="locBtn"'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
        foreach (['name="short_address"', 'name="region"', 'name="city"', 'name="district"', 'name="building"', 'name="additional_number"', 'name="postal_code"', 'name="details"', 'data-ad-locate'] as $field) {
            $this->assertStringContainsString($field, $html);
        }
        // الدايلوج خارج نموذج الإتمام (لا نماذج متداخلة)
        $this->assertGreaterThan(strpos($html, '</form>'), strpos($html, 'id="addrDlg"'));
        // البحث يعرض قائمة نتائج يختار منها العميل (#84)، ومكتبة Places للاقتراحات
        \App\Models\PlatformSetting::put('maps', ['key' => \Illuminate\Support\Facades\Crypt::encryptString('AIzaTEST-local')]);
        $html = $this->get($this->url('checkout'))->assertOk()->getContent();
        $this->assertStringContainsString('data-ad-results hidden', $html);
        $this->assertStringContainsString("libraries: 'places'", $html);
    }

    public function test_account_page_has_orders_addresses_and_profile_tabs(): void
    {
        $this->signIn();
        $this->get($this->url('orders'))->assertOk()->assertSee('حسابي')->assertSee('عناويني')->assertSee('data-nav="addresses"', false)->assertSee('id="addresses"', false)->assertSee('id="addrDlg"', false);
        $this->get($this->url('show'))->assertOk()->assertSee('/orders#addresses', false);
    }

    public function test_national_address_lookup_fills_short_address_and_additional_number_from_the_pin(): void
    {
        // بلا مفتاح سُبل: لا شيء (تبقى تعبئة Google في المتصفح)
        $this->getJson(route('store.address-lookup', [$this->store->slug, 'lat' => 24.77, 'lng' => 46.64]))->assertOk()->assertJson(['address' => null]);
        $this->getJson(route('store.address-lookup', [$this->store->slug, 'lat' => 51.5, 'lng' => 0.1]))->assertUnprocessable();

        $admin = \App\Models\PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->put(route('admin.maps.update'), ['national_key' => 'spl-test-key-1234567890'])->assertSessionHasNoErrors();
        $this->assertTrue(\App\Support\SplAddress::enabled());
        $this->assertNull(\App\Models\PlatformSetting::get('maps')['key'] ?? null); // مفتاح Google لم يتغير
        \Illuminate\Support\Facades\Http::fake(['apina.address.gov.sa/*' => \Illuminate\Support\Facades\Http::response(['success' => true, 'Addresses' => [[
            'BuildingNumber' => '7938', 'Street' => 'الفتحي', 'District' => 'الدار البيضاء', 'City' => 'الرياض', 'PostCode' => '14519', 'AdditionalNumber' => '2836', 'RegionName' => 'الرياض', 'ShortAddress' => 'rdba7938',
        ]]])]);
        $this->signIn();
        $this->getJson(route('store.address-lookup', [$this->store->slug, 'lat' => 24.5512, 'lng' => 46.8611]))->assertOk()
            ->assertJsonPath('address.short_address', 'RDBA7938')->assertJsonPath('address.additional_number', '2836')->assertJsonPath('address.postal_code', '14519')->assertJsonPath('address.building', '7938');
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_contains($r->url(), 'api_key=spl-test-key-1234567890') && $r->header('api_key') === ['spl-test-key-1234567890'] && str_contains($r->url(), 'lat=24.5512'));
    }
}
