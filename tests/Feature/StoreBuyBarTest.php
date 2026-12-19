<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * شريط الشراء في صفحة المنتج (TAS-2816): مكان واحد للكمية والسعر والأزرار بلا تكرار، يخصصه التاجر من «تصميم المتجر ← صفحة المنتج»
 * (الأزرار وترتيبها، وشكل كل زر ومحتواه، والاستدارة، والكمية، والتثبيت على الجوال)، وApple Pay حين تكون البطاقات وApple Pay مفعّلة فقط.
 */
class StoreBuyBarTest extends TestCase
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
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'bar-shop', 'name' => 'متجر الشريط', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->orderBy('id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 20]);
    }

    private function page(): string
    {
        return $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()->getContent();
    }

    private function save(array $bb): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'tab' => 'product', 'bb_form' => 1, 'bb' => $bb]);
    }

    public function test_defaults_keep_the_previous_look_with_one_bar_and_no_duplicate_price_or_buttons(): void
    {
        $d = $this->store->designed()['buybar'];
        $this->assertSame(['add', 'buy', 'applepay'], array_column($d['buttons'], 'key'));
        $this->assertSame(['fill', 'outline'], [$d['buttons'][0]['style'], $d['buttons'][1]['style']]);
        $this->assertSame('text', $d['buttons'][0]['content']);
        $this->assertSame(['full', true, true], [$d['radius'], $d['qty'], $d['sticky']]);

        $html = $this->page();
        // سعر واحد وزر واحد لكل فعل، والشريط الثابت السابق لم يعد موجودًا
        $this->assertSame(1, substr_count($html, 'data-buy-bar'));
        $this->assertSame(1, substr_count($html, 'id="price"'));
        $this->assertSame(1, substr_count($html, 'id="addBtn"'));
        $this->assertSame(1, substr_count($html, 'id="buyBtn"'));
        $this->assertSame(1, substr_count($html, 'id="qty"'));
        $this->assertStringNotContainsString('barPrice', $html);
        $bar = \Illuminate\Support\Str::betweenFirst($html, 'id="buyBar"', '>');
        $this->assertStringContainsString('data-bottom-bar', $bar);
        $this->assertStringContainsString('buy-bar-sticky', $bar);
        $this->assertStringContainsString('--bb-r: 9999px', $html);
        // «اشترِ الآن» يفتح إتمام الطلب مباشرة (لا السلة)
        $this->assertStringContainsString("if (put()) goPay();", $html);
        // Apple Pay لا يظهر والبطاقات غير مفعّلة
        $this->assertStringNotContainsString('id="appleBtn"', $html);
    }

    public function test_merchant_customises_buttons_order_style_content_radius_quantity_and_sticky(): void
    {
        $this->save([
            'buttons' => [
                ['key' => 'buy', 'on' => 1, 'style' => 'fill', 'content' => 'both'],
                ['key' => 'add', 'on' => 1, 'style' => 'outline', 'content' => 'icon'],
                ['key' => 'applepay', 'on' => 0],
            ],
            'radius' => 'sm', 'qty' => 0, 'sticky' => 0,
        ])->assertSessionHasNoErrors()->assertRedirect(route('online-stores.design', [$this->store, 'device' => 'general', 'tab' => 'product']));

        $d = $this->store->fresh()->designed()['buybar'];
        $this->assertSame(['buy', 'add', 'applepay'], array_column($d['buttons'], 'key'));
        $this->assertSame([true, true, false], array_column($d['buttons'], 'on'));
        $this->assertSame(['fill', 'both'], [$d['buttons'][0]['style'], $d['buttons'][0]['content']]);
        $this->assertSame(['outline', 'icon'], [$d['buttons'][1]['style'], $d['buttons'][1]['content']]);
        $this->assertSame(['sm', false, false], [$d['radius'], $d['qty'], $d['sticky']]);

        $html = $this->page();
        $this->assertLessThan(strpos($html, 'id="addBtn"'), strpos($html, 'id="buyBtn"'));
        $this->assertStringContainsString('data-store-icon="wallet"', $html);
        $this->assertStringContainsString('data-store-icon="cart"', $html);
        $add = \Illuminate\Support\Str::betweenFirst($html, 'id="addBtn"', '>');
        $this->assertStringContainsString('border-2', $add);
        $this->assertStringContainsString('aria-label="'.__('أضف للسلة').'"', $add);
        $this->assertStringContainsString('<input id="qty" type="hidden" value="1">', $html);
        $this->assertStringNotContainsString('id="qMinus"', $html);
        $this->assertStringNotContainsString('data-bottom-bar', \Illuminate\Support\Str::betweenFirst($html, 'id="buyBar"', '>'));
        $this->assertStringContainsString('--bb-r: .5rem', $html);
    }

    public function test_one_of_add_or_buy_always_stays_and_hidden_add_remains_for_notify_me(): void
    {
        $this->save(['buttons' => [['key' => 'add', 'on' => 0], ['key' => 'buy', 'on' => 0], ['key' => 'applepay', 'on' => 1]]])->assertSessionHasNoErrors();
        $d = $this->store->fresh()->designed()['buybar'];
        $this->assertTrue(collect($d['buttons'])->firstWhere('key', 'add')['on']);

        $this->save(['buttons' => [['key' => 'buy', 'on' => 1], ['key' => 'add', 'on' => 0]]])->assertSessionHasNoErrors();
        $html = $this->page();
        // «أضف» مخفي لكنه موجود ليصير «نبّهني عند التوفر» حين ينفد المنتج
        $add = \Illuminate\Support\Str::betweenFirst($html, 'id="addBtn"', '>');
        $this->assertStringContainsString('data-bb-off', $add);
        $this->assertMatchesRegularExpression('/class="[^"]*\bhidden"/', $add);
        $this->assertStringContainsString('id="buyBtn"', $html);
    }

    /** طلب حسن (01/12): المنتج النافد يُظهر «نبّهني عند التوفر» وحده، بلا «اشترِ الآن» ولا Apple Pay ولا حقل الكمية */
    public function test_out_of_stock_hides_buy_now_apple_pay_and_quantity(): void
    {
        $this->save(['buttons' => [['key' => 'add', 'on' => 1], ['key' => 'buy', 'on' => 1]], 'qty' => 1])->assertSessionHasNoErrors();
        $bar = fn () => \Illuminate\Support\Str::betweenFirst($this->page(), 'id="buyBar"', '>');
        $this->assertStringNotContainsString('bb-out', $bar());

        DB::table('stock_levels')->where('product_id', $this->product->id)->update(['quantity' => 0]);
        $this->assertStringContainsString('bb-out', $bar());
        $html = $this->page();
        $this->assertStringContainsString('.bb-out .bb-qty, .bb-out [data-bb="buy"], .bb-out [data-bb="applepay"] { display: none !important; }', $html);
        $this->assertStringContainsString("\$('buyBar').classList.toggle('bb-out', out)", $html); // تغيير الخيار يعيد الحكم
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->save(['buttons' => [['key' => 'wishlist', 'on' => 1]]])->assertSessionHasErrors('bb.buttons.0.key');
        $this->save(['buttons' => [['key' => 'add', 'style' => 'neon']]])->assertSessionHasErrors('bb.buttons.0.style');
        $this->save(['radius' => 'huge'])->assertSessionHasErrors('bb.radius');
    }

    public function test_apple_pay_shows_only_when_cards_and_apple_pay_are_enabled_and_merchant_keeps_it(): void
    {
        $this->store->update(['addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $html = $this->page();
        $this->assertStringContainsString('id="appleBtn"', $html);
        $this->assertStringContainsString("window.ApplePaySession?.canMakePayments?.()", $html);

        $this->save(['buttons' => [['key' => 'add', 'on' => 1], ['key' => 'buy', 'on' => 1], ['key' => 'applepay', 'on' => 0]]])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('id="appleBtn"', $this->page());
    }

    public function test_design_tab_renders_with_live_preview(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'product']))->assertOk()
            ->assertSee('id="panel-product"', false)->assertSee('data-bb-preview', false)->assertSee('name="bb_form"', false)
            ->assertSee('data-bb-row="applepay"', false)->assertSee(__('تثبيت الشريط أسفل الشاشة على الجوال'));
    }
    /** TAS-2976: شريط الثقة تحت زر الشراء — مطفأ افتراضيًا، وبلا عبارات يظهر الافتراضي، وعبارات التاجر بلغة الصفحة */
    public function test_trust_bar_under_the_buy_button(): void
    {
        $this->assertStringNotContainsString('data-trust>', $this->page());
        $put = fn (array $trust) => $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'tab' => 'product', 'pdp_form' => 1, 'pdp' => ['trust' => $trust]]);

        $put(['on' => 1, 'items' => [['icon' => 'shield', 'text' => ''], ['icon' => 'truck', 'text' => '']]])->assertSessionHasNoErrors();
        $this->assertSame([], $this->store->fresh()->designed()['pdp']['trust']['items']);
        $html = $this->page();
        $this->assertStringContainsString('data-trust>', $html);
        $this->assertStringContainsString('تسوّق آمن', $html);
        $this->assertStringContainsString('خدمة العملاء', $html);

        $put(['on' => 1, 'items' => [['icon' => 'return', 'text' => 'استرجاع خلال 14 يومًا', 'text_en' => '14-day returns'], ['icon' => 'card', 'text' => 'ادفع بتابي']]])->assertSessionHasNoErrors();
        $this->assertSame(['return', 'card'], array_column($this->store->fresh()->designed()['pdp']['trust']['items'], 'icon'));
        $this->assertStringContainsString('استرجاع خلال 14 يومًا', $this->page());
        $this->followingRedirects()->get(route('store.product', [$this->store->slug, $this->product->public_id]).'?lang=en')->assertSee('14-day returns')->assertDontSee('استرجاع خلال 14 يومًا');

        $put(['on' => 1, 'items' => [['icon' => 'rocket', 'text' => 'x']]])->assertSessionHasErrors('pdp.trust.items.0.icon');
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'product']))->assertSee('data-trust-form', false)->assertSee('name="pdp[trust][items][0][text]"', false);
    }
}
