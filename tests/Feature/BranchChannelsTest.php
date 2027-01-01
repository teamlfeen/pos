<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\Location;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Platform\PosControls;
use App\Platform\SetupAdvisor;
use App\Platform\Signup;
use App\Services\BranchChannels;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * قنوات الفرع (طلبات حسن 23/12، TAS-3866): محل فعلي، ومتجر إلكتروني، ومنيو إلكتروني، قناة أو أكثر على الفرع نفسه،
 * والمنصة تقصرها على قناة واحدة لكل فرع (عامًّا أو لمنشأة بعينها). والأسرة المنتجة: فرع بلا محل بالمنيو الإلكتروني.
 */
class BranchChannelsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
    }

    private function branch(array $data): TestResponse
    {
        return $this->actingAs($this->owner)->from(route('branches.index'))
            ->post(route('manage.store', 'branch'), $data + ['code' => 'C'.random_int(100, 999), 'name' => 'فرع القنوات', 'site_type' => 'warehouse', 'channels_sent' => 1, 'is_active' => 1]);
    }

    public function test_a_branch_combines_channels_and_without_a_shop_it_has_no_premises(): void
    {
        $this->actingAs($this->owner)->get(route('branches.index'))->assertOk()
            ->assertSee('name="channels[]" value="menu"', false)->assertSee('data-single="0"', false)->assertSee('data-branch-channels="shop,menu"', false);

        $this->branch(['code' => 'ALL3', 'channels' => ['menu', 'shop', 'store']])->assertSessionHasNoErrors();
        $all = Branch::where('code', 'ALL3')->firstOrFail();
        $this->assertSame(['shop', 'store', 'menu'], $all->channels);
        $this->assertSame('warehouse', $all->site_type);

        // الأسرة المنتجة: منيو وحده بلا محل، فالفرع بلا مقر ولا عنوان
        $this->branch(['code' => 'HOME', 'channels' => ['menu'], 'address' => ['city' => 'جدة']])->assertSessionHasNoErrors();
        $home = Branch::where('code', 'HOME')->firstOrFail();
        $this->assertSame([['menu'], 'cloud', null], [$home->channels, $home->site_type, $home->address]);

        // قناة واحدة على الأقل، والقناة غير المعروفة مرفوضة
        $this->branch(['code' => 'NONE'])->assertSessionHasErrors('channels');
        $this->branch(['code' => 'BAD', 'channels' => ['kiosk']])->assertSessionHasErrors('channels.0');

        // إعادة «المحل» لفرع بلا مقر تعطيه نوع مقر
        $this->put(route('manage.update', ['branch', $home->id]), ['code' => 'HOME', 'name' => $home->name, 'channels_sent' => 1, 'channels' => ['shop', 'menu']])->assertSessionHasNoErrors();
        $this->assertSame([['shop', 'menu'], 'store'], [$home->fresh()->channels, $home->fresh()->site_type]);

        // تغيير نوع المقر من مكان آخر يوائم القنوات
        $home->fresh()->update(['site_type' => 'cloud']);
        $this->assertSame(['menu'], $home->fresh()->channels);
    }

    public function test_the_platform_limits_a_branch_to_one_channel_globally_or_per_business(): void
    {
        $est = $this->owner->establishment;
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.store-settings.edit'))->assertOk()->assertSee('data-channels-mode="multi"', false);
        $this->put(route('admin.store-settings.branch-channels'), ['mode' => 'single'])->assertSessionHasNoErrors();
        $this->assertSame('single', BranchChannels::platformMode());

        $this->branch(['code' => 'TWO', 'channels' => ['shop', 'menu']])->assertSessionHasErrors('channels');
        $this->branch(['code' => 'ONE', 'channels' => ['store']])->assertSessionHasNoErrors();
        $this->get(route('branches.index'))->assertSee('data-single="1"', false);
        // الفرع القائم بقناتين يبقى عليهما ما لم تتغير قنواته
        $old = Branch::where('establishment_id', $est->id)->orderBy('id')->firstOrFail();
        $this->assertGreaterThan(1, count($old->channels));
        $this->put(route('manage.update', ['branch', $old->id]), ['code' => $old->code, 'name' => 'اسم جديد', 'channels_sent' => 1, 'channels' => $old->channels])->assertSessionHasNoErrors();
        $this->assertSame('اسم جديد', $old->fresh()->name);
        // ولا يُضاف فرع جديد بقناتين من مكان آخر: الفرع الجديد يبدأ بقناة واحدة
        $this->assertSame(['shop'], Branch::create(['establishment_id' => $est->id, 'code' => 'AUTO', 'name' => 'تلقائي', 'is_active' => true])->channels);

        // تثبيت المنصة لمنشأة بعينها يتقدم على الإعداد العام
        BranchChannels::savePlatformMode('multi');
        PosControls::set($est, ['branch_channels' => 'single'], 'باقة المحل الواحد', $admin);
        $est = Establishment::findOrFail($est->id);
        $this->owner = $this->owner->fresh();
        $this->assertTrue(BranchChannels::single($est));
        $this->branch(['code' => 'TWO2', 'channels' => ['shop', 'store']])->assertSessionHasErrors('channels');
        $this->get(route('branches.index'))->assertSee('سبب المنصة: باقة المحل الواحد');
        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $est))->assertOk()->assertSee('قنوات البيع في الفرع');
        PosControls::set($est, ['branch_channels' => null], 'فتح', $admin);
        $this->owner = $this->owner->fresh();
        $this->branch(['code' => 'TWO3', 'channels' => ['shop', 'store']])->assertSessionHasNoErrors();
    }

    public function test_the_menu_and_the_store_follow_the_branch_channels(): void
    {
        // المنيو: فرع المطعم بلا قناة المنيو لا منيو له
        $chef = User::where('email', 'restaurant@lfeen.test')->firstOrFail();
        $branch = Branch::where('establishment_id', $chef->establishment_id)->orderBy('id')->firstOrFail();
        $token = $branch->menu_token ?: tap($branch)->renewMenuToken()->menu_token;
        $this->get(route('branch.menu', $token))->assertOk();
        $branch->update(['channels' => ['shop']]);
        $this->get(route('branch.menu', $token))->assertNotFound();
        $this->actingAs($chef)->get(route('menu-settings.index'))->assertOk()->assertSee('data-no-menu-channel', false);

        // المتجر: على فرع فيه قناة المتجر فقط، ولا تُزال القناة وعليه متجر
        $shop = Branch::where('establishment_id', $this->owner->establishment_id)->where('site_type', '!=', 'cloud')->orderBy('id')->firstOrFail();
        $shop->update(['channels' => ['shop']]);
        $loc = Location::where('branch_id', $shop->id)->where('is_active', true)->orderBy('id')->firstOrFail();
        OnlineStore::query()->where('branch_id', $shop->id)->delete();
        $data = ['name' => 'متجر المحل', 'slug' => 'shop-'.uniqid(), 'branch_id' => $shop->id, 'location_id' => $loc->id, 'pickup' => 1, 'is_active' => 1];
        $this->actingAs($this->owner)->post(route('online-stores.store'), $data)->assertSessionHasErrors('branch_id');
        $shop->update(['channels' => ['shop', 'store']]);
        $this->post(route('online-stores.store'), $data)->assertSessionHasNoErrors();
        $this->assertSame($shop->id, (int) OnlineStore::where('slug', $data['slug'])->value('branch_id'));
        $this->from(route('branches.index'))->put(route('manage.update', ['branch', $shop->id]), ['code' => $shop->code, 'name' => $shop->name, 'channels_sent' => 1, 'channels' => ['shop']])
            ->assertSessionHasErrors('channels');
    }

    public function test_signup_from_home_opens_a_menu_branch_without_a_shop(): void
    {
        $est = $this->owner->establishment;
        $this->assertSame(['menu'], Signup::channels(['sells_at' => 'home', 'services' => ['menu']], $est));
        $this->assertSame(['shop', 'store'], Signup::channels(['sells_at' => 'both', 'services' => ['pos', 'store']], $est));
        $this->assertSame(['shop', 'menu'], Signup::channels(['sells_at' => 'shop', 'services' => ['pos', 'menu']], $est));
        $this->assertSame(['store'], Signup::channels(['site_type' => 'cloud', 'services' => ['store']], $est));
        BranchChannels::savePlatformMode('single');
        $this->assertSame(['shop'], Signup::channels(['sells_at' => 'both', 'services' => ['pos', 'store']], $est));

        $this->assertSame('home', SetupAdvisor::analyze('أسرة منتجة أبيع حلويات من بيتي')['sells']);
    }
}
