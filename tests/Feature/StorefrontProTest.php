<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerAccount;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** المتجر الاحترافي: الرئيسية وتصميمها، والأصناف، وصفحة المنتج، والسلة، والدخول برمز الجوال، وطلباتي */
class StorefrontProTest extends TestCase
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
            'slug' => 'pro-shop', 'name' => 'متجر الاحتراف', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->pluck('product_id'))->firstOrFail();
        $this->product->update(['price' => 40, 'tax_rate_id' => null, 'vat_rate' => null, 'description' => 'وصف تجريبي للمنتج']);
        DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $this->product->id])->update(['quantity' => 5]);
    }

    private function url(string $name, array $params = []): string
    {
        return route('store.'.$name, [$this->store->slug, ...$params], false);
    }

    private function login(string $phone = '0551112233'): void
    {
        $code = $this->postJson($this->url('login.code'), ['phone' => $phone])->assertOk()->json('debug_code');
        $res = $this->postJson($this->url('login.verify'), ['phone' => $phone, 'code' => $code])->assertOk();
        if ($res->json('need_name')) {
            $this->postJson($this->url('login.name'), ['name' => 'سارة', 'email' => 'sara@example.com'])->assertOk();
        }
    }

    private function order(array $more = [])
    {
        return $this->postJson($this->url('order'), $more + ['fulfilment' => 'pickup', 'consent' => 1, 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]]);
    }

    public function test_home_shows_sections_in_the_saved_order_and_hides_disabled_ones(): void
    {
        $this->store->update(['design' => [
            'sections' => [['key' => 'all', 'on' => true, 'title' => 'تشكيلتنا'], ['key' => 'announcement', 'on' => true], ['key' => 'featured', 'on' => true], ['key' => 'categories', 'on' => false]],
            'announcement' => ['text' => 'توصيل مجاني فوق 200 ريال', 'link' => null],
            'featured' => [$this->product->id],
        ]]);
        $html = $this->get('/s/pro-shop')->assertOk()->assertSee('تشكيلتنا')->assertSee('توصيل مجاني فوق 200 ريال')
            ->assertSee('data-section="featured"', false)->assertDontSee('data-section="categories"', false)
            ->assertSee('الدفع عند الاستلام')->assertSee($this->url('cart'), false)->getContent();
        $this->assertLessThan(strpos($html, 'data-section="featured"'), strpos($html, 'data-section="all"'));
        // الأقسام غير المحفوظة تأتي بعد المحفوظة بترتيبها الافتراضي
        // والبنرات الإعلانية (TAS-2838) تأتي بعد البنرات مباشرة
        $this->assertSame(['all', 'announcement', 'featured', 'categories', 'banners', 'promos', 'best', 'new', 'payments', 'steps'], array_column($this->store->fresh()->designed()['sections'], 'key'));
    }

    public function test_header_shows_the_brand_without_the_establishment_name_and_no_letter_box_without_logo(): void
    {
        $est = $this->store->establishment;
        $est->forceFill(['brand_name' => 'في اي بي | VIP', 'settings' => array_merge((array) $est->settings, ['invoice' => array_merge((array) ($est->settings['invoice'] ?? []), ['logo' => null])])])->save();
        $html = $this->get('/s/pro-shop')->assertOk()->assertSee('<title>في اي بي | VIP', false)->getContent();
        $header = substr($html, strpos($html, '<header'), strpos($html, '</header>') - strpos($html, '<header'));
        $this->assertStringContainsString('في اي بي | VIP', $header);
        $this->assertStringNotContainsString($est->name, $header);
        $this->assertStringNotContainsString('متجر الاحتراف', $header);
        $this->assertStringNotContainsString('<img', explode('data-store-title', $header)[0]); // لا شعار ولا مربع حرف

        // بلا علامة: اسم المتجر
        $est->forceFill(['brand_name' => null])->save();
        $this->get('/s/pro-shop')->assertOk()->assertSee('data-store-title>متجر الاحتراف<', false);
    }

    public function test_products_page_searches_and_filters_by_category(): void
    {
        $this->get($this->url('products', ['q' => mb_substr($this->product->name, 0, 4)]))->assertOk()->assertSee($this->product->name)->assertSee('نتائج البحث');
        $this->get($this->url('products', ['q' => 'لايوجدشيءبهذاالاسم']))->assertOk()->assertSee('لا توجد منتجات تطابق البحث');
        $cat = $this->product->category;
        if ($cat) {
            $this->get($this->url('products', ['c' => $cat->public_id]))->assertOk()->assertSee($this->product->name);
        }
        $this->get($this->url('products', ['sort' => 'price_desc']))->assertOk();
    }

    public function test_product_page_has_gallery_specs_branch_availability_and_og_tags(): void
    {
        $this->product->update(['specs' => [['label' => 'الحجم', 'value' => '100 مل']]]);
        $page = $this->get($this->url('product', [$this->product->public_id]))->assertOk()
            ->assertSee($this->product->name)->assertSee('وصف تجريبي للمنتج')->assertSee('100 مل')->assertSee('رمز المنتج')
            ->assertSee('الاستلام من:')->assertSee('og:title', false)->assertSee('product:price:amount', false)->assertSee('منتجات مشابهة', false);
        // التوفر في فرع الاستلام من مصدر مخزون المتجر (TAS-2759)
        $mine = collect($page->viewData('branches'))->firstWhere('id', $this->store->branch_id);
        $this->assertEquals($this->store->stockAvailable([$this->product->id])[$this->product->id], $mine['qty']->{$this->product->id});

        // الفروع المخفية من التصميم لا تظهر، وفرع المتجر يبقى للاستلام
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'branches_form' => 1, 'branches_shown' => []])->assertRedirect();
        auth()->logout();
        $this->assertSame([$this->store->branch_id], array_column($this->get($this->url('product', [$this->product->public_id]))->assertOk()->assertSee('الشحن والاسترجاع')->viewData('branches'), 'id'));

        // صنف غير معروض في المتجر (موقوف) → منتجات المتجر مع تنبيه (BUG-3255)
        $this->product->update(['is_active' => false]);
        $this->get($this->url('product', [$this->product->public_id]))->assertRedirect()->assertSessionHas('status');
    }

    public function test_variant_product_page_lists_all_options_and_selects_by_query(): void
    {
        $shoe = Product::withTemplates()->where('establishment_id', $this->owner->establishment_id)->where('has_variants', true)->first();
        if (! $shoe) {
            $this->markTestSkipped('لا يوجد صنف بمتغيرات في البيانات التجريبية');
        }
        $variant = Product::where('parent_id', $shoe->id)->where('is_active', true)->orderByDesc('id')->firstOrFail();
        $page = $this->get($this->url('product', [$shoe->public_id]).'?v='.$variant->public_id)->assertOk()->assertSee($shoe->name)->assertSee('الخيارات');
        $this->assertSame($variant->id, $page->viewData('selected')['id']);
        $this->assertGreaterThan(1, $page->viewData('variants')->count());
    }

    public function test_checkout_requires_a_phone_login_and_the_order_is_linked_to_the_customer(): void
    {
        $this->get($this->url('checkout'))->assertRedirect(route('store.login', ['pro-shop', 'next' => 'checkout']));
        $this->order(['name' => 'سارة', 'phone' => '0551112233'])->assertStatus(401)->assertJsonStructure(['login']);

        // رمز خاطئ يُحسب محاولة، والصحيح يدخل، والعميل الجديد يكتب اسمه
        $code = $this->postJson($this->url('login.code'), ['phone' => '+966 55 111 2233'])->assertOk()->assertJsonPath('phone', '0551112233')->json('debug_code');
        $this->postJson($this->url('login.verify'), ['phone' => '0551112233', 'code' => $code === '1111' ? '2222' : '1111'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson($this->url('login.verify'), ['phone' => '0551112233', 'code' => $code])->assertOk()->assertJsonPath('need_name', true);
        // الاسم والبريد مطلوبان عند إنشاء الحساب
        $this->postJson($this->url('login.name'), ['name' => 'سارة العتيبي'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson($this->url('login.name'), ['name' => 'سارة العتيبي', 'email' => 'not-an-email'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson($this->url('login.name'), ['name' => 'سارة العتيبي', 'email' => 'Sara@Example.com'])->assertOk();
        $party = Party::where('establishment_id', $this->owner->establishment_id)->where('phone', '0551112233')->firstOrFail();
        $this->assertSame('سارة العتيبي', $party->name);
        // الحساب الموحّد (TAS-2926): البريد في الحساب، ولا يصل المتجر إلا مع أول طلب
        $this->assertNull($party->email);
        $this->assertSame('sara@example.com', CustomerAccount::where('phone', '0551112233')->value('email'));

        $this->get($this->url('checkout'))->assertOk()->assertSee('سارة العتيبي')->assertSee('تأكيد الطلب');
        $number = $this->order(['name' => 'اسم آخر يتجاهله الخادم', 'phone' => '0599999999'])->assertCreated()->json('number');
        $order = OnlineOrder::where('number', $number)->firstOrFail();
        $this->assertSame($party->id, $order->party_id);
        $this->assertSame('0551112233', $order->customer_phone);
        $this->assertSame('سارة العتيبي', $order->customer_name);
        $this->assertSame('sara@example.com', $party->fresh()->email);

        $this->get($this->url('orders'))->assertOk()->assertSee($number)->assertSee('طلباتي');
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('data-track-links', false)->assertSee($this->url('orders'), false);

        $this->post($this->url('logout'))->assertRedirect();
        $this->get($this->url('orders'))->assertRedirect(route('store.login', ['pro-shop', 'next' => 'orders']));
    }

    public function test_existing_customer_logs_in_without_a_name_step_and_sees_only_own_orders(): void
    {
        $other = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'is_customer' => true, 'name' => 'خالد', 'phone' => '0552223344']);
        $this->store->update(['require_login' => false]);
        $foreign = $this->order(['name' => 'نورة', 'phone' => '0557776655'])->assertCreated()->json('number');

        $code = $this->postJson($this->url('login.code'), ['phone' => '0552223344'])->json('debug_code');
        $this->postJson($this->url('login.verify'), ['phone' => '0552223344', 'code' => $code])->assertOk()->assertJsonPath('name', 'خالد');
        $mine = $this->order()->assertCreated()->json('number');
        $this->assertSame($other->id, OnlineOrder::where('number', $mine)->value('party_id'));
        $this->get($this->url('orders'))->assertOk()->assertSee($mine)->assertDontSee($foreign);
    }

    public function test_codes_expire_resend_waits_and_attempts_are_limited(): void
    {
        $this->postJson($this->url('login.code'), ['phone' => '0551112233'])->assertOk();
        $this->postJson($this->url('login.code'), ['phone' => '0551112233'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->postJson($this->url('login.code'), ['phone' => '12345'])->assertStatus(422);

        foreach (range(1, 5) as $i) {
            $this->postJson($this->url('login.verify'), ['phone' => '0551112233', 'code' => '0000'])->assertStatus(422);
        }
        // بعد 5 محاولات خاطئة لا يُقبل حتى الرمز الصحيح
        $this->postJson($this->url('login.verify'), ['phone' => '0551112233', 'code' => '0000'])->assertJsonValidationErrors('code');

        $this->travel(2)->minutes();
        $code = $this->postJson($this->url('login.code'), ['phone' => '0551112233'])->assertOk()->json('debug_code');
        $this->travel(6)->minutes();
        $this->postJson($this->url('login.verify'), ['phone' => '0551112233', 'code' => $code])->assertStatus(422);
    }

    public function test_production_without_an_sms_provider_falls_back_to_guest_checkout(): void
    {
        $this->withSession(['_token' => 'csrf-test'])->withHeader('X-CSRF-TOKEN', 'csrf-test'); // فحص CSRF يعمل في الإنتاج
        $this->app['env'] = 'production';
        $this->postJson($this->url('login.code'), ['phone' => '0551112233'])->assertNotFound();
        $this->get($this->url('checkout'))->assertOk()->assertSee('name="phone"', false);
        $this->order(['name' => 'سارة', 'phone' => '0551112233'])->assertCreated();
        $this->app['env'] = 'testing';
    }

    public function test_cart_page_lists_catalog_and_discount_code_box(): void
    {
        $this->get($this->url('cart'))->assertOk()->assertSee('سلة التسوق')->assertSee('متابعة الشراء')->assertSee('ستسجّل الدخول برقم جوالك');
    }

    public function test_owner_designs_the_home_with_sections_banners_and_featured_products(): void
    {
        Storage::fake('local');
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertOk()->assertSee(route('online-stores.design', $this->store), false);
        $this->get(route('online-stores.design', $this->store))->assertOk()->assertSee('أقسام الرئيسية')->assertSee('شريط الإعلان');

        $foreign = Product::withoutGlobalScopes()->where('establishment_id', '!=', $this->owner->establishment_id)->value('id') ?? 999999;
        $this->put(route('online-stores.design.update', $this->store), [
            'sections' => [['key' => 'banners', 'on' => 1], ['key' => 'featured', 'on' => 1, 'title' => 'اختياراتنا'], ['key' => 'all', 'on' => 0]],
            'announcement_text' => 'خصم 10% هذا الأسبوع', 'announcement_link' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('announcement_link');

        $this->put(route('online-stores.design.update', $this->store), [
            'sections' => [['key' => 'banners', 'on' => 1], ['key' => 'featured', 'on' => 1, 'title' => 'اختياراتنا'], ['key' => 'all', 'on' => 0]],
            'announcement_text' => 'خصم 10% هذا الأسبوع', 'announcement_link' => '/s/pro-shop/products',
            'banners' => [['file' => UploadedFile::fake()->image('b.jpg', 1600, 600), 'title' => 'تشكيلة الشتاء', 'link' => 'https://example.com/x']],
            'featured' => [$this->product->id, $foreign],
        ])->assertRedirect(route('online-stores.design', [$this->store, 'device' => 'general']));

        $design = $this->store->fresh()->designed();
        $this->assertSame([$this->product->id], $design['featured']);
        $this->assertSame('اختياراتنا', collect($design['sections'])->firstWhere('key', 'featured')['title']);
        $this->assertFalse(collect($design['sections'])->firstWhere('key', 'all')['on']);
        $this->assertCount(1, $design['banners']);
        $image = $design['banners'][0]['image'];
        Storage::disk('local')->assertExists($image);

        $this->get('/s/pro-shop')->assertOk()->assertSee('تشكيلة الشتاء')->assertSee('اختياراتنا')->assertDontSee('data-section="all"', false);
        $this->get($this->url('banner', [basename($image)]))->assertOk();
        $this->get($this->url('banner', ['aaaaaaaaaaaaaaaa.webp']))->assertNotFound();

        // حذف البنر يحذف صورته من القرص
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), [
            'sections' => [['key' => 'banners', 'on' => 1]], 'banners' => [['keep' => basename($image), 'remove' => 1]],
        ])->assertRedirect();
        Storage::disk('local')->assertMissing($image);
        $this->assertSame([], $this->store->fresh()->designed()['banners']);
    }

    public function test_product_specs_and_gallery_are_edited_from_the_product_dialog(): void
    {
        Storage::fake('local');
        $this->actingAs($this->owner);
        $this->product->establishment->update(['addons' => null]); // كل الإضافات
        $this->get(route('products'))->assertOk()->assertSee('data-specs-box', false)->assertSee('معرض صور الصنف');

        $values = $this->product->fresh()->formValues();
        $this->put(route('products.update', $this->product), array_merge(collect($values)->only(['name', 'sku', 'unit', 'type', 'price'])->all(), [
            'store_form' => 1, 'specs' => "الحجم: 100 مل\nسطر بلا قيمة\nبلد الصنع: فرنسا",
        ]))->assertRedirect();
        $this->assertSame([['label' => 'الحجم', 'value' => '100 مل'], ['label' => 'بلد الصنع', 'value' => 'فرنسا']], $this->product->fresh()->specs);

        $res = $this->postJson(route('products.gallery.store', $this->product), ['image' => UploadedFile::fake()->image('g.png', 600, 600)])->assertOk();
        $file = $res->json('gallery.0.file');
        $this->assertCount(1, $this->product->fresh()->gallery);
        $this->get(route('products.image', $file))->assertOk();
        $this->assertContains(route('products.image', $file), $this->product->fresh()->galleryUrls());
        $this->deleteJson(route('products.gallery.destroy', [$this->product, $file]))->assertOk()->assertJsonCount(0, 'gallery');
        $this->assertNull($this->product->fresh()->gallery);
    }

    public function test_product_with_gallery_images_only_uses_the_first_as_cover_in_cards_and_cart(): void
    {
        // صنف رُفعت صوره للمعرض فقط (حالة حسن 30/11): الغلاف = أول صورة في المعرض، ولا تتكرر في صفحة المنتج
        $file = $this->product->id.'-abcdefghij.webp';
        $this->product->update(['image_path' => null, 'gallery' => ['product-images/1/'.$file]]);
        $this->assertSame(route('products.thumb', $file), $this->product->fresh()->thumbUrl());
        $this->assertSame([route('products.image', $file)], $this->product->fresh()->galleryUrls());
        $this->get($this->url('products'))->assertOk()->assertSee(route('products.thumb', $file), false);
        $cart = $this->get($this->url('cart'))->assertOk()->viewData('products');
        $this->assertSame(route('products.thumb', $file), collect($cart)->firstWhere('id', $this->product->id)['thumb']);
    }

    public function test_signed_in_customer_has_an_account_menu_and_edits_their_details(): void
    {
        $this->get($this->url('products'))->assertOk()->assertSee('تسجيل الدخول')->assertDontSee('بياناتي');
        $this->login('0559998877');
        $this->get($this->url('products'))->assertOk()->assertSee('سارة')->assertSee('طلباتي')->assertSee('بياناتي')->assertSee('تسجيل الخروج')->assertSee('0559998877');

        $this->post($this->url('profile'), ['name' => 'سارة أحمد', 'email' => 'sara@example.com'])->assertRedirect();
        $party = Party::where('phone', '0559998877')->first();
        $this->assertSame('سارة أحمد', $party->name);
        $this->assertSame('sara@example.com', CustomerAccount::where('phone', '0559998877')->value('email'));
        $this->post($this->url('profile'), ['name' => 'س', 'email' => 'x'])->assertSessionHasErrors(['name', 'email']);

        $this->post($this->url('logout'))->assertRedirect();
        $this->post($this->url('profile'), ['name' => 'متسلل'])->assertForbidden();
    }
}
