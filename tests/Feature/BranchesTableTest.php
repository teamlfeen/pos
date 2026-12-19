<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** صفحة الفروع المستقلة: جدول بفلتر (بحث، نشاط، حالة) وترتيب بالأعمدة، والضغط على الفرع يفتح معاينة بتبويبات */
class BranchesTableTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $main;

    private Branch $north;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        \App\Platform\ActivityAccess::saveDefaults(false, [], false); // تعديل النشاط المباشر؛ القفل بطلب في ActivityChangesTest (TAS-3141)
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->main = Branch::where('establishment_id', $this->owner->establishment_id)->orderBy('id')->firstOrFail();
        $this->north = Branch::create(['establishment_id' => $this->owner->establishment_id, 'activity_id' => $this->main->activity_id,
            'code' => 'ZZ9', 'name' => 'فرع الشمال التجريبي', 'phone' => '0550000000', 'is_active' => false, 'address' => ['city' => 'تبوك']]);
        foreach (['أ', 'ب', 'ج'] as $i => $n) {
            Employee::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->north->id,
                'code' => 'BT-'.$i, 'name' => 'موظف '.$n, 'hire_date' => '2025-01-01']);
        }
    }

    public function test_branches_page_is_a_table_with_counts_status_and_preview(): void
    {
        $this->actingAs($this->owner)->get(route('branches.index'))->assertOk()
            ->assertSee('data-cols="branches"', false)
            ->assertSee('data-branch-row="'.$this->north->id.'"', false)
            ->assertSee('data-peek="'.route('branches.show', $this->north).'"', false)
            ->assertSeeInOrder(['فرع الشمال التجريبي', 'ZZ9', 'تبوك', '>3<', 'موقوف'], false)
            ->assertSee('id="dlg-branch"', false)->assertSee('id="dlg-department"', false)->assertSee('id="dlg-location"', false);

        // صفحة المنشأة لم تعد تعرض جدول الفروع، والقائمة الجانبية فيها رابط «الفروع» تحت المنشأة
        $this->get(route('structure'))->assertOk()->assertDontSee('data-tab="branches"', false)->assertDontSee('data-branch-row', false)
            ->assertSeeInOrder([route('structure'), route('branches.index')], false);
    }

    public function test_preview_has_tabs_for_everything_about_the_branch(): void
    {
        $this->actingAs($this->owner);
        $main = $this->main->load('locations', 'departments', 'cashRegisters');
        $res = $this->get(route('branches.show', $main), ['X-Peek' => '1'])->assertOk()
            // البيانات الأساسية فوق التبويبات لا تبويبًا بينها
            ->assertSeeInOrder(['رمز الفرع', $main->code, 'فئة النشاط', $main->activity->categoryLabel(), 'النشاط', $main->activity->name, 'العنوان الوطني', 'data-branch-peek'], false)
            ->assertDontSee('data-btab="basic"', false)
            ->assertSeeInOrder(['الأقسام', 'الوثائق', 'الصناديق والأجهزة', 'المواقع والمخازن', 'الموظفون'])
            ->assertSee($main->locations->first()->name)->assertSee($main->cashRegisters->first()->name)
            ->assertSee('تعديل الفرع');
        $this->assertStringNotContainsString('<html', $res->getContent()); // جزء النافذة فقط

        $north = $this->get(route('branches.show', $this->north), ['X-Peek' => '1'])->assertOk()->assertSee('موظف أ')->assertSee('موظف ج');
        $north->assertSee('لا توجد صناديق في هذا الفرع بعد.');

        // الطلب العادي يفتح صفحة الفروع ثم المعاينة، وفرع منشأة أخرى غير موجود
        $this->get(route('branches.show', $this->north))->assertRedirect(route('branches.index', ['open' => $this->north->public_id]));
        $other = \App\Platform\StoreProvisioner::class;
        $foreign = app($other)->create(['store_name' => 'متجر آخر', 'owner_name' => 'م', 'email' => 'other@x.test', 'password' => 'Secret123'], \App\Models\Plan::firstOrFail());
        $this->get(route('branches.show', $foreign->establishment->branches()->first()), ['X-Peek' => '1'])->assertNotFound();
    }

    public function test_filter_by_search_status_and_activity(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('branches.index', ['q' => 'تبوك']))->assertOk()
            ->assertSee('data-branch-row="'.$this->north->id.'"', false)->assertDontSee('data-branch-row="'.$this->main->id.'"', false);
        $this->get(route('branches.index', ['status' => 'active']))->assertOk()
            ->assertSee('data-branch-row="'.$this->main->id.'"', false)->assertDontSee('data-branch-row="'.$this->north->id.'"', false);
        $this->get(route('branches.index', ['status' => 'inactive']))->assertOk()
            ->assertSee('data-branch-row="'.$this->north->id.'"', false)->assertDontSee('data-branch-row="'.$this->main->id.'"', false);
        $this->get(route('branches.index', ['activity' => $this->main->activity_id, 'q' => 'لا يوجد فرع بهذا']))->assertOk()
            ->assertSee('data-empty="filtered"', false)->assertSee('مسح الفلاتر');
    }

    public function test_sort_by_columns(): void
    {
        $this->actingAs($this->owner);
        // الأكثر موظفين أولًا مع الترتيب التنازلي، والعكس تصاعديًا
        $this->get(route('branches.index', ['sort' => 'employees', 'dir' => 'desc']))->assertOk()
            ->assertSeeInOrder(['data-branch-row="'.$this->north->id.'"', 'data-branch-row="'.$this->main->id.'"'], false);
        $this->get(route('branches.index', ['sort' => 'code', 'dir' => 'asc']))->assertOk()
            ->assertSeeInOrder(['data-branch-row="'.$this->main->id.'"', 'data-branch-row="'.$this->north->id.'"'], false);
        $this->get(route('branches.index', ['sort' => 'code', 'dir' => 'desc']))->assertOk()
            ->assertSeeInOrder(['data-branch-row="'.$this->north->id.'"', 'data-branch-row="'.$this->main->id.'"'], false);
    }

    public function test_activity_is_a_kind_under_a_category(): void
    {
        $this->actingAs($this->owner);
        $retail = \App\Models\Activity::where(['establishment_id' => $this->owner->establishment_id, 'mode' => 'retail'])->firstOrFail();
        $this->assertSame('retail', $retail->mode);
        $this->assertArrayHasKey($retail->kind, \App\Models\Activity::kinds('retail'));

        // نشاط جديد تحت التجزئة: النوع من أنواع الفئة، والاسم الفارغ يأخذ تسمية النوع
        $this->post(route('manage.store', 'activity'), ['mode' => 'retail', 'kind' => 'auto_parts', 'name' => ''])->assertSessionHasNoErrors();
        $parts = \App\Models\Activity::where(['establishment_id' => $this->owner->establishment_id, 'kind' => 'auto_parts'])->firstOrFail();
        $this->assertSame(['retail', 'قطع غيار', true], [$parts->mode, $parts->name, $parts->is_active]);
        // نوع من فئة أخرى مرفوض، والفئة لا تتغير بالتعديل
        $this->post(route('manage.store', 'activity'), ['mode' => 'retail', 'kind' => 'cafe'])->assertSessionHasErrors('kind');
        $this->put(route('manage.update', ['activity', $parts->id]), ['mode' => 'restaurant', 'kind' => 'electronics', 'name' => 'قسم الإلكترونيات'])->assertSessionHasNoErrors();
        $this->assertSame(['retail', 'electronics', 'قسم الإلكترونيات'], [$parts->fresh()->mode, $parts->fresh()->kind, $parts->fresh()->name]);

        // صفحة المنشأة تعرض الفئة وأنشطتها، ونافذة الفرع تجمع الأنشطة حسب الفئة
        $this->get(route('structure'))->assertOk()->assertSeeInOrder(['التجزئة', 'قسم الإلكترونيات'])->assertSee('id="dlg-activity-retail"', false);
        $this->get(route('branches.index'))->assertOk()->assertSee('<optgroup label="التجزئة">', false);
    }

    public function test_migration_maps_old_activities_to_kinds_without_loss(): void
    {
        $this->assertSame('general', \App\Models\Activity::guessKind('retail', 'التجزئة'));
        $this->assertSame('pharmacy', \App\Models\Activity::guessKind('retail', 'صيدلية النهدي'));
        $this->assertSame('restaurant', \App\Models\Activity::guessKind('restaurant', 'المطعم'));
        $this->assertSame('cafe', \App\Models\Activity::guessKind('restaurant', 'كوفي شوب'));

        $migration = require database_path('migrations/2026_12_01_000000_add_kind_to_activities.php');
        $migration->down();
        $id = \Illuminate\Support\Facades\DB::table('activities')->insertGetId(['establishment_id' => $this->owner->establishment_id, 'name' => 'المطعم', 'mode' => 'restaurant', 'is_active' => 1]);
        $custom = \Illuminate\Support\Facades\DB::table('activities')->insertGetId(['establishment_id' => $this->owner->establishment_id, 'name' => 'فرع الهدايا', 'mode' => 'retail', 'is_active' => 1]);
        $migration->up();
        $this->assertSame(['restaurant', 'مطعم'], [\App\Models\Activity::find($id)->kind, \App\Models\Activity::find($id)->name]);
        $this->assertSame(['general', 'فرع الهدايا'], [\App\Models\Activity::find($custom)->kind, \App\Models\Activity::find($custom)->name]); // الاسم الخاص يبقى
        $this->assertNotNull($this->owner->establishment->fresh()->business_kind);
    }

    public function test_activity_catalog_groups_kinds_under_sectors(): void
    {
        $catalog = \App\Support\ActivityCatalog::class;
        // مفاتيح الأنشطة فريدة في الدليل، والمفاتيح القديمة باقية (البيانات الحالية لا تحتاج ترحيلًا)
        $all = collect($catalog::SECTORS)->flatMap(fn ($s) => array_keys($s['kinds']));
        $this->assertSame($all->count(), $all->unique()->count());
        foreach (['general', 'grocery', 'supermarket', 'auto_parts', 'electronics', 'mobiles', 'clothing', 'shoes_bags', 'perfumes', 'pharmacy', 'stationery', 'home', 'building', 'toys_gifts', 'optics', 'jewelry',
            'restaurant', 'cafe', 'bakery', 'sweets', 'juice', 'fast_food', 'food_truck'] as $old) {
            $this->assertNotNull($catalog::sectorOf($old), $old);
        }
        $this->assertGreaterThanOrEqual(10, count($catalog::sectors('retail')));
        // السيارات قطاع تحته الإكسسوارات والإطارات والبطاريات وقطع الغيار، وطريقة بيعه التجزئة
        $this->assertSame('automotive', $catalog::sectorOf('tires'));
        $this->assertSame(['auto_parts', 'auto_accessories', 'tires', 'batteries'], array_slice(array_keys($catalog::SECTORS['automotive']['kinds']), 0, 4));
        $this->assertSame(['retail', 'restaurant'], [$catalog::modeOf('batteries'), $catalog::modeOf('grill')]);
        $this->assertContains('جنوط', \App\Models\Activity::starterCategories('tires'));
        $this->assertSame(['عام'], \App\Models\Activity::starterCategories('general')); // بلا تصنيفات خاصة: تصنيفات القطاع

        // نشاط ثانٍ وثالث للمنشأة من الدليل، والنوع من قطاع طريقة بيع أخرى مرفوض
        $this->actingAs($this->owner);
        $this->post(route('manage.store', 'activity'), ['mode' => 'retail', 'kind' => 'tires'])->assertSessionHasNoErrors();
        $this->post(route('manage.store', 'activity'), ['mode' => 'retail', 'kind' => 'batteries', 'name' => 'بطاريات الصناعية'])->assertSessionHasNoErrors();
        $this->post(route('manage.store', 'activity'), ['mode' => 'retail', 'kind' => 'grill'])->assertSessionHasErrors('kind');
        $kinds = \App\Models\Activity::where('establishment_id', $this->owner->establishment_id)->pluck('kind');
        $this->assertTrue($kinds->contains('tires') && $kinds->contains('batteries'));
        $tires = \App\Models\Activity::where(['establishment_id' => $this->owner->establishment_id, 'kind' => 'tires'])->first();
        $this->assertSame('إطارات', $tires->name);

        // قائمة الاختيار بتصميم النظام: الأنشطة مجمّعة تحت قطاعاتها
        $this->get(route('structure'))->assertOk()
            ->assertSee('data-picker="activity"', false)
            ->assertSeeInOrder(['<optgroup label="السيارات">', 'إكسسوارات سيارات', 'إطارات', 'بطاريات'], false)
            ->assertSee('<optgroup label="المطاعم والمقاهي">', false);
        // لكل فرع نشاطه من أنشطة المنشأة
        $this->get(route('branches.index'))->assertOk()->assertSee('إطارات');
    }
}

