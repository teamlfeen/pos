<?php

namespace Tests\Feature;

use App\Courier\Lockers;
use App\Courier\Shipments;
use App\Models\Plan;
use App\Models\ServicePoint;
use App\Models\Shipment;
use App\Models\ShipmentType;
use App\Models\User;
use App\Services\MessageCredits;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** الخزائن الذكية، المرحلة 5 (TAS-3370): الإيداع في أصغر خانة، والاستلام بالرمز أو QR على الجهاز، والحفظ والتمديد والإرجاع، والتحويل إلى خزانة */
class CourierLockerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private ServicePoint $hub;

    private ServicePoint $locker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'شركة السريع للشحن', 'owner_name' => 'ماجد', 'email' => 'ship@courier.test', 'phone' => '0501112255',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1',
            'business_mode' => 'courier', 'business_kind' => 'courier',
        ])->assertSessionHasNoErrors();
        $this->owner = User::where('email', 'ship@courier.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $this->hub = ServicePoint::where(['establishment_id' => $est, 'type' => 'hub'])->firstOrFail();
        $this->actingAs($this->owner)->post(route('courier.network.store'), [
            'type' => 'locker', 'code' => 'RUH-L1', 'name' => 'خزانة العليا', 'city' => 'الرياض', 'district' => 'العليا', 'hub_id' => $this->hub->id,
            'services' => ['pickup', 'dropoff'], 'counts' => ['S' => 2, 'M' => 2, 'L' => 1, 'XL' => 0], 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->locker = ServicePoint::where(['establishment_id' => $est, 'code' => 'RUH-L1'])->firstOrFail();
        config(['services.sms.driver' => 'log']);
        MessageCredits::move($est, 'grant', 100);
    }

    private function create(array $over = []): Shipment
    {
        $this->actingAs($this->owner)->post(route('courier.shipments.store'), array_replace([
            'shipment_type_id' => ShipmentType::where(['establishment_id' => $this->owner->establishment_id, 'code' => 'PARCEL'])->value('id'),
            'method' => 'locker', 'destination_point_id' => $this->locker->id,
            'sender_name' => 'متجر الورد', 'sender_phone' => '0551112233', 'sender_city' => 'الرياض',
            'receiver_name' => 'سارة أحمد', 'receiver_phone' => '0559876543', 'receiver_city' => 'الرياض', 'receiver_national_address' => 'RRRD2929',
            'pieces' => [['weight' => 1, 'length' => 30, 'width' => 20, 'height' => 8]],
        ], $over))->assertSessionHasNoErrors();

        return Shipment::query()->latest('id')->firstOrFail();
    }

    private function device(): string
    {
        $this->actingAs($this->owner)->post(route('courier.network.device', $this->locker))->assertSessionHas('device_token');

        return session('device_token');
    }

    public function test_deposit_uses_the_smallest_fitting_compartment_and_the_receiver_opens_it_with_the_pin_or_qr(): void
    {
        // الخزائن للشحنات المدفوعة مسبقًا
        $this->actingAs($this->owner)->post(route('courier.shipments.store'), [
            'shipment_type_id' => ShipmentType::where(['establishment_id' => $this->owner->establishment_id, 'code' => 'PARCEL'])->value('id'),
            'method' => 'locker', 'destination_point_id' => $this->locker->id, 'cod_amount' => 50,
            'sender_name' => 'متجر', 'sender_phone' => '0551112233', 'sender_city' => 'الرياض', 'receiver_name' => 'سارة', 'receiver_phone' => '0559876543',
            'receiver_city' => 'الرياض', 'pieces' => [['weight' => 1]],
        ])->assertSessionHasErrors('cod_amount');

        $a = $this->create();
        // قطعتان مكدستان بارتفاع 16 سم لا تتسعان في الصغيرة (10 سم)
        $b = $this->create(['pieces' => [['weight' => 1, 'length' => 30, 'width' => 20, 'height' => 8], ['weight' => 1, 'length' => 25, 'width' => 20, 'height' => 8]]]);

        $this->post(route('courier.network.deposit', $this->locker), ['code' => $a->number])->assertSessionHasNoErrors()->assertSessionHas('status');
        $a->refresh();
        $this->assertSame(['ready_for_pickup', 'S01'], [$a->status, $a->compartment->code]);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $a->delivery_code);
        $this->assertTrue($a->hold_until->between(now()->addDays(3)->subMinute(), now()->addDays(3)->addMinute()));
        $this->assertStringContainsString($a->delivery_code, Shipments::message($a, 'ready_for_pickup'));
        $this->assertSame('occupied', $a->compartment->status);

        // المسح في الخزانة من تطبيق المندوب إيداع أيضًا، ويرجع رقم الخانة (وتكراره لا يودع مرة ثانية)
        Sanctum::actingAs($this->owner);
        $this->postJson('/api/v1/courier/scan', ['code' => $b->number, 'point' => $this->locker->public_id])->assertOk()->assertJsonPath('data.compartment', 'M01');
        $this->postJson('/api/v1/courier/scan', ['code' => $b->number, 'point' => $this->locker->public_id])->assertOk()
            ->assertJsonPath('data.compartment', 'M01')->assertJsonPath('data.changed', false);

        // جهاز الخزانة: الخانات المطلوب فتحها ثم تأكيدها
        $token = $this->device();
        $this->getJson('/api/locker/status')->assertUnauthorized();
        $this->withToken('lk_wrong')->getJson('/api/locker/status')->assertUnauthorized();
        $this->withToken($token)->getJson('/api/locker/status')->assertOk()->assertJsonPath('data.open', ['M01', 'S01']);
        $this->withToken($token)->postJson('/api/locker/opened', ['codes' => ['S01', 'M01']])->assertOk()->assertJsonPath('data.acknowledged', 2);
        $this->withToken($token)->getJson('/api/locker/status')->assertOk()->assertJsonPath('data.open', []);

        // الرمز الخطأ 5 مرات يقفل الخزانة 15 دقيقة، حتى للرمز الصحيح
        $wrong = $a->delivery_code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->withToken($token)->postJson('/api/locker/pickup', ['pin' => $wrong])->assertUnprocessable();
        }
        $this->withToken($token)->postJson('/api/locker/pickup', ['pin' => $a->delivery_code])->assertStatus(429);
        $this->travel(16)->minutes();
        $this->withToken($token)->postJson('/api/locker/pickup', ['pin' => $a->delivery_code])->assertOk()->assertJsonPath('data.compartment', 'S01');
        $a->refresh();
        $this->assertSame(['delivered', 'locker', null], [$a->status, $a->pod['by'], $a->locker_compartment_id]);
        $this->assertSame('free', $this->locker->compartments()->where('code', 'S01')->value('status'));

        // QR من صفحة التتبع: token.code
        $b->refresh();
        $this->get(route('shipment.track', $b->token))->assertOk()->assertSee('امسح الرمز على شاشة الخزانة')->assertSee($b->delivery_code);
        $this->withToken($token)->postJson('/api/locker/pickup', ['pin' => $b->token.'.'.$b->delivery_code])->assertOk()->assertJsonPath('data.compartment', 'M01');
        $this->assertSame('delivered', $b->fresh()->status);

        // سجل الخزانة في اللوحة
        $this->actingAs($this->owner)->get(route('courier.network.show', $this->locker))->assertOk()->assertSee('رمز خطأ')->assertSee('استلام المستلم');
    }

    public function test_hold_period_reminds_extends_once_then_expires_for_collection(): void
    {
        $s = $this->create();
        $this->post(route('courier.network.deposit', $this->locker), ['code' => $s->number])->assertSessionHasNoErrors();

        $this->travel(47)->hours();
        $this->assertSame(['reminded' => 0, 'expired' => 0], Lockers::expire());
        $this->travel(2)->hours();
        $this->assertSame(['reminded' => 1, 'expired' => 0], Lockers::expire());
        $this->assertSame(['reminded' => 0, 'expired' => 0], Lockers::expire());

        $s->refresh();
        $before = $s->hold_until;
        $this->post(route('shipment.extend', $s->token))->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertTrue($s->fresh()->hold_until->eq($before->copy()->addDay()));
        $this->post(route('shipment.extend', $s->token))->assertSessionHasErrors('hold');

        $this->travel(2)->days();
        $this->assertSame(['reminded' => 0, 'expired' => 1], Lockers::expire());
        $s->refresh();
        $this->assertSame('returning', $s->status);
        $c = $s->compartment;
        $this->assertSame('occupied', $c->status);
        $this->travelBack();
        $this->actingAs($this->owner)->get(route('courier.network.show', $this->locker))->assertOk()->assertSee('للسحب');

        // فتح يدوي بسبب، ثم السحب يحرر الخانة
        $this->post(route('courier.network.compartments.open', [$this->locker, $c]), [])->assertSessionHasErrors('reason');
        $this->post(route('courier.network.compartments.open', [$this->locker, $c]), ['reason' => 'فحص الخانة'])->assertSessionHas('status');
        $this->post(route('courier.network.compartments.collect', [$this->locker, $c]))->assertSessionHas('status');
        $this->assertSame(['free', null], [$c->fresh()->status, $c->fresh()->shipment_id]);
        $this->assertNull($s->fresh()->locker_compartment_id);
        $this->post(route('courier.network.compartments.collect', [$this->locker, $c]))->assertSessionHasErrors('compartment');
    }

    public function test_the_receiver_redirects_a_failed_door_delivery_to_a_locker(): void
    {
        $s = $this->create(['method' => 'door', 'destination_point_id' => null]);
        $this->get(route('shipment.track', $s->token))->assertOk()->assertDontSee('استلمها من خزانة بدل التوصيل');

        $s->forceFill(['status' => 'failed'])->save();
        $this->get(route('shipment.track', $s->token))->assertOk()->assertSee('استلمها من خزانة بدل التوصيل')->assertSee('خزانة العليا');

        // خزانة شركة أخرى أو غير متاحة مرفوضة
        $this->from(route('shipment.track', $s->token))->post(route('shipment.redirect', $s->token), ['point' => $this->hub->public_id])->assertSessionHasErrors('point');
        $this->post(route('shipment.redirect', $s->token), ['point' => $this->locker->public_id])->assertSessionHasNoErrors()->assertSessionHas('status');
        $s->refresh();
        $this->assertSame(['locker', $this->locker->id, null], [$s->method, $s->destination_point_id, $s->delivery_code]);

        $c = Lockers::deposit($s, $this->locker, $this->owner);
        $this->assertSame(['ready_for_pickup', 'S01'], [$s->fresh()->status, $c->code]);
    }

    public function test_a_device_token_only_opens_its_own_locker(): void
    {
        $s = $this->create();
        $this->post(route('courier.network.deposit', $this->locker), ['code' => $s->number])->assertSessionHasNoErrors();
        $first = $this->device();
        $second = $this->device();
        $this->withToken($first)->getJson('/api/locker/status')->assertUnauthorized();

        $this->actingAs($this->owner)->post(route('courier.network.store'), [
            'type' => 'locker', 'code' => 'RUH-L2', 'name' => 'خزانة الملقا', 'city' => 'الرياض', 'hub_id' => $this->hub->id,
            'services' => ['pickup'], 'counts' => ['S' => 1], 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $other = ServicePoint::where('code', 'RUH-L2')->firstOrFail();
        $this->post(route('courier.network.device', $other));
        $this->withToken(session('device_token'))->postJson('/api/locker/pickup', ['pin' => $s->fresh()->delivery_code])->assertUnprocessable();
        $this->withToken($second)->postJson('/api/locker/pickup', ['pin' => $s->fresh()->delivery_code])->assertOk();
    }
}
