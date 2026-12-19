<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Location;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\TransferRequest;
use App\Models\User;
use App\Support\Navigation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تحويل المخزون وطلباته لا يظهران لمنشأة ليس لها إلا موقع فعلي واحد، والفروع السحابية لا تُحسب (TAS-3532) */
class StockSitesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $main;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->main = Branch::where('establishment_id', $this->owner->establishment_id)->orderBy('id')->first();
    }

    /** يبقى المحل الأول وحده (بصالته ومخزنه)، والفروع الأخرى سحابية، ولا تحويلات مفتوحة */
    private function singleSite(): void
    {
        Branch::where('establishment_id', $this->owner->establishment_id)->whereKeyNot($this->main->id)->update(['site_type' => 'cloud']);
        $this->assertGreaterThan(1, $this->main->locations()->where('is_active', true)->count());
        StockTransfer::where('establishment_id', $this->owner->establishment_id)->whereIn('status', ['draft', 'sent'])->update(['status' => 'received']);
        TransferRequest::where('establishment_id', $this->owner->establishment_id)->whereIn('status', ['pending', 'sent'])->update(['status' => 'received']);
    }

    private function navRoutes(): array
    {
        request()->attributes->remove('stock-sites.'.$this->owner->establishment_id); // تُحسب مرة لكل طلب
        return collect(Navigation::groups($this->owner->fresh(), false))->flatten(1)
            ->filter(fn ($i) => $i[0] && ($i[3] ?? false))->pluck(0)->all();
    }

    public function test_several_physical_sites_show_transfers(): void
    {
        $this->assertContains('transfers.index', $this->navRoutes());
        $this->assertContains('transfer-requests.index', $this->navRoutes());
        $this->actingAs($this->owner)->get(route('transfers.index'))->assertOk();
        $this->actingAs($this->owner)->get(route('transfer-requests.index'))->assertOk();
    }

    public function test_one_physical_site_with_cloud_branches_hides_transfers(): void
    {
        $this->singleSite();

        $this->assertNotContains('transfers.index', $this->navRoutes());
        $this->assertNotContains('transfer-requests.index', $this->navRoutes());
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertDontSee(route('transfers.index'), false)->assertDontSee(route('transfer-requests.index'), false);
        // تطبيق التاجر يقرأ القائمة نفسها
        \Laravel\Sanctum\Sanctum::actingAs($this->owner->fresh());
        $menu = $this->getJson('/api/v1/merchant/menu')->assertOk()->getContent();
        $this->assertStringNotContainsString('\\/transfers"', $menu);
        $this->assertStringNotContainsString('\\/transfer-requests', $menu);
        $this->assertStringContainsString('\\/account-transfers', $menu);

        // المسار المباشر يحوّل برسالة توضح متى تظهر
        foreach ([route('transfers.index'), route('transfer-requests.index'), route('transfer-requests.create')] as $url) {
            $this->actingAs($this->owner)->get($url)->assertRedirect(route('branches.index'))
                ->assertSessionHas('warning', fn ($m) => str_contains($m, 'الفروع السحابية لا تُحسب'));
        }
        $this->actingAs($this->owner)->postJson(route('transfers.store'), [])->assertForbidden();
    }

    public function test_roles_editor_hides_transfer_pages_but_keeps_saved_permissions(): void
    {
        $this->singleSite();
        $html = $this->actingAs($this->owner)->get(route('roles.index'))->assertOk()->getContent();
        $tree = substr($html, strpos($html, 'data-perm-tree'));
        $this->assertStringNotContainsString('data-search="'.__('تحويل المخزون'), $tree);
        $this->assertStringNotContainsString('data-search="'.__('طلبات التحويل'), $tree);
        // تُرسل مع النموذج دون عرض، فتبقى للدور إذا أُضيف فرع لاحقًا
        $this->assertMatchesRegularExpression('/data-perm-kept>.*value="transfers\.view"/s', $tree);
    }

    public function test_second_physical_site_shows_transfers_again(): void
    {
        $this->singleSite();
        $this->assertNotContains('transfers.index', $this->navRoutes());

        // موقع إضافي داخل الفرع نفسه لا يكفي: التحويل بين الفروع
        Location::create(['branch_id' => $this->main->id, 'type' => 'warehouse', 'code' => 'WH-IN', 'name' => 'مخزن خلفي', 'is_sellable' => false, 'is_active' => true]);
        $this->assertNotContains('transfers.index', $this->navRoutes());

        $wh = Branch::create(['establishment_id' => $this->owner->establishment_id, 'code' => 'WH2', 'name' => 'مستودع الدمام', 'site_type' => 'warehouse']);
        Location::create(['branch_id' => $wh->id, 'type' => 'warehouse', 'code' => 'WH2-1', 'name' => 'مستودع الدمام', 'is_sellable' => false, 'is_active' => true]);
        $this->assertContains('transfers.index', $this->navRoutes());
        $this->actingAs($this->owner)->get(route('transfers.index'))->assertOk();
    }

    /** مسار التاجر كما في الرسالة: «+ فرع» من نوع مستودع يأخذ موقعًا افتراضيًا فيظهر التحويل فورًا، والسحابي لا يأخذ موقعًا */
    public function test_branch_added_from_the_form_gets_a_stock_location_and_shows_transfers(): void
    {
        $this->singleSite();
        $this->actingAs($this->owner)->get(route('transfers.index'))->assertRedirect(route('branches.index'));

        $this->post(route('manage.store', 'branch'), ['code' => 'WEB2', 'name' => 'متجر رقمي', 'site_type' => 'cloud', 'is_active' => 1])->assertSessionHasNoErrors();
        $cloud = Branch::where('establishment_id', $this->owner->establishment_id)->where('code', 'WEB2')->first();
        $this->assertSame(0, $cloud->locations()->count());
        $this->assertNotContains('transfers.index', $this->navRoutes());

        $this->post(route('manage.store', 'branch'), ['code' => 'WQA', 'name' => 'مستودع جدة', 'site_type' => 'warehouse', 'is_active' => 1])->assertSessionHasNoErrors();
        $wh = Branch::where('establishment_id', $this->owner->establishment_id)->where('code', 'WQA')->first();
        $this->assertSame(['warehouse'], $wh->locations()->pluck('type')->all());
        $this->assertContains('transfers.index', $this->navRoutes());
        $this->get(route('transfers.index'))->assertOk();

        // سحابي صار محلًا: يأخذ معرضًا
        $this->put(route('manage.update', ['branch', $cloud->id]), ['code' => 'WEB2', 'name' => 'متجر رقمي', 'site_type' => 'store', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['showroom'], $cloud->locations()->pluck('type')->all());
    }

    public function test_online_order_on_one_site_does_not_suggest_a_stock_transfer(): void
    {
        $this->singleSite();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        [$shop, $back] = $this->main->locations()->where('is_active', true)->orderBy('id')->limit(2)->get()->all();
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->main->id, 'location_id' => $shop->id,
            'slug' => 't3532-shop', 'name' => 'متجر الفرع الواحد', 'is_active' => true, 'pickup' => true, 'stock_source' => 'branch']);
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
        $product->update(['price' => 40, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->where('product_id', $product->id)->update(['quantity' => 0]);
        foreach ([$shop->id => 2, $back->id => 3] as $loc => $q) {
            DB::table('stock_levels')->updateOrInsert(['location_id' => $loc, 'product_id' => $product->id], ['quantity' => $q]);
        }
        $number = $this->postJson(route('store.order', $store->slug), ['name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $product->id, 'quantity' => 4]]])->assertCreated()->json('number');
        $order = OnlineOrder::where('number', $number)->firstOrFail();
        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'accept']))->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->post(route('online-orders.action', [$order, 'ready']))
            ->assertSessionHasErrors(['items' => '«'.$product->label().'»: المتوفر 3 فقط. حوّل الطلب إلى موقع يغطيه.']);
        $this->actingAs($this->owner)->get(route('online-orders.show', $order))->assertOk()
            ->assertSee('صنف واحد لا يكفي رصيده هنا')->assertSee('حوّل الطلب إلى موقع يغطيه.')->assertDontSee(route('transfers.index'), false);
    }

    public function test_open_transfer_request_keeps_the_screen_reachable(): void
    {
        $this->singleSite();
        // طلب مفتوح من فرع صار سحابيًا: يبقى ظاهرًا حتى يُصرف أو يُرفض
        $other = Branch::where('establishment_id', $this->owner->establishment_id)->whereKeyNot($this->main->id)->first();
        $to = $this->main->locations()->orderBy('id')->value('id');
        TransferRequest::create(['establishment_id' => $this->owner->establishment_id, 'number' => 'TRQ-T3532', 'from_location_id' => Location::withTrashed()->where('branch_id', $other->id)->value('id'),
            'to_location_id' => $to, 'from_branch_id' => $other->id, 'to_branch_id' => $this->main->id, 'requested_by' => $this->owner->id]);
        $this->assertContains('transfer-requests.index', $this->navRoutes());
        $this->actingAs($this->owner)->get(route('transfer-requests.index'))->assertOk();
    }
}
