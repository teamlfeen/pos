<?php

namespace Tests\Feature;

use App\Courier\Network;
use App\Courier\Rates;
use App\Models\Activity;
use App\Models\LockerCompartment;
use App\Models\Party;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\RateCard;
use App\Models\Role;
use App\Models\SectorRequest;
use App\Models\ServicePoint;
use App\Models\ShipmentType;
use App\Models\User;
use App\Support\ActivityCatalog;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** شركة الشحن والتوصيل، المرحلة 1 (TAS-3370): النشاط في التسجيل، والشبكة والخزائن، وأنواع الشحن، والأسعار */
class CourierNetworkTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'شركة السريع للشحن', 'owner_name' => 'ماجد', 'email' => 'ship@courier.test', 'phone' => '0501112255',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1',
            'business_mode' => 'courier', 'business_kind' => 'courier',
        ])->assertSessionHasNoErrors();
        auth()->logout();
        $this->owner = User::where('email', 'ship@courier.test')->firstOrFail();
    }

    private function est(): int
    {
        return $this->owner->establishment_id;
    }

    public function test_signup_as_a_courier_company_prepares_the_network_types_rates_and_roles(): void
    {
        $est = $this->owner->establishment->fresh();
        $this->assertSame('courier', $est->business_mode);
        $this->assertSame('courier', Activity::where('establishment_id', $est->id)->value('mode'));
        $this->assertTrue(Addons::on($est, 'courier'));

        $points = ServicePoint::where('establishment_id', $est->id)->get();
        $hub = $points->firstWhere('type', 'hub');
        $branch = $points->firstWhere('type', 'branch');
        $this->assertNotNull($hub);
        $this->assertSame($hub->id, $branch->hub_id, 'الفرع يتبع مركز الفرز');
        $this->assertNotNull($branch->branch_id);

        $this->assertSame(['PARCEL', 'DOC', 'COLD', 'FROZEN', 'PET', 'FRAGILE', 'BULKY'], ShipmentType::where('establishment_id', $est->id)->orderBy('sort')->pluck('code')->all());
        $this->assertSame(2, RateCard::where('establishment_id', $est->id)->count());
        $this->assertTrue(Role::where(['establishment_id' => $est->id, 'name' => 'موظف فرز'])->exists());

        // التجهيز لا يتكرر
        Network::starter($est, $branch->branch);
        $this->assertSame(2, ServicePoint::where('establishment_id', $est->id)->count());
        $this->assertSame(7, ShipmentType::where('establishment_id', $est->id)->count());

        // الصفحات الثلاث تفتح، والقائمة فيها قسم الشحن
        $this->actingAs($this->owner)->get(route('courier.network.index'))->assertOk()->assertSee('مركز الفرز الرئيسي')->assertSee(route('courier.rates.index'), false);
        $this->get(route('courier.types.index'))->assertOk()->assertSee('مبرد (2 إلى 8 درجات)');
        $this->get(route('courier.rates.index'))->assertOk()->assertSee('بين المدن');
    }

    public function test_the_signup_page_offers_the_courier_category_and_retail_stores_do_not_get_the_addon(): void
    {
        $this->get(route('signup', ['type' => 'courier']))->assertOk();
        $this->assertArrayHasKey('logistics', ActivityCatalog::sectors('courier'));
        $this->assertSame('courier', ActivityCatalog::modeOf('lockers'));

        $retail = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->assertFalse(ServicePoint::where('establishment_id', $retail->establishment_id)->exists());
    }

    public function test_a_locker_gets_its_compartments_and_shrinking_keeps_the_occupied_ones(): void
    {
        $hub = ServicePoint::where(['establishment_id' => $this->est(), 'type' => 'hub'])->firstOrFail();
        $this->actingAs($this->owner)->post(route('courier.network.store'), [
            'type' => 'locker', 'code' => 'ruh-l1', 'name' => 'خزانة العليا', 'city' => 'الرياض', 'district' => 'العليا', 'national_address' => 'rrrd 2929',
            'lat' => 24.7136, 'lng' => 46.6753, 'hub_id' => $hub->id, 'services' => ['pickup', 'dropoff'], 'counts' => ['S' => 4, 'M' => 2, 'L' => 1, 'XL' => 0],
            'cold' => ['M'], 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $locker = ServicePoint::where(['establishment_id' => $this->est(), 'code' => 'RUH-L1'])->firstOrFail();
        $this->assertSame('RRRD2929', $locker->national_address);
        $this->assertTrue($locker->alwaysOpen());
        $this->assertSame(['S' => 4, 'M' => 2, 'L' => 1, 'XL' => 0], Network::counts($locker));
        $this->assertSame(['S01', 'S02', 'S03', 'S04'], $locker->compartments()->where('size', 'S')->pluck('code')->sort()->values()->all());
        $this->assertSame(2, $locker->compartments()->where('is_cold', true)->count());

        // تقليل العدد يحذف الفارغة ويحتسب المشغولة ضمن العدد الجديد
        $locker->compartments()->where('code', 'S04')->update(['status' => 'occupied']);
        $this->put(route('courier.network.update', $locker), [
            'type' => 'locker', 'code' => 'RUH-L1', 'name' => 'خزانة العليا', 'city' => 'الرياض', 'counts' => ['S' => 2, 'M' => 2, 'L' => 1], 'is_active' => 1,
        ])->assertSessionHas('status');
        $this->assertSame(['S01', 'S04'], $locker->compartments()->where('size', 'S')->pluck('code')->sort()->values()->all());
        // وإلغاء المقاس كله يُبقي المشغولة وينبّه
        $this->put(route('courier.network.update', $locker), [
            'type' => 'locker', 'code' => 'RUH-L1', 'name' => 'خزانة العليا', 'city' => 'الرياض', 'counts' => ['S' => 0, 'M' => 2, 'L' => 1], 'is_active' => 1,
        ])->assertSessionHas('warning');
        $this->assertSame(['S04'], $locker->compartments()->where('size', 'S')->pluck('code')->all());
        // وزيادته تضيف رموزًا غير مستعملة
        $this->put(route('courier.network.update', $locker), [
            'type' => 'locker', 'code' => 'RUH-L1', 'name' => 'خزانة العليا', 'city' => 'الرياض', 'counts' => ['S' => 2, 'M' => 2, 'L' => 1], 'is_active' => 1,
        ])->assertSessionHas('status');
        $this->assertSame(['S01', 'S04'], $locker->compartments()->where('size', 'S')->pluck('code')->sort()->values()->all());

        // تعطيل خانة فارغة وإعادتها، والمشغولة لا تتغير
        $c = $locker->compartments()->where('code', 'S01')->firstOrFail();
        $this->get(route('courier.network.show', $locker))->assertOk()->assertSee('S04');
        $this->put(route('courier.network.compartments.update', [$locker, $c]), ['status' => 'disabled'])->assertSessionHas('status');
        $this->assertSame('disabled', $c->fresh()->status);
        $busy = $locker->compartments()->where('code', 'S04')->firstOrFail();
        $this->put(route('courier.network.compartments.update', [$locker, $busy]), ['status' => 'disabled'])->assertSessionHas('error');
        $this->assertSame('occupied', $busy->fresh()->status);

        // خزانة فيها شحنات لا تُحذف بل تُوقف
        $this->delete(route('courier.network.destroy', $locker))->assertSessionHas('warning');
        $this->assertFalse($locker->fresh()->is_active);
    }

    public function test_point_validation_rules(): void
    {
        $this->actingAs($this->owner);
        $base = ['code' => 'P1', 'name' => 'نقطة', 'city' => 'جدة', 'is_active' => 1];
        $this->post(route('courier.network.store'), $base + ['type' => 'locker', 'counts' => ['S' => 0]])->assertSessionHasErrors('counts.S');
        $this->post(route('courier.network.store'), $base + ['type' => 'branch'])->assertSessionHasErrors('branch_id');
        $this->post(route('courier.network.store'), $base + ['type' => 'point', 'national_address' => '1234ABCD'])->assertSessionHasErrors('national_address');
        $this->post(route('courier.network.store'), ['type' => 'point', 'code' => 'HUB1'] + $base)->assertSessionHasErrors('code');

        $this->post(route('courier.network.store'), $base + ['type' => 'point', 'operator' => 'صيدلية النهدي', 'open' => '09:00', 'close' => '23:00', 'days' => [0, 1, 2]])->assertSessionHasNoErrors();
        $p = ServicePoint::where(['establishment_id' => $this->est(), 'code' => 'P1'])->firstOrFail();
        $this->assertEquals(['always' => false, 'open' => '09:00', 'close' => '23:00', 'days' => [0, 1, 2]], $p->hours);
        $this->assertSame('صيدلية النهدي', $p->operator);

        // منشأة أخرى لا ترى نقاط غيرها
        $other = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($other)->put(route('courier.network.update', $p), $base + ['type' => 'point'])->assertNotFound();
    }

    public function test_shipment_types_keep_their_category_rules(): void
    {
        $this->actingAs($this->owner);
        $data = ['category' => 'animal', 'code' => 'birds', 'name' => 'طيور', 'max_weight' => 10, 'methods' => ['door', 'locker'], 'is_active' => 1];
        $this->post(route('courier.types.store'), $data)->assertSessionHasErrors('methods');
        $this->post(route('courier.types.store'), ['methods' => ['door', 'branch'], 'vet_certificate' => 1, 'cage' => 1, 'animal_hours' => 6] + $data)->assertSessionHasNoErrors();
        $birds = ShipmentType::where(['establishment_id' => $this->est(), 'code' => 'BIRDS'])->firstOrFail();
        $this->assertSame(['door', 'branch'], $birds->methods());
        $this->assertTrue($birds->config()['vet_certificate']);
        $this->assertSame(6, $birds->config()['max_hours']);

        // المبرد يحتاج نطاق حرارة صحيحًا
        $cold = ['category' => 'cold', 'code' => 'PHARMA', 'name' => 'أدوية مبردة', 'max_weight' => 5, 'methods' => ['door'], 'is_active' => 1];
        $this->post(route('courier.types.store'), $cold)->assertSessionHasErrors(['temp_min', 'temp_max']);
        $this->post(route('courier.types.store'), $cold + ['temp_min' => 8, 'temp_max' => 2])->assertSessionHasErrors('temp_max');
        $this->post(route('courier.types.store'), $cold + ['temp_min' => 2, 'temp_max' => 8, 'temp_log' => 1])->assertSessionHasNoErrors();
        $pharma = ShipmentType::where(['establishment_id' => $this->est(), 'code' => 'PHARMA'])->firstOrFail();
        $this->assertTrue($pharma->isTemperatureControlled());
        $this->assertEquals(8, $pharma->config()['temp_max']);

        // نوع عليه قائمة أسعار يُوقف بدل الحذف
        RateCard::create(['establishment_id' => $this->est(), 'name' => 'أدوية', 'shipment_type_id' => $pharma->id, 'base_price' => 40]);
        $this->delete(route('courier.types.destroy', $pharma))->assertSessionHas('warning');
        $this->assertFalse($pharma->fresh()->is_active);
        $this->delete(route('courier.types.destroy', $birds))->assertSessionHas('status');
        $this->assertNull($birds->fresh());
    }

    public function test_the_most_specific_rate_card_prices_the_shipment(): void
    {
        $est = $this->est();
        $cold = ShipmentType::where(['establishment_id' => $est, 'code' => 'COLD'])->firstOrFail();
        // داخل المدينة: 20 حتى 5 كجم، و2 لكل كيلو زائد، والخزانة -5، والتحصيل 10
        $q = Rates::quote($est, ['from' => 'الرياض', 'to' => 'رياض', 'weight' => 7.2, 'method' => 'locker', 'cod' => 100]);
        $this->assertSame('داخل المدينة', $q['card']->name);
        $this->assertSame(6.0, $q['extra']); // 2.2 كجم تُقرّب إلى 3
        $this->assertSame(20 + 6 - 5 + 10.0, $q['total']);

        // بين المدن مع رسوم النوع المبرد
        $q = Rates::quote($est, ['from' => 'الرياض', 'to' => 'جدة', 'weight' => 3, 'type' => $cold]);
        $this->assertSame('بين المدن', $q['card']->name);
        $this->assertSame(30 + 15.0, $q['total']);

        // مسار محدد أخص من «بين المدن»، وعقد التاجر أخص من كل شيء
        $this->actingAs($this->owner)->post(route('courier.rates.store'), ['name' => 'الرياض ← جدة', 'scope' => 'route', 'from_city' => 'الرياض', 'to_city' => 'جدّة ',
            'base_weight' => 5, 'base_price' => 25, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('الرياض ← جدة', Rates::quote($est, ['from' => 'الرياض', 'to' => 'جدّة', 'weight' => 1])['card']->name);
        $this->assertSame('بين المدن', Rates::quote($est, ['from' => 'جدة', 'to' => 'الرياض', 'weight' => 1])['card']->name);

        $merchant = Party::create(['establishment_id' => $est, 'name' => 'متجر نون', 'phone' => '0559998877']);
        $this->post(route('courier.rates.store'), ['name' => 'عقد نون', 'scope' => 'any', 'party_id' => $merchant->id, 'base_weight' => 10, 'base_price' => 12,
            'cod_fee' => 0, 'cod_percent' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $q = Rates::quote($est, ['from' => 'الرياض', 'to' => 'جدة', 'weight' => 2, 'party_id' => $merchant->id, 'cod' => 300]);
        $this->assertSame('عقد نون', $q['card']->name);
        $this->assertSame(12 + 3.0, $q['total']);
        $this->assertSame('الرياض ← جدة', Rates::quote($est, ['from' => 'الرياض', 'to' => 'جدة', 'weight' => 2])['card']->name, 'العقد لغير صاحبه لا ينطبق');

        // الحاسبة في الصفحة
        $this->get(route('courier.rates.index', ['qf' => 'الرياض', 'qt' => 'الرياض', 'qw' => 2, 'qm' => 'door']))->assertOk()->assertSee('data-quote', false);
        RateCard::where('establishment_id', $est)->update(['is_active' => false]);
        $this->assertNull(Rates::quote($est, ['from' => 'الرياض', 'to' => 'جدة', 'weight' => 1]));
        $this->get(route('courier.rates.index', ['qf' => 'الرياض', 'qt' => 'جدة', 'qw' => 1]))->assertOk()->assertSee('لا قائمة أسعار تنطبق على هذه الشحنة.');
    }

    public function test_compartment_fit_checks_every_orientation(): void
    {
        $this->assertTrue(LockerCompartment::fits('S', [10, 40, 30]));
        $this->assertFalse(LockerCompartment::fits('S', [41, 30, 10]));
        $this->assertTrue(LockerCompartment::fits('XL', [55, 60, 35]));
        $this->assertFalse(LockerCompartment::fits('XX', [1, 1, 1]));
    }

    public function test_switching_an_activity_to_courier_after_platform_approval_prepares_the_network(): void
    {
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $retail = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $act = Activity::where(['establishment_id' => $retail->establishment_id, 'is_primary' => true])->firstOrFail();
        $this->actingAs($retail)->from(route('structure'))->post(route('activity-access.change'), ['type' => 'change', 'activity_id' => $act->id, 'kind' => 'last_mile', 'reason' => 'صرنا شركة توصيل'])
            ->assertSessionHasNoErrors();
        $req = SectorRequest::where(['establishment_id' => $retail->establishment_id, 'type' => 'change'])->firstOrFail();
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->from(route('admin.stores.show', $req->establishment_id))
            ->post(route('admin.sector-requests.decide', $req), ['action' => 'approve'])->assertSessionHasNoErrors();

        $this->assertSame(['last_mile', 'courier'], [$act->fresh()->kind, $act->fresh()->mode]);
        $this->assertTrue(ServicePoint::where(['establishment_id' => $retail->establishment_id, 'type' => 'hub'])->exists());
        $this->assertTrue(ShipmentType::where('establishment_id', $retail->establishment_id)->exists());
        $this->assertTrue(Addons::on($retail->establishment->fresh(), 'courier'));
    }
}
