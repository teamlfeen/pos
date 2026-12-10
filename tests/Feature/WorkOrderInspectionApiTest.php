<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** موظف المعاينة من تطبيق الموظف: استلام السيارة وفحصها وصورها وتوقيع العميل وتقرير الفحص (TAS-3285) */
class WorkOrderInspectionApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->branch = $this->owner->branchIds()->first();
        Sanctum::actingAs($this->owner);
    }

    private function intake(): array
    {
        return [
            'odometer' => 85230, 'fuel' => 3, 'accessories' => ['الإطار الاحتياطي', 'مفتاح احتياطي'], 'condition' => 'خدش خفيف في الباب الأمامي',
            'damage' => [['v' => 'side', 'x' => 40, 'y' => 55, 'note' => 'خدش الباب'], ['v' => 'front', 'x' => 20, 'y' => 60, 'note' => 'كسر في المصد']],
            'checks' => ['tires' => ['s' => 'attention', 'note' => 'الإطار الأمامي ممسوح'], 'lights' => ['s' => 'ok'], 'glass' => ['s' => 'damaged', 'note' => 'شرخ في الزجاج'], 'bogus' => ['s' => 'ok']],
        ];
    }

    private function create(): array
    {
        return $this->postJson('/api/v1/work-orders', [
            'branch_id' => $this->branch, 'kind' => 'vehicle', 'customer_name' => 'سالم', 'customer_phone' => '0551112233',
            'item' => 'تويوتا كامري 2020', 'identifier' => 'أ ب ج 1234', 'problem' => 'صوت في الفرامل', 'intake' => $this->intake(),
        ])->assertCreated()->json('data');
    }

    public function test_meta_lists_checklist_views_and_fuel(): void
    {
        $this->getJson('/api/v1/work-orders/meta')->assertOk()
            ->assertJsonPath('data.checks.0.key', 'body')
            ->assertJsonPath('data.check_states.2.key', 'damaged')
            ->assertJsonPath('data.views.0.key', 'side')
            ->assertJsonCount(9, 'data.fuel')
            ->assertJsonPath('data.max_photos', 12);
    }

    public function test_inspector_opens_a_vehicle_order_with_checks_damage_and_fuel(): void
    {
        $o = $this->create();
        $this->assertSame('new', $o['status']);
        $this->assertSame(85230, $o['intake']['odometer']);
        $this->assertEqualsCanonicalizing(['glass', 'lights', 'tires'], array_keys($o['intake']['checks']));
        $this->assertSame(['glass', 'lights', 'tires'], array_keys(WorkOrder::orderedChecks($o['intake']['checks'])));
        $this->assertSame(['s' => 'damaged', 'note' => 'شرخ في الزجاج'], $o['intake']['checks']['glass']);
        $this->assertArrayNotHasKey('bogus', $o['intake']['checks']);
        $this->assertCount(2, $o['intake']['damage']);

        $this->getJson('/api/v1/work-orders?'.http_build_query(['q' => 'كامري']))->assertOk()->assertJsonPath('data.0.key', $o['key']);
        $this->getJson('/api/v1/work-orders/'.$o['key'])->assertOk()->assertJsonPath('data.intake.fuel', 3);
    }

    public function test_checks_survive_an_intake_edit_from_the_website(): void
    {
        $o = $this->create();
        $wo = WorkOrder::where('public_id', $o['key'])->first();
        $this->actingAs($this->owner)->put(route('work-orders.update', $wo), ['intake_form' => 1, 'intake' => ['odometer' => 90000]])->assertSessionHasNoErrors();
        $this->assertSame(90000, $wo->fresh()->intake['odometer']);
        $this->assertSame('damaged', $wo->fresh()->intake['checks']['glass']['s']);
    }

    public function test_photos_from_the_camera_signature_and_customer_report(): void
    {
        $o = $this->create();
        $p = $this->post('/api/v1/work-orders/'.$o['key'].'/photos', ['photo' => UploadedFile::fake()->image('front.jpg', 1600, 1200), 'caption' => 'الأمام'], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.stage', 'intake')->json('data');
        $this->get($p['url'])->assertOk()->assertHeader('Content-Type', 'image/webp');

        $this->postJson('/api/v1/work-orders/'.$o['key'].'/sign', ['name' => 'سالم'])->assertUnprocessable()->assertJsonValidationErrors('signature');
        $this->postJson('/api/v1/work-orders/'.$o['key'].'/sign', ['name' => 'سالم', 'signature' => 'data:image/png;base64,bm90LWFuLWltYWdl'])->assertUnprocessable()->assertJsonValidationErrors('signature');
        $this->postJson('/api/v1/work-orders/'.$o['key'].'/sign', ['name' => 'سالم', 'signature' => self::SIGNATURE])->assertOk()
            ->assertJsonPath('data.approved', true)->assertJsonPath('data.signed', true)->assertJsonPath('data.approved_name', 'سالم');

        $share = $this->postJson('/api/v1/work-orders/'.$o['key'].'/share')->assertOk()->json('data');
        $this->assertStringContainsString('/wo/i/', $share['url']);
        $this->assertStringStartsWith('https://wa.me/966551112233?text=', $share['whatsapp_url']);
        // الرابط ثابت للأمر
        $this->assertSame($share['url'], $this->postJson('/api/v1/work-orders/'.$o['key'].'/share')->json('data.url'));

        $token = WorkOrder::where('public_id', $o['key'])->value('report_token');
        auth()->forgetGuards();
        $this->get('/wo/i/'.$token)->assertOk()->assertSee('تقرير الفحص عند الاستلام')->assertSee('تويوتا كامري 2020')->assertSee('شرخ في الزجاج')
            ->assertSee('كسر في المصد')->assertSee('85,230')->assertSee('أقرّ سالم بحالة المركبة');
        $this->get('/wo/i/'.$token.'/p/'.$p['key'])->assertOk();
        $this->get('/wo/i/'.$token.'/sign')->assertOk()->assertHeader('Content-Type', 'image/png');
        $pdf = $this->get('/wo/i/'.$token.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get('/wo/i/'.str_repeat('a', 40))->assertNotFound();
        // بلغة أوراق أمر الشغل التي اختارها التاجر
        $est = $this->owner->establishment;
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['work_orders' => ['print' => ['lang' => 'en']]])]);
        $this->get('/wo/i/'.$token)->assertOk()->assertSee('Check-in inspection report')->assertSee('Inspection checklist')->assertSee('dir="ltr"', false);
        $this->assertStringStartsWith('%PDF', $this->get('/wo/i/'.$token.'/pdf')->assertOk()->getContent());
    }

    public function test_order_page_and_approval_sheet_show_the_checklist_and_drawn_signature(): void
    {
        $o = $this->create();
        $this->postJson('/api/v1/work-orders/'.$o['key'].'/sign', ['name' => 'سالم', 'signature' => self::SIGNATURE])->assertOk();
        $this->postJson('/api/v1/work-orders/'.$o['key'].'/share')->assertOk();
        $wo = WorkOrder::where('public_id', $o['key'])->first();
        $this->actingAs($this->owner)->get(route('work-orders.show', $wo))->assertOk()->assertSee('قائمة الفحص')->assertSee('شرخ في الزجاج')->assertSee('تقرير الفحص المرسل للعميل');
        $this->get(route('work-orders.approval', $wo))->assertOk()->assertSee('يحتاج متابعة')->assertSee('alt="توقيع العميل"', false);
    }

    public function test_undo_signature_deletes_the_file(): void
    {
        $o = $this->create();
        $this->postJson('/api/v1/work-orders/'.$o['key'].'/sign', ['name' => 'سالم', 'signature' => self::SIGNATURE])->assertOk();
        $path = WorkOrder::where('public_id', $o['key'])->value('approved_signature');
        Storage::disk('local')->assertExists($path);
        $this->postJson('/api/v1/work-orders/'.$o['key'].'/sign', ['undo' => true])->assertOk()->assertJsonPath('data.approved', false);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_status_flow_and_invoice_request_to_a_register(): void
    {
        $o = $this->create();
        $this->postJson('/api/v1/work-orders/'.$o['key'].'/status', ['status' => 'delivered'])->assertUnprocessable();
        $this->postJson('/api/v1/work-orders/'.$o['key'].'/status', ['status' => 'in_progress'])->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->patchJson('/api/v1/work-orders/'.$o['key'], ['estimate' => 250, 'report' => 'تغيير فحمات الفرامل'])->assertOk()->assertJsonPath('data.total', fn ($t) => $t > 0);
        $register = $this->getJson('/api/v1/work-orders/'.$o['key'])->json('data.registers.0.id');
        $this->postJson('/api/v1/work-orders/'.$o['key'].'/invoice', ['cash_register_id' => $register])->assertCreated()->assertJsonPath('data.invoice_request.status', 'pending');
    }

    public function test_other_establishments_and_disabled_addon_are_refused(): void
    {
        $o = $this->create();
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            Sanctum::actingAs($other);
            $this->assertContains($this->getJson('/api/v1/work-orders/'.$o['key'])->status(), [403, 404]);
        }
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/me')->assertJsonPath('user.establishment.workshop', true);
        $this->owner->establishment->update(['addons' => ['deposits']]);
        Sanctum::actingAs($this->owner->fresh());
        $this->getJson('/api/v1/work-orders/meta')->assertForbidden();
        $this->getJson('/api/v1/me')->assertJsonPath('user.establishment.workshop', false);
    }
}
