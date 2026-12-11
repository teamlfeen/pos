<?php

namespace Tests\Feature;

use App\Courier\Network;
use App\Courier\Shipments;
use App\Models\MessageLog;
use App\Models\Plan;
use App\Models\ServicePoint;
use App\Models\Shipment;
use App\Models\ShipmentType;
use App\Models\User;
use App\Services\MessageCredits;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** شركة الشحن والتوصيل، المرحلة 2 (TAS-3370): الشحنة بقطعها وسعرها، وشروط النوع، والحالات ورسائلها، والملصق، والتتبع العام */
class CourierShipmentTest extends TestCase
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

    private function type(string $code): ShipmentType
    {
        return ShipmentType::where(['establishment_id' => $this->owner->establishment_id, 'code' => $code])->firstOrFail();
    }

    private function payload(array $over = []): array
    {
        return array_replace([
            'shipment_type_id' => $this->type('PARCEL')->id, 'method' => 'door',
            'sender_name' => 'متجر الورد', 'sender_phone' => '0551112233', 'sender_city' => 'الرياض',
            'receiver_name' => 'سارة أحمد العتيبي', 'receiver_phone' => '0559876543', 'receiver_city' => 'رياض',
            'receiver_national_address' => 'rrrd 2929', 'reference' => 'ORD-77',
            'pieces' => [['weight' => 3, 'length' => 50, 'width' => 40, 'height' => 30], ['weight' => 2]],
        ], $over);
    }

    private function create(array $over = []): Shipment
    {
        $this->actingAs($this->owner)->post(route('courier.shipments.store'), $this->payload($over))->assertSessionHasNoErrors()->assertRedirect();

        return Shipment::query()->latest('id')->firstOrFail();
    }

    public function test_a_shipment_is_priced_by_the_chargeable_weight_with_a_barcode_per_piece(): void
    {
        $s = $this->create(['cod_amount' => 100]);

        // الفعلي 5 كجم، والحجمي 50×40×30÷5000 = 12 كجم، فالمحتسب 12
        $this->assertSame(5.0, $s->actual_weight);
        $this->assertSame(12.0, $s->volumetric_weight);
        $this->assertSame(12.0, $s->chargeable_weight);
        // «داخل المدينة» (الرياض = رياض): 20 حتى 5 كجم + 7 كجم × 2 + رسوم التحصيل 10
        $this->assertSame('داخل المدينة', $s->rateCard->name);
        $this->assertSame(44.0, $s->price);
        $this->assertSame('RRRD2929', $s->receiver_national_address);
        $this->assertTrue(Shipments::validNumber($s->number));
        $this->assertSame([$s->number.'-01', $s->number.'-02'], $s->pieces->pluck('barcode')->all());
        $this->assertSame(['created'], $s->events->pluck('status')->all());

        $this->actingAs($this->owner)->get(route('courier.shipments.index'))->assertOk()->assertSee($s->number)->assertSee('سارة أحمد العتيبي');
        $this->actingAs($this->owner)->get(route('courier.shipments.show', $s))->assertOk()->assertSee('44.00')->assertSee($s->number.'-02');
        $this->actingAs($this->owner)->get(route('courier.shipments.label', [$s, 'preview' => 1]))->assertOk()->assertSee($s->number.'-01')->assertSee('1 / 2');
        $this->actingAs($this->owner)->get(route('courier.shipments.label', [$s, 'piece' => 2, 'preview' => 1]))->assertOk()->assertDontSee($s->number.'-01');
    }

    public function test_the_type_rules_and_the_national_address_are_enforced(): void
    {
        $post = fn (array $over) => $this->actingAs($this->owner)->post(route('courier.shipments.store'), $this->payload($over));

        $post(['receiver_national_address' => ''])->assertSessionHasErrors('receiver_national_address');
        $post(['receiver_national_address' => 'RRR29'])->assertSessionHasErrors('receiver_national_address');
        // الحيوان لا يُترك في خزانة، ويحتاج شهادة بيطرية
        $post(['shipment_type_id' => $this->type('PET')->id, 'method' => 'locker'])->assertSessionHasErrors('method');
        $post(['shipment_type_id' => $this->type('PET')->id, 'pieces' => [['weight' => 6]]])->assertSessionHasErrors('vet_certificate');
        // المستندات: حد الوزن 2 كجم ولا تحصيل
        $post(['shipment_type_id' => $this->type('DOC')->id, 'pieces' => [['weight' => 3]]])->assertSessionHasErrors('pieces');
        $post(['shipment_type_id' => $this->type('DOC')->id, 'pieces' => [['weight' => 1]], 'cod_amount' => 50])->assertSessionHasErrors('cod_amount');
        // أبعاد أكبر من حد النوع (الطرود 120×80×80)
        $post(['pieces' => [['weight' => 4, 'length' => 130, 'width' => 20, 'height' => 20]]])->assertSessionHasErrors('pieces');
        $post(['pieces' => [['weight' => 0]]])->assertSessionHasErrors('pieces');
        $this->assertSame(0, Shipment::count());

        $pet = $this->create(['shipment_type_id' => $this->type('PET')->id, 'vet_certificate' => 1, 'receiver_city' => 'جدة', 'pieces' => [['weight' => 6]]]);
        // «بين المدن» 30 + 1 كجم × 3 + رسوم الحيوانات 50
        $this->assertSame(83.0, $pet->price);
        $this->assertTrue($pet->extra['vet_certificate']);
        $cold = $this->create(['shipment_type_id' => $this->type('COLD')->id, 'pieces' => [['weight' => 2]]]);
        $this->assertSame([2, 8], [$cold->extra['temp_min'], $cold->extra['temp_max']]);
        $this->actingAs($this->owner)->get(route('courier.shipments.label', [$cold, 'preview' => 1]))->assertOk()->assertSee('مبرد 2 إلى 8 °م');
    }

    public function test_locker_delivery_needs_a_locker_with_a_compartment_that_fits(): void
    {
        $locker = ServicePoint::create(['establishment_id' => $this->owner->establishment_id, 'type' => 'locker', 'code' => 'LK1', 'name' => 'خزانة العليا',
            'city' => 'الرياض', 'services' => ['pickup', 'dropoff'], 'max_weight' => 10]);
        Network::syncCompartments($locker, ['S' => 2, 'M' => 1]);
        $big = ['weight' => 3, 'length' => 40, 'width' => 30, 'height' => 35];

        $base = ['method' => 'locker', 'receiver_national_address' => null];
        $this->actingAs($this->owner)->post(route('courier.shipments.store'), $this->payload($base + ['pieces' => [['weight' => 2]]]))->assertSessionHasErrors('destination_point_id');
        $this->actingAs($this->owner)->post(route('courier.shipments.store'), $this->payload($base + ['destination_point_id' => $locker->id, 'pieces' => [$big]]))->assertSessionHasErrors('destination_point_id');
        $this->actingAs($this->owner)->post(route('courier.shipments.store'), $this->payload($base + ['destination_point_id' => $locker->id, 'pieces' => [['weight' => 11]]]))->assertSessionHasErrors('destination_point_id');
        // المبرد يحتاج خانة مبردة، ولا خانة مبردة هنا (والمبرد لا يُسلَّم في خزانة أصلًا)
        $this->actingAs($this->owner)->post(route('courier.shipments.store'), $this->payload($base + ['shipment_type_id' => $this->type('COLD')->id, 'destination_point_id' => $locker->id, 'pieces' => [['weight' => 1]]]))->assertSessionHasErrors('method');

        $s = $this->create($base + ['destination_point_id' => $locker->id, 'pieces' => [['weight' => 2, 'length' => 30, 'width' => 25, 'height' => 18]]]);
        // داخل المدينة 20، والخزانة −5
        $this->assertSame(15.0, $s->price);
        $this->assertSame($locker->id, $s->destination_point_id);
        $this->assertNull($s->receiver_national_address);
        $this->assertSame(['door' => false, 'ready' => true], ['door' => in_array('out_for_delivery', Shipments::next($s->fresh()->forceFill(['status' => 'at_hub'])), true),
            'ready' => in_array('ready_for_pickup', Shipments::next($s->fresh()->forceFill(['status' => 'at_hub'])), true)]);
    }

    public function test_status_moves_follow_the_flow_and_notify_the_receiver(): void
    {
        config(['services.sms.driver' => 'log']);
        MessageCredits::move($this->owner->establishment_id, 'grant', 50);
        $hub = ServicePoint::where(['establishment_id' => $this->owner->establishment_id, 'type' => 'hub'])->firstOrFail();
        $s = $this->create(['cod_amount' => 75]);
        $this->assertTrue($s->events()->sole()->notified);
        $this->assertSame(1, MessageLog::where(['kind' => 'shipment_status', 'status' => 'sent'])->count());

        $move = fn (string $status, array $more = []) => $this->actingAs($this->owner)->post(route('courier.shipments.status', $s), ['status' => $status] + $more);
        $move('picked_up')->assertSessionHasNoErrors();
        $move('at_hub', ['service_point_id' => $hub->id])->assertSessionHasNoErrors();
        $this->assertSame($hub->id, $s->fresh()->current_point_id);
        // التوصيل للباب لا يمر بنقطة استلام
        $move('ready_for_pickup')->assertSessionHasErrors('status');
        $move('out_for_delivery')->assertSessionHasNoErrors();
        $move('failed')->assertSessionHasErrors('note');
        $move('failed', ['note' => 'الهاتف مغلق'])->assertSessionHasNoErrors();
        $move('out_for_delivery')->assertSessionHasNoErrors();
        // التسليم بإثباته من نافذته، لا بتغيير الحالة
        $move('delivered')->assertSessionHasErrors('status');
        $this->actingAs($this->owner)->post(route('courier.shipments.deliver', $s), ['recipient_name' => 'سارة', 'cod_method' => 'cash'])->assertSessionHasNoErrors();

        $s->refresh();
        $this->assertSame('delivered', $s->status);
        $this->assertNotNull($s->delivered_at);
        $this->assertSame(1, $s->attempts);
        $this->assertSame(['created', 'picked_up', 'at_hub', 'out_for_delivery', 'failed', 'out_for_delivery', 'delivered'], $s->events->pluck('status')->all());
        // يُبلَّغ المستلم بالإنشاء، والخروج للتوصيل مرتين، والتعذّر، والتسليم
        $this->assertSame(5, MessageLog::where('kind', 'shipment_status')->count());
        $this->assertStringContainsString('75.00', Shipments::message($s, 'out_for_delivery'));
        $this->assertStringContainsString($s->trackUrl(), Shipments::message($s, 'created'));
        // لا انتقال بعد التسليم، ولا إلغاء
        $move('returning')->assertSessionHasErrors('status');
        $this->actingAs($this->owner)->post(route('courier.shipments.cancel', $s))->assertSessionHasErrors('status');
    }

    public function test_only_a_shipment_not_yet_picked_up_can_be_cancelled(): void
    {
        $a = $this->create();
        $this->actingAs($this->owner)->post(route('courier.shipments.cancel', $a), ['note' => 'طلب المرسل'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $a->fresh()->status);
        $this->actingAs($this->owner)->post(route('courier.shipments.status', $a), ['status' => 'cancelled'])->assertStatus(422);

        $b = $this->create();
        Shipments::advance($b, 'picked_up');
        $this->actingAs($this->owner)->post(route('courier.shipments.cancel', $b))->assertSessionHasErrors('status');
    }

    public function test_the_public_tracking_page_hides_the_receiver_details(): void
    {
        $s = $this->create(['cod_amount' => 40]);
        auth()->logout();

        $this->get(route('shipment.track', $s->token))->assertOk()->assertSee($s->number)->assertSee('سارة أ.')
            ->assertDontSee('سارة أحمد العتيبي')->assertDontSee('0559876543')->assertDontSee('RRRD2929')->assertSee('40.00');
        $this->get(route('shipment.track', str_repeat('a', 40)))->assertNotFound();

        $this->get(route('shipment.lookup'))->assertOk()->assertSee('رقم البوليصة');
        $this->get(route('shipment.lookup', ['number' => $s->number, 'phone' => '0000']))->assertRedirect(route('shipment.lookup'))->assertSessionHasErrors('number');
        $this->get(route('shipment.lookup', ['number' => '123456789012', 'phone' => '6543']))->assertSessionHasErrors('number');
        $this->get(route('shipment.lookup', ['number' => $s->number, 'phone' => '6543']))->assertRedirect(route('shipment.track', $s->token));
    }

    public function test_another_establishment_cannot_open_the_shipment(): void
    {
        $s = $this->create();
        $other = User::where('email', '!=', 'ship@courier.test')->whereNotNull('establishment_id')->where('establishment_id', '!=', $s->establishment_id)->firstOrFail();
        $this->actingAs($other)->get(route('courier.shipments.show', $s))->assertNotFound();
        $this->actingAs($other)->post(route('courier.shipments.status', $s), ['status' => 'picked_up'])->assertNotFound();
    }
}
