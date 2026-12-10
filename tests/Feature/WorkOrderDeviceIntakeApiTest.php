<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** استقبال الأجهزة (قائمة الفحص ورسمة الجهاز ورمز القفل) ودور «موظف استقبال» في تطبيق الموظف (TAS-3286) */
class WorkOrderDeviceIntakeApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->branch = $this->owner->branchIds()->first();
        Sanctum::actingAs($this->owner);
    }

    private function device(array $extra = []): array
    {
        return $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branch, 'kind' => 'device', 'customer_name' => 'نورة', 'customer_phone' => '0551112233',
            'item' => 'آيفون 13 برو', 'identifier' => '356789104563217', 'problem' => 'الشاشة لا تستجيب', 'estimate' => 450,
            'intake' => [
                'passcode' => '1470', 'accessories' => ['الشاحن', 'الغطاء'],
                'damage' => [['v' => 'screen', 'x' => 50, 'y' => 30, 'note' => 'شرخ في الزاوية'], ['v' => 'side', 'x' => 10, 'y' => 10, 'note' => 'منظر سيارة']],
                'checks' => ['screen' => ['s' => 'damaged', 'note' => 'اللمس لا يعمل'], 'battery' => ['s' => 'attention'], 'tires' => ['s' => 'ok']],
                'odometer' => 1200,
            ],
            ...$extra,
        ])->assertCreated()->json('data');
    }

    private function clerk(): User
    {
        $u = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'ريم الاستقبال', 'email' => 'intake@test.sa', 'role' => 'employee',
            'role_id' => Role::where('establishment_id', $this->owner->establishment_id)->where('name', 'موظف استقبال')->value('id'), 'password' => 'Pass@1234']);
        $u->branches()->attach($this->branch);

        return $u;
    }

    public function test_meta_gives_each_kind_its_checklist_drawing_and_labels(): void
    {
        $this->getJson('/api/v1/work-orders/meta')->assertOk()
            ->assertJsonPath('data.views.0.key', 'side')
            ->assertJsonPath('data.checks.0.key', 'body')
            ->assertJsonPath('data.by_kind.vehicle.views.0.key', 'side')
            ->assertJsonPath('data.by_kind.vehicle.odometer', true)
            ->assertJsonPath('data.by_kind.device.checks.0.key', 'screen')
            ->assertJsonCount(count(WorkOrder::DEVICE_CHECKS), 'data.by_kind.device.checks')
            ->assertJsonPath('data.by_kind.device.views.0.key', 'screen')
            ->assertJsonPath('data.by_kind.device.views.3.key', 'laptop')
            ->assertJsonPath('data.by_kind.device.passcode', true)
            ->assertJsonPath('data.by_kind.device.fuel', false)
            ->assertJsonPath('data.by_kind.device.identifier_label', 'الرقم التسلسلي / IMEI')
            ->assertJsonPath('data.by_kind.device.accessories.0', 'الشاحن');
    }

    public function test_device_intake_keeps_its_own_checks_and_drawing_points_only(): void
    {
        $o = $this->device();
        $this->assertSame('1470', $o['intake']['passcode']);
        $this->assertSame(['screen', 'battery'], array_keys(WorkOrder::orderedChecks($o['intake']['checks'], 'device')));
        $this->assertSame(['s' => 'damaged', 'note' => 'اللمس لا يعمل'], $o['intake']['checks']['screen']);
        $this->assertCount(1, $o['intake']['damage']);
        $this->assertSame('screen', $o['intake']['damage'][0]['v']);
        $this->assertArrayNotHasKey('odometer', $o['intake']);
        $this->assertEquals(450, $o['estimate']);

        // صفحة الأمر وتقرير الفحص يعرضان رسمة الجهاز وقائمته وتسمياته
        $order = WorkOrder::where('public_id', $o['key'])->first();
        $this->actingAs($this->owner)->get(route('work-orders.show', $order))->assertOk()
            ->assertSee('رسمة الجهاز')->assertSee('data-view="screen"', false)->assertDontSee('data-view="side"', false)->assertSee('الشاشة واللمس');
        $share = $this->postJson("/api/v1/work-orders/{$o['key']}/share")->assertOk()->json('data');
        $this->assertStringContainsString('عند استلامه', $share['text']);
        $this->get($share['url'])->assertOk()->assertSee('الجهاز المستلم')->assertSee('الرقم التسلسلي / IMEI')
            ->assertSee('الشاشة واللمس')->assertSee('الأمام والشاشة')->assertDontSee('قراءة العداد');
        $pdf = $this->get($share['pdf_url'])->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
    }

    public function test_vehicle_drawing_rejects_device_views(): void
    {
        $o = $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branch, 'kind' => 'vehicle', 'customer_name' => 'سالم', 'item' => 'كامري', 'problem' => 'فحص',
            'intake' => ['damage' => [['v' => 'rear', 'x' => 5, 'y' => 5], ['v' => 'front', 'x' => 20, 'y' => 60]], 'checks' => ['screen' => ['s' => 'ok'], 'tires' => ['s' => 'ok']]],
        ])->assertCreated()->json('data');
        $this->assertSame(['front'], array_column($o['intake']['damage'], 'v'));
        $this->assertSame(['tires'], array_keys($o['intake']['checks']));
    }

    public function test_workshop_establishments_get_the_intake_clerk_role(): void
    {
        $role = Role::where('establishment_id', $this->owner->establishment_id)->where('name', 'موظف استقبال')->first();
        $this->assertNotNull($role);
        $this->assertSame(['intake'], $role->permissions);

        // منشأة بلا الورشة لا يُنشأ لها الدور، ويُنشأ عند تفعيل الإضافة
        $est = Establishment::create(['name' => 'متجر بلا ورشة', 'addons' => ['promotions']]);
        $this->assertFalse(Role::where('establishment_id', $est->id)->where('name', 'موظف استقبال')->exists());
        $est->update(['addons' => ['promotions', 'workshop']]);
        $this->assertTrue(Role::where('establishment_id', $est->id)->where('name', 'موظف استقبال')->exists());
    }

    public function test_intake_clerk_receives_photographs_and_signs_without_prices_status_or_invoice(): void
    {
        $clerk = $this->clerk();
        Sanctum::actingAs($clerk);
        $me = $this->getJson('/api/v1/me')->assertOk()->json('user');
        $this->assertContains('intake', $me['permissions']);
        $this->assertNotContains('sell', $me['permissions']);

        $o = $this->device();
        $this->assertArrayNotHasKey('estimate', $o);
        $this->assertArrayNotHasKey('lines', $o);
        $this->assertArrayNotHasKey('total', $o);
        $this->assertSame([], $o['next']);
        $this->assertFalse($o['can']['prices']);
        $this->assertNull(WorkOrder::where('public_id', $o['key'])->value('estimate'));

        $this->patchJson("/api/v1/work-orders/{$o['key']}", ['intake' => ['passcode' => '0000', 'checks' => ['audio' => ['s' => 'ok']]]])->assertOk()
            ->assertJsonPath('data.intake.passcode', '0000');
        $this->patchJson("/api/v1/work-orders/{$o['key']}", ['estimate' => 10])->assertForbidden();
        $this->patchJson("/api/v1/work-orders/{$o['key']}", ['items' => []])->assertForbidden();
        $this->postJson("/api/v1/work-orders/{$o['key']}/status", ['status' => 'in_progress'])->assertForbidden();
        $this->postJson("/api/v1/work-orders/{$o['key']}/invoice", ['cash_register_id' => 1])->assertForbidden();

        $this->postJson("/api/v1/work-orders/{$o['key']}/sign", ['name' => 'نورة', 'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='])
            ->assertOk()->assertJsonPath('data.signed', true);
        $this->postJson("/api/v1/work-orders/{$o['key']}/share")->assertOk();
        $this->getJson('/api/v1/work-orders')->assertOk()->assertJsonPath('data.0.next', []);
    }

    public function test_employee_without_intake_or_selling_cannot_open_work_orders(): void
    {
        $u = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'المطبخ', 'email' => 'k@test.sa', 'role' => 'employee',
            'role_id' => Role::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'بلا ورشة', 'permissions' => ['kitchen']])->id, 'password' => 'Pass@1234']);
        Sanctum::actingAs($u);
        $this->getJson('/api/v1/work-orders/meta')->assertForbidden();
    }
}
