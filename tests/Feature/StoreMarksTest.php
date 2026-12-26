<?php

namespace Tests\Feature;

use App\Mcp\Changes;
use App\Models\Brand;
use App\Models\CashRegister;
use App\Models\McpChange;
use App\Models\OnlineStore;
use App\Models\StoreBadge;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** شارات ذيل المتجر يصممها التاجر والعلامات التجارية التي يبيعها (TAS-2962): الإعداد، والعرض في الذيل والرئيسية، وفتح منتجات العلامة، وأدوات المساعد مع التراجع */
class StoreMarksTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'marks-shop', 'name' => 'متجر الشارات', 'is_active' => true, 'pickup' => true]);
    }

    private function brand(string $name): Brand
    {
        return Brand::where(['establishment_id' => $this->owner->establishment_id, 'name' => $name])->firstOrFail();
    }

    private function footer(array $brands)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['footer_form' => 1, 'footer' => ['brands' => $brands]]);
    }

    public function test_merchant_adds_orders_hides_and_deletes_footer_badges(): void
    {
        $this->actingAs($this->owner)->post(route('online-stores.badges.store', $this->store), [
            'title' => 'موثّق في معروف', 'title_en' => 'Verified on Maroof', 'subtitle' => 'رقم 123456', 'link' => 'https://maroof.sa/123456',
            'image' => UploadedFile::fake()->image('maroof.png', 200, 200), 'is_visible' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('online-stores.badges.store', $this->store), ['title' => 'شريك معتمد', 'is_visible' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('online-stores.badges.store', $this->store), ['title' => 'x', 'link' => 'javascript:alert(1)'])->assertSessionHasErrors('link');
        [$maroof, $partner] = StoreBadge::where('online_store_id', $this->store->id)->orderBy('sort')->get()->all();
        $this->assertNotNull($maroof->image);
        Storage::disk('local')->assertExists($maroof->image);

        // في الذيل بجانب شارات التوثيق، والصورة من رابط المتجر
        $html = $this->get('/s/marks-shop')->assertOk()->assertSee('data-footer-custom-badges', false)->assertSee('موثّق في معروف')->assertSee('https://maroof.sa/123456', false)->getContent();
        $this->assertLessThan(strpos($html, 'شريك معتمد'), strpos($html, 'موثّق في معروف'));
        $this->get('/s/marks-shop/mark/'.basename($maroof->image))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/s/marks-shop/mark/aaaaaaaaaaaaaaaa.webp')->assertNotFound();
        $this->get('/s/marks-shop?lang=en');
        $this->get('/s/marks-shop')->assertSee('Verified on Maroof');
        $this->get('/s/marks-shop?lang=ar');

        // الترتيب والإخفاء
        $this->actingAs($this->owner)->post(route('online-stores.badges.action', [$this->store, $partner->id]), ['action' => 'up'])->assertSessionHasNoErrors();
        $html = $this->get('/s/marks-shop')->getContent();
        $this->assertLessThan(strpos($html, 'موثّق في معروف'), strpos($html, 'شريك معتمد'));
        $this->actingAs($this->owner)->post(route('online-stores.badges.action', [$this->store, $maroof->id]), ['action' => 'toggle']);
        $this->get('/s/marks-shop')->assertDontSee('موثّق في معروف')->assertSee('شريك معتمد');

        // التعديل وإزالة الصورة، والحذف يحذف الملف
        $this->actingAs($this->owner)->put(route('online-stores.badges.update', [$this->store, $maroof->id]), ['title' => 'معروف', 'remove_image' => 1, 'is_visible' => 1])->assertSessionHasNoErrors();
        $this->assertNull($maroof->fresh()->image);
        Storage::disk('local')->assertMissing($maroof->image);
        $this->actingAs($this->owner)->post(route('online-stores.badges.action', [$this->store, $partner->id]), ['action' => 'delete']);
        $this->assertSame(['معروف'], StoreBadge::where('online_store_id', $this->store->id)->pluck('title')->all());

        // صفحة الإعداد
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'footer']))->assertOk()->assertSee('data-store-marks', false)
            ->assertSee('data-badge-row="'.$maroof->id.'"', false)->assertSee('id="dlg-store-badge"', false);

        // مراجعة TAS-2962: زرا الإضافة يفتحان نافذتيهما للإضافة (POST)، لا للتعديل (PUT إلى /badges يرد 405)
        $html = $this->get(route('online-stores.design', [$this->store, 'tab' => 'footer']))->getContent();
        foreach (['badge' => 'badges', 'brand' => 'brands'] as $k => $r) {
            preg_match('#onclick=\'(openForm\("dlg-store-'.$k.'"[^\']*)\'[^>]*data-'.$k.'-add#', $html, $m);
            $this->assertStringEndsWith('"'.route('online-stores.'.$r.'.store', $this->store).'", "POST")', $m[1]);
        }
    }

    public function test_store_of_another_business_is_refused(): void
    {
        $other = User::where('email', 'restaurant@lfeen.test')->first() ?? $this->markTestSkipped('لا منشأة ثانية في البيانات');
        $this->actingAs($other)->post(route('online-stores.badges.store', $this->store), ['title' => 'x'])->assertNotFound();
        $this->assertSame(0, StoreBadge::count());
    }

    public function test_brands_we_carry_show_in_footer_and_home_and_open_their_products(): void
    {
        $anker = $this->brand('Anker');
        $this->actingAs($this->owner)->put(route('online-stores.brands.update', [$this->store, $anker->id]), [
            'name_en' => 'Anker', 'logo' => UploadedFile::fake()->image('anker.png', 300, 100), 'in_store' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($anker->fresh()->logo);

        // مخفي حتى يفعّله التاجر
        $this->get('/s/marks-shop')->assertOk()->assertDontSee('data-store-brands-section', false);
        $this->footer(['on' => 1, 'title' => 'علاماتنا', 'title_en' => 'Our brands', 'layout' => 'grid', 'place' => 'footer'])->assertSessionHasNoErrors();
        $html = $this->get('/s/marks-shop')->assertOk()->assertSee('data-store-brands-section', false)->assertSee('علاماتنا')->assertSee('data-brand-link="'.$anker->id.'"', false)->getContent();
        $this->assertStringContainsString('brand%5B0%5D=Anker', $html);
        $this->assertSame(1, substr_count($html, 'data-store-brands-section'));

        // كل علامة تفتح منتجاتها ولو كان فلتر العلامات مخفيًا
        $list = $this->get('/s/marks-shop/products?brand[]=Anker')->assertOk();
        $list->assertSee('شاحن')->assertDontSee('Samsung Galaxy');

        // العلامة المخفية لا تظهر، والعلامة بلا أصناف في المتجر لا تظهر
        $this->actingAs($this->owner)->post(route('online-stores.brands.store', $this->store), ['name' => 'علامة جديدة', 'in_store' => 1])->assertSessionHasNoErrors();
        $new = $this->brand('علامة جديدة');
        $this->get('/s/marks-shop')->assertDontSee('data-brand-link="'.$new->id.'"', false);
        $this->actingAs($this->owner)->put(route('online-stores.brands.update', [$this->store, $anker->id]), ['in_store' => 0])->assertSessionHasNoErrors();
        $this->get('/s/marks-shop')->assertDontSee('data-brand-link="'.$anker->id.'"', false);
        $this->actingAs($this->owner)->put(route('online-stores.brands.update', [$this->store, $anker->id]), ['in_store' => 1]);

        // في الرئيسية والذيل معًا، وبالإنجليزية
        $this->footer(['on' => 1, 'title' => 'علاماتنا', 'title_en' => 'Our brands', 'layout' => 'strip', 'place' => 'both']);
        $this->assertSame(2, substr_count($this->get('/s/marks-shop')->getContent(), 'data-store-brands-section'));
        $this->get('/s/marks-shop?lang=en');
        $this->get('/s/marks-shop')->assertSee('Our brands');
        $this->get('/s/marks-shop?lang=ar');

        // الترتيب
        $baseus = $this->brand('Baseus');
        $this->actingAs($this->owner)->post(route('online-stores.brands.move', [$this->store, $baseus->id]), ['action' => 'up'])->assertRedirect()->assertSessionHasNoErrors();
        $html = $this->get('/s/marks-shop')->getContent();
        $this->assertLessThan(strpos($html, 'data-brand-link="'.$anker->id.'"'), strpos($html, 'data-brand-link="'.$baseus->id.'"'));
    }

    public function test_brand_page_shows_logo_and_description_above_its_products(): void
    {
        // بلا نبذة ولا شعار لا تظهر بطاقة العلامة (TAS-3952)
        $this->get('/s/marks-shop/products?brand[]=Anker')->assertOk()->assertDontSee('data-brand-intro', false);

        $anker = $this->brand('Anker');
        $this->actingAs($this->owner)->put(route('online-stores.brands.update', [$this->store, $anker->id]), [
            'name_en' => 'Anker', 'description' => "شواحن وملحقات بجودة عالية.\nضمان سنتين.", 'description_en' => 'Quality chargers and accessories.', 'in_store' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame("شواحن وملحقات بجودة عالية.\nضمان سنتين.", $anker->fresh()->description);
        $this->actingAs($this->owner)->put(route('online-stores.brands.update', [$this->store, $anker->id]), ['description' => str_repeat('أ', 601)])->assertSessionHasErrors('description');

        // نافذة التعديل تحمل النبذة
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'footer']))->assertOk()->assertSee('Quality chargers and accessories.', false);

        $this->get('/s/marks-shop/products?brand[]=Anker')->assertOk()->assertSee('data-brand-intro', false)->assertSee('شواحن وملحقات بجودة عالية.')->assertSee('منتج');
        $this->get('/s/marks-shop?lang=en');
        $this->get('/s/marks-shop/products?brand[]=Anker')->assertOk()->assertSee('Quality chargers and accessories.')->assertDontSee('شواحن وملحقات');
        $this->get('/s/marks-shop?lang=ar');

        // أكثر من علامة أو بلا علامة: لا بطاقة
        $this->get('/s/marks-shop/products?brand[]=Anker&brand[]=Baseus')->assertOk()->assertDontSee('data-brand-intro', false);
        $this->get('/s/marks-shop/products')->assertOk()->assertDontSee('data-brand-intro', false);
    }

    public function test_edit_dialogs_save_with_put_and_unused_brand_can_be_deleted(): void
    {
        // نافذة «تعديل» ترسل _method=PUT، فمسارا التحديث يقبلان PUT (كان POST فقط فيرد 405)
        $this->actingAs($this->owner)->post(route('online-stores.badges.store', $this->store), ['title' => 'معروف', 'is_visible' => 1])->assertSessionHasNoErrors();
        $badge = StoreBadge::where('online_store_id', $this->store->id)->firstOrFail();
        $this->actingAs($this->owner)->post(route('online-stores.badges.update', [$this->store, $badge->id]), ['_method' => 'PUT', 'title' => 'موثّق في معروف', 'is_visible' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('موثّق في معروف', $badge->fresh()->title);
        $anker = $this->brand('Anker');
        $this->actingAs($this->owner)->post(route('online-stores.brands.update', [$this->store, $anker->id]), ['_method' => 'PUT', 'name_en' => 'Anker EN', 'in_store' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Anker EN', $anker->fresh()->name_en);
        $this->assertFalse((bool) $anker->fresh()->in_store);

        // حذف العلامة بلا أصناف فقط، والزر لا يظهر لعلامة لها أصناف
        $this->actingAs($this->owner)->post(route('online-stores.brands.store', $this->store), ['name' => 'علامة بالخطأ', 'in_store' => 1]);
        $wrong = $this->brand('علامة بالخطأ');
        $html = $this->get(route('online-stores.design', [$this->store, 'tab' => 'footer']))->getContent();
        $this->assertStringContainsString('حذف علامة «علامة بالخطأ»؟', $html);
        $this->assertStringNotContainsString('حذف علامة «Anker»؟', $html);
        $this->actingAs($this->owner)->post(route('online-stores.brands.move', [$this->store, $anker->id]), ['action' => 'delete'])->assertSessionHas('error');
        $this->assertNotNull($anker->fresh());
        $this->actingAs($this->owner)->post(route('online-stores.brands.move', [$this->store, $wrong->id]), ['action' => 'delete'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($wrong->fresh());
    }

    public function test_assistant_edits_badges_and_brands_and_can_undo(): void
    {
        $token = $this->connect(['store.read', 'store.design']);
        $data = $this->ok($token, 'get_store_marks');
        $this->assertSame([], $data['badges']);
        $this->assertContains('Anker', array_column($data['brands'], 'name'));

        $dry = $this->ok($token, 'update_store_marks', ['action' => 'add_badge', 'title' => 'شهادة الجودة', 'dry_run' => true]);
        $this->assertTrue($dry['dry_run']);
        $this->assertSame(0, StoreBadge::count());

        $png = base64_encode(UploadedFile::fake()->image('q.png', 120, 120)->getContent());
        $this->ok($token, 'update_store_marks', ['action' => 'add_badge', 'title' => 'شهادة الجودة', 'title_en' => 'Quality certified', 'link' => 'https://example.com/iso', 'content_base64' => $png, 'filename' => 'q.png']);
        $badge = StoreBadge::sole();
        $this->assertSame('Quality certified', $badge->title_en);
        $this->assertNotNull($badge->image);
        $this->assertTrue((bool) $this->tool($token, 'update_store_marks', ['action' => 'update_badge', 'badge' => $badge->id, 'link' => 'ftp://x'])['error']);

        $anker = $this->brand('Anker');
        $this->ok($token, 'update_store_marks', ['action' => 'update_brand', 'brand' => $anker->id, 'name_en' => 'ANKER', 'in_store' => false]);
        $this->assertFalse($anker->fresh()->in_store);
        $out = $this->ok($token, 'update_store_marks', ['action' => 'section', 'section' => ['on' => true, 'layout' => 'grid', 'place' => 'home']]);
        $this->assertSame(['on' => true, 'title' => null, 'title_en' => null, 'layout' => 'grid', 'place' => 'home'], $out['section']);

        // التراجع عن آخر تعديل ثم عن تعديل العلامة، ثم عن الإضافة
        $changes = McpChange::where('target_type', 'store_marks')->orderByDesc('id')->get();
        $this->assertCount(3, $changes);
        foreach ($changes as $c) {
            Changes::undo($c->fresh(), $this->owner);
        }
        $this->assertFalse($this->store->fresh()->designed()['footer']['brands']['on']);
        $this->assertTrue($anker->fresh()->in_store);
        $this->assertNull($anker->fresh()->name_en);
        $this->assertSame(0, StoreBadge::count());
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
