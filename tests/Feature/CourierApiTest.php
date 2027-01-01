<?php

namespace Tests\Feature;

use App\Models\CourierRun;
use App\Models\Manifest;
use App\Models\Plan;
use App\Models\Role;
use App\Models\ServicePoint;
use App\Models\Shipment;
use App\Models\ShipmentType;
use App\Models\User;
use App\Services\MessageCredits;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** شركة الشحن في تطبيق الموظف، المرحلة 4 (TAS-3370): الجولة والتسليم بالإثبات، والمسح في المحطة، وكشوف التحميل عبر API v1 */
class CourierApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private ServicePoint $hub;

    private ServicePoint $branch;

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
        $est = $this->owner->establishment_id;
        $this->hub = ServicePoint::where(['establishment_id' => $est, 'type' => 'hub'])->firstOrFail();
        $this->branch = ServicePoint::where(['establishment_id' => $est, 'type' => 'branch'])->firstOrFail();
        config(['services.sms.driver' => 'log']);
        MessageCredits::move($est, 'grant', 100);
    }

    private function employee(string $role, string $email): User
    {
        return User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'سالم '.$role, 'email' => $email,
            'role' => 'employee', 'role_id' => Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => $role])->value('id'),
            'password' => 'Pass@1234', 'phone' => '0550003'.random_int(100, 999), 'is_active' => true]);
    }

    private function create(array $over = []): Shipment
    {
        $this->actingAs($this->owner)->post(route('courier.shipments.store'), array_replace([
            'shipment_type_id' => ShipmentType::where(['establishment_id' => $this->owner->establishment_id, 'code' => 'PARCEL'])->value('id'), 'method' => 'door',
            'sender_name' => 'متجر الورد', 'sender_phone' => '0551112233', 'sender_city' => 'الرياض',
            'receiver_name' => 'سارة أحمد', 'receiver_phone' => '0559876543', 'receiver_city' => 'الرياض', 'receiver_national_address' => 'RRRD2929',
            'pieces' => [['weight' => 3], ['weight' => 2]],
        ], $over))->assertSessionHasNoErrors();

        return Shipment::query()->latest('id')->firstOrFail();
    }

    public function test_a_station_employee_scans_pieces_and_loads_and_receives_a_manifest_from_the_app(): void
    {
        $s = $this->create();
        Sanctum::actingAs($this->employee('موظف فرز', 'sorter@courier.test'));

        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.establishment.courier', true);
        $index = $this->getJson('/api/v1/courier')->assertOk();
        $this->assertSame($this->hub->public_id, $index->json('data.points.0.key'));
        $this->assertNull($index->json('data.run'));

        $this->postJson('/api/v1/courier/scan', ['code' => $s->number.'-01', 'point' => $this->hub->public_id])->assertOk()
            ->assertJson(['data' => ['number' => $s->number, 'scanned' => 1, 'total' => 2, 'changed' => true]]);
        $this->postJson('/api/v1/courier/scan', ['code' => $s->number.'-02', 'point' => $this->hub->public_id])->assertOk()
            ->assertJson(['data' => ['scanned' => 2, 'changed' => false]]);
        $this->assertSame(['at_hub', $this->hub->id], [$s->fresh()->status, $s->fresh()->current_point_id]);
        $this->postJson('/api/v1/courier/scan', ['code' => '999999999999', 'point' => $this->hub->public_id])->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->actingAs($this->owner)->post(route('courier.manifests.store'), ['from_point_id' => $this->hub->id, 'to_point_id' => $this->branch->id]);
        $m = Manifest::query()->latest('id')->firstOrFail();
        $this->assertSame($m->public_id, $this->getJson('/api/v1/courier')->json('data.manifests.0.key'));
        $this->postJson("/api/v1/courier/manifests/{$m->public_id}/load", ['code' => $s->number])->assertOk()->assertJson(['data' => ['count' => 1]]);
        $this->actingAs($this->owner)->post(route('courier.manifests.dispatch', $m))->assertSessionHasNoErrors();

        Sanctum::actingAs(User::where('email', 'sorter@courier.test')->firstOrFail());
        $this->postJson("/api/v1/courier/manifests/{$m->public_id}/receive", ['code' => $s->number.'-01'])->assertOk()
            ->assertJson(['data' => ['received' => 1, 'count' => 1, 'scanned' => 1, 'total' => 2]]);
        $this->getJson('/api/v1/courier')->assertOk()->assertJsonPath('data.manifests.0.received', 1);
    }

    public function test_the_driver_starts_the_run_and_delivers_with_proof_or_records_a_failure(): void
    {
        Storage::fake('local');
        $driver = $this->employee('موظف نقطة استلام', 'driver@courier.test');
        $other = $this->employee('موظف نقطة استلام', 'driver2@courier.test');
        $type = ShipmentType::where(['establishment_id' => $this->owner->establishment_id, 'code' => 'PARCEL'])->firstOrFail();
        $type->update(['settings' => array_merge($type->settings ?? [], ['signature' => true])]);
        $a = $this->create(['cod_amount' => 100]);
        $b = $this->create(['receiver_name' => 'خالد']);
        foreach ([$a, $b] as $s) {
            $this->actingAs($this->owner)->postJson(route('courier.scan.store'), ['code' => $s->number, 'point' => $this->branch->id])->assertOk();
        }
        $this->actingAs($this->owner)->post(route('courier.runs.store'), ['driver_id' => $driver->id, 'service_point_id' => $this->branch->id]);
        $run = CourierRun::query()->latest('id')->firstOrFail();
        foreach ([$a, $b] as $s) {
            $this->actingAs($this->owner)->postJson(route('courier.runs.assign', $run), ['code' => $s->number])->assertOk();
        }

        // مندوب آخر لا يرى الجولة ولا يبدؤها
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/courier')->assertOk()->assertJsonPath('data.run', null);
        $this->postJson("/api/v1/courier/runs/{$run->public_id}/start")->assertNotFound();

        Sanctum::actingAs($driver);
        $mine = $this->getJson('/api/v1/courier')->assertOk();
        $this->assertSame([$run->number, 'open', 2, 100.0], [$mine->json('data.run.number'), $mine->json('data.run.status'), count($mine->json('data.run.shipments')), (float) $mine->json('data.run.cod_expected')]);
        $this->assertSame(['RRRD2929', true], [$mine->json('data.run.shipments.0.receiver.national_address'), $mine->json('data.run.shipments.0.needs.signature')]);

        $this->postJson("/api/v1/courier/runs/{$run->public_id}/start")->assertOk()->assertJsonPath('data.status', 'out');
        $this->assertSame('out_for_delivery', $a->fresh()->status);

        // التتبع الحي: موقع المندوب يظهر للمستلم أثناء الجولة، ويختفي إن انقطع ربع ساعة
        $this->postJson('/api/v1/courier/ping', ['lat' => 'x', 'lng' => 46.7])->assertUnprocessable()->assertJsonValidationErrors('lat');
        $this->postJson('/api/v1/courier/ping', ['lat' => 24.7136, 'lng' => 46.6753])->assertOk()->assertJsonPath('data.tracking', true);
        $this->assertEqualsWithDelta(24.7136, $run->fresh()->last_lat, 0.0001);
        $this->get(route('shipment.track', $a->fresh()->token))->assertOk()->assertSee('المندوب في الطريق إليك')->assertSee('24.7136,46.6753', false);
        $this->travel(16)->minutes();
        $this->get(route('shipment.track', $a->fresh()->token))->assertOk()->assertDontSee('المندوب في الطريق إليك');
        $this->travelBack();

        $this->postJson("/api/v1/courier/shipments/{$a->public_id}/deliver", ['recipient_name' => 'سارة', 'cod_method' => 'cash'])
            ->assertUnprocessable()->assertJsonValidationErrors('signature');
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        $this->post("/api/v1/courier/shipments/{$a->public_id}/deliver", ['recipient_name' => 'سارة', 'relation' => 'family', 'cod_method' => 'cash',
            'code' => $a->delivery_code, 'signature' => $png, 'photo' => UploadedFile::fake()->image('door.jpg')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.status', 'delivered');
        $a->refresh();
        $this->assertSame(['سارة', 'family', 100.0], [$a->pod['name'], $a->pod['relation'], $a->cod_collected]);
        Storage::disk('local')->assertExists([$a->pod_signature_path, $a->pod_photo_path]);

        $this->postJson("/api/v1/courier/shipments/{$b->public_id}/fail", [])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson("/api/v1/courier/shipments/{$b->public_id}/fail", ['note' => 'المستلم لا يرد'])->assertOk()->assertJsonPath('data.note', 'المستلم لا يرد');
        $after = $this->getJson('/api/v1/courier')->assertOk();
        $this->assertSame(100.0, (float) $after->json('data.run.cod_collected'));

        // مندوب آخر لا يسلّم شحنة في جولة غيره
        Sanctum::actingAs($other);
        $this->postJson("/api/v1/courier/shipments/{$b->public_id}/fail", ['note' => 'x'])->assertNotFound();
        $this->postJson('/api/v1/courier/ping', ['lat' => 21.5, 'lng' => 39.2])->assertOk()->assertJsonPath('data.tracking', false);
    }

    public function test_the_pickup_point_hands_a_ready_shipment_over_with_the_delivery_code(): void
    {
        $s = $this->create(['method' => 'branch', 'destination_point_id' => $this->branch->id, 'receiver_national_address' => null]);
        $clerk = $this->employee('موظف نقطة استلام', 'clerk@courier.test');
        Sanctum::actingAs($clerk);
        $this->postJson('/api/v1/courier/lookup', ['code' => $s->number])->assertOk()->assertJsonPath('data.deliverable', false);
        $this->postJson('/api/v1/courier/scan', ['code' => $s->number, 'point' => $this->branch->public_id])->assertOk();
        $s->refresh();
        $this->assertSame('ready_for_pickup', $s->status);

        $this->postJson('/api/v1/courier/lookup', ['code' => $s->number.'-02'])->assertOk()
            ->assertJson(['data' => ['key' => $s->public_id, 'deliverable' => true, 'point' => ['key' => $this->branch->public_id]]]);
        $this->postJson("/api/v1/courier/shipments/{$s->public_id}/deliver", ['recipient_name' => 'سارة'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson("/api/v1/courier/shipments/{$s->public_id}/deliver", ['recipient_name' => 'سارة', 'code' => $s->delivery_code])
            ->assertOk()->assertJsonPath('data.status', 'delivered');
    }

    public function test_a_stale_copy_cannot_deliver_or_fail_a_shipment_already_delivered(): void
    {
        // نقرتان على «تم التسليم» (أو جهازان): كل طلب يقرأ الشحنة «جاهزة» قبل أن يُحفظ الأول
        $s = $this->create(['method' => 'branch', 'destination_point_id' => $this->branch->id, 'receiver_national_address' => null]);
        $clerk = $this->employee('موظف نقطة استلام', 'clerk@courier.test');
        Sanctum::actingAs($clerk);
        $this->postJson('/api/v1/courier/scan', ['code' => $s->number, 'point' => $this->branch->public_id])->assertOk();
        $s->refresh();
        $stale = Shipment::find($s->id);
        $other = Shipment::find($s->id);
        \App\Courier\Operations::deliver(Shipment::find($s->id), ['recipient_name' => 'سارة', 'code' => $s->delivery_code], null, null, $clerk);
        foreach (['deliver' => fn () => \App\Courier\Operations::deliver($stale, ['recipient_name' => 'سارة', 'code' => $s->delivery_code], null, null, $clerk),
            'fail' => fn () => \App\Courier\Operations::fail($other, 'لم يرد', $clerk)] as $op => $call) {
            try {
                $call();
                $this->fail("$op نجح على شحنة مسلّمة");
            } catch (\Illuminate\Validation\ValidationException) {
            }
        }
        $this->assertSame('delivered', $s->fresh()->status);
        $this->assertSame(1, $s->events()->where('status', 'delivered')->count());
        $this->assertSame(0, $s->events()->where('status', 'failed')->count());
    }

    public function test_a_store_without_the_courier_addon_or_permission_is_refused(): void
    {
        $s = $this->create();
        $cashier = User::where('email', '!=', 'ship@courier.test')->whereNotNull('establishment_id')->where('establishment_id', '!=', $s->establishment_id)->firstOrFail();
        Sanctum::actingAs($cashier);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.establishment.courier', false);
        $this->getJson('/api/v1/courier')->assertNotFound();
        $this->postJson("/api/v1/courier/shipments/{$s->public_id}/fail", ['note' => 'x'])->assertNotFound();

        // موظف بلا صلاحية المخزون أو التوصيل
        $plain = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'محاسب', 'email' => 'acc@courier.test', 'role' => 'employee',
            'role_id' => null, 'password' => 'Pass@1234', 'phone' => '0550004111', 'is_active' => true]);
        Sanctum::actingAs($plain);
        $this->getJson('/api/v1/courier')->assertForbidden();

        // التطبيق يُظهر «الشحنات» حسب الإضافة
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.establishment.courier', true);
    }
}
