<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Support\MenuDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TAS-3392: مكان العبارة وشكلها (شريط بلون العلامة بدل سطر رمادي معزول)، والأزرار والحقول وزر اللغة والدخول،
 * ولون الشريط العلوي المخصص، كما في تصميم المتجر الإلكتروني.
 */
class MenuBrandLookTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'سباجيتي', 'owner_name' => 'سالم', 'email' => 'look@food.test', 'phone' => '0501112266',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'look@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'سباجيتي دجاج', 'sku' => 'S1', 'type' => 'service', 'unit' => 'حبة', 'price' => 27, 'is_active' => 1])->assertSessionHasNoErrors();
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
            'cover' => ['on' => 1, 'logo' => 0, 'name' => 'hide', 'style' => 'plain', 'height' => 'sm', 'overlay' => 40, 'tagline' => 'نكهات إيطالية وسعودية، طازجة حتى بابك', 'tagline_en' => 'Italian and Saudi flavours, fresh to your door'],
            'show' => array_map('intval', $d['show']), 'badges' => array_map('intval', $d['badges']),
        ], $over);
    }

    private function save(array $over = [])
    {
        return $this->actingAs($this->owner)->put(route('menu-settings.design.save'), $this->form($over));
    }

    private function menu(string $lang = 'ar'): string
    {
        auth()->logout();
        $token = $this->register->branch->fresh()->menu_token ?: tap($this->register->branch)->renewMenuToken()->menu_token;

        return $this->followingRedirects()->get(route('branch.menu', $token).'?lang='.$lang)->assertOk()->getContent();
    }

    public function test_a_cover_holding_only_the_tagline_becomes_a_brand_bar_instead_of_an_isolated_grey_line(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $d = MenuDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame(['pos' => 'auto', 'style' => 'brand', 'shape' => 'full', 'icon' => true], $d['tagline']);

        $html = $this->menu();
        $this->assertStringNotContainsString('data-menu-cover', $html);
        $this->assertMatchesRegularExpression('#<p class="md-tag md-tag-brand"[^>]*data-menu-tagline="bar">#', $html);
        $this->assertStringContainsString('نكهات إيطالية وسعودية', $html);
        // بالإنجليزية تظهر العبارة الإنجليزية
        $this->assertStringContainsString('Italian and Saudi flavours', $this->menu('en'));

        // غلاف فيه اسم: العبارة تبقى في الغلاف
        $this->save(['cover' => ['name' => 'show']])->assertSessionHasNoErrors();
        $html = $this->menu();
        $this->assertStringContainsString('data-menu-tagline="cover"', $html);
        $this->assertStringNotContainsString('data-menu-tagline="bar"', $html);
    }

    public function test_the_store_description_shows_and_titles_the_shared_link_and_the_menu_has_no_merchant_call(): void
    {
        // TAS-3645: الغلاف موقوف والموضع «تلقائي»: الوصف يبقى ظاهرًا شريطًا، وهو عنوان الصفحة ومعاينة الرابط بدل «قائمة الطعام»
        $this->save(['cover' => ['on' => 0]])->assertSessionHasNoErrors();
        $html = $this->menu();
        $this->assertStringContainsString('data-menu-tagline="bar"', $html);
        $this->assertMatchesRegularExpression('#<title>[^<]*نكهات إيطالية وسعودية#u', $html);
        $this->assertMatchesRegularExpression('#<meta property="og:description" content="نكهات إيطالية وسعودية#u', $html);
        $this->assertMatchesRegularExpression('#<title>[^<]*Italian and Saudi flavours#', $this->menu('en'));
        // الدعوة تتبع نوع الصفحة: في المنيو «ابدأ مع لفين» لا «أنشئ متجرك» (TAS-3680)
        $this->assertStringContainsString('data-made-with-lfeen', $html);
        $this->assertStringContainsString('ابدأ مع لفين', $html);
        $this->assertStringNotContainsString('أنشئ متجرك', $html);
        // نافذة الصنف: المشاركة أولًا ثم الاسم الثابت عند التمرير ثم الإغلاق
        $this->assertMatchesRegularExpression('#id="mItemBar".*?id="mShare".*?id="mItemBarName".*?id="mItemX"#s', $html);
        // المشاركة ترسل العنوان والرابط فقط، فيُنسخ الرابط لا الاسم
        $this->assertStringNotContainsString('navigator.share({title: cur.card || cur.name, text:', $html);

        // بلا وصف: يبقى «قائمة الطعام»
        $this->save(['cover' => ['on' => 0, 'tagline' => '', 'tagline_en' => '']])->assertSessionHasNoErrors();
        $html = $this->menu();
        $this->assertStringNotContainsString('data-menu-tagline', $html);
        $this->assertStringContainsString('— قائمة الطعام</title>', $html);
    }

    public function test_the_merchant_places_the_tagline_in_the_header_as_a_bar_or_hides_it(): void
    {
        $this->save(['tagline' => ['pos' => 'header']])->assertSessionHasNoErrors();
        $html = $this->menu();
        $this->assertStringContainsString('data-menu-tagline="header"', $html);
        $this->assertStringNotContainsString('data-menu-tagline="bar"', $html);
        $this->assertStringNotContainsString('data-menu-cover', $html);

        // شريط بلون خفيف وكبسولة بلا نجمة، حتى والغلاف مخفي
        $this->save(['cover' => ['on' => 0], 'tagline' => ['pos' => 'bar', 'style' => 'soft', 'shape' => 'inset', 'icon' => 0]])->assertSessionHasNoErrors();
        $html = $this->menu();
        $this->assertMatchesRegularExpression('#<p class="md-tag md-tag-soft md-tag-inset"[^>]*data-menu-tagline="bar">\s*<span>#', $html);

        $this->save(['tagline' => ['pos' => 'off']])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('data-menu-tagline', $this->menu());

        $this->save(['tagline' => ['pos' => 'top']])->assertSessionHasErrors('tagline.pos');
    }

    public function test_buttons_chips_fields_and_language_button_follow_the_merchant_choices(): void
    {
        $html = $this->menu();
        // الافتراضي: كبسولة اللغة بأيقونة الترجمة واسم اللغة (TAS-3401)، وحقول كبيرة بإطار وأزرار النماذج بارتفاعها
        // وعلى الجوالات الضيقة (تحت 400px) الأيقونة وحدها والاسم لقارئ الشاشة، حتى لا يتجاوز الرأس الشاشة (BUG-4257)
        $this->assertMatchesRegularExpression('#data-lang-btn="pill"[^>]*max-\[399px\]:w-10[^>]*>\s*<svg[^>]*><path d="M4 5h8M8 3v2[^"]*"/></svg>\s*<span class="max-\[399px\]:sr-only">English</span>#', $html);
        $this->assertStringContainsString('items-center gap-2 px-4 max-[399px]:gap-1.5', $html);
        $this->assertStringContainsString('.md .btn.w-full{min-height:3rem', $html);
        $this->assertStringContainsString('.md{--md-btn-r:999px}', $html);
        $this->assertStringContainsString('.md .input:not(#mQ){min-height:3rem;font-size:1rem', $html);

        $this->save(['ui' => ['buttons' => 'square', 'btn_style' => 'outline', 'chips' => 'underline', 'lang' => 'full', 'fields' => 'line']])->assertSessionHasNoErrors();
        $this->assertSame(['buttons' => 'square', 'btn_style' => 'outline', 'chips' => 'underline', 'lang' => 'full', 'fields' => 'line'], MenuDesign::defaults($this->owner->establishment->fresh())['ui']);
        $html = $this->menu();
        $this->assertStringContainsString('.md{--md-btn-r:4px}', $html);
        $this->assertStringContainsString('box-shadow:inset 0 0 0 2px var(--md-accent)', $html);
        $this->assertStringContainsString('.md .md-chip[aria-current=true]', $html);
        $this->assertStringContainsString('.md .input:not(#mQ){border-width:0 0 2px', $html);
        $this->assertMatchesRegularExpression('#data-lang-btn="full"[^>]*>.*?English</span>#s', $html);
        $this->assertStringContainsString('<span class="max-[399px]:sr-only">العربية</span>', $this->menu('en'));

        // الاسم وحده يبقى ظاهرًا على كل الشاشات (لا أيقونة تحل محله)
        $this->save(['ui' => ['lang' => 'text']])->assertSessionHasNoErrors();
        $this->assertMatchesRegularExpression('#data-lang-btn="text"[^>]*>\s*<span>English</span>#', $this->menu());

        $this->save(['ui' => ['lang' => 'icon']])->assertSessionHasNoErrors();
        $this->assertMatchesRegularExpression('#aria-label="English"\s+data-lang-btn="icon"#', $this->menu());

        $this->save(['ui' => ['fields' => 'huge']])->assertSessionHasErrors('ui.fields');
    }

    public function test_custom_header_colour_picks_readable_text_and_needs_a_background(): void
    {
        $this->save(['header' => ['set' => 1, 'items' => ['logo', 'name', 'cart', 'lang'], 'style' => 'custom', 'bg' => '#1e5aa0']])->assertSessionHasNoErrors();
        $html = $this->menu();
        $this->assertStringContainsString('md-hdr-custom', $html);
        $this->assertStringContainsString('.md-hdr-custom{background:#1e5aa0;color:#ffffff}', $html);

        $this->save(['header' => ['set' => 1, 'items' => ['logo', 'name'], 'style' => 'custom', 'bg' => '#fde68a', 'text_on' => 1, 'text' => '#7c2d12']])->assertSessionHasNoErrors();
        $this->assertStringContainsString('.md-hdr-custom{background:#fde68a;color:#7c2d12}', $this->menu());

        // بلا خلفية يعود إلى الثابت
        $this->assertSame('solid', MenuDesign::clean(['header' => ['style' => 'custom']])['header']['style']);
    }

    public function test_sign_in_button_and_phone_field_in_the_menu(): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => ['pickup' => ['on' => 1], 'customer' => 'both']])->assertSessionHasNoErrors();
        $html = $this->menu();
        // زر الدخول في الشريط العلوي، وحقل الجوال بأيقونة وعلم، وبطاقة الدخول في السلة
        $this->assertStringContainsString('aria-label="حسابي" data-hdr-acct', $html);
        $this->assertStringContainsString('<div class="md-tel" dir="ltr"><span class="md-tel-cc"', $html);
        $this->assertStringContainsString('md-login flex', $html);
        $this->assertStringContainsString('يصلك رمز التحقق برسالة نصية على هذا الرقم.', $html);

        // التاجر يخفيه من الشريط
        $this->save(['header' => ['set' => 1, 'items' => ['logo', 'name', 'cart', 'lang']]])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('aria-label="حسابي" data-hdr-acct', $this->menu());
    }

    public function test_templates_keep_the_merchant_tagline_and_buttons(): void
    {
        $d = MenuDesign::clean(['tagline' => ['pos' => 'header', 'style' => 'outline'], 'ui' => ['buttons' => 'rounded', 'lang' => 'text']]);
        $out = MenuDesign::applyTemplate($d, 'luxe');
        $this->assertSame('header', $out['tagline']['pos']);
        $this->assertSame(['rounded', 'text'], [$out['ui']['buttons'], $out['ui']['lang']]);
        // تصميم قديم بلا هذه المفاتيح يأخذ الافتراضي
        $this->assertSame(MenuDesign::UI, MenuDesign::clean([])['ui']);
        $this->assertNotNull(Product::where('sku', 'S1')->first());
    }
}
