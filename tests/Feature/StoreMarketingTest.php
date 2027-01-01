<?php

namespace Tests\Feature;

use App\Marketing\Attribution;
use App\Marketing\CatalogFeed;
use App\Marketing\MarketingTools;
use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** أدوات التسويق والتحليلات للمتجر (TAS-4162) */
class StoreMarketingTest extends TestCase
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
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'mk-shop', 'name' => 'متجر التسويق', 'is_active' => true, 'pickup' => true, 'require_login' => false]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->pluck('product_id'))->firstOrFail();
        $this->product->update(['price' => 40, 'tax_rate_id' => null, 'vat_rate' => null, 'name' => 'قهوة مختصة', 'name_en' => 'Specialty coffee', 'compare_price' => null]);
        DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $this->product->id])->update(['quantity' => 5]);
    }

    private function url(string $name, array $params = []): string
    {
        return route('store.'.$name, [$this->store->slug, ...$params], false);
    }

    private function order(array $more = [])
    {
        return $this->postJson($this->url('order'), $more + ['name' => 'منى', 'phone' => '0551239876', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]]);
    }

    /** متصفح الاختبار لا يحفظ الكوكيات: تُحمل كوكي لمسات التسويق إلى الطلب التالي كما يفعل المتصفح */
    private function carry($response)
    {
        if ($c = $response->getCookie(Attribution::cookieName($this->store))) {
            $this->withCookie($c->getName(), $c->getValue())->withCredentials(); // طلب JSON يحمل الكوكيات كما يفعل fetch في الصفحة
        }

        return $response;
    }

    public function test_tools_are_saved_validated_and_only_the_chosen_tool_fields_show(): void
    {
        $this->actingAs($this->owner);
        $page = $this->get(route('online-stores.marketing', $this->store))->assertOk();
        // لا أداة مربوطة: كلها في «أضف أداة»، ولكل منها نافذة بخاناتها
        $page->assertSee('data-mk-new="clarity"', false)->assertSee('id="dlg-mk-gads"', false)->assertSee('name="label"', false)->assertDontSee('data-mk-tool="meta"', false);

        // معرّف غير صالح يُرفض، والصحيح يُحفظ بحروفه الكبيرة
        $this->put(route('online-stores.marketing.tool', [$this->store, 'ga4']), ['on' => 1, 'id' => '<script>'])->assertSessionHasErrors('id');
        $this->put(route('online-stores.marketing.tool', [$this->store, 'ga4']), ['on' => 1, 'id' => 'g-abc1234'])->assertSessionHasNoErrors();
        $this->put(route('online-stores.marketing.tool', [$this->store, 'gads']), ['on' => 1, 'id' => 'AW-123456789'])->assertSessionHasErrors('label');
        $this->put(route('online-stores.marketing.tool', [$this->store, 'gads']), ['on' => 1, 'id' => 'aw-123456789', 'label' => 'AbC-D_efG12'])->assertSessionHasNoErrors();

        // الرمز السري إجباري أول مرة، ولا يُعرض بعد الحفظ، والفارغ يبقيه
        $this->put(route('online-stores.marketing.tool', [$this->store, 'meta_capi']), ['on' => 1, 'id' => '123456789012345'])->assertSessionHasErrors('token');
        $this->put(route('online-stores.marketing.tool', [$this->store, 'meta_capi']), ['on' => 1, 'id' => '123456789012345', 'token' => 'EAAB'.str_repeat('x', 40)])->assertSessionHasNoErrors();
        $this->put(route('online-stores.marketing.tool', [$this->store, 'meta_capi']), ['on' => 1, 'id' => '123456789012345', 'token' => ''])->assertSessionHasNoErrors();
        $store = $this->store->fresh();
        $this->assertSame('EAAB'.str_repeat('x', 40), MarketingTools::value($store, 'meta_capi', 'token'));
        $this->assertArrayNotHasKey('token', $store->tracking['tools']['meta_capi']);
        $this->assertStringNotContainsString('EAAB', json_encode($store->toArray()));
        $this->get(route('online-stores.marketing', $this->store))->assertOk()->assertSee('data-mk-tool="ga4"', false)->assertSee('data-state="ready"', false)
            ->assertSee('محفوظ — اتركه فارغًا لإبقائه')->assertDontSee('EAAB'.str_repeat('x', 40));

        // معرّفات أحداث X لكل حدث مدعوم
        $this->put(route('online-stores.marketing.tool', [$this->store, 'x']), ['on' => 1, 'id' => 'o1abc', 'events' => ['purchase' => 'tw-o1abc-o1abd', 'refund' => 'tw-o1abc-zzzz']])->assertSessionHasNoErrors();
        $this->assertSame(['purchase' => 'tw-o1abc-o1abd'], $this->store->fresh()->tracking['tools']['x']['events']);

        // التعطيل من القائمة، والتفعيل يرفض الأداة الناقصة
        $this->put(route('online-stores.marketing.toggle', [$this->store, 'ga4']), ['on' => 0])->assertSessionHas('status');
        $this->assertFalse(MarketingTools::settings($this->store->fresh())['tools']['ga4']['on']);
        $this->put(route('online-stores.marketing.toggle', [$this->store, 'hotjar']), ['on' => 1])->assertSessionHas('error');

        // متجر منشأة أخرى لا يُفتح
        $other = User::factory()->create();
        $this->assertContains($this->actingAs($other)->get(route('online-stores.marketing', $this->store))->status(), [403, 404]);
    }

    public function test_the_store_loads_each_active_tool_and_sends_only_the_chosen_events(): void
    {
        // الصيغة القديمة (TAS-3778) تبقى تعمل
        $this->store->update(['tracking' => ['ga4' => 'G-ABC1234', 'meta' => '123456789012345']]);
        $this->get($this->url('show'))->assertOk()->assertSee('gtag/js?id=G-ABC1234', false)->assertSee('fbevents.js', false)->assertSee("storeTrack('page_view')", false);

        $this->store->update(['tracking' => ['tools' => [
            'gtm' => ['on' => true, 'id' => 'GTM-AB12CD'], 'clarity' => ['on' => true, 'id' => 'abcd1234ef'], 'hotjar' => ['on' => true, 'id' => '1234567'],
            'x' => ['on' => true, 'id' => 'o1abc', 'events' => ['purchase' => 'tw-o1abc-o1abd']], 'yandex' => ['on' => true, 'id' => '12345678'],
            'crazyegg' => ['on' => true, 'id' => '00123456'], 'smartarget' => ['on' => true, 'id' => 'AbCd1234'], 'contentsquare' => ['on' => true, 'id' => 'a1b2c3d4e5f6'],
            'tiktok' => ['on' => false, 'id' => 'C4ABCDEFGHIJ1234567'],
        ], 'events' => ['page_view', 'add_to_cart', 'purchase']]]);
        $home = $this->get($this->url('show'))->assertOk();
        $home->assertSee('gtm.js', false)->assertSee('clarity.ms/tag/', false)->assertSee('hotjar-', false)->assertSee('static.ads-twitter.com/uwt.js', false)
            ->assertSee('mc.yandex.ru/metrika/tag.js', false)->assertSee('script.crazyegg.com/pages/scripts/0012/3456.js', false)->assertSee('smartarget.online/loader.js?u=AbCd1234', false)
            ->assertSee('t.contentsquare.net/uxa/a1b2c3d4e5f6.js', false)->assertDontSee('analytics.tiktok.com', false)->assertDontSee('fbevents.js', false)
            ->assertSee('"page_view","add_to_cart","purchase"', false)->assertSee('tw-o1abc-o1abd', false)
            ->assertSee('data-ti=', false); // بيانات المنتج في البطاقة لأحداث القائمة والسلة

        // بلا أحداث مختارة: لا سكربت، والدالة فارغة
        $this->store->update(['tracking' => ['tools' => ['gtm' => ['on' => true, 'id' => 'GTM-AB12CD']], 'events' => []]]);
        $this->get($this->url('show'))->assertDontSee('gtm.js', false)->assertSee('window.storeTrack = () => {}', false);

        // صفحة الأحداث تحفظ الاختيار والإرسال من الخادم
        $this->actingAs($this->owner)->put(route('online-stores.marketing.events', $this->store), ['events' => ['purchase', 'refund', 'nope'], 'server' => 1])->assertSessionHasErrors('events.2');
        $this->put(route('online-stores.marketing.events', $this->store), ['events' => ['refund', 'purchase']])->assertSessionHasNoErrors();
        $set = MarketingTools::settings($this->store->fresh());
        $this->assertSame(['purchase', 'refund'], $set['events']);
        $this->assertFalse($set['server']);
        $this->get(route('online-stores.marketing', [$this->store, 'tab' => 'events']))->assertOk()->assertSee('data-mk-events', false)->assertSee('add_shipping_info');
    }

    public function test_catalog_feed_follows_prices_stock_language_and_currency(): void
    {
        $feed = $this->get(route('store.feed', [$this->store->slug, 'google'], false))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = $feed->getContent();
        $this->assertStringContainsString('<g:id>'.$this->product->public_id.'</g:id>', $xml);
        $this->assertStringContainsString('<g:title>قهوة مختصة</g:title>', $xml);
        $this->assertStringContainsString('<g:price>40.00 SAR</g:price>', $xml);
        $this->assertStringContainsString('<g:availability>in stock</g:availability>', $xml);
        $this->assertStringContainsString('utm_source=google', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->get(route('store.feed', [$this->store->slug, 'nope'], false))->assertNotFound();

        // الإنجليزية بسعر تحويل، والمخزون النافد
        $this->actingAs($this->owner)->put(route('online-stores.marketing.catalog', $this->store), ['lang' => 'en', 'currency' => 'USD'])->assertSessionHasErrors('rate');
        $this->put(route('online-stores.marketing.catalog', $this->store), ['lang' => 'en', 'currency' => 'USD', 'rate' => 0.2667, 'robots' => "User-agent: *\nDisallow: /private\n<script>evil</script>\nSitemap: http://x"])->assertSessionHasNoErrors();
        DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $this->product->id])->update(['quantity' => 0]);
        $xml = $this->get(route('store.feed', [$this->store->slug, 'meta'], false))->getContent();
        $this->assertStringContainsString('<g:title>Specialty coffee</g:title>', $xml);
        $this->assertStringContainsString('<g:price>10.67 USD</g:price>', $xml);
        $this->assertStringContainsString('<g:availability>out of stock</g:availability>', $xml);

        // robots: قواعد التاجر المقبولة فقط، ثم خريطة الموقع
        $robots = CatalogFeed::robots($this->store->fresh());
        $this->assertStringContainsString("User-agent: *\nDisallow: /private", $robots);
        $this->assertStringNotContainsString('script', $robots);
        $this->assertStringContainsString('Sitemap: ', $robots);
        $this->assertStringNotContainsString('http://x', $robots);
        $this->get('/robots.txt')->assertOk()->assertSee('User-agent: *');
        $this->get(route('online-stores.marketing', [$this->store, 'tab' => 'catalog']))->assertOk()->assertSee('/feed/google.xml')->assertSee('data-mk-catalog', false);
    }

    public function test_short_links_redirect_with_utm_and_count_clicks(): void
    {
        $this->actingAs($this->owner);
        $this->post(route('online-stores.marketing.links.store', $this->store), ['target' => 'https://evil.example/x'])->assertSessionHasErrors('target');
        $this->post(route('online-stores.marketing.links.store', $this->store), ['code' => 'Ramadan', 'target' => '/products?c=abc', 'utm_source' => 'instagram', 'utm_medium' => 'paid_social', 'utm_campaign' => 'ramadan_27'])->assertSessionHasNoErrors();
        $this->post(route('online-stores.marketing.links.store', $this->store), ['code' => 'ramadan', 'target' => '/'])->assertSessionHasErrors('code');
        $link = $this->store->shortLinks()->firstOrFail();
        $this->assertSame('ramadan', $link->code);

        $to = $this->get(route('store.go', [$this->store->slug, 'ramadan'], false))->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('/products?c=abc&utm_source=instagram&utm_medium=paid_social&utm_campaign=ramadan_27', $to);
        $this->assertSame(1, $link->fresh()->clicks);
        $this->get(route('store.go', [$this->store->slug, 'missing'], false))->assertNotFound();
        $this->get(route('online-stores.marketing', [$this->store, 'tab' => 'catalog']))->assertOk()->assertSee('data-mk-link="ramadan" data-clicks="1"', false);
    }

    /** طلب في آخر ساعات اليوم بتوقيت العرض يدخل تقرير اليوم نفسه (كانت الحدود تُحوَّل إلى UTC فيسقط ما بعد 21:00) */
    public function test_late_evening_orders_count_in_the_same_day_report(): void
    {
        $this->travelTo(now(config('app.display_timezone'))->setTime(23, 30));
        $this->carry($this->get($this->url('show').'?utm_source=facebook&utm_medium=paid_social&utm_campaign=late')->assertOk());
        $this->order()->assertCreated();
        $order = OnlineOrder::where('online_store_id', $this->store->id)->latest('id')->firstOrFail();
        $today = now(config('app.display_timezone'))->toDateString();

        $report = \App\Marketing\MarketingReport::for($this->store, $today, $today, null);
        $this->assertSame(1, $report['totals']['orders']);
        $this->assertTrue($report['recent']->contains('id', $order->id));
    }

    public function test_order_source_journey_and_roas_report(): void
    {
        // زيارة من إعلان Google ثم من منشور إنستغرام: الطلب لآخر لمسة، والرحلة كاملة
        $this->carry($this->get($this->url('show').'?utm_source=google&utm_medium=cpc&utm_campaign=winter&gclid=abc123')->assertOk()->assertCookie(Attribution::cookieName($this->store)));
        $this->travel(2)->hours();
        $this->carry($this->get($this->url('products'), ['Referer' => 'https://l.instagram.com/'])->assertOk());
        $this->travel(5)->minutes();
        $this->carry($this->get($this->url('show').'?utm_source=facebook&utm_medium=paid_social&utm_campaign=sale')->assertOk());
        // التنقل داخل المتجر لا يضيف لمسة
        $this->carry($this->get($this->url('products'), ['Referer' => 'http://localhost/s/mk-shop'])->assertOk());
        $this->order()->assertCreated();
        $order = OnlineOrder::where('online_store_id', $this->store->id)->latest('id')->firstOrFail();
        $this->assertSame('meta', $order->channel);
        $this->assertSame(['google', 'social', 'meta'], array_column($order->attribution['journey'], 'ch'));
        $this->assertSame('winter', $order->attribution['first']['campaign']);
        $this->assertSame(['gclid' => 'abc123'], $order->attribution['click']);

        // قنوات القواعد: معرّف النقرة يغلب، والبحث المجاني، والمباشر
        $this->assertSame('tiktok', Attribution::channel(['click' => ['ttclid' => 'x'], 'source' => 'google']));
        $this->assertSame('organic', Attribution::channel(['ref' => 'google.com']));
        $this->assertSame('email', Attribution::channel(['source' => 'newsletter', 'medium' => 'email']));
        $this->assertSame('campaign', Attribution::channel(['source' => 'partner']));

        // الإنفاق والعائد لكل قناة
        $this->actingAs($this->owner)->post(route('online-stores.marketing.spends.store', $this->store), ['platform' => 'meta', 'day' => now(config('app.display_timezone'))->toDateString(), 'amount' => 10, 'campaign' => 'sale'])->assertSessionHasNoErrors();
        $this->post(route('online-stores.marketing.spends.store', $this->store), ['platform' => 'meta', 'day' => now()->addDays(3)->toDateString(), 'amount' => 10])->assertSessionHasErrors('day');
        $page = $this->get(route('online-stores.marketing', [$this->store, 'tab' => 'reports']))->assertOk();
        $roas = number_format((float) $order->total / 10, 2).'×';
        $page->assertSee('data-mk-channel="meta"', false)->assertSee($roas)->assertSee('sale')->assertSee($order->number);
        $this->get(route('online-stores.marketing', [$this->store, 'tab' => 'reports', 'platform' => 'google']))->assertOk()->assertDontSee('data-mk-channel="meta"', false);
    }

    public function test_purchase_goes_from_the_server_once_with_the_browser_event_id(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1]), 'www.google-analytics.com/*' => Http::response('', 204), '*' => Http::response('', 200)]);
        $this->store->update(['tracking' => ['tools' => ['meta' => ['on' => true, 'id' => '123456789012345'], 'meta_capi' => ['on' => true, 'id' => '123456789012345'], 'ga4' => ['on' => true, 'id' => 'G-ABC1234']]],
            'marketing_secrets' => ['meta_capi' => ['token' => 'EAAB'.str_repeat('x', 40)], 'ga4' => ['api_secret' => 'secretsecret12']]]);

        $this->carry($this->get($this->url('show').'?fbclid=FBX')->assertOk());
        // كوكيات البكسل يكتبها سكربت المنصة بلا تشفير Laravel، وتصل في ترويسة الطلب
        $this->postJson($this->url('order'), ['name' => 'منى', 'phone' => '0551239876', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]],
            ['Cookie' => '_fbp=fb.1.111.222; _ga=GA1.1.333.444'])->assertCreated();
        $order = OnlineOrder::where('online_store_id', $this->store->id)->latest('id')->firstOrFail();
        $meta = Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com'));
        $this->assertCount(1, $meta);
        $body = $meta->first()[0]->data();
        $this->assertSame('Purchase', $body['data'][0]['event_name']);
        $this->assertSame('purchase_'.$order->number, $body['data'][0]['event_id']);
        $this->assertSame(hash('sha256', '966551239876'), $body['data'][0]['user_data']['ph'][0]);
        $this->assertStringContainsString('FBX', $body['data'][0]['user_data']['fbc']);
        $ga = Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'mp/collect'));
        $this->assertSame('333.444', $ga->first()[0]->data()['client_id']);
        $this->assertSame('ok', MarketingTools::state($this->store->fresh(), 'meta_capi')[0]);

        // تغيّر الحالة لا يعيد الإرسال، وصفحة الطلب تطلق الشراء في المتصفح مرة واحدة فقط
        $order->update(['status' => 'accepted']);
        $this->assertCount(1, Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com')));
        $track = route('store.track', $order->public_token, false);
        $this->get($track)->assertOk()->assertSee("storeTrack?.('purchase'", false);
        $this->get($track)->assertOk()->assertDontSee("storeTrack?.('purchase'", false);

        // الإلغاء بعد الشراء: استرداد إلى GA4 وحده
        $order->update(['status' => 'cancelled']);
        $refund = Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'mp/collect') && ($r->data()['events'][0]['name'] ?? null) === 'refund');
        $this->assertCount(1, $refund);
        $this->assertCount(1, Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com')));
    }

    public function test_connection_test_reports_the_platform_answer(): void
    {
        Http::fake(['www.googletagmanager.com/gtm.js*' => Http::response('', 404), 'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token']], 400)]);
        $this->store->update(['tracking' => ['tools' => ['gtm' => ['on' => true, 'id' => 'GTM-NOPE12'], 'meta_capi' => ['on' => true, 'id' => '123456789012345']]], 'marketing_secrets' => ['meta_capi' => ['token' => str_repeat('y', 30)]]]);
        $this->actingAs($this->owner)->post(route('online-stores.marketing.test', [$this->store, 'gtm']))->assertSessionHas('error');
        $this->post(route('online-stores.marketing.test', [$this->store, 'meta_capi']))->assertSessionHas('error');
        $store = $this->store->fresh();
        $this->assertSame('error', MarketingTools::state($store, 'gtm')[0]);
        $this->assertStringContainsString('Invalid OAuth', MarketingTools::state($store, 'meta_capi')[2]);
        $this->assertNotEmpty(data_get(Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com'))->first()[0]->data(), 'test_event_code')); // الاختبار لا يُحتسب حدثًا حقيقيًا
        $this->get(route('online-stores.marketing', $this->store))->assertOk()->assertSee('data-state="error"', false)->assertSee('Invalid OAuth');
    }
}
