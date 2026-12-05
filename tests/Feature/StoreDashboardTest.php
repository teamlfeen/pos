<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\StoreStats;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** لوحة المتجر الإلكتروني (TAS-2885): تتبع الزيارات من الخادم، والقمع، ومؤشرات الطلبات والعملاء، والمبدّل في لوحة التحكم */
class StoreDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';

    private const DESKTOP = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0 Safari/537.36';

    private OnlineStore $store;

    private User $owner;

    /** كوكيز الزائر بين الطلبات */
    private array $jar = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'stats-shop', 'name' => 'متجر الإحصاءات', 'is_active' => true, 'pickup' => true, 'require_login' => false]);
    }

    private function visit(string $route, array $params = [], string $ua = self::PHONE, array $headers = [])
    {
        auth()->logout();
        $res = $this->withHeaders(['User-Agent' => $ua] + $headers)->withCookies($this->jar)->get(route($route, [$this->store->slug, ...$params], false));
        if ($c = $res->getCookie('sst_'.$this->store->id)) {
            $this->jar['sst_'.$this->store->id] = $c->getValue();
        }

        return $res;
    }

    private function stat(string $metric, string $dim = ''): int
    {
        return (int) DB::table('store_stats')->where('online_store_id', $this->store->id)->where('metric', $metric)->where('dim', $dim)->sum('hits');
    }

    private function product(): Product
    {
        return Product::where('establishment_id', $this->owner->establishment_id)->whereNull('parent_id')->where('is_active', true)->orderBy('id')->firstOrFail();
    }

    public function test_visits_sessions_sources_and_funnel_are_counted_once_per_session(): void
    {
        // منتصف النهار: انتقال 31 دقيقة لا يعبر إلى يوم آخر
        $this->travelTo(now(config('app.display_timezone'))->setTime(12, 0));
        $product = $this->product();
        $this->visit('store.show', [], self::PHONE, ['Referer' => 'https://www.google.com/search?q=x'])->assertOk();
        $this->visit('store.product', [$product->public_id])->assertOk();
        $this->visit('store.product', [$product->public_id])->assertOk();
        $this->visit('store.cart')->assertOk();
        $this->visit('store.checkout')->assertOk();

        $this->assertSame(5, $this->stat('visits'));
        $this->assertSame(1, $this->stat('visitors', 'new'));
        $this->assertSame(1, $this->stat('sessions'));
        $this->assertSame(1, $this->stat('source', 'search'));
        $this->assertSame(1, $this->stat('referrer', 'google.com'));
        $this->assertSame(1, $this->stat('device', 'mobile'));
        $this->assertSame(2, $this->stat('pview', $product->public_id));
        foreach (['product', 'cart', 'checkout'] as $step) {
            $this->assertSame(1, $this->stat('funnel_'.$step), $step);
        }
        $this->assertSame(0, $this->stat('funnel_order'));

        // بعد 30 دقيقة جلسة جديدة، والزائر نفسه لا يُعد مرة ثانية في اليوم
        $this->travel(31)->minutes();
        $this->visit('store.show', ['ref' => 'nora'], self::DESKTOP)->assertOk();
        $this->assertSame(2, $this->stat('sessions'));
        $this->assertSame(1, $this->stat('source', 'campaign'));
        $this->assertSame(1, $this->stat('visitors', 'new'));

        // في يوم لاحق: زائر عائد
        $this->travel(1)->days();
        $this->visit('store.show')->assertOk();
        $this->assertSame(1, $this->stat('visitors', 'returning'));
    }

    public function test_bots_prefetch_and_the_merchant_are_not_counted(): void
    {
        $this->visit('store.show', [], 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->assertOk();
        $this->visit('store.show', [], 'facebookexternalhit/1.1')->assertOk();
        $this->visit('store.show', [], '')->assertOk();
        $this->visit('store.show', [], self::PHONE, ['Sec-Purpose' => 'prefetch'])->assertOk();
        $this->actingAs($this->owner)->withHeaders(['User-Agent' => self::PHONE])->get(route('store.show', [$this->store->slug], false))->assertOk();

        $this->assertSame(0, DB::table('store_stats')->count());
    }

    public function test_search_words_and_searches_without_results(): void
    {
        $product = $this->product();
        $this->visit('store.products', ['q' => '  '.mb_substr($product->name, 0, 4).' '])->assertOk();
        $this->visit('store.products', ['q' => 'zzqqxx'])->assertOk();
        $this->visit('store.products', ['q' => 'zzqqxx', 'page' => 2])->assertOk();

        $this->assertSame(1, $this->stat('search', mb_strtolower(mb_substr($product->name, 0, 4))));
        $this->assertSame(0, $this->stat('search_none', mb_strtolower(mb_substr($product->name, 0, 4))));
        $this->assertSame(1, $this->stat('search', 'zzqqxx'));
        $this->assertSame(1, $this->stat('search_none', 'zzqqxx'));
    }

    public function test_an_order_completes_the_funnel_of_its_session(): void
    {
        $this->visit('store.show')->assertOk();
        $request = Request::create('/s/stats-shop/order', 'POST', [], $this->jar, [], ['HTTP_USER_AGENT' => self::PHONE]);
        StoreStats::ordered($request, $this->store);

        foreach (['product', 'cart', 'checkout', 'order'] as $step) {
            $this->assertSame(1, $this->stat('funnel_'.$step), $step);
        }
    }

    public function test_dashboard_shows_store_kpis_compared_to_the_previous_period(): void
    {
        // منتصف اليوم بتوقيت العرض: الطلبات قبل ساعات تبقى في «اليوم» مهما كان وقت التشغيل
        $this->travelTo(now(config('app.display_timezone'))->setTime(12, 0));
        $parties = collect(['C-SD1', 'C-SD2'])->map(fn ($code, $i) => Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => $code, 'name' => 'عميل '.$i, 'phone' => '055111220'.$i, 'is_customer' => true]));
        $order = function (Party $p, float $total, string $status, $at, string $zone = 'الرياض') {
            $o = OnlineOrder::create(['establishment_id' => $this->store->establishment_id, 'online_store_id' => $this->store->id, 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id,
                'party_id' => $p->id, 'number' => 'W-SD-'.uniqid(), 'customer_name' => $p->name, 'customer_phone' => $p->phone, 'fulfilment' => 'delivery', 'zone_name' => $zone,
                'status' => $status, 'subtotal' => $total, 'total' => $total]);
            $o->forceFill(['created_at' => $at])->save();
            $o->items()->create(['product_id' => $this->product()->id, 'name' => 'منتج الاختبار', 'quantity' => 2, 'price' => $total / 2, 'line_total' => $total]);
        };
        // العميل الأول طلب قبل الفترة (عائد) ومرتين، والثاني جديد، وطلب ملغي، وطلب لم يكتمل دفعه لا يُحسب
        $order($parties[0], 50, 'completed', now()->subDays(20));
        $order($parties[0], 100, 'completed', now()->subHour());
        $order($parties[1], 300, 'new', now()->subHours(2), 'جدة');
        $order($parties[1], 80, 'cancelled', now()->subHours(3));
        $order($parties[1], 999, 'pending_payment', now()->subHours(4));
        StoreStats::bump($this->store->id, [['visits', ''], ['sessions', ''], ['funnel_order', '']]);
        StoreStats::bump($this->store->id, [['visits', ''], ['sessions', '']]);
        StoreStats::bump($this->store->id, [['visits', '']], now()->subDay()->toDateString());

        $res = $this->actingAs($this->owner)->get(route('dashboard', ['store' => $this->store->public_id]))->assertOk()
            ->assertViewHas('store')
            ->assertSee(__('قمع الشراء'))->assertSee(__('بحث بلا نتائج'))->assertSee('جدة')->assertSee('data-dash-switch', false);
        $kpi = $res->viewData('current');
        $this->assertSame(2, $kpi['visits']);
        $this->assertSame(2, $kpi['sessions']);
        $this->assertEqualsWithDelta(50.0, $kpi['conversion'], 0.01);
        $this->assertSame(2, $kpi['orders']);
        $this->assertEqualsWithDelta(400.0, $kpi['revenue'], 0.01);
        $this->assertEqualsWithDelta(200.0, $kpi['aov'], 0.01);
        $this->assertEqualsWithDelta(100 / 3, $kpi['cancel_rate'], 0.01);
        $this->assertSame(1, $kpi['new_customers']);
        $this->assertSame(1, $kpi['returning_customers']);
        $this->assertEqualsWithDelta(50.0, $kpi['repeat_rate'], 0.01);
        $this->assertSame(1, $res->viewData('previous')['visits']);
        $this->assertSame('منتج الاختبار', $res->viewData('sold')->first()['name']);

        // آخر 30 يومًا: طلب العميل الأول القديم داخل الفترة فيصير جديدًا
        $month = $this->actingAs($this->owner)->get(route('dashboard', ['store' => $this->store->public_id, 'range' => '30d']))->assertOk()->viewData('current');
        $this->assertSame(3, $month['orders']);
        $this->assertSame(2, $month['new_customers']);
    }

    public function test_switch_appears_only_with_the_addon_and_stores_are_isolated(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee('data-dash-switch', false)->assertSee(__('المتجر الإلكتروني'))
            ->assertSeeInOrder(['id="pageHead"', __('لوحة التحكم').'</h1>', 'data-dash-switch', 'data-dash-drop'], false); // بجوار العنوان، وقائمة منسدلة على الجوال (طلب حسن #35 و#36)

        // متجر منشأة أخرى: لا تُعرض لوحته، وتبقى لوحة الفروع
        $other = Establishment::create(['name' => 'منشأة أخرى']);
        $foreign = OnlineStore::create(['establishment_id' => $other->id, 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id,
            'slug' => 'foreign-shop', 'name' => 'متجر آخر', 'is_active' => true, 'pickup' => true, 'require_login' => false]);
        StoreStats::bump($foreign->id, [['visits', '']]);
        $this->actingAs($this->owner)->get(route('dashboard', ['store' => $foreign->public_id]))->assertOk()->assertViewMissing('store');
        $this->assertSame(0, $this->actingAs($this->owner)->get(route('dashboard', ['store' => $this->store->public_id]))->viewData('current')['visits']);

        // دون إضافة المتجر: لا مبدّل ولا لوحة متجر
        $this->owner->establishment->update(['addons' => ['restaurant']]);
        $this->actingAs($this->owner->fresh())->get(route('dashboard', ['store' => $this->store->public_id]))->assertOk()
            ->assertViewMissing('store')->assertDontSee('data-dash-switch', false);
    }
}
