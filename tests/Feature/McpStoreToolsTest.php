<?php

namespace Tests\Feature;

use App\Models\McpChange;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StoreBanner;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2905: أدوات MCP لإنشاء المتجر وإعداداته، ورفع الشعار والبنرات وصور المنتجات، والمنتجات الرقمية وتسليمها */
class McpStoreToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        OnlineStore::where('establishment_id', $this->owner->establishment_id)->delete();
    }

    private function connect(array $scopes, bool $approval = false): string
    {
        $client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's', 'scope' => implode(' ', $scopes)];
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => $approval ? 1 : 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);

        return $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier])->assertOk()->json('access_token');
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

        return ['error' => $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true)];
    }

    private function png(): string
    {
        $im = imagecreatetruecolor(40, 20);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 30, 30));
        ob_start();
        imagepng($im);

        return base64_encode((string) ob_get_clean());
    }

    public function test_new_scopes_expose_the_new_tools_only_when_granted(): void
    {
        $read = $this->connect(['store.read']);
        $names = array_column($this->withHeader('Authorization', 'Bearer '.$read)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'), 'name');
        $this->assertNotContains('create_store', $names);
        $this->assertTrue($this->tool($read, 'create_store', ['name' => 'هاء'])['error']);

        $all = $this->connect(['store.read', 'store.manage', 'store.media', 'digital.write', 'products.read']);
        $names = array_column($this->withHeader('Authorization', 'Bearer '.$all)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'), 'name');
        foreach (['create_store', 'update_store_settings', 'upload_store_media', 'upload_digital_product', 'configure_digital_delivery', 'undo_change'] as $t) {
            $this->assertContains($t, $names, $t);
        }
    }

    public function test_create_store_update_settings_activate_and_undo(): void
    {
        $token = $this->connect(['store.read', 'store.manage']);
        $r = $this->tool($token, 'create_store', ['name' => 'Haa Store', 'tagline' => 'كل ما تحتاجه', 'delivery' => true, 'delivery_fee' => 15]);
        $this->assertFalse($r['error'], json_encode($r['data'], JSON_UNESCAPED_UNICODE));
        $store = OnlineStore::where('public_id', $r['data']['store_id'])->firstOrFail();
        $this->assertSame('haa-store', $store->slug);
        $this->assertFalse((bool) $store->is_active);
        $this->assertTrue((bool) $store->pickup && (bool) $store->delivery);
        $this->assertEquals(15, (float) $store->delivery_fee);
        $this->assertSame($this->owner->establishment_id, $store->establishment_id);

        // التفعيل وتعديل الإعدادات، والرابط المحجوز يُرفض
        $u = $this->tool($token, 'update_store_settings', ['store' => $store->public_id, 'is_active' => true, 'phone' => '0551234567', 'min_order' => 50]);
        $this->assertFalse($u['error'], json_encode($u['data'], JSON_UNESCAPED_UNICODE));
        $store->refresh();
        $this->assertTrue((bool) $store->is_active);
        $this->assertEquals(50, (float) $store->min_order);
        $this->assertTrue($this->tool($token, 'update_store_settings', ['store' => $store->public_id, 'pickup' => false, 'delivery' => false])['error']);
        $this->assertTrue($this->tool($token, 'update_store_settings', ['store' => $store->public_id, 'slug' => 'Bad Slug'])['error']);

        // التراجع عن التفعيل ثم عن الإنشاء
        $this->assertFalse($this->tool($token, 'undo_change', ['change' => $u['data']['change_id']])['error']);
        $this->assertFalse((bool) $store->fresh()->is_active);
        $this->assertFalse($this->tool($token, 'undo_change', ['change' => $r['data']['change_id']])['error']);
        $this->assertNull(OnlineStore::find($store->id));
    }

    public function test_store_creation_waits_for_approval_when_required(): void
    {
        $token = $this->connect(['store.manage'], true);
        $r = $this->tool($token, 'create_store', ['name' => 'متجر هاء', 'slug' => 'haa']);
        $this->assertSame('pending', $r['data']['status']);
        $this->assertFalse(OnlineStore::where('slug', 'haa')->exists());
        $this->actingAs($this->owner)->post(route('ai-assistants.changes', McpChange::where('public_id', $r['data']['change_id'])->first()), ['action' => 'approve'])->assertRedirect();
        $this->assertTrue(OnlineStore::where('slug', 'haa')->exists());
    }

    /** BUG-4318: تعديلان معلّقان متتاليان للتصميم: اعتماد الأحدث يشمل الأقدم، ولا تكتب لقطة قديمة فوق ما اعتُمد بعدها */
    public function test_approving_chained_pending_design_changes_keeps_both(): void
    {
        Storage::fake('local');
        $store = OnlineStore::where('public_id', $this->tool($this->connect(['store.manage']), 'create_store', ['name' => 'Haa'])['data']['store_id'])->first();
        $token = $this->connect(['store.read', 'store.design', 'store.media'], true);
        $approve = fn (array $r) => $this->actingAs($this->owner)->post(route('ai-assistants.changes', McpChange::where('public_id', $r['data']['change_id'])->first()), ['action' => 'approve']);

        $hero = $this->tool($token, 'upload_store_media', ['kind' => 'hero', 'store' => $store->public_id, 'content_base64' => $this->png()]);
        $design = $this->tool($token, 'update_store_design', ['store' => $store->public_id, 'design' => ['intro' => ['title' => 'أهلًا بكم', 'text' => 'كل جديد'], 'header' => ['bg' => '#112233']]]);
        $this->assertSame(['pending', 'pending'], [$hero['data']['status'], $design['data']['status']], json_encode([$hero, $design], JSON_UNESCAPED_UNICODE));

        // الأحدث أولًا (أول القائمة) ثم الأقدم
        $approve($design)->assertSessionHasNoErrors();
        $approve($hero);
        $d = $store->fresh()->design;
        $this->assertSame(['أهلًا بكم', '#112233'], [$d['intro']['title'] ?? null, $d['header']['bg'] ?? null]);
        $this->assertNotEmpty($d['intro']['image'] ?? null);
        $this->assertSame(['applied', 'applied'], McpChange::whereIn('public_id', [$hero['data']['change_id'], $design['data']['change_id']])->pluck('status')->all());

        // الترتيب الطبيعي (الأقدم ثم الأحدث) يطبّق الاثنين كذلك
        $first = $this->tool($token, 'update_store_design', ['store' => $store->public_id, 'design' => ['intro' => ['text' => 'نص أول']]]);
        $second = $this->tool($token, 'update_store_design', ['store' => $store->public_id, 'design' => ['header' => ['bg' => '#778899']]]);
        $approve($first)->assertSessionHasNoErrors();
        $approve($second)->assertSessionHasNoErrors();
        $this->assertSame(['نص أول', '#778899'], [$store->fresh()->design['intro']['text'], $store->fresh()->design['header']['bg']]);

        // لقطة معلّقة قديمة بعد أن تغيّر التصميم بطريق آخر: تُرفض ولا تمحو التغيير
        $stale = $this->tool($token, 'update_store_design', ['store' => $store->public_id, 'design' => ['intro' => ['title' => 'قديم']]]);
        $store->forceFill(['design' => array_replace_recursive($store->fresh()->design, ['header' => ['bg' => '#445566']])])->save();
        $approve($stale);
        $this->assertSame('pending', McpChange::where('public_id', $stale['data']['change_id'])->value('status'));
        $this->assertSame(['أهلًا بكم', '#445566'], [$store->fresh()->design['intro']['title'], $store->fresh()->design['header']['bg']]);
    }

    public function test_upload_logo_banner_and_product_images(): void
    {
        Storage::fake('local');
        $token = $this->connect(['store.read', 'store.manage', 'store.media', 'products.read']);
        $store = OnlineStore::where('public_id', $this->tool($token, 'create_store', ['name' => 'Haa'])['data']['store_id'])->first();

        $logo = $this->tool($token, 'upload_store_media', ['kind' => 'logo', 'content_base64' => $this->png(), 'filename' => 'logo.png']);
        $this->assertFalse($logo['error'], json_encode($logo['data'], JSON_UNESCAPED_UNICODE));
        $path = $this->owner->establishment->fresh()->settings['invoice']['logo'];
        Storage::disk('local')->assertExists($path);

        $banner = $this->tool($token, 'upload_store_media', ['kind' => 'banner', 'store' => $store->public_id, 'content_base64' => $this->png(), 'title' => 'عروض الافتتاح']);
        $this->assertFalse($banner['error'], json_encode($banner['data'], JSON_UNESCAPED_UNICODE));
        $b = StoreBanner::findOrFail($banner['data']['banner_id']);
        $this->assertSame('عروض الافتتاح', $b->title);
        Storage::disk('local')->assertExists($b->image);

        $p = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->first();
        $img = $this->tool($token, 'upload_store_media', ['kind' => 'product_image', 'product' => $p->public_id, 'content_base64' => $this->png()]);
        $this->assertFalse($img['error'], json_encode($img['data'], JSON_UNESCAPED_UNICODE));
        $this->assertStringEndsWith('.webp', $p->fresh()->image_path);
        $this->assertFalse($this->tool($token, 'upload_store_media', ['kind' => 'product_gallery', 'product' => $p->public_id, 'content_base64' => $this->png()])['error']);
        $this->assertCount(1, $p->fresh()->gallery);

        // ليس صورة، ونوع غير مسموح، ولا ملف
        $this->assertTrue($this->tool($token, 'upload_store_media', ['kind' => 'logo', 'content_base64' => base64_encode('not an image'), 'filename' => 'x.png'])['error']);
        $this->assertTrue($this->tool($token, 'upload_store_media', ['kind' => 'logo', 'content_base64' => base64_encode('MZ'), 'filename' => 'x.exe'])['error']);
        $this->assertSame('needs_upload', $this->tool($token, 'upload_store_media', ['kind' => 'logo'])['data']['status']); // بلا ملف: رابط رفع بديل
    }

    public function test_url_uploads_reject_internal_addresses_and_redirects(): void
    {
        Http::fake(['*' => Http::response(base64_decode($this->png()), 200)]);
        $token = $this->connect(['store.media']);
        foreach (['https://127.0.0.1/a.png', 'https://localhost/a.png', 'https://user:pw@example.com/a.png'] as $url) {
            $this->assertTrue($this->tool($token, 'upload_store_media', ['kind' => 'logo', 'url' => $url])['error'], $url);
        }
        // غير https لا يُحمَّل أبدًا: يعود رابط رفع بديل
        foreach (['http://example.com/a.png', 'file:///etc/passwd'] as $url) {
            $this->assertSame('needs_upload', $this->tool($token, 'upload_store_media', ['kind' => 'logo', 'url' => $url])['data']['status'], $url);
        }
        Http::assertNothingSent();
    }

    public function test_digital_product_configure_file_and_codes(): void
    {
        Storage::fake('local');
        $token = $this->connect(['products.write', 'products.read', 'digital.write']);
        $pid = $this->tool($token, 'save_product', ['name' => 'دليل التسويق', 'price' => 49, 'type' => 'service'])['data']['product_id'];

        $this->assertTrue($this->tool($token, 'upload_digital_product', ['product' => $pid, 'content_base64' => base64_encode('%PDF-1.4 x'), 'filename' => 'guide.pdf'])['error']); // ليس رقميًا بعد
        $c = $this->tool($token, 'configure_digital_delivery', ['product' => $pid, 'kind' => 'file', 'max_downloads' => 3, 'link_days' => 10, 'instructions' => 'افتح الملف ببرنامج PDF', 'send' => 'both']);
        $this->assertFalse($c['error'], json_encode($c['data'], JSON_UNESCAPED_UNICODE));
        $this->assertArrayHasKey('warning', $c['data']); // البريد غير مربوط (TAS-3561)
        $p = Product::where('public_id', $pid)->first();
        $this->assertSame('digital', $p->type);
        $this->assertSame('file', $p->digital_kind);
        $this->assertSame(3, $p->digital['max_downloads']);
        $this->assertSame('both', $p->digital['send']);
        $this->assertTrue($this->tool($token, 'configure_digital_delivery', ['product' => $pid, 'kind' => 'file', 'send' => 'fax'])['error']);

        $f = $this->tool($token, 'upload_digital_product', ['product' => $pid, 'content_base64' => base64_encode('%PDF-1.4 hello'), 'filename' => 'guide.pdf']);
        $this->assertFalse($f['error'], json_encode($f['data'], JSON_UNESCAPED_UNICODE));
        $p->refresh();
        $this->assertSame('guide.pdf', $p->digital['file_name']);
        $this->assertSame(3, $p->digital['max_downloads']); // الإعدادات باقية
        Storage::disk('local')->assertExists($p->digital['file']);

        // الرموز: تُستورد مباشرة، ولا تُحفظ في سجل التعديلات
        $codesId = $this->tool($token, 'save_product', ['name' => 'بطاقة شحن 50', 'price' => 50])['data']['product_id'];
        $this->tool($token, 'configure_digital_delivery', ['product' => $codesId, 'kind' => 'codes']);
        $r = $this->tool($token, 'upload_digital_product', ['product' => $codesId, 'codes' => "AAAA-1111\nBBBB-2222\nAAAA-1111"]);
        $this->assertFalse($r['error'], json_encode($r['data'], JSON_UNESCAPED_UNICODE));
        $this->assertSame(2, $r['data']['added']);
        $log = McpChange::where('tool', 'upload_digital_product')->where('target_type', 'digital_codes')->latest('id')->first();
        $this->assertNull($log->after);
        $this->assertStringNotContainsString('AAAA', json_encode($log->toArray()));
        $this->assertTrue($this->tool($token, 'undo_change', ['change' => $log->public_id])['error']);
    }

    public function test_rejecting_a_stale_copy_keeps_a_change_approved_meanwhile(): void
    {
        $token = $this->connect(['store.manage'], true);
        $r = $this->tool($token, 'create_store', ['name' => 'متجر واو', 'slug' => 'waw']);
        $stale = McpChange::where('public_id', $r['data']['change_id'])->first();
        // اعتُمد التعديل وطُبّق من جهاز آخر قبل أن يضغط المالك «رفض» بنسخة قديمة (BUG-4339)
        $this->actingAs($this->owner)->post(route('ai-assistants.changes', $stale), ['action' => 'approve'])->assertRedirect();
        try {
            \App\Mcp\Changes::reject($stale, $this->owner);
            $this->fail('رُفض تعديل مطبَّق');
        } catch (\RuntimeException $e) {
            $this->assertSame('applied', McpChange::find($stale->id)->status);
        }
        $this->assertTrue(OnlineStore::where('slug', 'waw')->exists());
    }
}
