<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StorePage;
use App\Models\User;
use App\Services\StorePageBlocks;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * صفحات المتجر بالأقسام (TAS-2837): التاجر يبني الصفحة من أقسام جاهزة يرتبها ويلوّنها، أو يبدأ من قالب
 * (الولاء، من نحن، تواصل معنا)، ويرى المعاينة قبل الحفظ، ويختار ظهورها في القائمة والتذييل والشريط العلوي.
 */
class StorePageBlocksTest extends TestCase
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
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'pages-shop', 'name' => 'متجر الصفحات', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
    }

    private function create(string $template, array $over = []): StorePage
    {
        $this->actingAs($this->owner)->post(route('online-stores.pages.store', $this->store), $over + ['title' => 'صفحة', 'template' => $template, 'is_active' => 1])
            ->assertRedirect();

        return $this->store->pages()->reorder()->latest('id')->firstOrFail();
    }

    public function test_new_page_starts_from_the_chosen_template_and_opens_the_builder(): void
    {
        $this->actingAs($this->owner)->post(route('online-stores.pages.store', $this->store), ['title' => 'من نحن', 'title_en' => 'About us', 'template' => 'about', 'is_active' => 1])
            ->assertRedirect(route('online-stores.pages.edit', [$this->store, $page = $this->store->pages()->firstOrFail()]));

        $this->assertSame('about-us', $page->slug);
        $this->assertSame('about', $page->template);
        $this->assertSame(['hero', 'image_text', 'stats', 'features', 'products', 'cta'], array_column($page->blocks, 'type'));
        $this->assertNull($page->body);

        $this->actingAs($this->owner)->get(route('online-stores.pages.edit', [$this->store, $page]))->assertOk()
            ->assertSee('data-page-builder', false)->assertSee(__('إضافة قسم'));
    }

    public function test_blocks_are_saved_normalised_and_rendered_in_both_languages(): void
    {
        $page = $this->create('blank');
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('is_active', true)->whereNull('parent_id')->where('has_variants', false)->firstOrFail();
        $blocks = [
            ['type' => 'hero', 'title' => 'أهلًا بك', 'title_en' => 'Welcome', 'button' => 'تسوّق', 'link' => '/products', 'style' => ['bg' => 'custom', 'bg_color' => '#AA0000', 'color' => '#ffffff', 'align' => 'center']],
            ['type' => 'rich', 'text' => "## عنواننا\n**نص عريض** <script>alert(1)</script>"],
            ['type' => 'features', 'items' => [['icon' => 'truck', 'title' => 'توصيل سريع'], ['icon' => 'not-an-icon', 'title' => 'جودة'], ['title' => '']]],
            ['type' => 'faq', 'items' => [['q' => 'هل تشحنون؟', 'q_en' => 'Do you ship?', 'a' => 'نعم']]],
            ['type' => 'products', 'title' => 'اخترنا لك', 'source' => 'picked', 'products' => [$product->public_id]],
            ['type' => 'cta', 'title' => 'زورونا', 'button' => 'اذهب', 'link' => 'javascript:alert(1)'],
            ['type' => 'evil', 'title' => 'x'],
        ];

        $this->actingAs($this->owner)->put(route('online-stores.pages.update', [$this->store, $page]), [
            'title' => 'صفحتي', 'title_en' => 'My page', 'is_active' => 1, 'blocks' => json_encode($blocks), 'show_in' => ['footer', 'top'],
        ])->assertRedirect(route('online-stores.pages.edit', [$this->store, $page]));

        $page->refresh();
        $this->assertSame(['hero', 'rich', 'features', 'faq', 'products', 'cta'], array_column($page->blocks, 'type'));
        $this->assertSame('#aa0000', $page->blocks[0]['style']['bg_color']);
        $this->assertSame(['truck', null], array_column($page->blocks[2]['items'], 'icon')); // العنصر الفارغ سقط والأيقونة المجهولة صارت بلا
        $this->assertNull($page->blocks[5]['link']); // javascript: لا يُقبل
        $this->assertSame(['footer', 'top'], $page->show_in);

        $html = $this->get($page->url($this->store))->assertOk()
            ->assertSee('أهلًا بك')->assertSee('background-color:#aa0000;color:#ffffff;', false)
            ->assertSee('<strong>نص عريض</strong>', false)->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('هل تشحنون؟')->assertSee('اخترنا لك')->assertSee(e($product->name), false)
            ->assertDontSee('javascript:alert', false)->getContent();
        $this->assertStringContainsString('/s/pages-shop/products', $html);
        preg_match_all('/<h1(?![^>]*loginTitle)[^>]*>.*?<\/h1>/s', $html, $m); // عنوان واحد للصفحة (عنوان نافذة الدخول من القالب العام)
        $this->assertSame(1, count($m[0]), implode(' | ', $m[0]));

        $this->withSession(['locale' => 'en'])->get($page->url($this->store).'?lang=en');
        app()->setLocale('en');
        $this->assertSame('Do you ship?', StorePageBlocks::t($page->blocks[3]['items'][0], 'q'));
        $this->assertSame('هل تشحنون؟', StorePageBlocks::t(['q' => 'هل تشحنون؟'], 'q')); // بلا ترجمة يبقى العربي
    }

    public function test_page_shows_in_the_places_the_merchant_chose(): void
    {
        $page = $this->create('blank', ['title' => 'برنامجنا']);
        $page->update(['show_in' => ['menu', 'footer']]);
        $hidden = $this->create('blank', ['title' => 'مخفية']);
        $hidden->update(['show_in' => ['menu'], 'is_active' => false]);

        $html = $this->get(route('store.show', $this->store->slug))->assertOk()->getContent();
        $this->assertStringContainsString('data-menu-page="'.$page->slug.'"', $html);
        $this->assertStringContainsString('data-footer-page="'.$page->slug.'"', $html);
        $this->assertStringNotContainsString('data-top-link="page"', $html);
        $this->assertStringNotContainsString('مخفية', $html);

        $page->update(['show_in' => ['top', 'menu']]);
        $html = $this->get(route('store.show', $this->store->slug))->getContent();
        $this->assertStringContainsString('data-top-link="page"', $html);
        $this->assertStringNotContainsString('data-menu-page=', $html); // في الشريط العلوي تظهر في القائمة مرة واحدة فقط
    }

    public function test_loyalty_template_reads_the_current_loyalty_settings(): void
    {
        $est = $this->owner->establishment;
        $est->update(['settings' => array_merge((array) $est->settings, ['loyalty' => ['enabled' => true, 'earn_rate' => 2, 'point_value' => 0.05, 'min_redeem' => 100, 'expiry_months' => 6,
            'tiers' => [['key' => 'gold', 'name' => 'ذهبي', 'min' => 5000, 'discount' => 5, 'multiplier' => 2], ['key' => 'silver', 'name' => 'فضي', 'min' => 1000, 'discount' => 0, 'multiplier' => 1.5]]]])]);
        $page = $this->create('loyalty', ['title' => 'برنامج الولاء']);
        $this->assertContains('loyalty', array_column($page->blocks, 'type'));

        $html = $this->get($page->url($this->store))->assertOk()->assertSee('data-loyalty-rates', false)->assertSee('data-loyalty-tiers', false)
            ->assertSee('فضي')->assertSee('ذهبي')->assertSee(__(':n شهرًا', ['n' => 6]))->assertSee(__('النقاط مضاعفة ×:n', ['n' => 2]))->getContent();
        $this->assertLessThan(strpos($html, 'ذهبي'), strpos($html, 'فضي')); // المستويات تصاعديًا

        // البرنامج موقوف: القسم لا يظهر للزوار، ويظهر تنبيه في المعاينة فقط
        $est->update(['settings' => array_merge((array) $est->fresh()->settings, ['loyalty' => ['enabled' => false]])]);
        $this->get($page->url($this->store))->assertOk()->assertDontSee('data-loyalty-rates', false)->assertDontSee(__('برنامج الولاء غير مفعّل، فلن يظهر هذا القسم لزوار المتجر. فعّله من الإعدادات ← برنامج الولاء.'));
        $this->actingAs($this->owner)->post(route('online-stores.pages.preview', $this->store), ['blocks' => json_encode($page->blocks), 'title' => 'x'])
            ->assertOk()->assertSee(__('برنامج الولاء غير مفعّل، فلن يظهر هذا القسم لزوار المتجر. فعّله من الإعدادات ← برنامج الولاء.'));
    }

    public function test_preview_renders_unsaved_blocks_in_the_editor_language_without_saving(): void
    {
        $page = $this->create('blank');
        $draft = [['type' => 'cta', 'title' => 'مسودة', 'title_en' => 'Draft', 'button' => 'زر', 'link' => '/']];

        $this->actingAs($this->owner)->post(route('online-stores.pages.preview', $this->store), ['blocks' => json_encode($draft), 'title' => 'ص', 'lang' => 'en'])
            ->assertOk()->assertSee('Draft')->assertSee('pageBlock', false);
        $this->assertSame(['rich'], array_column($page->fresh()->blocks, 'type'));

        // متجر منشأة أخرى مرفوض
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other)->post(route('online-stores.pages.preview', $this->store), ['blocks' => '[]'])->assertNotFound();
        }
    }

    public function test_images_upload_for_preview_and_unused_ones_are_pruned(): void
    {
        $page = $this->create('blank');
        $path = $this->actingAs($this->owner)->post(route('online-stores.pages.image', $this->store), ['image' => UploadedFile::fake()->image('a.jpg', 1200, 800)])
            ->assertOk()->json('path');
        $this->assertMatchesRegularExpression('~^store-pages/\d+/[a-z0-9]{16}\.webp$~', $path);
        $this->get(route('store.page-image', [$this->store->slug, basename($path)]))->assertOk();

        $this->actingAs($this->owner)->put(route('online-stores.pages.update', [$this->store, $page]), [
            'title' => 'صور', 'is_active' => 1, 'blocks' => json_encode([['type' => 'image_text', 'title' => 'قصتنا', 'image' => $path], ['type' => 'hero', 'title' => 'x', 'image' => '../../.env']]),
        ]);
        $page->refresh();
        $this->assertSame($path, $page->blocks[0]['image']);
        $this->assertNull($page->blocks[1]['image']); // مسار خارج مجلد الصفحات لا يُقبل
        $this->get($page->url($this->store))->assertSee(basename($path));

        // صورة رُفعت ولم تُحفظ: تُحذف بعد يوم، والمستخدمة تبقى
        $orphan = $this->actingAs($this->owner)->post(route('online-stores.pages.image', $this->store), ['image' => UploadedFile::fake()->image('b.jpg')])->json('path');
        $this->travel(2)->days();
        touch(Storage::disk('local')->path($path), now()->subDays(2)->timestamp);
        touch(Storage::disk('local')->path($orphan), now()->subDays(2)->timestamp);
        StorePageBlocks::pruneImages($this->owner->establishment_id);
        Storage::disk('local')->assertExists($path);
        Storage::disk('local')->assertMissing($orphan);
    }

    public function test_old_text_pages_still_render_and_open_in_the_builder(): void
    {
        $page = $this->store->pages()->create(['slug' => 'old', 'title' => 'سياسة قديمة', 'body' => "سطر أول\nسطر ثانٍ", 'is_active' => true]);

        $this->get($page->url($this->store))->assertOk()->assertSee('سطر أول')->assertSee('سطر ثانٍ');
        $this->assertSame('rich', $page->sections()[0]['type']);
        $this->actingAs($this->owner)->get(route('online-stores.pages.edit', [$this->store, $page]))->assertOk()
            ->assertViewHas('blocks', fn ($b) => $b[0]['text'] === "سطر أول\nسطر ثانٍ");
    }
}
