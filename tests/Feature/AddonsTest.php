<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddonsTest extends TestCase
{
    use RefreshDatabase;

    public function test_disabling_an_addon_hides_its_screens_and_enabling_brings_them_back(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $est = $owner->establishment;

        // المنشأة القائمة (addons = null): كل الإضافات مفعّلة
        $this->assertNull($est->addons);
        $this->assertSame(array_keys(Addons::ALL), Addons::enabled($est));
        $this->actingAs($owner)->get(route('addons.index'))->assertOk()->assertSee(__('الموارد البشرية'))->assertSee(__('المتجر الإلكتروني'));
        $this->get(route('dashboard'))->assertOk()->assertSee(route('hr.index'), false);

        // إيقاف الموارد البشرية: تختفي من القائمة، وصفحاتها تحوّل إلى قسم الإضافات، وطلبات JSON تمر
        $this->put(route('addons.update', 'hr'), ['on' => 0])->assertRedirect()->assertSessionHas('status');
        $est->refresh();
        $this->assertNotContains('hr', Addons::enabled($est));
        $this->assertContains('loyalty', Addons::enabled($est));
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('hr.index'), false)->assertSee(route('pos'), false);
        $this->get(route('hr.index'))->assertRedirect(route('addons.index', ['q' => __('الموارد البشرية')]));
        $this->get(route('hr.advances'))->assertRedirect();
        $this->get(route('products'))->assertOk();

        // من لا يملك صلاحية الإعدادات يعود للوحة التحكم ولا يغيّر الإضافات
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->put(route('addons.update', 'hr'), ['on' => 1])->assertForbidden();

        // إيقاف الولاء يوقف النقاط في نقطة البيع أيضًا
        $this->actingAs($owner)->put(route('addons.update', 'loyalty'), ['on' => 0]);
        $this->assertFalse(\App\Services\Loyalty::enabled($est->fresh()));

        // التفعيل يعيدها
        $this->put(route('addons.update', 'hr'), ['on' => 1]);
        $this->get(route('hr.index'))->assertOk();
        $this->put(route('addons.update', 'nope'), ['on' => 1])->assertNotFound();
    }

    public function test_route_mapping(): void
    {
        $this->assertSame('hr', Addons::forRoute('hr.payroll'));
        $this->assertSame('online_store', Addons::forRoute('online-orders.index'));
        $this->assertSame('warranty', Addons::forRoute('warranty.agents'));
        $this->assertNull(Addons::forRoute('pos'));
        $this->assertNull(Addons::forRoute('invoices.index'));
        $this->assertContains('promotions', Addons::STARTER);
    }
}
