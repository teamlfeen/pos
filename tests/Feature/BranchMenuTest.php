<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductBranchPrice;
use App\Models\User;
use App\Services\BranchMenu;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** المنيو الإلكتروني لكل فرع (TAS-2947): الافتراضي، والتخصيص، والسعر، والساعات، والنسخ، والمعاينة، وأدوات المساعد */
class BranchMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $riyadh;

    private Branch $jeddah;

    private Category $grills;

    private Product $burger;

    private Product $kebab;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الفروع', 'owner_name' => 'سالم', 'email' => 'branches@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'branches@food.test')->first();
        $est = $this->owner->establishment_id;
        $this->riyadh = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est))->first()->branch;
        $this->riyadh->forceFill(['name' => 'فرع الرياض'])->save();
        $this->jeddah = tap($this->riyadh->replicate(['public_id']), fn ($b) => $b->forceFill(['name' => 'فرع جدة', 'code' => 'JED'])->save());
        $this->grills = Category::create(['establishment_id' => $est, 'name' => 'مشويات']);
        $this->actingAs($this->owner);
        $this->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post(route('products.store'), ['name' => 'كباب', 'sku' => 'K1', 'type' => 'service', 'unit' => 'حبة', 'price' => 40, 'is_active' => 1, 'category_id' => $this->grills->id])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $est, 'sku' => 'B1'])->first();
        $this->kebab = Product::where(['establishment_id' => $est, 'sku' => 'K1'])->first();
        $this->kebab->forceFill(['category_id' => $this->grills->id])->save();
        foreach ([$this->riyadh, $this->jeddah] as $b) {
            $this->put(route('menu-settings.update', $b), ['ordering' => ['pickup' => ['on' => 1, 'minutes' => 15]]])->assertSessionHasNoErrors();
        }
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function order(Branch $b, Product $p)
    {
        return $this->postJson(route('branch.menu.order', $b->fresh()->menu_token), ['method' => 'pickup', 'name' => 'نورة', 'phone' => '0551234567', 'items' => [['product_id' => $p->id, 'quantity' => 1]]]);
    }

    private function save(array $data)
    {
        return $this->actingAs($this->owner)->put(route('menu-settings.layout.save'), $data);
    }

    public function test_two_branches_with_different_menus_and_the_server_rejects_hidden_items(): void
    {
        // جدة منيو خاص بلا مشويات، والرياض يتبع الافتراضي
        $this->save(['branch' => $this->jeddah->id, 'mode' => 'custom', 'cats' => [], 'products' => [$this->burger->id, $this->kebab->id], 'hours' => ['on' => 0]])
            ->assertRedirect(route('menu-settings.layout', ['branch' => $this->jeddah->id]))->assertSessionHasNoErrors();
        auth()->logout();

        $this->get($this->riyadh->menuUrl())->assertOk()->assertSee('كباب')->assertSee('برجر لحم')->assertSee('data-branch-switch', false)->assertSee($this->jeddah->menuUrl());
        $this->get($this->jeddah->menuUrl())->assertOk()->assertDontSee('كباب')->assertDontSee('مشويات')->assertSee('برجر لحم');

        $this->order($this->jeddah, $this->kebab)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->order($this->jeddah, $this->burger)->assertCreated();
        $this->order($this->riyadh, $this->kebab)->assertCreated();
        $this->assertDatabaseHas('table_requests', ['branch_id' => $this->riyadh->id, 'service' => 'pickup']);
    }

    public function test_the_branch_name_shows_only_when_the_store_has_more_than_one_menu_branch(): void
    {
        // طلب حسن #45: المطبخ السحابي أو المتجر بفرع واحد لا يُكتب تحت اسمه «الفرع الرئيسي»
        $this->get($this->jeddah->menuUrl())->assertOk()->assertSee('فرع جدة')->assertSee('data-branch-switch', false);

        $this->jeddah->update(['is_active' => false]);
        $html = $this->get($this->riyadh->menuUrl())->assertOk()->assertDontSee('data-branch-switch', false)->getContent();
        $this->assertStringNotContainsString('>'.e(__($this->riyadh->name)).'<', $html);
    }

    public function test_default_menu_applies_to_following_branches_and_branch_price_and_order(): void
    {
        // الافتراضي يخفي البرجر ويقدّم المشويات
        $this->save(['branch' => 'default', 'cats' => [$this->grills->id], 'products' => [$this->kebab->id], 'order' => [$this->grills->id => 1], 'hours' => ['on' => 0]])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame([$this->burger->id], BranchMenu::for($this->jeddah->fresh())['hidden_products']);

        // فرع جدة يخصص: يعيد البرجر بسعر خاص 25
        $this->save(['branch' => $this->jeddah->id, 'mode' => 'custom', 'cats' => [$this->grills->id], 'products' => [$this->kebab->id, $this->burger->id], 'price' => [$this->burger->id => '25', $this->kebab->id => ''], 'hours' => ['on' => 0]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_branch_prices', ['branch_id' => $this->jeddah->id, 'product_id' => $this->burger->id, 'price' => 25]);
        $this->assertDatabaseMissing('product_branch_prices', ['branch_id' => $this->jeddah->id, 'product_id' => $this->kebab->id]);

        $menu = collect(app(\App\Services\TableRequests::class)->menu($this->jeddah->fresh()))->pluck('items')->flatten(1)->keyBy('id');
        $this->assertTrue($menu->has($this->burger->id));
        $this->assertNotEquals($menu[$this->kebab->id]['price'], $menu[$this->burger->id]['price']);
        // سعر الفرع يُقرأ فعلًا (مراجعة TAS-2947: كان المنيو العام يعرض السعر العام لأن branch_pricing لم يُفعَّل)
        $burger = $this->burger->fresh()->load('branchPrices');
        $this->assertTrue($burger->branch_pricing);
        $this->assertEquals(25, $burger->salePrice(null, $this->jeddah->id));
        $plain = collect(app(\App\Services\TableRequests::class)->menu($this->riyadh->fresh()))->pluck('items')->flatten(1)->keyBy('id');
        $this->assertEquals($plain[$this->kebab->id]['price'], $menu[$this->kebab->id]['price']);
        $this->assertFalse(collect(app(\App\Services\TableRequests::class)->menu($this->riyadh->fresh()))->pluck('items')->flatten(1)->contains('id', $this->burger->id));

        // صفحة الإعداد تعرض الحالتين، و«يتبع الافتراضي» يلغي التخصيص
        $this->get(route('menu-settings.layout', ['branch' => $this->jeddah->id]))->assertOk()->assertSee('منيو خاص بالفرع')->assertSee('مشويات')->assertSee('value="25.00"', false);
        $this->get(route('menu-settings.index', ['branch' => $this->jeddah->id]))->assertSee(route('menu-settings.layout', ['branch' => $this->jeddah->id]));
        $this->save(['branch' => $this->jeddah->id, 'mode' => 'default'])->assertSessionHasNoErrors();
        $this->assertNull($this->jeddah->fresh()->menu_layout);
    }

    public function test_hours_close_ordering_but_keep_the_menu_browsable(): void
    {
        $this->save(['branch' => $this->riyadh->id, 'mode' => 'custom', 'cats' => [$this->grills->id], 'products' => [$this->burger->id, $this->kebab->id],
            'hours' => ['on' => 1, 'from' => '18:00', 'to' => '02:00', 'days' => [4, 5]]])->assertSessionHasNoErrors();
        auth()->logout();
        $b = $this->riyadh->fresh();
        $tz = config('app.display_timezone');
        // الخميس 20:00 مفتوح، والجمعة 01:00 (بعد منتصف ليل الخميس) مفتوح، والسبت 01:00 (ليل الجمعة) مفتوح، والأحد 20:00 مغلق
        $this->assertTrue(BranchMenu::openNow($b, Carbon::parse('2026-12-03 20:00', $tz)));
        $this->assertTrue(BranchMenu::openNow($b, Carbon::parse('2026-12-04 01:00', $tz)));
        $this->assertTrue(BranchMenu::openNow($b, Carbon::parse('2026-12-05 01:00', $tz)));
        $this->assertFalse(BranchMenu::openNow($b, Carbon::parse('2026-12-06 20:00', $tz)));
        $this->assertFalse(BranchMenu::openNow($b, Carbon::parse('2026-12-03 03:00', $tz)), 'الخميس فجرًا = ليل الأربعاء، والأربعاء ليس من الأيام');

        Carbon::setTestNow(Carbon::parse('2026-12-06 20:00', $tz));
        $this->get($b->menuUrl())->assertOk()->assertSee('data-menu-closed', false)->assertSee("من\u{00A0}18:00\u{00A0}إلى\u{00A0}02:00", false)->assertSee('كباب');
        $this->order($b, $this->burger)->assertUnprocessable()->assertJsonValidationErrors('items');
        Carbon::setTestNow(Carbon::parse('2026-12-03 20:00', $tz));
        $this->order($b, $this->burger)->assertCreated();
        Carbon::setTestNow();

        $this->save(['branch' => $this->riyadh->id, 'mode' => 'custom', 'hours' => ['on' => 1, 'from' => '10:00', 'to' => '10:00', 'days' => []]])->assertSessionHasErrors(['hours.to', 'hours.days']);
    }

    public function test_copy_and_preview(): void
    {
        $this->save(['branch' => $this->jeddah->id, 'mode' => 'custom', 'cats' => [], 'products' => [$this->burger->id], 'price' => [$this->burger->id => '22'], 'hours' => ['on' => 0]])->assertSessionHasNoErrors();

        $this->post(route('menu-settings.layout.copy'), ['from' => $this->jeddah->id, 'to' => $this->riyadh->id])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame([$this->grills->id], BranchMenu::for($this->riyadh->fresh())['hidden_categories']);
        $this->assertEquals(22, ProductBranchPrice::where(['branch_id' => $this->riyadh->id, 'product_id' => $this->burger->id])->value('price'));
        $this->post(route('menu-settings.layout.copy'), ['from' => 'default', 'to' => 'default'])->assertSessionHasErrors('to');

        // المعاينة تعرض الإعداد المرسل دون حفظه ولا طلب منها
        $this->post(route('menu-settings.layout.preview'), ['branch' => $this->jeddah->id, 'mode' => 'custom', 'cats' => [$this->grills->id], 'products' => [$this->kebab->id], 'hours' => ['on' => 0]])
            ->assertOk()->assertSee('data-menu-preview', false)->assertSee('كباب')->assertDontSee('برجر لحم');
        $this->assertSame([$this->grills->id], BranchMenu::for($this->jeddah->fresh())['hidden_categories']);
        // زر «معاينة» يرسل نموذج الحفظ نفسه (_method=PUT): كان 405 (مراجعة TAS-2947)
        $this->put(route('menu-settings.layout.preview'), ['branch' => $this->jeddah->id, 'mode' => 'custom', 'cats' => [$this->grills->id], 'products' => [$this->kebab->id], 'hours' => ['on' => 0]])
            ->assertOk()->assertSee('data-menu-preview', false);

        // مستخدم من منشأة أخرى لا يصل إلى فروعها
        $other = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($other)->put(route('menu-settings.layout.save'), ['branch' => $this->jeddah->id, 'mode' => 'default'])->assertNotFound();
    }

    public function test_assistant_reads_and_updates_branch_menus(): void
    {
        $token = $this->connect(['products.read', 'products.order']);
        $get = $this->ok($token, 'get_branch_menu');
        $this->assertSame('default', $get['branch']);
        $this->assertCount(2, $get['branches']);

        $dry = $this->ok($token, 'update_branch_menu', ['branch' => $this->jeddah->public_id, 'hidden_categories' => [$this->grills->public_id], 'dry_run' => true]);
        $this->assertSame([$this->grills->public_id], $dry['layout']['hidden_categories']);
        $this->assertNull($this->jeddah->fresh()->menu_layout);

        $this->ok($token, 'update_branch_menu', ['branch' => $this->jeddah->public_id, 'hidden_categories' => [$this->grills->public_id], 'hours' => ['on' => true, 'from' => '12:00', 'to' => '23:00', 'days' => [0, 1, 2, 3, 4]]]);
        $l = BranchMenu::for($this->jeddah->fresh());
        $this->assertSame([[$this->grills->id], true, '12:00'], [$l['hidden_categories'], $l['hours']['on'], $l['hours']['from']]);
        // فترتان في اليوم، والمتداخلتان مرفوضتان، ومن/إلى وحدهما يعيدانها فترة واحدة
        $two = [['from' => '18:00', 'to' => '23:00'], ['from' => '12:00', 'to' => '15:00']];
        $this->ok($token, 'update_branch_menu', ['branch' => $this->jeddah->public_id, 'hours' => ['periods' => $two]]);
        $this->assertSame([$two[1], $two[0]], BranchMenu::for($this->jeddah->fresh())['hours']['periods']);
        $this->assertTrue($this->tool($token, 'update_branch_menu', ['branch' => $this->jeddah->public_id, 'hours' => ['periods' => [['from' => '12:00', 'to' => '16:00'], ['from' => '15:00', 'to' => '20:00']]]])['error']);
        $this->ok($token, 'update_branch_menu', ['branch' => $this->jeddah->public_id, 'hours' => ['from' => '10:00', 'to' => '22:00']]);
        $this->assertSame([['from' => '10:00', 'to' => '22:00']], BranchMenu::for($this->jeddah->fresh())['hours']['periods']);

        $read = $this->ok($token, 'get_branch_menu', ['branch' => $this->jeddah->public_id]);
        $this->assertTrue($read['branch']['custom']);
        $this->assertFalse(collect($read['menu'])->pluck('items')->flatten(1)->contains('id', $this->kebab->public_id));

        $this->assertTrue($this->tool($token, 'update_branch_menu', ['branch' => $this->jeddah->public_id, 'hidden_categories' => ['nope']])['error']);
        $this->ok($token, 'update_branch_menu', ['branch' => $this->jeddah->public_id, 'follow_default' => true]);
        $this->assertNull($this->jeddah->fresh()->menu_layout);

        // مواعيد الطلب المجدول (TAS-3639): مواعيد محددة بإقفالها، والمعاينة لا تحفظ
        $times = [['time' => '18:00', 'name' => 'المغرب', 'cutoff' => '15:00'], ['time' => '13:00', 'cutoff' => '11:00']];
        $dry = $this->ok($token, 'update_branch_menu', ['branch' => $this->jeddah->public_id, 'schedule' => ['mode' => 'fixed', 'times' => $times], 'dry_run' => true]);
        $this->assertSame(['fixed', '13:00'], [$dry['schedule']['mode'], $dry['schedule']['times'][0]['time']]);
        $this->assertSame('slots', \App\Services\MenuOrdering::schedule($this->jeddah->fresh())['mode']);
        $this->ok($token, 'update_branch_menu', ['branch' => $this->jeddah->public_id, 'schedule' => ['mode' => 'fixed', 'times' => $times]]);
        $this->assertSame('المغرب', $this->ok($token, 'get_branch_menu', ['branch' => $this->jeddah->public_id])['schedule']['times'][1]['name']);
        $this->assertTrue($this->tool($token, 'update_branch_menu', ['branch' => $this->jeddah->public_id, 'schedule' => ['mode' => 'fixed', 'times' => []]])['error']);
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
        $this->assertFalse($r['error'], $name.': '.$r['raw']);

        return $r['data'];
    }
}
