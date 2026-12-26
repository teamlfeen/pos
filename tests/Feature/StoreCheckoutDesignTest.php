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

/** TAS-2789: صفحة إتمام الطلب بخطوات ومؤشر تقدم وملخص وشريط تأكيد، ويخصصها التاجر من «تصميم المتجر ← إتمام الطلب» */
class StoreCheckoutDesignTest extends TestCase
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
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'co-shop', 'name' => 'متجر الإتمام', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'delivery_fee' => 15]);
        $cat = Category::create(['establishment_id' => $est, 'name' => 'عطور']);
        $this->product = Product::create(['establishment_id' => $est, 'sku' => 'CO-1', 'name' => 'عطر', 'price' => 115, 'category_id' => $cat->id, 'type' => 'service', 'is_active' => true]);
    }

    private function save(array $co, array $extra = [])
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), $extra + ['co_form' => 1, 'co' => $co, 'tab' => 'checkout',
            'sections' => [['key' => 'all', 'on' => 1]]]);
    }

    public function test_default_checkout_is_two_columns_guided_with_progress_summary_trust_and_mobile_bar(): void
    {
        $html = $this->get('/s/co-shop/checkout')->assertOk()->getContent();
        $this->assertStringContainsString('data-layout="split" data-flow="guided" data-summary="end"', $html);
        foreach (['customer', 'fulfilment', 'payment'] as $step) {
            $this->assertStringContainsString('data-progress="'.$step.'"', $html);
            $this->assertStringContainsString('data-step="'.$step.'"', $html);
        }
        // كل خطوة قبل الدفع لها زر متابعة، والملخص المطوي للجوال، وشريط التأكيد الثابت، وشارات الثقة، والملاحظات
        $this->assertSame(2, substr_count($html, 'data-step-next>'));
        $this->assertStringContainsString('data-msum-toggle>', $html);
        $this->assertStringContainsString('data-co-bar', $html);
        $this->assertStringContainsString('data-trust>', $html);
        $this->assertStringContainsString('id="c-notes"', $html);
        $this->assertStringContainsString('class="co-summary', $html);
        // شريط التنقل السفلي لا يظهر في الإتمام، ويبقى في باقي الصفحات
        $this->assertStringNotContainsString('data-bnav-style', $html);
        $this->assertStringContainsString('data-bnav-style', $this->get('/s/co-shop/cart')->getContent());
    }

    public function test_merchant_chooses_layout_flow_texts_and_visibility(): void
    {
        $this->save(['layout' => 'stacked', 'summary' => 'start', 'flow' => 'open', 'notes' => 0, 'trust' => 0, 'thumbs' => 0,
            'notice' => 'الطلبات بعد العاشرة تُجهَّز صباحًا', 'notice_en' => 'Late orders ship tomorrow', 'tone' => 'warning',
            'footnote' => 'الاستبدال خلال 7 أيام'])->assertRedirect(route('online-stores.design', [$this->store, 'device' => 'general', 'tab' => 'checkout']))->assertSessionHasNoErrors();

        $co = $this->store->fresh()->designed()['checkout'];
        $this->assertSame(['stacked', 'open', false, false, 'warning'], [$co['layout'], $co['flow'], $co['notes'], $co['trust'], $co['tone']]);

        $html = $this->get('/s/co-shop/checkout')->assertOk()->getContent();
        $this->assertStringContainsString('data-layout="stacked" data-flow="open"', $html);
        // العمود الواحد: الملخص أعلى الخطوات بزر «تفاصيل الطلب»، وبلا ملخص الجوال المنفصل ولا أزرار متابعة
        $this->assertStringContainsString('data-sum-toggle', $html);
        $this->assertStringNotContainsString('data-msum-toggle>', $html);
        $this->assertStringNotContainsString('data-step-next>', $html);
        $this->assertLessThan(strpos($html, 'data-step="customer"'), strpos($html, 'data-summary-box'));
        $this->assertStringNotContainsString('id="c-notes"', $html);
        $this->assertStringNotContainsString('data-trust>', $html);
        $this->assertStringContainsString('الطلبات بعد العاشرة تُجهَّز صباحًا', $html);
        $this->assertStringContainsString('الاستبدال خلال 7 أيام', $html);

        // الزائر بالإنجليزية يرى النص الإنجليزي، والتذييل بلا ترجمة يبقى بالعربية
        $en = $this->get('/s/co-shop/checkout?lang=en')->assertRedirect();
        $html = $this->get('/s/co-shop/checkout')->getContent();
        $this->assertStringContainsString('Late orders ship tomorrow', $html);
        $this->assertStringContainsString('الاستبدال خلال 7 أيام', $html);
    }

    public function test_summary_can_sit_before_the_steps_in_two_columns(): void
    {
        $this->save(['layout' => 'split', 'summary' => 'start', 'flow' => 'guided', 'notes' => 1, 'trust' => 1, 'thumbs' => 1]);
        $this->assertStringContainsString('lg:order-first', $this->get('/s/co-shop/checkout')->getContent());
    }

    public function test_invalid_values_are_rejected_and_other_tabs_keep_checkout_settings(): void
    {
        $this->save(['layout' => 'grid'])->assertSessionHasErrors('co.layout');
        $this->save(['flow' => 'wizard'])->assertSessionHasErrors('co.flow');
        $this->save(['notice' => str_repeat('ن', 301)])->assertSessionHasErrors('co.notice');

        $this->save(['layout' => 'stacked', 'flow' => 'open', 'notes' => 1, 'trust' => 1, 'thumbs' => 1, 'notice' => '<b>مرحبا</b>']);
        $this->assertSame('مرحبا', $this->store->fresh()->designed()['checkout']['notice']);
        // حفظ تبويب آخر (بلا co_form) لا يمس إعدادات الإتمام
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'bnav_form' => 1, 'bnav' => ['on' => 1, 'items' => [['key' => 'home', 'on' => 1]]]])->assertSessionHasNoErrors();
        $this->assertSame('stacked', $this->store->fresh()->designed()['checkout']['layout']);
    }

    public function test_design_page_has_the_checkout_tab_with_documented_class_names(): void
    {
        $html = $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'checkout']))->assertOk()->getContent();
        $this->assertStringContainsString('id="h-checkout"', $html);
        $this->assertMatchesRegularExpression('/data-panel="checkout"(?![^>]*hidden)/', $html);
        foreach (['.co-step[data-step][data-state]', '.co-confirm-btn', '.co-summary', '.co-bar', '.co-carrier'] as $cls) {
            $this->assertStringContainsString('<code>'.$cls.'</code>', $html);
        }
    }

    public function test_quote_returns_included_vat_and_carrier_base_price(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.addons.update', [$this->store, 'store_shipping']), ['on' => 1])->assertRedirect();
        $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => 'test', 'base_fee' => 20, 'base_weight' => 1,
            'per_kg' => 0, 'item_weight' => 0.5, 'free_over' => 100, 'test_mode' => true, 'is_active' => true, 'eta' => '2-3 أيام']);
        $q = $this->postJson(route('store.quote', 'co-shop'), ['items' => [['product_id' => $this->product->id, 'quantity' => 1]], 'fulfilment' => 'delivery'])->assertOk();
        $this->assertGreaterThan(0, $q->json('vat'));
        $this->assertEqualsWithDelta($q->json('total') - $q->json('total') / 1.15, $q->json('vat'), 0.02);
        // فوق حد الشحن المجاني: السعر صفر، والسعر الأصلي يظهر مشطوبًا في البطاقة
        $this->assertSame(['code' => 'test', 'fee' => 0, 'base' => 20], array_intersect_key($q->json('carriers.0'), array_flip(['code', 'fee', 'base'])));

        $html = $this->get('/s/co-shop/checkout')->getContent();
        $this->assertStringContainsString('data-carrier="test"', $html);
        $this->assertStringContainsString('التوصيل خلال 2-3 أيام', $html);
    }

    public function test_trust_line_and_cart_follow_the_vat_registration(): void
    {
        // BUG-4628 (بلاغ حسن 22/12): المتجر غير المسجل في الضريبة لا يعد بفاتورة ضريبية ولا يكتب «شامل الضريبة»
        $this->assertStringContainsString(__('فاتورة ضريبية إلكترونية لكل طلب'), $this->get('/s/co-shop/checkout')->assertOk()->getContent());
        $this->store->establishment->forceFill(['vat_number' => null])->save();
        $html = $this->get('/s/co-shop/checkout')->assertOk()->getContent();
        $this->assertStringNotContainsString(__('فاتورة ضريبية إلكترونية لكل طلب'), $html);
        $this->assertStringContainsString(__('فاتورة إلكترونية لكل طلب'), $html);
        $this->assertStringNotContainsString(__('شامل الضريبة'), $this->get('/s/co-shop/cart')->assertOk()->getContent());
    }
}

