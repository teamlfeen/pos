<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Support\StoreNav;
use App\Models\MessageBalance;
use App\Models\PlatformSetting;
use App\Services\StoreCustomers;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** بنود التدقيق الشامل للمتجر (TAS-3778): وقت التحقق من جوال العميل، وشرط رقم التواصل في الجاهزية */
class StoreAuditTest extends TestCase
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
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'confirm-shop', 'name' => 'متجر التأكيد', 'is_active' => true, 'pickup' => true, 'require_login' => true, 'login_at' => 'confirm']);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->pluck('product_id'))->firstOrFail();
        $this->product->update(['price' => 40, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $this->product->id])->update(['quantity' => 5]);
    }

    private function url(string $name, array $params = []): string
    {
        return route('store.'.$name, [$this->store->slug, ...$params], false);
    }

    private function order(array $more = [])
    {
        return $this->postJson($this->url('order'), $more + ['fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]]);
    }

    public function test_checkout_opens_without_login_and_the_code_is_asked_when_confirming(): void
    {
        // الصفحة تُفتح للزائر بحقلي الاسم والجوال وسطر يشرح متى يصل الرمز، والسلة لا تفتح نافذة الدخول
        $this->get($this->url('checkout'))->assertOk()->assertSee('data-verify-note', false)->assertSee('id="c-phone"', false);
        $this->get($this->url('cart'))->assertOk()->assertDontSee('data-login-checkout', false);

        // الإرسال بلا تحقق: 401 ومعه verify فتفتح الصفحة نافذة الرمز على الجوال نفسه
        $this->order(['name' => 'منى', 'phone' => '0551239876'])->assertStatus(401)->assertJson(['verify' => true]);

        // بعد الرمز يُرسل الطلب نفسه، باسم الحساب وجواله المتحقق منه
        $code = $this->postJson($this->url('login.code'), ['phone' => '0551239876'])->assertOk()->json('debug_code');
        if ($this->postJson($this->url('login.verify'), ['phone' => '0551239876', 'code' => $code])->assertOk()->json('need_name')) {
            $this->postJson($this->url('login.name'), ['name' => 'منى', 'email' => 'mona@example.com'])->assertOk();
        }
        $this->order(['name' => 'اسم آخر', 'phone' => '0500000000'])->assertCreated();
        $this->assertDatabaseHas('online_orders', ['online_store_id' => $this->store->id, 'customer_phone' => '0551239876']);
    }

    public function test_the_default_still_asks_before_the_checkout_page(): void
    {
        $this->store->update(['login_at' => 'start']);
        $this->get($this->url('checkout'))->assertRedirect();
        $this->order(['name' => 'منى', 'phone' => '0551239876'])->assertStatus(401)->assertJsonMissing(['verify' => true]);
        $this->get($this->url('cart'))->assertSee('data-login-checkout', false);
    }

    public function test_the_merchant_chooses_the_moment_in_the_store_dialog(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertOk()->assertSee('name="login_at"', false);
        $base = $this->store->only(['name', 'slug', 'branch_id', 'location_id', 'stock_source']) + ['pickup' => 1, 'is_active' => 1, 'require_login' => 1];
        $this->put(route('online-stores.update', $this->store), $base + ['login_at' => 'start'])->assertSessionHasNoErrors();
        $this->assertSame('start', $this->store->fresh()->login_at);
        $this->put(route('online-stores.update', $this->store), $base + ['login_at' => 'confirm'])->assertSessionHasNoErrors();
        $this->assertSame('confirm', $this->store->fresh()->login_at);
        $this->put(route('online-stores.update', $this->store), $base + ['login_at' => 'later'])->assertSessionHasErrors('login_at');
    }

    public function test_store_whatsapp_counts_as_the_contact_number_and_the_link_opens_the_field(): void
    {
        $contact = fn () => collect(StoreNav::readiness($this->store->fresh()))->firstWhere('key', 'contact');
        $this->store->update(['phone' => null, 'design' => ['footer' => ['saved' => true, 'contact' => ['whatsapp' => null]]]]);
        $this->assertFalse($contact()['done']);
        $this->assertStringContainsString('edit='.$this->store->public_id, $contact()['url']);
        $this->assertStringContainsString('focus=phone', $contact()['url']);

        $this->store->update(['design' => ['footer' => ['saved' => true, 'contact' => ['whatsapp' => '0551230000']]]]);
        $this->assertTrue($contact()['done']);

        $this->actingAs($this->owner)->get($contact()['url'])->assertOk()->assertSee('data-edit-store="'.$this->store->public_id.'"', false);
    }

    public function test_when_codes_cannot_be_sent_the_customer_orders_without_a_code(): void
    {
        $this->store->update(['login_at' => 'start']);
        $this->get($this->url('checkout'))->assertRedirect();

        // انتهى الحد المجاني ولا رصيد: لا يتوقف البيع عند «تعذر إرسال الرمز»
        PlatformSetting::put('messaging', ['basic_daily' => 0, 'basic_tiers' => [['daily' => 0, 'monthly' => 0]]]);
        MessageBalance::updateOrCreate(['establishment_id' => $this->store->establishment_id], ['balance' => 0]);
        $this->assertTrue(StoreCustomers::codesBlocked($this->store));
        $this->get($this->url('checkout'))->assertOk()->assertSee('id="c-phone"', false);
        $this->order(['name' => 'منى', 'phone' => '0551239876'])->assertCreated();

        // بعد الشحن يعود التحقق
        MessageBalance::where('establishment_id', $this->store->establishment_id)->update(['balance' => 10]);
        $this->assertFalse(StoreCustomers::codesBlocked($this->store));
        $this->get($this->url('checkout'))->assertRedirect();
    }

    public function test_tracking_ids_are_validated_saved_and_load_the_official_scripts(): void
    {
        $base = $this->store->only(['name', 'slug', 'branch_id', 'location_id', 'stock_source']) + ['pickup' => 1, 'is_active' => 1];
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $base + ['tracking' => ['meta' => '<script>alert(1)</script>']])->assertSessionHasErrors('tracking.meta');
        $this->put(route('online-stores.update', $this->store), $base + ['tracking' => ['ga4' => 'g-abc1234', 'meta' => '123456789012345', 'snap' => '', 'tiktok' => 'C4ABCDEFGHIJ1234567', 'gtm' => 'GTM-AB12CD']])->assertSessionHasNoErrors();
        $this->assertEquals(['ga4' => 'G-ABC1234', 'meta' => '123456789012345', 'tiktok' => 'C4ABCDEFGHIJ1234567', 'gtm' => 'GTM-AB12CD'], $this->store->fresh()->tracking);
        $this->get(route('online-stores.index'))->assertSee('name="tracking[ga4]"', false)->assertSee('tracking[meta]', false);

        $home = $this->get(route('store.show', $this->store->slug, false))->assertOk();
        $home->assertSee('googletagmanager.com/gtag/js?id=G-ABC1234', false)->assertSee('fbevents.js', false)->assertSee('analytics.tiktok.com', false)
            ->assertSee('gtm.js', false)->assertDontSee('sc-static.net', false)->assertSee("storeTrack('page')", false);

        // بلا أكواد: لا سكربت خارجي، والدالة فارغة لا تكسر الصفحة
        $this->store->update(['tracking' => null]);
        $this->get(route('store.show', $this->store->slug, false))->assertDontSee('fbevents.js', false)->assertSee('window.storeTrack = () => {}', false);
    }

    public function test_sitemap_readable_category_urls_and_product_seo_fields(): void
    {
        $this->store->update(['require_login' => false]);
        $cat = $this->product->category;
        $this->product->update(['seo_title' => 'عنوان مخصص للبحث', 'seo_description' => 'وصف مخصص لمحركات البحث']);

        $xml = $this->get(route('store.sitemap', $this->store->slug, false))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();
        $this->assertStringContainsString('<urlset', $xml);
        $this->assertStringContainsString('/p/'.$this->product->public_id, $xml);
        $this->assertStringContainsString('/c/'.$cat->public_id.'-', $xml);

        // الرابط المقروء يفتح القسم نفسه، وصفحة القسم القديمة تشير إليه بالرابط الأساسي
        $readable = \App\Http\Controllers\StorefrontController::categoryUrl($this->store, $cat->public_id, $cat->label());
        $this->get(parse_url($readable, PHP_URL_PATH))->assertOk()->assertSee($this->product->name);
        $this->get($this->url('products', ['c' => $cat->public_id]))->assertOk()->assertSee('<link rel="canonical" href="'.e($readable).'">', false);

        $this->get($this->url('product', [$this->product->public_id]))->assertOk()
            ->assertSee('<title>عنوان مخصص للبحث</title>', false)->assertSee('content="وصف مخصص لمحركات البحث"', false);
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertSee('data-sitemap', false);
    }
}
