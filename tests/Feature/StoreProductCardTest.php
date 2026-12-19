<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Support\ColorNames;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-2841: بطاقة المنتج يصممها التاجر (التقييم، والمبيعات، والشارات، والشحن المجاني، وزر السلة، والخيارات) وفلترا التقييم والأقسام */
class StoreProductCardTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private CashRegister $register;

    private Category $wear;

    private Category $shoes;

    private Product $cap;

    private Product $run;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'wear', 'name' => 'متجر الأزياء', 'is_active' => true, 'pickup' => true]);
        $this->wear = Category::create(['establishment_id' => $est, 'name' => 'الأزياء']);
        $this->shoes = Category::create(['establishment_id' => $est, 'name' => 'أحذية', 'parent_id' => $this->wear->id]);
        $mk = fn ($sku, $name, $price, $extra = []) => Product::create(array_replace(['establishment_id' => $est, 'sku' => $sku, 'name' => $name, 'price' => $price, 'tax_rate_id' => null, 'vat_rate' => 0,
            'category_id' => $this->shoes->id, 'type' => 'service', 'is_active' => true], $extra));
        $this->cap = $mk('CAP', 'قبعة', 40, ['category_id' => $this->wear->id]);
        $mk('BAG', 'حقيبة', 120, ['category_id' => $this->wear->id]);
        $this->run = Product::withTemplates()->create(['establishment_id' => $est, 'sku' => 'RUN', 'name' => 'حذاء جري', 'price' => 200, 'tax_rate_id' => null, 'vat_rate' => 0, 'category_id' => $this->shoes->id,
            'type' => 'service', 'is_active' => true, 'has_variants' => true, 'variant_options' => [['name' => 'اللون', 'values' => ['أسود', 'أبيض']]]]);
        $mk('RUN-01', 'حذاء جري — أسود', 200, ['parent_id' => $this->run->id, 'variant_values' => ['اللون' => 'أسود']]);
        $mk('RUN-02', 'حذاء جري — أبيض', 220, ['parent_id' => $this->run->id, 'variant_values' => ['اللون' => 'أبيض']]);
    }

    private function list(string $qs = '')
    {
        return $this->get('/s/wear/products?c='.$this->wear->public_id.($qs !== '' ? '&'.$qs : ''));
    }

    private function design(array $card, array $extra = [])
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['tab' => 'listing', 'ls_form' => 1, 'ls' => ['card' => $card] + $extra, 'sections' => [['key' => 'all', 'on' => 1]]])
            ->assertSessionHasNoErrors();
    }

    private function rate(Product $p, float $avg, int $count): void
    {
        DB::table('products')->where('id', $p->id)->update(['rating_avg' => $avg, 'rating_count' => $count]);
    }

    private function tile(string $name, string $qs = ''): array
    {
        return collect($this->list($qs)->viewData('page')->items())->firstWhere('name', $name);
    }

    public function test_defaults_show_rating_from_price_and_color_swatches_but_not_sales(): void
    {
        $this->rate($this->run, 4.6, 12);
        $html = $this->list()->assertOk()->getContent();

        $this->assertStringContainsString('data-card-rating', $html);
        $this->assertStringContainsString('4.6', $html);
        $this->assertStringContainsString('(12)', $html);
        $this->assertStringContainsString('يبدأ من', $html);
        // «اللون» يُعرض دوائر ملونة، وبيانات المتغيرات للبطاقة (الصورة والسعر والإضافة للسلة)
        $this->assertStringContainsString('background: #111111', $html);
        $this->assertStringContainsString('data-card-variants=', $html);
        $this->assertStringNotContainsString('data-card-sold', $html);
        $this->assertSame(1, substr_count($html, 'data-card-rating'), 'المنتج بلا تقييم لا يعرض نجومًا');
    }

    public function test_rating_hidden_when_merchant_hides_it(): void
    {
        $this->rate($this->run, 4.6, 12);
        $this->design(['rating' => 0]);
        $this->assertStringNotContainsString('data-card-rating', $this->list()->getContent());

        $this->design(['rating' => 1]);
        $this->store->update(['addons' => ['store_coupons'], 'reviews' => ['on' => false]]); // التقييمات أساسية لا تُوقف (TAS-3031)
        $this->assertStringContainsString('data-card-rating', $this->list()->getContent());
    }

    public function test_merchant_card_design_is_saved_and_applied(): void
    {
        $this->design(['sold' => 1, 'sold_min' => 1, 'cart' => 'icon', 'align' => 'center', 'radius' => 'none', 'shadow' => 'always', 'ratio' => 'portrait', 'fav' => 0, 'swatches' => 0]);
        $card = $this->store->fresh()->designed()['listing']['card'];
        $this->assertSame([true, 1, 'icon', 'center', 'none', 'always', 'portrait', false, false],
            [$card['sold'], $card['sold_min'], $card['cart'], $card['align'], $card['radius'], $card['shadow'], $card['ratio'], $card['fav'], $card['swatches']]);

        $html = $this->list()->getContent();
        $this->assertStringContainsString('data-cart="icon"', $html);
        $this->assertStringContainsString('aspect-[3/4]', $html);
        $this->assertStringNotContainsString('class="fav-btn', $html);
        $this->assertStringNotContainsString('data-swatch=', $html);
        $this->assertStringNotContainsString('store-card-actions', $html, 'زر السلة أيقونة بجانب السعر بدل الصف السفلي');

        $this->design(['cart' => 'image']);
        $html = $this->list()->getContent();
        $this->assertStringContainsString('store-card-overlay', $html);
        $this->assertStringContainsString('store-card-actions mt-auto w-full pt-3 hidden', $html, 'صف السلة السفلي لعرض القائمة فقط');
    }

    public function test_designer_section_with_preview_in_listing_tab(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'listing']))->assertOk()
            ->assertSee('data-card-designer', false)->assertSee('data-cd-preview', false)->assertSee('name="ls[card][cart]"', false);
    }

    public function test_invalid_card_values_are_rejected(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['tab' => 'listing', 'ls_form' => 1, 'ls' => ['card' => ['cart' => 'side', 'sold_min' => 3]], 'sections' => [['key' => 'all', 'on' => 1]]])
            ->assertSessionHasErrors(['ls.card.cart', 'ls.card.sold_min']);
    }

    public function test_sold_count_from_invoices_after_returns_with_merchant_minimum(): void
    {
        $this->design(['sold' => 1, 'sold_min' => 5]);
        $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->cap->id, 'quantity' => 3]], 'payments' => [['method' => 'cash', 'amount' => 120]]])->assertCreated();
        $this->assertSame(3, $this->tile('قبعة')['sold']);
        $this->assertStringNotContainsString('تم شراؤه', $this->list()->getContent(), 'أقل من الحد الأدنى');

        $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->cap->id, 'quantity' => 4]], 'payments' => [['method' => 'cash', 'amount' => 160]]])->assertCreated();
        $this->assertStringContainsString('تم شراؤه 7 مرات', $this->list()->getContent());
    }

    public function test_free_shipping_badge_only_when_price_reaches_store_limit(): void
    {
        $this->store->update(['delivery' => true, 'delivery_fee' => 20, 'free_delivery_over' => 100]);
        $this->assertSame(100.0, $this->store->fresh()->freeShippingOver());
        $html = $this->list()->getContent();
        $this->assertSame(2, substr_count($html, 'data-card-free'), 'الحقيبة (120) والحذاء (200) فقط، لا القبعة (40)');

        $this->store->update(['free_delivery_over' => null]);
        $this->assertNull($this->store->fresh()->freeShippingOver());
        $this->assertStringNotContainsString('data-card-free', $this->list()->getContent());
    }

    public function test_sale_badge_and_struck_price_from_running_promotion(): void
    {
        Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'خصم القبعات', 'type' => 'percent', 'value' => 25, 'scope' => 'products', 'product_ids' => [$this->cap->id], 'is_active' => true]);
        $tile = $this->tile('قبعة');
        $this->assertSame(30.0, (float) $tile['offer']);
        $html = $this->list()->getContent();
        $this->assertStringContainsString('data-badge="sale"', $html);
        $this->assertStringContainsString('خصم 25٪', $html);
    }

    public function test_rating_filter_counts_and_filters_by_threshold(): void
    {
        $this->rate($this->run, 4.6, 12);
        $this->rate($this->cap, 3.2, 4);
        $facets = $this->list()->viewData('facets');
        $this->assertSame([4 => 1, 3 => 2, 2 => 2], $facets['rating']);

        $this->assertSame(['حذاء جري'], collect($this->list('r=4')->viewData('page')->items())->pluck('name')->all());
        $this->assertSame(1, $this->list('r=4')->viewData('chosenCount'));
        $this->assertNull($this->list('r=5')->viewData('chosen')['rating'], 'حد بلا منتجات يُهمل');

        $this->design([], ['filters' => ['price' => 1, 'brand' => 1, 'stock' => 1, 'options' => 1, 'rating' => 0, 'cats' => 1]]);
        $this->assertSame([], $this->list()->viewData('facets')['rating']);
    }

    public function test_category_filter_lists_result_categories_and_filters(): void
    {
        $res = $this->list()->assertOk();
        $cats = $res->viewData('facets')['cats'];
        $this->assertEquals([$this->wear->public_id => 2, $this->shoes->public_id => 1], array_map(fn ($c) => $c['n'], $cats));
        $res->assertSee('data-filter="cats"', false);

        $this->assertSame(['حذاء جري'], collect($this->list('k[]='.$this->shoes->public_id)->viewData('page')->items())->pluck('name')->all());
        $this->assertSame([], $this->list('k[]=nope')->viewData('chosen')['cats']);
    }

    public function test_color_names_map_to_css(): void
    {
        $this->assertTrue(ColorNames::isColorOption('اللون'));
        $this->assertTrue(ColorNames::isColorOption('Colour'));
        $this->assertFalse(ColorNames::isColorOption('المقاس'));
        $this->assertSame('#1e3a8a', ColorNames::css('كحلي'));
        $this->assertSame('#2563eb', ColorNames::css('الأزرق'));
        $this->assertSame('#abcdef', ColorNames::css('#abcdef'));
        $this->assertNull(ColorNames::css('XL'));
    }
}
