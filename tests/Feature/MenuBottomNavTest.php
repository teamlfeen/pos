<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Party;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\MenuOrdering;
use App\Support\MenuDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** خيارات تصميم الشريط السفلي في المنيو مثل شريط المتجر الإلكتروني (TAS-3412) */
class MenuBottomNavTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الشريط', 'owner_name' => 'سالم', 'email' => 'bnav@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'bnav@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function enable(array $ordering): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => $ordering])->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function form(array $over = []): array
    {
        $d = MenuDesign::preset($over['template'] ?? 'classic');

        return array_replace_recursive([
            'template' => $d['template'], 'mode' => $d['mode'], 'font' => $d['font'], 'font_head' => $d['font_head'], 'radius' => $d['radius'], 'shadow' => $d['shadow'],
            'cats' => $d['cats'], 'items' => $d['items'],
            'light' => collect($d['light'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'dark' => collect($d['dark'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'cover' => ['on' => (int) $d['cover']['on'], 'logo' => 1, 'height' => $d['cover']['height'], 'overlay' => $d['cover']['overlay']],
            'show' => array_map('intval', $d['show']), 'badges' => array_map('intval', $d['badges']),
        ], $over);
    }

    private function token(): string
    {
        return $this->register->branch->fresh()->menu_token;
    }

    private function order(array $data = [])
    {
        return $this->postJson(route('branch.menu.order', $this->token()), $data + ['method' => 'pickup', 'items' => [['product_id' => $this->burger->id, 'quantity' => 2]]]);
    }

    private function login(string $phone = '0551234567', string $name = 'ريم'): array
    {
        $base = route('branch.menu.account', $this->token());
        $code = $this->postJson($base.'/code', ['phone' => $phone])->assertOk()->json('debug_code');
        $res = $this->postJson($base.'/verify', ['phone' => $phone, 'code' => $code])->assertOk()->json();

        return ($res['need_name'] ?? false) ? $this->postJson($base.'/name', ['name' => $name])->assertOk()->json() : $res;
    }

    private function save(array $over)
    {
        return $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['layout' => 'app', 'tabs' => ['home', 'orders', 'account']] + $over));
    }

    private function menu(): string
    {
        auth()->logout();

        return $this->get('/m/'.$this->token())->assertOk()->getContent();
    }

    public function test_existing_menus_keep_the_docked_bar_and_the_page_clears_it(): void
    {
        $this->enable(['pickup' => ['on' => 1]]);
        $this->assertSame(MenuDesign::BOTTOMNAV, MenuDesign::clean([])['bottomnav']);
        $this->save([])->assertSessionHasNoErrors();
        $this->assertSame('docked', MenuDesign::defaults($this->owner->establishment->fresh())['bottomnav']['style']);
        $html = $this->menu();
        $this->assertMatchesRegularExpression('#<nav class="store-bnav fixed inset-x-0 bottom-0 z-30 store-bnav-docked store-bnav-ind-color store-bnav-shadow-none"#', $html);
        $this->assertStringContainsString('.store-bnav-floating', $html); // أنماط شريط المتجر نفسها
        // المسافة السفلية بقدر الشريط (4rem) وهامش ومنطقة الأمان
        $this->assertStringContainsString('style="padding-bottom: calc(5.5rem + 0px + env(safe-area-inset-bottom))" data-nav-pad', $html);
        $this->assertStringContainsString('<span class="store-bnav-label">المزيد</span>', $html);
    }

    public function test_merchant_styles_the_bar_and_names_the_tabs_in_both_languages(): void
    {
        $this->enable(['pickup' => ['on' => 1]]);
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->assertSee('data-bottomnav-settings', false)->assertSee('name="bottomnav[style]"', false)->assertSee('name="bottomnav[names][orders][en]"', false);
        $this->save(['bottomnav' => [
            'style' => 'floating', 'active' => 'pill', 'center' => 'cart', 'raised' => 1, 'height' => 'tall', 'icon_size' => 'lg', 'shadow' => 'strong', 'opacity' => 80, 'radius' => 16, 'inset' => 20, 'border' => 0,
            'bg_on' => 1, 'bg' => '#1E293B', 'accent_on' => 0, 'accent' => '#ff0000', 'fg_on' => 1, 'fg' => '#cbd5e1',
            'names' => ['orders' => ['ar' => 'طلباتك', 'en' => 'Your orders'], 'account' => ['ar' => ' ', 'en' => '']],
        ]])->assertSessionHasNoErrors();
        $bn = MenuDesign::defaults($this->owner->establishment->fresh())['bottomnav'];
        $this->assertSame(['style' => 'floating', 'active' => 'pill', 'bg' => '#1e293b', 'accent' => null, 'fg' => '#cbd5e1', 'opacity' => 80, 'radius' => 16, 'height' => 'tall', 'icon_size' => 'lg',
            'shadow' => 'strong', 'border' => false, 'inset' => 20, 'center' => 'cart', 'raised' => true, 'names' => ['orders' => ['ar' => 'طلباتك', 'en' => 'Your orders']]], $bn);

        $html = $this->menu();
        $this->assertStringContainsString('store-bnav-floating store-bnav-ind-pill store-bnav-raised store-bnav-shadow-strong store-bnav-noborder', $html);
        $this->assertStringContainsString('--bn-h:4.75rem;--bn-r:16px;--bn-op:80%;--bn-in:20px;--bn-base:#1e293b', $html);
        $this->assertStringContainsString(';--bn-fg:#cbd5e1;--bn-ic:1.75rem', $html);
        $this->assertStringContainsString('data-bnav-center="cart"', $html); // السلة في الوسط والطلب مفعّل
        $this->assertStringContainsString('<span class="store-bnav-label">طلباتك</span>', $html);
        $this->assertStringContainsString('<span class="store-bnav-label">المزيد</span>', $html); // الاسم الفارغ = الافتراضي
        $this->assertStringContainsString('padding-bottom: calc(7.25rem + 20px + env(safe-area-inset-bottom))', $html);
        $this->get('/m/'.$this->token().'?lang=en');
        $en = $this->get('/m/'.$this->token())->assertOk()->getContent();
        $this->assertStringContainsString('<span class="store-bnav-label">Your orders</span>', $en);
        $this->assertStringContainsString('<span class="store-bnav-label">More</span>', $en);
    }

    public function test_glass_bar_floats_translucent_with_icons_only_and_falls_back_to_a_solid_background(): void
    {
        $this->enable(['pickup' => ['on' => 1]]);
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->assertSee('عدم الشفافية فيه حتى 85%');
        // الزجاجي بخلفية شبه معتمة ليس زجاجيًا: يحدّه الخادم بـ GLASS_OPACITY_MAX
        $this->save(['tabs_style' => 'icons', 'bottomnav' => ['style' => 'glass', 'opacity' => 96, 'shadow' => 'soft']])->assertSessionHasNoErrors();
        $bn = MenuDesign::defaults($this->owner->establishment->fresh())['bottomnav'];
        $this->assertSame(['glass', MenuDesign::GLASS_OPACITY_MAX], [$bn['style'], $bn['opacity']]);
        $html = $this->menu();
        $this->assertStringContainsString('store-bnav-glass store-bnav-ind-color store-bnav-icons store-bnav-shadow-soft', $html);
        $this->assertStringContainsString('data-tabs-style="icons" data-bnav="glass"', $html);
        $this->assertStringContainsString('--bn-op:85%', $html);
        $this->assertStringContainsString('backdrop-filter: blur(24px) saturate(190%)', $html);
        $this->assertStringContainsString('@supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px)))', $html);
        $this->assertStringNotContainsString('<span class="store-bnav-label">', $html);
        // العائم يترك مسافة سفلية بقدر الشريط وهامشه فلا يغطي آخر الأصناف
        $this->assertStringContainsString('padding-bottom: calc(5.5rem + 12px + env(safe-area-inset-bottom))', $html);

        // المصمت الملتصق يبقى بشفافيته كما اختارها التاجر
        $this->save(['bottomnav' => ['style' => 'docked', 'opacity' => 96]])->assertSessionHasNoErrors();
        $this->assertSame(96, MenuDesign::defaults($this->owner->establishment->fresh())['bottomnav']['opacity']);
        $this->assertStringContainsString('data-bnav="docked"', $this->menu());
    }

    public function test_invalid_values_are_rejected_and_cleaning_clamps_them(): void
    {
        $this->save(['bottomnav' => ['style' => 'neon', 'active' => 'glow', 'center' => 'search', 'opacity' => 10, 'radius' => 40, 'inset' => -1, 'height' => 'huge', 'bg' => 'red',
            'names' => ['orders' => ['ar' => str_repeat('ط', MenuDesign::NAV_LABEL_MAX + 1)]]]])
            ->assertSessionHasErrors(['bottomnav.style', 'bottomnav.active', 'bottomnav.center', 'bottomnav.opacity', 'bottomnav.radius', 'bottomnav.inset', 'bottomnav.height', 'bottomnav.bg', 'bottomnav.names.orders.ar']);
        $c = MenuDesign::clean(['bottomnav' => ['style' => 'neon', 'opacity' => 5, 'radius' => 99, 'bg' => 'red', 'names' => ['hack' => ['ar' => 'x'], 'home' => ['ar' => '<b>بيت</b>']]]])['bottomnav'];
        $this->assertSame(['docked', 30, 32, null, ['home' => ['ar' => 'بيت']]], [$c['style'], $c['opacity'], $c['radius'], $c['bg'], $c['names']]);
    }

    public function test_the_curved_bar_always_has_a_raised_centre_and_the_cart_needs_ordering(): void
    {
        $c = MenuDesign::clean(['bottomnav' => ['style' => 'notch', 'center' => 'none', 'raised' => false]])['bottomnav'];
        $this->assertSame(['logo', true], [$c['center'], $c['raised']]);

        // بلا طلب مفعّل لا سلة في الوسط
        $this->save(['bottomnav' => ['style' => 'floating', 'center' => 'cart']])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('data-bnav-center', $this->menu());
        $this->save(['bottomnav' => ['style' => 'notch', 'center' => 'cart']])->assertSessionHasNoErrors();
        $html = $this->menu();
        $this->assertStringContainsString('data-bnav-center="logo"', $html);
        $this->assertStringContainsString('store-bnav-notch', $html);
    }

    public function test_templates_bring_a_fitting_bar_and_keep_the_merchant_names(): void
    {
        $this->assertSame('floating', MenuDesign::preset('app')['bottomnav']['style']);
        $this->assertSame('notch', MenuDesign::preset('fastfood')['bottomnav']['style']);
        $this->assertSame('docked', MenuDesign::preset('classic')['bottomnav']['style']);
        $d = MenuDesign::clean(['bottomnav' => ['style' => 'glass', 'names' => ['orders' => ['ar' => 'طلباتك']]]]);
        $t = MenuDesign::applyTemplate($d, 'luxe');
        $this->assertSame('island', $t['bottomnav']['style']);
        $this->assertSame(['orders' => ['ar' => 'طلباتك']], $t['bottomnav']['names']);
    }
}
