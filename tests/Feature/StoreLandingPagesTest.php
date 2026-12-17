<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Influencer;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StorePage;
use App\Models\StoreSubscriber;
use App\Models\User;
use App\Services\StoreLanding;
use App\Services\StorePageBlocks;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * صفحات الهبوط (TAS-2977): قوالب العروض والإطلاق والمناسبات وجمع الأرقام، وكتل العدّاد والآراء وزر الشراء الثابت
 * والاشتراك بالجوال، وإخفاء رأس المتجر وتذييله، والرابط القصير بمؤثره، وإحصاءات الزيارات والنقرات والطلبات.
 */
class StoreLandingPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        DB::table('stock_levels')->update(['quantity' => 500]);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'landing-shop', 'name' => 'متجر الهبوط', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        $this->product = Product::where('type', 'stock')->where('is_active', true)->whereNull('parent_id')->where('has_variants', false)->whereDoesntHave('units')->whereDoesntHave('branchPrices')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $register->location_id)->pluck('product_id'))->firstOrFail();
    }

    private function create(string $template, array $over = []): StorePage
    {
        $this->actingAs($this->owner)->post(route('online-stores.pages.store', $this->store), $over + ['title' => 'عرض الشتاء', 'title_en' => 'Winter offer', 'template' => $template, 'is_active' => 1])
            ->assertRedirect();
        auth()->logout();

        return $this->store->pages()->reorder()->latest('id')->firstOrFail();
    }

    private function saveBlocks(StorePage $page, array $blocks, array $over = []): StorePage
    {
        $this->actingAs($this->owner)->put(route('online-stores.pages.update', [$this->store, $page]), $over + ['title' => $page->title, 'is_active' => 1, 'blocks' => json_encode($blocks)])
            ->assertRedirect()->assertSessionHasNoErrors();
        auth()->logout();

        return $page->fresh();
    }

    public function test_landing_templates_start_without_the_store_chrome_and_with_a_short_code(): void
    {
        foreach (['offer', 'launch', 'ramadan', 'eid', 'national_day', 'leads'] as $tpl) {
            $page = $this->create($tpl);
            $this->assertTrue($page->hide_chrome, $tpl);
            $this->assertMatchesRegularExpression('/^[a-z2-9]{6}$/', $page->code);
            $this->assertNotEmpty($page->blocks);
        }
        $this->assertSame(['hero', 'countdown', 'products', 'testimonials', 'faq', 'cta'], array_column($this->store->pages()->where('template', 'offer')->first()->blocks, 'type'));
        $this->assertContains('subscribe', array_column($this->store->pages()->where('template', 'leads')->first()->blocks, 'type'));
        $this->assertContains('sticky_buy', array_column($this->store->pages()->where('template', 'launch')->first()->blocks, 'type'));
        $this->assertFalse($this->create('about')->hide_chrome);
        $this->assertSame(7, $this->store->pages()->pluck('code')->unique()->count());

        // الصفحة بلا رأس: الشعار والسلة فقط، ولا تذييل
        $offer = $this->store->pages()->where('template', 'offer')->first();
        $html = $this->get($offer->url($this->store))->assertOk()->assertSee('data-bare', false)->assertSee('data-countdown=', false)->getContent();
        $this->assertStringNotContainsString('data-menu-open aria-label', $html);
        $this->assertStringNotContainsString('data-fav-link', $html);
        $this->assertStringNotContainsString('<footer', $html);
        $this->get($this->store->pages()->where('template', 'about')->first()->url($this->store))->assertOk()->assertDontSee('data-bare', false);
    }

    public function test_new_blocks_are_normalised(): void
    {
        $b = StorePageBlocks::normalize([
            ['type' => 'countdown', 'title' => 'ينتهي', 'ends_at' => '2030-01-02T21:30:59', 'after' => 'bogus'],
            ['type' => 'countdown', 'ends_at' => 'not a date', 'after' => 'hide'],
            ['type' => 'testimonials', 'source' => 'reviews', 'limit' => 7, 'items' => [['text' => 'ممتاز', 'rating' => 9], ['name' => 'بلا نص'], ['text' => 'جيد', 'rating' => 4]]],
            ['type' => 'sticky_buy', 'product' => '<script>', 'button' => 'اشترِ'],
            ['type' => 'subscribe', 'title' => 'اشترك', 'done' => 'شكرًا'],
            ['type' => 'products', 'source' => 'offers'],
        ]);
        $this->assertSame('2030-01-02T21:30', $b[0]['ends_at']);
        $this->assertSame('message', $b[0]['after']);
        $this->assertSame('center', $b[0]['style']['align']);
        $this->assertNull($b[1]['ends_at']);
        $this->assertSame('hide', $b[1]['after']);
        $this->assertSame(3, $b[2]['limit']);
        $this->assertSame([5, 4], array_column($b[2]['items'], 'rating'));
        $this->assertNull($b[3]['product']);
        $this->assertSame('شكرًا', $b[4]['done']);
        $this->assertSame('offers', $b[5]['source']);
        // الموعد بتوقيت الرياض
        $this->assertSame(\Illuminate\Support\Carbon::parse('2030-01-02 18:30', 'UTC')->timestamp, StorePageBlocks::endsAt($b[0]));
    }

    public function test_countdown_shows_its_end_message_or_disappears_after_the_end(): void
    {
        // منتصف دقيقة: الموعد يُقص إلى الدقيقة، فعند الثانية صفر يبقى يومان كاملان فيظهر 02 بدل 01
        $this->travelTo(now()->startOfMinute()->addSeconds(30));
        $page = $this->create('blank');
        $future = now('Asia/Riyadh')->addDays(2)->format('Y-m-d\TH:i');
        $past = now('Asia/Riyadh')->subHour()->format('Y-m-d\TH:i');
        $page = $this->saveBlocks($page, [
            ['type' => 'countdown', 'title' => 'العدّاد الأول', 'ends_at' => $future],
            ['type' => 'countdown', 'title' => 'انتهى برسالة', 'ends_at' => $past, 'ended' => 'انتهى عرضنا', 'after' => 'message'],
            ['type' => 'countdown', 'title' => 'انتهى ويختفي', 'ends_at' => $past, 'after' => 'hide'],
            ['type' => 'countdown', 'title' => 'بلا موعد'],
        ]);
        $this->get($page->url($this->store))->assertOk()
            ->assertSee('العدّاد الأول')->assertSee('data-cd="d">01', false)
            ->assertSee('انتهى برسالة')->assertSee('انتهى عرضنا')
            ->assertDontSee('انتهى ويختفي')->assertDontSee('بلا موعد');
    }

    public function test_sticky_buy_and_testimonials_render_from_the_catalog_and_reviews(): void
    {
        $page = $this->create('blank');
        $page = $this->saveBlocks($page, [
            ['type' => 'testimonials', 'title' => 'آراء يدوية', 'items' => [['text' => 'خدمة رائعة', 'name' => 'ريم', 'rating' => 4]]],
            ['type' => 'testimonials', 'title' => 'من التقييمات', 'source' => 'reviews'],
            ['type' => 'sticky_buy', 'product' => $this->product->public_id, 'text' => 'متوفر الآن', 'button' => 'اطلبه'],
        ]);
        $html = $this->get($page->url($this->store))->assertOk()->assertSee('خدمة رائعة')->assertSee('data-sticky-buy', false)
            ->assertSee('data-add="'.$this->product->id.'"', false)->assertSee('اطلبه')->assertDontSee('من التقييمات')->getContent();
        $this->assertSame(1, substr_count($html, 'data-testimonial'));

        // تقييم منشور بخمس نجوم يظهر باسم مختصر، والتقييم المنخفض لا يظهر
        $number = $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '+966 55 111 2233', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertCreated()->json('number');
        $order = OnlineOrder::where('number', $number)->firstOrFail();
        foreach ([[5, 'أفضل متجر جربته'], [2, 'تأخر الطلب']] as $i => [$stars, $body]) {
            DB::table('product_reviews')->insert(['public_id' => 'lp'.$i.'xxxxxxxxxx', 'establishment_id' => $this->owner->establishment_id, 'online_store_id' => $this->store->id, 'product_id' => $this->product->id,
                'online_order_id' => $order->id, 'online_order_item_id' => $order->items()->value('id'), 'author' => 'سارة', 'rating' => $stars, 'body' => $body, 'status' => 'published',
                'created_at' => now()->addSeconds($i), 'updated_at' => now()]);
            if ($i === 0) {
                // تقييم واحد لكل منتج في الطلب: الثاني على طلب آخر
                $number = $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '+966 55 111 2233', 'fulfilment' => 'pickup', 'consent' => 1,
                    'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertCreated()->json('number');
                $order = OnlineOrder::where('number', $number)->firstOrFail();
            }
        }
        $this->get($page->url($this->store))->assertOk()->assertSee('من التقييمات')->assertSee('أفضل متجر جربته')->assertSee('س***')->assertDontSee('تأخر الطلب');
    }

    public function test_short_link_redirects_with_the_linked_influencer_and_campaign_params(): void
    {
        $this->owner->establishment->update(['addons' => null]);
        $inf = Influencer::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'نورة', 'ref' => 'noura', 'commission_type' => 'fixed', 'commission_value' => 5, 'is_active' => true]);
        $page = $this->create('offer');
        $page = $this->saveBlocks($page, $page->blocks, ['influencer_id' => $inf->id, 'hide_chrome' => 1]);
        $this->assertSame($inf->id, $page->influencer_id);

        $this->get(StoreLanding::shortUrl($this->store, $page).'?utm_source=snap&evil=1')
            ->assertRedirect($page->url($this->store).'?ref=noura&utm_source=snap');
        $this->get($page->url($this->store).'?ref=noura')->assertOk()->assertCookie('sref_'.$this->store->id)->assertCookie('spg_'.$this->store->id);

        // مؤثر منشأة أخرى مرفوض، والصفحة المخفية لا يفتحها رابطها القصير
        $otherEst = \App\Models\Establishment::whereKeyNot($this->owner->establishment_id)->value('id') ?? \App\Models\Establishment::create(['name' => 'أخرى'])->id;
        $foreign = Influencer::create(['establishment_id' => $otherEst, 'name' => 'غريب', 'ref' => 'x1', 'commission_type' => 'fixed', 'commission_value' => 1]);
        $this->actingAs($this->owner)->put(route('online-stores.pages.update', [$this->store, $page]), ['title' => 'x', 'blocks' => '[]', 'influencer_id' => $foreign->id])->assertSessionHasErrors('influencer_id');
        $page->update(['is_active' => false]);
        $this->get(StoreLanding::shortUrl($this->store, $page))->assertNotFound();
    }

    public function test_visits_clicks_subscriptions_and_orders_are_counted_per_page(): void
    {
        $page = $this->create('leads');
        $this->get($page->url($this->store))->assertOk()->assertSee('data-page-subscribe', false);
        $this->get($page->url($this->store))->assertOk();
        $this->postJson(route('store.page-event', $this->store->slug), ['page' => $page->id, 'event' => 'click'])->assertOk();
        $this->postJson(route('store.page-event', $this->store->slug), ['page' => $page->id, 'event' => 'convert'])->assertUnprocessable();

        $this->postJson(route('store.page-subscribe', $this->store->slug), ['page' => $page->id, 'phone' => '0551234567'])->assertOk()->assertJson(['already' => false]);
        $sub = StoreSubscriber::where('online_store_id', $this->store->id)->firstOrFail();
        $this->assertSame('pg'.$page->id, $sub->source);
        $this->assertSame($page->title, $sub->source_title);
        $this->assertNotNull($sub->party->marketing_opt_in_at);
        $this->postJson(route('store.page-subscribe', $this->store->slug), ['page' => $page->id, 'phone' => '0551234567'])->assertOk()->assertJson(['already' => true]);

        // صفحة بلا قسم اشتراك ترفض الاشتراك
        $about = $this->create('about');
        $this->postJson(route('store.page-subscribe', $this->store->slug), ['page' => $about->id, 'phone' => '0551234568'])->assertUnprocessable();

        // الطلب بعد زيارة الصفحة يُسند إليها
        $this->withCredentials()->withCookie('spg_'.$this->store->id, (string) $page->id)
            ->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '+966 55 111 2233', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])
            ->assertCreated();
        $order = OnlineOrder::latest('id')->firstOrFail();
        $this->assertSame($page->id, $order->store_page_id);

        $s = StoreLanding::stats($this->store)[$page->id];
        $this->assertSame(1, $s['views']);
        $this->assertSame(1, $s['clicks']);
        $this->assertSame(2, $s['converts']);
        $this->assertSame(1, $s['orders']);
        $this->assertEquals((float) $order->total, $s['sales']);

        // التاجر يرى الإحصاءات والرابط القصير في المحرر وقائمة الصفحات
        $this->actingAs($this->owner)->get(route('online-stores.pages.edit', [$this->store, $page]))->assertOk()
            ->assertSee('data-page-stats', false)->assertSee(StoreLanding::shortUrl($this->store, $page));
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'general']))->assertOk()->assertSee('data-page-row-stats', false);
    }

    public function test_preview_honours_hide_chrome_and_old_pages_get_a_code(): void
    {
        $page = $this->store->pages()->create(['title' => 'قديمة', 'slug' => 'old', 'body' => 'نص', 'is_active' => true]);
        $this->assertNull($page->code);
        $this->actingAs($this->owner)->get(route('online-stores.pages.edit', [$this->store, $page]))->assertOk()->assertSee('data-short-url', false);
        $this->assertNotNull($page->fresh()->code);

        $this->actingAs($this->owner)->post(route('online-stores.pages.preview', $this->store), ['blocks' => json_encode([['type' => 'subscribe', 'title' => 'اشترك']]), 'hide_chrome' => 1])
            ->assertOk()->assertSee('data-bare', false)->assertSee('اشترك');
    }

    /** مراجعة TAS-2977: «منتجات العرض» بلا عرض ساري لا يظهر للزائر (والمعاينة تنبّه التاجر)، ووحدة الساعات بالإنجليزية «hours» */
    public function test_an_empty_offers_section_is_hidden_from_visitors_and_hours_read_in_plural(): void
    {
        $offer = $this->create('offer');
        auth()->logout();
        $this->get($offer->url($this->store))->assertOk()->assertDontSee('data-block="products"', false)->assertDontSee('منتجات العرض');
        $this->followingRedirects()->get($offer->url($this->store).'?lang=en')->assertOk()->assertSee('hours')->assertDontSee('>Hour<', false);

        $this->actingAs($this->owner)->post(route('online-stores.pages.preview', $this->store), ['blocks' => json_encode($offer->blocks), 'hide_chrome' => 1])
            ->assertOk()->assertSee('data-block="products"', false)->assertSee('لا توجد منتجات لهذا الاختيار بعد.');
    }
}
