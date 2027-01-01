<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2923: الواجهة الرئيسية بصورة ونص وزر، وعبارات الخدمات، والرأس، والبنرات، والبطاقات، والخلفية والخطوط */
class StoreLookTest extends TestCase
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
            'slug' => 'haa', 'name' => 'هاء', 'tagline' => 'شعار قديم', 'is_active' => true, 'pickup' => true, 'prep_minutes' => 20]);
    }

    private function save(array $data, string $device = 'desktop')
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => $device, ...$data]);
    }

    public function test_defaults_keep_the_dark_block_and_the_automatic_perks(): void
    {
        $this->get('/s/haa')->assertOk()->assertSee('data-intro', false)->assertSee('bg-slate-900 text-white dark:bg-white', false)
            ->assertSee('شعار قديم')->assertSee('تسوّق الآن')->assertSee('استلام من الفرع')->assertSee('الدفع عند الاستلام')
            ->assertDontSee('id="store-look"', false);
    }

    public function test_owner_designs_the_hero_with_image_text_button_and_position(): void
    {
        Storage::fake('local');
        $this->save(['intro_form' => 1, 'intro' => [
            'show' => 'auto', 'file' => UploadedFile::fake()->image('h.jpg', 1920, 800),
            'title' => 'هاء | HAA — مساحتك للتميز التعليمي', 'title_en' => 'HAA — your space to excel', 'text' => 'إنجازك يبدأ من هاء',
            'cta_on' => 1, 'cta' => 'اكتشف المنتجات', 'cta_en' => 'Discover products', 'link' => '/s/haa/products',
            'align' => 'center', 'valign' => 'bottom', 'height' => 'lg', 'title_size' => 'lg', 'overlay' => 60,
            'bg' => '#123456', 'bg_on' => 1, 'fg_on' => 0, 'fg' => '#000000',
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $intro = $this->store->fresh()->designed('desktop')['intro'];
        $this->assertStringStartsWith('store-banners/', $intro['image']);
        $this->assertSame(['center', 'bottom', 'lg', 60, '#123456', null], [$intro['align'], $intro['valign'], $intro['height'], $intro['overlay'], $intro['bg'], $intro['fg']]);

        $page = $this->get('/s/haa?device=desktop')->assertOk()
            ->assertSee('هاء | HAA — مساحتك للتميز التعليمي')->assertSee('إنجازك يبدأ من هاء')->assertSee('اكتشف المنتجات')
            ->assertSee('data-intro-align="center" data-intro-valign="bottom"', false)->assertSee('opacity:0.6', false)
            ->assertSee('--intro-m:420px;--intro-d:560px', false)->assertSee('text-3xl sm:text-5xl', false)
            ->assertSee('background-color:#123456', false)->assertSee($this->store->bannerUrl($intro['image']), false);
        $this->get($this->store->bannerUrl($intro['image']))->assertOk();
        $this->followingRedirects()->get('/s/haa?device=desktop&lang=en')->assertSee('HAA — your space to excel')->assertSee('Discover products');

        // الجوال يتبع المشترك ما دام لم يحفظ تصميمه، والحفظ دون حقل الصورة يبقيها
        $this->save(['intro_form' => 1, 'intro' => ['show' => 'auto', 'title' => 'عنوان جديد', 'cta_on' => 0]])->assertSessionHasNoErrors();
        $intro2 = $this->store->fresh()->designed('desktop')['intro'];
        $this->assertSame($intro['image'], $intro2['image']);
        $this->get('/s/haa?device=desktop')->assertSee('عنوان جديد')->assertDontSee('data-intro-cta', false);

        // حذف الصورة يحذف ملفها حين لا يستعمله شيء آخر
        $this->save(['intro_form' => 1, 'intro' => ['show' => 'auto', 'remove_image' => 1]]);
        $this->assertNull($this->store->fresh()->designed('desktop')['intro']['image']);
        Storage::disk('local')->assertMissing($intro['image']);
    }

    public function test_hero_visibility_with_banners_and_bad_links_are_rejected(): void
    {
        Storage::fake('local');
        $this->save(['hero_form' => 1, 'hero_cols' => 2, 'banners' => [['file' => UploadedFile::fake()->image('a.jpg', 1600, 600)], ['file' => UploadedFile::fake()->image('b.jpg', 1600, 600)]]]);
        $this->get('/s/haa?device=desktop')->assertDontSee('data-intro ', false)->assertSee('data-hero-cols="2"', false)->assertSee('--bcols:2', false)->assertSee('max-sm:!w-full', false);

        $this->save(['intro_form' => 1, 'intro' => ['show' => 'always', 'title' => 'فوق البنرات']]);
        $this->get('/s/haa?device=desktop')->assertSee('فوق البنرات')->assertSee('data-hero-cols="2"', false);

        $this->save(['intro_form' => 1, 'intro' => ['show' => 'off', 'title' => 'مخفية']]);
        $this->get('/s/haa?device=desktop')->assertDontSee('مخفية');

        $this->save(['intro_form' => 1, 'intro' => ['link' => 'javascript:alert(1)']])->assertSessionHasErrors('intro.link');
        $this->save(['intro_form' => 1, 'intro' => ['link' => '//evil.test']])->assertSessionHasErrors('intro.link');
    }

    public function test_perks_are_custom_or_hidden(): void
    {
        $this->save(['perks_form' => 1, 'perks' => ['on' => 1, 'style' => 'plain', 'align' => 'center',
            'auto' => ['pickup' => 1, 'delivery' => 1, 'prep' => 0, 'pay' => 0, 'min' => 1],
            'items' => [['text' => 'منتجات رقمية', 'text_en' => 'Digital products'], ['text' => 'تصاميم مخصصة'], ['text' => ''], ['text' => 'دعم ومساعدة']]]])->assertSessionHasNoErrors();

        $perks = $this->store->fresh()->designed('desktop')['perks'];
        $this->assertSame(['منتجات رقمية', 'تصاميم مخصصة', 'دعم ومساعدة'], array_column($perks['items'], 'text'));
        $this->get('/s/haa?device=desktop')->assertSeeInOrder(['منتجات رقمية', 'تصاميم مخصصة', 'دعم ومساعدة', 'استلام من الفرع'])
            ->assertSee('data-perks="plain"', false)->assertDontSee('التجهيز خلال')->assertDontSee('data-perk>الدفع عند الاستلام', false);
        $this->followingRedirects()->get('/s/haa?device=desktop&lang=en')->assertSee('Digital products')->assertSee('تصاميم مخصصة');

        $this->save(['perks_form' => 1, 'perks' => ['on' => 0]]);
        $this->get('/s/haa?device=desktop')->assertDontSee('data-perks', false);
    }

    public function test_header_cards_background_and_fonts_become_store_css(): void
    {
        $this->save(['header_form' => 1, 'header' => ['bg' => '#1E3A8A', 'bg_on' => 1, 'fg_on' => 0, 'bg_dark' => '#000000', 'bg_dark_on' => 1, 'fg_dark' => '#FACC15', 'fg_dark_on' => 1, 'logo' => 'xl'],
            'ls_form' => 1, 'ls' => ['card' => ['bg' => '#FFF7ED', 'bg_on' => 1, 'border' => '#FDBA74', 'border_on' => 1, 'pad' => 'lg', 'fit' => 'cover', 'radius' => 'md']]])->assertSessionHasNoErrors();
        $this->save(['style_form' => 1, 'style' => ['bg' => '#F5F5F4', 'bg_on' => 1, 'bg_dark_on' => 0, 'font' => 'naskh', 'scale' => 'lg', 'heading' => 'xl']], 'general')->assertSessionHasNoErrors();

        $d = $this->store->fresh()->designed('desktop');
        $this->assertSame(['#1e3a8a', null, '#000000', '#facc15', 'xl', 'start', 'auto', false, null, null, 'md', false, 'avatar', 'dark'], array_values($d['header']));
        $this->assertSame(['#fff7ed', '#fdba74', 'lg', 'cover', 'md'], [$d['listing']['card']['bg'], $d['listing']['card']['border'], $d['listing']['card']['pad'], $d['listing']['card']['fit'], $d['listing']['card']['radius']]);
        $this->assertSame(['#f5f5f4', null, 'naskh', 'lg', 'xl', 'toggle', 'start', 'side', 'off', 'off', 'off', null, 'auto', 'auto', 'auto', 'normal', 'off', 'normal', null, null], array_values($d['style']));

        $this->get('/s/haa?device=desktop')->assertOk()->assertSee('id="store-look"', false)
            ->assertSee('html:not(.dark) [data-store-header]{background-color:#1e3a8a!important', false)->assertSee('color:#ffffff!important', false)
            ->assertSee('.dark [data-store-header]{background-color:#000000!important', false)->assertSee('color:#facc15!important', false)
            ->assertSee('.logo-img{height:60px!important', false)
            ->assertSee('html:not(.dark) .store-card{background-color:#fff7ed!important', false)->assertSee('.store-card{border-color:#fdba74!important}', false)
            ->assertSee('.store-card-body{padding:1rem!important}', false)->assertSee('object-fit:cover!important', false)
            ->assertSee('html:not(.dark) body[data-store-body]{background-color:#f5f5f4!important}', false)->assertDontSee('.dark body[data-store-body]', false)
            ->assertSee("Noto Naskh Arabic", false)->assertSee('html{font-size:17px}', false)->assertSee('.store-h{font-size:1.875rem!important', false);

        // الحفظ من سطح المكتب لا يمسّ الخلفية والخط المشتركين
        $this->save(['header_form' => 1, 'header' => ['logo' => 'sm', 'name' => 1]]);
        $this->assertSame('naskh', $this->store->fresh()->designed('desktop')['style']['font']);
        // والجوال له رأسه
        $this->assertSame('md', $this->store->fresh()->designed('mobile')['header']['logo']);
    }

    /** #75 و#76: اسم العلامة بجوار الشعار على الجوال بنص مختصر لكل لغة، ووضع العرض بلا زر، وتوسيط قسم الأقسام */
    public function test_brand_name_on_phones_theme_mode_and_centered_categories(): void
    {
        $this->save(['header_form' => 1, 'header' => ['name' => 1, 'name_text' => 'هاء', 'name_text_en' => 'HAA', 'name_size' => 'xl', 'logo' => 'md']], 'mobile')->assertSessionHasNoErrors();
        $this->get('/s/haa?device=mobile')->assertSee('lg:max-w-[20rem]" data-store-title>هاء<', false)
            ->assertSee('[data-store-header] [data-store-title]{font-size:1.25rem!important', false)
            ->assertSee('"toggle"', false)->assertSee('localStorage.theme = document.documentElement', false);
        $this->followingRedirects()->get('/s/haa?device=mobile&lang=en')->assertSee('data-store-title>HAA<', false);

        // #81: زر البحث يُخفى، وزر العميل أيقونة مع الاسم
        $this->save(['header_form' => 1, 'header' => ['name' => 1, 'search' => 0, 'account' => 'name', 'account_tone' => 'brand', 'logo' => 'md']], 'mobile')->assertSessionHasNoErrors();
        $h = $this->store->fresh()->designed('mobile')['header'];
        $this->assertSame([false, 'name', 'brand'], [$h['search'], $h['account'], $h['account_tone']]);
        $this->get('/s/haa?device=mobile')->assertDontSee('data-search-open aria-haspopup', false);
        $this->get('/s/haa?device=desktop')->assertSee('data-search-open aria-haspopup', false);

        // بلا نص: اسم العلامة بلغة الصفحة
        $this->save(['header_form' => 1, 'header' => ['name' => 1, 'name_text' => '', 'logo' => 'md']], 'mobile');
        $this->assertNull($this->store->fresh()->designed('mobile')['header']['name_text']);

        foreach (['auto', 'light', 'dark'] as $mode) {
            $this->save(['style_form' => 1, 'style' => ['mode' => $mode, 'scale' => 'md', 'heading' => 'md']], 'general')->assertSessionHasNoErrors();
            $this->get('/s/haa?device=desktop')->assertSee('"'.$mode.'"', false)->assertDontSee('localStorage.theme = document.documentElement', false);
        }
        $this->save(['style_form' => 1, 'style' => ['mode' => 'night']], 'general')->assertSessionHasErrors('style.mode');
    }

    /** TAS-2976: موضع الشعار لكل جهاز — البداية افتراضيًا، والوسط بجانبين متساويين، والنهاية بعد الأيقونات */
    public function test_logo_position_per_device(): void
    {
        $this->assertSame('start', $this->store->designed('mobile')['header']['logo_at']);
        $this->get('/s/haa?device=mobile')->assertSee('data-logo-at="start"', false);

        $this->save(['header_form' => 1, 'header' => ['logo' => 'md', 'logo_at' => 'center']], 'mobile')->assertSessionHasNoErrors();
        $this->save(['header_form' => 1, 'header' => ['logo' => 'md', 'logo_at' => 'end']], 'desktop')->assertSessionHasNoErrors();
        $this->assertSame(['center', 'end'], [$this->store->fresh()->designed('mobile')['header']['logo_at'], $this->store->fresh()->designed('desktop')['header']['logo_at']]);
        // الموضعان معًا في الصفحة، والعرض يختار (مراجعة 18/12): جوال بمتصفح سطح المكتب أو نافذة ضيقة يأخذ موضع الجوال
        foreach (['/s/haa?device=mobile' => 'center', '/s/haa?device=desktop' => 'end', '/s/haa' => 'end'] as $url => $at) {
            $this->get($url)->assertSee('order-none ms-0 max-w-[45%] justify-center lg:order-last lg:ms-auto lg:max-w-none lg:justify-start" data-store-home data-logo-at="'.$at.'" data-logo-m="center" data-logo-d="end"', false)
                ->assertSee('flex shrink-0 items-center gap-0.5 ms-0 flex-1 basis-0 justify-end lg:ms-0 lg:flex-none lg:basis-auto lg:justify-start', false)
                ->assertSee('class="flex min-w-0 flex-1 basis-0 lg:contents items-center gap-2 lg:gap-3" data-head-start', false);
        }

        $this->save(['header_form' => 1, 'header' => ['logo_at' => 'top']], 'mobile')->assertSessionHasErrors('header.logo_at');
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'mobile']))->assertSee('name="header[logo_at]" value="center" class="sr-only" checked', false);
    }

    /** TAS-2976: عنوان فرعي وعنوان إنجليزي لكل قسم، ومحاذاة العناوين ومكان «عرض الكل» */
    public function test_section_subtitles_alignment_and_view_all_place(): void
    {
        $sections = [['key' => 'best', 'on' => 1, 'title' => 'الأكثر طلبًا', 'title_en' => 'Most wanted', 'subtitle' => 'بكجات بأسعار مخفضة', 'subtitle_en' => ''], ['key' => 'all', 'on' => 1, 'title_en' => 'Everything', 'subtitle' => 'كل ما في المتجر']];
        $this->save(['sections' => $sections], 'desktop')->assertSessionHasNoErrors();
        $best = collect($this->store->fresh()->designed('desktop')['sections'])->firstWhere('key', 'best');
        $this->assertSame(['الأكثر طلبًا', 'Most wanted', 'بكجات بأسعار مخفضة', null], [$best['title_ar'], $best['title_en'], $best['subtitle_ar'], $best['subtitle_en']]);

        $this->get('/s/haa?device=desktop')->assertSee('data-sec-head="start"', false)->assertSee('data-sec-more="side"', false);
        $this->followingRedirects()->get('/s/haa?device=desktop&lang=en')->assertSee('Everything')->assertSee('كل ما في المتجر');

        $this->save(['style_form' => 1, 'style' => ['head_align' => 'center', 'more_at' => 'bottom', 'scale' => 'md', 'heading' => 'md']], 'general')->assertSessionHasNoErrors();
        $this->get('/s/haa?device=desktop')->assertSee('data-sec-head="center"', false)->assertSee('data-sec-more="bottom"', false)->assertDontSee('data-sec-more="side"', false);
        $this->save(['style_form' => 1, 'style' => ['more_at' => 'top']], 'general')->assertSessionHasErrors('style.more_at');
        $this->save(['sections' => [['key' => 'best', 'on' => 1, 'subtitle' => str_repeat('ا', 121)]]], 'desktop')->assertSessionHasErrors('sections.0.subtitle');

        // بنر طرق الدفع: مطفأ افتراضيًا، ويظهر بالدفع عند الاستلام على الأقل حين يفعّله التاجر
        $this->get('/s/haa?device=desktop')->assertDontSee('data-section="payments"', false);
        $this->save(['sections' => [['key' => 'payments', 'on' => 1, 'subtitle' => 'ادفع كما تحب']]], 'desktop')->assertSessionHasNoErrors();
        $this->get('/s/haa?device=desktop')->assertSee('data-section="payments"', false)->assertSee('Many secure ways to pay')->assertSee('ادفع كما تحب'); // الجلسة بالإنجليزية من الطلب السابق
    }

    /** TAS-2976: لون زر «أضف للسلة» وشكله على البطاقة */
    public function test_card_cart_button_color_and_shape(): void
    {
        $this->save(['ls_form' => 1, 'ls' => ['card' => ['btn_bg' => '#FACC15', 'btn_bg_on' => 1, 'btn_bg_dark_on' => 0, 'btn' => 'solid', 'btn_shape' => 'square']]])->assertSessionHasNoErrors();
        $c = $this->store->fresh()->designed('desktop')['listing']['card'];
        $this->assertSame(['#facc15', null, 'solid', 'square'], [$c['btn_bg'], $c['btn_bg_dark'], $c['btn'], $c['btn_shape']]);
        $this->get('/s/haa?device=desktop')
            ->assertSee('html:not(.dark) .store-card [data-add]:not([data-add=""]){background-color:#facc15!important;border-color:#facc15!important;color:#09090b!important}', false)
            ->assertSee('.dark .store-card [data-add]:not([data-add=""]){background-color:#facc15', false)
            ->assertSee('.store-card [data-add]:not([data-add=""]){border-radius:0!important}', false);

        $this->save(['ls_form' => 1, 'ls' => ['card' => ['btn' => 'outline', 'btn_shape' => 'auto']]])->assertSessionHasNoErrors();
        $this->get('/s/haa?device=desktop')->assertSee('{background-color:transparent!important;border:1.5px solid currentColor!important;color:inherit!important}', false)->assertDontSee('border-radius:0!important', false);
        $this->save(['ls_form' => 1, 'ls' => ['card' => ['btn' => 'ghost']]])->assertSessionHasErrors('ls.card.btn');
    }

    public function test_design_page_shows_the_new_panels_in_both_languages(): void
    {
        $this->actingAs($this->owner);
        $this->get(route('online-stores.design', [$this->store, 'device' => 'desktop']))->assertOk()
            ->assertSee('data-intro-card', false)->assertSee('data-perks-card', false)->assertSee('data-header-card', false)->assertSee('name="hero_cols"', false)
            ->assertSee('name="ls[card][bg_on]"', false)->assertSee('الواجهة الرئيسية');
        $this->get(route('online-stores.design', [$this->store, 'device' => 'general']))->assertOk()->assertSee('data-style-card', false)->assertSee('name="style[font]"', false);
        $this->withSession(['locale' => 'en'])->get(route('online-stores.design', [$this->store, 'device' => 'mobile']))->assertOk()->assertSee('Main hero')->assertSee('Service phrases');
    }
}
