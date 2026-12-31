<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\Plan;
use App\Models\Product;
use App\Models\SoldOutItem;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\TableRequests;
use App\Support\MenuDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * المنيو الإلكتروني (TAS-3046): خيارات الشراء من متغيرات الصنف بوصف لكل خيار، وعرض الأقسام قسمًا واحدًا،
 * وأيقونات التواصل، وطرق الطلب أعلى القائمة، والبحث في موضعه، وشعار المنيو الخاص، وأدوات المساعد.
 */
class MenuPurchaseOptionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private Product $box;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'كوكي مي', 'owner_name' => 'منى', 'email' => 'cookie@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'cookie@food.test')->first();
        $est = $this->owner->establishment_id;
        $this->branch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est))->first()->branch;
        $this->actingAs($this->owner);
        $this->post(route('products.store'), ['name' => 'ريد فلفت مفرزن', 'sku' => 'RV', 'type' => 'stock', 'unit' => 'حبة', 'price' => 50, 'is_active' => 1, 'description' => 'كوكيز ريد فلفت بحشوة الجبن'])->assertSessionHasNoErrors();
        $this->box = Product::where(['establishment_id' => $est, 'sku' => 'RV'])->first();
        $this->put(route('products.variants.options', $this->box), ['options' => [['name' => 'العلبة', 'values' => 'بوكس 10، بوكس 20، بوكس 30']]])->assertSessionHasNoErrors();
        $this->post(route('products.store'), ['name' => 'قهوة', 'sku' => 'CF', 'type' => 'service', 'unit' => 'كوب', 'price' => 12, 'is_active' => 1])->assertSessionHasNoErrors();
    }

    /** @return Collection<string, Product> المتغيرات باسم العلبة */
    private function boxes()
    {
        return Product::where('parent_id', $this->box->id)->get()->keyBy(fn ($v) => $v->variant_values['العلبة']);
    }

    private function saveRows(array $over): void
    {
        $rows = $this->boxes()->mapWithKeys(fn ($v, $k) => [$v->id => array_replace(['sku' => $v->sku, 'price' => ['بوكس 10' => 50, 'بوكس 20' => 95, 'بوكس 30' => 135][$k], 'cost' => 0, 'is_active' => 1], $over[$k] ?? [])])->all();
        $this->actingAs($this->owner)->put(route('products.variants.update', $this->box), ['variants' => $rows])->assertSessionHasNoErrors();
    }

    private function menu()
    {
        auth()->logout();

        return $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9')->get(route('branch.menu', $this->branch->fresh()->menu_token ?: tap($this->branch)->renewMenuToken()->menu_token));
    }

    public function test_variants_show_as_one_card_with_named_described_priced_options(): void
    {
        $this->saveRows(['بوكس 10' => ['variant_desc' => 'عشر قطع', 'variant_desc_en' => 'Ten pieces'], 'بوكس 30' => ['variant_desc' => 'ثلاثون قطعة للعزائم']]);
        $b = $this->boxes();
        $this->assertSame('عشر قطع', $b['بوكس 10']->variant_desc);
        // وصف الخيار لا يتغير بتعديل الأصل (الوصف يُورَّث، وصف الخيار لا)
        $this->put(route('products.update', $this->box), ['name' => 'ريد فلفت', 'sku' => 'RV', 'type' => 'stock', 'unit' => 'حبة', 'price' => 50, 'is_active' => 1, 'description' => 'وصف جديد'])->assertSessionHasNoErrors();
        $this->assertSame('عشر قطع', $b['بوكس 10']->fresh()->variant_desc);

        $menu = collect(app(TableRequests::class)->menu($this->branch->fresh()))->pluck('items')->flatten(1);
        $card = $menu->firstWhere('name', 'ريد فلفت');
        $this->assertNotNull($card);
        $this->assertCount(0, $menu->filter(fn ($p) => str_contains($p['name'], 'بوكس')), 'لا تظهر المتغيرات أصنافًا منفصلة');
        $this->assertSame(['بوكس 10', 'بوكس 20', 'بوكس 30'], array_column($card['opts'], 'name'));
        $this->assertSame([50.0, 95.0, 135.0], array_map('floatval', array_column($card['opts'], 'price')));
        $this->assertSame(['عشر قطع', null, 'ثلاثون قطعة للعزائم'], array_column($card['opts'], 'desc'));
        $this->assertSame([50.0, true, 'وصف جديد', $b['بوكس 10']->id], [(float) $card['price'], $card['from'], $card['desc'], $card['id']]);

        $this->menu()->assertOk()->assertSee('من 50.00', false)->assertSee('3 خيارات', false)->assertSee('ثلاثون قطعة للعزائم', false);
    }

    public function test_sold_out_and_inactive_options_and_single_variant_stays_a_plain_item(): void
    {
        $this->saveRows(['بوكس 30' => ['is_active' => 0]]);
        SoldOutItem::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->branch->id, 'product_id' => $this->boxes()['بوكس 10']->id, 'until' => now()->addHours(3)]);
        $card = collect(app(TableRequests::class)->menu($this->branch->fresh()))->pluck('items')->flatten(1)->firstWhere('name', 'ريد فلفت مفرزن');
        // النافد يبقى خيارًا معطّلًا، والبطاقة بأول خيار متاح وسعره
        $this->assertSame(['بوكس 10', 'بوكس 20'], array_column($card['opts'], 'name'));
        $this->assertSame([true, false], array_column($card['opts'], 'out'));
        $this->assertSame([$this->boxes()['بوكس 20']->id, 95.0, false, false], [$card['id'], (float) $card['price'], $card['from'], $card['out']]);

        $this->saveRows(['بوكس 20' => ['is_active' => 0], 'بوكس 30' => ['is_active' => 0]]);
        $items = collect(app(TableRequests::class)->menu($this->branch->fresh()))->pluck('items')->flatten(1);
        $one = $items->firstWhere('id', $this->boxes()['بوكس 10']->id);
        $this->assertSame('ريد فلفت مفرزن — بوكس 10', $one['name']);
        $this->assertArrayNotHasKey('opts', $one);
    }

    public function test_table_order_with_an_option_saves_the_variant_and_english_names(): void
    {
        $this->saveRows([]);
        $table = DiningTable::where('branch_id', $this->branch->id)->first();
        $id = $this->boxes()['بوكس 20']->id;
        auth()->logout();
        $this->postJson(route('table.order', $table->qr_token), ['items' => [['product_id' => $id, 'quantity' => 1]]])->assertSuccessful();
        $req = TableRequest::latest('id')->first();
        $this->assertSame($id, $req->items[0]['product_id']);
        $this->assertEquals(95, $req->total);
    }

    public function test_design_saves_single_category_mode_search_contacts_and_menu_logo(): void
    {
        Storage::fake('local');
        $d = MenuDesign::preset('classic');
        $form = [
            'template' => 'classic', 'mode' => $d['mode'], 'font' => $d['font'], 'font_head' => $d['font_head'], 'radius' => $d['radius'], 'shadow' => $d['shadow'], 'cats' => 'chips', 'items' => 'row',
            'cover' => ['on' => 0, 'height' => 'md', 'overlay' => 40], 'cats_mode' => 'single', 'search' => 'page',
            'contact' => ['pos' => 'page', 'map' => 0, 'whatsapp' => '0551234567', 'instagram' => 'https://instagram.com/cookie.me/', 'snapchat' => '@cookieme', 'tiktok' => 'cookie.me', 'x' => '', 'website' => 'cookieme.sa'],
            'logo' => ['src' => 'own'], 'logo_image' => UploadedFile::fake()->image('logo.png', 900, 900),
            'order' => ['menu', 'contact', 'search', 'ways'],
        ];
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $form)->assertSessionHasNoErrors();
        $saved = MenuDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame(['single', 'page', 'page'], [$saved['cats_mode'], $saved['search'], $saved['contact']['pos']]);
        $this->assertSame(['0551234567', 'cookie.me', 'cookieme', 'cookie.me', null, 'https://cookieme.sa'], [$saved['contact']['whatsapp'], $saved['contact']['instagram'], $saved['contact']['snapchat'], $saved['contact']['tiktok'], $saved['contact']['x'], $saved['contact']['website']]);
        $this->assertSame(['menu', 'contact', 'search', 'ways'], array_slice($saved['order'], 0, 4));
        $this->assertSame('own', $saved['logo']['src']);
        Storage::disk('local')->assertExists($saved['logo']['image']);
        $this->assertSame($saved['logo']['image'], MenuDesign::logoPath($this->branch->fresh()));

        $links = collect(MenuDesign::contactLinks($saved, '0500000000'))->pluck('url', 'key');
        $this->assertSame('https://wa.me/966551234567', $links['whatsapp']);
        $this->assertSame('tel:0500000000', $links['phone'], 'الاتصال بلا رقم يأخذ رقم الفرع');
        $this->assertSame('https://www.snapchat.com/add/cookieme', $links['snapchat']);

        $html = $this->menu()->assertOk()->assertSee('data-cats-mode="single"', false)->assertSee('data-menu-contact', false)
            ->assertSee('https://instagram.com/cookie.me', false)->assertSee('data-contact="tiktok"', false)->assertDontSee('data-contact="map"', false)->getContent();
        // البحث في الصفحة لا في الشريط، وبعد الأصناف بترتيب التاجر
        $this->assertGreaterThan(strpos($html, 'id="c0"'), strpos($html, 'id="mQ"'));
        $this->assertGreaterThan(strpos($html, 'id="c0"'), strpos($html, 'data-menu-contact'));

        // قيمة لا تُفهم تُرفض برسالة، والعودة إلى شعار المنشأة تبقي الملف حتى يُحذف
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), ['contact' => ['whatsapp' => 'abc']] + $form)->assertSessionHasErrors('contact.whatsapp');
        $this->put(route('menu-settings.design.save'), ['logo' => ['src' => 'brand'], 'logo_image' => null, 'logo_image_remove' => 1] + $form)->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($saved['logo']['image']);
        $this->assertNotSame($saved['logo']['image'], MenuDesign::logoPath($this->branch->fresh()));
    }

    public function test_old_saved_design_gets_new_blocks_on_top_and_hidden_contacts_and_header_search(): void
    {
        $d = MenuDesign::clean(['order' => ['popular', 'menu', 'features', 'cats', 'note']]);
        $this->assertSame(['ways', 'search', 'contact', 'popular', 'menu', 'slides', 'features', 'offers', 'builder', 'cats', 'note'], $d['order']);
        $this->assertSame(['scroll', 'header', 'page', 'brand'], [$d['cats_mode'], $d['search'], $d['contact']['pos'], $d['logo']['src']]);
        // التواصل والشعار والتنقل لا تتغير بتبديل القالب
        $kept = MenuDesign::applyTemplate(['cats_mode' => 'single', 'contact' => ['pos' => 'footer', 'instagram' => 'abc']], 'luxe');
        $this->assertSame(['single', 'footer', 'abc'], [$kept['cats_mode'], $kept['contact']['pos'], $kept['contact']['instagram']]);

        $html = $this->menu()->assertOk()->assertSee('data-cats-mode="scroll"', false)->getContent();
        $this->assertLessThan(strpos($html, '<main'), strpos($html, 'id="mQ"'), 'البحث في الشريط العلوي افتراضيًا');
    }

    public function test_assistant_sets_navigation_contacts_and_option_descriptions(): void
    {
        $this->saveRows([]);
        $token = $this->connect(['products.read', 'products.order', 'products.write']);
        $get = $this->ok($token, 'get_menu_design');
        $this->assertSame(['scroll', 'single'], $get['options']['cats_mode']);
        $this->assertContains('snapchat', $get['options']['contact']);

        $this->ok($token, 'update_menu_design', ['design' => ['cats_mode' => 'single', 'contact' => ['pos' => 'footer', 'whatsapp' => '+966551234567', 'instagram' => '@cookie.me']]]);
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame(['single', 'footer', '+966551234567', 'cookie.me'], [$d['cats_mode'], $d['contact']['pos'], $d['contact']['whatsapp'], $d['contact']['instagram']]);
        $this->assertTrue($this->tool($token, 'update_menu_design', ['design' => ['contact' => ['whatsapp' => 'رقم']]])['error']);

        $v = $this->boxes()['بوكس 20'];
        $this->ok($token, 'save_product', ['product' => $v->public_id, 'variant_desc' => 'عشرون قطعة', 'variant_desc_en' => 'Twenty pieces']);
        $this->assertSame(['عشرون قطعة', 'Twenty pieces'], [$v->fresh()->variant_desc, $v->fresh()->variant_desc_en]);
        $this->assertTrue($this->tool($token, 'save_product', ['product' => $this->box->public_id, 'variant_desc' => 'x'])['error']);

        $menu = $this->ok($token, 'get_branch_menu', ['branch' => $this->branch->public_id]);
        $card = collect($menu['menu'])->pluck('items')->flatten(1)->firstWhere('name', 'ريد فلفت مفرزن');
        $this->assertSame(['بوكس 10', 'بوكس 20', 'بوكس 30'], array_column($card['options'], 'name'));
        $this->assertSame('عشرون قطعة', $card['options'][1]['description']);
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
