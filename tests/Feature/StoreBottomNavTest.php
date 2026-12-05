<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-2804: رأس الجوال المختصر، وشريط التنقل السفلي الذي يخصصه التاجر */
class StoreBottomNavTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'nav-shop', 'name' => 'متجر الشريط', 'is_active' => true, 'pickup' => true]);
        $cat = Category::create(['establishment_id' => $est, 'name' => 'عطور']);
        Product::create(['establishment_id' => $est, 'sku' => 'NAV-1', 'name' => 'عطر', 'price' => 10, 'category_id' => $cat->id, 'type' => 'service', 'is_active' => true]);
    }

    private function save(array $bnav)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['bnav_form' => 1, 'bnav' => $bnav,
            'sections' => [['key' => 'all', 'on' => 1]]]);
    }

    /** مفاتيح عناصر الشريط الظاهرة بترتيبها */
    private function items(string $html): array
    {
        preg_match('/<nav[^>]*data-bnav[ >].*?<\/nav>/s', $html, $m);
        preg_match_all('/data-bnav-item="([a-z]+)"/', $m[0] ?? '', $k);

        return $k[1];
    }

    public function test_bar_is_on_by_default_with_five_items_and_marks_the_current_page(): void
    {
        $html = $this->get('/s/nav-shop')->assertOk()->getContent();
        $this->assertSame(['home', 'categories', 'search', 'cart', 'account'], $this->items($html));
        $this->assertStringContainsString('data-bnav-style="docked"', $html);
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*data-bnav-item="home"/', $html);
        // السلة في الشريط تحمل العدد، والأقسام تفتح القائمة والبحث نافذته
        $this->assertMatchesRegularExpression('/data-bnav-item="cart".*?data-cart-count/s', $html);
        $this->assertMatchesRegularExpression('/data-menu-open[^>]*data-bnav-item="categories"/', $html);
        $this->assertMatchesRegularExpression('/data-search-open[^>]*data-bnav-item="search"/', $html);

        $html = $this->get('/s/nav-shop/cart')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*data-bnav-item="cart"/', $html);
    }

    public function test_owner_orders_names_icons_and_style_of_the_bar(): void
    {
        $this->save(['on' => 1, 'style' => 'floating', 'labels' => 0, 'items' => [
            ['key' => 'cart', 'on' => 1, 'label' => 'حقيبتي', 'label_en' => 'Bag', 'icon' => 'cart'],
            ['key' => 'home', 'on' => 1],
            ['key' => 'favorites', 'on' => 1, 'icon' => 'star'],
            ['key' => 'search', 'on' => 0],
            ['key' => 'categories', 'on' => 0],
        ]])->assertSessionHasNoErrors();

        $nav = $this->store->fresh()->designed()['bottomnav'];
        $this->assertSame(['floating', false], [$nav['style'], $nav['labels']]);
        $this->assertSame(['cart', 'home', 'favorites', 'search', 'categories', 'account', 'orders', 'branches'], array_column($nav['items'], 'key'));
        $this->assertSame(['حقيبتي', 'Bag', 'cart'], [$nav['items'][0]['label'], $nav['items'][0]['label_en'], $nav['items'][0]['icon']]);
        // العناصر غير المحفوظة تبقى بقيمتها الافتراضية (الحساب ظاهر)
        $this->assertTrue($nav['items'][5]['on']);

        $html = $this->get('/s/nav-shop')->assertOk()->getContent();
        $this->assertSame(['cart', 'home', 'favorites', 'account'], $this->items($html));
        $this->assertStringContainsString('store-bnav-floating', $html);
        $this->assertStringContainsString('aria-label="حقيبتي"', $html); // بلا أسماء: الاسم للقارئ الصوتي
        $this->assertStringNotContainsString('class="store-bnav-label"', $html);

        $this->followingRedirects()->get('/s/nav-shop?lang=en')->assertOk()->assertSee('aria-label="Bag"', false)->assertSee('aria-label="Wishlist"', false);
    }

    public function test_turning_the_bar_off_hides_it(): void
    {
        $this->save(['on' => 0, 'style' => 'docked', 'labels' => 1])->assertSessionHasNoErrors();
        $this->assertFalse($this->store->fresh()->designed()['bottomnav']['on']);
        $this->get('/s/nav-shop')->assertOk()->assertDontSee('data-bnav-style', false);
    }

    public function test_bar_rejects_more_than_five_items_unknown_keys_and_icons(): void
    {
        $six = collect(array_keys(OnlineStore::NAV_ITEMS))->take(6)->map(fn ($k) => ['key' => $k, 'on' => 1])->all();
        $this->save(['on' => 1, 'items' => $six])->assertSessionHasErrors('bnav.items');
        $this->save(['on' => 1, 'items' => [['key' => 'home', 'on' => 0]]])->assertSessionHasErrors('bnav.items');
        $this->save(['on' => 1, 'style' => 'pill', 'items' => [['key' => 'wallet', 'on' => 1], ['key' => 'home', 'on' => 1, 'icon' => 'rocket']]])
            ->assertSessionHasErrors(['bnav.style', 'bnav.items.0.key', 'bnav.items.1.icon']);
        $this->save(['on' => 1, 'items' => [['key' => 'home', 'on' => 1], ['key' => 'home', 'on' => 1]]])->assertSessionHasErrors('bnav.items.0.key');
    }

    public function test_items_that_do_not_fit_the_store_are_dropped(): void
    {
        // الفروع بلا خريطة Google، والحساب حين يكون دخول العملاء متوقفًا
        $this->save(['on' => 1, 'labels' => 1, 'items' => [['key' => 'home', 'on' => 1], ['key' => 'branches', 'on' => 1], ['key' => 'account', 'on' => 1],
            ['key' => 'categories', 'on' => 0], ['key' => 'search', 'on' => 0], ['key' => 'cart', 'on' => 0]]])->assertSessionHasNoErrors();
        $items = $this->items($this->get('/s/nav-shop')->getContent());
        $this->assertNotContains('branches', $items);
        $this->assertContains('home', $items);
    }

    public function test_mobile_header_shows_the_brand_name_beside_the_logo_and_moves_language_to_the_menu(): void
    {
        $html = $this->get('/s/nav-shop')->assertOk()->getContent();
        // بلا شعار: الاسم ظاهر
        $this->assertDoesNotMatchRegularExpression('/sr-only[^>]*data-store-title/', $html);
        $this->assertMatchesRegularExpression('/max-sm:hidden[^>]*data-lang-switch/', $html);
        $this->assertStringContainsString('data-menu-lang', $html);
        $this->assertMatchesRegularExpression('/data-bnav-item="categories"[^>]*data-menu-open|data-menu-open[^>]*data-bnav-item="categories"/', $html); // القائمة من «الأقسام» في الشريط

        $est = $this->owner->establishment;
        $est->update(['settings' => array_replace_recursive((array) $est->settings, ['invoice' => ['logo' => 'logos/x.png']])]);
        // مع الشعار: الاسم بجواره أيضًا على الجوال (#75)، ويخفيه التاجر من «الرأس»
        $html = $this->get('/s/nav-shop')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/sr-only[^>]*data-store-title/', $html);
        $store = OnlineStore::where('slug', 'nav-shop')->firstOrFail();
        $store->forceFill(['design' => ['devices' => ['mobile' => ['header' => ['name' => false]], 'desktop' => ['header' => ['name' => false]]]]])->save();
        $html = $this->get('/s/nav-shop')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/sr-only[^>]*data-store-title/', $html);
    }

    /** أنماط الشريط (TAS-2835): زجاجي وإبراز بحبة وألوان مخصصة وارتفاع واستدارة، والشعار زرًا بارزًا في الوسط */
    public function test_glass_style_with_pill_custom_colors_height_and_raised_logo(): void
    {
        $this->save(['on' => 1, 'style' => 'glass', 'labels' => 1, 'active' => 'pill', 'height' => 'tall', 'radius' => 28, 'opacity' => 55,
            'theme_colors' => 0, 'bg' => '#111827', 'brand_active' => 0, 'accent' => '#F59E0B', 'logo' => 'raised',
            'items' => [['key' => 'home', 'on' => 1], ['key' => 'categories', 'on' => 1], ['key' => 'cart', 'on' => 1], ['key' => 'account', 'on' => 1], ['key' => 'search', 'on' => 0]]])->assertSessionHasNoErrors();
        $nav = $this->store->fresh()->designed()['bottomnav'];
        $this->assertSame(['glass', 'pill', 'tall', 28, 55, '#111827', '#f59e0b', 'raised'], [$nav['style'], $nav['active'], $nav['height'], $nav['radius'], $nav['opacity'], $nav['bg'], $nav['accent'], $nav['logo']]);

        $html = $this->get('/s/nav-shop')->assertOk()->getContent();
        // الشعار في الوسط عنصرًا إضافيًا لا يُحسب من الحد
        $this->assertSame(['home', 'categories', 'logo', 'cart', 'account'], $this->items($html));
        $this->assertMatchesRegularExpression('/class="[^"]*store-bnav-glass[^"]*store-bnav-ind-pill[^"]*store-bnav-raised/', $html);
        $this->assertStringContainsString('--bn-h:4.75rem;--bn-r:28px;--bn-op:55%;--bn-base:#111827', $html);
        $this->assertStringContainsString('--bn-active:#f59e0b', $html);
        // ما فوق الشريط يرتفع بقدر الشريط العائم
        $this->assertStringContainsString('--bnav-h: calc(4.75rem + .75rem + 2px + env(safe-area-inset-bottom)); --bb-gap: .625rem;', $html);
        // شريط الشراء يطفو فوق الشريط العائم بمسافة، ولا قاعدة تلغيها (طلب حسن #56)
        $this->assertStringContainsString('[data-bottom-bar] { bottom: calc(var(--bnav-h) + var(--bb-gap, 0px)); }', $html);

        // الملتصق بالحافة: بلا مسافة
        $this->save(['on' => 1, 'style' => 'docked', 'labels' => 1])->assertSessionHasNoErrors();
        $this->assertStringContainsString('--bb-gap: 0px;', $this->get('/s/nav-shop')->getContent());
    }

    public function test_theme_colors_and_defaults_keep_the_previous_look(): void
    {
        $this->save(['on' => 1, 'style' => 'docked', 'labels' => 1, 'theme_colors' => 1, 'bg' => '#000000', 'brand_active' => 1, 'accent' => '#ff0000',
            'items' => [['key' => 'home', 'on' => 1], ['key' => 'cart', 'on' => 1]]])->assertSessionHasNoErrors();
        $nav = $this->store->fresh()->designed()['bottomnav'];
        $this->assertSame([null, null, 'line', 'normal', 96, 'none'], [$nav['bg'], $nav['accent'], $nav['active'], $nav['height'], $nav['opacity'], $nav['logo']]);
        $html = $this->get('/s/nav-shop')->assertOk()->getContent();
        $this->assertStringContainsString('style="--bn-h:4rem;--bn-r:24px;--bn-op:96%"', $html);
        $this->assertStringContainsString('--bnav-h: calc(4rem + 1px + env(safe-area-inset-bottom))', $html);
        $this->assertStringNotContainsString('data-bnav-item="logo"', $html);

        $this->save(['on' => 1, 'style' => 'floating', 'active' => 'nope', 'items' => [['key' => 'home', 'on' => 1]]])->assertSessionHasErrors('bnav.active');
    }

    /** طلب حسن 01/12: السلة في الجوال في مكان واحد يختاره التاجر، وبأيقونة الرأس نفسها في المكانين */
    public function test_cart_shows_once_on_mobile_where_the_owner_chooses_with_one_icon(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['icons_form' => 1, 'icons' => ['cart' => 'cart'],
            'sections' => [['key' => 'all', 'on' => 1]]])->assertSessionHasNoErrors();
        $items = [['key' => 'home', 'on' => 1], ['key' => 'cart', 'on' => 1], ['key' => 'search', 'on' => 1], ['key' => 'categories', 'on' => 0], ['key' => 'account', 'on' => 0]];
        $headerCart = fn (string $html) => preg_match('/<a [^>]*class="([^"]*)"[^>]*data-cart-link/', $html, $m) ? $m[1] : null;

        // الافتراضي: في الشريط السفلي وحده، فتختفي سلة الرأس في الجوال وتبقى على سطح المكتب
        $this->save(['on' => 1, 'style' => 'docked', 'labels' => 1, 'items' => $items])->assertSessionHasNoErrors();
        $this->assertSame('bottom', $this->store->fresh()->designed()['bottomnav']['cart_place']);
        $html = $this->get('/s/nav-shop')->getContent();
        $this->assertSame(['home', 'cart', 'search'], $this->items($html));
        $this->assertStringContainsString('max-lg:hidden', $headerCart($html));
        $this->assertMatchesRegularExpression('/data-bnav-item="cart".*?data-store-icon="cart"/s', $html);

        // في الأعلى: تسقط من الشريط وتظهر في الرأس
        $this->save(['on' => 1, 'style' => 'docked', 'labels' => 1, 'cart_place' => 'top', 'items' => $items])->assertSessionHasNoErrors();
        $html = $this->get('/s/nav-shop')->getContent();
        $this->assertSame(['home', 'search'], $this->items($html));
        $this->assertStringNotContainsString('max-lg:hidden', $headerCart($html));

        // في المكانين
        $this->save(['on' => 1, 'style' => 'docked', 'labels' => 1, 'cart_place' => 'both', 'items' => $items])->assertSessionHasNoErrors();
        $html = $this->get('/s/nav-shop')->getContent();
        $this->assertSame(['home', 'cart', 'search'], $this->items($html));
        $this->assertStringNotContainsString('max-lg:hidden', $headerCart($html));

        // السلة غير مفعّلة في الشريط: تبقى في الرأس
        $this->save(['on' => 1, 'style' => 'docked', 'labels' => 1, 'items' => [['key' => 'home', 'on' => 1], ['key' => 'cart', 'on' => 0]]])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('max-lg:hidden', $headerCart($this->get('/s/nav-shop')->getContent()));

        $this->save(['on' => 1, 'cart_place' => 'side', 'items' => $items])->assertSessionHasErrors('bnav.cart_place');
    }

    public function test_header_menu_button_hides_while_the_bar_has_categories(): void
    {
        $menu = '/<header.*?data-menu-open.*?<\/header>/s';
        $this->assertDoesNotMatchRegularExpression($menu, $this->get('/s/nav-shop')->assertOk()->getContent());
        // بلا «الأقسام» في الشريط، أو بلا الشريط، يعود زر القائمة إلى الرأس
        $this->save(['on' => 1, 'items' => [['key' => 'home', 'on' => 1], ['key' => 'categories', 'on' => 0], ['key' => 'cart', 'on' => 1]]])->assertSessionHasNoErrors();
        $this->assertMatchesRegularExpression($menu, $this->get('/s/nav-shop')->getContent());
        $this->save(['on' => 0])->assertSessionHasNoErrors();
        $this->assertMatchesRegularExpression($menu, $this->get('/s/nav-shop')->getContent());
    }

    public function test_empty_cart_shows_the_icon_the_owner_picks(): void
    {
        $this->get('/s/nav-shop/cart')->assertOk()->assertSee('data-empty-cart-icon', false)->assertSee('data-store-icon="bag"', false);
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'icons_form' => 1, 'icons' => ['cart' => 'cart']])->assertSessionHasNoErrors();
        $this->assertSame('cart', $this->store->fresh()->designed()['icons']['cart_empty']); // بلا اختيار يتبع أيقونة السلة
        $this->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'icons_form' => 1, 'icons' => ['cart' => 'cart', 'cart_empty' => 'heart']])->assertSessionHasNoErrors();
        $this->assertSame('heart', $this->store->fresh()->designed()['icons']['cart_empty']);
        $this->assertMatchesRegularExpression('/data-empty-cart-icon>.*?data-store-icon="heart"/s', $this->get('/s/nav-shop/cart')->assertOk()->getContent());
    }

    public function test_design_page_has_the_navigation_tab(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'nav']))->assertOk()
            ->assertSee('id="panel-nav"', false)->assertSee('name="bnav[style]"', false)->assertSee('data-bnav-row="branches"', false)->assertSee('شريط التنقل السفلي')
            ->assertSee('name="bnav[active]"', false)->assertSee('name="bnav[logo]"', false)->assertSee('data-bnav-preview', false);
    }

    /** TAS-2870: أشكال وتنسيقات أكثر — الحافة المنحنية حول زر أوسط فيه السلة، والكبسولة، والنقطة والتمدد، والظل والحدود والمسافة ولون الأيقونات وحجمها */
    public function test_notch_style_with_cart_in_the_raised_center_button(): void
    {
        $this->save(['on' => 1, 'style' => 'notch', 'labels' => 1, 'active' => 'dot', 'logo' => 'none', 'center' => 'cart', 'shadow' => 'strong',
            'auto_fg' => 0, 'fg' => '#334155', 'icon_size' => 'lg',
            'items' => [['key' => 'home', 'on' => 1], ['key' => 'categories', 'on' => 1], ['key' => 'cart', 'on' => 1], ['key' => 'search', 'on' => 1], ['key' => 'account', 'on' => 1]]])->assertSessionHasNoErrors();
        $nav = $this->store->fresh()->designed()['bottomnav'];
        // المنحني يجعل الزر الأوسط بارزًا دائمًا
        $this->assertSame(['notch', 'dot', 'raised', 'cart', 'strong', '#334155', 'lg'], [$nav['style'], $nav['active'], $nav['logo'], $nav['center'], $nav['shadow'], $nav['fg'], $nav['icon_size']]);

        $html = $this->get('/s/nav-shop')->assertOk()->getContent();
        // السلة انتقلت إلى الوسط بعددها ولا تتكرر بين العناصر، والانحناء عند عمودها (الثالث من خمسة = الوسط)
        $this->assertSame(['home', 'categories', 'cart', 'search', 'account'], $this->items($html));
        $this->assertMatchesRegularExpression('/store-bnav-center" aria-label="السلة" data-bnav-item="cart"><b>.*?data-cart-count/s', $html);
        $this->assertMatchesRegularExpression('/class="[^"]*store-bnav-notch[^"]*store-bnav-ind-dot[^"]*store-bnav-raised[^"]*store-bnav-shadow-strong/', $html);
        $this->assertStringContainsString(';--bn-fg:#334155;--bn-ic:1.75rem"', $html);
        $this->assertStringContainsString('grid-template-columns: repeat(2, minmax(0, 2fr)) var(--bn-cw) repeat(2, minmax(0, 2fr))', $html);
        // ملاصق للحافة: شريط الشراء يلاصقه
        $this->assertStringContainsString('--bnav-h: calc(4rem + 1px + env(safe-area-inset-bottom)); --bb-gap: 0px;', $html);

        // ثلاثة عناصر: الزر يبقى في منتصف الشاشة، والنصفان متساويان (عنصر بكسرين مقابل عنصرين بكسر)
        $this->save(['on' => 1, 'style' => 'notch', 'labels' => 1, 'center' => 'search',
            'items' => [['key' => 'home', 'on' => 1], ['key' => 'categories', 'on' => 1], ['key' => 'cart', 'on' => 1], ['key' => 'search', 'on' => 1], ['key' => 'account', 'on' => 0]]])->assertSessionHasNoErrors();
        $html = $this->get('/s/nav-shop')->getContent();
        $this->assertSame(['home', 'search', 'categories', 'cart'], $this->items($html));
        $this->assertStringContainsString('grid-template-columns: repeat(1, minmax(0, 2fr)) var(--bn-cw) repeat(2, minmax(0, 1fr))', $html);

        // السلة في أعلى الصفحة: الزر الأوسط يعود شعارًا ولا تظهر السلة في الشريط
        $this->save(['on' => 1, 'style' => 'notch', 'labels' => 1, 'center' => 'cart', 'cart_place' => 'top',
            'items' => [['key' => 'home', 'on' => 1], ['key' => 'cart', 'on' => 1], ['key' => 'account', 'on' => 1], ['key' => 'categories', 'on' => 0], ['key' => 'search', 'on' => 0]]])->assertSessionHasNoErrors();
        $this->assertSame(['home', 'logo', 'account'], $this->items($this->get('/s/nav-shop')->getContent()));
    }

    public function test_island_with_expanding_active_item_inset_border_and_no_shadow(): void
    {
        $this->save(['on' => 1, 'style' => 'island', 'labels' => 0, 'active' => 'expand', 'inset' => 20, 'border' => 0, 'shadow' => 'none', 'auto_fg' => 1, 'fg' => '#000000',
            'items' => [['key' => 'home', 'on' => 1], ['key' => 'search', 'on' => 1], ['key' => 'cart', 'on' => 1], ['key' => 'categories', 'on' => 0], ['key' => 'account', 'on' => 0]]])->assertSessionHasNoErrors();
        $nav = $this->store->fresh()->designed()['bottomnav'];
        $this->assertSame([20, false, 'none', null, 'logo'], [$nav['inset'], $nav['border'], $nav['shadow'], $nav['fg'], $nav['center']]);

        $html = $this->get('/s/nav-shop')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="[^"]*store-bnav-island[^"]*store-bnav-ind-expand[^"]*store-bnav-shadow-none[^"]*store-bnav-noborder/', $html);
        // التمدد يكتب الأسماء ليظهر اسم النشط وحده، والكبسولة بأعمدة بعرض ثابت
        $this->assertDoesNotMatchRegularExpression('/<nav class="[^"]*store-bnav-icons/', $html);
        $this->assertMatchesRegularExpression('/data-bnav-item="home">.*?store-bnav-label/s', $html);
        $this->assertStringContainsString('repeat(3, var(--bn-cell))', $html);
        $this->assertStringContainsString('--bn-in:20px', $html);
        $this->assertStringContainsString('--bnav-h: calc(4rem + 20px + 2px + env(safe-area-inset-bottom)); --bb-gap: .625rem;', $html);

        // القيم غير المعروفة مرفوضة
        $this->save(['on' => 1, 'style' => 'island', 'shadow' => 'huge', 'center' => 'orders', 'icon_size' => 'xl', 'inset' => 40, 'fg' => 'red',
            'items' => [['key' => 'home', 'on' => 1]]])->assertSessionHasErrors(['bnav.shadow', 'bnav.center', 'bnav.icon_size', 'bnav.inset', 'bnav.fg']);
    }

    public function test_old_saved_bars_keep_their_look_with_the_new_options(): void
    {
        $this->store->update(['design' => ['bottomnav' => ['on' => true, 'style' => 'floating', 'labels' => true, 'logo' => 'raised']]]);
        $nav = $this->store->fresh()->designed()['bottomnav'];
        $this->assertSame(['logo', null, 'md', 'soft', true, 12], [$nav['center'], $nav['fg'], $nav['icon_size'], $nav['shadow'], $nav['border'], $nav['inset']]);
        $html = $this->get('/s/nav-shop')->assertOk()->getContent();
        $this->assertStringContainsString('data-bnav-item="logo"', $html);
        $this->assertStringContainsString('style="--bn-h:4rem;--bn-r:24px;--bn-op:96%"', $html);
        $this->assertStringContainsString('+ .75rem + 2px', $html);
    }
}
