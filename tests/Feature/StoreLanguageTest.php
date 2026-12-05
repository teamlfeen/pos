<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Support\Currency;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** لغة المتجر الإلكتروني وعملته (TAS-2760): زر اللغة يحفظ الاختيار ويقلب الاتجاه والنصوص والأسماء، وشارة العملة من المنشأة */
class StoreLanguageTest extends TestCase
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
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'lang-shop', 'name' => 'متجر اللغات', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'require_login' => false]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->pluck('product_id'))->firstOrFail();
        $this->product->update(['name' => 'قهوة عربية', 'name_en' => 'Arabic Coffee', 'description' => 'وصف عربي', 'description_en' => 'English description', 'price' => 40, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $this->product->id])->update(['quantity' => 5]);
    }

    private function url(string $name, array $params = []): string
    {
        return route('store.'.$name, [$this->store->slug, ...$params], false);
    }

    public function test_store_is_arabic_by_default_with_an_english_switch_and_the_currency_badge(): void
    {
        $this->get($this->url('show'))->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('قهوة عربية')->assertDontSee('Arabic Coffee')
            ->assertSee('data-lang-switch', false)->assertSee('lang=en', false)->assertSee('data-flag="us"', false)->assertSee('dir="ltr" class="icon-btn lang-btn', false)
            ->assertSee('data-currency', false)->assertSee('SAR')->assertSee('⃁')
            ->assertSee('كل المنتجات');
    }

    public function test_lang_switch_is_remembered_and_redirects_to_the_clean_url(): void
    {
        $this->get($this->url('products', ['q' => 'قهوة', 'lang' => 'en']))
            ->assertRedirect(route('store.products', [$this->store->slug, 'q' => 'قهوة']));

        $this->get($this->url('products'))->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('All products')->assertSee('Arabic Coffee')->assertDontSee('قهوة عربية')
            ->assertSee('lang=ar', false)->assertSee('العربية');

        // يبقى الاختيار في الصفحات الأخرى حتى يعود العميل إلى العربية
        $this->get($this->url('cart'))->assertOk()->assertSee('dir="ltr"', false)->assertSee('window.LANG = "en"', false);
        $this->get($this->url('show', ['lang' => 'ar']))->assertRedirect();
        $this->get($this->url('show'))->assertOk()->assertSee('dir="rtl"', false)->assertSee('قهوة عربية');
    }

    public function test_english_uses_english_names_for_products_categories_and_description(): void
    {
        $cat = Category::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'مشروبات', 'name_en' => 'Drinks']);
        $this->product->update(['category_id' => $cat->id]);

        $this->get($this->url('show', ['lang' => 'en']));
        $this->get($this->url('show'))->assertOk()->assertSee('Drinks')->assertDontSee('مشروبات');
        $this->get($this->url('product', [$this->product->public_id]))->assertOk()
            ->assertSee('Arabic Coffee')->assertSee('English description')->assertDontSee('وصف عربي');

        // اسم بلا ترجمة يبقى كما هو
        $this->product->update(['name_en' => null]);
        $this->get($this->url('product', [$this->product->public_id]))->assertOk()->assertSee('قهوة عربية');
    }

    public function test_unknown_lang_is_ignored_and_staff_ui_locale_does_not_leak_into_the_store(): void
    {
        $this->get($this->url('show', ['lang' => 'fr']))->assertOk()->assertSee('dir="rtl"', false);

        $this->owner->update(['ui_prefs' => ['locale' => 'en']]);
        $this->actingAs($this->owner)->get($this->url('show'))->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_server_messages_follow_the_store_language(): void
    {
        $this->get($this->url('show', ['lang' => 'en']));
        $res = $this->postJson(route('store.order', $this->store->slug, false), ['fulfilment' => 'pickup', 'consent' => 1, 'name' => 'Sara', 'phone' => '0551112233', 'items' => [['product_id' => $this->product->id, 'quantity' => 99]]])
            ->assertStatus(422);
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', collect($res->json('errors'))->flatten()->implode(' '));
    }

    public function test_currency_symbol_comes_from_the_establishment(): void
    {
        $this->assertSame('⃁', Currency::symbol('SAR'));
        $this->assertSame('AED', Currency::symbol('aed'));
        $this->assertSame('SAR', Currency::code('??'));

        $this->owner->establishment->update(['currency' => 'AED']);
        $this->get($this->url('show'))->assertOk()->assertSee('AED')->assertSee('درهم إماراتي');
    }
}
