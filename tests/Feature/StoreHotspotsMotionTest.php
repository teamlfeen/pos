<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StorePage;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\StorePageBlocks;
use App\Services\StoreThemes;
use App\Support\StoreMotion;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * واجهة المتجر التفاعلية (TAS-4256): قسم «صورة تفاعلية» بنقاط منتجات يُضاف منها المنتج إلى السلة، والعنوان المتحرك،
 * وظهور الأقسام مع التمرير، والمؤشر المخصص وعدّاد الأقسام لسطح المكتب.
 */
class StoreHotspotsMotionTest extends TestCase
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
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'spots-shop', 'name' => 'متجر النقاط', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
    }

    private function image(): string
    {
        return $this->actingAs($this->owner)->post(route('online-stores.pages.image', $this->store), ['image' => UploadedFile::fake()->image('look.jpg', 1200, 800)])->assertOk()->json('path');
    }

    private function product(): Product
    {
        return OnlineOrderService::catalogQuery($this->store)->whereNull('parent_id')->where('price', '>', 0)->whereDoesntHave('variants')->orderBy('id')->firstOrFail();
    }

    private function page(array $blocks): StorePage
    {
        $page = $this->store->pages()->firstOrCreate(['slug' => 'look'], ['title' => 'الإطلالة', 'is_active' => true]);
        $this->actingAs($this->owner)->put(route('online-stores.pages.update', [$this->store, $page]), ['title' => 'الإطلالة', 'is_active' => 1, 'blocks' => json_encode($blocks)])->assertRedirect();

        return $page->refresh();
    }

    public function test_hotspots_are_saved_normalised(): void
    {
        $img = $this->image();
        $p = $this->product();
        $page = $this->page([[
            'type' => 'hotspots', 'title' => 'تسوّق الإطلالة', 'image' => $img, 'list' => 'sideways',
            'items' => [
                ['x' => 30.456, 'y' => 40, 'product' => $p->public_id, 'text' => 'قطعة الموسم'],
                ['x' => -20, 'y' => 250, 'title' => 'الخامة', 'text' => 'قطن مصري', 'link' => 'javascript:alert(1)'],
                ['x' => 'abc', 'y' => null, 'title' => 'في المنتصف', 'link' => '/products'],
                ['x' => 10, 'y' => 10], // بلا منتج ولا عنوان: تسقط
            ],
        ]]);

        $b = $page->blocks[0];
        $this->assertSame(['hotspots', $img, 'side'], [$b['type'], $b['image'], $b['list']]);
        $this->assertCount(3, $b['items']);
        $this->assertEquals([30.5, 40, $p->public_id], [$b['items'][0]['x'], $b['items'][0]['y'], $b['items'][0]['product']]);
        $this->assertEquals([2, 98, null], [$b['items'][1]['x'], $b['items'][1]['y'], $b['items'][1]['link']]); // الموضع داخل الصورة، والرابط الخطر يسقط
        $this->assertEquals([50, 50, '/products'], [$b['items'][2]['x'], $b['items'][2]['y'], $b['items'][2]['link']]);
        $this->assertContains($img, StorePageBlocks::imagesIn($page->blocks)); // صورته لا تُحذف مع الصور غير المستعملة
    }

    public function test_customer_adds_the_spot_product_to_the_cart_from_the_card(): void
    {
        $p = $this->product();
        $page = $this->page([[
            'type' => 'hotspots', 'title' => 'تسوّق الإطلالة', 'image' => $this->image(), 'list' => 'below',
            'items' => [['x' => 25, 'y' => 30, 'product' => $p->public_id, 'text' => 'قطعة الموسم'], ['x' => 70, 'y' => 80, 'title' => 'الخامة', 'text' => 'قطن مصري', 'link' => '/products'],
                ['x' => 50, 'y' => 50, 'product' => 'ZZZZZZZZZZZZ']], // منتج غير موجود بلا عنوان: لا تظهر نقطته
        ]]);

        $html = $this->get($page->url($this->store))->assertOk()
            ->assertSee('data-hotspots', false)->assertSee($p->name)->assertSee('قطعة الموسم')->assertSee('الخامة')->assertSee('قطن مصري')
            ->assertSee('data-add="'.$p->id.'"', false)->assertSee(__('اكتشف المزيد'))->getContent();
        $this->assertSame(2, preg_match_all('/data-hs-dot="\d/', $html));
        $this->assertSame(2, substr_count($html, 'data-hs-row="'));
        $this->assertStringContainsString('left:25%;top:30%', $html);
        // البطاقة تفتح نحو داخل الصورة: النقطة اليسرى العليا يمينها وتحتها، واليمنى السفلى يسارها وفوقها
        $this->assertMatchesRegularExpression('/data-h="l" data-v="t" data-hs-card="0"/', $html);
        $this->assertMatchesRegularExpression('/data-h="r" data-v="b" data-hs-card="1"/', $html);
        $this->assertStringContainsString('window.storeHotspots', $html); // الزر نفسه data-add الذي تضيف به بطاقات المتجر إلى السلة
    }

    public function test_hotspots_without_image_or_spots_are_hidden_from_visitors_and_hinted_in_preview(): void
    {
        $page = $this->page([['type' => 'hotspots', 'title' => 'بلا صورة', 'items' => [['title' => 'نقطة']]], ['type' => 'rich', 'text' => 'نص']]);
        $this->get($page->url($this->store))->assertOk()->assertDontSee('data-hotspots>', false)->assertDontSee(__('ارفع صورة القسم، ثم انقر عليها لتضع النقاط.'));

        $this->actingAs($this->owner)->post(route('online-stores.pages.preview', $this->store), ['blocks' => json_encode($page->blocks), 'title' => 'x'])
            ->assertOk()->assertSee(__('ارفع صورة القسم، ثم انقر عليها لتضع النقاط.'));
    }

    public function test_hotspots_on_the_home_page_from_the_visual_editor(): void
    {
        $p = $this->product();
        $this->assertContains('hotspots', StoreThemes::BLOCK_TYPES);
        $block = StoreThemes::block(['type' => 'hotspots', 'image' => $this->image(), 'items' => [['x' => 40, 'y' => 60, 'product' => $p->public_id]]]);
        $this->assertSame('hotspots', $block['type']);

        $design = $this->store->design ?? [];
        $sections = $this->store->designed()['sections'];
        $sections[] = ['key' => 'b:'.$block['id'], 'on' => true, 'block' => $block];
        $this->store->update(['design' => ['sections' => $sections] + $design]);
        $this->get('/s/spots-shop')->assertOk()->assertSee('data-hotspots', false)->assertSee('data-add="'.$p->id.'"', false);

        // المحرران يعرضان القسم وحقل النقاط
        $pg = $this->store->pages()->create(['slug' => 'b', 'title' => 'ب', 'is_active' => true]);
        $this->actingAs($this->owner)->get(route('online-stores.pages.edit', [$this->store, $pg]))->assertOk()->assertSee(__('صورة تفاعلية'))->assertSee('data-spots-pad', false);
        $this->actingAs($this->owner)->get(route('online-stores.editor', $this->store))->assertOk()->assertSee('BF.spot(', false)->assertSee('data-identity-motion', false);
    }

    public function test_animated_titles_render_each_motion_and_stay_readable(): void
    {
        $this->assertSame('عرض &amp; خصم', (string) StoreMotion::title('عرض & خصم'));
        $rise = (string) StoreMotion::title('قهوة مختصة طازجة', 'rise');
        $this->assertSame(3, substr_count($rise, 'class="anim-w"'));
        $this->assertStringContainsString('style="--i:2"', $rise);
        $type = (string) StoreMotion::title('نكتب لك', 'type');
        $this->assertStringContainsString('data-anim="type" data-text="نكتب لك"', $type);
        $this->assertStringContainsString('<span class="sr-only">نكتب لك</span>', $type);
        $rot = (string) StoreMotion::title('نصنع لك', 'rotate', "قهوة، حلويات\nهدايا");
        $this->assertStringContainsString('data-anim="rotate"', $rot);
        $this->assertStringContainsString('<span class="sr-only">نصنع لك قهوة، حلويات، هدايا</span>', $rot); // قارئ الشاشة يقرأ الكلمات كلها مرة واحدة
        $this->assertSame(['قهوة', 'حلويات', 'هدايا'], StoreMotion::words('قهوة، حلويات | هدايا'));
        // التبديل بلا كلمات يصير ظهورًا بالتتابع
        $this->assertStringContainsString('data-anim="rise"', (string) StoreMotion::title('نصنع لك', 'rotate', ''));

        $page = $this->page([['type' => 'hero', 'title' => 'نصنع لك', 'title_en' => 'We make', 'words' => 'قهوة، حلويات', 'words_en' => 'coffee, sweets', 'style' => ['anim' => 'rotate']],
            ['type' => 'divider', 'style' => ['anim' => 'rise']]]);
        $this->assertSame(['rotate', 'none'], [$page->blocks[0]['style']['anim'], $page->blocks[1]['style']['anim']]); // الفاصل بلا عنوان فلا حركة له
        $this->get($page->url($this->store))->assertOk()->assertSee('data-anim="rotate"', false)->assertSee('حلويات');
        $this->followingRedirects()->get($page->url($this->store).'?lang=en')->assertOk()->assertSee('sweets');
    }

    public function test_banner_title_motion_is_saved_from_the_hero_design(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => 'general', 'intro_form' => 1, 'intro' => [
            'show' => 'always', 'title' => 'متجر النقاط الأسطوري', 'anim' => 'rise', 'words' => 'x', 'cta_on' => 1, 'align' => 'start', 'valign' => 'center', 'height' => 'auto', 'title_size' => 'md', 'overlay' => 40,
        ]])->assertSessionHasNoErrors();
        $intro = $this->store->fresh()->designed()['intro'];
        $this->assertSame(['rise', 'x'], [$intro['anim'], $intro['words']]);
        $this->get('/s/spots-shop')->assertOk()->assertSee('data-anim="rise"', false)->assertSee('class="anim-w" style="--i:2"', false);

        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => 'general', 'intro_form' => 1, 'intro' => ['anim' => 'fly']])->assertSessionHasErrors('intro.anim');
    }

    public function test_reveal_cursor_and_counter_are_store_wide_options_off_by_default(): void
    {
        $style = $this->store->designed()['style'];
        $this->assertSame(['off', 'off', 'off'], [$style['reveal'], $style['cursor'], $style['counter']]);
        $html = $this->get('/s/spots-shop')->assertOk()->assertSee('window.storeMotion', false)->getContent();
        $this->assertStringNotContainsString("'mo-on', 'mo-", $html); // المتاجر القائمة لا تتحرك أقسامها
        $this->assertStringNotContainsString('data-mo-counter', $html);
        $this->assertStringNotContainsString('.mo-cursor {', $html);

        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => 'general', 'style_form' => 1,
            'style' => ['scale' => 'md', 'heading' => 'md', 'reveal' => 'rise', 'cursor' => 'ring', 'counter' => 'on']])->assertSessionHasNoErrors();
        $style = $this->store->fresh()->designed()['style'];
        $this->assertSame(['rise', 'ring', 'on'], [$style['reveal'], $style['cursor'], $style['counter']]);
        $this->get('/s/spots-shop')->assertOk()->assertSee("'mo-on', 'mo-rise'", false)->assertSee('prefers-reduced-motion: no-preference', false)
            ->assertSee('data-mo-counter', false)->assertSee('.mo-cursor {', false)
            // العدّاد لا يغطي المحتوى: الهامش يتسع على الجانبين معًا حين يظهر
            ->assertSee("html.classList.add('mo-ctr')", false)->assertSee('html.mo-ctr .lg\\:px-8:not(.rounded-xl) { padding-inline: 4.5rem }', false);

        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => 'general', 'style_form' => 1, 'style' => ['reveal' => 'spin']])->assertSessionHasErrors('style.reveal');

        // الخيارات في تبويب «الأسلوب» من تصميم المتجر
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'general', 'tab' => 'style']))->assertOk()->assertSee('name="style[reveal]"', false)->assertSee('name="style[counter]"', false);
    }

    private function frames(int $n): array
    {
        $files = array_map(fn ($i) => UploadedFile::fake()->image("f{$i}.jpg", 640, 360), range(1, $n));

        return $this->actingAs($this->owner)->post(route('online-stores.pages.frames', $this->store), ['frames' => $files])->assertOk()->json('paths');
    }

    public function test_scene_stages_carry_a_product_card_with_add_to_cart(): void
    {
        // طلب حسن: المنتجات فوق المشهد، فلكل مرحلة منتج تظهر بطاقته بسعره وعلامته وزر الإضافة إلى السلة مع مرحلتها
        $p = $this->product();
        $page = $this->page([[
            'type' => 'scene', 'title' => 'من الرف إلى فنجانك', 'text' => 'كل فنجان يبدأ بحبة.', 'ticker' => 'قهوة مختصة', 'ticker_en' => 'Specialty coffee', 'frames' => $this->frames(3),
            'items' => [['title' => 'خذ كيسك', 'product' => $p->public_id], ['title' => 'طحن في لحظته', 'product' => 'bad id!'], ['product' => 'ZZZZZZZZZZZZ'], ['text' => 'نص بلا عنوان']],
        ]]);

        $items = $page->blocks[0]['items'];
        $this->assertSame([$p->public_id, null, 'ZZZZZZZZZZZZ', null], array_column($items, 'product')); // المعرّف غير الصالح يسقط، والمرحلة تبقى بعنوانها أو نصها
        $this->assertSame('قهوة مختصة', $page->blocks[0]['ticker']);

        $html = $this->get($page->url($this->store))->assertOk()
            ->assertSee('scene-bleed', false)->assertSee('data-scene-media', false)->assertSee('data-scene-ticker', false)->assertSee('قهوة مختصة')
            ->assertSee('data-scene-prod="1"', false)->assertSee($p->name)->assertSee('data-add="'.$p->id.'"', false)->getContent();
        // منتج غير موجود في الكتالوج لا يظهر له شيء، ومرحلته باقية
        $this->assertSame(1, substr_count($html, 'data-scene-prod="'));
        $this->assertSame(5, substr_count($html, 'data-scene-step>'));
        // كلمات العنوان تصعد بالتتابع، والعدّاد بعدد المراحل
        $this->assertStringContainsString('<span class="sw"><span style="--i:1">الرف</span></span>', $html);
        $this->assertSame(5, substr_count($html, 'data-scene-dot>'));
        $this->assertStringContainsString('>05</span>', $html);
        $this->followingRedirects()->get($page->url($this->store).'?lang=en')->assertOk()->assertSee('Specialty coffee');
    }

    public function test_a_stage_with_several_products_shows_tilted_cards_with_their_cart_count(): void
    {
        // طلب حسن #13 و#15: أنواع البن بطاقات مائلة، وعدد المنتج في السلة على زره، والمنتج أسفل المشهد في الجوال
        [$a, $b, $c] = OnlineOrderService::catalogQuery($this->store)->whereNull('parent_id')->where('price', '>', 0)->whereDoesntHave('variants')->orderBy('id')->limit(3)->get()->all();
        $page = $this->page([[
            'type' => 'scene', 'title' => 'من الرف', 'frames' => $this->frames(3),
            'items' => [['title' => 'اختر بنّك', 'product' => $a->public_id, 'more' => [$b->public_id, $c->public_id, $a->public_id, 'bad id!', 'ZZZZZZZZZZZZ', 'YYYYYYYYYYYY']], ['title' => 'منتج واحد', 'product' => $b->public_id]],
        ]]);
        $items = $page->blocks[0]['items'];
        $this->assertSame([$b->public_id, $c->public_id, 'ZZZZZZZZZZZZ'], $items[0]['more']); // بلا تكرار المنتج الأساسي ولا معرّف غير صالح، وحتى 3
        $this->assertSame([], $items[1]['more']);

        $html = $this->get($page->url($this->store))->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, 'class="scene-fan-card')); // المنتج غير الموجود في الكتالوج يسقط
        $this->assertStringContainsString('--r:-7deg;--y:12px;--d:0ms', $html);
        $this->assertStringContainsString('--r:7deg;--y:12px;--d:180ms', $html);
        foreach ([$a, $b, $c] as $p) {
            // بعد الإضافة: حذف أو إنقاص، والعدد، وزيادة
            $this->assertStringContainsString('data-stepper="'.$p->id.'"', $html);
            $this->assertStringContainsString('data-step-dec="'.$p->id.'"', $html);
            $this->assertStringContainsString('data-cart-qty="'.$p->id.'"', $html);
        }
        $this->assertStringContainsString("document.querySelectorAll('[data-stepper]')", $html);
        $this->assertStringContainsString("e.target.closest('[data-step-dec]')", $html);
        $this->assertStringContainsString('scene-prods pointer-events-none absolute inset-x-3 bottom-[calc(var(--scene-under,0px)+1.5rem)]', $html); // الجوال: أسفل المشهد بمسافة فوق شريط التنقل (والعائم فوقه)
        $this->assertStringContainsString('.scene-prods { display: grid; align-items: end }', $html);
        $this->assertStringContainsString("if (! p) { stage.style.setProperty('--scene-pb', Math.max(0, under() + 64 - btn) + 'px'); return; }", $html); // المرحلة بلا بطاقة: نصوصها أسفل المشهد لا في منتصفه (chat:59875)
        // والنصوص أسفل المشهد فوق بطاقات مرحلتها مباشرة (chat:59859): المسافة يحسبها lift من ارتفاع البطاقات
        $this->assertStringContainsString('max-sm:pb-[var(--scene-pb,17rem)]', $html);
        $this->assertStringContainsString('max-sm:justify-end', $html);
        $this->assertStringContainsString("stage.style.setProperty('--scene-pb'", $html);
        $this->assertStringContainsString("const navFloats = () => ['floating', 'glass', 'island']", $html); // الشريط العائم يطفو فوق المشهد
    }

    public function test_stage_photos_are_drawn_live_from_full_resolution_without_zoom_at_start(): void
    {
        // طلب حسن #14: من 2 إلى 12 صورة تُرسم حيّة بدقتها، والإطار يبدأ بحجمه الطبيعي
        $html = $this->get($this->page([['type' => 'scene', 'title' => 'مشهد', 'frames' => $this->frames(3)]])->url($this->store))->assertOk()->getContent();
        $this->assertStringContainsString('const photos = n >= 2 && n <= 12;', $html);
        $this->assertStringContainsString('scale(${(1 + q * (photos ? 0.04 : 0.1)).toFixed(4)})', $html);
        $this->assertStringNotContainsString('1.02 + q * 0.12', $html);

        $png = UploadedFile::fake()->image('wide.png', 3000, 1500);
        $path = $this->actingAs($this->owner)->post(route('online-stores.pages.frames', $this->store), ['frames' => [$png]])->assertOk()->json('paths.0');
        $this->assertSame([2560, 1280], array_slice(getimagesizefromstring(Storage::disk('local')->get($path)), 0, 2)); // لا تُصغَّر إلى 1600
    }

    public function test_scene_without_stage_products_does_not_load_the_catalog_or_cards(): void
    {
        $page = $this->page([['type' => 'scene', 'title' => 'مشهد', 'frames' => $this->frames(2), 'items' => [['title' => 'مرحلة']]]]);
        $html = $this->get($page->url($this->store))->assertOk()->assertSee('data-scene', false)->getContent();
        $this->assertStringNotContainsString('data-scene-prods', $html);
        // بلا شريط نصي يُكتب العنوان نفسه في الشريط
        $this->assertMatchesRegularExpression('~data-scene-ticker><span>مشهد</span>~u', $html);
    }

    public function test_hotspots_image_follows_the_scroll(): void
    {
        $p = $this->product();
        $page = $this->page([['type' => 'hotspots', 'image' => $this->image(), 'items' => [['x' => 20, 'y' => 20, 'product' => $p->public_id]]]]);
        $this->get($page->url($this->store))->assertOk()->assertSee('data-hs-par', false)->assertSee('window.storeHsPar', false);
    }
}
