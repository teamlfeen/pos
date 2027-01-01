<?php

namespace Tests\Feature;

use App\Support\LegacyVite;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** نسخة CSS للمحركات القديمة (BUG-4064): WebView أجهزة الكاشير قبل Chrome 99 يتجاهل كتل @layer في Tailwind 4 */
class LegacyCssTest extends TestCase
{
    private string $dir = 'test-legacy-build';

    protected function setUp(): void
    {
        parent::setUp();
        File::ensureDirectoryExists(public_path($this->dir.'/assets'));
        File::put(public_path($this->dir.'/manifest.json'), json_encode([
            'resources/css/app.css' => ['file' => 'assets/app-abc.css', 'src' => 'resources/css/app.css', 'isEntry' => true],
            'resources/js/app.js' => ['file' => 'assets/app-abc.js', 'src' => 'resources/js/app.js', 'isEntry' => true],
        ]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path($this->dir));
        parent::tearDown();
    }

    private function render(array $entries): string
    {
        return (string) (new LegacyVite)($entries, $this->dir);
    }

    public function test_the_legacy_stylesheet_is_added_only_for_engines_without_css_layers(): void
    {
        File::put(public_path($this->dir.'/legacy-css.json'), json_encode(['resources/css/app.css' => 'assets/app-legacy-xyz.css']));

        $html = $this->render(['resources/css/app.css', 'resources/js/app.js']);

        $this->assertStringContainsString('assets/app-abc.css', $html);
        $this->assertStringContainsString('window.CSSLayerBlockRule||document.write(', $html);
        $this->assertStringContainsString('app-legacy-xyz.css', $html);
        // سكربت الصفحة وحده لا يضيفها
        $this->assertStringNotContainsString('CSSLayerBlockRule', $this->render(['resources/js/app.js']));
    }

    public function test_light_and_dark_legacy_stylesheets_follow_the_dark_class(): void
    {
        File::put(public_path($this->dir.'/legacy-css.json'), json_encode([
            'resources/css/app.css' => 'assets/app-legacy-xyz.css',
            'resources/css/app.css#dark' => 'assets/app-legacy-dark-xyz.css',
        ]));

        $html = $this->render(['resources/css/app.css', 'resources/js/app.js']);

        $this->assertStringContainsString('if(!window.CSSLayerBlockRule){document.write(', $html);
        $this->assertStringContainsString('app-legacy-xyz.css', $html);
        $this->assertStringContainsString('app-legacy-dark-xyz.css', $html);
        // الداكنة معطّلة حتى يظهر صنف dark على الصفحة، ويُراقَب تغيّره
        $this->assertStringContainsString('id=\\u0022lfLegacyD\\u0022 media=\\u0022not all\\u0022', $html);
        $this->assertStringContainsString('MutationObserver', $html);
    }

    public function test_nothing_is_added_without_a_legacy_build(): void
    {
        $this->assertStringNotContainsString('CSSLayerBlockRule', $this->render(['resources/css/app.css']));
    }

    public function test_the_container_resolves_vite_with_the_legacy_stylesheet(): void
    {
        $this->assertInstanceOf(LegacyVite::class, app(Vite::class));
    }

    public function test_the_build_writes_a_layer_free_stylesheet(): void
    {
        $json = public_path('build/legacy-css.json');
        if (! is_file($json)) {
            $this->markTestSkipped('vite build has not run');
        }
        $css = File::get(public_path('build/'.json_decode(File::get($json), true)['resources/css/app.css']));

        $this->assertStringNotContainsString('@layer', $css);
        $this->assertStringNotContainsString('oklch(', $css);
        $this->assertStringContainsString('.bg-black', $css);
        // Chrome 69 لا يفهم :where ولا padding-inline ولا #RGBA (TAS-3483)
        $this->assertStringNotContainsString(':where(', $css);
        $this->assertStringNotContainsString('padding-inline:', $css);
        $this->assertDoesNotMatchRegularExpression('/:#[0-9a-f]{4}[;}!]/i', $css);
        // الفاتحة بلا قواعد dark:، والداكنة تكتبها بلا شرط
        $this->assertStringNotContainsString('.dark\\:bg-slate-900{', $css);
        $dark = File::get(public_path('build/'.json_decode(File::get($json), true)['resources/css/app.css#dark']));
        $this->assertStringContainsString('.dark\\:bg-slate-900{', $dark);
    }
}
