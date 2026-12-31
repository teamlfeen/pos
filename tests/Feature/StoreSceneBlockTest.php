<?php

namespace Tests\Feature;

use App\Http\Controllers\OnlineOrderController;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\StorePage;
use App\Models\User;
use App\Services\StorePageBlocks;
use App\Services\StoreThemes;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * قسم «مشهد بالتمرير» (TAS-4253): التاجر يرفع فيديو أو صورًا متتابعة، فتُرفع إطاراته دفعات وتتقدم في المتجر مع تمرير الزائر،
 * وتظهر مراحله بالتتابع وزره في آخره. القسم متاح في صفحات المتجر وفي المحرر المرئي للرئيسية.
 */
class StoreSceneBlockTest extends TestCase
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
            'slug' => 'scene-shop', 'name' => 'متجر المشهد', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
    }

    private function frames(int $n): array
    {
        $files = array_map(fn ($i) => UploadedFile::fake()->image("f{$i}.webp", 640, 360), range(1, $n));

        return $this->actingAs($this->owner)->post(route('online-stores.pages.frames', $this->store), ['frames' => $files])->assertOk()->json('paths');
    }

    private function page(array $blocks): StorePage
    {
        $page = $this->store->pages()->firstOrCreate(['slug' => 'story'], ['title' => 'قصتنا', 'is_active' => true]);
        $this->actingAs($this->owner)->put(route('online-stores.pages.update', [$this->store, $page]), ['title' => 'قصتنا', 'is_active' => 1, 'blocks' => json_encode($blocks)])->assertRedirect();

        return $page->refresh();
    }

    public function test_frames_upload_in_order_as_page_images(): void
    {
        $paths = $this->frames(3);

        $this->assertCount(3, $paths);
        foreach ($paths as $p) {
            $this->assertMatchesRegularExpression('~^store-pages/'.$this->owner->establishment_id.'/[a-z0-9]{16}\.webp$~', $p);
            Storage::disk('local')->assertExists($p);
        }
        $this->get(route('store.page-image', [$this->store->slug, basename($paths[0])]))->assertOk();
    }

    public function test_section_images_have_their_own_rate_limit(): void
    {
        // إطارات المشهد كثيرة، فلا تُحسب من حد صفحات المتجر
        $mw = fn (string $name) => array_map(fn ($m) => is_string($m) ? $m : '', app('router')->gatherRouteMiddleware(app('router')->getRoutes()->getByName($name)));
        $this->assertNotContains(ThrottleRequests::class.':store', $mw('store.page-image'));
        $this->assertContains(ThrottleRequests::class.':2400,1,store-media', $mw('store.page-image'));
        $this->assertContains(ThrottleRequests::class.':store', $mw('store.show'));
    }

    public function test_frames_upload_is_validated_and_limited_to_the_store_owner(): void
    {
        $route = route('online-stores.pages.frames', $this->store);
        $this->actingAs($this->owner)->postJson($route, [])->assertJsonValidationErrors('frames');
        $this->actingAs($this->owner)->postJson($route, ['frames' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])->assertJsonValidationErrors('frames.0');
        $tooMany = array_map(fn ($i) => UploadedFile::fake()->image("f{$i}.jpg", 20, 20), range(1, OnlineOrderController::FRAMES_PER_BATCH + 1));
        $this->actingAs($this->owner)->postJson($route, ['frames' => $tooMany])->assertJsonValidationErrors('frames');

        // متجر منشأة أخرى
        $other = Establishment::where('id', '!=', $this->owner->establishment_id)->firstOrFail();
        $foreign = OnlineStore::create(['require_login' => false, 'establishment_id' => $other->id, 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id,
            'slug' => 'foreign-shop', 'name' => 'متجر آخر', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        $this->actingAs($this->owner)->postJson(route('online-stores.pages.frames', $foreign), ['frames' => [UploadedFile::fake()->image('a.jpg')]])->assertNotFound();
    }

    public function test_scene_is_saved_normalised_and_rendered_with_its_stages(): void
    {
        $paths = $this->frames(4);
        $page = $this->page([[
            'type' => 'scene', 'title' => 'من الحبة إلى الفنجان', 'title_en' => 'From bean to cup', 'text' => 'رحلة القهوة',
            'frames' => [...$paths, '../../.env', 'store-pages/1/evil.php'], 'length' => 'huge', 'fit' => 'contain', 'spot' => 'center', 'dim' => false,
            'button' => 'اطلب الآن', 'link' => '/products',
            'items' => [['title' => 'التحميص', 'text' => 'على نار هادئة'], ['title' => 'الطحن'], ['title' => '']],
        ]]);

        $b = $page->blocks[0];
        $this->assertSame('scene', $b['type']);
        $this->assertSame($paths, $b['frames']); // المسارات خارج مجلد الصفحات تسقط
        $this->assertSame(['md', 'contain', 'center', false, true], [$b['length'], $b['fit'], $b['spot'], $b['dim'], $b['bar']]);
        $this->assertSame(['التحميص', 'الطحن'], array_column($b['items'], 'title'));
        $this->assertSame('center', $b['style']['align']);

        $html = $this->get($page->url($this->store))->assertOk()
            ->assertSee('data-scene=', false)->assertSee('data-scene-canvas', false)
            ->assertSee('من الحبة إلى الفنجان')->assertSee('التحميص')->assertSee('على نار هادئة')->assertSee('اطلب الآن')
            ->assertSee(basename($paths[3]))->getContent();
        $this->assertSame(3, substr_count($html, 'data-scene-step>')); // المقدمة ومرحلتان
        // عنوان المشهد هو عنوان الصفحة (h1)، فلا يتكرر عنوانها فوقه
        $this->assertStringContainsString('<h1 class="text-4xl font-extrabold', $html);
        $this->assertStringNotContainsString('>قصتنا</h1>', $html);
        $this->assertStringContainsString('* 4)', $html); // الطول المتوسط = 4 شاشات

        app()->setLocale('en');
        $this->assertSame('From bean to cup', StorePageBlocks::t($b, 'title'));
    }

    /** اتجاه المشهد (TAS-4279، طلب حسن chat:59897): العمودي افتراضي، والأفقي تنزلق فيه المراحل يمينًا ويسارًا ويُسحب جانبيًا */
    public function test_scene_direction_is_saved_and_the_horizontal_scene_slides_sideways(): void
    {
        $paths = $this->frames(3);
        $items = [['title' => 'التحميص'], ['title' => 'الطحن']];
        $this->assertSame('v', $this->page([['type' => 'scene', 'title' => 'رحلة', 'frames' => $paths, 'dir' => 'diagonal', 'items' => $items]])->blocks[0]['dir']);

        $page = $this->page([['type' => 'scene', 'title' => 'رحلة', 'frames' => $paths, 'dir' => 'h', 'items' => $items]]);
        $this->assertSame('h', $page->blocks[0]['dir']);
        $html = $this->get($page->url($this->store))->assertOk()->assertSee('data-dir="h"', false)->assertSee(__('مرّر أو اسحب جانبًا لمشاهدة المشهد'))->assertDontSee(__('مرّر لمشاهدة المشهد'))->getContent();
        $this->assertStringContainsString('inset-x-0 top-6 flex-row justify-center', $html); // نقاط المراحل صف في الأعلى
        $this->assertStringContainsString("[data-dir=h] .scene-step[data-past] { transform: translateX(calc(var(--sd) * -45%)) }", $html);
        $this->assertStringContainsString("s.toggleAttribute('data-past', j < i)", $html);
        $this->assertStringContainsString("scrollBy(0, (rtl ? dx : -dx) * 2.2)", $html); // السحب الجانبي يتقدم بالمشهد

        $v = $this->get($this->page([['type' => 'scene', 'title' => 'رحلة', 'frames' => $paths, 'items' => $items]])->url($this->store))->assertOk()->assertSee('data-dir="v"', false)->assertSee(__('مرّر لمشاهدة المشهد'))->getContent();
        $this->assertStringContainsString('start-4 top-1/2 -translate-y-1/2 flex-col sm:start-8', $v);
    }

    public function test_portrait_phones_get_the_optional_mobile_video(): void
    {
        [$wide, $tall] = [$this->frames(3), $this->frames(2)];
        $page = $this->page([['type' => 'scene', 'frames' => $wide, 'frames_mobile' => $tall]]);
        $this->assertSame($tall, $page->blocks[0]['frames_mobile']);
        $cfg = $this->sceneConfig($page);
        $this->assertCount(3, $cfg['frames']);
        $this->assertCount(2, $cfg['mobile']);
        $this->assertStringEndsWith(basename($tall[0]), $cfg['mobile'][0]);

        // الجوال وحده: يصير هو المشهد للجميع
        $page = $this->page([['type' => 'scene', 'frames_mobile' => $tall]]);
        $cfg = $this->sceneConfig($page);
        $this->assertCount(2, $cfg['frames']);
        $this->assertNull($cfg['mobile']);
    }

    private function sceneConfig(StorePage $page): array
    {
        preg_match('/data-scene="([^"]+)"/', $this->get($page->url($this->store))->assertOk()->getContent(), $m);

        return json_decode(html_entity_decode($m[1]), true);
    }

    public function test_scene_without_frames_shows_a_hint_only_in_preview(): void
    {
        $page = $this->page([['type' => 'scene', 'title' => 'مشهد فارغ']]);
        $this->assertSame([], $page->blocks[0]['frames']);
        $this->get($page->url($this->store))->assertOk()->assertDontSee('data-scene=', false)->assertDontSee(__('ارفع فيديو أو صورًا متتابعة ليظهر المشهد.'));

        $this->actingAs($this->owner)->post(route('online-stores.pages.preview', $this->store), ['blocks' => json_encode($page->blocks), 'title' => 'x'])
            ->assertOk()->assertSee(__('ارفع فيديو أو صورًا متتابعة ليظهر المشهد.'));
    }

    public function test_saved_frames_are_kept_and_unsaved_ones_pruned(): void
    {
        $paths = [...$this->frames(2), ...$this->frames(2)];
        $orphans = $this->frames(2);
        $this->page([['type' => 'scene', 'frames' => array_slice($paths, 0, 2), 'frames_mobile' => array_slice($paths, 2)]]);

        foreach ([...$paths, ...$orphans] as $p) {
            touch(Storage::disk('local')->path($p), now()->subDays(2)->timestamp);
        }
        StorePageBlocks::pruneImages($this->owner->establishment_id);
        foreach ($paths as $p) {
            Storage::disk('local')->assertExists($p);
        }
        foreach ($orphans as $p) {
            Storage::disk('local')->assertMissing($p);
        }
    }

    public function test_scene_is_offered_in_the_visual_editor_and_both_builders(): void
    {
        $this->assertContains('scene', StoreThemes::BLOCK_TYPES);
        $this->assertSame(['type' => 'scene', 'frames' => []], array_intersect_key(StoreThemes::block(['type' => 'scene']), ['type' => 1, 'frames' => 1]));
        $this->assertSame(['store-pages/1/aaaaaaaaaaaaaaaa.webp', 'store-pages/1/bbbbbbbbbbbbbbbb.webp'],
            StorePageBlocks::imagesIn([['type' => 'scene', 'frames' => ['store-pages/1/aaaaaaaaaaaaaaaa.webp']], ['type' => 'hero', 'image' => 'store-pages/1/bbbbbbbbbbbbbbbb.webp']]));

        $page = $this->store->pages()->create(['slug' => 'b', 'title' => 'ب', 'is_active' => true]);
        $this->actingAs($this->owner)->get(route('online-stores.pages.edit', [$this->store, $page]))->assertOk()
            ->assertSee(__('مشهد بالتمرير'))->assertSee('framesUrl', false)->assertSee('pages\\/frames', false);
        // المحرر المرئي: روابطه بـ Js::from (الشرطات مهرّبة)
        $this->actingAs($this->owner)->get(route('online-stores.editor', $this->store))->assertOk()
            ->assertSee('URLS.frames', false)->assertSee('\\u0022frames\\u0022', false);
    }

    public function test_a_few_real_photos_become_a_moving_scene_in_the_editor(): void
    {
        // طلب حسن (31/12): صور حقيقية بدل الفيديو؛ من 2 إلى 12 صورة تصير حركة تقريب وانتقالًا متدرجًا، وأكثر منها إطارات كما هي
        $page = $this->store->pages()->create(['slug' => 'p', 'title' => 'ص', 'is_active' => true]);
        $this->assertStringContainsString('الأولى للعنوان ثم صورة لكل مرحلة', StorePageBlocks::editorLabels()['sceneHint']);
        $this->assertSame(__('فيديو أو صور للجوال (اختياري)'), StorePageBlocks::editorLabels()['frames_mobile']);
        $html = $this->actingAs($this->owner)->get(route('online-stores.pages.edit', [$this->store, $page]))->assertOk()
            ->getContent();
        $this->assertStringContainsString('images.length >= 2 && images.length <= 12 ? await photoFrames(', $html);
        // إطار الجوال عمودي (9:16) وسطح المكتب أفقي (16:9)
        $this->assertStringContainsString("aspect: input.dataset.key === 'frames_mobile' ? 9 / 16 : 16 / 9", $html);
    }
}
