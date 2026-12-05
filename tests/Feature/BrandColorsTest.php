<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use App\Models\WalletPass;
use App\Support\CustomTheme;
use App\Support\LogoBackground;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** لونا هوية المنشأة (TAS-2864): الثانوي يختاره التاجر أو يُشتق من الأساسي، ويُقترح من الشعار، ويُطبَّق على المتجر والقوالب وبطاقات المحفظة */
class BrandColorsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->owner->establishment->forceFill(['addons' => null])->save();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'brand-shop', 'name' => 'متجر الهوية', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
    }

    private function theme(array $light = [], array $dark = []): array
    {
        return ['light' => $light + ['primary' => '#047857', 'background' => '#f3f7f5'], 'dark' => $dark + ['primary' => '#34d399', 'background' => '#06110d'], 'font' => 'cairo', 'css' => ''];
    }

    public function test_default_identity_is_unchanged_and_matches_the_css_defaults(): void
    {
        $this->assertTrue(CustomTheme::isDefault([]));
        $this->assertSame([], CustomTheme::tokensCss([]));
        // متغيرات الثانوي الافتراضية في app.css هي نفسها المحسوبة، فلا يختلف المتجر غير المخصص عن المخصص بالقيم نفسها
        $css = file_get_contents(resource_path('css/app.css'));
        foreach (['light', 'dark'] as $mode) {
            $vars = CustomTheme::vars(CustomTheme::resolve(CustomTheme::DEFAULTS[$mode], $mode), $mode);
            foreach (['accent-50', 'accent-100', 'accent-500', 'accent-600', 'accent-700', 'on-accent'] as $k) {
                $this->assertStringContainsString("--color-$k: {$vars[$k]};", $css, "$mode $k");
            }
        }
    }

    public function test_existing_theme_without_secondary_gets_a_readable_derived_one(): void
    {
        // متجر قديم: الأساسي وحده محفوظ، فالثانوي null ويُشتق منه
        $this->owner->establishment->update(['settings' => ['theme' => ['light' => ['primary' => '#047857', 'background' => '#f3f7f5'], 'dark' => ['primary' => '#34d399', 'background' => '#06110d']]]]);
        $s = CustomTheme::settings($this->owner->establishment->fresh());
        $this->assertNull($s['light']['secondary']);
        foreach (['light', 'dark'] as $mode) {
            $r = CustomTheme::resolve($s[$mode], $mode);
            $this->assertNotSame($r['primary'], $r['secondary']);
            $this->assertGreaterThanOrEqual(3, CustomTheme::contrast($r['secondary'], $r['background']), $mode);
        }
        // الأساسي الرمادي يأخذ ثانوي النظام
        $this->assertSame('#e11d48', CustomTheme::secondaryFor('#333333', '#fafafa', 'light'));

        $html = $this->get('/s/brand-shop')->assertOk()->getContent();
        $light = CustomTheme::resolve($s['light'], 'light');
        $this->assertStringContainsString('--color-accent-600:'.$light['secondary'], $html);
    }

    public function test_merchant_saves_secondary_and_the_store_uses_it(): void
    {
        $this->actingAs($this->owner)->put(route('appearance.update'), $this->theme(['secondary' => '#B45309'], ['secondary' => '#fbbf24']))->assertRedirect();
        $s = CustomTheme::settings($this->owner->establishment->fresh());
        $this->assertSame(['#b45309', '#fbbf24'], [$s['light']['secondary'], $s['dark']['secondary']]);

        $html = $this->get('/s/brand-shop')->assertOk()->getContent();
        $this->assertStringContainsString('--color-accent-600:#b45309', $html);
        $this->assertStringContainsString('--color-accent-600:#fbbf24', $html);
        $this->assertStringContainsString('--color-on-accent:#ffffff', $html);
        $this->assertStringContainsString('--color-on-accent:#09090b', $html);

        // التصدير يحمل الرمز، والاستيراد يقبله ويقبل الملف القديم بلا ثانوي
        $export = CustomTheme::export($s, 'x');
        $this->assertSame('#b45309', $export['theme']['light']['secondary']);
        [$imported, $errors] = CustomTheme::import(json_encode(['theme' => ['light' => ['primary' => '#047857', 'background' => '#ffffff'], 'dark' => ['primary' => '#34d399', 'background' => '#000000']]]));
        $this->assertSame([], $errors);
        $this->assertNull($imported['light']['secondary']);

        $this->put(route('appearance.update'), $this->theme(['secondary' => 'red']))->assertSessionHasErrors('light.secondary');
    }

    public function test_contrast_warnings_cover_the_secondary_and_presets_are_readable(): void
    {
        $warnings = CustomTheme::warnings($this->theme(['secondary' => '#fef3c7']));
        $this->assertNotEmpty(array_filter($warnings, fn ($w) => str_contains($w, 'اللون الثانوي')));

        foreach (CustomTheme::PRESETS as $key => $p) {
            $this->assertNotEmpty(array_filter([$p['light']['secondary'] ?? null, $key === 'neutral' ? 1 : null]), $key);
            $w = CustomTheme::warnings(['light' => $p['light'], 'dark' => $p['dark']]);
            $this->assertSame([], array_values(array_filter($w, fn ($x) => str_contains($x, 'اللون الثانوي'))), $key);
        }

        $preview = $this->actingAs($this->owner)->postJson(route('appearance.preview'), $this->theme(['secondary' => '#b45309']))->assertOk()->json();
        $this->assertSame(['#b45309', '#ffffff'], [$preview['modes']['light']['secondary'], $preview['modes']['light']['on_secondary']]);
        $this->get(route('appearance.index'))->assertOk()->assertSee('id="c-light-secondary"', false);
        $this->get(route('appearance.index', ['surface' => 'store']))->assertOk()->assertSee('data-pv-accent', false);
    }

    public function test_logo_colours_are_suggested_as_primary_and_secondary(): void
    {
        Storage::fake('local');
        // شعار: خلفية بيضاء، ومساحة زرقاء كبيرة، ومساحة برتقالية أصغر
        $img = imagecreatetruecolor(120, 60);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagefilledrectangle($img, 0, 0, 59, 59, imagecolorallocate($img, 30, 64, 175));
        imagefilledrectangle($img, 60, 0, 89, 59, imagecolorallocate($img, 234, 88, 12));
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        $this->assertSame(['#1e40af', '#ea580c'], LogoBackground::palette($png));

        Storage::disk('local')->put('logos/brand.png', $png);
        $est = $this->owner->establishment;
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/brand.png']])]);
        $sg = CustomTheme::logoSuggestions($est->fresh(), []);
        $this->assertCount(2, $sg);
        $this->assertSame('#1e40af', $sg[0]['light']['primary']);
        foreach (['light', 'dark'] as $mode) {
            $bg = CustomTheme::DEFAULTS[$mode]['background'];
            $this->assertGreaterThanOrEqual(3, CustomTheme::contrast($sg[0][$mode]['primary'], $bg), $mode);
            $this->assertGreaterThanOrEqual(3, CustomTheme::contrast($sg[0][$mode]['secondary'], $bg), $mode);
        }
        $this->actingAs($this->owner)->get(route('appearance.index'))->assertOk()->assertSee('من شعارك')->assertSee('data-logo-pick="1"', false);
    }

    public function test_templates_announcements_and_bottom_nav_follow_the_secondary(): void
    {
        $this->actingAs($this->owner)->post(route('online-stores.pages.store', $this->store), ['title' => 'الولاء', 'template' => 'loyalty', 'is_active' => 1])->assertRedirect();
        $page = $this->store->pages()->reorder()->latest('id')->firstOrFail();
        $this->assertContains('accent', array_column(array_column($page->blocks, 'style'), 'bg'));
        $this->get($page->url($this->store))->assertOk()->assertSee('bg-accent-600 text-on-accent', false);

        $this->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'announcement', 'on' => 1]], 'an_form' => 1, 'announce_mode' => 'stack',
            'announcements' => [['text' => 'بالثانوي', 'brand' => 1, 'tone' => 'accent'], ['text' => 'بالأساسي', 'brand' => 1], ['text' => 'لون خاص', 'bg' => '#111111', 'tone' => 'accent']]])->assertSessionHasNoErrors();
        $bars = $this->store->fresh()->designed()['announcements'];
        $this->assertSame(['accent', null, null], array_column($bars, 'tone'));
        $html = $this->get($this->store->url())->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/store-announce__bar[^"]*bg-accent-600 text-on-accent/', $html);

        $this->put(route('online-stores.design.update', $this->store), ['bnav_form' => 1, 'sections' => [['key' => 'all', 'on' => 1]],
            'bnav' => ['on' => 1, 'style' => 'docked', 'labels' => 1, 'theme_colors' => 1, 'brand_active' => 1, 'brand_tone' => 'secondary', 'accent' => '#ff0000']])->assertSessionHasNoErrors();
        $this->assertSame('secondary', $this->store->fresh()->designed()['bottomnav']['accent']);
        $this->get($this->store->url())->assertOk()->assertSee('--bn-active:var(--color-accent-600);--bn-on:var(--color-on-accent)', false);
    }

    public function test_wallet_card_takes_a_dark_primary_and_keeps_black_for_light_ones(): void
    {
        $est = $this->owner->establishment;
        $pass = (new WalletPass(['establishment_id' => $est->id, 'kind' => 'member']))->setRelation('establishment', $est);
        $this->assertSame(['bg' => '#09090b', 'fg' => '#ffffff', 'label' => '#a1a1aa'], $pass->colors());

        $est->update(['settings' => ['theme' => $this->theme(['primary' => '#1e3a8a', 'secondary' => '#fdba74'])]]);
        $pass->setRelation('establishment', $est->fresh());
        $this->assertSame(['bg' => '#1e3a8a', 'fg' => '#ffffff', 'label' => '#fdba74'], $pass->colors());

        $est->update(['settings' => ['theme' => $this->theme(['primary' => '#7dd3fc'])]]);
        $pass->setRelation('establishment', $est->fresh());
        $this->assertSame('#09090b', $pass->colors()['bg']);
    }
}
