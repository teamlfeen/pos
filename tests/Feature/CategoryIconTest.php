<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Services\TableRequests;
use App\Support\CategoryIcons;
use App\Support\MenuArt;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** TAS-2914: أيقونة للتصنيف من مكتبة الأيقونات بدل الصورة، وتظهر في نقطة البيع والمتجر والمنيو والشجرة، ويقرأها ويكتبها الـ API والمساعد */
class CategoryIconTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment_id;
    }

    public function test_library_covers_every_icon_once_in_a_group_with_valid_svg(): void
    {
        $grouped = collect(CategoryIcons::GROUPS)->flatMap(fn ($g) => $g[1]);
        $this->assertSame($grouped->count(), $grouped->unique()->count(), 'أيقونة في أكثر من مجموعة');
        $this->assertEqualsCanonicalizing(CategoryIcons::keys(), $grouped->all());
        $this->assertEmpty(array_intersect_key(CategoryIcons::EXTRA, MenuArt::ICONS));
        foreach (CategoryIcons::all() as $key => [$name, $path]) {
            $this->assertLessThanOrEqual(24, strlen($key));
            $this->assertMatchesRegularExpression('/^[MmLlHhVvCcSsQqTtAaZz0-9.,\s-]+$/', $path, $key);
        }
        $this->assertStringContainsString('<svg', (string) CategoryIcons::svg('car'));
        $this->assertSame('', (string) CategoryIcons::svg('nope'));
    }

    public function test_the_big_library_is_searched_by_arabic_or_english_name_and_saved_for_a_category(): void
    {
        // طلب حسن #47: «أريد موتوسيكل»، وعنب، وورق عنب، ومكرونة، وأي شيء
        $own = CategoryIcons::all();
        $first = fn (string $q) => \App\Support\IconLibrary::search($q, $own, 3)[0]['key'] ?? null;
        $this->assertSame('t-motorbike', $first('موتوسيكل'));
        $this->assertSame('t-motorbike', $first('موتو سيكل'));
        $this->assertSame('t-motorbike', $first('الدراجة النارية'));
        $this->assertSame('t-motorbike', $first('motorbike'));
        $this->assertSame('l-grape', $first('عنب'));
        $this->assertSame('l-leafy-green', $first('ورق عنب'));
        $this->assertSame('t-bowl-chopsticks', $first('المكرونه'));
        $this->assertSame('car', $first('سيارات وعدد') ?? 'car', 'الأيقونات المرسومة تبقى في البحث');
        $this->assertSame([], \App\Support\IconLibrary::search('x'));
        $this->assertGreaterThan(5000, count(\App\Support\IconLibrary::paths()));

        $this->actingAs($this->owner);
        $this->getJson(route('icons.search', ['q' => 'موتوسيكل', 'for' => 'category']))->assertOk()
            ->assertJsonPath('icons.0.key', 't-motorbike')->assertJsonPath('icons.0.name', 'دراجة نارية')->assertJsonPath('icons.0.svg', fn ($svg) => str_contains($svg, '<svg'));
        $this->getJson(route('icons.search', ['q' => 'تطبيق شاورما للتوصيل', 'best' => 1]))->assertOk()->assertJsonPath('icons.0.key', 'l-sandwich');
        $this->getJson(route('icons.search', ['q' => 'l-grape']))->assertJsonPath('icons.0.key', 'l-grape');

        $this->post(route('categories.store'), ['name' => 'دبابات', 'visual' => 'icon', 'icon' => 't-motorbike'])->assertSessionHasNoErrors();
        $cat = Category::where(['establishment_id' => $this->est, 'name' => 'دبابات'])->firstOrFail();
        $this->assertSame('t-motorbike', $cat->icon);
        $this->assertStringContainsString('M2 16a3 3 0 1 0 6 0', (string) $cat->iconSvg());
        $this->post(route('categories.store'), ['name' => 'مجهول', 'visual' => 'icon', 'icon' => 't-nope'])->assertSessionHasErrors('icon');
        $this->getJson('/api/v1/categories')->assertOk();
    }

    public function test_dialog_saves_icon_or_image_one_at_a_time(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('products'))->assertOk()->assertSee('data-icon-lib', false)->assertSee('name="visual"', false)->assertSee(__('مجمدات'));

        $this->post(route('categories.store'), ['name' => 'سيارات', 'visual' => 'icon', 'icon' => 'car'])->assertSessionHasNoErrors();
        $cat = Category::where(['establishment_id' => $this->est, 'name' => 'سيارات'])->firstOrFail();
        $this->assertSame('car', $cat->icon);
        $this->get(route('products'))->assertSee('M3 16v-3l2.2-5.2', false);

        // وضع الأيقونة يتطلب أيقونة من المكتبة
        $this->post(route('categories.store'), ['name' => 'فارغ', 'visual' => 'icon'])->assertSessionHasErrors('icon');
        $this->post(route('categories.store'), ['name' => 'غريب', 'visual' => 'icon', 'icon' => '<script>'])->assertSessionHasErrors('icon');

        // التحويل إلى صورة يمسح الأيقونة
        $this->put(route('categories.update', $cat), ['name' => 'سيارات', 'visual' => 'image', 'image' => UploadedFile::fake()->image('c.png', 600, 600)])->assertSessionHasNoErrors();
        $cat->refresh();
        $this->assertNull($cat->icon);
        Storage::disk('local')->assertExists($path = $cat->image_path);

        // ثم إلى أيقونة: تُحذف الصورة وملفها
        $this->put(route('categories.update', $cat), ['name' => 'سيارات', 'visual' => 'icon', 'icon' => 'gear'])->assertSessionHasNoErrors();
        $cat->refresh();
        $this->assertSame(['gear', null], [$cat->icon, $cat->image_path]);
        Storage::disk('local')->assertMissing($path);

        // تعديل بلا visual (نماذج قديمة) لا يمس الأيقونة
        $this->put(route('categories.update', $cat), ['name' => 'قطع الغيار'])->assertSessionHasNoErrors();
        $this->assertSame('gear', $cat->fresh()->icon);
    }

    public function test_pos_store_and_menu_show_image_then_icon_then_letter(): void
    {
        $iconCat = Category::create(['establishment_id' => $this->est, 'name' => 'مجمدات', 'icon' => 'frozen']);
        $plain = Category::create(['establishment_id' => $this->est, 'name' => 'متفرقات']);
        foreach ([['ICN-1', $iconCat], ['ICN-2', $plain]] as [$sku, $c]) {
            Product::create(['establishment_id' => $this->est, 'sku' => $sku, 'name' => 'صنف '.$sku, 'price' => 10, 'category_id' => $c->id, 'type' => 'service', 'is_active' => true, 'is_sellable' => true]);
        }
        $this->actingAs($this->owner);
        $register = CashRegister::whereHas('openSession')->firstOrFail();

        // نقطة البيع: الأيقونة للتصنيف الذي له أيقونة فقط
        $art = $this->get(route('pos', ['register' => $register->id]))->assertOk()->viewData('catArt');
        $this->assertStringContainsString('<svg', $art[$iconCat->id]['svg']);
        $this->assertArrayNotHasKey($plain->id, $art);

        // المتجر الإلكتروني
        $store = OnlineStore::create(['establishment_id' => $this->est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'icon-shop', 'name' => 'متجر الأيقونات', 'is_active' => true, 'pickup' => true]);
        $this->get(route('store.products', [$store->slug], false))->assertOk()->assertSee(CategoryIcons::EXTRA['frozen'][1], false);

        // المنيو: القسم بأيقونته بدل صورة أول صنف
        $menu = collect(app(TableRequests::class)->menu($register->branch))->keyBy('id');
        $this->assertStringContainsString('<svg', $menu[$iconCat->id]['icon']);
        $this->assertNull($menu[$plain->id]['icon']);
    }

    public function test_api_reads_and_writes_the_icon(): void
    {
        $cat = Category::create(['establishment_id' => $this->est, 'name' => 'أجهزة']);
        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/category-icons')->assertOk()->assertJsonPath('data.0.group', 'food');
        $this->patchJson('/api/v1/categories/'.$cat->public_id, ['icon' => 'laptop'])->assertOk()->assertJsonPath('data.icon', 'laptop');
        $row = collect($this->getJson('/api/v1/categories')->assertOk()->json('data'))->firstWhere('id', $cat->id);
        $this->assertSame('laptop', $row['icon']);
        $this->assertStringContainsString('<svg', $row['icon_svg']);
        $this->patchJson('/api/v1/categories/'.$cat->public_id, ['icon' => 'bad'])->assertUnprocessable();
        $this->patchJson('/api/v1/categories/'.$cat->public_id, ['icon' => null])->assertOk()->assertJsonPath('data.icon', null);

        // تصنيف منشأة أخرى
        $other = Category::create(['establishment_id' => Establishment::where('id', '!=', $this->est)->value('id') ?? Establishment::factory()->create()->id, 'name' => 'غيرنا']);
        $this->patchJson('/api/v1/categories/'.$other->public_id, ['icon' => 'car'])->assertNotFound();
    }

    public function test_assistant_lists_icons_and_sets_them(): void
    {
        $cat = Category::create(['establishment_id' => $this->est, 'name' => 'ألعاب']);
        $token = $this->connect(['products.read', 'products.write']);

        $icons = $this->ok($token, 'list_category_icons');
        $this->assertContains('blocks', array_column($icons, 'key'));
        $this->ok($token, 'save_category', ['category' => $cat->public_id, 'name' => 'ألعاب', 'icon' => 'blocks']);
        $this->assertSame('blocks', $cat->fresh()->icon);
        $this->assertSame('blocks', collect($this->ok($token, 'list_categories'))->firstWhere('id', $cat->public_id)['icon']);
        $this->assertTrue((bool) $this->tool($token, 'save_category', ['category' => $cat->public_id, 'name' => 'ألعاب', 'icon' => 'xx'])['error']);
        $this->ok($token, 'save_category', ['category' => $cat->public_id, 'name' => 'ألعاب', 'icon' => '']);
        $this->assertNull($cat->fresh()->icon);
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
