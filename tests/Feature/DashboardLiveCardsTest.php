<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\StoreCart;
use App\Models\User;
use App\Services\StoreCarts;
use App\Services\StoreStats;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** البطاقات الحية في لوحة التحكم (TAS-3769): الزيارات في آخر ساعة لكل متجر، وأحدث الطلبات، والسلات المتروكة، وزر التحديث */
class DashboardLiveCardsTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';

    private User $owner;

    private OnlineStore $care;

    private OnlineStore $coffee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $base = ['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id, 'is_active' => true, 'pickup' => true, 'require_login' => false];
        $this->care = OnlineStore::create($base + ['slug' => 'live-care', 'name' => 'عناية واهتمام', 'addons' => [StoreCarts::ADDON]]);
        $this->coffee = OnlineStore::create($base + ['slug' => 'live-coffee', 'name' => 'قهوة | عناية واهتمام']);
    }

    private function visit(OnlineStore $store, int $times = 1): void
    {
        auth()->logout();
        for ($i = 0; $i < $times; $i++) {
            $this->withHeaders(['User-Agent' => self::PHONE])->get(route('store.show', [$store->slug], false))->assertOk();
        }
    }

    private function order(OnlineStore $store, string $name, float $total, string $status = 'new'): OnlineOrder
    {
        $p = Party::create(['establishment_id' => $store->establishment_id, 'kind' => 'individual', 'code' => 'C-'.uniqid(), 'name' => $name, 'is_customer' => true]);

        return OnlineOrder::create(['establishment_id' => $store->establishment_id, 'online_store_id' => $store->id, 'branch_id' => $store->branch_id, 'location_id' => $store->location_id,
            'party_id' => $p->id, 'number' => 'W-LV-'.uniqid(), 'customer_name' => $name, 'customer_phone' => '0550000000', 'fulfilment' => 'pickup',
            'status' => $status, 'subtotal' => $total, 'total' => $total]);
    }

    public function test_visits_in_the_last_hour_are_counted_per_store_and_older_ones_drop_out(): void
    {
        $this->travelTo(now(config('app.display_timezone'))->setTime(12, 2));
        $this->visit($this->care, 3);
        $this->visit($this->coffee);
        $this->assertSame([$this->care->id => 3, $this->coffee->id => 1], StoreStats::lastHour([$this->care->id, $this->coffee->id]));

        // بعد 40 دقيقة ما زالت داخل الساعة، وبعد 65 دقيقة خرجت منها
        $this->travelTo(now(config('app.display_timezone'))->setTime(12, 42));
        $this->visit($this->coffee);
        $this->assertSame([$this->care->id => 3, $this->coffee->id => 2], StoreStats::lastHour([$this->care->id, $this->coffee->id]));
        $this->travelTo(now(config('app.display_timezone'))->setTime(13, 7));
        $this->assertSame([$this->care->id => 0, $this->coffee->id => 1], StoreStats::lastHour([$this->care->id, $this->coffee->id]));

        // الزيارات اليومية لا تتأثر بالخانات الحية
        $this->assertSame(3, (int) DB::table('store_stats')->where('online_store_id', $this->care->id)->where('metric', 'visits')->sum('hits'));
    }

    public function test_last_hour_crosses_midnight_and_old_buckets_are_pruned(): void
    {
        $this->travelTo(now(config('app.display_timezone'))->setTime(23, 50));
        $this->visit($this->care, 2);
        $this->travelTo(now(config('app.display_timezone'))->addDay()->setTime(0, 20));
        $this->visit($this->care);
        $this->assertSame(3, StoreStats::lastHour([$this->care->id])[$this->care->id]);

        $this->travelTo(now(config('app.display_timezone'))->addDays(3));
        $this->assertSame(2, StoreStats::pruneLive());
        $this->assertSame(0, DB::table('store_stats')->where('metric', 'live')->count());
        $this->assertGreaterThan(0, DB::table('store_stats')->where('metric', 'visits')->count());
    }

    public function test_dashboard_shows_the_three_live_cards(): void
    {
        $this->visit($this->care, 3);
        $this->visit($this->coffee);
        $this->order($this->care, 'ليلى', 111);
        $this->order($this->coffee, 'مريم رياني', 96, 'completed');
        $this->order($this->care, 'دفع ناقص', 50, 'pending_payment');
        $cart = StoreCart::create(['online_store_id' => $this->care->id, 'party_id' => Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->value('id'),
            'token' => 'live-cart-token', 'items' => [], 'item_count' => 2, 'total' => 75.5, 'last_activity_at' => now()->subHours(3), 'abandoned_at' => now()->subHour()]);

        $res = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('data-live-card="visits"', false)->assertSee('data-live-card="orders"', false)->assertSee('data-live-card="carts"', false)
            ->assertSee(__('الزيارات في آخر ساعة'))->assertSee(__('أحدث الطلبات'))->assertSee(__('السلات المتروكة'))
            ->assertSee('عناية واهتمام')->assertSee('قهوة | عناية واهتمام')
            ->assertSee('ليلى')->assertSee('مريم رياني')->assertDontSee('دفع ناقص')
            ->assertSee('75.50')
            ->assertSee(route('online-orders.index'), false)->assertSee(route('online-stores.carts'), false)->assertSee(route('dashboard', ['store' => $this->care->public_id]), false);

        // الأكثر زيارة أولًا، ونسبته 100%
        $visits = $res->viewData('live')['visits'];
        $this->assertSame([$this->care->id, 3, 100], [$visits['rows'][0]['store']->id, $visits['rows'][0]['hits'], (int) $visits['rows'][0]['percent']]);
        $this->assertSame(4, $visits['total']);
        $this->assertSame(1, $res->viewData('live')['carts']['count']);
        $this->assertNotNull($cart->id);
    }

    public function test_refresh_returns_one_card_with_fresh_data(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard.live', 'orders'))->assertOk()->assertDontSee('سعود العسيري');
        $this->order($this->care, 'سعود العسيري', 164);
        $res = $this->actingAs($this->owner)->get(route('dashboard.live', 'orders'))->assertOk()->assertSee('سعود العسيري')->assertSee('164.00');
        $this->assertSame(1, substr_count($res->getContent(), 'data-live-card='));

        $this->visit($this->coffee, 2);
        $this->actingAs($this->owner)->get(route('dashboard.live', 'visits'))->assertOk()->assertSee('data-live-card="visits"', false)->assertViewHas('total', 2);
        $this->actingAs($this->owner)->get(route('dashboard.live', 'carts'))->assertOk()->assertSee(__('لا سلات متروكة الآن.'));
        $this->actingAs($this->owner)->get('/dashboard/live/unknown')->assertNotFound();
    }

    public function test_carts_card_explains_when_recovery_is_off_and_english_renders(): void
    {
        $this->care->update(['addons' => []]);
        $this->actingAs($this->owner)->get(route('dashboard.live', 'carts'))->assertOk()->assertSee(__('استرجاع السلات المتروكة غير مفعّل في متاجرك. فعّل الإضافة لترى السلات وترسل التذكير.'));

        app()->setLocale('en');
        $this->assertSame('Visits in the last hour', __('الزيارات في آخر ساعة'));
        $this->assertSame('Abandoned carts', __('السلات المتروكة'));
    }

    public function test_no_live_cards_without_online_store_access(): void
    {
        // مستخدم بلا صلاحية البيع: لا بطاقات، والمسار ممنوع
        $viewer = User::where('establishment_id', $this->owner->establishment_id)->get()->first(fn (User $u) => ! $u->can('sell'));
        if ($viewer) {
            $this->actingAs($viewer)->get(route('dashboard.live', 'orders'))->assertForbidden();
        }

        // منشأة بلا متجر إلكتروني: المسار غير موجود لها، واللوحة بلا بطاقات
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->get()->first(fn (User $u) => $u->can('sell') && ! OnlineStore::where('establishment_id', $u->establishment_id)->exists());
        if ($other) {
            $this->actingAs($other)->get(route('dashboard.live', 'orders'))->assertNotFound();
            $this->actingAs($other)->get(route('dashboard'))->assertOk()->assertViewHas('live', null);
        }
        $this->assertTrue($viewer !== null || $other !== null, 'يلزم مستخدم واحد على الأقل لاختبار المنع');
    }
}
