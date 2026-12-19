<?php

namespace Tests\Feature;

use App\Mcp\Tools;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\McpChange;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StoreBanner;
use App\Models\User;
use App\Platform\DemoStores;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-2907: أدوات MCP لقراءة إعدادات المتجر وجاهزيته، والوسائط، وطرق الدفع، وطلبات المتجر */
class McpStoreManagementToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    private const ALL = ['store.read', 'store.design', 'products.read', 'products.write', 'products.order', 'dashboard.read', 'store.manage', 'store.media', 'digital.write', 'orders.read', 'orders.fulfil', 'orders.files'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        OnlineStore::where('establishment_id', $this->owner->establishment_id)->delete();
    }

    private function connect(array $scopes): string
    {
        $client = $this->postJson('/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => [self::REDIRECT]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's', 'scope' => implode(' ', $scopes)];
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);

        return $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier])->assertOk()->json('access_token');
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

        return ['error' => $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true)];
    }

    private function ok(string $token, string $name, array $args = []): array
    {
        $r = $this->tool($token, $name, $args);
        $this->assertFalse($r['error'], $name.': '.json_encode($r['data'], JSON_UNESCAPED_UNICODE));

        return $r['data'];
    }

    private function png(int $r = 200): string
    {
        $im = imagecreatetruecolor(40, 20);
        imagefill($im, 0, 0, imagecolorallocate($im, $r, 30, 30));
        ob_start();
        imagepng($im);

        return base64_encode((string) ob_get_clean());
    }

    private function product(): Product
    {
        return Product::where('establishment_id', $this->owner->establishment_id)->whereNull('parent_id')->where('type', 'stock')->orderBy('id')->firstOrFail();
    }

    private function storeWith(string $token): OnlineStore
    {
        $id = $this->ok($token, 'create_store', ['name' => 'Haa Store', 'phone' => '0551234567'])['store_id'];

        return OnlineStore::where('public_id', $id)->firstOrFail();
    }

    public function test_all_scopes_list_every_tool_and_orders_need_their_own_scope(): void
    {
        $token = $this->connect(self::ALL);
        $names = array_column($this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'), 'name');
        foreach (['get_store_settings', 'get_store_preview', 'list_media', 'upload_product_images', 'delete_media', 'get_payment_settings', 'update_payment_settings', 'list_online_orders', 'get_online_order'] as $t) {
            $this->assertContains($t, $names, $t);
        }
        // الصلاحيات القديمة كلها تصل إلى كل أداة قديمة (أدوات الأقسام الجديدة في TAS-2967 تحتاج ربطًا بالأقسام)
        $legacy = array_filter(Tools::definitions(), fn ($d) => $d[0] === null || array_intersect((array) $d[0], self::ALL));
        $this->assertCount(count($legacy), $names);

        $noOrders = $this->connect(['store.read', 'store.manage']);
        $this->assertTrue($this->tool($noOrders, 'list_online_orders')['error']);
    }

    public function test_store_settings_and_preview_checklist(): void
    {
        $token = $this->connect(self::ALL);
        $this->assertTrue($this->tool($token, 'get_store_settings')['error']); // لا متجر بعد
        $store = $this->storeWith($token);

        $s = $this->ok($token, 'get_store_settings');
        $this->assertSame('haa-store', $s['slug']);
        $this->assertFalse($s['is_active']);
        $this->assertSame($store->url(), $s['url']);

        $p = $this->ok($token, 'get_store_preview');
        $this->assertFalse($p['ready']);
        $checks = collect($p['checks'])->keyBy('key');
        $this->assertFalse($checks['active']['ok']);
        $this->assertFalse($checks['banners']['ok']);
        $this->assertTrue($checks['contact']['ok']);
        $this->assertNotEmpty($checks['banners']['fix']);
    }

    public function test_upload_several_product_images_list_and_delete_media_with_undo(): void
    {
        $token = $this->connect(self::ALL);
        $store = $this->storeWith($token);
        $product = $this->product();
        $product->update(['image_path' => null, 'gallery' => null]);

        $r = $this->ok($token, 'upload_product_images', ['product' => $product->public_id, 'images' => [['content_base64' => $this->png(), 'filename' => 'a.png'], ['content_base64' => $this->png(90), 'filename' => 'b.png'], ['content_base64' => 'not-base64!!']]]);
        $this->assertSame(2, $r['uploaded']);
        $this->assertSame(['main', 'gallery', 'gallery'], array_column($r['results'], 'as'));
        $this->assertArrayHasKey('error', $r['results'][2]);
        $product->refresh();
        $this->assertNotNull($product->image_path);
        $this->assertCount(1, $product->gallery);

        $this->ok($token, 'upload_store_media', ['kind' => 'banner', 'content_base64' => $this->png(), 'filename' => 'banner.png', 'title' => 'تخفيضات']);
        $media = $this->ok($token, 'list_media');
        $this->assertCount(1, $media['banners']);
        $row = collect($media['products']['items'])->firstWhere('id', $product->public_id);
        $this->assertNotNull($row['image']);
        $this->assertCount(1, $row['gallery']);
        $this->assertNotContains($product->public_id, array_column($this->ok($token, 'list_media', ['without_image' => true])['products']['items'], 'id'));

        // حذف الصورة الإضافية ثم التراجع عنه
        $del = $this->ok($token, 'delete_media', ['kind' => 'product_gallery', 'product' => $product->public_id, 'file' => $row['gallery'][0]['file']]);
        $this->assertEmpty($product->fresh()->gallery);
        $this->ok($token, 'undo_change', ['change' => $del['change_id']]);
        $this->assertCount(1, $product->fresh()->gallery);

        // حذف البنر ثم التراجع: يعود بالرقم نفسه
        $banner = StoreBanner::where('online_store_id', $store->id)->firstOrFail();
        $del = $this->ok($token, 'delete_media', ['kind' => 'banner', 'banner' => $banner->id]);
        $this->assertNull(StoreBanner::find($banner->id));
        $this->ok($token, 'undo_change', ['change' => $del['change_id']]);
        $this->assertSame('تخفيضات', StoreBanner::find($banner->id)?->title);

        $this->assertTrue($this->tool($token, 'delete_media', ['kind' => 'banner', 'banner' => 999999])['error']);
    }

    public function test_payment_settings_read_without_secrets_and_toggle_with_undo(): void
    {
        $token = $this->connect(self::ALL);
        $store = $this->storeWith($token);
        $store->update(['payment_settings' => ['tabby' => ['on' => true, 'mode' => 'own', 'secret_key' => 'sk_live_SECRET', 'public_key' => 'pk']]]);

        $r = $this->tool($token, 'get_payment_settings');
        $this->assertFalse($r['error']);
        $this->assertStringNotContainsString('sk_live_SECRET', json_encode($r['data']));
        $this->assertTrue($r['data']['cash_on_delivery']['available_now']);
        $this->assertSame(['card', 'tabby', 'tamara'], array_column($r['data']['online'], 'method'));
        $this->assertSame('own', collect($r['data']['online'])->firstWhere('method', 'tabby')['account']);

        $c = $this->ok($token, 'update_payment_settings', ['tabby' => false, 'card' => false]);
        $store->refresh();
        $this->assertFalse(StorePayments::setting($store, 'tabby')['on']);
        $this->assertSame('sk_live_SECRET', StorePayments::setting($store, 'tabby')['secret_key']); // المفاتيح باقية
        $this->assertFalse(StorePayments::setting($store, 'card')['on']);
        $change = McpChange::where('public_id', $c['change_id'])->firstOrFail();
        $this->assertStringNotContainsString('SECRET', json_encode([$change->before, $change->after]));

        $this->ok($token, 'undo_change', ['change' => $c['change_id']]);
        $this->assertTrue(StorePayments::setting($store->fresh(), 'tabby')['on']);
        $this->assertTrue($this->tool($token, 'update_payment_settings', [])['error']);

        // الدفع عند الاستلام (TAS-3007)
        $this->ok($token, 'update_payment_settings', ['cod' => false]);
        $this->assertTrue(StorePayments::codSwitchedOff($store->fresh()));
        $this->assertFalse($this->tool($token, 'get_payment_settings')['data']['cash_on_delivery']['on']);
    }

    /** BUG-4317: المنشأة التجريبية تدفع بالمحاكي: get_payment_settings يوافق get_store_preview، ولا ينقصها آيبان */
    public function test_demo_store_payment_settings_match_the_preview(): void
    {
        $token = $this->connect(self::ALL);
        $store = $this->storeWith($token);
        $est = $this->owner->establishment;
        $est->forceFill(['is_demo' => true])->save();
        $store->forceFill(['addons' => DemoStores::STORE_ADDONS])->save();

        $preview = collect($this->tool($token, 'get_store_preview')['data']['checks'])->firstWhere('key', 'online_payments');
        $settings = $this->tool($token, 'get_payment_settings')['data'];
        $this->assertTrue($settings['test_mode']);
        $available = collect($settings['online'])->where('available_now', true)->pluck('method')->values()->all();
        $this->assertSame($preview['detail'], $available, json_encode($settings, JSON_UNESCAPED_UNICODE));
        $this->assertNotEmpty($available);
        $this->assertSame([], collect($settings['online'])->pluck('missing')->flatten()->all());

        // صفحة الدفع الإلكتروني: لا تنبيه «أكمل ما ينقص» مع «تظهر للعميل»
        $this->actingAs($this->owner)->get(route('online-payments.index'))->assertOk()->assertDontSee('أكمل ما ينقص ليعمل الدفع بحساب المنصة')->assertSee('تظهر للعميل');
    }

    public function test_online_orders_list_and_details_stay_inside_the_establishment(): void
    {
        $token = $this->connect(self::ALL);
        $store = $this->storeWith($token);
        $product = $this->product();
        $order = OnlineOrder::create(['establishment_id' => $store->establishment_id, 'online_store_id' => $store->id, 'branch_id' => $store->branch_id, 'location_id' => $store->location_id,
            'number' => 'W-MCP-1', 'customer_name' => 'ريم', 'customer_phone' => '0551112299', 'fulfilment' => 'delivery', 'address' => 'الرياض، الملقا', 'status' => 'new', 'subtotal' => 100, 'delivery_fee' => 15, 'total' => 115]);
        $order->items()->create(['product_id' => $product->id, 'name' => $product->name, 'quantity' => 2, 'price' => 50, 'line_total' => 100]);

        $list = $this->ok($token, 'list_online_orders', ['status' => 'new']);
        $this->assertSame(1, $list['total']);
        $this->assertSame('W-MCP-1', $list['orders'][0]['number']);
        $this->assertSame(0, $this->ok($token, 'list_online_orders', ['status' => 'completed'])['total']);
        $this->assertSame(1, $this->ok($token, 'list_online_orders', ['search' => '1112299'])['total']);

        $d = $this->ok($token, 'get_online_order', ['order' => 'W-MCP-1']);
        $this->assertSame('الرياض، الملقا', $d['address']);
        $this->assertEquals(2, $d['items'][0]['quantity']);
        $this->assertEquals(115, $d['total']);

        // طلب منشأة أخرى بالرقم نفسه لا يظهر
        $other = Establishment::where('id', '!=', $store->establishment_id)->first();
        if ($other) {
            OnlineOrder::whereKey($order->id)->update(['establishment_id' => $other->id]);
            $this->assertTrue($this->tool($token, 'get_online_order', ['order' => 'W-MCP-1'])['error']);
        }
    }

    public function test_digital_files_accept_word_powerpoint_pdf_and_zip(): void
    {
        $token = $this->connect(self::ALL);
        $product = $this->product();
        $this->ok($token, 'configure_digital_delivery', ['product' => $product->public_id, 'kind' => 'file']);
        foreach (['guide.docx', 'deck.pptx', 'old.doc', 'slides.ppt', 'book.pdf', 'pack.zip'] as $name) {
            $r = $this->ok($token, 'upload_digital_product', ['product' => $product->public_id, 'content_base64' => base64_encode('content of '.$name), 'filename' => $name]);
            $this->assertSame($name, $r['file_name']);
        }
        $this->assertTrue($this->tool($token, 'upload_digital_product', ['product' => $product->public_id, 'content_base64' => base64_encode('x'), 'filename' => 'run.exe'])['error']);
    }

    /** TAS-2922: صورة مستقلة لكل تصنيف، وإعدادات بطاقات التصنيفات من update_store_design دون أن تضيع الصور */
    public function test_category_image_tool_and_catrow_settings(): void
    {
        $token = $this->connect(self::ALL);
        $store = $this->storeWith($token);
        $cats = Category::where('establishment_id', $this->owner->establishment_id)->orderBy('id')->take(2)->get();
        [$a, $b] = [$cats[0]->public_id, $cats[1]->public_id];

        $r = $this->ok($token, 'upload_category_image', ['store' => $store->public_id, 'category' => $a, 'content_base64' => $this->png(), 'filename' => 'c.png']);
        $this->assertSame('applied', $r['status']);
        $items = collect($store->fresh()->designed()['catrow']['items'])->keyBy('cat');
        $this->assertStringStartsWith('store-cats/', $items[$a]['image']);
        $this->assertTrue($items[$a]['on']);
        $this->get($r['image_url'])->assertOk()->assertHeader('Content-Type', 'image/webp');

        // الإعدادات تُدمج، والصورة تبقى، والتصنيف الغريب يُتجاهل، والمسار الذي يكتبه المساعد لا يُقبل
        $this->ok($token, 'update_store_design', ['store' => $store->public_id, 'design' => ['catrow' => ['shape' => 'rounded', 'fit' => 'contain', 'size' => 'lg',
            'items' => [['cat' => $b, 'on' => false], ['cat' => $a, 'image' => 'logos/other.png'], ['cat' => 'nope']]]]]);
        $row = $store->fresh()->designed()['catrow'];
        $this->assertSame(['rounded', 'contain', 'lg', 'row'], [$row['shape'], $row['fit'], $row['size'], $row['layout']]);
        $this->assertSame([$b, $a], array_column($row['items'], 'cat'));
        $this->assertFalse($row['items'][0]['on']);
        $this->assertSame($items[$a]['image'], $row['items'][1]['image']);

        $this->ok($token, 'upload_category_image', ['store' => $store->public_id, 'category' => $a, 'remove' => true]);
        $this->assertNull(collect($store->fresh()->designed()['catrow']['items'])->keyBy('cat')[$a]['image']);
        $this->assertTrue($this->tool($token, 'upload_category_image', ['store' => $store->public_id, 'category' => 'nope', 'remove' => true])['error']);

        $tools = collect($this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'))->keyBy('name');
        $this->assertSame(['file'], $tools['upload_category_image']['_meta']['openai/fileParams']);
    }

    /** TAS-2923: الواجهة الرئيسية وعبارات الخدمات والرأس والخلفية والخطوط من المساعد: دمج على الحالي، والصورة بأداة الرفع فقط */
    public function test_product_open_mode_section_order_and_card_buttons_merge(): void
    {
        $token = $this->connect(self::ALL);
        $store = $this->storeWith($token);
        $this->ok($token, 'update_store_design', ['store' => $store->public_id, 'device' => 'mobile', 'design' => ['pdp' => ['zoom' => false], 'listing' => ['cols' => 4, 'card' => ['cart' => 'icon']]]]);

        // TAS-2925: مفتاح واحد في pdp أو listing.card يبقي الباقي
        $r = $this->ok($token, 'update_store_design', ['store' => $store->public_id, 'device' => 'mobile', 'design' => ['pdp' => ['open' => 'left', 'order' => ['desc']], 'listing' => ['card' => ['actions' => 'name']]]]);
        $this->assertSame('left', $r['result']['pdp']['open']);
        $d = $store->fresh()->designed('mobile');
        $this->assertSame(['left', false, ['desc', 'options', 'of_info', 'of_fields', 'of_addons']], [$d['pdp']['open'], $d['pdp']['zoom'], $d['pdp']['order']]);
        $this->assertSame(['name', 'icon', 4], [$d['listing']['card']['actions'], $d['listing']['card']['cart'], $d['listing']['cols']]);
        $this->assertSame('page', $store->fresh()->designed('desktop')['pdp']['open']);

        // TAS-2935: البطاقات في الصف وإطار البطاقة يُدمجان دون أن يضيع الباقي
        $this->ok($token, 'update_store_design', ['store' => $store->public_id, 'device' => 'mobile', 'design' => ['listing' => ['cols_mobile' => 1, 'one_layout' => 'side', 'card' => ['frame' => 'none']]]]);
        $d = $store->fresh()->designed('mobile')['listing'];
        $this->assertSame([1, 'side', 'none', 'name', 4], [$d['cols_mobile'], $d['one_layout'], $d['card']['frame'], $d['card']['actions'], $d['cols']]);

        // #78: الأسماء الشائعة تُفهم (drawer لوحة جانبية، popup نافذة)، والقيمة غير المعروفة تُرفض بدل أن تصير «صفحة» بصمت
        $this->ok($token, 'update_store_design', ['store' => $store->public_id, 'device' => 'mobile', 'design' => ['pdp' => ['open' => 'popup']]]);
        $this->assertSame('modal', $store->fresh()->designed('mobile')['pdp']['open']);
        $r = $this->ok($token, 'update_store_design', ['store' => $store->public_id, 'device' => 'desktop', 'design' => ['pdp' => ['open' => 'drawer']]]);
        $this->assertSame('right', $r['result']['pdp']['open']);
        $bad = $this->tool($token, 'update_store_design', ['store' => $store->public_id, 'device' => 'desktop', 'design' => ['pdp' => ['open' => 'carousel']]]);
        $this->assertTrue($bad['error']);
        $this->assertSame('right', $store->fresh()->designed('desktop')['pdp']['open']);

        // #75 و#76: اسم العلامة ونصه المختصر وحجمه، ووضع العرض، وتوسيط الأقسام
        $this->ok($token, 'update_store_design', ['store' => $store->public_id, 'device' => 'mobile', 'design' => ['header' => ['name_text' => 'هاء', 'name_text_en' => 'HAA', 'name_size' => 'lg'],
            'style' => ['mode' => 'light'], 'catrow' => ['align' => 'center']]]);
        $d = $store->fresh()->designed('mobile');
        $this->assertSame(['هاء', 'HAA', 'lg', true, 'light', 'center'], [$d['header']['name_text'], $d['header']['name_text_en'], $d['header']['name_size'], $d['header']['name'], $d['style']['mode'], $d['catrow']['align']]);
    }

    public function test_store_look_through_update_store_design_and_hero_upload(): void
    {
        $token = $this->connect(self::ALL);
        $store = $this->storeWith($token);

        $r = $this->ok($token, 'upload_store_media', ['kind' => 'hero', 'store' => $store->public_id, 'content_base64' => $this->png(), 'filename' => 'hero.png']);
        $image = $store->fresh()->designed('desktop')['intro']['image'];
        $this->assertStringStartsWith('store-banners/', $image);
        $this->get($r['image_url'])->assertOk();

        $this->ok($token, 'update_store_design', ['store' => $store->public_id, 'device' => 'desktop', 'design' => [
            'intro' => ['title' => 'هاء | HAA — مساحتك للتميز التعليمي', 'text' => 'إنجازك يبدأ من هاء', 'cta' => 'اكتشف المنتجات', 'align' => 'center', 'overlay' => 50, 'image' => 'logos/other.png'],
            'perks' => ['auto' => ['prep' => false, 'pay' => false], 'items' => [['text' => 'منتجات رقمية'], ['text' => 'تصاميم مخصصة'], ['text' => 'دعم ومساعدة']]],
            'header' => ['bg' => '#1E3A8A', 'logo' => 'lg'],
            'hero' => ['cols' => 2],
        ]]);
        $d = $store->fresh()->designed('desktop');
        $this->assertSame([$image, 'center', 50, 'center'], [$d['intro']['image'], $d['intro']['align'], $d['intro']['overlay'], $d['intro']['valign']]);
        $this->assertSame(['pickup' => true, 'delivery' => true, 'prep' => false, 'pay' => false, 'min' => true], $d['perks']['auto']);
        $this->assertSame(['#1e3a8a', 'lg', 2, 'cover'], [$d['header']['bg'], $d['header']['logo'], $d['hero']['cols'], $d['hero']['fit']]);

        // الدمج: تغيير مفتاح واحد يبقي الباقي، والخلفية والخط مشتركة للجهازين
        $this->ok($token, 'update_store_design', ['store' => $store->public_id, 'device' => 'desktop', 'design' => ['intro' => ['valign' => 'bottom'], 'style' => ['font' => 'naskh', 'bg' => '#f5f5f4']]]);
        $d = $store->fresh()->designed('desktop');
        $this->assertSame(['هاء | HAA — مساحتك للتميز التعليمي', 'bottom', $image], [$d['intro']['title'], $d['intro']['valign'], $d['intro']['image']]);
        $this->assertSame('naskh', $store->fresh()->designed('mobile')['style']['font']);
        $this->get($store->url().'?device=desktop')->assertOk()->assertSee('مساحتك للتميز التعليمي')->assertSee('منتجات رقمية')->assertSee('Noto Naskh Arabic', false);

        $this->assertTrue($this->tool($token, 'update_store_design', ['store' => $store->public_id, 'design' => ['intro' => ['link' => 'javascript:alert(1)']]])['error']);
        $this->ok($token, 'update_store_design', ['store' => $store->public_id, 'device' => 'desktop', 'design' => ['intro' => ['image' => null]]]);
        $this->assertNull($store->fresh()->designed('desktop')['intro']['image']);
        $this->assertArrayHasKey('intro', $this->ok($token, 'get_store_design', ['store' => $store->public_id])['design']);
    }
}
