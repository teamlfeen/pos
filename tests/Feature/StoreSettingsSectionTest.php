<?php

namespace Tests\Feature;

use App\Models\OnlineStore;
use App\Models\User;
use App\Support\StoreNav;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** قسم «المتجر الإلكتروني» في الإعدادات (TAS-2954): القائمة الجانبية، ونظرة عامة بالجاهزية، وصفحتا الدفع والشحن، وبقاء الروابط القديمة */
class StoreSettingsSectionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private OnlineStore $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = \App\Models\CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'first-shop', 'name' => 'المتجر الأول', 'phone' => '0500000001', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->second = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id,
            'slug' => 'second-shop', 'name' => 'المتجر الثاني', 'is_active' => false, 'pickup' => true, 'delivery' => false]);
    }

    public function test_settings_sidebar_has_its_own_store_section_on_the_current_store(): void
    {
        $page = $this->actingAs($this->owner)->get(route('online-stores.design', $this->second))->assertOk();
        $html = $page->getContent();
        $this->assertStringContainsString('المتجر الإلكتروني', $html);
        // روابط القسم على متجر الصفحة المفتوحة، والعناوين الفرعية بالترتيب
        foreach (['online-stores.maintenance', 'online-stores.banners', 'online-stores.compare', 'online-stores.payments', 'online-stores.addons'] as $r) {
            $page->assertSee('href="'.route($r, $this->second).'"', false);
        }
        $page->assertSeeInOrder(['العامة', 'المتاجر والحالة', 'التصميم والمحتوى', 'تصميم المتجر', 'المنتجات', 'التقييمات', 'الدفع والشحن', 'طرق الدفع', 'العملاء والرسائل', 'السلال المتروكة', 'الإضافات', 'إضافات المتجر']);
        $page->assertSee('aria-current="page"', false);
        $page->assertDontSee('href="'.route('online-stores.wallet').'"', false); // المحفظة في «المالية» بلوحة التحكم، لا في قسم المتجر (طلب حسن 25/12)
        // المتجر يُتذكّر: الصفحات التي بلا متجر في مسارها تبقى عليه
        $this->assertSame($this->second->id, session(StoreNav::SESSION));
        $this->get(route('online-stores.reviews'))->assertOk()->assertSee('href="'.route('online-stores.design', $this->second).'"', false);
        // محرر صفحات المتجر يُبرز «تصميم المتجر»
        $this->get(route('settings.home'))->assertOk()->assertSee(route('online-stores.overview'), false)->assertSee('يستقبل طلبات');
    }

    public function test_overview_shows_status_readiness_and_ordered_sections(): void
    {
        $this->second->update(['phone' => null]);
        $page = $this->actingAs($this->owner)->get(route('online-stores.overview', ['store' => $this->second->public_id]))->assertOk();
        $page->assertSee('المتجر الثاني')->assertSee('data-store-status="closed"', false)->assertSee('data-store-switch', false)
            ->assertSee('data-ready="contact" data-done="0"', false)->assertSee('data-ready="open" data-done="0"', false)->assertSee('data-ready="fulfil" data-done="1"', false)
            ->assertSee('أساسي')->assertSeeInOrder(['العامة', 'التصميم والهوية', 'الصفحات والقوائم', 'المنتجات في المتجر', 'الدفع', 'الشحن والتوصيل', 'العملاء والحسابات', 'الإشعارات والرسائل', 'السياسات', 'إضافات المتجر']);
        // كل روابط الأقسام تفتح
        foreach (StoreNav::sections($this->second) as [, , , , $links]) {
            foreach ($links as [, $url]) {
                $this->get($url)->assertOk();
            }
        }
        foreach (StoreNav::readiness($this->second) as $r) {
            $this->get($r['url'])->assertOk();
        }

        $this->second->update(['phone' => '0500000000', 'is_active' => true, 'maintenance' => false]);
        $this->get(route('online-stores.overview', ['store' => $this->second->public_id]))->assertSee('data-ready="contact" data-done="1"', false)->assertSee('data-store-status="open"', false);
    }

    public function test_payout_account_is_required_only_for_platform_payments(): void
    {
        $keys = fn () => array_column(StoreNav::readiness($this->second->fresh()), 'key');
        $this->assertNotContains('payout', $keys());
        $this->second->update(['addons' => ['store_online_payment']]);
        $payout = collect(StoreNav::readiness($this->second->fresh()))->firstWhere('key', 'payout');
        $this->assertTrue($payout['required']);
        $this->assertFalse($payout['done']);
    }

    public function test_store_of_another_establishment_is_never_the_current_store(): void
    {
        $other = $this->otherOwner()->establishment;
        $branch = $other->branches()->first();
        $foreign = OnlineStore::create(['establishment_id' => $other->id, 'branch_id' => $branch->id, 'location_id' => $branch->locations()->first()->id, 'slug' => 'foreign-shop', 'name' => 'متجر غريب', 'is_active' => true, 'pickup' => true]);
        $this->actingAs($this->owner)->get(route('online-stores.overview', ['store' => $foreign->public_id]))->assertOk()->assertDontSee('متجر غريب')->assertSee($this->store->name);
        $this->assertContains($this->actingAs($this->owner)->get(route('online-stores.payments', $foreign))->status(), [403, 404]);
    }

    public function test_payments_and_shipping_have_their_own_pages_and_old_links_still_work(): void
    {
        $this->actingAs($this->owner);
        // الإضافات وحدها في صفحتها، والروابط القديمة (addons#payments) تنتقل
        $this->get(route('online-stores.addons', $this->store))->assertOk()->assertSee('data-store-addons', false)->assertDontSee('data-store-payments', false)
            ->assertDontSee('data-zones', false)->assertSee("'#payments'", false)->assertSee(route('online-stores.payments', $this->store), false);
        // الدفع بلا إضافته يدلّ على تفعيلها
        $this->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('data-need-addon', false)->assertDontSee('data-store-addons', false);
        $this->store->update(['addons' => ['store_online_payment']]);
        $this->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('data-store-payments', false)->assertDontSee('data-need-addon', false);
        // مناطق التوصيل انتقلت إلى «الشحن والتوصيل»، وحفظها يعود إليها
        $this->store->update(['delivery' => true]);
        $this->get(route('shipping.zones', ['store' => $this->store->public_id]))->assertOk()->assertSee('data-zones', false)->assertSee('dlg-zone', false);
        $this->post(route('online-stores.zones.store', $this->store), ['name' => 'شمال المدينة', 'cities' => ['المدينة المنورة'], 'fee' => 15, 'is_active' => 1])->assertRedirect(route('shipping.zones', ['store' => $this->store->public_id]));
        $this->get(route('shipping.zones', ['store' => $this->store->public_id]))->assertSee('شمال المدينة');
        $this->get(route('online-stores.index'))->assertOk()->assertDontSee('dlg-zone', false)->assertSee(route('shipping.index', ['store' => $this->store->public_id]), false);
    }

    public function test_overview_without_a_store_invites_to_create_one(): void
    {
        $owner = $this->otherOwner();
        OnlineStore::where('establishment_id', $owner->establishment_id)->delete();
        $page = $this->actingAs($owner)->get(route('online-stores.overview'))->assertOk()->assertSee('data-no-store', false);
        // بلا متجر: لا تظهر في القائمة إلا الصفحات التي لا تحتاجه
        $page->assertSee('href="'.route('online-stores.index').'"', false)->assertDontSee('/maintenance"', false)->assertDontSee('/banners"', false);
    }

    private function otherOwner(): User
    {
        $u = User::where('email', 'restaurant@lfeen.test')->firstOrFail();
        $this->assertNotSame($this->owner->establishment_id, $u->establishment_id);
        if (is_array($addons = $u->establishment->addons)) {
            $u->establishment->update(['addons' => array_values(array_unique([...$addons, 'online_store']))]);
        }

        return $u->fresh();
    }
}
