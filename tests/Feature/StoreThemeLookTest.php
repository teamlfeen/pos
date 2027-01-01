<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\StoreTheme;
use App\Models\User;
use App\Services\StoreThemes;
use App\Support\StorePresets;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/**
 * محرر الثيم الكامل (TAS-4277): خط العناوين ووزنها، والاستدارة والظل والمسافات والتدرج وشدة الحركة،
 * وشكل البطاقة والرأس وشريط التنقل وصفحة المنتج، والثيمات الجاهزة حسب النشاط. القيم من قوائم ثابتة فقط.
 */
class StoreThemeLookTest extends TestCase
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
            'slug' => 'look-shop', 'name' => 'متجر الشكل', 'is_active' => true, 'pickup' => true, 'require_login' => false, 'design' => []]);
    }

    private function theme(): StoreTheme
    {
        return StoreThemes::ensure($this->store, $this->owner);
    }

    private function state(StoreTheme $theme, callable $edit): array
    {
        $state = StoreThemes::editorState($this->store, (array) $theme->settings);
        $edit($state);
        unset($state['footer_groups'], $state['own_font']);

        return $state;
    }

    private function saveAndPublish(StoreTheme $theme, array $state): void
    {
        $this->actingAs($this->owner)->putJson(route('online-stores.themes.save', [$this->store, $theme]), ['state' => $state])->assertOk();
        $this->actingAs($this->owner)->postJson(route('online-stores.themes.publish', [$this->store, $theme]))->assertOk();
    }

    private function visit()
    {
        auth()->logout();

        return $this->withHeaders(['User-Agent' => self::UA])->get(route('store.show', [$this->store->slug], false));
    }

    public function test_new_stores_keep_the_platform_look(): void
    {
        $s = $this->store->designed(null)['style'];
        $this->assertSame(['auto', 'auto', 'auto', 'normal', 'off', 'normal', null], [$s['weight'], $s['radius'], $s['shadow'], $s['space'], $s['gradient'], $s['motion'], $s['font_head']]);
        $this->visit()->assertOk()->assertSee('store-stack', false)
            ->assertDontSee('.store-stack>:not(:last-child)', false)->assertDontSee('linear-gradient(135deg,var(--color-brand-600)', false)->assertDontSee('--mo-y:', false);
    }

    public function test_type_shape_gradient_and_motion_are_saved_and_rendered(): void
    {
        $theme = $this->theme();
        $this->saveAndPublish($theme, $this->state($theme, function (&$s) {
            $s['style'] = array_merge($s['style'], ['font' => 'system', 'font_head' => 'naskh', 'weight' => '900', 'radius' => 'pill', 'shadow' => 'deep',
                'space' => 'airy', 'gradient' => 'both', 'reveal' => 'rise', 'motion' => 'strong']);
        }));

        $style = $this->store->fresh()->designed(null)['style'];
        $this->assertSame(['naskh', '900', 'pill', 'deep', 'airy', 'both', 'strong'], [$style['font_head'], $style['weight'], $style['radius'], $style['shadow'], $style['space'], $style['gradient'], $style['motion']]);
        $this->visit()->assertOk()
            ->assertSee("'Noto Naskh Arabic'", false)->assertSee('font-weight:900!important', false)
            ->assertSee('.btn{border-radius:9999px!important}', false)->assertSee('.input{border-radius:1.25rem!important}', false)
            ->assertSee('0 14px 30px -12px', false)->assertSee('.store-stack>:not(:last-child){margin-block-end:4rem!important}', false)
            ->assertSee('linear-gradient(135deg,var(--color-brand-600)', false)->assertSee('transparent 36rem', false)
            ->assertSee(':root{--mo-y:5rem;--mo-s:.86;--mo-t:1.25s}', false)->assertSee('translateY(var(--mo-y, 2.5rem))', false);
    }

    public function test_card_header_nav_and_product_page_shape_reach_every_device(): void
    {
        $this->store->update(['design' => ['devices' => ['mobile' => ['listing' => ['card' => ['ratio' => 'square']], 'bottomnav' => ['style' => 'docked']]]]]);
        $theme = $this->theme();
        $this->saveAndPublish($theme, $this->state($theme, function (&$s) {
            $s['card'] = ['ratio' => 'portrait', 'radius' => 'none', 'frame' => 'shadow', 'shadow' => 'always', 'cart' => 'icon', 'align' => 'center', 'actions' => 'off', 'btn' => 'outline', 'btn_shape' => 'square', 'fit' => 'cover'];
            $s['fit'] = 'cover';
            $s['header'] = array_merge($s['header'], ['logo' => 'lg', 'logo_at' => 'center', 'name_size' => 'xl', 'account' => 'icon']);
            $s['nav'] = ['style' => 'glass', 'labels' => false];
            $s['pdp'] = ['open' => 'modal', 'zoom' => false, 'lightbox' => true];
        }));

        $store = $this->store->fresh();
        foreach (['desktop', 'mobile'] as $device) {
            $d = $store->designed($device);
            $this->assertSame(['portrait', 'none', 'shadow', 'always', 'icon', 'center', 'off', 'outline', 'square', 'cover'],
                array_map(fn ($k) => $d['listing']['card'][$k], array_keys(StoreThemes::CARD_KEYS)), $device);
            $this->assertSame(['lg', 'center', 'xl', 'icon'], [$d['header']['logo'], $d['header']['logo_at'], $d['header']['name_size'], $d['header']['account']], $device);
            $this->assertSame(['glass', false], [$d['bottomnav']['style'], $d['bottomnav']['labels']], $device);
            $this->assertSame(['modal', false, true], [$d['pdp']['open'], $d['pdp']['zoom'], $d['pdp']['lightbox']], $device);
        }
        $this->visit()->assertOk()->assertSee('.store-card-img,.store-card-img2{object-fit:cover', false);
    }

    public function test_values_outside_the_lists_are_ignored_and_never_reach_the_css(): void
    {
        $theme = $this->theme();
        $evil = 'red}</style><script>alert(1)</script>';
        $this->saveAndPublish($theme, $this->state($theme, function (&$s) use ($evil) {
            $s['style'] = array_merge($s['style'], ['font_head' => $evil, 'weight' => '1000', 'radius' => $evil, 'shadow' => $evil, 'space' => $evil, 'gradient' => $evil, 'motion' => $evil]);
            $s['card'] = ['ratio' => $evil, 'radius' => 'lg'];
            $s['header']['logo_at'] = $evil;
            $s['nav'] = ['style' => $evil];
            $s['pdp'] = ['open' => $evil];
        }));

        $d = $this->store->fresh()->designed(null);
        $this->assertSame([null, 'auto', 'auto', 'auto', 'normal', 'off', 'normal'], [$d['style']['font_head'], $d['style']['weight'], $d['style']['radius'], $d['style']['shadow'], $d['style']['space'], $d['style']['gradient'], $d['style']['motion']]);
        $this->assertSame(['square', 'start', 'docked', 'page'], [$d['listing']['card']['ratio'], $d['header']['logo_at'], $d['bottomnav']['style'], $d['pdp']['open']]);
        $this->visit()->assertOk()->assertDontSee('alert(1)', false);
    }

    public function test_presets_are_suggested_by_activity_and_save_as_a_complete_look(): void
    {
        Activity::where('establishment_id', $this->owner->establishment_id)->update(['is_active' => false]);
        Activity::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'مقهى', 'mode' => 'restaurant', 'kind' => 'cafe', 'is_primary' => true, 'is_active' => true]);

        $presets = StorePresets::forEditor($this->owner->establishment->fresh());
        $this->assertTrue($presets[0]['suggested']);
        $this->assertContains($presets[0]['key'], ['cafe', 'restaurant']);
        $this->assertFalse(collect($presets)->firstWhere('key', 'fashion')['suggested']);

        $res = $this->actingAs($this->owner)->get(route('online-stores.editor', $this->store))->assertOk();
        $res->assertSee('data-presets', false)->assertSee('قهوة دافئة')->assertSee('مقترح لنشاطك');

        // كل قالب يمر من التطبيع كما هو: ما يطبّقه المحرر يُحفظ دون أن يضيع منه شيء
        foreach (StorePresets::ALL as $key => $p) {
            $theme = StoreThemes::create($this->store, 'ثيم '.$key, $this->owner);
            $state = $this->state($theme, function (&$s) use ($p) {
                $s['brand'] = $p['brand'];
                $s['style'] = array_merge($s['style'], $p['style']);
                $s['header'] = array_merge($s['header'], $p['header']);
                $s['card'] = $p['card'];
                $s['fit'] = $p['card']['fit'];
                $s['nav'] = $p['nav'];
            });
            $this->actingAs($this->owner)->putJson(route('online-stores.themes.save', [$this->store, $theme]), ['state' => $state])->assertOk();
            $saved = StoreThemes::editorState($this->store, (array) $theme->fresh()->settings);
            foreach ($p['style'] as $k => $v) {
                $this->assertSame($v, $saved['style'][$k], "$key.style.$k");
            }
            foreach ($p['card'] as $k => $v) {
                $this->assertSame($v, $saved['card'][$k], "$key.card.$k");
            }
            $this->assertSame($p['nav']['style'], $saved['nav']['style'], "$key.nav");
            $this->assertSame(array_filter($p['brand']), array_filter($saved['brand']), "$key.brand");
            $theme->delete();
        }
    }
}
