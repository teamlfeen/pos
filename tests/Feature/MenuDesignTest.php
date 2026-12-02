<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Support\MenuDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** تصميم المنيو (TAS-2963): القوالب، والحفظ للمنشأة وللفرع، والغلاف ووسائطه، والمعاينة، وأثره في المنيو العام والطاولة، وأدوات المساعد */
class MenuDesignTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $riyadh;

    private Branch $jeddah;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم التصميم', 'owner_name' => 'سالم', 'email' => 'design@food.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'design@food.test')->first();
        $est = $this->owner->establishment_id;
        $this->riyadh = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est))->first()->branch;
        $this->riyadh->forceFill(['name' => 'فرع الرياض'])->save();
        $this->jeddah = tap($this->riyadh->replicate(['public_id', 'menu_token']), fn ($b) => $b->forceFill(['name' => 'فرع جدة', 'code' => 'JED'])->save());
        $this->actingAs($this->owner);
        $this->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1, 'description' => 'لحم وجبن وخس'])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $est, 'sku' => 'B1'])->first();
        $this->burger->forceFill(['menu_tags' => ['new', 'spicy', 'vegetarian'], 'calories' => 650])->save();
        $grills = \App\Models\Category::create(['establishment_id' => $est, 'name' => 'مشويات']);
        $this->post(route('products.store'), ['name' => 'كباب', 'sku' => 'K1', 'type' => 'service', 'unit' => 'حبة', 'price' => 40, 'is_active' => 1, 'category_id' => $grills->id])->assertSessionHasNoErrors();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function form(array $over = []): array
    {
        $d = MenuDesign::preset($over['template'] ?? 'classic');

        return array_replace_recursive([
            'template' => $d['template'], 'mode' => $d['mode'], 'font' => $d['font'], 'font_head' => $d['font_head'], 'radius' => $d['radius'], 'shadow' => $d['shadow'],
            'cats' => $d['cats'], 'items' => $d['items'],
            'light' => collect($d['light'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'dark' => collect($d['dark'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'cover' => ['on' => (int) $d['cover']['on'], 'logo' => 1, 'height' => $d['cover']['height'], 'overlay' => $d['cover']['overlay']],
            'show' => array_map('intval', $d['show']), 'badges' => array_map('intval', $d['badges']),
        ], $over);
    }

    private function menu(Branch $b)
    {
        return $this->get(route('branch.menu', $b->fresh()->menu_token ?: tap($b)->renewMenuToken()->menu_token));
    }

    public function test_page_shows_templates_and_saving_the_general_design_changes_every_following_branch(): void
    {
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()
            ->assertSee('data-design-form', false)->assertSee('داكن فاخر')->assertSee('قائمة نصية')->assertSee('data-design-frame', false);

        $this->put(route('menu-settings.design.save'), $this->form(['template' => 'modern', 'cover' => ['title' => 'بيت البرجر', 'tagline' => 'نكهات البيت', 'title_en' => 'Burger House']]))
            ->assertSessionHasNoErrors()->assertRedirect(route('menu-settings.design', ['branch' => 'default']));
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame(['modern', 'card', 'grid', '#0f766e', 'بيت البرجر'], [$d['template'], $d['items'], $d['cats'], $d['light']['accent'], $d['cover']['title']]);

        auth()->logout();
        foreach ([$this->riyadh, $this->jeddah] as $b) {
            $this->menu($b)->assertOk()->assertSee('data-menu-design="modern"', false)->assertSee('data-items="card"', false)->assertSee('data-cat-grid', false)
                ->assertSee('data-menu-cover', false)->assertSee('بيت البرجر')->assertSee('نكهات البيت')->assertSee('--color-brand-600:#0f766e', false);
        }
        // رمز الطاولة يأخذ تصميم فرعه
        $table = DiningTable::where('branch_id', $this->riyadh->id)->firstOrFail();
        $this->get(route('table.menu', $table->qr_token))->assertOk()->assertSee('data-menu-design="modern"', false)->assertSee('بيت البرجر');
    }

    public function test_branch_design_is_independent_and_can_follow_again(): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['branch' => $this->jeddah->id, 'mode_follow' => 'custom', 'template' => 'text']))->assertSessionHasNoErrors();
        $this->assertTrue(MenuDesign::custom($this->jeddah->fresh()));
        $this->assertSame('text', MenuDesign::for($this->jeddah->fresh())['items']);
        $this->get(route('menu-settings.design', ['branch' => $this->jeddah->id]))->assertOk()->assertSee('تصميم خاص بالفرع');

        auth()->logout();
        $this->menu($this->jeddah)->assertSee('data-items="text"', false)->assertSee('md-leader', false)->assertDontSee('class="md-bg"', false);
        $this->menu($this->riyadh)->assertSee('data-items="row"', false)->assertSee('data-menu-design="classic"', false);

        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), ['branch' => $this->jeddah->id, 'mode_follow' => 'default'])->assertSessionHasNoErrors();
        $this->assertNull($this->jeddah->fresh()->menu_design);

        // فرع منشأة أخرى غير متاح، ومستخدم بلا صلاحية الإعدادات ممنوع
        $other = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($other)->put(route('menu-settings.design.save'), $this->form(['branch' => $this->jeddah->id]))->assertNotFound();
    }

    public function test_badges_and_item_details_follow_the_design(): void
    {
        auth()->logout();
        $this->menu($this->riyadh)->assertSee('جديد')->assertSee('🌶 حار')->assertSee('نباتي')->assertSee('650 سعرة')->assertSee('لحم وجبن وخس');

        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form([
            'badges' => ['spicy' => 0, 'other' => 0], 'show' => ['cal' => 0, 'desc' => 0], 'mode' => 'dark', 'radius' => 'none', 'shadow' => 'strong',
        ]))->assertSessionHasNoErrors();
        auth()->logout();
        $html = $this->menu($this->riyadh)->assertOk()->assertSee('جديد')->assertDontSee('🌶 حار')->assertDontSee('>نباتي<', false)->assertDontSee('650 سعرة')->assertDontSee('text-slate-500">لحم وجبن وخس', false)->getContent();
        $this->assertStringContainsString("document.documentElement.classList.add('dark');", $html);
        $this->assertStringContainsString('--md-r:0px', $html);
        $this->assertStringContainsString('.md-chip{border-radius:0}', $html);
    }

    public function test_cover_image_and_video_upload_serve_and_remove(): void
    {
        Storage::fake('local');
        $mp4 = UploadedFile::fake()->create('clip.mp4', 300, 'video/mp4');
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form([
            'cover' => ['on' => 1], 'cover_image' => UploadedFile::fake()->image('cover.jpg', 1600, 700), 'cover_video' => $mp4,
        ]))->assertSessionHasNoErrors();
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        Storage::disk('local')->assertExists([$d['cover']['image'], $d['cover']['video']]);
        $this->assertMatchesRegularExpression('#^menu-media/\d+-[a-z0-9]{16}\.webp$#', $d['cover']['image']);

        auth()->logout();
        $this->menu($this->riyadh)->assertSee('data-cover-video', false)->assertSee(route('menu.media', basename($d['cover']['image'])), false);
        $this->get(route('menu.media', basename($d['cover']['image'])))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get(route('menu.media', basename($d['cover']['video'])))->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->get('/media/menu/1-aaaaaaaaaaaaaaaa.webp')->assertNotFound();

        // ملف غير صالح يُرفض، والحذف يزيل الملف
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['cover_video' => UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')]))->assertSessionHasErrors('cover_video');
        $this->put(route('menu-settings.design.save'), $this->form(['cover' => ['on' => 1], 'cover_video_remove' => 1]))->assertSessionHasNoErrors();
        $this->assertNull(MenuDesign::defaults($this->owner->establishment->fresh())['cover']['video']);
        Storage::disk('local')->assertMissing($d['cover']['video']);
        Storage::disk('local')->assertExists($d['cover']['image']);
    }

    public function test_preview_renders_without_saving_and_validates(): void
    {
        $this->actingAs($this->owner)->post(route('menu-settings.design.preview'), $this->form(['template' => 'photo', 'lang' => 'en']) + ['branch' => 'default'])
            ->assertOk()->assertSee('data-menu-design="photo"', false)->assertSee('data-items="large"', false)->assertSee('lang="en"', false)->assertDontSee('id="mCart"', false);
        $this->assertSame('classic', MenuDesign::defaults($this->owner->establishment->fresh())['template']);
        $this->post(route('menu-settings.design.preview'), $this->form(['template' => 'nope', 'light' => ['bg' => 'red', 'bg_on' => 1]]))->assertSessionHasErrors(['template', 'light.bg']);
        $this->get(route('menu-settings.design', ['lang' => 'en']))->assertOk();
    }

    public function test_assistant_reads_and_updates_the_design_with_undo(): void
    {
        $token = $this->connect(['products.read', 'products.order']);
        $get = $this->ok($token, 'get_menu_design');
        $this->assertSame(['default', 'classic'], [$get['branch'], $get['design']['template']]);
        $this->assertContains('luxe', $get['options']['template']);

        $dry = $this->ok($token, 'update_menu_design', ['template' => 'luxe', 'dry_run' => true]);
        $this->assertSame('dark', $dry['design']['mode']);
        $this->assertNull($this->owner->establishment->fresh()->settings['menu_design'] ?? null);

        $this->ok($token, 'update_menu_design', ['branch' => $this->jeddah->public_id, 'template' => 'luxe', 'design' => ['cover' => ['title' => 'المجلس'], 'light' => ['accent' => '#112233']]]);
        $d = MenuDesign::for($this->jeddah->fresh());
        $this->assertSame(['luxe', 'naskh', 'المجلس', '#112233'], [$d['template'], $d['font_head'], $d['cover']['title'], $d['light']['accent']]);
        $this->assertFalse(MenuDesign::custom($this->riyadh->fresh()));

        $this->assertTrue($this->tool($token, 'update_menu_design', ['design' => ['dark' => ['bg' => 'black']]])['error']);
        $this->ok($token, 'update_menu_design', ['branch' => $this->jeddah->public_id, 'follow_default' => true]);
        $this->assertNull($this->jeddah->fresh()->menu_design);
    }

    private function connect(array $scopes): string
    {
        $redirect = 'https://chatgpt.com/connector_platform_oauth_redirect';
        $client = $this->postJson('/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => [$redirect]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => $redirect, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's', 'scope' => implode(' ', $scopes)];
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);

        return $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => $redirect, 'code_verifier' => $verifier])->assertOk()->json('access_token');
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

        return ['error' => $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true), 'raw' => $res->json('result.content.0.text')];
    }

    private function ok(string $token, string $name, array $args = []): array
    {
        $r = $this->tool($token, $name, $args);
        $this->assertFalse((bool) $r['error'], $r['raw'] ?? '');

        return $r['data'];
    }
}
