<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StorePage;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\StoreThemes;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * اصنع طلبك (TAS-4258، فكرة ريل «اسحب المفضلة إلى العلبة»): قسم فيه رف منتجات ووعاء يختار التاجر شكله (علبة بخانات، أو طبق، أو كيس)
 * وعرض للمجموع (آلة كاشير، أو فاتورة، أو شريط)، ويضيف العميل الوعاء كله إلى السلة بملاحظة باسم القسم تصل إلى الطلب.
 */
class StoreOrderBuilderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'box-shop', 'name' => 'متجر العلب', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
    }

    /** @return Collection<int, Product> منتجات بسيطة بسعر تُضاف مباشرة */
    private function products(int $n = 3): Collection
    {
        return OnlineOrderService::catalogQuery($this->store)->whereNull('parent_id')->where('price', '>', 0)->whereDoesntHave('variants')->whereDoesntHave('modifierGroups')->orderBy('id')->limit($n)->get();
    }

    private function page(array $blocks): StorePage
    {
        $page = $this->store->pages()->firstOrCreate(['slug' => 'box'], ['title' => 'العلبة', 'is_active' => true]);
        $this->actingAs($this->owner)->put(route('online-stores.pages.update', [$this->store, $page]), ['title' => 'العلبة', 'is_active' => 1, 'blocks' => json_encode($blocks)])->assertRedirect();

        return $page->refresh();
    }

    private function builder(array $more = []): array
    {
        return $more + ['type' => 'builder', 'title' => 'اصنع علبتك', 'text' => 'اختر ست قطع', 'source' => 'picked', 'products' => $this->products()->pluck('public_id')->all()];
    }

    public function test_builder_is_saved_normalised(): void
    {
        $ids = $this->products()->pluck('public_id')->all();
        $b = $this->page([['type' => 'builder', 'title' => 'اصنع علبتك', 'source' => 'picked', 'products' => [...$ids, 'bad id!', 5], 'shape' => 'cube', 'till' => 'abacus', 'fill' => 'maybe', 'slots' => 7]])->blocks[0];
        $this->assertSame(['picked', $ids, 'box', 'register', 'full', 6, 'center'], [$b['source'], $b['products'], $b['shape'], $b['till'], $b['fill'], $b['slots'], $b['style']['align']]);

        $b = $this->page([$this->builder(['shape' => 'bag', 'till' => 'receipt', 'fill' => 'any', 'slots' => '12', 'button' => 'أضف كيسي', 'button_en' => 'Add my bag'])])->blocks[0];
        $this->assertSame(['bag', 'receipt', 'any', 12, 'أضف كيسي', 'Add my bag'], [$b['shape'], $b['till'], $b['fill'], $b['slots'], $b['button'], $b['button_en']]);
    }

    public function test_shelf_box_and_register_render_with_the_box_note(): void
    {
        $ps = $this->products();
        $html = $this->get($this->page([$this->builder()])->url($this->store))->assertOk()
            ->assertSee('data-builder=', false)->assertSee('data-slots="6"', false)->assertSee('data-fill="full"', false)->assertSee('class="bk-box grid', false)->assertSee('class="bk-reg-screen"', false)
            ->assertSee('data-note="'.e(__('ضمن «:name»', ['name' => 'اصنع علبتك'])).'"', false)->assertSee(__('أضف العلبة إلى السلة'))->assertSee('window.storeBuilder', false)->getContent();
        foreach ($ps as $p) {
            $this->assertStringContainsString('data-bk-item="'.$p->id.'" data-name="'.e($p->name).'"', $html); // رقم المنتج نفسه الذي تضيف به السلة
        }
        $this->assertSame(6, substr_count($html, 'data-bk-slot aria-label'));
        $this->assertSame(1, substr_count($html, 'window.storeBuilder ??='));
    }

    public function test_each_shape_and_total_display_has_its_own_look(): void
    {
        $html = $this->get($this->page([$this->builder(['shape' => 'plate', 'slots' => 4, 'till' => 'receipt'])])->url($this->store))->assertOk()
            ->assertSee('class="bk-plate"', false)->assertSee('<div data-bk-lines>', false)->assertSee(__('أضف الطبق إلى السلة'))->assertDontSee('class="bk-reg-screen"', false)->getContent();
        $this->assertStringContainsString('--s:30%;--x:50%;--y:22%', $html); // الخانة الأولى أعلى الطبق، والبقية على محيطه
        $this->assertSame(4, substr_count($html, 'data-bk-slot aria-label'));

        $this->get($this->page([$this->builder(['shape' => 'bag', 'slots' => 9, 'till' => 'bar', 'fill' => 'any'])])->url($this->store))->assertOk()
            ->assertSee('class="bk-bag-body"', false)->assertSee('data-bk-bar></div>', false)->assertSee(__('أضف الكيس إلى السلة'))->assertSee(__('أضف منتجًا واحدًا أو أكثر (حتى :n).', ['n' => 9]))->assertDontSee('<div data-bk-lines>', false);
    }

    /** TAS-4282 (ريل متجر الكوكيز): فاترينة تنزلق فوق الوعاء، وعلبة هدية بغطاء، وبرطمان زجاجي — والأقسام القديمة تبقى بترتيبها */
    public function test_display_case_with_gift_box_and_jar(): void
    {
        $old = $this->page([$this->builder()])->blocks[0];
        $this->assertSame('side', $old['stage']);
        $this->get($this->page([$this->builder()])->url($this->store))->assertOk()->assertSee('data-stage="side"', false)->assertDontSee('class="bk-case"', false)->assertSee('class="bk-box grid', false);

        $b = $this->page([$this->builder(['stage' => 'counter', 'shape' => 'gift'])])->blocks[0];
        $this->assertSame(['counter', 'gift'], [$b['stage'], $b['shape']]);
        $this->assertSame('side', $this->page([$this->builder(['stage' => 'tower'])])->blocks[0]['stage']);

        $ps = $this->products();
        $html = $this->get($this->page([$this->builder(['stage' => 'counter', 'shape' => 'gift'])])->url($this->store))->assertOk()
            ->assertSee('data-stage="counter"', false)->assertSee('class="bk-case"', false)->assertSee('data-bk-drift', false)->assertSee('data-bk-nav="1"', false)
            ->assertSee('class="bk-gift"', false)->assertSee('class="bk-gift-cover"', false)->assertSee(__('أضف العلبة إلى السلة'))->assertSee(__('اسحب ما تحب إلى العلبة، أو اضغط عليه.'))->getContent();
        foreach ($ps as $p) {
            $this->assertStringContainsString('data-bk-item="'.$p->id.'" data-name="'.e($p->name).'"', $html);
        }
        $this->assertSame($ps->count(), substr_count($html, 'class="bk-dish-tag"'));
        $this->assertSame(6, substr_count($html, 'data-bk-slot aria-label'));

        $this->get($this->page([$this->builder(['stage' => 'counter', 'shape' => 'jar', 'slots' => 8, 'till' => 'receipt'])])->url($this->store))->assertOk()
            ->assertSee('class="bk-jar-body"', false)->assertSee(__('أضف البرطمان إلى السلة'))->assertSee(__('اسحب ما تحب إلى البرطمان، أو اضغط عليه.'))->assertSee('<div data-bk-lines>', false);

        $en = json_decode(file_get_contents(lang_path('en.json')), true);
        foreach (['علبة هدية مجسّمة بغطاء', 'برطمان زجاجي يمتلئ', 'فاترينة عرض متحركة فوق الوعاء', 'المنتجات بجانب الوعاء', 'ترتيب القسم', 'أضف البرطمان إلى السلة', 'امتلأ البرطمان', 'أُضيف البرطمان إلى السلة', 'البرطمان جاهز'] as $k) {
            $this->assertArrayHasKey($k, $en, $k);
        }
    }

    /** سير المخبز وعلبة الكوكيز (TAS-4283) */
    public function test_bakery_conveyor_with_cookie_box(): void
    {
        $b = $this->page([$this->builder(['stage' => 'belt', 'shape' => 'cookie'])])->blocks[0];
        $this->assertSame(['belt', 'cookie'], [$b['stage'], $b['shape']]);

        $ps = $this->products();
        $html = $this->get($this->page([$this->builder(['stage' => 'belt', 'shape' => 'cookie'])])->url($this->store))->assertOk()
            ->assertSee('data-stage="counter"', false)->assertSee('data-bk-belt', false)->assertSee('data-bk-run', false)->assertSee('class="bk-belt-band"', false)->assertDontSee('class="bk-case"', false)
            ->assertSee('class="bk-ck"', false)->assertSee('class="bk-ck-lid"', false)->assertSee(__('أضف العلبة إلى السلة'))->assertSee(__('العلبة جاهزة'))->getContent();
        foreach ($ps as $p) {
            $this->assertStringContainsString('data-bk-item="'.$p->id.'" data-name="'.e($p->name).'"', $html);
        }
        // بطاقة ورقية لكل منتج (النسخ التي تكمل حلقة السير تُضاف في المتصفح)، وخانة بورقة زبدة مائلة لكل موضع
        $this->assertSame($ps->count(), substr_count($html, 'class="bk-cookie-tag"'));
        $this->assertSame(6, substr_count($html, 'data-bk-slot aria-label'));
        $this->assertStringContainsString('style="--r:4deg;--t:', $html);

        $en = json_decode(file_get_contents(lang_path('en.json')), true);
        foreach (['علبة كوكيز بفواصل وغطاء شفاف', 'سير مخبز يدور فوق الوعاء', 'اصنع علبتك'] as $k) {
            $this->assertArrayHasKey($k, $en, $k);
        }
    }

    public function test_products_with_required_choices_stay_off_the_shelf_and_an_empty_builder_is_hidden(): void
    {
        $simple = $this->products(1)->first();
        $parent = OnlineOrderService::catalogQuery($this->store)->whereNull('parent_id')->whereHas('variants')->first();
        $page = $this->page([$this->builder(['products' => array_values(array_filter([$simple->public_id, $parent?->public_id]))])]);
        $html = $this->get($page->url($this->store))->assertOk()->getContent();
        $this->assertSame(1, preg_match_all('/data-bk-item="\d/', $html));
        if ($parent) {
            $this->assertStringNotContainsString('data-name="'.e($parent->name).'"', $html);
        }

        // بلا منتج يُضاف: يختفي للزوار، ويظهر في المعاينة بتنبيه
        $page = $this->page([$this->builder(['products' => ['ZZZZZZZZZZZZ']]), ['type' => 'rich', 'text' => 'نص']]);
        $this->get($page->url($this->store))->assertOk()->assertDontSee('data-builder=', false)->assertDontSee(__('اختر منتجات تُضاف مباشرة (بلا خيارات إجبارية) لتظهر على الرف.'));
        $this->actingAs($this->owner)->post(route('online-stores.pages.preview', $this->store), ['blocks' => json_encode($page->blocks), 'title' => 'x'])
            ->assertOk()->assertSee(__('اختر منتجات تُضاف مباشرة (بلا خيارات إجبارية) لتظهر على الرف.'));
    }

    public function test_the_box_reaches_the_order_with_its_note(): void
    {
        [$a, $b] = $this->products(2)->all();
        // رصيد البيانات التجريبية عشوائي وقد يقل عن كمية العلبة، فنثبّته في موقع المتجر
        foreach ([$a, $b] as $p) {
            $p->locations()->syncWithoutDetaching([$this->store->location_id => ['quantity' => 50]]);
        }
        $note = __('ضمن «:name»', ['name' => 'اصنع علبتك']);
        // ما يرسله زر «أضف العلبة إلى السلة»: سطر لكل منتج بكميته في العلبة، وملاحظته اسم القسم
        $res = $this->postJson(route('store.order', $this->store->slug), ['name' => 'سارة', 'phone' => '0551112233', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => [
            ['product_id' => $a->id, 'quantity' => 4, 'key' => $a->id.'~box', 'note' => $note], ['product_id' => $b->id, 'quantity' => 2, 'key' => $b->id.'~box', 'note' => $note],
        ]])->assertCreated();
        $order = OnlineOrder::where('number', $res->json('number'))->firstOrFail();
        $this->assertEqualsCanonicalizing([[$a->id, 4.0, $note], [$b->id, 2.0, $note]], $order->items->map(fn ($i) => [$i->product_id, (float) $i->quantity, $i->note])->all());
    }

    public function test_builder_on_the_home_page_from_the_visual_editor(): void
    {
        $this->assertContains('builder', StoreThemes::BLOCK_TYPES);
        $block = StoreThemes::block($this->builder(['shape' => 'plate']));
        $this->assertSame(['builder', 'plate'], [$block['type'], $block['shape']]);
        $sections = $this->store->designed()['sections'];
        $sections[] = ['key' => 'b:'.$block['id'], 'on' => true, 'block' => $block];
        $this->store->update(['design' => ['sections' => $sections] + ($this->store->design ?? [])]);
        $this->get('/s/box-shop')->assertOk()->assertSee('data-builder=', false)->assertSee('class="bk-plate"', false);

        // المحرران يعرضان القسم وخياراته، والإنجليزية مترجمة
        $pg = $this->store->pages()->create(['slug' => 'b', 'title' => 'ب', 'is_active' => true]);
        $this->actingAs($this->owner)->get(route('online-stores.pages.edit', [$this->store, $pg]))->assertOk()->assertSee('"tills":', false)->assertSee('"stages":', false)->assertSee('builder: [', false);
        $this->actingAs($this->owner)->get(route('online-stores.editor', $this->store))->assertOk()->assertSee('builder: [', false);
        $en = json_decode(file_get_contents(lang_path('en.json')), true);
        foreach (['اصنع طلبك', 'علبة بخانات', 'آلة كاشير', 'فاتورة تُطبع', 'حين تمتلئ الخانات كلها', 'أضف العلبة إلى السلة', 'ضمن «:name»', 'اسحب ما تحب إلى العلبة، أو اضغط عليه.'] as $k) {
            $this->assertArrayHasKey($k, $en, $k);
        }
    }
}
