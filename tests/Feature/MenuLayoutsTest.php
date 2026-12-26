<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Support\MenuDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** أنماط المنيو مثل متجر الجوال (TAS-3166): أنماط الصفحة، والشريط العلوي، والتبويبات، وشرائح الصور، والعروض المختارة، وبطاقة الصنف، والمساعد */
class MenuLayoutsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الأنماط', 'owner_name' => 'سالم', 'email' => 'layouts@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'layouts@food.test')->first();
        $est = $this->owner->establishment_id;
        $this->branch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est))->first()->branch;
        $this->actingAs($this->owner);
        $this->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1, 'description' => 'لحم وجبن'])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $est, 'sku' => 'B1'])->first();
        $grills = Category::create(['establishment_id' => $est, 'name' => 'مشويات']);
        $this->post(route('products.store'), ['name' => 'كباب', 'sku' => 'K1', 'type' => 'service', 'unit' => 'حبة', 'price' => 40, 'is_active' => 1, 'category_id' => $grills->id])->assertSessionHasNoErrors();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function form(array $over = []): array
    {
        $d = MenuDesign::preset('classic');

        return array_replace_recursive([
            'template' => $d['template'], 'mode' => $d['mode'], 'font' => $d['font'], 'font_head' => $d['font_head'], 'radius' => $d['radius'], 'shadow' => $d['shadow'],
            'cats' => $d['cats'], 'items' => $d['items'],
            'light' => collect($d['light'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'dark' => collect($d['dark'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'cover' => ['on' => 0, 'logo' => 1, 'height' => 'md', 'overlay' => 40],
            'show' => array_map('intval', $d['show']), 'badges' => array_map('intval', $d['badges']),
        ], $over);
    }

    private function save(array $over): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form($over))->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function design(): array
    {
        return MenuDesign::defaults($this->owner->establishment->fresh());
    }

    private function menu(string $query = '')
    {
        return $this->followingRedirects()->get(route('branch.menu', $this->branch->fresh()->menu_token ?: tap($this->branch)->renewMenuToken()->menu_token).$query)->assertOk();
    }

    public function test_editor_shows_every_layout_with_a_thumbnail_and_each_layout_saves_and_renders(): void
    {
        $html = $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->getContent();
        foreach (MenuDesign::LAYOUTS as $k => $name) {
            $this->assertStringContainsString('name="layout" value="'.$k.'"', $html);
            $this->assertStringContainsString($name, $html);
        }
        $this->assertSame(count(MenuDesign::LAYOUTS), substr_count($html, 'viewBox="0 0 40 56"'));
        foreach (['data-sortable="header"', 'data-sortable="tabs"', 'data-tab-icon-pick', 'name="slides_add[]"', 'name="offers[ids][]"', 'name="art[add_pos]"', 'name="art[image]"', 'name="block_style[popular]"'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        auth()->logout();

        $expect = ['page' => 'row', 'app' => 'card', 'grid' => 'tile', 'compact' => 'compact', 'cards' => 'carousel', 'magazine' => 'magazine'];
        foreach ($expect as $layout => $items) {
            $set = MenuDesign::LAYOUT_SETS[$layout];
            $this->save(['layout' => $layout, 'items' => $set['items'] ?? 'row', 'cats' => $set['cats'] ?? 'chips', 'art' => $set['art'] ?? []]);
            $d = $this->design();
            $this->assertSame($layout, $d['layout']);
            $this->assertSame($items, $d['items']);
            $html = $this->menu()->assertSee('data-items="'.$items.'"', false)->assertSee('برجر لحم')->assertSee('كباب')->getContent();
            $this->assertSame($layout === 'app', str_contains($html, 'data-app-tabs'), $layout);
        }
        // البطاقات الأفقية شريط يمرر لكل قسم، والمجلة صورة بالتناوب
        $this->assertStringContainsString('md-rail', $this->menu()->getContent());
        $this->assertSame('magazine', MenuDesign::applyLayout(MenuDesign::clean([]), 'magazine')['items']);
        $this->assertSame('below', MenuDesign::applyLayout(MenuDesign::clean([]), 'magazine')['art']['add_pos']);
        $this->assertSame('row', MenuDesign::applyLayout(MenuDesign::clean(['items' => 'row']), 'nope')['items']);
    }

    public function test_header_items_follow_the_merchant_order_and_style(): void
    {
        $this->save(['header' => ['set' => 1, 'items' => ['lang', 'name', 'logo'], 'style' => 'accent']]);
        $d = $this->design();
        $this->assertSame(['lang', 'name', 'logo'], $d['header']['items']);
        $html = $this->menu()->assertSee('data-hdr="accent"', false)->getContent();
        $head = substr($html, strpos($html, 'data-hdr='), 4000);
        $this->assertLessThan(strpos($head, 'md-h line-clamp-2'), strpos($head, 'hreflang='), 'اللغة قبل الاسم');
        // البحث ليس في الشريط، فينتقل إلى الصفحة بترتيبه
        $this->assertStringNotContainsString('!ps-9', $head);
        $this->assertStringContainsString('id="mQ"', $html);

        // الشفاف بلا غلاف يصير ثابتًا، ومع غلاف بلون يعلوه
        $this->save(['header' => ['set' => 1, 'items' => ['logo', 'name', 'search'], 'style' => 'transparent']]);
        $this->menu()->assertSee('data-hdr="solid"', false)->assertDontSee('data-hdr-clear', false);
        $this->save(['cover' => ['on' => 1], 'header' => ['set' => 1, 'items' => ['logo', 'name', 'search'], 'style' => 'transparent']]);
        $html = $this->menu()->assertSee('data-hdr-clear', false)->getContent();
        $this->assertLessThan(strpos($html, 'data-menu-cover'), strpos($html, 'data-hdr-clear'), 'الشريط قبل الغلاف');

        // بلا عناصر: يبقى فارغًا ولا يعود إلى الافتراضي، وقيمة غير معروفة تُهمل
        $this->save(['header' => ['set' => 1, 'style' => 'solid']]);
        $this->assertSame([], $this->design()['header']['items']);
        $this->assertSame(['cart', 'logo'], MenuDesign::clean(['header' => ['items' => ['cart', 'hack', 'logo', 'cart'], 'style' => 'neon']])['header']['items']);
        $this->assertSame('solid', MenuDesign::clean(['header' => ['style' => 'neon']])['header']['style']);
    }

    public function test_tabs_keep_the_merchant_order_icons_and_style(): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => ['pickup' => ['on' => 1]]])->assertSessionHasNoErrors();
        auth()->logout();
        $this->save(['layout' => 'app', 'tabs' => ['home', 'account', 'orders'], 'tab_icons' => ['account' => 't-user-circle', 'home' => 'home'], 'tabs_style' => 'icons']);
        $d = $this->design();
        $this->assertSame(['home', 'account', 'orders'], $d['tabs']);
        $this->assertSame('t-user-circle', $d['tab_icons']['account']);
        $this->assertSame('home', $d['tab_icons']['home']);
        $this->assertSame('t-receipt', $d['tab_icons']['orders']);
        $html = $this->menu()->assertSee('data-tabs-style="icons"', false)->assertSee('aria-label="المزيد"', false)->getContent();
        $this->assertLessThan(strpos($html, 'data-tab="orders"'), strpos($html, 'data-tab="account"'));

        // أيقونة غير موجودة تُرفض في النموذج وتعود للافتراضية في التنظيف، والرئيسية تُضاف إن غابت
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['layout' => 'app', 'tab_icons' => ['home' => 'no-such-icon']]))->assertSessionHasErrors('tab_icons.home');
        $this->assertSame('t-home', MenuDesign::clean(['tab_icons' => ['home' => 'no-such-icon']])['tab_icons']['home']);
        $this->assertSame(['home', 'orders'], MenuDesign::clean(['tabs' => ['orders', 'x']])['tabs']);
        $this->assertSame(['orders', 'home'], MenuDesign::clean(['tabs' => ['orders', 'home']])['tabs']);
    }

    public function test_slides_upload_render_and_remove(): void
    {
        Storage::fake('local');
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form([
            'slides' => ['shape' => 'banner'], 'slides_add' => [UploadedFile::fake()->image('a.jpg', 1600, 700), UploadedFile::fake()->image('b.png', 1600, 700)],
        ]))->assertSessionHasNoErrors();
        $d = $this->design();
        $this->assertCount(2, $d['slides']['items']);
        $this->assertSame('banner', $d['slides']['shape']);
        [$first, $second] = array_column($d['slides']['items'], 'image');
        Storage::disk('local')->assertExists([$first, $second]);
        auth()->logout();
        $this->menu()->assertSee('data-slides="banner"', false)->assertSee('data-slide-dots', false);

        // حذف الأولى يحذف ملفها، والثانية تبقى. ومسار من خارج المنشأة لا يُقبل
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form([
            'slides' => ['shape' => 'wide', 'items' => [['image' => $first, 'remove' => 1], ['image' => $second], ['image' => 'menu-media/999999-aaaaaaaaaaaaaaaa.webp']]],
        ]))->assertSessionHasNoErrors();
        $this->assertSame([['image' => $second]], $this->design()['slides']['items']);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);

        // الحد الأقصى للشرائح
        $this->put(route('menu-settings.design.save'), $this->form(['slides' => ['shape' => 'wide'], 'slides_add' => array_fill(0, MenuDesign::SLIDES_MAX + 1, UploadedFile::fake()->image('x.jpg'))]))->assertSessionHasErrors('slides_add');
    }

    public function test_offers_block_shows_picked_items_with_its_style_and_popular_style(): void
    {
        $other = Product::query()->where('establishment_id', '!=', $this->owner->establishment_id)->value('id');
        $this->save(['offers' => ['set' => 1, 'title' => 'عروض اليوم', 'title_en' => 'Today deals', 'ids' => [$this->burger->id]], 'block_style' => ['offers' => 'grid', 'popular' => 'list']]);
        $d = $this->design();
        $this->assertSame([$this->burger->id], $d['offers']['ids']);
        $this->assertSame(['popular' => 'list', 'offers' => 'grid'], $d['block_style']);
        $this->menu()->assertSee('data-strip="offers"', false)->assertSee('data-strip-style="grid"', false)->assertSee('عروض اليوم');
        $this->menu('?lang=en')->assertSee('Today deals');

        if ($other) {
            $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['offers' => ['ids' => [$other]]]))->assertSessionHasErrors('offers.ids.0');
            auth()->logout();
        }
        // إلغاء كل الأصناف يُفرغ الكتلة
        $this->save(['offers' => ['set' => 1]]);
        $this->assertSame([], $this->design()['offers']['ids']);
        $this->menu()->assertDontSee('data-strip="offers"', false);
    }

    public function test_popular_block_takes_picked_items_count_title_and_marks_them_everywhere(): void
    {
        // TAS-3636: أصناف يختارها التاجر بترتيبه وبعدد يحدده، وعنوانه، وعلامة على البطاقة في القسم وفي قسمها الأصلي
        $kebab = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'K1'])->first();
        $strip = fn ($html) => str($html)->after('data-strip="popular"')->before('</section>')->toString();
        $this->menu()->assertDontSee('data-strip="popular"', false); // تلقائي بلا مبيعات: لا قسم

        $this->save(['popular' => ['as' => 'block', 'source' => 'manual', 'ids' => [$kebab->id, $this->burger->id], 'limit' => 1, 'title' => 'المفضلة عندنا', 'title_en' => 'Our favourites'],
            'order' => ['popular', 'ways', 'search', 'contact', 'slides', 'features', 'offers', 'cats', 'note', 'menu']]);
        $d = $this->design();
        $this->assertSame(['as' => 'block', 'source' => 'manual', 'ids' => [$kebab->id, $this->burger->id], 'limit' => 1, 'title' => 'المفضلة عندنا', 'title_en' => 'Our favourites'], $d['popular']);
        $this->assertSame('popular', $d['order'][0]);
        $html = $this->menu()->assertSee('المفضلة عندنا')->getContent();
        $this->assertStringContainsString('data-p="'.$kebab->id.'"', $strip($html));
        $this->assertStringNotContainsString('data-p="'.$this->burger->id.'"', $strip($html), 'العدد 1');
        $this->assertStringContainsString('data-mark', $strip($html));
        $this->assertLessThan(strpos($html, 'id="c0"'), strpos($html, 'data-strip="popular"'), 'القسم أعلى الأصناف');
        $this->assertSame(1 + 1, substr_count(str($html)->after('data-strip="popular"')->toString(), '>الأكثر طلبًا<'), 'العلامة في القسم وفي بطاقة الصنف في قسمه');
        $this->assertStringContainsString('>Our favourites<', $this->menu('?lang=en')->getContent());

        // بعد الأصناف، وبلا علامة، وبعددين
        $this->save(['popular' => ['as' => 'block', 'source' => 'manual', 'ids' => [$kebab->id, $this->burger->id], 'limit' => 2], 'badges' => ['popular' => 0],
            'order' => ['ways', 'search', 'contact', 'slides', 'features', 'offers', 'cats', 'note', 'menu', 'popular']]);
        $html = $this->menu('?lang=ar')->assertSee('الأكثر طلبًا')->getContent();
        $this->assertStringContainsString('data-p="'.$this->burger->id.'"', $strip($html));
        $this->assertStringNotContainsString('data-mark', $strip($html));
        $this->assertGreaterThan(strpos($html, 'id="c0"'), strpos($html, 'data-strip="popular"'));

        // صنف من منشأة أخرى يُرفض، والحد 12
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['popular' => ['ids' => [999999]]]))->assertSessionHasErrors('popular.ids.0');
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['popular' => ['limit' => 13]]))->assertSessionHasErrors('popular.limit');
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->assertSee('data-popular-pos="top"', false)->assertSee('name="popular[ids][]"', false);
    }

    public function test_popular_is_the_first_category_by_default_with_the_same_item_cards(): void
    {
        // طلب حسن 20/12: «الأكثر طلبًا» أول قسم وأول شريحة (المختارة عند الفتح في عرض القسم الواحد)، ببطاقات الأصناف نفسها، وبلا كتلة مستقلة
        $kebab = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'K1'])->first();
        $this->save(['popular' => ['source' => 'manual', 'ids' => [$kebab->id, $this->burger->id], 'limit' => 2, 'title_en' => 'Our favourites'], 'items' => 'card', 'cats_mode' => 'single']);
        $this->assertSame('cat', $this->design()['popular']['as']);
        $html = $this->menu()->getContent();
        $this->assertStringNotContainsString('data-strip="popular"', $html);
        $top = str($html)->after('id="c0"')->before('</section>')->toString();
        $this->assertStringContainsString('data-cat-top', $top);
        $this->assertStringContainsString('>الأكثر طلبًا<', $top, 'عنوان القسم');
        $this->assertStringContainsString('data-p="'.$kebab->id.'"', $top);
        $this->assertStringContainsString('md-item', $top, 'بطاقة الأصناف نفسها');
        $this->assertSame(1, substr_count($top, 'الأكثر طلبًا'), 'لا علامة مكررة على بطاقاته داخل قسمه');
        $chips = str($html)->after('id="mCats"')->before('</nav>')->toString();
        $this->assertStringStartsWith('<a href="#c0"', trim(str($chips)->after('>')->toString()));
        $this->assertStringContainsString('الأكثر طلبًا', str($chips)->before('</a>')->toString(), 'أول شريحة');
        $this->assertStringContainsString('>Our favourites<', str($this->menu('?lang=en')->getContent())->after('id="mCats"')->before('</nav>')->toString());

        // الكتلة المستقلة ما زالت خيارًا، ولا قسم إضافي معها
        $this->save(['popular' => ['as' => 'block', 'source' => 'manual', 'ids' => [$kebab->id]]]);
        $html = $this->menu('?lang=ar')->assertSee('data-strip="popular"', false)->getContent();
        $this->assertDoesNotMatchRegularExpression('/<section[^>]*data-cat-top/', $html);
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['popular' => ['as' => 'row']]))->assertSessionHasErrors('popular.as');
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()->assertSee('name="popular[as]"', false);
    }

    public function test_merchant_places_the_price_and_picks_its_size_and_currency(): void
    {
        // TAS-3638: مكان السعر (زاوية الصورة، بجانب الاسم، تحته، مقابل زر الإضافة) وحجمه وعملته، والقديم كما هو
        $card = fn ($html) => str($html)->after('data-p="'.$this->burger->id.'"')->before('</button>')->toString();
        $this->save(['items' => 'card']);
        $this->assertSame(['md', 'auto'], [$this->design()['art']['price_size'], $this->design()['art']['price_cur']]);
        $c = $card($this->menu('?lang=ar')->getContent());
        $this->assertMatchesRegularExpression('/mt-auto flex flex-wrap items-center gap-x-2 gap-y-1 pt-2 text-sm">\s*<b class="md-accent[^"]*" data-price>30\.00 ⃁<\/b>/u', $c, 'النص في زاوية الصورة يبقى في سطر زر الإضافة كما كان');

        $this->save(['items' => 'card', 'art' => ['price' => 'plain', 'price_pos' => 'under', 'price_size' => 'lg', 'price_cur' => 'text']]);
        $c = $card($this->menu('?lang=ar')->getContent());
        $this->assertMatchesRegularExpression('/<div class="mt-1"><b class="md-accent tabular-nums text-lg[^"]*" data-price>30\.00 ريال<\/b><\/div>/u', $c);
        $this->assertStringNotContainsString('mt-auto flex flex-wrap items-center gap-x-2 gap-y-1 pt-2', $c);
        $this->assertStringContainsString('30.00 SAR', $card($this->menu('?lang=en')->getContent()));

        $this->save(['items' => 'card', 'art' => ['price' => 'flower', 'price_pos' => 'row', 'price_size' => 'sm', 'price_cur' => 'symbol']]);
        $c = $card($this->menu('?lang=ar')->getContent());
        $this->assertMatchesRegularExpression('/pt-2 text-sm">\s*<span class="md-price md-price-flower md-price-sm" data-price-badge>/u', $c, 'الشكل مقابل زر الإضافة');
        $this->assertMatchesRegularExpression('/<small>\s*⃁\s*<\/small>/u', $c, 'رمز العملة في الشكل');
        $this->assertStringNotContainsString('md-price-at', $c);

        $this->save(['items' => 'card', 'art' => ['price' => 'circle', 'price_pos' => 'end']]);
        $this->assertStringContainsString('md-price md-price-circle md-price-at md-price-at-end md-price-md', $card($this->menu('?lang=ar')->getContent()));

        // القائمة: بجانب الاسم
        $this->save(['items' => 'row', 'art' => ['price_pos' => 'name']]);
        $this->assertMatchesRegularExpression('/<div class="min-w-0 flex-1 font-semibold">برجر لحم<\/div><b class="md-accent[^"]*shrink-0" data-price>30\.00 ⃁<\/b>/u', $card($this->menu('?lang=ar')->getContent()));
        $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form(['art' => ['price_size' => 'xl']]))->assertSessionHasErrors('art.price_size');
    }

    public function test_card_image_and_add_button_position(): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => ['pickup' => ['on' => 1]]])->assertSessionHasNoErrors();
        auth()->logout();
        $this->save(['items' => 'card', 'art' => ['image' => 'side', 'add_pos' => 'below']]);
        $this->assertSame(['side', 'below'], [$this->design()['art']['image'], $this->design()['art']['add_pos']]);
        $html = $this->menu()->assertSee('w-28 shrink-0', false)->getContent();
        $this->assertStringContainsString('+ أضف', $html);

        $this->save(['items' => 'tile', 'art' => ['image' => 'none', 'add_pos' => 'none']]);
        $html = $this->menu()->getContent();
        $this->assertStringNotContainsString('data-add="'.$this->burger->id.'"', $html);
        $this->assertStringNotContainsString('data-no-image', $html);

        $this->save(['items' => 'tile', 'art' => ['image' => 'auto', 'add_pos' => 'corner']]);
        $this->menu()->assertSee('absolute bottom-2 end-2', false)->assertSee('data-add="'.$this->burger->id.'"', false);
    }

    public function test_assistant_reads_and_sets_the_new_keys(): void
    {
        $redirect = 'https://chatgpt.com/connector_platform_oauth_redirect';
        $client = $this->postJson('/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => [$redirect]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $scopes = ['products.read', 'products.order'];
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => $redirect, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's', 'scope' => implode(' ', $scopes)];
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', $params + ['decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $token = $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => $redirect, 'code_verifier' => $verifier])->assertOk()->json('access_token');
        $call = fn (string $name, array $args) => json_decode($this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk()->json('result.content.0.text'), true);

        $get = $call('get_menu_design', []);
        $this->assertSame(array_keys(MenuDesign::LAYOUTS), $get['options']['layout']);
        $this->assertSame(array_keys(MenuDesign::HEADER_ITEMS), $get['options']['header.items']);
        $this->assertSame(array_keys(MenuDesign::ADD_POS), $get['options']['art.add_pos']);

        $out = $call('update_menu_design', ['layout' => 'grid', 'design' => [
            'header' => ['items' => ['logo', 'search', 'lang'], 'style' => 'accent'], 'tabs' => ['home', 'points'], 'tab_icons' => ['points' => 'gift'], 'tabs_style' => 'labels',
            'offers' => ['title' => 'عروض', 'ids' => [$this->burger->id, 999999]], 'block_style' => ['offers' => 'grid'], 'art' => ['add_pos' => 'below'], 'order' => ['offers', 'menu'],
            'popular' => ['source' => 'manual', 'ids' => [999999, $this->burger->id], 'limit' => 4, 'title' => 'الأشهر'],
        ]]);
        $this->assertSame(['as' => 'cat', 'source' => 'manual', 'ids' => [$this->burger->id], 'limit' => 4, 'title' => 'الأشهر', 'title_en' => null], $out['design']['popular']);
        $this->assertSame(array_keys(MenuDesign::POPULAR_AS), $get['options']['popular.as']);
        $this->assertSame(array_keys(MenuDesign::POPULAR_SOURCES), $get['options']['popular.source']);
        $d = $out['design'];
        $this->assertSame(['grid', 'tile'], [$d['layout'], $d['items']]);
        $this->assertSame(['logo', 'search', 'lang'], $d['header']['items']);
        $this->assertSame(['home', 'points'], $d['tabs']);
        $this->assertSame('gift', $d['tab_icons']['points']);
        $this->assertSame([$this->burger->id], $d['offers']['ids'], 'صنف من خارج المنشأة لا يُحفظ');
        $this->assertSame('below', $d['art']['add_pos'], 'ما يحدده المساعد يتقدم على النمط');
        $this->assertSame(['offers', 'menu'], array_slice($this->design()['order'], 3, 2));
    }
}
