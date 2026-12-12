<?php

namespace Tests\Feature;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\CustomTheme;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** تخصيص مظهر المنشأة (TAS-2724، TAS-2732): الرموز والقوالب والتصدير والاستيراد، والتنقية في الخادم، والحقن في لوحة التحكم ونقطة البيع فقط، والعزل بين المنشآت، و?nocss=1 */
class CustomThemeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'manager@sabeel.test')->first();
    }

    private function payload(array $over = []): array
    {
        return array_replace_recursive([
            'light' => ['primary' => '#1d4ed8', 'background' => '#f8fafc'],
            'dark' => ['primary' => '#93c5fd', 'background' => '#020617'],
            'font' => 'tahoma',
            'css' => '.btn-primary { border-radius: 6px; }',
        ], $over);
    }

    public function test_sanitizer_rejects_dangerous_css_and_accepts_normal_css(): void
    {
        foreach ([
            '</style><script>alert(1)</script>',
            '@import url("https://evil.test/x.css");',
            '@IMPORT "x.css";',
            '@im\\70ort "x.css";',
            'body { background: url(https://evil.test/p.png) }',
            'body { background: url("//evil.test/p.png") }',
            'body { background: \\75rl(http://evil.test/p.png) }',
            'body { width: expression(alert(1)) }',
            'a { background: url(javascript:alert(1)) }',
            'body { behavior: url(x.htc) }',
            'body { -moz-binding: url(x.xml#y) }',
            'body { background-image: image-set("https://evil.test/a.png" 1x) }',
            '@font-face { font-family: X; src: url(https://evil.test/f.woff2) }',
            'a { color: red } /* ok */ \\3c /style>',
            str_repeat('a{color:red}', 2000),
        ] as $bad) {
            $this->assertNotEmpty(CustomTheme::violations($bad), $bad);
        }
        foreach ([
            '.btn-primary { border-radius: 6px; } .dark .card { border-color: #333 }',
            'html { scroll-behavior: smooth; overscroll-behavior: contain }',
            'aside { background: url(/storage/logos/bg.png) no-repeat }',
            '.x { background-image: url("data:image/svg+xml;utf8,%3Csvg%3E%3C/svg%3E") }',
            'nav > a:hover::after { content: "\\2713"; color: var(--color-brand-600) }',
        ] as $ok) {
            $this->assertSame([], CustomTheme::violations($ok), $ok);
        }
    }

    public function test_settings_page_saves_theme_and_rejects_unsafe_css(): void
    {
        $this->actingAs($this->owner)->get(route('appearance.index'))->assertOk()->assertSee('CSS');
        $this->actingAs($this->owner)->get(route('settings.home'))->assertSee(route('appearance.index'));

        $this->actingAs($this->owner)->put(route('appearance.update'), $this->payload(['css' => 'body{background:url(https://evil.test/x.png)}']))
            ->assertSessionHasErrors('css');
        $this->assertArrayNotHasKey('theme', $this->owner->establishment->fresh()->settings ?? []);

        $this->actingAs($this->owner)->put(route('appearance.update'), $this->payload(['light' => ['primary' => 'red']]))
            ->assertSessionHasErrors('light.primary');
        $this->actingAs($this->owner)->put(route('appearance.update'), $this->payload(['font' => 'comic']))->assertSessionHasErrors('font');

        $this->actingAs($this->owner)->put(route('appearance.update'), $this->payload())->assertSessionHasNoErrors()->assertSessionHas('status');
        $theme = $this->owner->establishment->fresh()->settings['theme'];
        $this->assertSame(['#1d4ed8', '#020617', 'tahoma'], [$theme['light']['primary'], $theme['dark']['background'], $theme['font']]);

        // لون أساسي قريب من الخلفية: يُحفظ مع تنبيه
        $this->actingAs($this->owner)->put(route('appearance.update'), $this->payload(['light' => ['primary' => '#f1f5f9']]))->assertSessionHas('warning');

        // الإعادة للافتراضي تحذف التخصيص، وحفظ القيم الافتراضية كلها لا يخزن شيئًا
        $this->actingAs($this->owner)->delete(route('appearance.reset'))->assertSessionHas('status');
        $this->assertArrayNotHasKey('theme', $this->owner->establishment->fresh()->settings ?? []);
        $this->actingAs($this->owner)->put(route('appearance.update'), CustomTheme::DEFAULTS + ['font' => 'cairo', 'css' => ''])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('theme', $this->owner->establishment->fresh()->settings ?? []);
    }

    public function test_requires_settings_permission(): void
    {
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->assertFalse($cashier->can('settings'));
        $this->actingAs($cashier)->get(route('appearance.index'))->assertForbidden();
        $this->actingAs($cashier)->put(route('appearance.update'), $this->payload())->assertForbidden();
        $this->actingAs($cashier)->delete(route('appearance.reset'))->assertForbidden();
    }

    public function test_css_is_injected_in_dashboard_and_pos_only_for_its_establishment(): void
    {
        $this->actingAs($this->owner)->put(route('appearance.update'), $this->payload(['css' => '.marker-tas2724 { color: red }']))->assertSessionHasNoErrors();

        foreach (['dashboard', 'pos'] as $route) {
            $html = $this->actingAs($this->owner)->get(route($route))->assertOk()->getContent();
            $this->assertStringContainsString('<style id="est-custom-css">', $html, $route);
            $this->assertStringContainsString('.marker-tas2724', $html);
            // الفاتح مقيّد بـ html:not(.dark) فلا يتسرب إلى الداكن، والخلفية تبني سلّم الرمادي كله
            $this->assertStringContainsString('--color-brand-600:#1d4ed8', $html);
            $this->assertStringContainsString('html:not(.dark){--color-white:', $html);
            $this->assertStringContainsString('--color-slate-950:#020617', $html);
            $this->assertStringContainsString('--font-sans:', $html);
        }

        // الكاشير في المنشأة نفسها يرى التخصيص
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('pos'))->assertSee('.marker-tas2724', false);

        // منشأة أخرى لا ترى شيئًا
        $other = User::where('email', 'restaurant@sabeel.test')->first();
        $this->assertNotSame($this->owner->establishment_id, $other->establishment_id);
        $this->actingAs($other)->get(route('dashboard'))->assertOk()->assertDontSee('est-custom-css', false)->assertDontSee('marker-tas2724', false);

        // لوحة المنصة لا يُحقن فيها
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->first();
        $this->actingAs($admin, 'platform')->get(route('admin.dashboard'))->assertOk()->assertDontSee('est-custom-css', false);
    }

    public function test_nocss_disables_customization_for_the_session_until_reenabled(): void
    {
        $this->actingAs($this->owner)->put(route('appearance.update'), $this->payload(['css' => '.marker-tas2724 { color: red }']));

        $this->actingAs($this->owner)->get(route('dashboard', ['nocss' => 1]))->assertOk()
            ->assertDontSee('est-custom-css', false)->assertSee('nocssBar', false);
        // يبقى معطلًا في الصفحات التالية من الجلسة نفسها
        $this->actingAs($this->owner)->get(route('pos'))->assertDontSee('est-custom-css', false)->assertSee('nocssBar', false);
        $this->actingAs($this->owner)->get(route('pos', ['nocss' => 0]))->assertSee('est-custom-css', false)->assertDontSee('nocssBar', false);
    }

    public function test_stored_unsafe_css_is_not_injected(): void
    {
        $est = $this->owner->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['theme' => ['css' => '</style><script>alert(1)</script>']])]);
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertDontSee('alert(1)', false)->assertDontSee('est-custom-css', false);
    }

    public function test_tokens_build_the_whole_neutral_scale_with_readable_derived_colors(): void
    {
        // بلا تخصيص = ألوان النظام نفسها
        foreach (CustomTheme::DEFAULTS as $mode => $defaults) {
            $this->assertSame($defaults, CustomTheme::resolve([], $mode));
        }
        $this->assertSame([], CustomTheme::tokensCss([]));

        // خلفية لحمية في الفاتح (لقطة حسن): السطح والنص والحدود تُشتق منها، والنص مقروء على السطح والخلفية
        $r = CustomTheme::resolve(['primary' => '#3c8033', 'background' => '#6a4444'], 'light');
        $this->assertNotSame('#ffffff', $r['surface']);
        $this->assertGreaterThanOrEqual(7, CustomTheme::contrast($r['text'], $r['surface']));
        $this->assertGreaterThanOrEqual(4.5, CustomTheme::contrast($r['muted'], $r['surface']));
        $vars = CustomTheme::vars($r, 'light');
        $this->assertSame([$r['surface'], '#6a4444', $r['text']], [$vars['white'], $vars['slate-50'], $vars['slate-800']]);
        // والأساسي القريب من الخلفية يُحذَّر منه
        $this->assertNotEmpty(CustomTheme::warnings(['light' => ['primary' => '#3c8033', 'background' => '#6a4444'], 'dark' => []]));

        // كل القوالب الجاهزة بتباين مقروء في الوضعين
        foreach (CustomTheme::PRESETS as $key => $preset) {
            $this->assertSame([], CustomTheme::warnings($preset), $key);
        }

        // الشريط الجانبي الداكن في الفاتح له سلّم خاص بنص فاتح
        $css = implode("\n", CustomTheme::tokensCss(CustomTheme::PRESETS['emerald']));
        $this->assertStringContainsString('html:not(.dark) :is(.app-side,.app-top){--color-white:#064e3b', $css);
        $side = CustomTheme::preview(CustomTheme::PRESETS['emerald'])['modes']['light'];
        $this->assertGreaterThanOrEqual(7, CustomTheme::contrast($side['side_text'], '#064e3b'));
    }

    public function test_optional_tokens_are_saved_as_auto_and_layout_marks_sidebar_and_top_bar(): void
    {
        $this->actingAs($this->owner)->put(route('appearance.update'), $this->payload(['light' => ['surface' => '#fffdf9', 'sidebar' => '#2f3816']]))->assertSessionHasNoErrors();
        $theme = $this->owner->establishment->fresh()->settings['theme'];
        $this->assertSame(['#fffdf9', '#2f3816', null], [$theme['light']['surface'], $theme['light']['sidebar'], $theme['light']['text']]);
        $this->assertNull($theme['dark']['surface']);
        $this->assertSame(2 + 2 + 2 + 2, CustomTheme::changes($this->owner->establishment->fresh()));

        $this->actingAs($this->owner)->put(route('appearance.update'), $this->payload(['light' => ['border' => 'blue']]))->assertSessionHasErrors('light.border');

        $html = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('app-side', $html);
        $this->assertStringContainsString('app-top', $html);
        $this->assertStringContainsString(':is(.app-side,.app-top){--color-white:#2f3816', $html);

        $this->actingAs($this->owner)->get(route('appearance.index'))->assertOk()->assertSee(__('قوالب جاهزة'))->assertSee('data-preset="emerald"', false);
    }

    public function test_preview_returns_resolved_tokens_css_and_warnings_without_saving(): void
    {
        $this->actingAs($this->owner)->postJson(route('appearance.preview'), ['light' => ['primary' => '#3c8033', 'background' => '#6a4444'], 'dark' => ['primary' => '#fafafa', 'background' => '#0a0a0a'], 'font' => 'cairo'])
            ->assertOk()->assertJsonPath('modes.light.background', '#6a4444')->assertJsonPath('modes.dark.surface', '#18181b')
            ->assertJsonStructure(['modes' => ['light' => ['surface', 'side_text', 'on_primary']], 'css', 'warnings']);
        $this->assertArrayNotHasKey('theme', $this->owner->establishment->fresh()->settings ?? []);

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->postJson(route('appearance.preview'), [])->assertForbidden();
    }

    public function test_export_then_import_round_trip_with_strict_validation(): void
    {
        $this->actingAs($this->owner)->put(route('appearance.update'), $this->payload(['light' => ['surface' => '#fffdf9']]))->assertSessionHasNoErrors();
        $res = $this->actingAs($this->owner)->get(route('appearance.export'))->assertOk()->assertHeader('Content-Type', 'application/json; charset=utf-8');
        $this->assertStringContainsString('attachment;', $res->headers->get('Content-Disposition'));
        $file = json_decode($res->getContent(), true);
        $this->assertSame(CustomTheme::SCHEMA, $file['$schema']);
        $this->assertArrayHasKey('instructions', $file);
        $this->assertSame(CustomTheme::TOKENS, array_keys($file['tokens']));
        $this->assertSame(['#1d4ed8', '#fffdf9', null, 'tahoma'], [$file['theme']['light']['primary'], $file['theme']['light']['surface'], $file['theme']['light']['text'], $file['theme']['font']]);

        // التعديل كما يرده ChatGPT (داخل ```json) ثم الاستيراد بالنص
        $file['theme']['light']['primary'] = '#0f766e';
        $file['theme']['dark']['sidebar'] = '#101418';
        $this->actingAs($this->owner)->post(route('appearance.import'), ['json' => "```json\n".json_encode($file)."\n```"])->assertSessionHasNoErrors()->assertSessionHas('status');
        $theme = $this->owner->establishment->fresh()->settings['theme'];
        $this->assertSame(['#0f766e', '#101418', '.btn-primary { border-radius: 6px; }'], [$theme['light']['primary'], $theme['dark']['sidebar'], $theme['css']]);

        // ومن ملف: كائن theme وحده
        $upload = \Illuminate\Http\UploadedFile::fake()->createWithContent('t.json', json_encode(CustomTheme::PRESETS['navy']));
        $this->actingAs($this->owner)->post(route('appearance.import'), ['file' => $upload])->assertSessionHasNoErrors();
        $this->assertSame('#1e3a8a', $this->owner->establishment->fresh()->settings['theme']['light']['primary']);

        // تحقق صارم: لون غير hex، ورمز وخط غير معروفين، وكود خطر، وJSON تالف، ومخطط آخر — ولا يتغير المحفوظ
        $bad = $file;
        $bad['theme']['light']['primary'] = 'red';
        $bad['theme']['dark']['glow'] = '#ffffff';
        $bad['theme']['font'] = 'comic';
        $bad['theme']['css'] = '@import url(https://evil.test/x.css);';
        $this->actingAs($this->owner)->post(route('appearance.import'), ['json' => json_encode($bad)])->assertSessionHasErrors('import');
        $errors = session('errors')->get('import');
        $this->assertGreaterThanOrEqual(4, count($errors));
        $this->actingAs($this->owner)->post(route('appearance.import'), ['json' => '{not json'])->assertSessionHasErrors('import');
        $this->actingAs($this->owner)->post(route('appearance.import'), ['json' => json_encode(['$schema' => 'other', 'theme' => $file['theme']])])->assertSessionHasErrors('import');
        $this->actingAs($this->owner)->post(route('appearance.import'), [])->assertSessionHasErrors(['file', 'json']);
        $this->assertSame('#1e3a8a', $this->owner->establishment->fresh()->settings['theme']['light']['primary']);

        // استيراد القالب المحايد = إزالة التخصيص
        $this->actingAs($this->owner)->post(route('appearance.import'), ['json' => json_encode(CustomTheme::PRESETS['neutral'])])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('theme', $this->owner->establishment->fresh()->settings ?? []);
    }
}
