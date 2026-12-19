<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\User;
use App\Support\MenuDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** غلاف المنيو (BUG-3560): الشعار بلا قص ولا خلفية افتراضيًا، والاسم لا يتكرر مع الشعار، وخيارات التاجر للاسم والحجم والإطار والمحاذاة وصورة الغلاف */
class MenuCoverLookTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'كوكي مي', 'owner_name' => 'سالم', 'email' => 'cover@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'cover@food.test')->first();
        $this->branch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first()->branch;
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function save(array $cover, string $template = 'modern')
    {
        $d = MenuDesign::preset($template);

        return $this->actingAs($this->owner)->put(route('menu-settings.design.save'), [
            'template' => $d['template'], 'mode' => $d['mode'], 'font' => $d['font'], 'font_head' => $d['font_head'], 'radius' => $d['radius'], 'shadow' => $d['shadow'],
            'cats' => $d['cats'], 'items' => $d['items'],
            'light' => collect($d['light'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'dark' => collect($d['dark'])->flatMap(fn ($v, $k) => [$k => $v ?? '#000000', "{$k}_on" => $v ? 1 : 0])->all(),
            'cover' => $cover + ['on' => 1, 'logo' => 1, 'style' => $d['cover']['style'], 'height' => $d['cover']['height'], 'overlay' => $d['cover']['overlay']],
            'show' => array_map('intval', $d['show']), 'badges' => array_map('intval', $d['badges']),
        ]);
    }

    private function menu(): string
    {
        auth()->logout();

        return $this->get(route('branch.menu', $this->branch->fresh()->menu_token ?: tap($this->branch)->renewMenuToken()->menu_token))->assertOk()->getContent();
    }

    private function withLogo(): void
    {
        Storage::fake('local');
        $png = UploadedFile::fake()->image('l.png', 400, 160);
        Storage::disk('local')->put('logos/brand.png', (string) file_get_contents($png->getRealPath()));
        $est = $this->owner->establishment;
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/brand.png']])]);
    }

    private function cover(string $html): string
    {
        preg_match('#<section[^>]*data-menu-cover.*?</section>#s', $html, $m);

        return $m[0] ?? '';
    }

    public function test_defaults_show_the_logo_unframed_and_hide_the_repeated_name(): void
    {
        $this->withLogo();
        $this->save([])->assertSessionHasNoErrors();
        $c = MenuDesign::defaults($this->owner->establishment->fresh())['cover'];
        $this->assertSame(['auto', 'md', 'none', 'center', 'cover'], [$c['name'], $c['logo_size'], $c['logo_frame'], $c['align'], $c['fit']]);

        $cover = $this->cover($this->menu());
        $this->assertStringContainsString('data-logo-frame="none"', $cover);
        $this->assertStringContainsString('--lh: 80px', $cover);
        $this->assertStringNotContainsString('bg-white', $cover);
        $this->assertStringNotContainsString('data-cover-name', $cover);
        $this->assertStringContainsString('alt="كوكي مي"', $cover);
    }

    public function test_a_written_cover_title_or_show_keeps_the_name_and_hide_removes_it(): void
    {
        $this->withLogo();
        $this->save(['title' => 'Cookie Me'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('data-cover-name>Cookie Me', $this->cover($this->menu()));

        $this->save(['name' => 'show'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('data-cover-name>كوكي مي', $this->cover($this->menu()));

        $this->save(['name' => 'hide', 'logo' => 0])->assertSessionHasNoErrors();
        $cover = $this->cover($this->menu());
        $this->assertStringNotContainsString('data-cover-name', $cover);
        $this->assertStringNotContainsString('data-menu-logo', $cover);
    }

    public function test_without_a_logo_the_name_shows_instead_of_a_letter_tile(): void
    {
        $this->save([])->assertSessionHasNoErrors();
        $cover = $this->cover($this->menu());
        $this->assertStringContainsString('data-cover-name>كوكي مي', $cover);
        $this->assertStringNotContainsString('data-menu-logo', $cover);
    }

    public function test_size_frame_alignment_and_fit_render_and_are_validated(): void
    {
        $this->withLogo();
        $this->save(['logo_size' => 'lg', 'logo_frame' => 'circle', 'align' => 'start', 'fit' => 'contain'])->assertSessionHasNoErrors();
        $cover = $this->cover($this->menu());
        $this->assertStringContainsString('--lh: 112px; --lh-lg: 136px', $cover);
        $this->assertStringContainsString('data-logo-frame="circle"', $cover);
        $this->assertStringContainsString('data-cover-align="start"', $cover);
        $this->assertStringContainsString('data-cover-fit="contain"', $cover);

        $this->save(['style' => 'plain', 'logo_frame' => 'card', 'align' => 'start'], 'cafe')->assertSessionHasNoErrors();
        $cover = $this->cover($this->menu());
        $this->assertStringContainsString('data-cover-style="plain"', $cover);
        $this->assertStringContainsString('data-logo-frame="card"', $cover);
        $this->assertStringContainsString('text-start', $cover);

        $this->save(['logo_size' => 'xl', 'logo_frame' => 'square', 'name' => 'x', 'align' => 'end', 'fit' => 'stretch'])
            ->assertSessionHasErrors(['cover.logo_size', 'cover.logo_frame', 'cover.name', 'cover.align', 'cover.fit']);
    }

    public function test_changing_the_template_keeps_the_merchant_cover_choices(): void
    {
        $this->save(['logo_size' => 'sm', 'logo_frame' => 'card', 'name' => 'hide'])->assertSessionHasNoErrors();
        $d = MenuDesign::applyTemplate(MenuDesign::defaults($this->owner->establishment->fresh()), 'luxe');
        $this->assertSame(['sm', 'card', 'hide'], [$d['cover']['logo_size'], $d['cover']['logo_frame'], $d['cover']['name']]);
    }

    public function test_the_editor_offers_the_cover_options(): void
    {
        $this->actingAs($this->owner)->get(route('menu-settings.design'))->assertOk()
            ->assertSee('data-cover-look', false)->assertSee('name="cover[logo_frame]"', false)->assertSee('name="cover[fit]"', false)->assertSee('بطاقة بيضاء');
    }
}
