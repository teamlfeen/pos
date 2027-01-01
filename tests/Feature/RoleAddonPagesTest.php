<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use App\Services\BranchChannels;
use App\Support\Permissions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** نافذة الدور لا تعرض صلاحيات إضافات لم تفعّلها المنشأة، كإيجار المعدات والصيانة في متجر إلكتروني (BUG-5318) */
class RoleAddonPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
    }

    private function tree(): string
    {
        $html = $this->actingAs($this->owner)->get(route('roles.index'))->assertOk()->getContent();

        return substr($html, strpos($html, 'data-perm-tree'));
    }

    /** ما يُعرض في الشجرة فقط (قبل الصلاحيات المحفوظة المخفية) */
    private function shown(string $tree): string
    {
        return substr($tree, 0, strpos($tree, 'data-perm-kept'));
    }

    public function test_online_store_only_hides_rental_and_service_sections(): void
    {
        $this->owner->establishment->update(['addons' => ['online_store']]);
        $shown = $this->shown($this->tree());

        $this->assertStringNotContainsString(__('إيجار المعدات'), $shown);
        $this->assertStringNotContainsString(__('الصيانة والضمان'), $shown);
        $this->assertStringNotContainsString('value="rentals.view"', $shown);
        $this->assertStringNotContainsString('value="work-orders.view"', $shown);
        // الأساس يبقى
        $this->assertStringContainsString('value="invoices.view"', $shown);
        $this->assertStringContainsString('value="roles.view"', $shown);
        // العدد الإجمالي للظاهر فقط
        $this->assertStringNotContainsString('/ '.count(Permissions::keys()).' ', $shown);
    }

    public function test_enabled_addons_show_their_sections(): void
    {
        $this->owner->establishment->update(['addons' => ['online_store', 'rental', 'workshop']]);
        $shown = $this->shown($this->tree());

        $this->assertStringContainsString(__('إيجار المعدات'), $shown);
        $this->assertStringContainsString('value="rentals.view"', $shown);
        $this->assertStringContainsString('value="work-orders.view"', $shown);
    }

    public function test_hidden_addon_permissions_stay_on_the_role_when_saved(): void
    {
        $this->owner->establishment->update(['addons' => ['online_store']]);
        $this->assertContains('rentals', Permissions::hiddenPages($this->owner->establishment->fresh()));
        $this->assertNotContains('invoices', Permissions::hiddenPages($this->owner->establishment->fresh()));
        // تُرسل مع النموذج دون عرض، فتبقى للدور إذا فُعّلت الإضافة لاحقًا
        $this->assertMatchesRegularExpression('/data-perm-kept>.*value="rentals\.view"/s', $this->tree());
    }

    public function test_store_only_channel_hides_shop_and_kitchen_pages(): void
    {
        $est = $this->owner->establishment;
        $est->update(['addons' => ['online_store']]);
        Branch::where('establishment_id', $est->id)->update(['channels' => json_encode(['store'])]);
        BranchChannels::forget();
        $shown = $this->shown($this->tree());

        foreach (['pos', 'sessions', 'registers', 'kitchen'] as $page) {
            $this->assertStringNotContainsString('value="'.$page.'.view"', $shown, $page);
        }
        $this->assertStringContainsString('value="online-orders.view"', $shown);
        // السندات والشيكات باسم «المالية» كالقائمة الجانبية (TAS-3920)
        $this->assertStringContainsString('<span class="flex-1">'.__('المالية').'</span>', $shown);
        $this->assertStringNotContainsString('<span class="flex-1">'.__('الصندوق').'</span>', $shown);
    }

    public function test_shop_channel_keeps_pos_pages(): void
    {
        $this->owner->establishment->update(['addons' => ['online_store']]);
        $shown = $this->shown($this->tree());

        $this->assertStringContainsString('value="pos.view"', $shown);
        $this->assertStringContainsString('value="sessions.view"', $shown);
    }

    public function test_legacy_establishment_with_all_addons_sees_everything(): void
    {
        $this->owner->establishment->update(['addons' => null]);
        $this->assertStringContainsString('value="rentals.view"', $this->shown($this->tree()));
    }
}
