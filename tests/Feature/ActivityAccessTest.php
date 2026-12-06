<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Establishment;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\SectorRequest;
use App\Models\User;
use App\Notifications\PlatformEvent;
use App\Notifications\SectorDecision;
use App\Platform\ActivityAccess;
use App\Platform\StoreProvisioner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** فئات النشاط المسموحة (TAS-2972): قفل المنصة وفتحها وسجلها، والتحقق في كل مسار يغيّر النشاط، وطلب فتح فئة، والإعداد الافتراضي للمنشأة الجديدة */
class ActivityAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        \App\Platform\ActivityAccess::saveDefaults(false, [], false); // تعديل النشاط المباشر؛ القفل بطلب في ActivityChangesTest (TAS-3141)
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

    private function lock(array $sectors, ?string $note = null)
    {
        $r = $this->actingAs($this->admin(), 'platform')->put(route('admin.stores.activity-access', $this->est()), ['locked' => 1, 'sectors' => $sectors, 'note' => $note]);
        $this->owner = $this->owner->fresh();

        return $r;
    }

    private function addActivity(string $mode, string $kind)
    {
        return $this->actingAs($this->owner)->from(route('structure'))->post(route('manage.store', 'activity'), ['mode' => $mode, 'kind' => $kind]);
    }

    public function test_existing_store_is_open_and_any_kind_can_be_added(): void
    {
        $this->assertFalse(ActivityAccess::locked($this->est()));
        $this->addActivity('retail', 'auto_parts')->assertSessionHasNoErrors();
        $this->assertTrue(Activity::where(['establishment_id' => $this->owner->establishment_id, 'kind' => 'auto_parts'])->exists());
    }

    public function test_platform_locks_store_with_log_and_merchant_sees_only_allowed_kinds(): void
    {
        $this->lock(['food'], 'حسب السجل 7012345678')->assertRedirect()->assertSessionHasNoErrors();
        $est = $this->est();
        $this->assertTrue(ActivityAccess::locked($est));
        $this->assertSame(['food'], ActivityAccess::sectors($est));
        $log = ActivityAccess::log($est)[0];
        $this->assertSame('مشرف المنصة', $log['by']);
        $this->assertSame(['food'], $log['sectors']);
        $this->assertSame('حسب السجل 7012345678', $log['note']);

        // خارج المسموح يُرفض في الخادم، وداخله يُقبل
        $this->addActivity('retail', 'auto_parts')->assertSessionHasErrors('kind');
        $this->addActivity('retail', 'butcher')->assertSessionHasNoErrors();

        // النشاط الحالي (سوبر ماركت) يبقى ويُعدَّل اسمه، ولا يتغير نوعه إلى فئة مقفلة
        $super = Activity::where(['establishment_id' => $est->id, 'kind' => 'supermarket'])->first();
        $this->actingAs($this->owner)->put(route('manage.update', ['activity', $super->id]), ['mode' => 'retail', 'kind' => 'supermarket', 'name' => 'السوق'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('manage.update', ['activity', $super->id]), ['mode' => 'retail', 'kind' => 'mobiles'])->assertSessionHasErrors('kind');
        $this->assertSame('supermarket', $super->fresh()->kind);

        // صفحة التاجر: الفئات المقفلة بسببها وزر طلب الفتح، ونافذة النشاط بلا أنواع الفئات المقفلة
        $page = $this->actingAs($this->owner)->get(route('structure'))->assertOk()->assertSee('data-activity-access="locked"', false)
            ->assertSee('data-sector-request-open', false)->assertSee(__('السيارات'));
        $html = $page->getContent();
        $this->assertStringNotContainsString('<option value="auto_parts">', $html);
        $this->assertStringContainsString('<option value="butcher">', $html);
    }

    public function test_locked_store_keeps_activity_whose_sector_was_closed(): void
    {
        $this->lock(['automotive']);
        $super = Activity::where(['establishment_id' => $this->owner->establishment_id, 'kind' => 'supermarket'])->first();
        $this->actingAs($this->owner)->put(route('manage.update', ['activity', $super->id]), ['mode' => 'retail', 'kind' => 'supermarket', 'name' => 'السوق المركزي'])->assertSessionHasNoErrors();
        $this->assertSame('السوق المركزي', $super->fresh()->name);
        $this->actingAs($this->owner)->get(route('structure'))->assertOk()->assertSee(__('أنشطتك الحالية (فئتها مقفلة)'));
    }

    public function test_restaurant_mode_cannot_be_turned_on_when_its_sector_is_locked(): void
    {
        $this->lock(['food']);
        $this->actingAs($this->owner)->from(route('structure'))->put(route('manage.activity-mode', 'restaurant'), ['on' => 1])->assertSessionHas('error');
        $this->assertFalse(Activity::where(['establishment_id' => $this->owner->establishment_id, 'mode' => 'restaurant', 'is_active' => true])->exists());
        $this->actingAs($this->owner)->get(route('structure'))->assertSee('data-mode-locked', false);

        // ومن نافذة بيانات المنشأة كذلك
        $primary = Activity::where(['establishment_id' => $this->owner->establishment_id, 'is_primary' => true])->value('id');
        $this->actingAs($this->owner)->from(route('structure'))->put(route('manage.establishment'), ['name' => $this->est()->name, 'modes_sent' => 1, 'modes' => ['retail', 'restaurant'], 'primary_activity_id' => $primary])
            ->assertSessionHasErrors('modes');

        $this->lock(['food', 'food_service']);
        $this->actingAs($this->owner)->put(route('manage.activity-mode', 'restaurant'), ['on' => 1])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertTrue(Activity::where(['establishment_id' => $this->owner->establishment_id, 'mode' => 'restaurant', 'is_active' => true])->exists());
    }

    public function test_branch_cannot_move_to_activity_of_locked_sector(): void
    {
        $this->addActivity('retail', 'auto_parts')->assertSessionHasNoErrors();
        $auto = Activity::where(['establishment_id' => $this->owner->establishment_id, 'kind' => 'auto_parts'])->first();
        $this->lock(['food']);
        $branch = Branch::where('establishment_id', $this->owner->establishment_id)->first();
        $this->actingAs($this->owner)->from(route('branches.index'))->put(route('manage.update', ['branch', $branch->id]), ['code' => $branch->code, 'name' => $branch->name, 'activity_id' => $auto->id])
            ->assertSessionHasErrors('activity_id');
        $this->assertNotSame($auto->id, $branch->fresh()->activity_id);
    }

    public function test_merchant_requests_a_locked_sector_and_platform_decides(): void
    {
        $this->lock(['food']);
        $est = $this->est();

        // المسموحة لا تُطلب، والمكررة المعلقة لا تتكرر، وغير المالك لا يطلب
        $this->actingAs($this->owner)->post(route('activity-access.request'), ['sector' => 'food'])->assertSessionHasErrors('sector');
        $this->actingAs($this->owner)->post(route('activity-access.request'), ['sector' => 'automotive', 'reason' => 'أضفنا قطع الغيار إلى السجل'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('activity-access.request'), ['sector' => 'automotive'])->assertSessionHasErrors('sector');
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->post(route('activity-access.request'), ['sector' => 'electronics'])->assertForbidden();
        Notification::assertSentTo($this->admin(), PlatformEvent::class);

        $req = SectorRequest::where('establishment_id', $est->id)->sole();
        $this->assertSame('pending', $req->status);

        // تظهر في لوحة المنصة: العداد والفلتر وصفحة المتجر
        $this->actingAs($this->admin(), 'platform')->get(route('admin.stores.index', ['legal' => 'sectors']))->assertOk()->assertSee($est->name)->assertSee(__('طلب فتح فئة'));
        $this->actingAs($this->admin(), 'platform')->get(route('admin.stores.show', $est))->assertOk()->assertSee('data-aa-request="'.$req->id.'"', false)->assertSee('أضفنا قطع الغيار إلى السجل');
        $this->assertSame(1, \App\Platform\AdminNav::counts()['detail']['sector_requests']);

        // الرفض يحتاج سببًا، ويصل التاجرَ
        $this->actingAs($this->admin(), 'platform')->post(route('admin.sector-requests.decide', $req), ['action' => 'reject'])->assertSessionHasErrors('note');
        $this->actingAs($this->admin(), 'platform')->post(route('admin.sector-requests.decide', $req), ['action' => 'reject', 'note' => 'السجل لا يشمل السيارات'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $req->fresh()->status);
        Notification::assertSentTo($this->owner, SectorDecision::class, fn ($n) => $n->req->status === 'rejected');
        $this->actingAs($this->owner)->get(route('structure'))->assertSee('السجل لا يشمل السيارات');
        $this->actingAs($this->admin(), 'platform')->post(route('admin.sector-requests.decide', $req), ['action' => 'approve'])->assertSessionHasErrors('request');

        // طلب جديد يُقبل فتُفتح الفئة ويُسجَّل، فيضيف التاجر نشاطها
        $this->actingAs($this->owner)->post(route('activity-access.request'), ['sector' => 'automotive'])->assertSessionHasNoErrors();
        $req2 = SectorRequest::where(['establishment_id' => $est->id, 'status' => 'pending'])->sole();
        $this->actingAs($this->admin(), 'platform')->post(route('admin.sector-requests.decide', $req2), ['action' => 'approve'])->assertSessionHasNoErrors();
        $this->owner = $this->owner->fresh();
        $this->assertSame(['food', 'automotive'], ActivityAccess::sectors($this->est()));
        $this->assertStringContainsString('السيارات', ActivityAccess::log($this->est())[0]['note']);
        $this->addActivity('retail', 'auto_parts')->assertSessionHasNoErrors();
    }

    public function test_opening_store_restores_all_sectors(): void
    {
        $this->lock(['food']);
        $this->actingAs($this->admin(), 'platform')->put(route('admin.stores.activity-access', $this->est()), ['locked' => 0])->assertSessionHasNoErrors();
        $this->owner = $this->owner->fresh();
        $this->assertFalse(ActivityAccess::locked($this->est()));
        $this->assertCount(2, ActivityAccess::log($this->est()));
        $this->addActivity('retail', 'auto_parts')->assertSessionHasNoErrors();

        // القفل بلا فئات مرفوض
        $this->actingAs($this->admin(), 'platform')->put(route('admin.stores.activity-access', $this->est()), ['locked' => 1, 'sectors' => []])->assertSessionHasErrors('sectors');
    }

    public function test_platform_default_locks_new_store_to_its_signup_sector(): void
    {
        $this->actingAs($this->admin(), 'platform')->get(route('admin.store-settings.edit'))->assertOk()->assertSee('data-aa-defaults="open"', false);
        $this->actingAs($this->admin(), 'platform')->put(route('admin.store-settings.activity-access'), ['locked' => 1, 'sectors' => ['services']])->assertSessionHasNoErrors();
        $this->assertSame(['locked' => true, 'sectors' => ['services'], 'freeze' => false], ActivityAccess::defaults());

        $user = app(StoreProvisioner::class)->create(['store_name' => 'بقالة الحي', 'owner_name' => 'منيرة', 'email' => 'aa-new@example.test', 'password' => 'Secret@123',
            'business_mode' => 'retail', 'business_kind' => 'grocery'], Plan::orderBy('sort')->first());
        $est = $user->establishment->fresh();
        $this->assertTrue(ActivityAccess::locked($est));
        $this->assertSame(['food', 'services'], ActivityAccess::sectors($est));
        $this->assertSame('الإعداد الافتراضي للمنصة', ActivityAccess::log($est)[0]['by']);

        // المفتوح لا يكتب شيئًا للمنشأة الجديدة
        ActivityAccess::saveDefaults(false, []);
        $user2 = app(StoreProvisioner::class)->create(['store_name' => 'ورشة', 'owner_name' => 'خالد', 'email' => 'aa-open@example.test', 'password' => 'Secret@123',
            'business_mode' => 'retail', 'business_kind' => 'auto_repair'], Plan::orderBy('sort')->first());
        $this->assertNull($user2->establishment->fresh()->activity_access);
    }

    public function test_suggestions_come_from_cr_activity_and_current_activities(): void
    {
        $est = $this->est();
        $est->forceFill(['legal_activity' => '453010 بيع قطع غيار السيارات، ومقهى'])->save();
        $s = ActivityAccess::suggest($est->fresh());
        $this->assertArrayHasKey('automotive', $s); // من الرمز
        $this->assertArrayHasKey('food', $s); // من النشاط الحالي (سوبر ماركت)
        $this->actingAs($this->admin(), 'platform')->get(route('admin.stores.show', $est))->assertOk()
            ->assertSee('data-activity-access="open"', false)->assertSee('453010 بيع قطع غيار السيارات')->assertSee('data-aa-suggested', false);
    }

    public function test_assistant_reads_allowed_sectors(): void
    {
        $this->lock(['food']);
        $tools = new \App\Mcp\Tools((new \App\Models\McpGrant)->setRelation("establishment", $this->est()));
        $out = (fn () => $this->getBusinessSettings())->call($tools);
        $this->assertTrue($out['activity_access']['locked']);
        $this->assertSame([__('الأغذية والتموينات')], $out['activity_access']['allowed_sectors']);
    }
}
