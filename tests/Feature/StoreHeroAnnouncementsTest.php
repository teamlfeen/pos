<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2802: مقاس البنر وشكله، ومدة ظهور كل بنر، وحتى ثلاثة أشرطة إعلان بأوقات وألوان */
class StoreHeroAnnouncementsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'hero-shop', 'name' => 'متجر البنر', 'is_active' => true, 'pickup' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function save(array $data)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), [
            'sections' => [['key' => 'announcement', 'on' => 1], ['key' => 'banners', 'on' => 1]], ...$data,
        ]);
    }

    public function test_defaults_show_the_banner_at_its_own_ratio(): void
    {
        $hero = $this->store->designed()['hero'];
        $this->assertSame(['auto', 'auto', 'cover', 'center', 'lg', 'content', null], [$hero['mobile'], $hero['desktop'], $hero['fit'], $hero['position'], $hero['radius'], $hero['width'], $hero['bg']]);

        // «تلقائي» (TAS-3765): البنر بنسبة صورته نفسها، فلا إطار بنسبة ثابتة يقصه ولا فراغ حوله
        Storage::fake('local');
        $this->save(['banners' => [['file' => UploadedFile::fake()->image('b.jpg', 1600, 600)]]])->assertRedirect();
        $html = $this->get('/s/hero-shop')->assertOk()->assertSee('rounded-3xl', false)->assertSee('data-hero-width="content"', false)->getContent();
        $img = substr($html, strpos($html, 'store-hero__img'), 200);
        $this->assertStringContainsString('h-auto sm:h-auto', $img);
        $this->assertStringNotContainsString('aspect-', $img);
        $this->assertStringNotContainsString('--hero-', substr($html, strpos($html, 'id="hero"'), 120));
        $this->assertStringContainsString('items-start', substr($html, strpos($html, 'id="heroTrack"') - 160, 170));
    }

    public function test_full_width_banner_with_a_fixed_height_warns_about_cropping_and_auto_fixes_it(): void
    {
        // حالة «عناية واهتمام»: بعرض الشاشة وارتفاع «متوسط» ثابت، فالإطار أعرض من صورة 1600×600 ويقصها
        Storage::fake('local');
        $this->save(['hero_form' => 1, 'hero_desktop' => 'md', 'hero_mobile' => 'md', 'hero_width' => 'full', 'banners' => [['file' => UploadedFile::fake()->image('b.jpg', 1600, 600)]]])->assertRedirect();
        $this->get('/s/hero-shop')->assertSee('--hero-m:220px;--hero-d:380px', false)->assertSee('sm:h-[var(--hero-d)]', false);
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'hero']))->assertOk()
            ->assertSee('data-hp-crop-warn hidden', false)->assertSee('تلقائي (بنسبة الصورة، بلا قص ولا فراغ)');

        $keep = basename($this->store->fresh()->designed()['banners'][0]['image']);
        $this->save(['hero_form' => 1, 'hero_desktop' => 'auto', 'hero_mobile' => 'auto', 'hero_width' => 'full', 'banners' => [['keep' => $keep]]])->assertRedirect();
        $this->get('/s/hero-shop')->assertDontSee('--hero-d:', false)->assertSee('h-auto sm:h-auto', false)->assertSee('-mx-4 lg:-mx-8', false);
    }

    public function test_owner_sets_banner_size_per_screen_fit_position_radius_and_width(): void
    {
        Storage::fake('local');
        $this->save([
            'hero_form' => 1, 'hero_desktop' => 'custom', 'hero_desktop_px' => 450, 'hero_mobile' => 'sm',
            'hero_fit' => 'contain', 'hero_position' => 'top', 'hero_bg' => '#FFEEDD', 'hero_radius' => 'none', 'hero_width' => 'full',
            'banners' => [['file' => UploadedFile::fake()->image('b.jpg', 1600, 600), 'title' => 'عرض الصيف']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $hero = $this->store->fresh()->designed()['hero'];
        $this->assertSame(['sm', 'custom', 450, 'contain', 'top', '#ffeedd', 'none', 'full'], [$hero['mobile'], $hero['desktop'], $hero['desktop_px'], $hero['fit'], $hero['position'], $hero['bg'], $hero['radius'], $hero['width']]);
        $this->assertSame(160, OnlineStore::heroPx($hero, 'mobile'));
        $this->assertSame(450, OnlineStore::heroPx($hero, 'desktop'));

        $this->get('/s/hero-shop')->assertOk()->assertSee('--hero-m:160px;--hero-d:450px;--hero-bg:#ffeedd', false)
            ->assertSee('h-[var(--hero-m)]', false)->assertSee('sm:h-[var(--hero-d)]', false)->assertSee('object-contain', false)->assertSee('object-top', false)
            ->assertSee('rounded-none', false)->assertSee('-mx-4 lg:-mx-8', false)->assertDontSee('aspect-[16/9]', false);

        // ملء الشاشة يطرح ارتفاع الرأس (وشريط التنقل في الجوال)
        $this->save(['hero_form' => 1, 'hero_desktop' => 'full', 'hero_mobile' => 'full', 'banners' => [['keep' => basename($this->store->fresh()->designed()['banners'][0]['image'])]]]);
        $this->get('/s/hero-shop')->assertSee('--hero-m:calc(100svh - 4rem - var(--bnav-h, 0px));--hero-d:calc(100svh - 4rem)', false);

        // الحفظ من تبويب آخر بلا حقول البنر يبقي إعداده
        $this->save(['catrow_form' => 1]);
        $this->assertSame('full', $this->store->fresh()->designed()['hero']['desktop']);
    }

    public function test_banner_size_is_validated(): void
    {
        $this->save(['hero_form' => 1, 'hero_desktop' => 'custom'])->assertSessionHasErrors('hero_desktop_px');
        $this->save(['hero_form' => 1, 'hero_mobile' => 'custom', 'hero_mobile_px' => 2000])->assertSessionHasErrors('hero_mobile_px');
        $this->save(['hero_form' => 1, 'hero_fit' => 'stretch', 'hero_radius' => 'xl', 'hero_bg' => 'red'])->assertSessionHasErrors(['hero_fit', 'hero_radius', 'hero_bg']);
    }

    public function test_each_banner_shows_only_within_its_riyadh_period(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00', 'Asia/Riyadh'));
        $this->save(['banners' => [
            ['file' => UploadedFile::fake()->image('a.jpg', 1600, 600), 'title' => 'بنر دائم'],
            ['file' => UploadedFile::fake()->image('b.jpg', 1600, 600), 'title' => 'بنر الجمعة البيضاء', 'starts_at' => '2026-12-11T00:00', 'ends_at' => '2026-12-12T23:59'],
        ]])->assertSessionHasNoErrors();
        $saved = $this->store->fresh()->designed()['banners'][1];
        $this->assertSame(['2026-12-11 00:00', '2026-12-12 23:59'], [$saved['starts_at'], $saved['ends_at']]);

        // قبل البداية
        $this->get('/s/hero-shop')->assertSee('بنر دائم')->assertDontSee('بنر الجمعة البيضاء')->assertDontSee('data-dot="0"', false);
        // أثناء العرض (بتوقيت الرياض: 00:30 الرياض = 21:30 UTC من اليوم السابق)
        Carbon::setTestNow(Carbon::parse('2026-12-10 21:30', 'UTC'));
        $this->get('/s/hero-shop')->assertSee('بنر الجمعة البيضاء')->assertSee('data-dot="1"', false);
        // بعد الانتهاء
        Carbon::setTestNow(Carbon::parse('2026-12-12 23:59', 'Asia/Riyadh'));
        $this->get('/s/hero-shop')->assertSee('بنر دائم')->assertDontSee('بنر الجمعة البيضاء');

        // لوحة التصميم تعرض الحالة
        $this->actingAs($this->owner)->get(route('online-stores.design', $this->store))->assertOk()->assertSee('data-banner-state="always"', false)->assertSee('data-banner-state="ended"', false)
            ->assertSee('value="2026-12-11T00:00"', false);

        // النهاية قبل البداية مرفوضة
        $this->save(['banners' => [['file' => UploadedFile::fake()->image('c.jpg', 1600, 600), 'starts_at' => '2026-12-20T10:00', 'ends_at' => '2026-12-20T09:00']]])->assertSessionHasErrors('banners.0.ends_at');
    }

    public function test_up_to_three_announcement_bars_with_colours_periods_and_rotation(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00', 'Asia/Riyadh'));
        $bars = [
            ['text' => 'توصيل مجاني فوق 200 ريال', 'text_en' => 'Free delivery over 200 SAR', 'brand' => 1],
            ['text' => 'خصم نهاية الأسبوع', 'link' => '/s/hero-shop/products', 'bg' => '#FDE68A', 'fg' => '#111111', 'starts_at' => '2026-12-11T00:00', 'ends_at' => '2026-12-13T00:00'],
            ['text' => 'عرض انتهى', 'bg' => '#000000', 'ends_at' => '2026-12-09T00:00'],
        ];
        $this->save(['an_form' => 1, 'announce_mode' => 'rotate', 'announcements' => [...$bars, ['text' => 'رابع']]])->assertSessionHasErrors('announcements');
        $this->save(['an_form' => 1, 'announce_mode' => 'rotate', 'announcements' => [['text' => 'سيئ', 'link' => 'javascript:alert(1)']]])->assertSessionHasErrors('announcements.0.link');
        $this->save(['an_form' => 1, 'announce_mode' => 'stack', 'announcements' => [['text' => 'x', 'starts_at' => '2026-12-12T00:00', 'ends_at' => '2026-12-11T00:00']]])->assertSessionHasErrors('announcements.0.ends_at');

        $this->save(['an_form' => 1, 'announce_mode' => 'rotate', 'announcements' => $bars])->assertSessionHasNoErrors();
        $design = $this->store->fresh()->designed();
        $this->assertCount(3, $design['announcements']);
        $this->assertSame([null, null], [$design['announcements'][0]['bg'], $design['announcements'][0]['fg']]);
        $this->assertSame(['#fde68a', '#111111'], [$design['announcements'][1]['bg'], $design['announcements'][1]['fg']]);

        // قبل بداية الثاني: الأول فقط، والمنتهي لا يظهر
        $this->get('/s/hero-shop')->assertSee('توصيل مجاني فوق 200 ريال')->assertDontSee('خصم نهاية الأسبوع')->assertDontSee('عرض انتهى')
            ->assertSee('data-announce-mode="stack"', false)->assertSee('bg-brand-600 text-on-brand', false);
        // أثناء عرض الثاني: يتناوبان، والثاني مخفي حتى يأتي دوره
        Carbon::setTestNow(Carbon::parse('2026-12-11 09:00', 'Asia/Riyadh'));
        $html = $this->get('/s/hero-shop')->assertSee('خصم نهاية الأسبوع')->assertSee('data-announce-mode="rotate"', false)->assertSee('style="background:#fde68a;color:#111111"', false)->getContent();
        $this->assertMatchesRegularExpression('/data-announce="1"\s+hidden/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-announce="0"\s+hidden/', $html);
        // بالإنجليزية: النص الإنجليزي إن وُجد، وإلا العربي
        $this->get('/s/hero-shop?lang=en');
        $this->get('/s/hero-shop')->assertSee('Free delivery over 200 SAR')->assertSee('خصم نهاية الأسبوع')->assertDontSee('توصيل مجاني فوق 200 ريال');
        $this->get('/s/hero-shop?lang=ar');
        // بعد انتهائه
        Carbon::setTestNow(Carbon::parse('2026-12-13 00:00', 'Asia/Riyadh'));
        $this->get('/s/hero-shop')->assertDontSee('خصم نهاية الأسبوع');

        // إخفاء القسم يخفي الأشرطة كلها
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'announcement', 'on' => 0]]]);
        $this->assertCount(3, $this->store->fresh()->designed()['announcements']);
        $this->get('/s/hero-shop')->assertDontSee('data-section="announcement"', false);
    }

    public function test_old_single_announcement_becomes_the_first_bar(): void
    {
        $this->store->update(['design' => ['sections' => [['key' => 'announcement', 'on' => true]], 'announcement' => ['text' => 'الإعلان القديم', 'link' => null]]]);
        $this->assertSame('الإعلان القديم', $this->store->fresh()->designed()['announcements'][0]['text']);
        $this->get('/s/hero-shop')->assertSee('الإعلان القديم');

        // الحقل القديم الواحد ما زال مقبولًا
        $this->save(['announcement_text' => 'نص جديد']);
        $this->assertSame(['نص جديد'], array_column($this->store->fresh()->designed()['announcements'], 'text'));
    }

    public function test_design_page_has_banner_size_preview_and_announcement_rows(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', $this->store))->assertOk()
            ->assertSee('مقاس البنر وشكله')->assertSee('data-hp-frame', false)->assertSee('name="hero_desktop"', false)->assertSee('name="hero_mobile_px"', false)
            ->assertSee('id="announceTpl"', false)->assertSee('name="announce_mode"', false)
            // البنر المصمَّم يُرفع كاملًا بلا قص (TAS-3771)
            ->assertSee('data-crop="1920x1080,1600x600,1080x1350" data-crop-original', false)->assertSee('الصورة كاملة بلا قص');
        // المعاينة بعرض الشاشات الحقيقية، ونافذة لها على الشاشات الأصغر (TAS-3771)
        $this->get(route('online-stores.design', [$this->store, 'device' => 'desktop']))->assertOk()->assertSee('data-preview-open', false)
            ->assertSee('data-preview-size="1280x800"', false)->assertSee('data-preview-size="1920x1080"', false);
        $this->get(route('online-stores.design', [$this->store, 'device' => 'mobile']))->assertOk()->assertSee('data-preview-size="360x740"', false)->assertSee('data-preview-size="430x932"', false);
    }

    public function test_slider_dots_arrows_and_interval_follow_the_merchant_choice(): void
    {
        // TAS-3771: الافتراضي يبقي شكل المتاجر القائمة (نقاط فوق الصورة، بلا أسهم، كل 5 ثوانٍ)
        $hero = $this->store->designed()['hero'];
        $this->assertSame(['over', 'none', 5], [$hero['dots'], $hero['arrows'], $hero['interval']]);

        Storage::fake('local');
        $two = [['file' => UploadedFile::fake()->image('a.jpg', 1600, 600), 'title' => 'تخفيضات الشتاء'], ['file' => UploadedFile::fake()->image('b.jpg', 1600, 600)]];
        $this->save(['banners' => $two])->assertRedirect();
        $html = $this->get('/s/hero-shop')->assertSee('data-hero-dots="over"', false)->assertSee('data-hero-interval="5"', false)->assertDontSee('data-hero-prev aria-label', false)->getContent();
        // النص يرتفع فوق النقاط فلا تغطيه
        $this->assertStringContainsString('pb-10 sm:pb-14', substr($html, strpos($html, 'sm:text-4xl">تخفيضات الشتاء') - 300, 300));

        $keep = collect($this->store->fresh()->designed()['banners'])->map(fn ($b) => ['keep' => basename($b['image'])])->all();
        $this->save(['hero_form' => 1, 'hero_dots' => 'below', 'hero_arrows' => 'over', 'hero_interval' => 0, 'banners' => $keep])->assertRedirect();
        $hero = $this->store->fresh()->designed()['hero'];
        $this->assertSame(['below', 'over', 0], [$hero['dots'], $hero['arrows'], $hero['interval']]);
        $html = $this->get('/s/hero-shop')->assertSee('data-hero-nav="below"', false)->assertSee('data-hero-dots="below"', false)->assertDontSee('data-hero-dots="over"', false)
            ->assertSee('data-hero-prev aria-label', false)->assertSee('data-hero-next aria-label', false)->assertSee('data-hero-interval="0"', false)->getContent();
        $this->assertStringNotContainsString('pb-10 sm:pb-14', $html);

        $this->save(['hero_form' => 1, 'hero_dots' => 'none', 'hero_arrows' => 'below', 'banners' => $keep])->assertRedirect();
        $this->get('/s/hero-shop')->assertDontSee('data-dot=', false)->assertSee('data-hero-nav="below"', false)->assertSee('data-hero-prev aria-label', false);

        $this->save(['hero_form' => 1, 'hero_dots' => 'side', 'hero_interval' => 7, 'banners' => $keep])->assertSessionHasErrors(['hero_dots', 'hero_interval']);
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'hero']))->assertSee('name="hero_dots"', false)->assertSee('name="hero_interval"', false)->assertSee('متوقف (يدوي فقط)');
    }

    public function test_banner_can_have_its_own_mobile_image(): void
    {
        // TAS-3771: صورة الجوال اختيارية، ويختارها عرض الشاشة نفسه (picture) لا تعرّف المتصفح
        Storage::fake('local');
        $this->save(['hero_form' => 1, 'banners' => [['file' => UploadedFile::fake()->image('d.jpg', 1600, 600), 'mobile_file' => UploadedFile::fake()->image('m.jpg', 1080, 1350)]]])->assertRedirect();
        $b = $this->store->fresh()->designed()['banners'][0];
        $this->assertNotNull($b['mobile_image']);
        Storage::disk('local')->assertExists($b['mobile_image']);
        $mobileUrl = $this->store->bannerUrl($b['mobile_image']);
        $this->get('/s/hero-shop?device=desktop')->assertOk()->assertSee('<source media="(max-width: 639px)" srcset="'.$mobileUrl.'">', false);
        $this->get(route('store.banner', [$this->store->slug, basename($b['mobile_image'])]))->assertOk();
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'tab' => 'hero']))->assertSee('name="banners[0][remove_mobile]"', false)->assertSee('صورة الجوال — تغيير');

        // تبقى عند الحفظ بلا ملف جديد، وتُحذف بخانتها فيُحذف ملفها
        $keep = basename($b['image']);
        $this->save(['hero_form' => 1, 'banners' => [['keep' => $keep, 'title' => 'جديد']]])->assertRedirect();
        $this->assertSame($b['mobile_image'], $this->store->fresh()->designed()['banners'][0]['mobile_image']);
        $this->save(['hero_form' => 1, 'banners' => [['keep' => $keep, 'remove_mobile' => 1]]])->assertRedirect();
        $this->assertNull($this->store->fresh()->designed()['banners'][0]['mobile_image']);
        Storage::disk('local')->assertMissing($b['mobile_image']);
        $this->get('/s/hero-shop')->assertDontSee('<source media="(max-width: 639px)"', false);
    }

    public function test_one_banner_has_no_slider_controls(): void
    {
        Storage::fake('local');
        $this->save(['hero_form' => 1, 'hero_arrows' => 'over', 'hero_dots' => 'below', 'banners' => [['file' => UploadedFile::fake()->image('a.jpg', 1600, 600)]]])->assertRedirect();
        $this->get('/s/hero-shop')->assertOk()->assertDontSee('data-dot=', false)->assertDontSee('data-hero-prev aria-label', false)->assertDontSee('data-hero-nav="below"', false);
    }
}
