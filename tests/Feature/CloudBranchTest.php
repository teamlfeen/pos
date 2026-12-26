<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\User;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الفرع السحابي بلا محل (TAS-2866): لا عنوان ولا موقع، ولا استلام منه، وفواتيره بعنوان المنشأة */
class CloudBranchTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Branch $cloud; // فرع الصندوق المفتوح بعد تحويله سحابيًا

    private Branch $shop;

    private Location $shopLoc;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->owner->establishment->update(['address' => ['building_number' => '1111', 'street' => 'شارع المنشأة', 'district' => 'العليا', 'city' => 'الرياض', 'postal_code' => '12211']]);
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->cloud = $this->register->branch;
        $this->cloud->update(['address' => ['building_number' => '2222', 'street' => 'شارع الفرع', 'city' => 'جدة'], 'map_url' => '24.7, 46.6']);
        $this->cloud->update(['site_type' => 'cloud']);
        $this->shop = Branch::create(['establishment_id' => $this->owner->establishment_id, 'code' => 'SHP', 'name' => 'محل الشمال', 'is_active' => true, 'address' => ['street' => 'شارع المحل', 'city' => 'الدمام']]);
        $this->shopLoc = Location::create(['branch_id' => $this->shop->id, 'type' => 'showroom', 'code' => 'SH9', 'name' => 'معرض المحل']);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $this->product->update(['price' => 40, 'tax_rate_id' => null, 'vat_rate' => null]);
        foreach ([$this->register->location_id => 10, $this->shopLoc->id => 5] as $loc => $q) {
            DB::table('stock_levels')->updateOrInsert(['location_id' => $loc, 'product_id' => $this->product->id], ['quantity' => $q]);
        }
    }

    private function store(string $source): OnlineStore
    {
        return OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->cloud->id, 'location_id' => $this->register->location_id,
            'slug' => 'cloud-'.$source, 'name' => 'متجر سحابي', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'stock_source' => $source]);
    }

    private function order(OnlineStore $store, string $fulfilment, array $extra = [])
    {
        return $this->postJson(route('store.order', $store->slug), [
            'name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => $fulfilment, 'consent' => 1, 'address' => 'حي النرجس، شارع 5',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ] + $extra);
    }

    public function test_cloud_branch_has_no_address_or_map_and_uses_the_establishment_address(): void
    {
        $b = $this->cloud->fresh();
        $this->assertTrue($b->isCloud());
        $this->assertNull($b->address);
        $this->assertNull($b->map_url);
        $this->assertNull($b->lat);
        $this->assertNull($b->directionsUrl());
        $this->assertFalse($b->hasOwnAddress());
        $this->assertSame('الرياض', $b->sellerAddress()['city']);
        $this->assertSame('cloud', $b->formValues()['site_type']);

        // من النافذة: فرع سحابي جديد، وعنوانه المرسَل يُهمل
        $this->actingAs($this->owner)->post(route('manage.store', 'branch'), ['code' => 'WEB', 'name' => 'المتجر الرقمي', 'site_type' => 'cloud', 'is_active' => 1, 'address' => ['city' => 'مكة']])->assertRedirect()->assertSessionHasNoErrors();
        $web = Branch::where('code', 'WEB')->firstOrFail();
        $this->assertTrue($web->isCloud());
        $this->assertNull($web->address);
        $this->post(route('manage.store', 'branch'), ['code' => 'BAD', 'name' => 'خطأ', 'site_type' => 'kiosk'])->assertSessionHasErrors('site_type');

        // الفرع القديم بلا نوع يبقى محلًا، ويعود محلًا بعنوانه
        $this->put(route('manage.update', ['branch', $web->id]), ['code' => 'WEB', 'name' => 'المتجر الرقمي', 'site_type' => 'store', 'is_active' => 1, 'address' => ['city' => 'مكة']])->assertSessionHasNoErrors();
        $this->assertSame('مكة', $web->fresh()->sellerAddress()['city']);
        $this->assertSame('store', $this->shop->fresh()->site_type);

        $this->get(route('branches.index'))->assertOk()->assertSee('data-branch-channels="menu"', false); // المحل الذي صار بلا مقر يبقى بمنيوه (TAS-3866)

        // الأنواع الفعلية (#108): مستودع ومركز صيانة لهما عنوان، وليسا سحابيين، ويظهر النوع في القائمة (مركز الصيانة لسوبر ماركت يحتاج الورشة مختارة)
        $this->owner->establishment->update(['addons' => array_keys(Addons::ALL)]);
        foreach (['warehouse' => 'مستودع', 'service_center' => 'مركز صيانة'] as $type => $label) {
            $this->post(route('manage.store', 'branch'), ['code' => strtoupper(substr($type, 0, 3)), 'name' => 'فرع '.$label, 'site_type' => $type, 'is_active' => 1, 'address' => ['city' => 'جدة']])->assertSessionHasNoErrors();
            $b = Branch::where('name', 'فرع '.$label)->firstOrFail();
            $this->assertSame([$type, false, 'جدة'], [$b->site_type, $b->isCloud(), $b->sellerAddress()['city']]);
        }
        $this->get(route('branches.index'))->assertOk()->assertSee('data-site-type="service_center"', false)->assertSee('مركز صيانة');
        $this->get(route('branches.index'))->assertSee('<option value="showroom">معرض</option>', false)->assertSee('data-when="site_type!=cloud"', false);
        $this->withHeader('X-Peek', '1')->get(route('branches.show', $this->cloud))->assertOk()->assertSee('فرع بلا محل: عنوان المنشأة')->assertDontSee('data-btab="property"', false);
    }

    public function test_store_on_a_cloud_branch_with_its_own_stock_offers_no_pickup(): void
    {
        $store = $this->store('location');
        $this->assertFalse($store->offersPickup());
        $this->assertSame([], $store->pickupBranches([$this->product->id]));

        $this->get(route('store.checkout', $store->slug))->assertOk()->assertDontSee('value="pickup"', false)->assertSee('value="delivery"', false);
        $this->get(route('store.product', [$store->slug, $this->product->public_id]))->assertOk()->assertDontSee('id="pickupRow"', false);
        $this->assertTrue($store->fresh()->pickup); // الإعداد المحفوظ لا يتغير

        $this->order($store, 'pickup')->assertStatus(422)->assertJsonValidationErrors('fulfilment');
        $this->order($store, 'delivery')->assertCreated();
        $this->assertSame(1, OnlineOrder::count());
    }

    public function test_pickup_and_branch_locations_list_only_branches_with_premises(): void
    {
        $store = $this->store('all');
        $this->assertTrue($store->offersPickup());
        $pickup = array_column($store->pickupBranches([$this->product->id]), 'id');
        $this->assertContains($this->shop->id, $pickup);
        $this->assertNotContains($this->cloud->id, $pickup);
        $locations = array_column($store->locations(), 'id');
        $this->assertContains($this->shop->id, $locations);
        $this->assertNotContains($this->cloud->id, $locations);
        $this->get(route('store.branches', $store->slug))->assertOk()->assertSee('محل الشمال')->assertDontSee('شارع الفرع');

        // الاستلام يحتاج فرعًا له محل، ولا يُقبل الفرع السحابي
        $this->order($store, 'pickup')->assertStatus(422)->assertJsonValidationErrors('pickup_branch_id');
        $this->order($store, 'pickup', ['pickup_branch_id' => $this->cloud->id])->assertStatus(422)->assertJsonValidationErrors('pickup_branch_id');
        $order = OnlineOrder::where('number', $this->order($store, 'pickup', ['pickup_branch_id' => $this->shop->id])->assertCreated()->json('number'))->firstOrFail();
        $this->assertSame($this->shopLoc->id, $order->location_id);
    }

    public function test_sale_at_a_cloud_register_prints_the_establishment_address_and_shows_in_reports(): void
    {
        DB::table('stock_levels')->where('location_id', $this->register->location_id)->update(['quantity' => 50]);
        $this->actingAs(User::where('email', 'cashier@lfeen.test')->first())->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 500]],
        ])->assertSuccessful();
        $invoice = Invoice::where('kind', 'sale')->latest('id')->firstOrFail();
        $this->assertSame($this->cloud->id, $invoice->branch_id);

        $this->actingAs($this->owner);
        foreach (['a4', 'thermal'] as $format) {
            $this->get(route('invoices.print', [$invoice, 'format' => $format]))->assertOk()->assertSee('شارع المنشأة')->assertDontSee('شارع الفرع');
        }
        $q = ['from' => now()->subDay()->toDateString(), 'to' => now()->toDateString()];
        $this->get(route('reports.show', ['sales-by-branch'] + $q))->assertOk()->assertSee($this->cloud->name);
    }

    /** طلب حسن #72: متجر سحابي بلا استلام لا يعرض «مواقع الفروع» ولا صفحتها، ومع الاستلام من محل أو بفرع له محل تظهر */
    public function test_cloud_store_hides_branch_locations(): void
    {
        PlatformSetting::put('maps', ['key' => Crypt::encryptString('test-key')]);
        $store = $this->store('location');
        $store->update(['pickup' => false]);
        $this->get(route('store.show', $store->slug))->assertOk()->assertDontSee('data-branches-link', false);
        $this->get(route('store.branches', $store->slug))->assertNotFound();

        $store->update(['pickup' => true, 'stock_source' => 'all']);
        $this->get(route('store.branches', $store->slug))->assertOk()->assertSee('محل الشمال');

        $store->update(['pickup' => false]);
        $this->cloud->update(['site_type' => 'store']);
        $this->get(route('store.show', $store->slug))->assertOk()->assertSee('data-branches-link', false);
        $this->get(route('store.branches', $store->slug))->assertOk();
    }
}
