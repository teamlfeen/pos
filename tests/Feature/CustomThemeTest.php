<?php

namespace Tests\Feature;

use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\CustomTheme;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** تخصيص مظهر المنشأة (TAS-2724): التنقية في الخادم، والحقن في لوحة التحكم ونقطة البيع فقط، والعزل بين المنشآت، و?nocss=1 */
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
            $this->assertStringContainsString(':root{--color-brand-600:#1d4ed8', $html);
            $this->assertStringContainsString('.dark body,.dark #pageHead{background-color:#020617}', $html);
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
}
