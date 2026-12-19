<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\SectorRequest;
use App\Models\User;
use App\Notifications\PlatformEvent;
use App\Notifications\SectorDecision;
use App\Platform\ActivityAccess;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** تغيير النشاط بطلب (TAS-3141): القفل في كل مسار يغيّر النشاط، وطلبات الإضافة والتغيير والإيقاف، وقبولها (يُطبَّق) ورفضها بسبب */
class ActivityChangesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@sabeel.test')->first();
    }

    private function est(): Establishment
    {
        return $this->owner->establishment->fresh();
    }

    private function primary(): Activity
    {
        return Activity::where(['establishment_id' => $this->owner->establishment_id, 'is_primary' => true])->firstOrFail();
    }

    private function ask(array $data)
    {
        return $this->actingAs($this->owner)->from(route('structure'))->post(route('activity-access.change'), $data);
    }

    private function decide(SectorRequest $req, string $action, ?string $note = null)
    {
        return $this->actingAs($this->admin(), 'platform')->from(route('admin.stores.show', $req->establishment_id))
            ->post(route('admin.sector-requests.decide', $req), ['action' => $action, 'note' => $note]);
    }

    public function test_activity_is_locked_by_default_on_every_merchant_path(): void
    {
        $this->assertTrue(ActivityAccess::frozen($this->est()));
        $count = Activity::where('establishment_id', $this->owner->establishment_id)->count();
        $act = $this->primary();

        // إضافة نشاط مباشرة
        $this->actingAs($this->owner)->from(route('structure'))->post(route('manage.store', 'activity'), ['mode' => 'retail', 'kind' => 'pharmacy'])->assertSessionHasErrors('kind');
        // تغيير النوع مباشرة، والاسم يبقى مباشرًا
        $this->actingAs($this->owner)->from(route('structure'))->put(route('manage.update', ['activity', $act->id]), ['mode' => $act->mode, 'kind' => $act->mode === 'retail' ? 'pharmacy' : 'cafe'])->assertSessionHasErrors('kind');
        $this->actingAs($this->owner)->from(route('structure'))->put(route('manage.update', ['activity', $act->id]), ['mode' => $act->mode, 'kind' => $act->kind, 'name' => 'الفرع الأساسي'])->assertSessionHasNoErrors();
        $this->assertSame('الفرع الأساسي', $act->fresh()->name);
        $this->assertSame($act->kind, $act->fresh()->kind);
        $this->assertTrue($act->fresh()->is_active); // تعديل الاسم لا يوقف النشاط
        // تفعيل فئة أو إيقافها
        $this->actingAs($this->owner)->from(route('structure'))->put(route('manage.activity-mode', 'restaurant'), ['on' => 1])->assertSessionHas('error', ActivityAccess::frozenMessage());
        $this->actingAs($this->owner)->from(route('structure'))->put(route('manage.establishment'), [
            'name' => $this->est()->name, 'modes_sent' => 1, 'modes' => ['retail', 'restaurant'], 'primary_activity_id' => $act->id,
        ])->assertSessionHasErrors('modes');
        $this->assertSame($count, Activity::where('establishment_id', $this->owner->establishment_id)->count());

        // الصفحة: أزرار الطلب بدل الإضافة والتفعيل
        $this->actingAs($this->owner)->get(route('structure'))->assertOk()
            ->assertSee('data-activity-access="frozen"', false)->assertSee('data-activity-add-request', false)->assertSee('data-activity-change', false)
            ->assertDontSee(route('manage.activity-mode', 'restaurant'), false)->assertDontSee('name="modes_sent"', false)->assertSee('id="dlg-act-change"', false);
    }

    public function test_add_request_reaches_platform_and_approval_creates_the_activity(): void
    {
        $this->ask(['type' => 'add', 'kind' => 'cafe'])->assertSessionHasErrors('reason');
        $this->ask(['type' => 'add', 'kind' => 'cafe', 'name' => 'ركن القهوة', 'reason' => 'أضفنا القهوة إلى السجل'])->assertSessionHasNoErrors()->assertRedirect(route('structure').'#activity-access');
        $req = SectorRequest::where(['establishment_id' => $this->owner->establishment_id, 'type' => 'add'])->firstOrFail();
        $this->assertSame(['pending', 'cafe', 'ركن القهوة'], [$req->status, $req->kind, $req->name]);
        Notification::assertSentTo($this->admin(), PlatformEvent::class);
        // طلب مكرر
        $this->ask(['type' => 'add', 'kind' => 'cafe', 'reason' => 'مرة ثانية'])->assertSessionHasErrors('kind');

        $this->actingAs($this->owner)->get(route('structure'))->assertSee($req->summary())->assertSee(__('بانتظار المراجعة'));
        $this->actingAs($this->admin(), 'platform')->get(route('admin.stores.show', $this->est()))->assertOk()->assertSee($req->summary())->assertSee(__('قبول وتطبيق'));

        $this->decide($req, 'approve')->assertSessionHasNoErrors();
        $act = Activity::where(['establishment_id' => $this->owner->establishment_id, 'kind' => 'cafe'])->firstOrFail();
        $this->assertSame(['restaurant', true, 'ركن القهوة'], [$act->mode, (bool) $act->is_active, $act->name]);
        $this->assertSame('approved', $req->fresh()->status);
        $est = $this->est();
        $this->assertTrue($est->addons === null || in_array('restaurant', $est->addons, true));
        Notification::assertSentTo($this->owner, SectorDecision::class, fn ($n) => $n->req->is($req) && str_contains($n->title(), __('قُبل طلبك')));
    }

    public function test_change_request_switches_kind_and_mode_keeping_branches_and_opens_locked_sector(): void
    {
        $act = $this->primary();
        $branch = Branch::where('activity_id', $act->id)->firstOrFail();
        // المنشأة مقفلة على فئتها الحالية: القبول يفتح فئة النوع الجديد
        ActivityAccess::set($this->est(), true, [\App\Support\ActivityCatalog::sectorOf($act->kind)], 'المنصة');

        $this->ask(['type' => 'change', 'activity_id' => $act->id, 'kind' => $act->kind, 'reason' => 'لا شيء'])->assertSessionHasErrors('kind');
        $this->ask(['type' => 'change', 'activity_id' => $act->id, 'kind' => 'bakery', 'reason' => 'تحوّل المحل إلى مخبز'])->assertSessionHasNoErrors();
        $req = SectorRequest::where('type', 'change')->firstOrFail();
        $this->assertSame([$act->id, $act->kind, 'bakery'], [$req->activity_id, $req->from_kind, $req->kind]);
        // طلب ثانٍ على النشاط نفسه وهو قيد المراجعة
        $this->ask(['type' => 'stop', 'activity_id' => $act->id, 'reason' => 'x'])->assertSessionHasErrors('activity_id');
        $this->actingAs($this->owner)->get(route('structure'))->assertSee('data-activity-pending', false);

        $this->decide($req, 'approve')->assertSessionHasNoErrors();
        $act->refresh();
        $this->assertSame(['bakery', 'restaurant'], [$act->kind, $act->mode]);
        $this->assertSame($act->id, $branch->fresh()->activity_id);
        $this->assertTrue(DiningTable::where('branch_id', $branch->id)->exists());
        $this->assertTrue(ActivityAccess::allowsKind($this->est(), 'bakery'));
    }

    public function test_stop_request_is_blocked_for_primary_and_applied_for_a_spare_activity(): void
    {
        $this->ask(['type' => 'stop', 'activity_id' => $this->primary()->id, 'reason' => 'إيقاف'])->assertSessionHasErrors('activity_id');
        $spare = Activity::create(['establishment_id' => $this->owner->establishment_id, 'mode' => 'retail', 'kind' => 'pharmacy', 'name' => 'صيدلية', 'is_active' => true]);
        // نشاط منشأة أخرى لا يُطلب
        $this->ask(['type' => 'stop', 'activity_id' => 999999, 'reason' => 'x'])->assertSessionHasErrors('activity_id');

        $this->ask(['type' => 'stop', 'activity_id' => $spare->id, 'reason' => 'توقفنا عن بيع الأدوية'])->assertSessionHasNoErrors();
        $req = SectorRequest::where('type', 'stop')->firstOrFail();
        $this->assertTrue($spare->fresh()->is_active);
        $this->decide($req, 'approve')->assertSessionHasNoErrors();
        $this->assertFalse((bool) $spare->fresh()->is_active);
    }

    public function test_rejection_needs_a_reason_that_reaches_the_merchant_and_changes_nothing(): void
    {
        $act = $this->primary();
        $this->ask(['type' => 'change', 'activity_id' => $act->id, 'kind' => 'cafe', 'reason' => 'نريد مقهى'])->assertSessionHasNoErrors();
        $req = SectorRequest::where('type', 'change')->firstOrFail();

        $this->decide($req, 'reject')->assertSessionHasErrors('note');
        $this->decide($req, 'reject', 'السجل التجاري لا يشمل المقاهي')->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 'السجل التجاري لا يشمل المقاهي'], [$req->fresh()->status, $req->fresh()->note]);
        $this->assertSame($act->kind, $act->fresh()->kind);
        Notification::assertSentTo($this->owner, SectorDecision::class, fn ($n) => str_contains($n->body(), 'السجل التجاري لا يشمل المقاهي'));
        $this->actingAs($this->owner)->get(route('structure'))->assertSee('السجل التجاري لا يشمل المقاهي');
        // قرار ثانٍ على طلب محسوم
        $this->decide($req->fresh(), 'approve')->assertSessionHasErrors('request');
    }

    public function test_only_the_owner_requests_and_platform_can_turn_direct_editing_back_on(): void
    {
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->where('role', '!=', 'owner')->first();
        $cashier && $this->actingAs($cashier)->post(route('activity-access.change'), ['type' => 'add', 'kind' => 'cafe', 'reason' => 'x'])->assertForbidden();

        $this->actingAs($this->admin(), 'platform')->get(route('admin.store-settings.edit'))->assertOk()->assertSee('data-aa-freeze', false);
        $this->actingAs($this->admin(), 'platform')->put(route('admin.store-settings.activity-access'), ['locked' => 0, 'freeze' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(ActivityAccess::frozen($this->est()));
        $this->actingAs($this->owner)->from(route('structure'))->post(route('manage.store', 'activity'), ['mode' => 'retail', 'kind' => 'pharmacy'])->assertSessionHasNoErrors();
    }

    public function test_assistant_knows_activity_changes_go_by_request(): void
    {
        $this->ask(['type' => 'add', 'kind' => 'cafe', 'reason' => 'قهوة'])->assertSessionHasNoErrors();
        $tools = new \App\Mcp\Tools((new \App\Models\McpGrant)->setRelation('establishment', $this->est()));
        $out = (fn () => $this->getBusinessSettings())->call($tools);
        $this->assertTrue($out['activity_access']['change_by_request']);
        $this->assertSame([__('إضافة نشاط').': '.__('مقهى')], $out['activity_access']['pending_requests']);
    }
}
