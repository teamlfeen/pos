<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Location;
use App\Models\OnlineStore;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Notifications\PriceChangeNotice;
use App\Platform\ExtraCharges;
use App\Platform\ServicePricing;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * نوع الفرع ومتاجره (طلب حسن 23/12، TAS-3866): الفرع محل أو متجر إلكتروني، وكل متجر إلكتروني جديد فرع مستقل
 * يُحسب في الاشتراك، وسعر الفرع الإضافي 750 ريال سنويًا. المشترك الساري يبقى على سعر فروعه القديم حتى موعد التغيير.
 */
class OnlineStoreBranchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function storeData(User $owner, array $extra = []): array
    {
        $shop = Branch::where('establishment_id', $owner->establishment_id)->where('site_type', '!=', 'cloud')->orderBy('id')->firstOrFail();
        $loc = Location::where('branch_id', $shop->id)->where('is_active', true)->orderBy('id')->firstOrFail();

        return $extra + ['name' => 'متجر جدة', 'slug' => 'jeddah-'.uniqid(), 'branch_id' => 'new', 'location_id' => $loc->id, 'pickup' => 1, 'is_active' => 1];
    }

    public function test_each_new_store_is_its_own_online_store_branch(): void
    {
        $owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $est = $owner->establishment;
        $before = Branch::where('establishment_id', $est->id)->count();
        $this->actingAs($owner);

        // نافذة المتجر: فرع جديد للمتجر، وموقع التجهيز من أي فرع. ونافذة الفرع: محل بأنواع مقره أو متجر إلكتروني
        $this->get(route('online-stores.index'))->assertOk()->assertSee('<option value="new">فرع جديد للمتجر</option>', false)->assertSee('data-store-branch-note', false);
        $this->get(route('branches.index'))->assertOk()->assertSee('name="channels[]" value="store"', false)->assertSee('<option value="cloud" hidden>بلا مقر</option>', false);

        $data = $this->storeData($owner, ['stock_source' => 'branch']);
        $this->post(route('online-stores.store'), $data)->assertSessionHasNoErrors()->assertRedirect(route('online-stores.index'));
        $store = OnlineStore::where('slug', $data['slug'])->firstOrFail();
        $branch = $store->branch;
        $this->assertTrue($branch->isCloud());
        $this->assertSame(['online', 'متجر إلكتروني', 'متجر جدة'], [$branch->kind(), $branch->kindLabel(), $branch->name]);
        $this->assertStringStartsWith('WEB', $branch->code);
        $this->assertTrue($branch->users()->whereKey($owner->id)->exists());
        $this->assertSame($before + 1, Branch::where('establishment_id', $est->id)->count());
        // المتجر بلا مقر يُجهَّز من المحل: «كل مواقع الفرع» = مواقع فرع موقع التجهيز
        $shopLocs = Location::where('branch_id', Location::find($data['location_id'])->branch_id)->where('is_active', true)->where('type', '!=', 'service_center')->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame($shopLocs, collect($store->stockLocationIds())->sort()->values()->all());
        $this->get('/s/'.$data['slug'])->assertOk();

        // متجر ثانٍ: فرع آخر برمز آخر
        $second = $this->storeData($owner, ['name' => 'متجر الرياض']);
        $this->post(route('online-stores.store'), $second)->assertSessionHasNoErrors();
        $other = OnlineStore::where('slug', $second['slug'])->firstOrFail()->branch;
        $this->assertNotSame($branch->id, $other->id);
        $this->assertNotSame($branch->code, $other->code);

        // لا متجر جديد على فرع محل، ولا على فرع متجر إلكتروني عليه متجر
        $shopId = Location::find($data['location_id'])->branch_id;
        $this->post(route('online-stores.store'), $this->storeData($owner, ['branch_id' => $shopId]))->assertSessionHasErrors('branch_id');
        $this->post(route('online-stores.store'), $this->storeData($owner, ['branch_id' => $branch->id]))->assertSessionHasErrors('branch_id');

        // فرع متجر إلكتروني لا متجر عليه يُستعمل كما هو
        $free = Branch::create(['establishment_id' => $est->id, 'code' => 'ON9', 'name' => 'متجر الهدايا', 'site_type' => 'cloud', 'is_active' => true]);
        $third = $this->storeData($owner, ['branch_id' => $free->id]);
        $this->post(route('online-stores.store'), $third)->assertSessionHasNoErrors();
        $this->assertSame($free->id, (int) OnlineStore::where('slug', $third['slug'])->value('branch_id'));
        $this->assertSame($before + 3, Branch::where('establishment_id', $est->id)->count());

        // المتجر القائم على فرع محل يبقى عليه عند التعديل
        $old = OnlineStore::query()->shops()->where('establishment_id', $est->id)->whereIn('branch_id', Branch::where('site_type', '!=', 'cloud')->select('id'))->first();
        if ($old) {
            $this->put(route('online-stores.update', $old), ['name' => $old->name, 'slug' => $old->slug, 'branch_id' => $old->branch_id, 'location_id' => $old->location_id, 'pickup' => 1, 'is_active' => 1])
                ->assertSessionHasNoErrors();
            $this->assertSame($old->branch_id, $old->fresh()->branch_id);
        }
    }

    public function test_branch_price_is_750_and_running_subscribers_keep_their_old_price_until_notice(): void
    {
        Notification::fake();
        $owner = User::where('email', 'trial@lfeen.test')->firstOrFail();
        $est = $owner->establishment;
        Branch::where('establishment_id', $est->id)->count() < 2
            && Branch::create(['establishment_id' => $est->id, 'code' => 'ON2', 'name' => 'متجر', 'site_type' => 'cloud', 'is_active' => true]);
        $branches = Branch::where('establishment_id', $est->id)->count();

        // قبل التغيير: سعر الفرع 300، واشتراك ساري مدفوع بالسعر الموحد
        $u = ServicePricing::DEFAULTS['unified'];
        PlatformSetting::put('service_pricing', ['unified' => ['branch_monthly' => 30, 'branch_yearly' => 300] + $u]);
        $sub = Subscription::where('establishment_id', $est->id)->firstOrFail();
        $sub->update(['services' => ['pos'], 'status' => 'active', 'cycle' => 'yearly', 'ends_at' => now()->addMonths(6), 'price_terms' => null, 'price_change_at' => null]);
        $paid = ServicePricing::forEstablishment($est, 'yearly');
        SubscriptionPayment::create(['establishment_id' => $est->id, 'plan_id' => $sub->plan_id, 'cycle' => 'yearly', 'amount' => $paid['total'], 'method' => 'transfer',
            'period_from' => now()->subMonths(6), 'period_to' => now()->addMonths(6), 'breakdown' => $paid]);
        $renewal = ServicePricing::forSubscription($sub->fresh(), 'yearly')['state_total'];

        (require database_path('migrations/2027_06_01_000000_branch_price_750.php'))->up();

        $s = ServicePricing::settings()['unified'];
        $this->assertSame([90.0, 750.0], [$s['branch_monthly'], $s['branch_yearly']]);
        $this->assertSame(750.0 + 750, ServicePricing::quote(['pos'], 'yearly', ['branches' => 2])['total']);
        // يبقى على سعر فروعه القديم حتى نهاية فترته، ويُشعر بالسعر الجديد
        $sub->refresh();
        $this->assertEquals(['monthly' => 30, 'yearly' => 300], $sub->price_terms['branch']);
        $this->assertTrue($sub->price_change_at->greaterThanOrEqualTo($sub->ends_at));
        Notification::assertSentTo($owner, PriceChangeNotice::class, fn ($n) => abs($n->to - $n->from - 450 * ($branches - 1)) < 0.01);
        $this->assertEqualsWithDelta($renewal, ServicePricing::forSubscription($sub, 'yearly')['state_total'], 0.001);
        // التغيير لا يُحمّل على الفترة المدفوعة
        ExtraCharges::sync($est->id);
        $this->assertSame(0, SubscriptionCharge::where('subscription_id', $sub->id)->count());
        $this->assertSame(0, ServicePricing::announceBranchPrice(['monthly' => 30.0, 'yearly' => 300.0])); // لا يُشعر مرتين

        // الفرع الذي يُضاف الآن (متجر إلكتروني) بسعره الجديد، بنسبة المدة المتبقية
        Branch::create(['establishment_id' => $est->id, 'code' => 'ON3', 'name' => 'متجر ثانٍ', 'site_type' => 'cloud', 'is_active' => true]);
        ExtraCharges::sync($est->id);
        $charge = SubscriptionCharge::where('subscription_id', $sub->id)->latest('id')->firstOrFail();
        $this->assertSame(1, $charge->added['branches']);
        $this->assertEqualsWithDelta(round(750 * $charge->fraction, 2), (float) $charge->amount, 0.01);

        // بعد موعد التغيير: كل الفروع بالسعر الجديد
        $this->travelTo($sub->price_change_at->copy()->addDay());
        $this->assertEqualsWithDelta($renewal + 450 * ($branches - 1) + 750, ServicePricing::forSubscription($sub->fresh(), 'yearly')['state_total'], 0.001);
    }
}
