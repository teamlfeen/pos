<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Services\StoreCompare;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-2936: مقارنة المنتجات لأقسام يحددها التاجر، و«شوهدت مؤخرًا»، والتحكم في الألوان على البطاقة */
class StoreCompareTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Category $phones;

    private Category $android;

    private Category $bags;

    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'cmp', 'name' => 'متجر المقارنة', 'is_active' => true, 'pickup' => true]);
        $this->phones = Category::create(['establishment_id' => $est, 'name' => 'جوالات']);
        $this->android = Category::create(['establishment_id' => $est, 'name' => 'أندرويد', 'parent_id' => $this->phones->id]);
        $this->bags = Category::create(['establishment_id' => $est, 'name' => 'حقائب']);
        $mk = fn ($sku, $name, $cat, $price, $specs = null) => $this->p[$sku] = Product::create(['establishment_id' => $est, 'sku' => $sku, 'name' => $name, 'price' => $price, 'vat_rate' => 0,
            'type' => 'service', 'is_active' => true, 'category_id' => $cat->id, 'specs' => $specs, 'warranty_months' => 24]);
        $mk('PH-A', 'جوال ألفا', $this->phones, 3000, [['label' => 'الذاكرة', 'value' => '256GB'], ['label' => 'الشاشة', 'value' => '6.1']]);
        $mk('PH-B', 'جوال بيتا', $this->android, 2500, [['label' => 'الذاكرة', 'value' => '256GB'], ['label' => 'البطارية', 'value' => '5000mAh']]);
        $mk('BG-1', 'حقيبة', $this->bags, 200);
    }

    private function enable(array $extra = []): void
    {
        $this->store->update(['compare_settings' => StoreCompare::clean($this->store, ['on' => true, 'cats' => [$this->phones->public_id]] + $extra)]);
    }

    public function test_settings_defaults_and_cleaning(): void
    {
        $s = StoreCompare::settings($this->store);
        $this->assertFalse($s['on']);
        $this->assertSame([], $s['cats']);
        $this->assertTrue($s['fields']['price'] && $s['fields']['specs']);
        $this->assertFalse($s['fields']['sku'] || $s['fields']['desc']);
        $this->assertSame(8, $s['recent_count']);

        // أقسام منشأة أخرى أو غير موجودة تسقط، والصفوف المجهولة تُتجاهل
        $other = Category::create(['establishment_id' => \App\Models\Establishment::where('id', '!=', $this->owner->establishment_id)->value('id') ?? $this->owner->establishment_id + 999, 'name' => 'غريب']);
        $c = StoreCompare::clean($this->store, ['on' => 1, 'cats' => [$this->phones->public_id, $other->public_id, 'nope'], 'fields' => ['sku' => true, 'bogus' => true], 'recent_count' => 99]);
        $this->assertSame([$this->phones->public_id], $c['cats']);
        $this->assertTrue($c['fields']['sku']);
        $this->assertArrayNotHasKey('bogus', $c['fields']);
        $this->assertSame(8, $c['recent_count']);

        // المجموعة: أول قسم مفعّل من الجذر، فالفرع يُقارن مع قسمه الأب
        $this->assertSame($this->phones->public_id, StoreCompare::group($c, [$this->phones->public_id, $this->android->public_id]));
        $this->assertNull(StoreCompare::group($c, [$this->bags->public_id]));
        $this->assertNull(StoreCompare::group(null, [$this->phones->public_id]));
    }

    public function test_dashboard_page_saves_and_requires_a_category(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.compare', $this->store))->assertOk()->assertSee('جوالات')->assertSee('أندرويد')->assertSee('data-compare-form', false);
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertSee('data-compare-link', false);

        $this->put(route('online-stores.compare.update', $this->store), ['on' => 1, 'cats' => []])->assertSessionHas('error');
        $this->assertFalse(StoreCompare::settings($this->store->fresh())['on']);

        $this->put(route('online-stores.compare.update', $this->store), ['on' => 1, 'cats' => [$this->phones->public_id], 'fields' => ['price' => 1, 'specs' => 1], 'diff' => 1, 'recent' => 1, 'recent_count' => 6])
            ->assertRedirect(route('online-stores.compare', $this->store));
        $s = StoreCompare::settings($this->store->fresh());
        $this->assertTrue($s['on'] && $s['diff'] && $s['recent']);
        $this->assertSame([$this->phones->public_id], $s['cats']);
        $this->assertSame(6, $s['recent_count']);
        $this->assertFalse($s['fields']['brand']); // غير المرسل = مطفأ
    }

    public function test_compare_toggle_shows_only_for_enabled_categories(): void
    {
        $this->get(route('store.products', 'cmp'))->assertOk()->assertDontSee('data-cmp=', false)->assertDontSee('data-cmp-tray', false);

        $this->enable();
        $html = $this->get(route('store.products', 'cmp'))->assertOk()->assertSee('data-cmp-tray', false)->getContent();
        $this->assertStringContainsString('data-cmp="'.$this->p['PH-A']->public_id.'" data-cmp-g="'.$this->phones->public_id.'"', $html);
        $this->assertStringContainsString('data-cmp="'.$this->p['PH-B']->public_id.'" data-cmp-g="'.$this->phones->public_id.'"', $html);
        $this->assertStringNotContainsString('data-cmp="'.$this->p['BG-1']->public_id.'"', $html);

        // صفحة المنتج: «أضف إلى المقارنة» للجوال فقط
        $this->get(route('store.product', ['cmp', $this->p['PH-B']->public_id]))->assertSee('data-cmp-pdp', false);
        $this->get(route('store.product', ['cmp', $this->p['BG-1']->public_id]))->assertDontSee('data-cmp-pdp', false);
    }

    public function test_compare_page_builds_the_table_and_highlights_differences(): void
    {
        $ids = fn (...$k) => implode(',', array_map(fn ($x) => $this->p[$x]->public_id, $k));
        $this->get(route('store.compare', ['cmp', 'ids' => $ids('PH-A', 'PH-B')]))->assertNotFound(); // غير مفعّلة

        $this->enable(['fields' => ['sku' => true]]);
        $this->get(route('store.compare', 'cmp'))->assertOk()->assertSee('data-cmp-empty', false);

        $res = $this->get(route('store.compare', ['cmp', 'ids' => $ids('PH-A', 'BG-1', 'PH-B')]))->assertOk();
        $html = $res->getContent();
        $this->assertSame(2, substr_count($html, 'data-cmp-col='));
        $this->assertStringNotContainsString('data-cmp-col="'.$this->p['BG-1']->public_id.'"', $html); // من قسم آخر
        $sections = collect($res->viewData('sections'));
        $rows = $sections->flatMap(fn ($s) => $s['rows'])->keyBy('label');
        $this->assertTrue($rows['السعر']['diff']);
        $this->assertFalse($rows['الذاكرة']['diff']); // 256GB في الاثنين
        $this->assertSame(['6.1', null], $rows['الشاشة']['vals']);
        $this->assertTrue($rows['الشاشة']['diff']);
        $this->assertFalse($rows['الضمان']['diff']);
        $this->assertSame(['PH-A', 'PH-B'], $rows['رمز المنتج']['vals']);
        $this->assertArrayNotHasKey('الماركة', $rows->all()); // فارغة في الكل
        $res->assertSee('data-cmp-share', false)->assertSee('data-cmp-remove', false);
        $res->assertSee('products?c='.$this->phones->public_id, false)->assertSee('منتجان من جوالات')->assertSee('يمكنك إضافة منتجين آخرين');

        // المنتج ذو المتغيرات: مواصفاته وضمانه من القالب، وعنوان الفروق بالعربية
        $head = Product::withTemplates()->create(['establishment_id' => $this->owner->establishment_id, 'sku' => 'PH-V', 'name' => 'جوال جاما', 'price' => 2800, 'vat_rate' => 0, 'type' => 'service', 'is_active' => true,
            'category_id' => $this->phones->id, 'has_variants' => true, 'variant_options' => [['name' => 'اللون', 'values' => ['أسود', 'أبيض']]], 'warranty_months' => 12, 'specs' => [['label' => 'الذاكرة', 'value' => '512GB']]]);
        foreach (['أسود', 'أبيض'] as $i => $c) {
            Product::create(['establishment_id' => $this->owner->establishment_id, 'sku' => 'PH-V'.$i, 'name' => 'جوال جاما '.$c, 'price' => 2800, 'vat_rate' => 0, 'type' => 'service', 'is_active' => true,
                'category_id' => $this->phones->id, 'parent_id' => $head->id, 'variant_values' => ['اللون' => $c], 'variant_sort' => $i]);
        }
        $res = $this->get(route('store.compare', ['cmp', 'ids' => $this->p['PH-A']->public_id.','.$head->public_id]))->assertOk()->assertSee('خصائص مختلفة');
        $rows = collect($res->viewData('sections'))->flatMap(fn ($s) => $s['rows'])->keyBy('label');
        $this->assertSame(['256GB', '512GB'], $rows['الذاكرة']['vals']);
        $this->assertSame(['24 شهرًا', '12 شهرًا'], $rows['الضمان']['vals']);
        $this->assertSame([null, 'أسود، أبيض'], $rows['اللون']['vals']);

        // ما لا يُقارن يسقط ويبقى الباقي
        $this->assertSame(1, substr_count($this->get(route('store.compare', ['cmp', 'ids' => $ids('BG-1', 'PH-A')]))->assertOk()->getContent(), 'data-cmp-col='));
    }

    public function test_vehicle_rows_follow_the_template_compare_flags(): void
    {
        $this->owner->establishment->update(['addons' => ['online_store', 'vehicles']]);
        $cars = Category::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'سيارات']);
        $mk = fn ($sku, $vals, $feat) => Product::create(['establishment_id' => $this->owner->establishment_id, 'sku' => $sku, 'name' => 'سيارة '.$sku, 'price' => 90000, 'vat_rate' => 0,
            'type' => 'service', 'is_active' => true, 'category_id' => $cars->id, 'vehicle' => ['condition' => 'new', 'values' => $vals, 'features' => $feat]]);
        $a = $mk('C1', ['year' => 2025, 'fuel' => 'بنزين', 'cylinders' => 4], ['sunroof', 'cruise']);
        $b = $mk('C2', ['year' => 2026, 'fuel' => 'بنزين', 'cylinders' => 4], ['cruise']);
        $this->store->update(['compare_settings' => StoreCompare::clean($this->store, ['on' => true, 'cats' => [$cars->public_id]])]);

        $res = $this->get(route('store.compare', ['cmp', 'ids' => $a->public_id.','.$b->public_id]))->assertOk();
        $rows = collect($res->viewData('sections'))->flatMap(fn ($s) => $s['rows'])->keyBy('label');
        $this->assertTrue($rows['سنة الصنع']['diff']);
        $this->assertFalse($rows['نوع الوقود']['diff']);
        $this->assertSame([true, false], $rows['فتحة سقف']['vals']);
        $this->assertSame('bool', $rows['فتحة سقف']['kind']);
        $this->assertFalse($rows['مثبت سرعة']['diff']);
        $this->assertSame(['جديدة', 'جديدة'], $rows['الحالة']['vals']);
    }

    public function test_recently_viewed_returns_cards_in_order_without_the_current_one(): void
    {
        $ids = [$this->p['BG-1']->public_id, $this->p['PH-A']->public_id, $this->p['PH-B']->public_id];
        $this->get(route('store.recent', ['cmp', 'ids' => implode(',', $ids)]))->assertNotFound();
        $this->get(route('store.product', ['cmp', $this->p['PH-A']->public_id]))->assertDontSee('data-viewed-at', false);

        $this->store->update(['compare_settings' => StoreCompare::clean($this->store, ['recent' => true, 'recent_count' => 4])]);
        $this->get(route('store.product', ['cmp', $this->p['PH-A']->public_id]))->assertSee('data-viewed-at="'.$this->p['PH-A']->public_id.'"', false)->assertSee('data-viewed-tpl', false);
        $this->get(route('store.show', 'cmp'))->assertSee('data-viewed-at=""', false);
        $html = $this->get(route('store.recent', ['cmp', 'ids' => implode(',', $ids), 'skip' => $this->p['PH-A']->public_id]))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, '<article'));
        $this->assertLessThan(strpos($html, 'جوال بيتا'), strpos($html, 'حقيبة'));
        $this->assertStringNotContainsString('جوال ألفا', $html);
    }

    public function test_card_swatch_design_options(): void
    {
        $d = OnlineStore::cardDesign([]);
        $this->assertSame(['dot', 'md', 'below', 5, 'click'], [$d['sw_shape'], $d['sw_size'], $d['sw_place'], $d['sw_max'], $d['sw_switch']]);
        $d = OnlineStore::cardDesign(['sw_shape' => 'thumb', 'sw_size' => 'lg', 'sw_place' => 'image', 'sw_max' => 3, 'sw_switch' => 'hover']);
        $this->assertSame(['thumb', 'lg', 'image', 3, 'hover'], [$d['sw_shape'], $d['sw_size'], $d['sw_place'], $d['sw_max'], $d['sw_switch']]);
        $this->assertSame(5, OnlineStore::cardDesign(['sw_max' => 7])['sw_max']);

        // منتج بخمسة ألوان: يظهر 3 ثم +2، على الصورة، ويتبدل بالمرور
        $est = $this->owner->establishment_id;
        $colors = ['أسود', 'أبيض', 'أحمر', 'أزرق', 'أخضر'];
        $head = Product::withTemplates()->create(['establishment_id' => $est, 'sku' => 'TS', 'name' => 'قميص', 'price' => 80, 'vat_rate' => 0, 'type' => 'service', 'is_active' => true,
            'has_variants' => true, 'variant_options' => [['name' => 'اللون', 'values' => $colors]]]);
        foreach ($colors as $i => $c) {
            Product::create(['establishment_id' => $est, 'sku' => 'TS-'.$i, 'name' => 'قميص '.$c, 'price' => 80, 'vat_rate' => 0, 'type' => 'service', 'is_active' => true, 'parent_id' => $head->id, 'variant_values' => ['اللون' => $c], 'variant_sort' => $i]);
        }
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'tab' => 'listing', 'ls_form' => 1,
            'ls' => ['card' => ['swatches' => 1, 'sw_shape' => 'dot', 'sw_size' => 'lg', 'sw_place' => 'image', 'sw_max' => 3, 'sw_switch' => 'hover']]])->assertSessionHasNoErrors();
        $this->assertSame('image', $this->store->fresh()->designed()['listing']['card']['sw_place']);
        $html = $this->get(route('store.products', 'cmp'))->assertOk()->getContent();
        $card = substr($html, strpos($html, 'قميص') - 6000, 9000);
        $this->assertStringContainsString('data-sw-hover', $card);
        $this->assertStringContainsString('+2', $card);
        $this->assertSame(3, substr_count($card, 'data-swatch='));
        $this->assertStringContainsString('h-7 w-7', $card);

        $this->put(route('online-stores.design.update', $this->store), ['tab' => 'listing', 'ls_form' => 1, 'ls' => ['card' => ['sw_place' => 'side']]])->assertSessionHasErrors('ls.card.sw_place');
    }

    public function test_assistant_reads_updates_and_undoes_the_compare_settings(): void
    {
        $token = $this->mcpToken(['store.read', 'store.design']);
        $read = $this->tool($token, 'get_store_compare')['data'];
        $this->assertFalse($read['on']);
        $this->assertContains($this->android->public_id, array_column($read['categories'], 'id'));
        $this->assertSame(StoreCompare::MAX, $read['max']);

        $this->assertTrue($this->tool($token, 'update_store_compare', ['on' => true])['error']); // بلا أقسام
        $this->assertTrue($this->tool($token, 'update_store_compare', ['cats' => ['nope']])['error']);
        $this->assertTrue($this->tool($token, 'update_store_compare', ['fields' => ['x' => true]])['error']);
        $dry = $this->tool($token, 'update_store_compare', ['on' => true, 'cats' => [$this->phones->public_id], 'dry_run' => true])['data'];
        $this->assertTrue($dry['dry_run']);
        $this->assertFalse(StoreCompare::settings($this->store->fresh())['on']);

        $res = $this->tool($token, 'update_store_compare', ['on' => true, 'cats' => [$this->phones->public_id], 'fields' => ['sku' => true], 'recent' => true]);
        $this->assertFalse($res['error']);
        $s = StoreCompare::settings($this->store->fresh());
        $this->assertTrue($s['on'] && $s['recent'] && $s['fields']['sku']);

        $this->assertFalse($this->tool($token, 'undo_change', ['change' => $res['data']['change_id']])['error']);
        $this->assertFalse(StoreCompare::settings($this->store->fresh())['on']);
    }

    private function mcpToken(array $scopes): string
    {
        $redirect = 'https://claude.ai/api/mcp/auth_callback';
        $client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$redirect]])->assertCreated()->json('client_id');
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

        return ['error' => $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true)];
    }
}
