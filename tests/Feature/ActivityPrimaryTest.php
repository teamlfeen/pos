<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** النشاط داخل بيانات المنشأة (TAS-2735): نشاط رئيسي واحد وأنشطة فرعية، والفئات من بطاقة المنشأة ونافذة تعديلها */
class ActivityPrimaryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        \App\Platform\ActivityAccess::saveDefaults(false, [], false); // تعديل النشاط المباشر؛ القفل بطلب في ActivityChangesTest (TAS-3141)
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function acts()
    {
        return Activity::where('establishment_id', $this->owner->establishment_id)->orderBy('id');
    }

    private function primary(): Activity
    {
        $list = $this->acts()->where('is_primary', true)->get();
        $this->assertCount(1, $list, 'نشاط رئيسي واحد فقط');

        return $list->first();
    }

    /** نافذة المنشأة كما تُرسل من الصفحة (البيانات + قسم النشاط) */
    private function saveEst(array $over = []): TestResponse
    {
        $est = $this->owner->establishment->fresh();

        return $this->actingAs($this->owner)->from(route('structure'))->put(route('manage.establishment'), array_merge(
            ['name' => $est->name, 'modes_sent' => 1] + $est->activityFormValues(), $over));
    }

    public function test_existing_and_new_establishments_have_exactly_one_primary_activity(): void
    {
        $first = $this->acts()->first();
        $this->assertTrue($this->primary()->is($first));
        $est = $this->owner->establishment->fresh();
        $this->assertSame([$first->mode, $first->kind], [$est->business_mode, $est->business_kind]);

        // نشاط فرعي جديد لا يأخذ الرئيسي
        $this->actingAs($this->owner)->post(route('manage.store', 'activity'), ['mode' => 'retail', 'kind' => Activity::defaultKind('retail'), 'name' => 'قسم الهدايا'])->assertSessionHasNoErrors();
        $this->assertTrue($this->primary()->is($first));
    }

    public function test_structure_page_shows_activities_inside_the_establishment_card(): void
    {
        $html = $this->actingAs($this->owner)->get(route('structure'))->assertOk()
            ->assertSee('data-primary', false)->assertSee('رئيسي')->assertSee('النشاط الرئيسي')->assertSee('الفئات المفعّلة')
            ->assertSee(route('manage.activity-mode', 'restaurant'), false)->getContent();
        // قسم النشاط داخل بطاقة المنشأة قبل الوثائق، ولا تبويبات تحت البطاقة (TAS-2769)
        $this->assertLessThan(strpos($html, 'data-documents'), strpos($html, 'data-activities'));
        $this->assertStringNotContainsString('data-tabs="structure"', $html);
    }

    public function test_marking_an_activity_primary_moves_the_flag_and_syncs_the_establishment(): void
    {
        $old = $this->primary();
        $this->actingAs($this->owner)->post(route('manage.store', 'activity'), ['mode' => 'retail', 'kind' => 'pharmacy', 'name' => '', 'is_primary' => 1])->assertSessionHasNoErrors();
        $new = $this->primary();
        $this->assertFalse($new->is($old));
        $this->assertSame('pharmacy', $new->kind);
        $this->assertSame('pharmacy', $this->owner->establishment->fresh()->business_kind);

        // تعديل نوع الرئيسي يُنسخ إلى المنشأة، وإلغاء الخانة لا يترك المنشأة بلا رئيسي
        $this->actingAs($this->owner)->put(route('manage.update', ['activity', $new->id]), ['mode' => 'retail', 'kind' => 'supermarket', 'is_primary' => 0])->assertSessionHasNoErrors();
        $this->assertTrue($this->primary()->is($new));
        $this->assertSame('supermarket', $this->owner->establishment->fresh()->business_kind);
    }

    public function test_establishment_dialog_sets_primary_and_toggles_categories(): void
    {
        $old = $this->primary();
        // تفعيل المطاعم من النافذة
        $this->saveEst(['modes' => ['retail', 'restaurant']])->assertSessionHasNoErrors();
        $rest = $this->acts()->where(['mode' => 'restaurant', 'is_active' => true])->first();
        $this->assertNotNull($rest);
        $this->assertTrue($this->primary()->is($old));

        // جعل المطعم رئيسيًا ثم إيقاف التجزئة: يُرفض لأن عليها فروعًا
        $this->saveEst(['primary_activity_id' => $rest->id, 'modes' => ['restaurant']])->assertSessionHasErrors('modes');
        $this->assertTrue($this->primary()->is($old), 'لا يُحفظ شيء عند الرفض');

        // بلا فروع على التجزئة: يصير المطعم رئيسيًا وتُوقف التجزئة، وتتبعه business_mode
        Branch::where('establishment_id', $this->owner->establishment_id)->update(['activity_id' => $rest->id]);
        $this->saveEst(['primary_activity_id' => $rest->id, 'modes' => ['restaurant']])->assertSessionHasNoErrors();
        $this->assertTrue($this->primary()->is($rest));
        $this->assertSame('restaurant', $this->owner->establishment->fresh()->business_mode);
        $this->assertFalse($this->acts()->where('mode', 'retail')->get()->contains('is_active', true));

        // فئة الرئيسي لا تُوقف، ولا يُختار رئيسي من فئة موقوفة، ولا تُرسل النافذة بلا فئة
        $this->saveEst(['modes' => ['retail']])->assertSessionHasErrors('modes');
        $this->saveEst(['primary_activity_id' => $old->id])->assertSessionHasErrors('primary_activity_id');
        $this->saveEst(['modes' => []])->assertSessionHasErrors('modes');
        $this->actingAs($this->owner)->put(route('manage.activity-mode', 'restaurant'), ['on' => 0])->assertSessionHas('error');
    }

    public function test_other_establishment_activity_cannot_be_primary(): void
    {
        $foreign = Activity::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        $this->assertNotNull($foreign);
        $this->saveEst(['primary_activity_id' => $foreign->id])->assertSessionHasErrors('primary_activity_id');
        $this->assertFalse($foreign->fresh()->is_primary && $foreign->fresh()->establishment_id === $this->owner->establishment_id);
    }
}
