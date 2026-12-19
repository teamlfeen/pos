<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-2756: تصميم صفحة السلة من «تصميم المتجر ← صفحة السلة»، والافتراضي يُبقي الصفحة كما كانت */
class StoreCartDesignTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'ct-shop', 'name' => 'متجر السلة', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'delivery_fee' => 15, 'free_delivery_over' => 200]);
        $cat = Category::create(['establishment_id' => $est, 'name' => 'عطور']);
        $this->product = Product::create(['establishment_id' => $est, 'sku' => 'CT-1', 'name' => 'عطر السلة', 'price' => 115, 'category_id' => $cat->id, 'type' => 'service', 'is_active' => true]);
        Promotion::create(['establishment_id' => $est, 'name' => 'كود الشتاء', 'type' => 'percent', 'value' => 10, 'code' => 'WIN10', 'is_active' => true]);
    }

    private function save(array $ct, array $extra = [])
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), $extra + ['ct_form' => 1, 'ct' => $ct, 'tab' => 'cart',
            'sections' => [['key' => 'all', 'on' => 1]]]);
    }

    public function test_defaults_keep_the_cart_page_as_it_was(): void
    {
        $this->assertSame(['layout' => 'side', 'coupon' => true, 'continue' => true, 'free_bar' => false, 'suggest' => false, 'notice' => null, 'notice_en' => null, 'tone' => 'info'],
            $this->store->designed()['cart']);

        $html = $this->get('/s/ct-shop/cart')->assertOk()->getContent();
        $this->assertStringContainsString('id="cartBody" class="grid gap-6 lg:grid-cols-3"', $html);
        $this->assertStringContainsString('lg:sticky lg:top-[calc(8rem+var(--closed-h,0px))]', $html);
        $this->assertStringContainsString('id="c-code"', $html);
        $this->assertStringContainsString('data-cart-continue', $html);
        foreach (['data-cart-notice', 'id="freeBar"', 'id="cartSuggest"'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
    }

    public function test_merchant_saves_each_option_and_the_cart_page_follows(): void
    {
        $this->save(['layout' => 'below', 'coupon' => 0, 'continue' => 0, 'free_bar' => 1, 'suggest' => 1,
            'notice' => 'التوصيل مجاني فوق 200 ريال', 'notice_en' => 'Free delivery over SAR 200', 'tone' => 'success'])
            ->assertRedirect(route('online-stores.design', [$this->store, 'device' => 'general', 'tab' => 'cart']))->assertSessionHasNoErrors();

        $ct = $this->store->fresh()->designed()['cart'];
        $this->assertSame(['below', false, false, true, true, 'success'], [$ct['layout'], $ct['coupon'], $ct['continue'], $ct['free_bar'], $ct['suggest'], $ct['tone']]);

        $html = $this->get('/s/ct-shop/cart')->assertOk()->getContent();
        $this->assertStringContainsString('data-cart-layout="below"', $html);
        $this->assertStringContainsString('id="cartBody" class="mx-auto grid max-w-3xl gap-6"', $html);
        $this->assertStringNotContainsString('lg:sticky lg:top-[calc(8rem+var(--closed-h,0px))]', $html);
        $this->assertStringNotContainsString('id="c-code"', $html);
        $this->assertStringNotContainsString('data-cart-continue', $html);
        $this->assertStringContainsString('data-free-over="200"', $html);
        $this->assertStringContainsString('id="cartSuggest"', $html);
        // مرشحون من الأكثر مبيعًا ثم الأحدث بضعف الحد، والصفحة تُخفي ما في السلة وتعرض أولها حتى الحد
        $n = preg_match_all('/data-suggest="\d+(,\d+)*"/', $html);
        $this->assertGreaterThan(0, $n);
        $this->assertLessThanOrEqual(OnlineStore::CART_SUGGEST_MAX * 2, $n);
        $this->assertStringContainsString('data-max="'.OnlineStore::CART_SUGGEST_MAX.'"', $html);
        $this->assertStringContainsString('التوصيل مجاني فوق 200 ريال', $html);
        $this->assertStringContainsString('bg-emerald-50', $html);

        // الزائر بالإنجليزية يرى التنبيه الإنجليزي
        $this->get('/s/ct-shop/cart?lang=en')->assertRedirect();
        $this->assertStringContainsString('Free delivery over SAR 200', $this->get('/s/ct-shop/cart')->getContent());
    }

    public function test_free_delivery_bar_hides_when_the_store_has_no_threshold(): void
    {
        $this->save(['layout' => 'side', 'coupon' => 1, 'continue' => 1, 'free_bar' => 1, 'suggest' => 0]);
        $this->assertStringContainsString('id="freeBar"', $this->get('/s/ct-shop/cart')->getContent());

        $this->store->update(['free_delivery_over' => null]);
        $this->assertStringNotContainsString('id="freeBar"', $this->get('/s/ct-shop/cart')->getContent());
    }

    public function test_invalid_values_are_rejected_and_other_tabs_keep_cart_settings(): void
    {
        $this->save(['layout' => 'grid'])->assertSessionHasErrors('ct.layout');
        $this->save(['tone' => 'loud'])->assertSessionHasErrors('ct.tone');
        $this->save(['suggest' => 'maybe'])->assertSessionHasErrors('ct.suggest');
        $this->save(['notice' => str_repeat('ن', 301)])->assertSessionHasErrors('ct.notice');

        $this->save(['layout' => 'below', 'coupon' => 1, 'continue' => 1, 'notice' => '<b>مرحبا</b>']);
        $this->assertSame('مرحبا', $this->store->fresh()->designed()['cart']['notice']);
        // حفظ تبويب آخر (بلا ct_form) لا يمس إعدادات السلة
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'co_form' => 1, 'co' => ['layout' => 'stacked']])->assertSessionHasNoErrors();
        $this->assertSame('below', $this->store->fresh()->designed()['cart']['layout']);
    }

    public function test_design_page_has_the_cart_panel_before_checkout(): void
    {
        $html = $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'cart']))->assertOk()->getContent();
        $this->assertStringContainsString('id="h-cart"', $html);
        $this->assertStringContainsString('href="#panel-cart"', $html);
        $this->assertMatchesRegularExpression('/data-panel="cart"(?![^>]*hidden)/', $html);
        $this->assertLessThan(strpos($html, 'id="h-checkout"'), strpos($html, 'id="h-cart"'));
        foreach (['name="ct[layout]"', 'name="ct[free_bar]"', 'name="ct[suggest]"', 'name="ct[notice_en]"', '<code>.ct-free</code>'] as $field) {
            $this->assertStringContainsString($field, $html);
        }
        // الأقسام الخاصة بالجهاز لا تعرض السلة (مشتركة للجهازين)
        $this->assertStringNotContainsString('id="h-cart"', $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'desktop']))->getContent());
    }
}
