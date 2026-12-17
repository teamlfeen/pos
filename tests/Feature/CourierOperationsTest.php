<?php

namespace Tests\Feature;

use App\Courier\Operations;
use App\Courier\Shipments;
use App\Models\CourierRun;
use App\Models\Manifest;
use App\Models\MessageLog;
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
use Tests\TestCase;

/** شركة الشحن والتوصيل، المرحلة 3 (TAS-3370): المسح في المحطات، وكشوف التحميل، وجولات المندوبين، وإثبات التسليم */
class CourierOperationsTest extends TestCase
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
        return User::create(['establishment_id' => $this->owner->establishment_id, 'name' => $role === 'موظف فرز' ? 'فهد الفارز' : 'سالم المندوب', 'email' => $email,
            'role' => 'employee', 'role_id' => Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => $role])->value('id'),
            'password' => 'Pass@1234', 'phone' => '0550002'.random_int(100, 999), 'is_active' => true]);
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

    private function scan(string $code, ServicePoint $point, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->owner)->postJson(route('courier.scan.store'), ['code' => $code, 'point' => $point->id]);
    }

    public function test_scanning_pieces_at_a_station_moves_the_shipment_once_and_counts_the_missing_pieces(): void
    {
        $s = $this->create();
        $sorter = $this->employee('موظف فرز', 'sorter@courier.test');

        $this->scan($s->number.'-01', $this->hub, $sorter)->assertOk()->assertJson(['number' => $s->number, 'scanned' => 1, 'total' => 2, 'changed' => true]);
        $this->assertSame(['at_hub', $this->hub->id], [$s->fresh()->status, $s->fresh()->current_point_id]);
        // تكرار القطعة لا يكرر الحالة ولا العدد، والثانية تكمل الشحنة
        $this->scan($s->number.'-01', $this->hub, $sorter)->assertOk()->assertJson(['scanned' => 1, 'changed' => false]);
        $this->scan($s->number.'-02', $this->hub, $sorter)->assertOk()->assertJson(['scanned' => 2, 'total' => 2]);
        $this->assertSame(['created', 'at_hub'], $s->events()->pluck('status')->all());
        $this->assertSame(3, $s->scans()->count());

        $this->scan('999999999999', $this->hub)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->scan($s->number.'-07', $this->hub)->assertStatus(422);
        // موظف الفرز يمسح ويحمّل الكشوف، ولا يدير جولات المندوبين
        $this->actingAs($sorter)->get(route('courier.scan', ['point' => $this->hub->id]))->assertOk()->assertSee($s->number.'-02');
        $this->actingAs($sorter)->get(route('courier.manifests.index'))->assertOk();
        $this->actingAs($sorter)->get(route('courier.runs.index'))->assertForbidden();
    }

    public function test_a_pickup_shipment_is_ready_at_its_point_and_needs_the_delivery_code(): void
    {
        $point = ServicePoint::create(['establishment_id' => $this->owner->establishment_id, 'type' => 'point', 'code' => 'P1', 'name' => 'نقطة العليا',
            'city' => 'الرياض', 'services' => ['pickup', 'dropoff'], 'hub_id' => $this->hub->id]);
        $s = $this->create(['method' => 'point', 'destination_point_id' => $point->id, 'receiver_national_address' => null, 'pieces' => [['weight' => 1]], 'cod_amount' => 30]);

        $this->scan($s->number, $this->hub)->assertOk();
        $this->scan($s->number, $point)->assertOk();
        $s->refresh();
        $this->assertSame('ready_for_pickup', $s->status);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $s->delivery_code);
        $this->assertStringContainsString('رمز التسليم: '.$s->delivery_code, Shipments::message($s, 'ready_for_pickup'));
        $this->assertStringNotContainsString($s->delivery_code, $this->get(route('shipment.track', $s->token))->getContent());

        $deliver = fn (array $d) => $this->actingAs($this->owner)->post(route('courier.shipments.deliver', $s), $d);
        $deliver(['recipient_name' => 'سارة', 'cod_method' => 'cash'])->assertSessionHasErrors('code');
        $deliver(['recipient_name' => 'سارة', 'cod_method' => 'cash', 'code' => $s->delivery_code === '0000' ? '1111' : '0000'])->assertSessionHasErrors('code');
        $deliver(['recipient_name' => 'سارة', 'code' => $s->delivery_code])->assertSessionHasErrors('cod_method');
        $deliver(['recipient_name' => 'سارة', 'code' => $s->delivery_code, 'cod_method' => 'card'])->assertSessionHasNoErrors();
        $s->refresh();
        $this->assertSame(['delivered', 30.0, 'card', true], [$s->status, $s->cod_collected, $s->cod_method, $s->pod['code_ok']]);
    }

    public function test_a_manifest_loads_by_scan_travels_and_reports_what_did_not_arrive(): void
    {
        $a = $this->create();
        $b = $this->create(['receiver_name' => 'خالد']);
        $c = $this->create(['receiver_name' => 'منى']);
        foreach ([$a, $b] as $s) {
            $this->scan($s->number, $this->hub)->assertOk();
        }

        $this->actingAs($this->owner)->post(route('courier.manifests.store'), ['from_point_id' => $this->hub->id, 'to_point_id' => $this->hub->id])->assertSessionHasErrors('to_point_id');
        $this->actingAs($this->owner)->post(route('courier.manifests.store'), ['from_point_id' => $this->hub->id, 'to_point_id' => $this->branch->id, 'vehicle' => 'أ ب ج 1234'])->assertSessionHasNoErrors();
        $m = Manifest::query()->latest('id')->firstOrFail();
        $this->assertMatchesRegularExpression('/^MF-\d{6}-1$/', $m->number);

        $load = fn (string $code) => $this->actingAs($this->owner)->postJson(route('courier.manifests.load', $m), ['code' => $code]);
        $load($a->number.'-01')->assertOk()->assertJson(['count' => 1]);
        $load($b->number)->assertOk()->assertJson(['count' => 2]);
        // لم تُستلم في المركز بعد
        $load($c->number)->assertStatus(422);
        // لا تُخرج من الكشف شحنة ليست فيه، ولا يظهر رقمها
        $this->actingAs($this->owner)->delete(route('courier.manifests.unload', [$m, $c]))->assertNotFound();
        $this->actingAs($this->owner)->delete(route('courier.manifests.unload', [$m, $b]))->assertSessionHas('status');
        $this->assertSame(1, $m->shipments()->count());
        $load($b->number)->assertOk()->assertJson(['count' => 2]);
        // لا تُحمَّل في كشفين
        $this->actingAs($this->owner)->post(route('courier.manifests.store'), ['from_point_id' => $this->hub->id, 'to_point_id' => $this->branch->id]);
        $this->actingAs($this->owner)->postJson(route('courier.manifests.load', Manifest::query()->latest('id')->first()), ['code' => $a->number])->assertStatus(422);

        $this->actingAs($this->owner)->post(route('courier.manifests.dispatch', $m))->assertSessionHasNoErrors();
        $this->assertSame(['in_transit', 'in_transit'], [$a->fresh()->status, $b->fresh()->status]);
        $load($a->number)->assertStatus(422);

        $this->actingAs($this->owner)->postJson(route('courier.manifests.receive', $m), ['code' => $c->number])->assertStatus(422);
        $this->actingAs($this->owner)->postJson(route('courier.manifests.receive', $m), ['code' => $a->number.'-02'])->assertOk()->assertJson(['received' => 1, 'count' => 2, 'scanned' => 1]);
        $this->assertSame(['at_hub', $this->branch->id], [$a->fresh()->status, $a->fresh()->current_point_id]);

        $this->actingAs($this->owner)->post(route('courier.manifests.close', $m))->assertSessionHas('warning');
        $this->assertSame('received', $m->fresh()->status);
        $this->assertSame('in_transit', $b->fresh()->status);
        $this->assertStringContainsString($m->number, $b->events->last()->note);

        $this->actingAs($this->owner)->get(route('courier.manifests.show', $m))->assertOk()->assertSee($a->number)->assertSee('لم تصل');
        $this->actingAs($this->owner)->get(route('courier.manifests.print', $m))->assertOk()->assertSee($b->number)->assertSee('أ ب ج 1234');
    }

    public function test_a_courier_run_delivers_with_proof_and_closes_with_the_cash_handed(): void
    {
        Storage::fake('local');
        $driver = $this->employee('موظف نقطة استلام', 'driver@courier.test');
        $type = ShipmentType::where(['establishment_id' => $this->owner->establishment_id, 'code' => 'PARCEL'])->firstOrFail();
        $type->update(['settings' => array_merge($type->settings ?? [], ['signature' => true])]);
        $a = $this->create(['cod_amount' => 100]);
        $b = $this->create(['receiver_name' => 'خالد', 'cod_amount' => 50]);
        $pickup = $this->create(['method' => 'branch', 'destination_point_id' => $this->branch->id, 'receiver_national_address' => null]);
        foreach ([$a, $b, $pickup] as $s) {
            $this->scan($s->number, $this->branch)->assertOk();
        }
        $this->assertSame('ready_for_pickup', $pickup->fresh()->status);

        $this->actingAs($this->owner)->post(route('courier.runs.store'), ['driver_id' => $driver->id, 'service_point_id' => $this->branch->id])->assertSessionHasNoErrors();
        $run = CourierRun::query()->latest('id')->firstOrFail();
        $this->actingAs($this->owner)->post(route('courier.runs.store'), ['driver_id' => $driver->id, 'service_point_id' => $this->branch->id])->assertSessionHasErrors('driver_id');

        $this->actingAs($this->owner)->get(route('courier.runs.show', $run))->assertOk()->assertSee('امسح الشحنات لإسنادها إلى المندوب');
        $assign = fn (string $code) => $this->actingAs($this->owner)->postJson(route('courier.runs.assign', $run), ['code' => $code]);
        $assign($a->number.'-01')->assertOk()->assertJson(['count' => 1]);
        $assign($b->number)->assertOk()->assertJson(['count' => 2]);
        // الاستلام من نقطة لا يخرج مع مندوب
        $assign($pickup->number)->assertStatus(422);
        $sent = MessageLog::where('kind', 'shipment_status')->count();

        $this->actingAs($this->owner)->post(route('courier.runs.start', $run))->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame(['out_for_delivery', $driver->id], [$a->status, $a->driver_id]);
        $this->assertSame(150.0, $run->fresh()->cod_expected);
        $this->assertSame($sent + 2, MessageLog::where('kind', 'shipment_status')->count());
        $this->assertStringContainsString('رمز التسليم: '.$a->delivery_code, Shipments::message($a, 'out_for_delivery'));

        $this->actingAs($this->owner)->get(route('courier.runs.show', $run))->assertOk()->assertSee('deliverShipment(', false)->assertSee('failShipment(', false);
        $this->actingAs($this->owner)->get(route('courier.shipments.show', $b))->assertOk()->assertSee('تسليم الشحنة')->assertSee('dl-pad', false);

        // نوع الشحنة يتطلب التوقيع
        $deliver = fn (array $d) => $this->actingAs($this->owner)->post(route('courier.shipments.deliver', $a), $d);
        $deliver(['recipient_name' => 'سارة', 'cod_method' => 'cash'])->assertSessionHasErrors('signature');
        $png = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $deliver(['recipient_name' => 'سارة', 'relation' => 'self', 'cod_method' => 'cash', 'code' => $a->delivery_code, 'signature' => $png,
            'photo' => UploadedFile::fake()->image('door.jpg'), 'lat' => 24.7136, 'lng' => 46.6753])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame('delivered', $a->status);
        $this->assertSame(['سارة', 'self', 24.7136], [$a->pod['name'], $a->pod['relation'], $a->pod['lat']]);
        Storage::disk('local')->assertExists([$a->pod_signature_path, $a->pod_photo_path]);
        $this->actingAs($this->owner)->get(route('courier.shipments.pod', [$a, 'signature']))->assertOk();
        $this->actingAs($this->owner)->get(route('courier.shipments.show', $a))->assertOk()->assertSee('إثبات التسليم')->assertSee($run->number);

        $this->actingAs($this->owner)->post(route('courier.runs.close', $run), ['cod_handed' => 100])->assertSessionHasErrors('run');
        $this->actingAs($this->owner)->post(route('courier.shipments.fail', $b), [])->assertSessionHasErrors('note');
        $this->actingAs($this->owner)->post(route('courier.shipments.fail', $b), ['note' => 'المستلم لا يرد'])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->post(route('courier.runs.close', $run), ['cod_handed' => 90])->assertSessionHas('warning');
        $run->refresh();
        $this->assertSame(['closed', 100.0, 90.0, 10.0], [$run->status, $run->cod_collected, $run->cod_handed, $run->shortage()]);
        $b->refresh();
        $this->assertSame(['at_hub', $this->branch->id, null, 1], [$b->status, $b->current_point_id, $b->run_id, $b->attempts]);
        $this->assertSame($run->id, $a->fresh()->run_id);

        $this->actingAs($this->owner)->get(route('courier.runs.show', $run))->assertOk()->assertSee($a->number)->assertSee('90.00');
        $this->actingAs($this->owner)->get(route('courier.runs.print', $run))->assertOk()->assertSee($a->number);
        $this->actingAs($this->owner)->get(route('courier.runs.index'))->assertOk()->assertSee($run->number);
    }

    public function test_another_establishment_cannot_touch_the_operations(): void
    {
        $s = $this->create();
        $this->scan($s->number, $this->hub)->assertOk();
        $this->actingAs($this->owner)->post(route('courier.manifests.store'), ['from_point_id' => $this->hub->id, 'to_point_id' => $this->branch->id]);
        $m = Manifest::query()->latest('id')->firstOrFail();
        $other = User::where('email', '!=', 'ship@courier.test')->whereNotNull('establishment_id')->where('establishment_id', '!=', $s->establishment_id)->firstOrFail();

        // متجر بلا إضافة الشحن: المسار مقفل
        $this->actingAs($other)->postJson(route('courier.scan.store'), ['code' => $s->number, 'point' => $this->hub->id])->assertNotFound();
        $this->actingAs($other)->get(route('courier.manifests.show', $m))->assertNotFound();
        // ولا تُقرأ شحنة منشأة أخرى برقمها
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        Operations::resolve($other->establishment, $s->number);
    }
}
