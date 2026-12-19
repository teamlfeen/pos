<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\McpUpload;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use App\Mcp\Tools;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2913: رابط رفع مؤقت لملفات مستخدم المساعد الذكي، ثم استعمالها في أدوات الرفع بـ upload */
class McpUploadLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private const REDIRECT = 'https://chatgpt.com/connector_platform_oauth_redirect';

    private const ALL = ['store.read', 'products.read', 'store.manage', 'store.media', 'digital.write'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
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

    private function png(string $name, int $r = 200): UploadedFile
    {
        $im = imagecreatetruecolor(40, 20);
        imagefill($im, 0, 0, imagecolorallocate($im, $r, 30, 30));
        ob_start();
        imagepng($im);

        return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
    }

    private function tokenOf(array $link): string
    {
        return basename(parse_url($link['url'], PHP_URL_PATH));
    }

    public function test_user_uploads_logo_and_banner_through_the_link_and_the_assistant_uses_them(): void
    {
        $token = $this->connect(self::ALL);
        $tools = collect($this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'))->pluck('name');
        $this->assertTrue($tools->contains('create_upload_link') && $tools->contains('get_upload_status'));

        $link = $this->ok($token, 'create_upload_link', ['purpose' => 'banner', 'note' => 'البنر الرئيسي بعرض 1600', 'max_files' => 3]);
        $this->assertStringContainsString('/u/', $link['url']);
        $this->assertSame('waiting', $this->ok($token, 'get_upload_status', ['upload' => $link['upload']])['status']);

        // صفحة الرفع بلا دخول، بالعربية والإنجليزية
        $this->get($link['url'])->assertOk()->assertSee('رفع الملفات للمساعد الذكي')->assertSee('البنر الرئيسي بعرض 1600')->assertSee($this->owner->establishment->name);
        $this->get($link['url'].'?lang=en')->assertOk()->assertSee('Upload files for the AI assistant');

        $this->post($link['url'], ['files' => [$this->png('main banner.png'), $this->png('side.png', 90)]])->assertRedirect()->assertSessionHas('status');
        $status = $this->ok($token, 'get_upload_status', ['upload' => $link['upload']]);
        $this->assertSame('received', $status['status']);
        $this->assertSame(['main banner.png', 'side.png'], array_column($status['files'], 'name'));
        $this->assertSame(2, $status['files'][1]['upload_file']);

        // المساعد يستعمل الملفات: بنر في متجر جديد، ثم الملف الثاني بالاسم صورة لمنتج
        $this->ok($token, 'create_store', ['name' => 'متجر الرفع', 'slug' => 'upload-test']);
        $r = $this->ok($token, 'upload_store_media', ['kind' => 'banner', 'upload' => $link['upload'], 'title' => 'افتتاح']);
        $this->assertArrayHasKey('change_id', $r);
        $product = Product::where('establishment_id', $this->owner->establishment_id)->whereNull('parent_id')->where('type', 'stock')->orderBy('id')->firstOrFail();
        $r = $this->ok($token, 'upload_product_images', ['product' => $product->public_id, 'images' => [['upload' => $link['upload'], 'upload_file' => 'side.png']], 'set_main' => true]);
        $this->assertNotNull($product->fresh()->image_path);

        // ملف غير موجود في الرفع
        $this->assertTrue($this->tool($token, 'upload_store_media', ['kind' => 'logo', 'upload' => $link['upload'], 'upload_file' => '9'])['error']);
    }

    public function test_link_limits_type_size_count_and_expiry(): void
    {
        $token = $this->connect(self::ALL);
        $link = $this->ok($token, 'create_upload_link', ['purpose' => 'logo']);
        $this->assertSame(1, $link['max_files']); // الشعار ملف واحد افتراضيًا

        // نوع غير مسموح للصور
        $this->post($link['url'], ['files' => [UploadedFile::fake()->create('logo.pdf', 10)]])->assertSessionHasErrors('files.0');
        // أكثر من المتبقي
        $this->post($link['url'], ['files' => [$this->png('a.png'), $this->png('b.png')]])->assertSessionHasErrors('files');
        $this->post($link['url'], ['files' => [$this->png('logo.png')]])->assertRedirect();
        // اكتمل العدد: الصفحة تقول ذلك والرفع مرفوض
        $this->get($link['url'])->assertOk()->assertSee('اكتمل عدد الملفات');
        $this->post($link['url'], ['files' => [$this->png('again.png')]])->assertStatus(410);

        // الملفات الرقمية تقبل Word وPDF وحجمًا أكبر
        $digital = $this->ok($token, 'create_upload_link', ['purpose' => 'digital_files']);
        $this->post($digital['url'], ['files' => [UploadedFile::fake()->createWithContent('guide.docx', str_repeat('w', 9 * 1024 * 1024)), UploadedFile::fake()->createWithContent('book.pdf', '%PDF-1.4 book')]])->assertRedirect()->assertSessionHasNoErrors();
        $product = Product::where('establishment_id', $this->owner->establishment_id)->whereNull('parent_id')->where('type', 'stock')->orderBy('id')->firstOrFail();
        $this->ok($token, 'configure_digital_delivery', ['product' => $product->public_id, 'kind' => 'file']);
        $this->assertSame('guide.docx', $this->ok($token, 'upload_digital_product', ['product' => $product->public_id, 'upload' => $digital['upload']])['file_name']);

        // انتهى وقت الرفع: الصفحة تطلب رابطًا جديدًا، والملفات ما زالت صالحة خلال اليوم
        $this->travel(61)->minutes();
        $token = $this->connect(self::ALL); // رمز الدخول للأدوات صالح ساعة
        $this->get($digital['url'])->assertOk()->assertSee('انتهت صلاحية هذا الرابط');
        $this->post($digital['url'], ['files' => [UploadedFile::fake()->create('late.pdf', 5)]])->assertStatus(410);
        $this->assertSame('received', $this->ok($token, 'get_upload_status', ['upload' => $digital['upload']])['status']);
        $this->ok($token, 'upload_digital_product', ['product' => $product->public_id, 'upload' => $digital['upload'], 'upload_file' => 2]);

        // بعد يوم: الملفات منتهية وتُحذف
        $this->travel(1)->days();
        $token = $this->connect(self::ALL);
        $this->assertTrue($this->tool($token, 'upload_digital_product', ['product' => $product->public_id, 'upload' => $digital['upload']])['error']);
        $dir = McpUpload::where('ref', $digital['upload'])->first()->dir();
        $this->assertNotEmpty(Storage::disk('local')->allFiles($dir));
        $this->artisan('mcp:prune-uploads')->assertSuccessful();
        $this->assertSame(0, McpUpload::count());
        $this->assertEmpty(Storage::disk('local')->allFiles($dir));
        $this->get($link['url'])->assertNotFound();
    }

    protected function tearDown(): void
    {
        Tools::$resolve = null;
        parent::tearDown();
    }

    private function pngBytes(int $r = 200): string
    {
        $im = imagecreatetruecolor(40, 20);
        imagefill($im, 0, 0, imagecolorallocate($im, $r, 30, 30));
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    public function test_chatgpt_passes_chat_attachments_straight_to_the_upload_tools(): void
    {
        // ChatGPT يملأ حقل file من الملف المرفق في المحادثة (openai/fileParams) برابط مؤقت قد يحوّل إلى التخزين
        Tools::$resolve = fn (string $host) => ['files.oaiusercontent.com' => ['104.18.32.1'], 'cdn.oaiusercontent.com' => ['104.18.32.2'], 'evil.test' => ['10.0.0.7']][$host] ?? [];
        Http::fake([
            'https://files.oaiusercontent.com/file-logo*' => Http::response('', 302, ['Location' => 'https://cdn.oaiusercontent.com/blob/logo']),
            'https://cdn.oaiusercontent.com/blob/logo' => Http::response($this->pngBytes(), 200, ['Content-Disposition' => 'attachment; filename="haa-logo.png"']),
            'https://files.oaiusercontent.com/file-p*' => Http::response($this->pngBytes(120), 200),
            'https://files.oaiusercontent.com/file-evil' => Http::response('', 302, ['Location' => 'https://evil.test/x']),
        ]);
        $token = $this->connect(self::ALL);
        $tools = collect($this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'))->keyBy('name');
        $this->assertSame(['file'], $tools['upload_store_media']['_meta']['openai/fileParams']);
        $this->assertSame(['files'], $tools['upload_product_images']['_meta']['openai/fileParams']);
        $this->assertSame(['file'], $tools['upload_digital_product']['_meta']['openai/fileParams']);
        $this->assertArrayNotHasKey('_meta', $tools['list_media']);
        // شكل كائن الملف حرفيًا كما يشترطه ChatGPT، وإلا يتجاهل fileParams ويرسل اسم الملف وحده (#60)
        $spec = ['type' => 'object', 'properties' => ['download_url' => ['type' => 'string'], 'file_id' => ['type' => 'string'], 'mime_type' => ['type' => 'string'], 'file_name' => ['type' => 'string']], 'required' => ['download_url', 'file_id'], 'additionalProperties' => false];
        foreach ([$tools['upload_store_media']['inputSchema']['properties']['file'], $tools['upload_digital_product']['inputSchema']['properties']['file'], $tools['upload_product_images']['inputSchema']['properties']['files']['items']] as $schema) {
            $this->assertSame($spec, array_intersect_key($schema, $spec));
            $this->assertEqualsCanonicalizing(array_keys($spec['properties']), array_keys($schema['properties']));
        }

        $this->ok($token, 'upload_store_media', ['kind' => 'logo', 'file' => ['download_url' => 'https://files.oaiusercontent.com/file-logo?sig=1', 'file_id' => 'file-logo', 'mime_type' => 'image/png', 'file_name' => 'haa-logo.png']]);
        $this->assertNotNull($this->owner->establishment->fresh()->logoUrl());

        $product = Product::where('establishment_id', $this->owner->establishment_id)->whereNull('parent_id')->where('type', 'stock')->orderBy('id')->firstOrFail();
        $r = $this->ok($token, 'upload_product_images', ['product' => $product->public_id, 'set_main' => true, 'files' => [
            ['download_url' => 'https://files.oaiusercontent.com/file-p1', 'file_id' => 'file-p1'], ['download_url' => 'https://files.oaiusercontent.com/file-p2', 'file_id' => 'file-p2']]]);
        $this->assertSame(2, $r['uploaded']);
        $this->assertSame(['main', 'gallery'], array_column($r['results'], 'as'));

        // تحويل إلى عنوان داخلي مرفوض
        $this->assertTrue($this->tool($token, 'upload_store_media', ['kind' => 'logo', 'file' => ['download_url' => 'https://files.oaiusercontent.com/file-evil']])['error']);
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'evil.test'));
    }

    public function test_scopes_and_establishment_isolation(): void
    {
        // بلا store.media: لا روابط للصور، وdigital.write يكفي للملفات الرقمية فقط
        $token = $this->connect(['store.read', 'digital.write']);
        $this->assertTrue($this->tool($token, 'create_upload_link', ['purpose' => 'logo'])['error']);
        $this->ok($token, 'create_upload_link', ['purpose' => 'digital_files']);
        $readOnly = $this->connect(['store.read']);
        $this->assertTrue($this->tool($readOnly, 'create_upload_link', ['purpose' => 'digital_files'])['error']);

        // رفع منشأة أخرى لا يُرى ولا يُستعمل
        $full = $this->connect(self::ALL);
        $link = $this->ok($full, 'create_upload_link', ['purpose' => 'product_images']);
        $other = Establishment::where('id', '!=', $this->owner->establishment_id)->first() ?? Establishment::create(['name' => 'منشأة أخرى']);
        McpUpload::where('ref', $link['upload'])->update(['establishment_id' => $other->id]);
        $this->assertTrue($this->tool($full, 'get_upload_status', ['upload' => $link['upload']])['error']);

        // رمز خاطئ في الرابط
        $this->get('/u/'.str_repeat('a', 48))->assertNotFound();
    }

    public function test_a_file_that_does_not_reach_the_server_returns_a_link_that_applies_the_upload_automatically(): void
    {
        $token = $this->connect(self::ALL);
        $est = Establishment::find($this->owner->establishment_id);
        // ChatGPT بقائمة أدوات قديمة يرسل مسار ملف من بيئته
        foreach ([['url' => 'sandbox:/mnt/data/logo.png'], ['file' => ['download_url' => '/mnt/data/logo.png']], ['content_base64' => 'iVBOR*!'], []] as $args) {
            $r = $this->ok($token, 'upload_store_media', ['kind' => 'logo'] + $args);
            $this->assertSame('needs_upload', $r['status'], json_encode($args));
            $this->assertTrue($r['auto_apply']);
            $this->assertStringContainsString('/u/', $r['upload_url']);
        }
        $up = McpUpload::where('ref', $r['upload'])->firstOrFail();
        $this->assertSame(['logo', 1, 'upload_store_media'], [$up->purpose, $up->max_files, $up->apply['tool']]);
        $this->get($r['upload_url'])->assertOk()->assertSee('يُطبَّق في المتجر تلقائيًا')->assertSee('rel="icon"', false); // أيقونة التبويب: شعار المنشأة أو حرفها (TAS-2922)

        $this->post($r['upload_url'], ['files' => [$this->png('logo.png')]])->assertRedirect()->assertSessionHas('status', 'تم رفع الملف ووضعه في المتجر. ارجع إلى المحادثة وأخبر المساعد.');
        $logo = $est->fresh()->settings['invoice']['logo'] ?? null;
        $this->assertNotNull($logo);
        Storage::disk('local')->assertExists($logo);
        $status = $this->ok($token, 'get_upload_status', ['upload' => $r['upload']]);
        $this->assertSame('upload_store_media', $status['auto_apply']);
        $this->assertTrue($status['applied'][0]['ok']);

        // صور منتج: الرابط يقبل 10، والصورة الأولى رئيسية والباقي إضافية
        $p = Product::where('establishment_id', $est->id)->whereNull('image_path')->firstOrFail();
        $r = $this->ok($token, 'upload_product_images', ['product' => $p->public_id, 'files' => [['download_url' => 'sandbox:/mnt/data/a.png'], ['download_url' => 'sandbox:/mnt/data/b.png']]]);
        $this->assertSame('needs_upload', $r['status']);
        $this->assertSame(10, McpUpload::where('ref', $r['upload'])->value('max_files'));
        $this->post($r['upload_url'], ['files' => [$this->png('a.png'), $this->png('b.png', 90)]])->assertRedirect()->assertSessionHas('status');
        $p->refresh();
        $this->assertNotNull($p->image_path);
        $this->assertCount(1, $p->gallery);
    }
}
