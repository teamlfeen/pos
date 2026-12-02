<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\PlatformAdmin;
use App\Support\ActivityCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TAS-2904: قائمة «الفئة» بجوار البحث في نافذة «اختر النشاط» (التسجيل ولوحة المنصة) */
class ActivityCategoryFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_and_admin_activity_pickers_offer_category_filter(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['signup' => null, 'signup.en' => null] as $route => $_) {
            $html = $this->get(route($route))->assertOk()->getContent();
            $this->assertStringContainsString('data-picker="activity" data-picker-groups="1"', $html);
        }
        // صفحة التسجيل الإنجليزية تحمّل نصوص السكربت، فتظهر النافذة وقائمة الفئة بالإنجليزية
        $this->assertStringContainsString('window.I18N', $html);
        $this->assertStringContainsString('u0022Category\u0022', $html);

        // كل فئة (قطاع) في دليل الأنشطة مجموعة في القائمة، فتصير خيارًا في قائمة الفئة، ولكل فئة تجهيز (التجزئة أو المطاعم) مجموعاتها
        app()->setLocale('ar');
        $html = $this->get(route('signup'))->getContent();
        foreach (ActivityCatalog::sectors() as $s) {
            $this->assertStringContainsString('<optgroup label="'.e($s['label']).'">', $html);
        }
        foreach (array_keys(Activity::MODES) as $mode) {
            $this->assertNotEmpty(ActivityCatalog::sectors($mode));
        }

        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.stores.index'))->assertOk()
            ->assertSee('data-picker="activity" data-picker-groups="1"', false);
    }

    public function test_picker_script_filters_by_category_and_keeps_search(): void
    {
        $js = file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString('data-pk-grp', $js);
        $this->assertStringContainsString("r.group === grp", $js);
        $this->assertStringContainsString("dataset.pickerGroups === '1'", $js);
        $this->assertSame('Category', json_decode(file_get_contents(lang_path('js/en.json')), true)['الفئة']);
    }
}
