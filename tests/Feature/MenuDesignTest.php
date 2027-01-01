<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Support\MenuArt;
use App\Support\MenuDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** تصميم المنيو (TAS-2963): القوالب، والحفظ للمنشأة وللفرع، والغلاف ووسائطه، والمعاينة، وأثره في المنيو العام والطاولة، وأدوات المساعد */
class MenuDesignTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $riyadh;

    private Branch $jeddah;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم التصميم', 'owner_name' => 'سالم', 'email' => 'design@food.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'design@food.test')->first();
        $est = $this->owner->establishment_id;
        $this->riyadh = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est))->first()->branch;
        $this->riyadh->forceFill(['name' => 'فرع الرياض'])->save();
        $this->jeddah = tap($this->riyadh->replicate(['public_id', 'menu_token']), fn ($b) => $b->forceFill(['name' => 'فرع جدة', 'code' => 'JED'])->save());
        $this->actingAs($this->owner);
        $this->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1, 'description' => 'لحم وجبن وخس'])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $est, 'sku' => 'B1'])->first();
        $this->burger->forceFill(['menu_tags' => ['new', 'spicy', 'vegetarian'], 'calories' => 650])->save();
        $grills = Category::create(['establishment_id' => $est, 'name' => 'مشويات']);
        $this->post(route('products.store'), ['name' => 'كباب', 'sku' => 'K1', 'type' => 'service', 'unit' => 'حبة', 'price' => 40, 'is_active' => 1, 'category_id' => $grills->id])->assertSessionHasNoErrors();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function form(array $over = []): array
    {
        $d = MenuDesign::preset($over['template'] ?? 'classic');

        return array_replace_recursive([
            'template' => $d['template'], 'mode' => $d['mode'], 'font' => $d['font'], 'font_head' => $d['font_head'], 'radius' => $d['radius'], 'shadow' => $d['shadow'],
            'cats' => $d['cats'], 'items' => $d['items'],
            'light' => collect($d['light'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'dark' => collect($d['dark'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'cover' => ['on' => (int) $d['cover']['on'], 'logo' => 1, 'height' => $d['cover']['height'], 'overlay' => $d['cover']['overlay']],
            'show' => array_map('intval', $d['show']), 'badges' => array_map('intval', $d['badges']),
        ], $over);
    }

    private function menu(Branch $b)
    {
        return $this->get(route('branch.menu', $b->fresh()->menu_token ?: tap($b)->renewMenuToken()->menu_token));
    }

    public function test_page_shows_templates_and_saving_the_general_design_changes_every_following_branch(): void
    {
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()
            ->assertSee('data-design-form', false)->assertSee('داكن فاخر')->assertSee('قائمة نصية')->assertSee('data-design-frame', false);

        $this->put(route('menu-settings.design.save'), $this->form(['template' => 'modern', 'cover' => ['title' => 'بيت البرجر', 'tagline' => 'نكهات البيت', 'title_en' => 'Burger House']]))
            ->assertSessionHasNoErrors()->assertRedirect(route('menu-settings.design', ['branch' => 'default']));
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame(['modern', 'card', 'grid', '#0f766e', 'بيت البرجر'], [$d['template'], $d['items'], $d['cats'], $d['light']['accent'], $d['cover']['title']]);

        auth()->logout();
        foreach ([$this->riyadh, $this->jeddah] as $b) {
            $this->menu($b)->assertOk()->assertSee('data-menu-design="modern"', false)->assertSee('data-items="card"', false)->assertSee('data-cat-grid', false)
                ->assertSee('data-menu-cover', false)->assertSee('بيت البرجر')->assertSee('نكهات البيت')->assertSee('--color-brand-600:#0f766e', false);
        }
        // رمز الطاولة يأخذ تصميم فرعه
        $table = DiningTable::where('branch_id', $this->riyadh->id)->firstOrFail();
        $this->get(route('table.menu', $table->qr_token))->assertOk()->assertSee('data-menu-design="modern"', false)->assertSee('بيت البرجر');
    }

    public function test_branch_design_is_independent_and_can_follow_again(): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['branch' => $this->jeddah->id, 'mode_follow' => 'custom', 'template' => 'text']))->assertSessionHasNoErrors();
        $this->assertTrue(MenuDesign::custom($this->jeddah->fresh()));
        $this->assertSame('text', MenuDesign::for($this->jeddah->fresh())['items']);
        $this->get(route('menu-settings.design', ['branch' => $this->jeddah->id]))->assertOk()->assertSee('تصميم خاص بالفرع');

        auth()->logout();
        $this->menu($this->jeddah)->assertSee('data-items="text"', false)->assertSee('md-leader', false)->assertDontSee('class="md-bg"', false);
        $this->menu($this->riyadh)->assertSee('data-items="row"', false)->assertSee('data-menu-design="classic"', false);

        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), ['branch' => $this->jeddah->id, 'mode_follow' => 'default'])->assertSessionHasNoErrors();
        $this->assertNull($this->jeddah->fresh()->menu_design);

        // فرع منشأة أخرى غير متاح، ومستخدم بلا صلاحية الإعدادات ممنوع
        $other = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->actingAs($other)->put(route('menu-settings.design.save'), $this->form(['branch' => $this->jeddah->id]))->assertNotFound();
    }

    public function test_badges_and_item_details_follow_the_design(): void
    {
        auth()->logout();
        $this->menu($this->riyadh)->assertSee('جديد')->assertSee('🌶 حار')->assertSee('نباتي')->assertSee('650 سعرة')->assertSee('لحم وجبن وخس');

        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form([
            'badges' => ['spicy' => 0, 'other' => 0], 'show' => ['cal' => 0, 'desc' => 0], 'mode' => 'dark', 'radius' => 'none', 'shadow' => 'strong',
        ]))->assertSessionHasNoErrors();
        auth()->logout();
        $html = $this->menu($this->riyadh)->assertOk()->assertSee('جديد')->assertDontSee('🌶 حار')->assertDontSee('>نباتي<', false)->assertDontSee('650 سعرة')->assertDontSee('text-slate-500">لحم وجبن وخس', false)->getContent();
        $this->assertStringContainsString("document.documentElement.classList.add('dark');", $html);
        $this->assertStringContainsString('--md-r:0px', $html);
        $this->assertStringContainsString('.md-chip{border-radius:0}', $html);
    }

    public function test_cover_image_and_video_upload_serve_and_remove(): void
    {
        Storage::fake('local');
        $mp4 = UploadedFile::fake()->create('clip.mp4', 300, 'video/mp4');
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form([
            'cover' => ['on' => 1], 'cover_image' => UploadedFile::fake()->image('cover.jpg', 1600, 700), 'cover_video' => $mp4,
        ]))->assertSessionHasNoErrors();
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        Storage::disk('local')->assertExists([$d['cover']['image'], $d['cover']['video']]);
        $this->assertMatchesRegularExpression('#^menu-media/\d+-[a-z0-9]{16}\.webp$#', $d['cover']['image']);

        auth()->logout();
        $this->menu($this->riyadh)->assertSee('data-cover-video', false)->assertSee(route('menu.media', basename($d['cover']['image'])), false);
        $this->get(route('menu.media', basename($d['cover']['image'])))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get(route('menu.media', basename($d['cover']['video'])))->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->get('/media/menu/1-aaaaaaaaaaaaaaaa.webp')->assertNotFound();

        // ملف غير صالح يُرفض، والحذف يزيل الملف
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['cover_video' => UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')]))->assertSessionHasErrors('cover_video');
        $this->put(route('menu-settings.design.save'), $this->form(['cover' => ['on' => 1], 'cover_video_remove' => 1]))->assertSessionHasNoErrors();
        $this->assertNull(MenuDesign::defaults($this->owner->establishment->fresh())['cover']['video']);
        Storage::disk('local')->assertMissing($d['cover']['video']);
        Storage::disk('local')->assertExists($d['cover']['image']);
    }

    public function test_preview_renders_without_saving_and_validates(): void
    {
        $this->actingAs($this->owner)->post(route('menu-settings.design.preview'), $this->form(['template' => 'photo', 'lang' => 'en']) + ['branch' => 'default'])
            ->assertOk()->assertSee('data-menu-design="photo"', false)->assertSee('data-items="large"', false)->assertSee('lang="en"', false)->assertDontSee('id="mCart"', false)
            // بلا شعار محفوظ: الحرف الأول معلَّم، فتضع الصفحة مكانه الشعار المختار قبل الحفظ (مراجعة TAS-3123)
            ->assertSee('data-menu-logo-initial="size-10 shrink-0 object-contain', false);
        $this->assertSame('classic', MenuDesign::defaults($this->owner->establishment->fresh())['template']);
        $this->post(route('menu-settings.design.preview'), $this->form(['template' => 'nope', 'light' => ['bg' => 'red', 'bg_on' => 1]]))->assertSessionHasErrors(['template', 'light.bg']);
        $this->get(route('menu-settings.design', ['lang' => 'en']))->assertOk();
    }

    public function test_assistant_reads_and_updates_the_design_with_undo(): void
    {
        $token = $this->connect(['products.read', 'products.order']);
        $get = $this->ok($token, 'get_menu_design');
        $this->assertSame(['default', 'classic'], [$get['branch'], $get['design']['template']]);
        $this->assertContains('luxe', $get['options']['template']);

        $dry = $this->ok($token, 'update_menu_design', ['template' => 'luxe', 'dry_run' => true]);
        $this->assertSame('dark', $dry['design']['mode']);
        $this->assertNull($this->owner->establishment->fresh()->settings['menu_design'] ?? null);

        $this->ok($token, 'update_menu_design', ['branch' => $this->jeddah->public_id, 'template' => 'luxe', 'design' => ['cover' => ['title' => 'المجلس'], 'light' => ['accent' => '#112233']]]);
        $d = MenuDesign::for($this->jeddah->fresh());
        $this->assertSame(['luxe', 'naskh', 'المجلس', '#112233'], [$d['template'], $d['font_head'], $d['cover']['title'], $d['light']['accent']]);
        $this->assertFalse(MenuDesign::custom($this->riyadh->fresh()));

        $this->assertTrue($this->tool($token, 'update_menu_design', ['design' => ['dark' => ['bg' => 'black']]])['error']);
        $this->ok($token, 'update_menu_design', ['branch' => $this->jeddah->public_id, 'follow_default' => true]);
        $this->assertNull($this->jeddah->fresh()->menu_design);
    }

    /** نموذج قالب بكل عناصر المنيو الإبداعي (TAS-2973) */
    private function creative(string $template, array $over = []): array
    {
        $d = MenuDesign::preset($template);

        return $this->form(array_replace_recursive([
            'template' => $template, 'font_title' => $d['font_title'],
            'cover' => ['on' => (int) $d['cover']['on'], 'style' => $d['cover']['style'], 'spaced' => (int) $d['cover']['spaced'], 'logo' => (int) $d['cover']['logo']],
            'art' => array_map(fn ($v) => is_bool($v) ? (int) $v : $v, $d['art']), 'decor' => $d['decor'], 'bg' => ['kind' => $d['bg']['kind']],
            'features' => ['on' => (int) $d['features']['on'], 'items' => $d['features']['items']], 'order' => $d['order'],
        ], $over));
    }

    public function test_creative_menu_renders_frames_price_badges_icons_features_and_decor(): void
    {
        $this->actingAs($this->owner)->put(route('products.update', $this->burger), ['name' => 'برجر لحم', 'name_en' => 'Beef Burger', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1, 'menu_form' => 1, 'menu_icon' => 'burger'])->assertSessionHasNoErrors();
        $this->assertSame('burger', $this->burger->fresh()->menu_icon);
        $this->put(route('products.update', $this->burger), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1, 'menu_form' => 1, 'menu_icon' => 'rocket'])->assertSessionHasErrors('menu_icon');
        $this->put(route('menu-settings.design.save'), $this->creative('homemade', ['cover' => ['title' => 'Cookie Me', 'tagline' => 'Homemade cookies']]))->assertSessionHasNoErrors();
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame(['homemade', 'arch', 'flower', 'playfair', 'plain', 3], [$d['template'], $d['art']['frame'], $d['art']['price'], $d['font_title'], $d['cover']['style'], count($d['features']['items'])]);

        auth()->logout();
        $html = $this->menu($this->riyadh)->assertOk()
            ->assertSee('data-cover-style="plain"', false)->assertSee('Cookie Me')->assertSee('md-spaced', false)
            ->assertSee('data-decor-top="bow"', false)->assertSee('data-decor-bottom="gingham_bow"', false)
            ->assertSee('md-frame md-frame-arch', false)->assertSee('md-price md-price-flower', false)->assertSee('ريال')
            ->assertSee('Beef Burger')->assertSee('md-icon', false)->assertSee("font-family:'Playfair Display'", false)
            ->assertSee('محضّر منزليًا بكل حب')->getContent();
        // شريط المزايا بعد الأصناف في هذا القالب، والسعر الصحيح بلا كسور
        $this->assertGreaterThan(strpos($html, 'id="c0"'), strpos($html, 'data-menu-features'));
        $this->assertMatchesRegularExpression('#data-price-badge>\s*<b class="md-t tabular-nums">30</b>#', $html);

        // المنيو الإنجليزي: نص الميزة بالإنجليزية، والاسم العربي تحت الإنجليزي
        $this->withHeader('Accept-Language', 'en')->menu($this->riyadh)->assertSee('Homemade with love')->assertSee('برجر لحم')->assertSee('SAR');
    }

    public function test_creative_options_off_hide_second_name_and_icons_and_order_moves_blocks(): void
    {
        $this->burger->forceFill(['name_en' => 'Beef Burger', 'menu_icon' => 'burger'])->save();
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->creative('homemade', [
            'art' => ['name2' => 0, 'icons' => 0], 'note' => ['text' => 'نخبز كل صباح'], 'order' => ['note', 'features', 'menu', 'popular', 'cats'],
        ]))->assertSessionHasNoErrors();
        auth()->logout();
        $html = $this->menu($this->riyadh)->assertOk()->assertDontSee('Beef Burger')->assertDontSee('md-icon size-6', false)->assertSee('نخبز كل صباح')->getContent();
        $this->assertLessThan(strpos($html, 'data-menu-features'), strpos($html, 'data-menu-note'));
        $this->assertLessThan(strpos($html, 'id="c0"'), strpos($html, 'data-menu-features'));
    }

    public function test_clean_caps_features_rejects_bad_values_and_template_keeps_merchant_text(): void
    {
        $d = MenuDesign::clean([
            'art' => ['frame' => 'star', 'price' => 'flower', 'price_pos' => 'nowhere'], 'decor' => ['top' => 'x', 'bottom' => 'wave'], 'bg' => ['kind' => 'video', 'image' => '../../.env'],
            'font_head' => 'comic', 'font_title' => 'ruqaa',
            'features' => ['on' => 1, 'items' => array_fill(0, 6, ['icon' => 'nope', 'text' => '  توصيل   سريع ']) + [2 => ['text' => '']]],
            'order' => ['menu', 'hack', 'menu', 'note'],
        ]);
        $this->assertSame(['none', 'flower', 'start', 'none', 'wave', 'plain', null, 'cairo', 'ruqaa'], [$d['art']['frame'], $d['art']['price'], $d['art']['price_pos'], $d['decor']['top'], $d['decor']['bottom'], $d['bg']['kind'], $d['bg']['image'], $d['font_head'], $d['font_title']]);
        $this->assertCount(MenuDesign::FEATURES_MAX, $d['features']['items']);
        $this->assertSame(['icon' => 'star', 'text' => 'توصيل سريع', 'text_en' => null, 'image' => null], $d['features']['items'][0]);
        $this->assertSame(['ways', 'search', 'contact', 'menu', 'note', 'slides', 'features', 'popular', 'offers', 'builder', 'cats'], $d['order']);

        // تبديل القالب يبقي مزايا التاجر ونصه، والمزايا الفارغة تُملأ بنماذج القالب الجديد
        $mine = MenuDesign::applyTemplate(['features' => ['items' => [['icon' => 'gift', 'text' => 'تغليف هدايا']]], 'note' => ['text' => 'أهلًا']], 'grocery');
        $this->assertSame(['grocery', 'تغليف هدايا', 'أهلًا'], [$mine['template'], $mine['features']['items'][0]['text'], $mine['note']['text']]);
        $this->assertSame('توصيل سريع', MenuDesign::applyTemplate([], 'grocery')['features']['items'][0]['text']);
    }

    public function test_a_feature_keeps_an_icon_from_the_big_library_and_the_picker_searches_it(): void
    {
        // طلب حسن #47: الأيقونة حسب الاسم، والبحث في مكتبة كبيرة
        $d = MenuDesign::clean(['features' => ['on' => 1, 'items' => [['icon' => 't-motorbike', 'text' => 'توصيل بالدباب'], ['icon' => 't-nope', 'text' => 'شيء']]]]);
        $this->assertSame(['t-motorbike', 'star'], array_column($d['features']['items'], 'icon'));
        $this->assertStringContainsString('<svg', (string) MenuArt::icon('t-motorbike'));

        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->assertSee('data-icon-q', false)->assertSee('icons\\/search', false);
        $this->put(route('menu-settings.design.save'), $this->form(['features' => ['on' => 1, 'items' => [['icon' => 't-motorbike', 'text' => 'توصيل بالدباب']]]]))->assertSessionHasNoErrors();
        $this->get(route('menu-settings.design'))->assertSee('<option value="t-motorbike" selected>', false);
        $this->post(route('menu-settings.design.preview'), $this->form(['features' => ['on' => 1, 'items' => [['icon' => 't-motorbike', 'text' => 'توصيل بالدباب']]]]))->assertOk()->assertSee('M2 16a3 3 0 1 0 6 0', false);
    }

    public function test_background_image_uploads_shows_and_is_removed(): void
    {
        Storage::fake('local');
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->creative('cafe', ['bg' => ['kind' => 'image'], 'bg_image' => UploadedFile::fake()->image('bg.jpg', 1200, 1600)]))->assertSessionHasNoErrors();
        $path = MenuDesign::defaults($this->owner->establishment->fresh())['bg']['image'];
        Storage::disk('local')->assertExists($path);
        auth()->logout();
        $this->menu($this->riyadh)->assertSee(route('menu.media', basename($path)), false)->assertSee("font-family:'Reem Kufi'", false);
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->creative('cafe', ['bg_image_remove' => 1]))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($path);
        $this->put(route('menu-settings.design.save'), $this->creative('cafe', ['bg' => ['kind' => 'marble'], 'features' => ['items' => [['icon' => 'x', 'text' => 'a']]]]))->assertSessionHasErrors(['bg.kind', 'features.items.0.icon']);
        $this->get(route('menu-settings.design'))->assertOk()->assertSee('شريط المزايا')->assertSee('data-order', false)->assertSee('data-undo', false);
    }

    public function test_assistant_sets_creative_design_and_item_icon(): void
    {
        $token = $this->connect(['products.read', 'products.order', 'products.write']);
        $get = $this->ok($token, 'get_menu_design');
        $this->assertContains('homemade', $get['options']['template']);
        $this->assertContains('flower', $get['options']['art.price']);
        $this->ok($token, 'update_menu_design', ['template' => 'homemade', 'design' => ['features' => ['items' => [['icon' => 'gift', 'text' => 'تغليف مجاني']]], 'order' => ['features', 'menu'], 'art' => ['price' => 'circle']]]);
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame([['icon' => 'gift', 'text' => 'تغليف مجاني', 'text_en' => null, 'image' => null]], $d['features']['items']);
        // الكتل الجديدة (TAS-3046) في الأول إن غابت عن الترتيب المرسل
        $this->assertSame(['ways', 'search', 'contact', 'slides', 'features', 'menu', 'popular', 'offers', 'builder', 'cats', 'note'], $d['order']);
        $this->assertSame(['circle', 'arch'], [$d['art']['price'], $d['art']['frame']]);

        $this->ok($token, 'save_product', ['product' => $this->burger->public_id, 'menu_icon' => 'fire']);
        $this->assertSame('fire', $this->burger->fresh()->menu_icon);
        $this->ok($token, 'save_product', ['product' => $this->burger->public_id, 'menu_icon' => 'none']);
        $this->assertNull($this->burger->fresh()->menu_icon);
    }

    public function test_add_button_adds_directly_by_default_and_the_merchant_or_assistant_can_make_it_open_details(): void
    {
        $this->riyadh->forceFill(['menu_ordering' => ['pickup' => ['on' => true]]])->save();
        $this->assertSame('add', MenuDesign::for($this->riyadh->fresh())['add_button']);
        $this->menu($this->riyadh)->assertOk()->assertSee('data-add="'.$this->burger->id.'"', false)->assertSee('ADD_DIRECT = true', false);

        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->assertSee('name="add_button"', false)->assertSee('يفتح تفاصيل الصنف');
        $this->put(route('menu-settings.design.save'), $this->form(['add_button' => 'open']))->assertSessionHasNoErrors();
        $this->assertSame('open', MenuDesign::defaults($this->owner->establishment->fresh())['add_button']);
        $this->put(route('menu-settings.design.save'), $this->form(['add_button' => 'cart']))->assertSessionHasErrors('add_button');
        // تبديل القالب لا يغيّر اختيار التاجر
        $this->assertSame('open', MenuDesign::applyTemplate(MenuDesign::defaults($this->owner->establishment->fresh()), 'luxe')['add_button']);
        auth()->logout();
        $this->menu($this->riyadh)->assertSee('ADD_DIRECT = false', false);

        $token = $this->connect(['products.read', 'products.order']);
        $this->assertContains('open', $this->ok($token, 'get_menu_design')['options']['add_button']);
        $this->ok($token, 'update_menu_design', ['design' => ['add_button' => 'add']]);
        $this->assertSame('add', MenuDesign::defaults($this->owner->establishment->fresh())['add_button']);
    }

    public function test_price_note_is_hidden_by_default_follows_vat_when_shown_and_item_window_closes_from_the_image(): void
    {
        $est = $this->owner->establishment;
        $this->menu($this->riyadh)->assertOk()->assertDontSee('data-price-note', false)->assertSee('data-gal-close', false)->assertSee('id="mItemX"', false);

        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['show' => ['price_note' => 1]]))->assertSessionHasNoErrors();
        auth()->logout();
        $est->forceFill(['vat_number' => null])->save();
        $this->menu($this->riyadh)->assertSee('الأسعار بالريال السعودي.');
        $est->forceFill(['vat_number' => '300000000000003', 'prices_include_vat' => false])->save();
        $this->menu($this->riyadh)->assertSee('الأسعار بالريال السعودي ولا تشمل ضريبة القيمة المضافة.');
    }

    public function test_merchant_writes_the_currency_line_in_arabic_and_english_and_empty_falls_back_to_the_automatic_text(): void
    {
        $est = $this->owner->establishment;
        $est->forceFill(['vat_number' => null])->save();
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()
            ->assertSee('name="price_note[text]"', false)->assertSee('name="price_note[text_en]"', false)->assertSee('placeholder="Prices are in Saudi riyals."', false);

        $this->put(route('menu-settings.design.save'), $this->form(['show' => ['price_note' => 1], 'price_note' => ['text' => 'كل الأسعار بالريال وتشمل التغليف', 'text_en' => 'All prices in SAR, packaging included']]))->assertSessionHasNoErrors();
        $this->assertSame('كل الأسعار بالريال وتشمل التغليف', MenuDesign::defaults($est->fresh())['price_note']['text']);
        auth()->logout();
        $token = $this->riyadh->fresh()->menu_token ?: tap($this->riyadh)->renewMenuToken()->menu_token;
        $this->menu($this->riyadh)->assertSee('كل الأسعار بالريال وتشمل التغليف')->assertDontSee('الأسعار بالريال السعودي.');
        $this->followingRedirects()->get(route('branch.menu', $token).'?lang=en')->assertSee('All prices in SAR, packaging included');

        // بلا نص إنجليزي: الصفحة الإنجليزية تعرض النص التلقائي المترجم لا النص العربي
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['show' => ['price_note' => 1], 'price_note' => ['text' => 'كل الأسعار بالريال', 'text_en' => '']]))->assertSessionHasNoErrors();
        auth()->logout();
        $this->followingRedirects()->get(route('branch.menu', $token).'?lang=en')->assertSee('Prices are in Saudi riyals.')->assertDontSee('كل الأسعار بالريال');

        // الإخفاء يبقى بيد التاجر
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['show' => ['price_note' => 0], 'price_note' => ['text' => 'كل الأسعار بالريال']]))->assertSessionHasNoErrors();
        auth()->logout();
        $this->menu($this->riyadh)->assertDontSee('data-price-note', false);
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['price_note' => ['text' => str_repeat('ر', MenuDesign::PRICE_NOTE_MAX + 1)]]))->assertSessionHasErrors('price_note.text');
    }

    public function test_merchant_picks_the_search_phrase_fixed_or_rotating_in_both_languages(): void
    {
        $token = $this->riyadh->fresh()->menu_token ?: tap($this->riyadh)->renewMenuToken()->menu_token;
        $en = fn () => $this->followingRedirects()->get(route('branch.menu', $token).'?lang=en')->assertOk();
        $ar = fn () => $this->followingRedirects()->get(route('branch.menu', $token).'?lang=ar')->assertOk();
        // الافتراضي كما هو: «ابحث في القائمة» بلا حركة
        $ar()->assertSee('placeholder="ابحث في القائمة"', false)->assertDontSee('data-hints=', false);
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->assertSee('data-search-hint', false)->assertSee('name="search_hint[phrases][]"', false);

        $this->put(route('menu-settings.design.save'), $this->form(['search_hint' => ['mode' => 'fixed', 'text' => 'ابحث عن الكوكيز المفضل لك', 'text_en' => 'Find your cookie']]))->assertSessionHasNoErrors();
        auth()->logout();
        $ar()->assertSee('placeholder="ابحث عن الكوكيز المفضل لك" aria-label="ابحث في القائمة"', false)->assertDontSee('data-hints=', false);
        $en()->assertSee('placeholder="Find your cookie"', false);

        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['search_hint' => ['mode' => 'rotate', 'source' => 'custom', 'effect' => 'slide', 'speed' => 'fast',
            'phrases' => ['ابحث عن بكج مكس…', ' ', 'جرّب كوكيز ماتشا…', '', '', ''], 'phrases_en' => ['Search for a mix box…', '', '', '', '', '']]]))->assertSessionHasNoErrors();
        $sh = MenuDesign::defaults($this->owner->establishment->fresh())['search_hint'];
        $this->assertSame([['ابحث عن بكج مكس…', 'جرّب كوكيز ماتشا…'], ['Search for a mix box…'], 'slide', 'fast'], [$sh['phrases'], $sh['phrases_en'], $sh['effect'], $sh['speed']]);
        auth()->logout();
        $ar()->assertSee('placeholder="ابحث عن بكج مكس…"', false)
            ->assertSee('data-hints="'.e(json_encode(['ابحث عن بكج مكس…', 'جرّب كوكيز ماتشا…'], JSON_UNESCAPED_UNICODE)).'" data-hint-fx="slide" data-hint-ms="2000"', false)
            ->assertSee("matchMedia('(prefers-reduced-motion: reduce)')", false);
        // عبارة إنجليزية واحدة: ثابتة بلا حركة
        $en()->assertSee('placeholder="Search for a mix box…"', false)->assertDontSee('data-hints=', false);

        // من الأكثر طلبًا: «جرّب <الصنف>» بأسماء أصناف «الأكثر طلبًا» المختارة
        $ids = Product::query()->where('establishment_id', $this->owner->establishment_id)->orderBy('id')->take(2)->pluck('name', 'id');
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['popular' => ['source' => 'manual', 'ids' => $ids->keys()->all()], 'search_hint' => ['mode' => 'rotate', 'source' => 'popular']]))->assertSessionHasNoErrors();
        auth()->logout();
        $ar()->assertSee(e('جرّب '.$ids->first()), false)->assertSee('data-hint-fx="type"', false);

        // التحقق: الطول والعدد والقيم المقبولة
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['search_hint' => ['mode' => 'rotate', 'phrases' => array_fill(0, MenuDesign::SEARCH_HINT_COUNT + 1, 'عبارة')]]))->assertSessionHasErrors('search_hint.phrases');
        $this->put(route('menu-settings.design.save'), $this->form(['search_hint' => ['mode' => 'fixed', 'text' => str_repeat('ع', MenuDesign::SEARCH_HINT_MAX + 1)]]))->assertSessionHasErrors('search_hint.text');
        $this->put(route('menu-settings.design.save'), $this->form(['search_hint' => ['mode' => 'blink', 'effect' => 'spin']]))->assertSessionHasErrors(['search_hint.mode', 'search_hint.effect']);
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

    /** TAS-3123: تنسيق شريط المزايا وصورة كل ميزة، والقص بالمقاس المقترح للشعار والغلاف والخلفية */
    public function test_features_strip_style_and_images_save_render_and_validate(): void
    {
        Storage::fake('local');
        $items = [['icon' => 'truck', 'text' => 'توصيل سريع'], ['icon' => 'star', 'text' => 'محضّر منزليًا'], ['icon' => 'gift', 'text' => 'تغليف']];
        $style = ['bg' => 'color', 'bg_color' => '#FFEEDD', 'shape' => 'square', 'dividers' => 0, 'icon_color' => '#aa0000', 'icon_color_on' => 1, 'text_color' => '#123456', 'text_color_on' => 0, 'icon_size' => 'lg', 'per_row' => '2'];
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->creative('cafe', [
            'features' => ['on' => 1, 'items' => $items, 'style' => $style],
            'features_image' => [1 => UploadedFile::fake()->image('badge.png', 400, 400)],
        ]))->assertSessionHasNoErrors();
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame(['bg' => 'color', 'bg_color' => '#ffeedd', 'shape' => 'square', 'dividers' => false, 'icon_color' => '#aa0000', 'text_color' => null, 'icon_size' => 'lg', 'per_row' => '2'], $d['features']['style']);
        $img = $d['features']['items'][1]['image'];
        $this->assertNull($d['features']['items'][0]['image']);
        Storage::disk('local')->assertExists($img);
        $this->assertSame([256, 256], array_slice(getimagesizefromstring(Storage::disk('local')->get($img)), 0, 2));

        auth()->logout();
        $html = $this->menu($this->riyadh)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/repeat\(2, minmax\(0, 1fr\)\);--ft-bg:#ffeedd;--ft-ic:#aa0000" data-bg="color" data-shape="square"\s+data-rows/', $html);
        $this->assertStringContainsString(route('menu.media', basename($img)), $html);
        $this->assertSame(2, substr_count($html, 'text-center md-ft-first'));

        // الحفظ التالي يبقي الصورة من الحقل المخفي، ومسار منشأة أخرى لا يُقبل، والحذف يزيل الملف
        $this->actingAs($this->owner);
        $keep = $items;
        $keep[1]['image'] = $img;
        $keep[2]['image'] = 'menu-media/999999-aaaaaaaaaaaaaaaa.webp';
        $this->put(route('menu-settings.design.save'), $this->creative('cafe', ['features' => ['on' => 1, 'items' => $keep, 'style' => $style]]))->assertSessionHasNoErrors();
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame([null, $img, null], array_column($d['features']['items'], 'image'));
        $this->put(route('menu-settings.design.save'), $this->creative('cafe', ['features' => ['on' => 1, 'items' => $keep, 'style' => $style], 'features_image_remove' => [1 => 1]]))->assertSessionHasNoErrors();
        $this->assertNull(MenuDesign::defaults($this->owner->establishment->fresh())['features']['items'][1]['image']);
        Storage::disk('local')->assertMissing($img);

        // قيم غير صالحة تُرفض
        $this->put(route('menu-settings.design.save'), $this->creative('cafe', ['features' => ['on' => 1, 'items' => $items, 'style' => ['bg' => 'glass', 'shape' => 'star', 'icon_size' => 'xl', 'per_row' => 7, 'bg_color' => 'red']], 'features_image' => [0 => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]]))
            ->assertSessionHasErrors(['features.style.bg', 'features.style.shape', 'features.style.icon_size', 'features.style.per_row', 'features.style.bg_color', 'features_image.0']);
        // التصميم القديم بلا تنسيق يأخذ الافتراضي
        $this->assertSame(MenuDesign::FEATURE_STYLE, MenuDesign::clean(['features' => ['on' => true, 'items' => $items]])['features']['style']);

        // صفحة التصميم: القص بالمقاس المقترح وإزالة الخلفية للشعار، ومحرر التنسيق
        $this->get(route('menu-settings.design'))->assertOk()
            ->assertSee('data-crop="512x512"', false)->assertSee('data-crop-clear="auto"', false)->assertSee('data-crop="1600x900,1600x600"', false)->assertSee('data-crop="1080x1920,1920x1080"', false)
            ->assertSee('data-features-style', false)->assertSee('تنسيق الشريط')->assertSee('data-ft-pos="top"', false);
        $this->owner->forceFill(['ui_prefs' => ['locale' => 'en']])->save();
        $this->actingAs($this->owner->fresh())->get(route('menu-settings.design'))->assertOk()->assertSee('Strip style')->assertSee('Suggested size 512×512', false);
    }

    /** TAS-3411: شكل شريط المزايا (بطاقة، أو إطار بلا خلفية، أو بلا خلفية ولا إطار) والفواصل، من الصفحة ومن MCP */
    public function test_features_strip_shape_without_background_from_page_and_mcp(): void
    {
        $items = [['icon' => 'home', 'text' => 'محضّر منزليًا'], ['icon' => 'star', 'text' => 'مكونات عالية الجودة']];
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()
            ->assertSee('شكل الشريط')->assertSee('بطاقة بلون خفيف')->assertSee('إطار بلا خلفية')->assertSee('بلا خلفية ولا إطار');
        foreach (['tint' => true, 'border' => false, 'none' => true, 'none ' => false] as $bg => $div) {
            $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->creative('cafe', [
                'features' => ['on' => 1, 'items' => $items, 'style' => ['bg' => trim($bg), 'shape' => 'pill', 'dividers' => (int) $div, 'icon_size' => 'md', 'per_row' => 'auto']],
            ]))->assertSessionHasNoErrors();
            $this->assertSame(trim($bg), MenuDesign::defaults($this->owner->establishment->fresh())['features']['style']['bg']);
            auth()->logout();
            $html = $this->menu($this->riyadh)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/data-bg="'.trim($bg).'" data-shape="pill"\s+'.($div ? 'data-div' : '').'\s*data-menu-features/', $html);
        }
        $this->assertStringContainsString('.md-features[data-bg=none]{background:none;border-color:transparent', $html);

        // MCP: الشكل نفسه بالمفتاح style، والقيمة غير المعروفة تعود إلى الافتراضي
        $before = MenuDesign::defaults($this->owner->establishment->fresh())['features']['items'];
        $token = $this->connect(['products.read', 'products.order']);
        $this->assertStringContainsString('border|none', collect($this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->json('result.tools'))->firstWhere('name', 'update_menu_design')['description']);
        $this->ok($token, 'update_menu_design', ['design' => ['features' => ['style' => ['bg' => 'border', 'dividers' => false]]]]);
        $this->assertSame(['border', false], array_values(array_intersect_key(MenuDesign::defaults($this->owner->establishment->fresh())['features']['style'], ['bg' => 1, 'dividers' => 1])));
        $this->assertSame($before, MenuDesign::defaults($this->owner->establishment->fresh())['features']['items']);
        $this->ok($token, 'update_menu_design', ['design' => ['features' => ['style' => ['bg' => 'glass']]]]);
        $this->assertSame(MenuDesign::FEATURE_STYLE['bg'], MenuDesign::defaults($this->owner->establishment->fresh())['features']['style']['bg']);
    }

    /** TAS-3123: مؤشر التحميل بهوية المنشأة: أول حرف بلا شعار، والشعار المقصوص بلا خلفية، وبلون تمييز المنيو */
    public function test_brand_loader_uses_the_establishment_logo_or_letter_and_color(): void
    {
        $est = $this->owner->establishment;
        $html = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-brand-loader>\s*<div class="bl-box">.*?<span class="bl-letter">'.mb_substr($est->fresh()->brandLabel(), 0, 1).'<\/span>/su', $html);

        Storage::fake('local');
        $png = UploadedFile::fake()->image('l.png', 200, 200);
        Storage::disk('local')->put('logos/brand.png', (string) file_get_contents($png->getRealPath()));
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/brand.png']])]);
        $this->get(route('dashboard'))->assertOk()->assertSee('theme=fill', false)->assertSee('data-brand-loader-logo', false);

        auth()->logout();
        $this->menu($this->riyadh)->assertOk()->assertSee('--bl-c: var(--md-accent)', false)->assertSee('data-brand-loader-logo', false);
    }

    public function test_header_logo_has_no_white_box_by_default_and_the_order_type_buttons_can_move_to_checkout(): void
    {
        $this->riyadh->forceFill(['menu_ordering' => ['pickup' => ['on' => true], 'curbside' => ['on' => true]]])->save();
        Storage::fake('local');
        $png = UploadedFile::fake()->image('l.png', 200, 200);
        Storage::disk('local')->put('logos/brand.png', (string) file_get_contents($png->getRealPath()));
        $est = $this->owner->establishment;
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/brand.png']])]);
        // الشعار في الشريط بلا مربع أبيض، وأزرار طريقة الطلب في الصفحة (طلب حسن 12/12)
        $this->menu($this->riyadh)->assertOk()->assertSee('data-logo-frame="none"', false)->assertSee('data-way-select', false)->assertSee('<option value="pickup">', false);

        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->assertSee('data-header-logo-frame', false)->assertSee('data-ways-pos', false);
        $this->put(route('menu-settings.design.save'), $this->form(['header' => ['set' => 1, 'items' => ['logo', 'name', 'search'], 'logo_frame' => 'card'], 'ways_pos' => 'off']))->assertSessionHasNoErrors();
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame(['card', 'off'], [$d['header']['logo_frame'], $d['ways_pos']]);
        $this->put(route('menu-settings.design.save'), $this->form(['ways_pos' => 'top', 'header' => ['logo_frame' => 'square']]))->assertSessionHasErrors(['ways_pos', 'header.logo_frame']);
        auth()->logout();
        // بلا أزرار: لا كتلة في الصفحة ولا نافذة عند الفتح، والطريقة تُسأل عند الإرسال
        $this->menu($this->riyadh)->assertOk()->assertSee('data-logo-frame="card"', false)->assertDontSee('data-way-pick="', false)->assertSee('id="mWay"', false);
    }

    /** أيقونة بطاقة الطريقة (TAS-3402): بجوار الاسم افتراضيًا، أو فوقه، أو بلا أيقونة، باختيار التاجر */
    public function test_way_card_icon_position_is_the_merchants_choice(): void
    {
        $this->riyadh->forceFill(['menu_ordering' => ['pickup' => ['on' => true], 'curbside' => ['on' => true]]])->save();
        $this->assertSame('side', MenuDesign::defaults($this->owner->establishment)['ways_icon']);
        $this->menu($this->riyadh)->assertOk()->assertSee('data-way-icon="side"', false);

        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->assertSee('name="ways_icon"', false);
        $this->put(route('menu-settings.design.save'), $this->form(['ways_icon' => 'top']))->assertSessionHasNoErrors();
        $this->assertSame('top', MenuDesign::defaults($this->owner->establishment->fresh())['ways_icon']);
        $this->put(route('menu-settings.design.save'), $this->form(['ways_icon' => 'below']))->assertSessionHasErrors('ways_icon');
        auth()->logout();
        $this->menu($this->riyadh)->assertOk()->assertSee('data-way-icon="top"', false);

        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['ways_icon' => 'none']))->assertSessionHasNoErrors();
        auth()->logout();
        $html = $this->menu($this->riyadh)->assertOk()->assertSee('data-way-icon="none"', false)->getContent();
        preg_match('#data-way-pick="list".*?</select>#s', $html, $m);
        $this->assertStringNotContainsString('data-way-ico=', $m[0]);

        // مراجعة TAS-3402: إزالة «طريقة الطلب» من الشريط العلوي تخفي القائمة من الرأس، وتظهر الطرق بطاقات في الصفحة بأيقونتها
        foreach (['side' => 'size-5', 'top' => 'size-6', 'none' => null] as $icon => $svg) {
            $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['ways_icon' => $icon, 'header' => ['set' => 1, 'items' => ['logo', 'name', 'search', 'cart']]]))->assertSessionHasNoErrors();
            auth()->logout();
            $html = $this->menu($this->riyadh)->assertOk()->getContent();
            $this->assertStringNotContainsString('data-way-pick="', $html);
            $this->assertSame(2, substr_count($html, 'data-way-tab="'));
            $this->assertLessThan(strpos($html, 'data-way-tab="curbside"'), strpos($html, 'data-way-tab="pickup"'));
            $this->assertLessThan(strpos($html, 'data-way-tab="pickup"'), strpos($html, '</header>'));
            preg_match('#data-way-tab="pickup".*?</button>#s', $html, $card);
            $this->assertStringContainsString('data-way-icon="'.$icon.'"', $card[0]);
            $svg ? $this->assertStringContainsString('<svg class="'.$svg.' shrink-0"', $card[0]) : $this->assertStringNotContainsString('<svg', $card[0]);
        }
        // وإعادتها إلى الشريط ترجع القائمة إلى الرأس بلا بطاقات
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['header' => ['set' => 1, 'items' => ['logo', 'name', 'ways', 'search', 'cart']]]))->assertSessionHasNoErrors();
        auth()->logout();
        $html = $this->menu($this->riyadh)->assertOk()->getContent();
        $this->assertStringContainsString('data-way-pick="list"', $html);
        $this->assertStringNotContainsString('data-way-tab="', $html);
    }

    public function test_way_cards_come_right_under_the_header_with_the_name_beside_the_logo_and_the_orders_under_them(): void
    {
        $this->riyadh->forceFill(['menu_ordering' => ['pickup' => ['on' => true], 'curbside' => ['on' => true]]])->save();
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['layout' => 'app']))->assertSessionHasNoErrors();
        auth()->logout();
        // الطرق بطاقات في الصفحة (طلب حسن 13/12): الاسم بجوار الشعار بلا زر طريقة في الرأس، ثم البطاقات، ثم شريط الطلبات
        $html = $this->menu($this->riyadh)->assertOk()->getContent();
        $head = substr($html, strpos($html, 'data-menu-app'), 3000);
        // على الجوال لا يُقتطع الاسم ولا الطريقة (مراجعة TAS-3392): الاسم يلتف إلى سطرين، والطريقة بجواره متى اتسع السطر
        // وإلا نزلت سطرًا كاملًا تحته (طلب حسن 20/12): data-way-fit يقيس ويضع data-way-row
        $this->assertStringContainsString('<h1 class="md-h line-clamp-2 break-words text-lg font-bold leading-6"', $head);
        $this->assertStringNotContainsString('<h1 class="md-h truncate', $head);
        $this->assertStringContainsString('data-way-fit', $head);
        $this->assertStringNotContainsString('max-sm:basis-full', str($html)->before('data-menu-ways')->afterLast('<div')->toString());
        $this->assertStringContainsString("row.toggleAttribute('data-way-row', cut)", $html);
        $this->assertStringContainsString('[data-way-row]>[data-menu-ways]{order:99;flex-basis:100%', $html);
        $this->assertStringNotContainsString('data-app-way', $html);
        $this->assertSame(1, substr_count($html, 'id="mStatus"'));
        // الترتيب (طلب حسن 13/12، TAS-3410): الاسم والشعار ← البطاقات ← البحث والأقسام في شريط ثابت ← الطلبات ← الأصناف
        $at = fn (string $s) => strpos($html, $s);
        $this->assertLessThan($at('</header>'), $at('data-menu-app'));
        $this->assertLessThan($at('data-way-pick="list"'), $at('<h1 class="md-h'));
        $this->assertLessThan($at('</header>'), $at('data-way-pick="list"'));
        $this->assertLessThan($at('data-way-info'), $at('</header>'));
        $this->assertLessThan($at('data-hdr-sub>'), $at('data-way-info'));
        $this->assertLessThan($at('id="mQ"'), $at('data-hdr-sub>'));
        $this->assertLessThan($at('id="mStatus"'), $at('id="mQ"'));
        $this->assertLessThan($at('id="c0"'), $at('id="mStatus"'));
        $this->assertSame(1, substr_count($html, 'id="mQ"'));

        // الطريقة تُختار عند الإتمام: يبقى الاسم كبيرًا في الرأس وتحته سطر الطريقة، والطلبات أعلى القائمة
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['layout' => 'app', 'ways_pos' => 'off']))->assertSessionHasNoErrors();
        auth()->logout();
        $html = $this->menu($this->riyadh)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#data-app-way>\s*<span class="md-h block truncate text-lg font-bold leading-6">#', $html);
        $this->assertStringContainsString('id="mStatus"', $html);
        $this->assertStringNotContainsString('data-way-pick="', $html);
        // بلا بطاقات: البحث والأقسام داخل الرأس كما كانا
        $this->assertStringNotContainsString('data-hdr-sub>', $html);
        $this->assertLessThan(strpos($html, '</header>'), strpos($html, 'id="mQ"'));

        // الشريط الشفاف فوق غلاف بلا صورة: الغلاف بعد الشريط ثم البطاقات، ونص الشريط بلون نص الغلاف لا الأبيض
        $est = $this->owner->establishment->fresh();
        $md = $est->settings['menu_design'];
        $md['ways_pos'] = 'page'; $md['header']['style'] = 'transparent'; $md['cover'] = array_replace($md['cover'] ?? [], ['on' => true, 'tagline' => 'أشهى المشويات']);
        $est->update(['settings' => array_replace($est->settings, ['menu_design' => $md])]);
        $html = $this->menu($this->riyadh)->assertOk()->getContent();
        $this->assertStringContainsString('md-hdr-clear border-transparent md-hdr-ob', $html);
        $at = fn (string $s) => strpos($html, $s);
        $this->assertLessThan($at('data-menu-cover'), $at('</header>'));
        $this->assertLessThan($at('data-menu-cover'), $at('data-way-pick="list"'));
        $this->assertLessThan($at('data-way-info'), $at('data-menu-cover'));
        $this->assertLessThan($at('data-hdr-sub>'), $at('data-way-info'));
    }

    /** طريقة الطلب في الرأس بين الاسم والسلة (TAS-3442): طريقة واحدة اسمها فقط، وأكثر من طريقة قائمة منسدلة، والشرح تحت الرأس */
    public function test_order_type_sits_in_the_header_between_the_name_and_the_cart(): void
    {
        $this->riyadh->forceFill(['menu_ordering' => ['pickup' => ['on' => true]]])->save();
        $html = $this->menu($this->riyadh)->assertOk()->getContent();
        $at = fn (string $s) => strpos($html, $s);
        $this->assertStringContainsString('data-way-pick="one"', $html);
        $this->assertStringContainsString('data-way-one="pickup"', $html);
        $this->assertStringNotContainsString('id="mWaySel"', $html);
        $this->assertLessThan($at('data-way-pick="one"'), $at('<h1 class="md-h'));
        $this->assertLessThan($at('data-hdr-cart>'), $at('data-way-pick="one"'));
        $this->assertLessThan($at('</header>'), $at('data-hdr-cart>'));
        $this->assertLessThan($at('data-way-info'), $at('</header>'));
        $this->assertStringContainsString('id="mWayMeta"', $html);

        $this->riyadh->forceFill(['menu_ordering' => ['pickup' => ['on' => true], 'curbside' => ['on' => true]]])->save();
        $html = $this->menu($this->riyadh)->assertOk()->getContent();
        $at = fn (string $s) => strpos($html, $s);
        $this->assertStringContainsString('data-way-pick="list"', $html);
        $this->assertMatchesRegularExpression('#<select id="mWaySel".*?data-way-select>\s*<option value="" disabled selected>طريقة الطلب</option>\s*<option value="pickup">[^<]+</option>\s*<option value="curbside">#us', $html);
        $this->assertLessThan($at('data-hdr-cart>'), $at('id="mWaySel"'));
        $this->assertLessThan($at('</header>'), $at('id="mWaySel"'));
        // في الإنجليزية: اسم الطريقة والقائمة مترجمان
        $this->followingRedirects()->get(route('branch.menu', $this->riyadh->fresh()->menu_token).'?lang=en')->assertOk()->assertSee('<option value="" disabled selected>Ordering method</option>', false);
    }

    public function test_header_logo_keeps_a_transparent_logo_transparent_and_the_share_image_stays_on_white(): void
    {
        Storage::fake('local');
        $img = imagecreatetruecolor(200, 100);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagefilledrectangle($img, 60, 20, 140, 80, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagepng($img);
        Storage::disk('local')->put('logos/clear.png', (string) ob_get_clean());
        $est = $this->owner->establishment;
        $est->settings = ['invoice' => ['logo' => 'logos/clear.png']] + ($est->settings ?? []);
        $est->save();
        auth()->logout();
        $page = $this->menu($this->riyadh)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-menu-logo[^>]*>|src="[^"]*clear=1"/', $page);
        $this->assertStringContainsString('clear=1', $page);
        $token = $this->riyadh->fresh()->menu_token;
        $corner = fn (string $png) => imagecolorsforindex($i = imagecreatefromstring($png), imagecolorat($i, 2, 2));
        $this->assertSame(127, $corner($this->get(route('branch.menu.logo', ['token' => $token, 'clear' => 1]))->assertOk()->getContent())['alpha']);
        $this->assertSame(['red' => 255, 'green' => 255, 'blue' => 255, 'alpha' => 0], $corner($this->get(route('branch.menu.logo', ['token' => $token]))->assertOk()->getContent()));
    }
}
