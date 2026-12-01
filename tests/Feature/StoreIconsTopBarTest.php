<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Support\StoreIcons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-2790: أيقونات المتجر من مكتبة أوسع يختار منها التاجر، وعناصر يضيفها إلى الشريط العلوي */
class StoreIconsTopBarTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'icon-shop', 'name' => 'متجر الأيقونات', 'is_active' => true, 'pickup' => true]);
        $this->cat = Category::create(['establishment_id' => $est, 'name' => 'عروض']);
        Product::create(['establishment_id' => $est, 'sku' => 'ICN-1', 'name' => 'عطر', 'price' => 10, 'category_id' => $this->cat->id, 'type' => 'service', 'is_active' => true]);
    }

    private function save(array $data)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['icons_form' => 1, 'tab' => 'icons',
            'sections' => [['key' => 'all', 'on' => 1]], ...$data]);
    }

    /** أيقونة زر في الرأس: مفتاح أول أيقونة داخل العنصر الذي يحمل السمة */
    private function iconOf(string $html, string $attr): ?string
    {
        return preg_match('/'.$attr.'[^>]*>\s*(?:<[^>]+>\s*)*?<svg[^>]*data-store-icon="([a-z-]+)"/s', $html, $m) ? $m[1] : null;
    }

    public function test_defaults_keep_the_current_icons_and_the_language_flag(): void
    {
        $icons = $this->store->designed()['icons'];
        $this->assertSame(['search', 'bag', 'heart', 'flag', 'moon'], [$icons['search'], $icons['cart'], $icons['favorites'], $icons['lang'], $icons['theme']]);
        $this->assertSame([], $this->store->designed()['toplinks']);

        $html = $this->get('/s/icon-shop')->assertOk()->getContent();
        $this->assertSame('search', $this->iconOf($html, 'data-search-open aria-haspopup'));
        $this->assertSame('bag', $this->iconOf($html, 'data-cart-link'));
        $this->assertMatchesRegularExpression('/data-lang-switch[^>]*><svg[^>]*data-flag="us"/', $html);
        // الوضع الداكن الافتراضي: قمر في الفاتح وشمس في الداكن
        $this->assertMatchesRegularExpression('/data-store-icon="moon".*?data-store-icon="sun"/s', $html);
        $this->assertStringNotContainsString('data-top-link', $html);
    }

    public function test_owner_changes_every_header_icon_from_the_library(): void
    {
        $this->save(['icons' => ['search' => 'scan', 'cart' => 'basket', 'favorites' => 'star', 'lang' => 'translate', 'account' => 'user-circle',
            'menu' => 'apps', 'theme' => 'contrast', 'branches' => 'map', 'categories' => 'layers', 'orders' => 'receipt']])
            ->assertSessionHasNoErrors()->assertRedirect(route('online-stores.design', [$this->store, 'device' => 'general', 'tab' => 'icons']));

        $html = $this->get('/s/icon-shop')->assertOk()->getContent();
        $this->assertSame('scan', $this->iconOf($html, 'data-search-open aria-haspopup'));
        $this->assertSame('basket', $this->iconOf($html, 'data-cart-link'));
        $this->assertSame('star', $this->iconOf($html, 'data-fav-link'));
        $this->assertSame('translate', $this->iconOf($html, 'data-lang-switch'));
        $this->assertSame('translate', $this->iconOf($html, 'data-menu-lang'));
        // زر القائمة في الرأس يختفي ما دام «الأقسام» في الشريط السفلي، وأيقونته محفوظة لمن يوقف الشريط
        $this->assertSame('apps', $this->store->fresh()->designed()['icons']['menu']);
        $this->assertSame('layers', $this->iconOf($html, 'store-cats-btn'));
        $this->assertStringNotContainsString('data-flag="us"', $html);
        $this->assertStringNotContainsString('data-store-icon="sun"', $html);
    }

    public function test_unknown_icons_are_rejected_and_flag_is_only_for_language(): void
    {
        $this->save(['icons' => ['search' => 'not-an-icon']])->assertSessionHasErrors('icons.search');
        $this->save(['icons' => ['cart' => 'flag']])->assertSessionHasErrors('icons.cart');
        $this->save(['icons' => ['lang' => 'flag']])->assertSessionHasNoErrors();
        // تصميم محفوظ قديم بأيقونة لم تعد في المكتبة يرجع للافتراضية
        $this->store->update(['design' => ['icons' => ['cart' => 'gone']]]);
        $this->assertSame('bag', $this->store->fresh()->designed()['icons']['cart']);
    }

    public function test_bottom_bar_accepts_the_wider_library(): void
    {
        $this->assertGreaterThanOrEqual(60, count(StoreIcons::keys()));
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['bnav_form' => 1, 'sections' => [['key' => 'all', 'on' => 1]],
            'bnav' => ['on' => 1, 'style' => 'docked', 'labels' => 1, 'items' => [['key' => 'home', 'on' => 1, 'icon' => 'store'], ['key' => 'cart', 'on' => 1, 'icon' => 'basket']]]])
            ->assertSessionHasNoErrors();
        $html = $this->get('/s/icon-shop')->getContent();
        $this->assertMatchesRegularExpression('/data-bnav-item="home".*?data-store-icon="store"/s', $html);
    }

    public function test_owner_adds_ordered_top_links_with_icons_labels_and_devices(): void
    {
        $this->save(['toplinks' => [
            ['on' => 1, 'icon' => 'percent', 'label' => 'العروض', 'label_en' => 'Offers', 'text' => 1, 'kind' => 'category', 'target' => $this->cat->public_id, 'devices' => 'all'],
            ['on' => 1, 'icon' => 'headset', 'label' => 'الدعم', 'text' => 0, 'kind' => 'url', 'target' => 'https://example.com/help', 'devices' => 'desktop'],
            ['on' => 1, 'icon' => '', 'label' => 'المنتجات', 'kind' => 'products', 'devices' => 'mobile'],
            ['on' => 0, 'icon' => 'gift', 'label' => 'مخفي', 'kind' => 'home'],
        ]])->assertSessionHasNoErrors();

        $tops = $this->store->fresh()->designed()['toplinks'];
        $this->assertCount(4, $tops);
        $this->assertTrue($tops[2]['text'], 'بلا أيقونة يظهر الاسم دائمًا');

        $html = $this->get('/s/icon-shop')->assertOk()->getContent();
        preg_match_all('/<a href="([^"]+)"[^>]*class="store-top-link ([^"]*)"[^>]*data-top-link="([a-z]+)"/', $html, $m);
        $this->assertSame(['category', 'url', 'products'], $m[3]);
        $this->assertStringContainsString('c='.$this->cat->public_id, $m[1][0]);
        $this->assertSame('https://example.com/help', $m[1][1]);
        $this->assertStringContainsString('max-lg:hidden', $m[2][1]);
        $this->assertStringContainsString('lg:hidden', $m[2][2]);
        $this->assertMatchesRegularExpression('/data-top-link="url"[^>]*>.*?data-store-icon="headset"/s', $html);
        $this->assertMatchesRegularExpression('/target="_blank" rel="noopener"[^>]*data-top-link="url"/', $html);
        $this->assertStringNotContainsString('مخفي', $html);
        // والقائمة الجانبية فيها العناصر نفسها للجوال
        $this->assertSame(3, substr_count($html, 'data-menu-top-link'));

        $en = $this->followingRedirects()->get('/s/icon-shop?lang=en')->getContent();
        $this->assertMatchesRegularExpression('/data-top-link="category"[^>]*>.*?Offers/s', $en);
    }

    public function test_top_links_validation(): void
    {
        $this->save(['toplinks' => [['kind' => 'url', 'target' => 'javascript:alert(1)', 'label' => 'x']]])->assertSessionHasErrors('toplinks.0.target');
        $this->save(['toplinks' => [['kind' => 'url', 'target' => 'https://a.test']]])->assertSessionHasErrors('toplinks.0.label');
        $this->save(['toplinks' => [['kind' => 'category']]])->assertSessionHasErrors('toplinks.0.target');
        $this->save(['toplinks' => [['kind' => 'nope']]])->assertSessionHasErrors('toplinks.0.kind');
        $this->save(['toplinks' => array_fill(0, OnlineStore::MAX_TOP_LINKS + 1, ['kind' => 'home'])])->assertSessionHasErrors('toplinks');
        // قسم محذوف يسقط من الرأس
        $this->save(['toplinks' => [['kind' => 'category', 'target' => 'missing00', 'label' => 'قسم قديم']]])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('data-top-link', $this->get('/s/icon-shop')->getContent());
    }

    public function test_design_page_has_the_icons_tab_with_preview_and_picker(): void
    {
        $this->save(['toplinks' => [['kind' => 'home', 'icon' => 'home', 'label' => 'البداية']]]);
        $html = $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'icons']))->assertOk()->getContent();
        $this->assertStringContainsString('id="panel-icons"', $html);
        $this->assertDoesNotMatchRegularExpression('/id="panel-icons"[^>]*hidden/', $html);
        foreach (array_keys(OnlineStore::ICON_SLOTS) as $slot) {
            $this->assertStringContainsString('data-ic-slot="'.$slot.'"', $html);
        }
        $this->assertSame(1, substr_count($html, 'id="iconPanel"'));
        foreach (StoreIcons::keys() as $k) {
            $this->assertStringContainsString('data-icon="'.$k.'"', $html);
        }
        $this->assertStringContainsString('البداية', $html);
        $this->assertStringContainsString('data-ic-bar="mobile"', $html);
    }
}
