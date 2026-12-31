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

/** TAS-2925: طريقة فتح المنتج لكل جهاز (لوحة يمين أو يسار، أو نافذة، أو صفحة)، وترتيب أقسام صفحة المنتج، ومكان زري المفضلة والعرض السريع */
class StoreProductOpenModeTest extends TestCase
{
    use RefreshDatabase;

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    private const MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15';

    private User $owner;

    private OnlineStore $store;

    private Category $cat;

    private Product $run;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'haa', 'name' => 'هاء', 'is_active' => true, 'pickup' => true]);
        $this->cat = Category::create(['establishment_id' => $est, 'name' => 'الحقائب التدريبية']);
        $mk = fn ($sku, $name, $price, $extra = []) => Product::create(array_replace(['establishment_id' => $est, 'sku' => $sku, 'name' => $name, 'price' => $price, 'tax_rate_id' => null, 'vat_rate' => 0,
            'category_id' => $this->cat->id, 'type' => 'service', 'is_active' => true], $extra));
        $mk('BAG', 'حقيبة تدريبية متكاملة', 400);
        $this->run = Product::withTemplates()->create(['establishment_id' => $est, 'sku' => 'RUN', 'name' => 'حذاء جري', 'price' => 200, 'tax_rate_id' => null, 'vat_rate' => 0, 'category_id' => $this->cat->id,
            'type' => 'service', 'is_active' => true, 'description' => 'وصف الحذاء الطويل', 'has_variants' => true, 'variant_options' => [['name' => 'اللون', 'values' => ['أسود', 'أبيض']]]]);
        $mk('RUN-01', 'حذاء جري — أسود', 200, ['parent_id' => $this->run->id, 'variant_values' => ['اللون' => 'أسود']]);
        $mk('RUN-02', 'حذاء جري — أبيض', 220, ['parent_id' => $this->run->id, 'variant_values' => ['اللون' => 'أبيض']]);
    }

    private function savePdp(string $device, array $pdp)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => $device, 'tab' => 'product', 'pdp_form' => 1,
            'pdp' => array_map(fn () => 1, OnlineStore::PDP_SHOW) + $pdp]);
    }

    private function productUrl(): string
    {
        return '/s/haa/p/'.$this->run->public_id;
    }

    public function test_defaults_keep_the_full_page_the_section_order_and_buttons_on_the_image(): void
    {
        $pdp = $this->store->designed('desktop')['pdp'];
        $this->assertSame('page', $pdp['open']);
        $this->assertSame(['options', 'of_info', 'of_fields', 'of_addons', 'desc'], $pdp['order']);
        $this->assertSame('image', $this->store->designed('mobile')['listing']['card']['actions']);

        $list = $this->get('/s/haa/products?c='.$this->cat->public_id, ['User-Agent' => self::MAC])->assertOk();
        // الصفحة الكاملة: لا لوحة منتج، و«اختر الخيارات» يفتح العرض السريع من أسفل الشاشة (TAS-4280)
        $list->assertDontSee('id="productPanel"', false)->assertSee('data-product-link', false)->assertSee('id="quickDlg"', false);
        // الزران داخل صندوق الصورة (لا على حافة البطاقة في عرض القائمة)
        $this->assertMatchesRegularExpression('~store-card-media[^>]*>.*?store-card-acts absolute end-2 top-2~s', $list->getContent());

        // صفحة المنتج: الخيارات قبل الوصف افتراضيًا، والرأس ظاهر
        $this->get($this->productUrl())->assertOk()->assertSee('data-store-header', false)
            ->assertSee('style="order:1" data-pdp-sec="options"', false)->assertSee('style="order:5" data-desc', false)
            // البيانات المنظمة: ‏@context كان يُترجم كتعليمة Blade في Laravel 13
            ->assertSee('{"@context":"https://schema.org","@type":"Product"', false)->assertDontSee('$__contextArgs', false);
    }

    public function test_each_device_has_its_own_open_mode_and_order(): void
    {
        $this->savePdp('mobile', ['open' => 'right', 'order' => ['desc', 'options']])->assertSessionHasNoErrors();
        $this->savePdp('desktop', ['open' => 'modal'])->assertSessionHasNoErrors();
        $this->savePdp('desktop', ['open' => 'top'])->assertSessionHasErrors('pdp.open');
        $this->savePdp('desktop', ['order' => ['desc', 'price']])->assertSessionHasErrors('pdp.order.1');

        $store = $this->store->fresh();
        $this->assertSame(['right', ['desc', 'options', 'of_info', 'of_fields', 'of_addons']], [$store->designed('mobile')['pdp']['open'], $store->designed('mobile')['pdp']['order']]);
        $this->assertSame('modal', $store->designed('desktop')['pdp']['open']);

        auth()->logout();
        $this->get('/s/haa', ['User-Agent' => self::IPHONE])->assertOk()->assertSee('id="productPanel"', false)->assertSee('data-mode="right"', false)->assertSee('pp-right', false);
        $this->get('/s/haa', ['User-Agent' => self::MAC])->assertOk()->assertSee('data-mode="modal"', false)->assertSee('pp-modal', false);

        // الجوال يرى الوصف قبل الخيارات، والرابط المباشر صفحة كاملة برأسها
        $this->get($this->productUrl(), ['User-Agent' => self::IPHONE])->assertOk()->assertSee('data-store-header', false)
            ->assertSee('style="order:1" data-desc', false)->assertSee('style="order:2" data-pdp-sec="options"', false);
    }

    public function test_embedded_product_page_has_no_header_footer_or_panel(): void
    {
        $this->savePdp('desktop', ['open' => 'left'])->assertSessionHasNoErrors();
        auth()->logout();

        $page = $this->get($this->productUrl().'?embed=1', ['User-Agent' => self::MAC])->assertOk();
        $page->assertSee('store-embed', false)->assertSee('<meta name="robots" content="noindex">', false)
            ->assertDontSee('data-store-header', false)->assertDontSee('id="productPanel"', false)->assertDontSee('مسار التنقل')
            ->assertSee('حذاء جري')->assertSee('id="buyBar"', false)->assertSee("type: 'store:added'", false);
        // ?embed= خارج صفحة المنتج لا يغيّر شيئًا
        $this->get('/s/haa?embed=1', ['User-Agent' => self::MAC])->assertOk()->assertSee('data-store-header', false)->assertSee('data-mode="left"', false);
    }

    public function test_card_buttons_beside_the_name_or_hidden(): void
    {
        $save = fn ($actions) => $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => 'desktop', 'tab' => 'listing', 'ls_form' => 1,
            'ls' => ['quick' => 1, 'card' => ['fav' => 1, 'actions' => $actions]]]);
        $list = fn () => $this->get('/s/haa/products?c='.$this->cat->public_id, ['User-Agent' => self::MAC])->assertOk()->getContent();

        $save('name')->assertSessionHasNoErrors();
        $html = $list();
        $this->assertMatchesRegularExpression('~data-product-link>حقيبة تدريبية متكاملة</a>\s*<div class="store-card-acts -mt-0.5 flex shrink-0 gap-1">~u', $html);
        $this->assertStringContainsString('data-quick=', $html);
        $this->assertStringNotContainsString('store-card-acts absolute', $html);

        $save('off')->assertSessionHasNoErrors();
        $html = $list();
        $this->assertStringNotContainsString('<button type="button" data-quick=', $html); // زر «!» (و«اختر الخيارات» رابط يفتح العرض السريع، TAS-4280)
        $this->assertStringNotContainsString('fav-btn', $html);

        $save('corner')->assertSessionHasErrors('ls.card.actions');
    }

    public function test_card_buttons_on_the_image_move_to_the_card_corner_in_rows_view(): void
    {
        // BUG-5310: في عرض الصفوف كانا على الصورة الصغيرة فيغطيان اسم المنتج، فلهما نسخة في زاوية البطاقة تظهر في هذا العرض فقط
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => 'desktop', 'tab' => 'listing', 'ls_form' => 1,
            'ls' => ['quick' => 1, 'card' => ['fav' => 1, 'actions' => 'image']]])->assertSessionHasNoErrors();
        $html = $this->get('/s/haa/products?c='.$this->cat->public_id, ['User-Agent' => self::MAC])->assertOk()->getContent();

        $this->assertStringContainsString('data-acts="image"', $html);
        $this->assertStringContainsString('store-card-acts absolute end-2 top-2 z-[1] flex flex-col', $html);
        $this->assertMatchesRegularExpression('~store-card-acts store-card-acts-row absolute end-2 top-2 hidden gap-1">\s*<button type="button" data-fav="[^"]+"[^>]*>~u', $html);
        $this->assertSame(substr_count($html, 'store-card-acts-row'), substr_count($html, 'data-acts="image"'));
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.store-grid[data-view="list"] .store-card-media .store-card-acts { display: none; }', $css);
        $this->assertStringContainsString('.store-grid[data-view="list"] .store-card-acts-row { display: flex; }', $css);
    }
}
