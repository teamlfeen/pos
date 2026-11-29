<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** صفحة المنشأة والفروع: الفروع جدول واحد بفلتر (بحث، نشاط، حالة) وترتيب بالأعمدة، والتفاصيل في صف يُفتح من الجدول */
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
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->main = Branch::where('establishment_id', $this->owner->establishment_id)->orderBy('id')->firstOrFail();
        $this->north = Branch::create(['establishment_id' => $this->owner->establishment_id, 'activity_id' => $this->main->activity_id,
            'code' => 'ZZ9', 'name' => 'فرع الشمال التجريبي', 'phone' => '0550000000', 'is_active' => false, 'address' => ['city' => 'تبوك']]);
        foreach (['أ', 'ب', 'ج'] as $i => $n) {
            Employee::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->north->id,
                'code' => 'BT-'.$i, 'name' => 'موظف '.$n, 'hire_date' => '2025-01-01']);
        }
    }

    public function test_branches_are_a_table_with_counts_status_and_details_row(): void
    {
        $this->actingAs($this->owner)->get(route('structure'))->assertOk()
            ->assertSee('data-tab="branches"', false)->assertDontSee('data-tab="act-', false)
            ->assertSee('data-cols="structure-branches"', false)
            ->assertSee('data-branch-row="'.$this->north->id.'"', false)
            ->assertSee('id="branch-more-'.$this->north->id.'"', false)
            ->assertSeeInOrder(['فرع الشمال التجريبي', 'ZZ9', 'تبوك', '>3<', 'موقوف'], false)
            ->assertSee('المعارض والمستودعات ومراكز الصيانة')
            ->assertSee('تعديل اسم النشاط');
    }

    public function test_filter_by_search_status_and_activity(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('structure', ['q' => 'تبوك']))->assertOk()
            ->assertSee('data-branch-row="'.$this->north->id.'"', false)->assertDontSee('data-branch-row="'.$this->main->id.'"', false);
        $this->get(route('structure', ['status' => 'active']))->assertOk()
            ->assertSee('data-branch-row="'.$this->main->id.'"', false)->assertDontSee('data-branch-row="'.$this->north->id.'"', false);
        $this->get(route('structure', ['status' => 'inactive']))->assertOk()
            ->assertSee('data-branch-row="'.$this->north->id.'"', false)->assertDontSee('data-branch-row="'.$this->main->id.'"', false);
        $this->get(route('structure', ['activity' => $this->main->activity_id, 'q' => 'لا يوجد فرع بهذا']))->assertOk()
            ->assertSee('لا توجد فروع تطابق الفلتر.');
    }

    public function test_sort_by_columns(): void
    {
        $this->actingAs($this->owner);
        // الأكثر موظفين أولًا مع الترتيب التنازلي، والعكس تصاعديًا
        $this->get(route('structure', ['sort' => 'employees', 'dir' => 'desc']))->assertOk()
            ->assertSeeInOrder(['data-branch-row="'.$this->north->id.'"', 'data-branch-row="'.$this->main->id.'"'], false);
        $this->get(route('structure', ['sort' => 'code', 'dir' => 'asc']))->assertOk()
            ->assertSeeInOrder(['data-branch-row="'.$this->main->id.'"', 'data-branch-row="'.$this->north->id.'"'], false);
        $this->get(route('structure', ['sort' => 'code', 'dir' => 'desc']))->assertOk()
            ->assertSeeInOrder(['data-branch-row="'.$this->north->id.'"', 'data-branch-row="'.$this->main->id.'"'], false);
    }
}
