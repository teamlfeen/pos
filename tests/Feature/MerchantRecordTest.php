<?php

namespace Tests\Feature;

use App\Models\ApiSession;
use App\Models\CashRegister;
use App\Models\Marketer;
use App\Models\OnlineStore;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\PlatformServicePackage;
use App\Models\User;
use App\Platform\ServiceOrders;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-3168: سجل التاجر في لوحة المنصة: قنوات البيع وروابطها، والأنشطة والفروع، والخدمات والمسوق، وآخر الدخول، في تبويبات */
class MerchantRecordTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم السجل', 'owner_name' => 'سالم', 'email' => 'record@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ]);
        $this->owner = User::where('email', 'record@food.test')->firstOrFail();
        $this->admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        auth()->logout();
    }

    private function page()
    {
        return $this->actingAs($this->admin, 'platform')->get(route('admin.stores.show', $this->owner->establishment))->assertOk();
    }

    public function test_tabs_group_every_section_and_hash_links_still_reach_them(): void
    {
        $html = $this->page()->assertSee('data-tabs="store"', false)->getContent();
        // خمسة تبويبات (TAS-3448)، والقديمة أسماء بديلة للتبويب الذي ضمّها
        preg_match_all('/role="tab" class="tab" data-tab="([a-z]+)"/', $html, $m);
        $this->assertSame(['overview', 'channels', 'billing', 'settings', 'log'], $m[1]);
        foreach ($m[1] as $tab) {
            $this->assertStringContainsString('data-panel="'.$tab.'"', $html);
        }
        $this->assertStringContainsString('data-tab="channels" data-tab-alias="activities"', $html);
        $this->assertStringContainsString('data-tab="billing" data-tab-alias="addons"', $html);
        $this->assertStringContainsString('data-tab="settings" data-tab-alias="payments legal"', $html);
        // الأقسام القديمة باقية بمعرّفاتها في تبويباتها (التحويلات بعد الحفظ تشير إليها)
        foreach (['legal' => 'settings', 'activity-access' => 'settings', 'message-credits' => 'billing', 'payment-env' => 'settings', 'pos-controls' => 'settings',
            'lfeen-merchant' => 'settings', 'subscription-payments' => 'billing', 'branch-brands' => 'channels', 'desktop-devices' => 'channels'] as $id => $tab) {
            $this->assertMatchesRegularExpression('/data-panel="'.$tab.'"[^>]*>(?:(?!data-panel=).)*?id="'.$id.'"|<section[^>]*id="'.$id.'"[^>]*data-panel="'.$tab.'"/s', $html, $id);
        }
    }

    public function test_merchant_payments_live_in_settings_with_jump_links_in_order(): void
    {
        $html = $this->page()->getContent();
        $nav = substr($html, strpos($html, 'data-settings-jump'));
        foreach (['#lfeen-merchant', '#payment-env', '#legal', '#pos-controls', '#activity-access'] as $i => $href) {
            $pos[$i] = strpos($nav, 'href="'.$href.'"');
            $this->assertNotFalse($pos[$i], $href);
        }
        $this->assertSame($pos, collect($pos)->sort()->values()->all());
        // الدفع أولًا في التبويب: بوابة لفين ثم بيئة الدفع ثم التوثيق
        $this->assertTrue(strpos($html, 'id="lfeen-merchant"') < strpos($html, 'id="payment-env"') && strpos($html, 'id="payment-env"') < strpos($html, 'id="legal"'));
        $this->assertStringNotContainsString('data-settings-due', $html);

        $this->owner->establishment->forceFill(['legal_status' => 'pending'])->save();
        $this->assertMatchesRegularExpression('/data-tab="settings"[^>]*>[^<]*<span class="tab-count" data-settings-due>1</', $this->page()->getContent());
    }

    public function test_channels_show_online_store_and_branch_menus_with_links_in_new_window(): void
    {
        $est = $this->owner->establishment;
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->firstOrFail();
        $branch = $register->branch;
        $store = OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $branch->id, 'location_id' => $register->location_id, 'slug' => 'record-shop', 'name' => 'متجر السجل', 'is_active' => true, 'pickup' => true]);
        $store->forceFill(['payments_status' => 'approved'])->save();
        DB::table('online_orders')->insert([
            ['establishment_id' => $est->id, 'online_store_id' => $store->id, 'branch_id' => $branch->id, 'location_id' => $register->location_id, 'number' => 'W-1', 'public_token' => 'tok-record-1', 'customer_name' => 'أ', 'customer_phone' => '0500000001', 'fulfilment' => 'pickup', 'status' => 'completed', 'subtotal' => 100, 'total' => 100, 'created_at' => now(), 'updated_at' => now()],
            ['establishment_id' => $est->id, 'online_store_id' => $store->id, 'branch_id' => $branch->id, 'location_id' => $register->location_id, 'number' => 'W-2', 'public_token' => 'tok-record-2', 'customer_name' => 'ب', 'customer_phone' => '0500000002', 'fulfilment' => 'pickup', 'status' => 'cancelled', 'subtotal' => 50, 'total' => 50, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('table_requests')->insert(['establishment_id' => $est->id, 'branch_id' => $branch->id, 'kind' => 'order', 'items' => '[]', 'total' => 30, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->page()->getContent();
        $this->assertStringContainsString('data-record-store="record-shop"', $html);
        $this->assertStringContainsString('/record-shop', $html);
        $this->assertMatchesRegularExpression('/<tr data-record-store="record-shop">.*?100\.00.*?<\/tr>/s', $html); // الملغى خارج المبيعات
        $this->assertStringContainsString(e(__('معتمد')), $html);
        // المنيو مفعّل للفرع المطعم برابطه وطلبه الواحد
        $this->assertMatchesRegularExpression('/<tr data-record-menu="'.$branch->id.'" data-on="1">.*?'.preg_quote($branch->fresh()->menuKey(), '/').'.*?<span class="tabular-nums">1<\/span>/s', $html);
        // كل روابط السجل تفتح في نافذة جديدة
        preg_match_all('/<a [^>]*data-record-link[^>]*>/', $html, $links);
        $this->assertNotEmpty($links[0]);
        foreach ($links[0] as $a) {
            $this->assertStringContainsString('target="_blank"', $a);
        }
    }

    public function test_activities_services_marketer_and_logins(): void
    {
        $est = $this->owner->establishment;
        $marketer = Marketer::create(['name' => 'مسوق السجل', 'phone' => '0559990001', 'code' => 'REC10', 'is_active' => true]);
        $est->forceFill(['marketer_id' => $marketer->id, 'marketer_at' => now()])->save();
        $order = ServiceOrders::create($est, $this->owner, PlatformServicePackage::firstOrFail(), ['headline' => 'عرض', 'offer' => 'كل المنيو']);
        $this->owner->forceFill(['last_login_at' => now()])->save();
        ApiSession::create(['user_id' => $this->owner->id, 'device_name' => 'جوال الكاشير', 'platform' => 'android', 'expires_at' => now()->addDays(30)]);

        $html = $this->page()->getContent();
        $activity = $est->activities()->firstOrFail();
        $this->assertStringContainsString('data-record-activity="'.$activity->id.'"', $html);
        $this->assertStringContainsString('data-record-service="'.$order->public_id.'"', $html);
        $this->assertStringContainsString(e(__('بانتظار الدفع')), $html);
        $this->assertStringContainsString('data-record-marketer="REC10"', $html);
        $this->assertStringContainsString(route('admin.marketers.show', $marketer), $html);
        $this->assertStringContainsString('جوال الكاشير', $html);
        $this->assertMatchesRegularExpression('/data-record-logins="[1-9]/', $html);
    }

    /** ?lang=en ليس فلترًا: القائمة الفارغة تعرض رسالتها لا «لا توجد نتائج مطابقة» */
    public function test_language_switch_is_not_a_filter_for_empty_lists(): void
    {
        $html = $this->actingAs($this->admin, 'platform')->get(route('admin.stores.show', $this->owner->establishment).'?lang=en')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-empty="filtered"', $html);
        $this->assertStringContainsString('لا توجد نطاقات خاصة', $html);
    }
}
