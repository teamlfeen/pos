<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductProof;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * صفحة المنتج والعرض السريع (TAS-2842): المعرض بالتكبير وملء الشاشة، و«تم شراؤه N مرة» و«اشترى ح*** منذ…» بلا بيانات شخصية،
 * و«اكسب N نقطة ولاء»، وتقسيط تابي وتمارا حين تكونان متاحتين، وشارة التقييم العائمة — وكل عنصر يتحكم فيه التاجر من «تصميم المتجر ← صفحة المنتج».
 */
class StoreProductProofTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'proof-shop', 'name' => 'متجر الإثبات', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->orderBy('id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
        foreach (DB::table('stock_levels')->where('product_id', $this->product->id)->pluck('location_id') as $loc) {
            DB::table('stock_levels')->where('location_id', $loc)->where('product_id', $this->product->id)->update(['quantity' => 50]);
        }
    }

    private function page(): string
    {
        return $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()->getContent();
    }

    private function quick(): array
    {
        return $this->getJson(route('store.quick', [$this->store->slug, $this->product->public_id]))->assertOk()->json();
    }

    private function design(array $pdp)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'tab' => 'product', 'pdp_form' => 1, 'pdp' => $pdp]);
    }

    private function sell(int $qty, ?Party $party = null): void
    {
        $this->actingAs($this->owner)->postJson(route('pos.store'), array_filter(['cash_register_id' => $this->register->id, 'party_id' => $party?->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]], 'payments' => [['method' => 'cash', 'amount' => 100 * $qty]]]))->assertCreated();
        auth()->logout();
    }

    public function test_defaults_show_everything_with_gallery_zoom_and_fullscreen(): void
    {
        $d = $this->store->designed()['pdp'];
        $this->assertSame(array_fill_keys(array_keys(OnlineStore::PDP_SHOW), true), array_intersect_key($d, OnlineStore::PDP_SHOW));
        $this->assertSame([10, 7], [$d['sold_min'], $d['last_days']]);

        $html = $this->page();
        $this->assertStringContainsString('id="mainBox"', $html);
        $this->assertStringContainsString('data-zoom', $html);
        $this->assertStringContainsString('id="lbDlg"', $html);
        $this->assertStringContainsString('id="lbOpen"', $html);
        $this->assertStringContainsString('window.Proof', $html);
        // كل العناصر موقوفة: لا شيء من الإثبات
        $this->design(['zoom' => 1, 'lightbox' => 1])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('data-parts=', $this->page());
    }

    public function test_sold_count_and_last_buyer_with_only_the_first_letter_of_the_name(): void
    {
        $party = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->where('name', 'not like', 'عميل%')->whereNotNull('phone')->orderBy('id')->firstOrFail();
        $this->sell(4, $party);
        $this->sell(8, $party);

        $html = $this->page();
        $this->assertStringContainsString('data-proof-sold', $html);
        $this->assertStringContainsString('تم شراؤه 12 مرة', $html);
        $mask = mb_substr($party->name, 0, 1).'***';
        $this->assertStringContainsString('اشترى <bdi>'.$mask.'</bdi> هذا المنتج منذ', $html);
        // لا اسم كامل ولا جوال
        $this->assertStringNotContainsString(e($party->name), \Illuminate\Support\Str::betweenFirst($html, 'data-proof', '</div>'));
        $this->assertStringNotContainsString($party->phone, $html);

        // الحد الأدنى للمبيعات، وإيقاف آخر شراء
        $this->design(['sold' => 1, 'last_buy' => 0, 'sold_min' => 25, 'last_days' => 3])->assertSessionHasNoErrors();
        $d = $this->store->fresh()->designed()['pdp'];
        $this->assertSame([25, 3, false, true], [$d['sold_min'], $d['last_days'], $d['last_buy'], $d['zoom'] === false]);
        $html = $this->page();
        $this->assertStringNotContainsString('data-proof-sold', $html);
        $this->assertStringNotContainsString('data-proof-last', $html);
    }

    public function test_last_buy_respects_the_period_and_hides_walk_in_names(): void
    {
        $this->sell(1);
        $this->assertNotNull($last = ProductProof::last($this->owner->establishment_id, [$this->product->id], 7));
        $this->assertNull($last['name'], 'بلا عميل يظهر «أحد العملاء»');
        $this->assertStringContainsString('اشترى أحد العملاء هذا المنتج', $this->page());

        DB::table('invoices')->where('establishment_id', $this->owner->establishment_id)->update(['issued_at' => now()->subDays(5)]);
        $this->assertNotNull(ProductProof::last($this->owner->establishment_id, [$this->product->id], 7));
        $this->assertNull(ProductProof::last($this->owner->establishment_id, [$this->product->id], 3));
        $this->assertNull(ProductProof::mask('عميل نقدي'));
        $this->assertSame('S***', ProductProof::mask('sara'));
        $this->assertSame('ا***', ProductProof::mask('احمد'));

        // BUG-4385: بالإنجليزية يُعرض «ا***» معكوسًا «***ا» فيُقرأ «***I»، فالاسم غير اللاتيني يصير «A customer»
        app()->setLocale('en');
        $this->assertNull(ProductProof::mask('احمد'));
        $this->assertSame('S***', ProductProof::mask('sara'));
        app()->setLocale('ar');
    }

    public function test_loyalty_points_from_the_running_program(): void
    {
        $this->actingAs($this->owner)->put(route('loyalty.update'), ['enabled' => 1, 'earn_rate' => 2, 'point_value' => 0.05, 'min_redeem' => 50, 'max_redeem_pct' => 50, 'expiry_months' => 12])->assertSessionHasNoErrors();
        $html = $this->page();
        $this->assertStringContainsString('data-proof-loyalty>', $html);
        $this->assertStringContainsString('data-rate="2"', $html);
        $this->assertStringContainsString('>+200</b>', $html);

        $this->design(['loyalty' => 0]);
        $this->assertStringNotContainsString('data-proof-loyalty>', $this->page());
    }

    public function test_a_remote_service_page_promises_neither_pickup_nor_pay_on_collection(): void
    {
        // BUG-4387: خدمة تسليمها «جلسة عن بُعد» — الإتمام بلا استلام ولا دفع عند الاستلام، فالصفحة كذلك
        $this->assertStringContainsString('الاستلام من الفرع الذي تختاره', $this->page());
        $this->product->update(['type' => 'service', 'order_form' => ['fields' => [], 'extras' => [], 'settings' => ['delivery' => 'online']]]);
        $this->assertSame('online', \App\Services\OrderForms::of($this->product->fresh())['settings']['delivery']);
        $html = $this->page();
        $this->assertStringContainsString('data-remote-service', $html);
        $this->assertStringNotContainsString('الاستلام من الفرع الذي تختاره', $html);
        $this->assertStringNotContainsString('الدفع عند الاستلام: نقدًا أو بالشبكة', $html);
    }

    public function test_installment_boxes_only_for_enabled_tabby_and_tamara(): void
    {
        $this->store->update(['addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->assertStringNotContainsString('data-proof-bnpl=', $this->page());

        $this->store->update(['addons' => ['store_online_payment', 'store_bnpl']]);
        $html = $this->page();
        $this->assertStringContainsString('data-proof-bnpl="tabby"', $html);
        $this->assertStringContainsString('data-proof-bnpl="tamara"', $html);
        // كل مزوّد بعدد دفعاته كما في الإتمام: تابي 4 بـ 25، وتمارا 3 بـ 33.33 (BUG-4387)
        $this->assertStringContainsString('<span data-proof-part data-parts="4">25.00</span>', $html);
        $this->assertStringContainsString('<span data-proof-part data-parts="3">33.33</span>', $html);
        $this->assertStringContainsString('قسّمها على 4 دفعات', $html);
        $this->assertStringContainsString('قسّمها على 3 دفعات', $html);

        // تمارا موقوفة في المتجر: تابي وحدها
        $this->store->update(['payment_settings' => ['tamara' => ['on' => false]]]);
        $html = $this->page();
        $this->assertStringContainsString('data-proof-bnpl="tabby"', $html);
        $this->assertStringNotContainsString('data-proof-bnpl="tamara"', $html);

        $this->design(['installments' => 0]);
        $this->assertStringNotContainsString('data-proof-bnpl=', $this->page());
    }

    public function test_floating_rating_badge_and_stock_status_follow_the_merchant(): void
    {
        $this->product->update(['rating_avg' => 4.5, 'rating_count' => 3]);
        foreach ([5, 4, 5] as $i => $stars) {
            $number = $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '055111223'.$i, 'fulfilment' => 'pickup', 'consent' => 1,
                'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertCreated()->json('number');
            $order = OnlineOrder::where('number', $number)->firstOrFail();
            DB::table('product_reviews')->insert(['public_id' => 'rv'.$i.'xxxxxxxx', 'establishment_id' => $this->owner->establishment_id, 'online_store_id' => $this->store->id, 'product_id' => $this->product->id,
                'online_order_id' => $order->id, 'online_order_item_id' => $order->items()->value('id'), 'author' => 'سارة', 'rating' => $stars, 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        }
        $html = $this->page();
        $this->assertStringContainsString('data-rate-float', $html);
        $this->assertSame(['avg' => 4.5, 'count' => 3], array_intersect_key($this->quick()['rating'], ['avg' => 1, 'count' => 1]));

        $this->design(['float_rating' => 0, 'stock' => 0, 'zoom' => 0, 'lightbox' => 0]);
        $html = $this->page();
        $this->assertStringNotContainsString('data-rate-float', $html);
        $this->assertStringNotContainsString('id="lbOpen"', $html);
        $this->assertStringNotContainsString(' data-zoom', $html);
        $this->assertStringContainsString('STOCK = false', $html);
        $q = $this->quick();
        $this->assertNull($q['rating']);
        $this->assertSame([false, false, false], [$q['zoom'], $q['lightbox'], $q['stock_status']]);
    }

    public function test_quick_view_carries_the_same_elements(): void
    {
        $this->sell(12);
        $q = $this->quick();
        $this->assertSame($this->product->public_id, $q['pid']);
        $this->assertStringContainsString('تم شراؤه 12 مرة', $q['proof_html']);
        $this->assertStringContainsString('data-proof-last', $q['proof_html']);
        $this->assertTrue($q['zoom']);
        $this->assertTrue($q['lightbox']);
        // صفحة فيها بطاقات بالعرض السريع تحمل المعرض بملء الشاشة أيضًا
        $this->assertStringContainsString('id="lbDlg"', $this->get(route('store.products', [$this->store->slug]))->assertOk()->getContent());
    }

    public function test_running_promotion_keeps_the_page_offer_with_price_and_name(): void
    {
        // كان سعر العرض الرقمي للبطاقات (TAS-2841) يغلب {price, name} فيظهر السعر NaN في الصفحة والعرض السريع
        \App\Models\Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'خصم الصيف', 'type' => 'percent', 'value' => 20, 'scope' => 'products', 'product_ids' => [$this->product->id], 'is_active' => true]);
        $res = $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk();
        $this->assertSame(['price' => 80.0, 'name' => 'خصم الصيف'], $res->viewData('selected')['offer']);
        $this->assertSame(['price' => 80, 'name' => 'خصم الصيف'], $this->quick()['variants'][0]['offer']);
    }

    /** TAS-2976: «خصم لفترة محدودة» على البطاقة للعرض الذي له تاريخ انتهاء فقط، ويُخفى من تصميم البطاقة */
    public function test_limited_time_badge_only_for_offers_with_an_end_date(): void
    {
        $promo = \App\Models\Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'خصم دائم', 'type' => 'percent', 'value' => 10, 'scope' => 'all', 'is_active' => true]);
        $home = fn () => $this->get('/s/'.$this->store->slug)->assertOk();
        $home()->assertSee('data-badge="sale"', false)->assertDontSee('data-badge="limited"', false);

        $promo->update(['ends_at' => now()->addDays(3)]);
        $home()->assertSee('data-badge="limited"', false)->assertSee('خصم لفترة محدودة');

        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['ls_form' => 1, 'ls' => ['card' => ['badge_limited' => 0, 'badge_sale' => 1]]])->assertSessionHasNoErrors();
        $home()->assertDontSee('data-badge="limited"', false);
    }

    public function test_english_interface(): void
    {
        $this->sell(12);
        $this->get(route('store.product', [$this->store->slug, $this->product->public_id, 'lang' => 'en']))->assertRedirect();
        $html = $this->page();
        $this->assertStringContainsString('Bought 12 times', $html);
    }
}
