<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\User;
use App\Support\JsLang;
use App\Support\PrepStation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** «قسم التجهيز» باسم النشاط بدل «المطبخ» (TAS-3925): مطبخ للمطعم، وركن تحضير للمقهى، ومعمل للحلويات، وقسم تجهيز لغيرها */
class PrepStationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_name_follows_the_activity_kind_in_arabic_and_english(): void
    {
        $this->assertSame(['kitchen', 'bar', 'bar', 'lab', 'lab', 'prep', 'prep'], array_map(PrepStation::group(...), ['restaurant', 'cafe', 'juice', 'sweets', 'bakery', 'catering', null]));

        PrepStation::set('bar');
        app()->setLocale('ar');
        $this->assertSame('شاشة ركن التحضير', __('شاشة المطبخ'));
        $this->assertSame('ملاحظة لركن التحضير', __('ملاحظة للمطبخ'));
        $this->assertSame('أُرسل الطلب رقم 7 إلى ركن التحضير.', __('أُرسل الطلب رقم :n إلى المطبخ.', ['n' => 7]));
        app()->setLocale('en');
        $this->assertSame('Prep bar display', __('شاشة المطبخ'));

        PrepStation::set('lab');
        app()->setLocale('ar');
        $this->assertSame('ملاحظة للمعمل', __('ملاحظة للمطبخ'));
        $this->assertSame('شاشة المعمل', __('شاشة المطبخ'));
        // «مطبخ» بمعنى آخر يبقى: أجهزة المطبخ في كتالوج التجزئة، والمطبخ السحابي نوع فرع
        app()->setLocale('en');
        $this->assertSame(__('أجهزة مطبخ', [], 'en'), 'Kitchen appliances');
        $this->assertStringContainsStringIgnoringCase('kitchen', __('مصنع أو مطبخ مركزي'));

        // المطعم وبلا سياق: النص كما هو
        PrepStation::set('kitchen');
        app()->setLocale('ar');
        $this->assertSame('شاشة المطبخ', __('شاشة المطبخ'));
        $this->assertSame([], PrepStation::jsLines([]));
        PrepStation::set(null);
        $this->assertSame('شاشة المطبخ', __('شاشة المطبخ'));

        // نصوص السكربت بالعربية تُمرَّر مطبَّقة، وبلا سياق لا شيء
        PrepStation::set('prep');
        $js = (array) JsLang::current();
        $this->assertSame('إرسال لقسم التجهيز', $js['إرسال للمطبخ']);
        $this->assertSame('✓ في قسم التجهيز', $js['✓ في المطبخ']);
        $this->assertArrayNotHasKey('الطاولات', $js);
        PrepStation::set(null);
        $this->assertSame([], (array) JsLang::current());
    }

    public function test_the_kitchen_screen_pos_and_menu_take_the_branch_activity_name(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مقهى القسم', 'owner_name' => 'رشا', 'email' => 'prep@cafe.test', 'phone' => '0501112293',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $owner = User::where('email', 'prep@cafe.test')->first();
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $owner->establishment_id))->first();
        $branch = $register->branch;
        $activity = $branch->activity ?? Activity::where('establishment_id', $owner->establishment_id)->where('is_primary', true)->first();

        foreach (['restaurant' => 'المطبخ', 'cafe' => 'ركن التحضير', 'sweets' => 'المعمل', 'catering' => 'قسم التجهيز'] as $kind => $name) {
            $activity->update(['kind' => $kind]);
            $page = $this->actingAs($owner)->get(route('kitchen.index'))->assertOk();
            $page->assertSee('شاشة '.$name);
            if ($kind !== 'restaurant') {
                $page->assertDontSee('>شاشة المطبخ<', false); // مفاتيح الترجمة في window.I18N تبقى بنصها العربي
            }
        }

        // نقطة البيع: زر الإرسال وترجمته بالاسم، وسمة الصندوق من فرعه
        $activity->update(['kind' => 'cafe']);
        $this->get(route('pos', ['register' => $register->id]))->assertOk()
            ->assertSee('إرسال للمطبخ\u0022:\u0022إرسال لركن التحضير', false)
            ->assertSee('طباعة تذكرة ركن التحضير عند الإرسال');

        // بالإنجليزية
        $owner->forceFill(['ui_prefs' => ['locale' => 'en'] + ($owner->ui_prefs ?? [])])->save();
        $this->actingAs($owner)->get(route('kitchen.index'))->assertOk()->assertSee('Prep bar display')->assertDontSee('Kitchen display');

        // منيو الضيف: «وصل طلبك» باسم القسم
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
        $activity->update(['kind' => 'sweets']);
        $menu = $this->get(route('branch.menu', $branch->menu_token))->assertOk();
        $this->assertStringNotContainsString('إلى المطبخ', $menu->getContent());

        // التطبيق: اسم القسم ورسائله
        Sanctum::actingAs($owner);
        $row = collect($this->withHeader('X-Locale', 'ar')->getJson('/api/v1/registers')->assertOk()->json('data'))->firstWhere('id', $register->id);
        $this->assertSame('المعمل', $row['prep_name']);
        $en = collect($this->withHeader('X-Locale', 'en')->getJson('/api/v1/registers')->assertOk()->json('data'))->firstWhere('id', $register->id);
        $this->assertSame('bakehouse', $en['prep_name']);
    }
}
