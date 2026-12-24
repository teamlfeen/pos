<?php

namespace Tests\Feature;

use App\Models\DesktopDevice;
use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use App\Models\User;
use App\Platform\PosControls;
use App\Services\BranchChannels;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** صفحة المتجر في لوحة المنصة تعرض ما يخص نوع المنشأة فقط (TAS-3558): رقمي، أو محل، أو الاثنان، أو مطعم */
class StoreTypeRecordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /** منشأة التجربة بإضافاتها وخدماتها وقنوات فروعها (TAS-3920)، والافتراضي متجر إلكتروني وحده بلا محل */
    private function store(array $addons, ?array $services = null, ?array $channels = null): Establishment
    {
        // قنوات الفروع كما يكتبها التسجيل من الخدمات (نقطة البيع = محل)، فهي وحدها تقرر ظهور نقطة البيع (TAS-3920)
        $channels ??= $services ? array_values(array_intersect(['shop', 'store', 'menu'], array_map(fn ($s) => $s === 'pos' ? 'shop' : $s, $services))) ?: ['store'] : ['store'];
        $est = User::where('email', 'trial@lfeen.test')->first()->establishment()->first();
        $est->forceFill(['addons' => $addons])->save();
        DB::table('branches')->where('establishment_id', $est->id)->update(['channels' => json_encode($channels), 'site_type' => in_array('shop', $channels, true) ? 'store' : 'cloud']);
        BranchChannels::forget();
        Subscription::query()->where('establishment_id', $est->id)->update(['services' => $services === null ? null : json_encode($services)]);
        $this->assertFalse(DB::table('invoices')->where('establishment_id', $est->id)->exists());

        return $est->refresh();
    }

    private function page(Establishment $est)
    {
        return $this->actingAs(PlatformAdmin::where('email', 'platform@lfeen.test')->first(), 'platform')->get(route('admin.stores.show', $est))->assertOk();
    }

    public function test_online_only_store_has_no_registers_desktop_or_menu(): void
    {
        $est = $this->store(['online_store', 'promotions'], ['store']);
        $this->assertSame(['online'], PosControls::scopes($est));

        $this->page($est)
            ->assertSee('id="online-stores"', false)
            ->assertDontSee('id="desktop-devices"', false)->assertDontSee('صناديق نقطة البيع')->assertDontSee('الصناديق 1')
            ->assertDontSee('بلا منيو')->assertDontSee('ورابط منيو الفرع')->assertSee('كل نشاط بنوعه وفروعه.')
            ->assertSee('أجهزة تطبيق الموظف النشطة')
            // الاشتراك بالخدمات يعرض الخدمة لا اسم الباقة
            ->assertSee('data-sub-services', false);
    }

    public function test_the_register_follows_the_shop_channel_not_the_addons(): void
    {
        // TAS-3920: إضافة تعمل في نقطة البيع (الولاء) لا تجعل المتجر الإلكتروني وحده نقطة بيع، والفرع «المحل» يجعله
        $this->assertSame(['online'], PosControls::scopes($this->store(['online_store', 'promotions', 'loyalty'])));
        $this->assertSame(['pos', 'online'], PosControls::scopes($this->store(['online_store', 'promotions', 'loyalty'], null, ['shop', 'store'])));

        // والرقمي الذي يفعّل العروض والرسائل يبقى بلا نقطة بيع
        $this->assertSame(['online'], PosControls::scopes($this->store(['online_store', 'promotions', 'messages'])));
    }

    public function test_shop_and_online_store_sells_from_the_register_before_its_first_sale(): void
    {
        // اختار «في محل وعبر الإنترنت» عند التسجيل ولم يبع بعد
        $est = $this->store(['online_store', 'promotions'], ['pos', 'store']);
        $this->assertSame(['pos', 'online'], PosControls::scopes($est));
        $this->assertSame('ضوابط نقطة البيع والمتجر الإلكتروني', PosControls::title(PosControls::applicable($est)));

        $this->page($est)->assertSee('id="desktop-devices"', false)->assertSee('صناديق نقطة البيع')->assertSee('الصناديق 1')->assertDontSee('بلا منيو');

        // بلا خدمات مسجلة (اشتراك قديم) يبقى الحكم بالبيع كما في BUG-4209
        $this->assertSame(['online'], PosControls::scopes($this->store(['online_store'])));
    }

    public function test_linked_desktop_device_keeps_its_section_visible(): void
    {
        $est = $this->store(['online_store'], ['store']);
        DesktopDevice::create(['establishment_id' => $est->id, 'device_uid' => 'dev-3558', 'name' => 'جهاز المكتب', 'platform' => 'win32', 'token_hash' => hash('sha256', 'x')]);

        $this->page($est)->assertSee('id="desktop-devices"', false);
    }

    public function test_restaurant_shows_menu_and_registers_and_pay_link_follows_payments(): void
    {
        $est = $this->store(['restaurant', 'promotions'], ['pos', 'menu']);

        $this->page($est)->assertSee('id="branch-menus"', false)->assertSee('صناديق نقطة البيع')->assertDontSee('id="online-stores"', false)
            ->assertSee('حسب إعداد الدفع الإلكتروني')->assertDontSee('حسب إعداد المتجر الإلكتروني');
    }

    public function test_name_match_is_not_judged_without_an_id_name(): void
    {
        $est = $this->store(['online_store'], ['store']);
        $est->forceFill(['legal_type' => 'freelance', 'freelance_number' => 'FL-1', 'legal_id_name' => null])->save();

        $this->page($est)->assertDontSee('لا يطابق اسم المالك في الحساب')->assertDontSee('لا يطابق اسم المنشأة');
    }

    public function test_online_only_merchant_sees_no_register_screens(): void
    {
        $est = $this->store(['online_store', 'promotions'], ['store']);
        $owner = User::where('email', 'trial@lfeen.test')->first();

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertDontSee('href="'.route('pos').'"', false)->assertDontSee('href="'.route('desktop-app').'"', false)
            ->assertDontSee('أداء الكاشير')->assertDontSee('الورديات المفتوحة')->assertDontSee('طلبات فواتير بانتظار الصندوق')
            ->assertDontSee('href="'.route('sessions.index').'"', false)->assertDontSee('href="'.route('invoice-requests.index').'"', false)
            // حركة الصندوق تتبع المحل (TAS-3920)، والسندات تبقى
            ->assertDontSee('href="'.route('cash.index').'"', false)->assertSee('href="'.route('vouchers.index').'"', false);
        $this->actingAs($owner)->get(route('settings.home'))->assertOk()
            ->assertDontSee('href="'.route('registers').'"', false)->assertDontSee('href="'.route('customer-screen.edit').'"', false)
            ->assertDontSee('href="'.route('menu-settings.index').'"', false);

        // من يبيع في المحل أيضًا يراها
        $this->store(['online_store', 'promotions'], ['pos', 'store']);
        $this->actingAs($owner->refresh())->get(route('dashboard'))->assertOk()->assertSee('href="'.route('pos').'"', false)->assertSee('أداء الكاشير')
            ->assertSee('href="'.route('sessions.index').'"', false)->assertSee('href="'.route('invoice-requests.index').'"', false);
    }

    public function test_freelance_business_shows_its_certificate_not_vat_or_cr(): void
    {
        $est = $this->store(['online_store'], ['store']);
        $est->forceFill(['legal_type' => 'freelance', 'freelance_number' => 'FL-3558', 'vat_number' => null, 'cr_number' => null])->save();

        $this->actingAs(User::where('email', 'trial@lfeen.test')->first())->get(route('structure'))->assertOk()
            ->assertSee('FL-3558')->assertDontSee('<dt class="text-slate-500">الرقم الضريبي</dt>', false)
            ->assertDontSee('<dt class="text-slate-500">السجل التجاري</dt>', false)
            ->assertSee('وثيقة العمل الحر، والرخص، وتواريخ انتهائها مع التنبيه');
    }
}
