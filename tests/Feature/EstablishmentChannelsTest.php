<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Platform\PosControls;
use App\Services\BranchChannels;
use App\Support\Navigation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** مصدر واحد لقنوات المنشأة (TAS-3920): نقطة البيع والصناديق والورديات لمن له فرع «محل» أو باع من الصندوق، لا تخمينًا من الإضافات */
class EstablishmentChannelsTest extends TestCase
{
    use RefreshDatabase;

    private User $trial;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->trial = User::where('email', 'trial@lfeen.test')->first();
    }

    private function channels(Establishment $est, array $channels, array $addons = ['online_store']): Establishment
    {
        $est->forceFill(['addons' => $addons])->save();
        DB::table('branches')->where('establishment_id', $est->id)->update(['channels' => json_encode($channels), 'site_type' => in_array('shop', $channels, true) ? 'store' : 'cloud']);
        BranchChannels::forget();

        return $est->refresh();
    }

    /** @return list<string> مسارات القائمة الظاهرة (الرئيسية أو الإعدادات) */
    private function routes(bool $settings = false): array
    {
        return collect(Navigation::groups($this->trial->fresh(), $settings))->flatten(1)->pluck(0)->filter()->values()->all();
    }

    /** بيع نقدي من صندوق المنشأة الأساسية: فاتورة بلا طلب إلكتروني */
    private function sellFromRegister(User $owner): void
    {
        $register = CashRegister::whereHas('openSession')->first();
        $product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $product->id], ['quantity' => 10]);
        $this->actingAs($owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => (float) $product->price]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ])->assertCreated();
    }

    public function test_establishment_channels_are_the_union_of_its_active_branches(): void
    {
        $est = $this->trial->establishment;
        $this->channels($est, ['menu'], ['online_store', 'digital_menu', 'restaurant']);
        $this->assertSame(['menu'], BranchChannels::forEstablishment($est));

        $branch = $est->branches()->first();
        $branch->replicate()->forceFill(['name' => 'فرع المحل', 'code' => 'SHOP2', 'site_type' => 'store', 'channels' => ['shop']])->save();
        $this->assertSame(['shop', 'menu'], BranchChannels::forEstablishment($est), 'الفرع الجديد يُحسب فورًا');

        DB::table('branches')->where('establishment_id', $est->id)->where('site_type', 'store')->update(['is_active' => false]);
        BranchChannels::forget();
        $this->assertSame(['menu'], BranchChannels::forEstablishment($est), 'الفرع الموقوف لا يُحسب');
    }

    /** TAS-3969: «منيو إلكتروني» المحفوظ على فروع تجزئة بلا إضافة المنيو (قنواتها الأولى) لا يظهر في القنوات ولا الفروع ولا النافذة */
    public function test_a_saved_menu_channel_without_a_menu_addon_is_not_shown(): void
    {
        $est = $this->channels($this->trial->establishment, ['shop', 'store', 'menu']);
        $this->assertSame(['shop', 'store'], BranchChannels::forEstablishment($est));
        $branch = $est->branches()->first();
        $this->assertSame(['shop', 'store', 'menu'], $branch->salesChannels(), 'المحفوظ يبقى ليعود إن فعّل التاجر الإضافة');
        $this->assertSame(['shop', 'store'], BranchChannels::effective($branch));
        $this->assertNotContains('menu', BranchChannels::offered($est));
        $this->assertSame([__('محل فعلي'), __('متجر إلكتروني')], BranchChannels::labels($branch));
        $page = $this->actingAs($this->trial)->get(route('branches.index'))->assertOk();
        $page->assertSee('data-branch-channels="shop,store"', false)->assertDontSee('value="menu"', false);

        // المستودع لا يُكتب له «محل فعلي»، ونوع مقره ظاهر بجانبه
        DB::table('branches')->where('id', $branch->id)->update(['site_type' => 'warehouse']);
        $this->assertSame([__('متجر إلكتروني')], BranchChannels::labels($branch->fresh()));

        // تفعيل «المنيو الإلكتروني للتجزئة» يعيد المنيو المحفوظ
        $est = $this->channels($est, ['shop', 'store', 'menu'], ['online_store', 'digital_menu']);
        $this->assertSame(['shop', 'store', 'menu'], BranchChannels::forEstablishment($est));
        $this->assertContains('menu', BranchChannels::offered($est));
    }

    public function test_store_only_establishment_sees_no_pos_registers_or_shifts(): void
    {
        $est = $this->channels($this->trial->establishment, ['store']);
        $this->assertSame(['online'], PosControls::scopes($est));

        $main = $this->routes();
        foreach (['pos', 'sessions.index', 'cash.index', 'invoice-requests.index'] as $r) {
            $this->assertNotContains($r, $main, $r);
        }
        // السندات والشيكات تبقى باسم «المالية» لا «الصندوق»
        $groups = Navigation::groups($this->trial->fresh(), false);
        $this->assertArrayNotHasKey('الصندوق', $groups);
        $this->assertContains('vouchers.index', array_column($groups['المالية'], 0));
        $this->assertNotContains('registers', $this->routes(true));

        $this->actingAs($this->trial)->get(route('dashboard'))->assertOk()->assertDontSee(__('الورديات المفتوحة'))->assertDontSee(__('طلبات فواتير بانتظار الصندوق'));
    }

    public function test_menu_only_restaurant_is_not_a_point_of_sale(): void
    {
        // المنيو وحده (الأسرة المنتجة) ليس محلًا، ولو كان النشاط مطعمًا وإضافاته تعمل في نقطة البيع
        $est = $this->channels($this->trial->establishment, ['menu'], ['restaurant', 'loyalty', 'digital_menu']);
        Activity::query()->where('establishment_id', $est->id)->update(['mode' => 'restaurant']);
        $this->assertSame([], PosControls::scopes($est));
        $this->assertNotContains('pos', $this->routes());
    }

    public function test_only_a_shop_branch_shows_the_point_of_sale(): void
    {
        $est = $this->channels($this->trial->establishment, ['shop', 'store']);
        $this->assertSame(['pos', 'online'], PosControls::scopes($est));
        $this->assertContains('pos', $this->routes());
        $this->assertContains('sessions.index', $this->routes());
        $this->assertArrayHasKey('الصندوق', Navigation::groups($this->trial->fresh(), false));
        $this->assertContains('registers', $this->routes(true));

        // خدمة نقطة البيع في الاشتراك لا تُظهرها بلا فرع بقناة المحل (طلب حسن 24/12)
        $est = $this->channels($est, ['store']);
        Subscription::query()->where('establishment_id', $est->id)->update(['services' => json_encode(['pos', 'store'])]);
        $this->assertSame(['online'], PosControls::scopes($est->refresh()));
    }

    public function test_a_past_register_sale_does_not_keep_the_point_of_sale_without_a_shop(): void
    {
        // كل المتاجر القائمة على القاعدة نفسها، ومنها مطبخ سحابي باع من الصندوق مثل Cookie Me (طلب حسن 24/12)
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $est = $owner->establishment;
        $this->sellFromRegister($owner);
        $est = $this->channels($est, ['store', 'menu']);
        $this->assertNotContains('pos', PosControls::scopes($est));
        $this->assertFalse(PosControls::sellsPos($est->refresh()));
    }

    public function test_migration_moves_store_only_subscribers_off_the_shop_channel(): void
    {
        $est = $this->trial->establishment;
        $this->channels($est, ['shop', 'store', 'menu']);
        Subscription::query()->where('establishment_id', $est->id)->update(['services' => json_encode(['store'])]);
        // منشأة باعت من الصندوق تبقى محلًا ولو كانت خدماتها بلا نقطة بيع
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $this->sellFromRegister($owner);
        $seller = $owner->establishment;
        Subscription::query()->where('establishment_id', $seller->id)->update(['services' => json_encode(['store'])]);
        $sellerBranches = DB::table('branches')->where('establishment_id', $seller->id)->pluck('channels', 'id')->all();

        (require database_path('migrations/2027_06_04_000000_store_only_branches.php'))->up();
        BranchChannels::forget();

        $b = DB::table('branches')->where('establishment_id', $est->id)->first();
        $this->assertSame(['cloud', ['store', 'menu']], [$b->site_type, json_decode($b->channels, true)]);
        $this->assertSame(['online'], PosControls::scopes($est->refresh()));
        $this->assertSame($sellerBranches, DB::table('branches')->where('establishment_id', $seller->id)->pluck('channels', 'id')->all());
    }
}
