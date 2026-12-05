<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\OnlineStore;
use App\Models\User;
use App\Support\CustomTheme;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** مظهر المتجر الإلكتروني والمنيو (TAS-2731): مثل لوحة التحكم افتراضيًا، أو الافتراضي، أو مظهر خاص، والحقن في صفحاتهما بالتنقية نفسها و?nocss=1 */
class SurfaceThemeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment;
        $est->forceFill(['addons' => null])->save(); // null = كل الإضافات
        $this->store = OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $est->branches()->value('id'), 'location_id' => $est->locations()->value('locations.id'),
            'name' => 'متجر التجربة', 'slug' => 'theme-shop', 'is_active' => true, 'pickup' => true]);
        $this->branch = $est->branches()->where('is_active', true)->whereNotNull('menu_token')->orderBy('id')->firstOrFail();
        $this->branch->update(['activity_id' => Activity::create(['establishment_id' => $est->id, 'name' => 'مقهى', 'mode' => 'restaurant'])->id]);
    }

    private function theme(string $primary, string $font = 'tahoma', string $css = ''): array
    {
        return ['light' => ['primary' => $primary, 'background' => '#f8fafc'], 'dark' => ['primary' => '#93c5fd', 'background' => '#020617'], 'font' => $font, 'css' => $css];
    }

    private function pages(): array
    {
        return ['/s/theme-shop', '/m/'.$this->branch->menu_token, '/t/'.($this->branch->diningTables()->value('qr_token') ?? $this->branch->diningTables()->create(['establishment_id' => $this->branch->establishment_id, 'name' => 'T1'])->qr_token)];
    }

    public function test_tabs_appear_only_for_enabled_addons_and_unknown_surface_is_404(): void
    {
        $this->actingAs($this->owner)->get(route('appearance.index'))->assertOk()
            ->assertSee('data-surface-tab="store"', false)->assertSee('data-surface-tab="menu"', false)
            ->assertSee('المتجر الإلكتروني والمنيو الإلكتروني إن كانت إضافتاهما مفعّلتين');
        $this->get(route('appearance.index', ['surface' => 'store']))->assertOk()
            ->assertSee('name="mode" value="same"', false)->assertSee('مثل لوحة التحكم')->assertSee('فتح المتجر')->assertSee($this->store->url(), false);
        $this->get(route('appearance.index', ['surface' => 'menu']))->assertOk()->assertSee('فتح المنيو');

        $this->owner->establishment->forceFill(['addons' => ['restaurant']])->save();
        $this->get(route('appearance.index'))->assertOk()->assertDontSee('data-surface-tab="store"', false)->assertSee('data-surface-tab="menu"', false);
        $this->get(route('appearance.index', ['surface' => 'store']))->assertNotFound();
        $this->put(route('appearance.update'), ['surface' => 'store', 'mode' => 'default'])->assertNotFound();
        $this->get(route('appearance.index', ['surface' => 'nope']))->assertNotFound();
    }

    public function test_same_as_dashboard_by_default_injects_colors_and_font_without_advanced_css(): void
    {
        foreach ($this->pages() as $url) {
            $this->get($url)->assertOk()->assertDontSee('est-custom-css', false);
        }
        $this->actingAs($this->owner)->put(route('appearance.update'), $this->theme('#b91c1c', 'tahoma', '.card { border-radius: 3px }'))->assertRedirect();
        auth()->logout();

        foreach ($this->pages() as $url) {
            $this->get($url)->assertOk()->assertSee('<style id="est-custom-css">', false)
                ->assertSee('--color-brand-600:#b91c1c', false)->assertSee('Tahoma', false)
                // CSS المتقدم مكتوب لعناصر لوحة التحكم، فلا يرثه المتجر ولا المنيو
                ->assertDontSee('border-radius: 3px', false);
        }
        // تتبع الطلب صفحة متجر أيضًا
        $this->assertStringContainsString('--color-brand-600:#b91c1c', $this->trackHead());
    }

    /** رأس صفحة تتبع الطلب بلا طلب حقيقي: الجزء المشترك فيها هو partials.surface-theme */
    private function trackHead(): string
    {
        return view('partials.surface-theme', ['est' => $this->owner->establishment, 'surface' => 'store'])->render();
    }

    public function test_store_header_follows_the_sidebar_and_top_bar_color_with_a_readable_logo(): void
    {
        // طلب حسن #82/#83: لون «الشريط الجانبي والعلوي» في المعاينة يظهر في رأس المتجر أيضًا
        $est = $this->owner->establishment;
        $est->update(['settings' => ['theme' => ['light' => ['primary' => '#4d5b23', 'background' => '#f4f5ee', 'surface' => '#ffffff', 'sidebar' => '#2f3816'], 'dark' => ['sidebar' => '#f4f5ee'], 'font' => 'cairo', 'css' => '']] + ($est->settings ?? [])]);
        $html = $this->get('/s/theme-shop')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<header class="app-top [^"]*" data-store-header>/', $html);
        $this->assertStringContainsString('html:not(.dark) :is(.app-side,.app-top){--color-white:#2f3816', $html);
        // الشريط داكن في الفاتح: هالة للشعار والأحادي يُعكس، والشريط فاتح في الداكن: بلا معالجة
        $this->assertStringContainsString('html:not(.dark) :is(.app-side,.app-top) .logo-img.logo-mono{filter:invert(1)}', $html);
        $this->assertStringContainsString('html.dark :is(.app-side,.app-top) .logo-img{filter:none}', $html);
    }

    public function test_default_and_custom_modes_per_surface(): void
    {
        $this->actingAs($this->owner)->put(route('appearance.update'), $this->theme('#b91c1c'));
        // المتجر: الافتراضي، والمنيو: مظهر خاص بكود منقّى
        $this->put(route('appearance.update'), ['surface' => 'store', 'mode' => 'default'])->assertRedirect(route('appearance.index', ['surface' => 'store']));
        $this->put(route('appearance.update'), ['surface' => 'menu', 'mode' => 'custom'] + $this->theme('#047857', 'naskh', '.menu-item { border-radius: 9px }'))
            ->assertRedirect(route('appearance.index', ['surface' => 'menu']));
        $est = $this->owner->establishment->fresh();
        $this->assertSame('default', $est->settings['theme_store']);
        $this->assertSame('#047857', $est->settings['theme_menu']['light']['primary']);
        $this->assertSame('#b91c1c', $est->settings['theme']['light']['primary']); // لوحة التحكم كما هي
        $this->get(route('appearance.index', ['surface' => 'menu']))->assertOk()->assertSee('value="#047857"', false);

        // كود خطر في المظهر الخاص مرفوض كما في لوحة التحكم
        $this->put(route('appearance.update'), ['surface' => 'menu', 'mode' => 'custom'] + $this->theme('#047857', 'naskh', '</style><script>alert(1)</script>'))->assertSessionHasErrors('css');
        auth()->logout();

        $this->get('/s/theme-shop')->assertOk()->assertDontSee('est-custom-css', false);
        $menu = $this->get('/m/'.$this->branch->menu_token)->assertOk()->assertSee('--color-brand-600:#047857', false)->assertSee('border-radius: 9px', false)->assertDontSee('#b91c1c', false);
        $this->assertStringNotContainsString('<script>alert', $menu->getContent());

        // ?nocss=1 يعطله للجلسة في صفحات العميل أيضًا، و?nocss=0 يعيده
        $this->get('/m/'.$this->branch->menu_token.'?nocss=1')->assertOk()->assertDontSee('est-custom-css', false);
        $this->get('/m/'.$this->branch->menu_token)->assertDontSee('est-custom-css', false);
        $this->get('/m/'.$this->branch->menu_token.'?nocss=0')->assertSee('est-custom-css', false);

        // «مثل لوحة التحكم» يحذف المظهر الخاص فيرث من جديد
        $this->actingAs($this->owner)->put(route('appearance.update'), ['surface' => 'menu', 'mode' => 'same'])->assertRedirect();
        $this->assertArrayNotHasKey('theme_menu', $this->owner->establishment->fresh()->settings);
        auth()->logout();
        $this->get('/m/'.$this->branch->menu_token)->assertSee('--color-brand-600:#b91c1c', false);
    }

    public function test_custom_surface_identical_to_default_is_kept_as_default_and_export_import_per_surface(): void
    {
        $this->actingAs($this->owner)->put(route('appearance.update'), $this->theme('#b91c1c'));
        $default = CustomTheme::clean([]);
        $this->put(route('appearance.update'), ['surface' => 'store', 'mode' => 'custom'] + ['light' => $default['light'], 'dark' => $default['dark'], 'font' => 'cairo'])->assertRedirect();
        $this->assertSame('default', $this->owner->establishment->fresh()->settings['theme_store']);

        $json = json_encode(CustomTheme::export(CustomTheme::clean($this->theme('#7c3aed', 'arial')), 'x'));
        $this->post(route('appearance.import', ['surface' => 'store']), ['json' => $json])->assertRedirect(route('appearance.index', ['surface' => 'store']));
        $this->assertSame('#7c3aed', $this->owner->establishment->fresh()->settings['theme_store']['light']['primary']);
        $this->get(route('appearance.export', ['surface' => 'store']))->assertOk()->assertHeader('Content-Disposition')->assertSee('#7c3aed', false);
        $this->assertStringEndsWith('-store.json"', $this->get(route('appearance.export', ['surface' => 'store']))->headers->get('Content-Disposition'));
    }
}
