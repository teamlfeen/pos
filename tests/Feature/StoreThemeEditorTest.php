<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Role;
use App\Models\StoreTheme;
use App\Models\StoreThemeVersion;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\StoreThemes;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * المحرر المرئي للمتجر والثيمات (TAS-3757): الثيم المنشور من التصميم الحالي، والمسودة لا تمس المتجر الحي، والنشر والاستعادة،
 * وأقسام كل صفحة، وخيارات التصميم، وتنقية CSS، وJavaScript في صفحات التصفح فقط وبصلاحيته، والوصول والمعاينة.
 */
class StoreThemeEditorTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0 Safari/537.36';

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'theme-shop', 'name' => 'متجر الثيمات', 'is_active' => true, 'pickup' => true, 'require_login' => false,
            'design' => ['sections' => [['key' => 'new', 'on' => true, 'title' => 'وصل اليوم'], ['key' => 'best', 'on' => true]]]]);
    }

    private function userWith(array $permissions): User
    {
        $role = Role::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'دور '.microtime(true), 'permissions' => $permissions]);
        $user = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'موظف', 'email' => md5(microtime()).'@test.sa',
            'role' => 'employee', 'role_id' => $role->id, 'password' => 'Pass@1234']);
        $user->branches()->attach(Branch::where('establishment_id', $this->owner->establishment_id)->pluck('id'));

        return $user;
    }

    private function theme(): StoreTheme
    {
        return StoreThemes::ensure($this->store, $this->owner);
    }

    /** حالة المحرر الحالية مع تعديل */
    private function state(StoreTheme $theme, callable $edit): array
    {
        $state = StoreThemes::editorState($this->store, (array) $theme->settings);
        $edit($state);
        unset($state['footer_groups'], $state['own_font']);

        return $state;
    }

    private function save(StoreTheme $theme, array $state, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)->putJson(route('online-stores.themes.save', [$this->store, $theme]), ['state' => $state]);
    }

    private function publish(StoreTheme $theme)
    {
        return $this->actingAs($this->owner)->postJson(route('online-stores.themes.publish', [$this->store, $theme]))->assertOk();
    }

    /** صفحة من المتجر كما يراها زائر */
    private function visit(string $route = 'show', array $params = [], array $query = [])
    {
        auth()->logout();

        return $this->withHeaders(['User-Agent' => self::UA])->get(route('store.'.$route, [$this->store->slug, ...$params], false).($query ? '?'.http_build_query($query) : ''));
    }

    private function rich(string $title, string $id = 'blk00001'): array
    {
        return ['key' => 'b:'.$id, 'on' => true, 'block' => ['type' => 'rich', 'id' => $id, 'title' => $title, 'text' => 'نص القسم', 'style' => ['bg' => '', 'align' => 'start', 'pad' => 'md']]];
    }

    public function test_first_visit_turns_the_live_design_into_a_published_theme(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.themes.index', $this->store))->assertOk()->assertSee('التصميم الحالي')->assertSee('data-swatch', false);
        $themes = StoreTheme::where('online_store_id', $this->store->id)->get();
        $this->assertCount(1, $themes);
        $this->assertSame('published', $themes[0]->status);
        $this->assertEquals($this->store->fresh()->design, $themes[0]->settings);
        $this->assertSame('initial', StoreThemeVersion::where('store_theme_id', $themes[0]->id)->value('note'));
        // زيارة ثانية لا تنشئ ثيمًا آخر
        $this->actingAs($this->owner)->get(route('online-stores.editor', $this->store))->assertOk()->assertSee('data-ed-frame', false)->assertSee('editor', false);
        $this->assertSame(1, StoreTheme::where('online_store_id', $this->store->id)->count());
    }

    public function test_saving_keeps_the_live_store_and_publishing_changes_it_with_a_version(): void
    {
        $theme = $this->theme();
        $state = $this->state($theme, function (&$s) {
            $s['sections']['base'][] = $this->rich('مرحبًا بالمحرر');
            $s['options']['breadcrumbs'] = false;
        });
        $this->save($theme, $state)->assertOk()->assertJsonPath('unpublished', true);

        $this->assertArrayNotHasKey('options', (array) $this->store->fresh()->design);
        $this->visit()->assertOk()->assertDontSee('مرحبًا بالمحرر');

        $this->publish($theme);
        $live = (array) $this->store->fresh()->design;
        $this->assertFalse($live['options']['breadcrumbs']);
        $this->assertSame(2, StoreThemeVersion::where('store_theme_id', $theme->id)->count());
        $this->visit()->assertOk()->assertSee('مرحبًا بالمحرر')->assertSee('[data-crumbs]{display:none!important}', false);
    }

    public function test_restoring_a_previous_version_republishes_it(): void
    {
        $theme = $this->theme();
        $first = StoreThemeVersion::where('store_theme_id', $theme->id)->firstOrFail();
        $this->save($theme, $this->state($theme, fn (&$s) => $s['sections']['base'][] = $this->rich('قسم مؤقت')))->assertOk();
        $this->publish($theme);
        $this->visit()->assertSee('قسم مؤقت');

        $this->actingAs($this->owner)->postJson(route('online-stores.themes.restore', [$this->store, $theme, $first->id]))->assertOk()->assertJsonStructure(['state', 'versions']);
        $this->visit()->assertOk()->assertDontSee('قسم مؤقت');
        $this->assertEquals($first->settings, $this->store->fresh()->design);
        $this->assertSame('restore', StoreThemeVersion::where('store_theme_id', $theme->id)->orderByDesc('id')->value('note'));
    }

    public function test_themes_can_be_created_duplicated_renamed_and_deleted_except_the_published_one(): void
    {
        $published = $this->theme();
        $this->actingAs($this->owner)->post(route('online-stores.themes.store', $this->store), ['name' => 'عروض رمضان'])->assertRedirect();
        $draft = StoreTheme::where('name', 'عروض رمضان')->firstOrFail();
        $this->assertSame('draft', $draft->status);
        $this->assertEquals($published->settings, $draft->settings);

        $this->actingAs($this->owner)->post(route('online-stores.themes.duplicate', [$this->store, $draft]))->assertRedirect();
        $this->assertTrue(StoreTheme::where('name', 'نسخة من عروض رمضان')->exists());

        $this->actingAs($this->owner)->put(route('online-stores.themes.update', [$this->store, $draft]), ['name' => 'عروض العيد'])->assertRedirect();
        $this->assertSame('عروض العيد', $draft->fresh()->name);

        $this->actingAs($this->owner)->delete(route('online-stores.themes.destroy', [$this->store, $draft]))->assertRedirect();
        $this->assertModelMissing($draft);

        $this->actingAs($this->owner)->from(route('online-stores.themes.index', $this->store))->delete(route('online-stores.themes.destroy', [$this->store, $published]))->assertSessionHasErrors('theme');
        $this->assertModelExists($published);

        // نشر ثيم آخر يعيد المنشور السابق مسودة: منشور واحد دائمًا
        $copy = StoreTheme::where('name', 'نسخة من عروض رمضان')->firstOrFail();
        $this->publish($copy);
        $this->assertSame('draft', $published->fresh()->status);
        $this->assertSame(1, StoreTheme::where('online_store_id', $this->store->id)->where('status', 'published')->count());
    }

    public function test_page_sections_are_added_reordered_hidden_duplicated_and_removed_per_page(): void
    {
        $theme = $this->theme();
        $state = $this->state($theme, function (&$s) {
            $list = collect($s['sections']['base'])->keyBy('key')->all();
            // «الأكثر مبيعًا» أولًا، و«كل الأصناف» مخفي، و«التصنيفات» محذوف، وقسم مضاف ونسخته بعدها
            $list['all']['on'] = false;
            $list['categories']['removed'] = true;
            $rich = $this->rich('قسم الرئيسية');
            $copy = $this->rich('نسخة القسم', 'blk00002');
            $s['sections']['base'] = [$list['best'], $rich, $copy, ...array_values(array_diff_key($list, ['best' => 1]))];
            $s['layouts']['product'] = [$this->rich('قبل المنتج', 'blk00003'), ['key' => 'main']];
            $s['layouts']['cart'] = [['key' => 'main'], $this->rich('بعد السلة', 'blk00004'), ['key' => 'b:blk00005', 'on' => false, 'block' => ['type' => 'rich', 'id' => 'blk00005', 'title' => 'قسم مخفي في السلة']]];
            $s['layouts']['category'] = [['key' => 'main'], ['key' => 'b:blk00006', 'on' => true, 'block' => ['type' => 'divider', 'id' => 'blk00006', 'rule' => 'dots']]];
        });
        $this->save($theme, $state)->assertOk();
        $this->publish($theme);

        $design = (array) $this->store->fresh()->design;
        $keys = array_column($design['sections'], 'key');
        $this->assertSame(['best', 'b:blk00001', 'b:blk00002'], array_slice($keys, 0, 3));
        $this->assertTrue(collect($design['sections'])->firstWhere('key', 'categories')['removed']);
        $this->assertSame(['b:blk00003', 'main'], array_column($design['layouts']['product'], 'key'));

        $home = $this->visit()->assertOk()->assertSee('قسم الرئيسية')->assertSee('نسخة القسم')->assertDontSee('data-section="all"', false)->assertDontSee('data-section="categories"', false);
        $this->assertLessThan(strpos($home->getContent(), 'نسخة القسم'), strpos($home->getContent(), 'قسم الرئيسية'));

        $product = OnlineOrderService::catalogQuery($this->store)->whereNull('parent_id')->value('public_id');
        $this->assertNotNull($product);
        $page = $this->visit('product', [$product])->assertOk()->assertSee('قبل المنتج')->getContent();
        $this->assertLessThan(strpos($page, 'data-crumbs'), strpos($page, 'قبل المنتج'));
        $this->visit('cart')->assertOk()->assertSee('بعد السلة')->assertDontSee('قسم مخفي في السلة');
        $this->visit('products')->assertOk()->assertSee('data-divider="dots"', false);

        // صفحة التصميم المفصّلة تحفظ الترتيب دون أن تُسقط القسم المضاف
        $classic = collect($design['sections'])->map(fn ($s) => ['key' => $s['key'], 'on' => $s['on'] ? 1 : 0])->reverse()->values()->all();
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => $classic])->assertRedirect();
        $after = collect($this->store->fresh()->design['sections'])->keyBy('key');
        $this->assertSame('قسم الرئيسية', $after['b:blk00001']['block']['title']);
        // ويُنسخ تعديلها إلى الثيم المنشور، فلا يعيده النشر القادم
        $this->assertSame(array_column($this->store->fresh()->design['sections'], 'key'), array_column($theme->fresh()->settings['sections'], 'key'));
    }

    public function test_design_options_are_honored_by_the_storefront(): void
    {
        $theme = $this->theme();
        $this->save($theme, $this->state($theme, function (&$s) {
            $s['options'] = ['arabic_digits' => true, 'protect' => true, 'breadcrumbs' => true, 'equal_heights' => true];
            $s['fit'] = 'cover';
            $s['brand']['primary'] = '#7c2d12';
        }))->assertOk();
        $this->publish($theme);

        $home = $this->visit()->assertOk();
        $this->assertMatchesRegularExpression('/<html lang="ar"[^>]*data-opt-digits[^>]*data-opt-protect/', $home->getContent());
        $home
            ->assertSee('.store-card{height:100%}', false)->assertSee('user-select:none', false)
            ->assertSee('.store-card-img,.store-card-img2{object-fit:cover', false)
            ->assertSee('id="store-brand"', false)->assertSee('#7c2d12', false)
            ->assertDontSee('[data-crumbs]{display:none', false);
        // الأرقام العربية للواجهة العربية فقط
        auth()->logout();
        $this->followingRedirects()->withHeaders(['User-Agent' => self::UA])->get(route('store.show', [$this->store->slug], false).'?lang=en')->assertOk()->assertDontSee('<html lang="en" dir="ltr" data-opt-digits', false);
    }

    public function test_custom_css_is_sanitized(): void
    {
        $cases = [
            ['.a{color:red}</style><script>alert(1)</script>', 'tag'],
            ['@import url(http://evil.test/x.css); .a{color:red}', 'import'],
            ['@import "//evil.test/x.css"; .a{color:red}', 'import'],
            ['.a{width:expression(alert(1))}', 'expression'],
            ['.a{width:\65xpression(alert(1))}', 'expression'],
            ['.a{width:expr/**/ession(alert(1))}', 'expression'],
            ['.a{behavior:url(x.htc)}', 'behavior'],
            ['.a{-moz-binding:url(x.xml#x)}', 'binding'],
            ['.a{background:url(javascript:alert(1))}', 'url'],
            ['.a{background:url("data:text/html;base64,PHNjcmlwdD4=")}', 'url'],
        ];
        foreach ($cases as [$css, $code]) {
            [$clean, $removed] = StoreThemes::sanitizeCss($css);
            $this->assertContains($code, $removed, $css);
            $this->assertDoesNotMatchRegularExpression('#</style|expression\(|javascript:|behavior:|-moz-binding|data:text|http://#i', $clean, $css);
        }
        // ما يصلح يبقى كما هو
        $ok = '@import url("https://fonts.googleapis.com/css2?family=Tajawal"); .\31 0{content:"\f101"} .b{background:url(data:image/png;base64,AAAA)} [data-store-header]>a{color:#111}';
        [$clean, $removed] = StoreThemes::sanitizeCss($ok);
        $this->assertSame([], $removed);
        $this->assertSame($ok, $clean);

        // الحفظ ينقّي ويخبر بما حُذف، والمتجر لا يرى إلا النسخة النقية
        $theme = $this->theme();
        $this->save($theme, $this->state($theme, fn (&$s) => $s['code']['css'] = '.store-card{border-radius:2rem} .x{behavior:url(a.htc)}</style><b>'))
            ->assertOk()->assertJsonCount(2, 'css_removed');
        $this->assertSame('.store-card{border-radius:2rem} .x{}b>', $theme->fresh()->settings['code']['css']);
        $this->publish($theme);
        $this->visit()->assertSee('<style id="store-custom-css">.store-card{border-radius:2rem}', false);
        // لا يتجاوز 50 كيلوبايت
        $this->save($theme, $this->state($theme, fn (&$s) => $s['code']['css'] = str_repeat('a', StoreThemes::CSS_MAX + 1)))->assertStatus(422);
    }

    public function test_custom_js_runs_only_on_the_public_storefront_and_needs_its_permission(): void
    {
        $theme = $this->theme();
        $js = 'window.__lfeenThemeJs = 1;';
        // مستخدم بصلاحية المتجر بلا صلاحية الكود: يُحفظ الباقي ويبقى الكود كما هو
        $staff = $this->userWith(['settings']);
        $this->assertFalse($staff->can('store-code'));
        $this->save($theme, $this->state($theme, function (&$s) use ($js) {
            $s['code'] = ['css' => '.z{color:red}', 'js' => $js, 'js_on' => true];
            $s['options']['protect'] = true;
        }), $staff)->assertOk();
        $this->assertTrue($theme->fresh()->settings['options']['protect']);
        $this->assertArrayNotHasKey('code', (array) $theme->fresh()->settings);
        $this->actingAs($staff)->get(route('online-stores.editor', $this->store))->assertOk()->assertSee('data-code-locked', false)->assertDontSee('id="edJs"', false);

        $this->save($theme, $this->state($theme, fn (&$s) => $s['code'] = ['css' => '', 'js' => $js.'</script><script>x()', 'js_on' => true]))->assertOk();
        $this->publish($theme);

        $this->visit()->assertOk()->assertSee('id="store-custom-js"', false)->assertSee($js, false)->assertDontSee('</script><script>x()', false);
        $this->visit('checkout')->assertDontSee('__lfeenThemeJs', false);
        $this->visit('orders')->assertDontSee('__lfeenThemeJs', false);
        // لا في لوحة التحكم ولا في المحرر نفسه
        $this->actingAs($this->owner)->get(route('online-stores.design', $this->store))->assertOk()->assertDontSee('id="store-custom-js"', false);
        $this->actingAs($this->owner)->get(route('online-stores.editor', $this->store))->assertOk()->assertDontSee('<script id="store-custom-js">', false);
        // مفتاح الإيقاف في المنصة، وزر التشغيل في الثيم
        config(['app.store_custom_js' => false]);
        $this->visit()->assertDontSee('__lfeenThemeJs', false);
        config(['app.store_custom_js' => true]);
        $this->save($theme, $this->state($theme, fn (&$s) => $s['code']['js_on'] = false))->assertOk();
        $this->publish($theme);
        $this->visit()->assertDontSee('__lfeenThemeJs', false);
    }

    public function test_editor_access_owner_permission_and_other_establishment(): void
    {
        $theme = $this->theme();
        $this->actingAs($this->owner)->get(route('online-stores.editor', [$this->store, $theme]))->assertOk();

        $cashier = $this->userWith(['sell']);
        $this->actingAs($cashier)->get(route('online-stores.editor', $this->store))->assertForbidden();
        $this->actingAs($cashier)->putJson(route('online-stores.themes.save', [$this->store, $theme]), ['state' => []])->assertForbidden();
        $this->actingAs($cashier)->postJson(route('online-stores.themes.publish', [$this->store, $theme]))->assertForbidden();

        $other = Establishment::create(['name' => 'منشأة أخرى']);
        $foreign = OnlineStore::create(['establishment_id' => $other->id, 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id, 'slug' => 'foreign-shop', 'name' => 'متجر آخر', 'is_active' => true, 'pickup' => true]);
        $this->actingAs($this->owner)->get(route('online-stores.editor', $foreign))->assertNotFound();
        $this->actingAs($this->owner)->get(route('online-stores.themes.index', $foreign))->assertNotFound();
        // ثيم متجر آخر برابط هذا المتجر
        $foreignTheme = StoreThemes::ensure($foreign);
        $this->actingAs($this->owner)->putJson(route('online-stores.themes.save', [$this->store, $foreignTheme]), ['state' => []])->assertNotFound();
    }

    public function test_preview_shows_the_unsaved_draft_without_counting_or_indexing(): void
    {
        $theme = $this->theme();
        $token = StoreThemes::token($theme, $this->owner);
        $state = $this->state($theme, fn (&$s) => $s['sections']['base'][] = $this->rich('مسودة لم تُحفظ'));
        $this->actingAs($this->owner)->postJson(route('online-stores.themes.draft', [$this->store, $theme]), ['state' => $state, 'device' => 'desktop'])
            ->assertOk()->assertJsonStructure(['css' => ['store-look', 'store-brand', 'store-options', 'store-custom-css']]);

        $preview = $this->visit('show', [], ['editor' => $token]);
        $preview->assertOk()->assertSee('مسودة لم تُحفظ')->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('id="lfe-sel"', false)->assertSee('data-ts="b:blk00001"', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));
        $this->assertSame(0, (int) DB::table('store_stats')->where('online_store_id', $this->store->id)->where('metric', 'visits')->sum('hits'));

        // المتجر الحي بلا المسودة ولا سكربت المحرر، ورمز مزوّر لا يفتح شيئًا
        $this->visit()->assertOk()->assertDontSee('مسودة لم تُحفظ')->assertDontSee('id="lfe-sel"', false);
        $this->visit('show', [], ['editor' => $token.'x'])->assertOk()->assertDontSee('مسودة لم تُحفظ')->assertDontSee('id="lfe-sel"', false);
        $this->assertNull(StoreThemes::verify($this->store, 'abc.def'));
        // رمز ثيم متجر آخر أو مستخدم فقد صلاحيته لا يصلح
        $staff = $this->userWith(['sell']);
        $this->assertNull(StoreThemes::verify($this->store, StoreThemes::token($theme, $staff)));

        // المتجر المغلق يُعرض في المعاينة برمز المحرر
        $this->store->update(['maintenance' => true]);
        $this->visit('show', [], ['editor' => $token])->assertOk()->assertSee('مسودة لم تُحفظ');
    }
}
