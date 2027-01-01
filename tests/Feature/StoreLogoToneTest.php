<?php

namespace Tests\Feature;

use App\Models\OnlineStore;
use App\Models\User;
use App\Services\StoreLook;
use App\Support\LogoBackground;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** لون الشعار في رأس المتجر (طلب حسن #19 في TAS-3748): الشعار الخطّي الداكن يُعكس أبيض فوق الرأس الداكن، ويُفرض اللون إن اختاره التاجر */
class StoreLogoToneTest extends TestCase
{
    use RefreshDatabase;

    /** شعار خطّي (حروف رفيعة) أو معبّأ بلون على خلفية شفافة */
    private function png(array $rgb, bool $filled = false): string
    {
        $img = imagecreatetruecolor(80, 40);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        $c = imagecolorallocate($img, ...$rgb);
        if ($filled) {
            imagefilledrectangle($img, 0, 0, 79, 39, $c);
        } else {
            foreach ([4, 20, 36, 52, 68] as $x) {
                imagefilledrectangle($img, $x, 4, $x + 4, 35, $c);
            }
        }
        ob_start();
        imagepng($img);

        return ob_get_clean();
    }

    public function test_ink_is_read_from_line_logos_only(): void
    {
        $this->assertSame('dark', LogoBackground::ink($this->png([80, 20, 40]))); // عنابي
        $this->assertSame('light', LogoBackground::ink($this->png([240, 230, 200])));
        $this->assertNull(LogoBackground::ink($this->png([80, 20, 40], true))); // شارة معبّأة تبقى كما هي
    }

    public function test_dark_logo_turns_white_on_a_dark_header_and_the_merchant_can_force_a_tone(): void
    {
        $css = StoreLook::logoToneCss(StoreLook::header(['bg' => '#4f1d2c']));
        $this->assertStringContainsString('html:not(.dark) [data-store-header] .logo-img.logo-ink-dark', $css);
        $this->assertStringContainsString('brightness(0) invert(1)', $css);
        $this->assertSame('', StoreLook::logoToneCss(StoreLook::header([])));
        $this->assertStringContainsString('.dark [data-store-header] .logo-img.logo-ink-light', StoreLook::logoToneCss(StoreLook::header(['bg_dark' => '#f5f5f4'])));
        $this->assertSame('[data-store-header] .logo-img{filter:none!important}', StoreLook::logoToneCss(StoreLook::header(['logo_tone' => 'original', 'bg' => '#4f1d2c'])));
        $this->assertStringContainsString('brightness(0) invert(1)', StoreLook::logoToneCss(StoreLook::header(['logo_tone' => 'light'])));
    }

    public function test_the_storefront_marks_the_logo_ink_and_applies_it_under_the_dark_header(): void
    {
        $this->seed(DatabaseSeeder::class);
        $est = User::where('email', 'admin@lfeen.test')->firstOrFail()->establishment;
        Storage::disk('local')->put('logos/ah.png', $this->png([80, 20, 40]));
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/ah.png']])]);
        $store = OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $est->branches()->value('id'), 'location_id' => $est->locations()->value('locations.id'),
            'name' => 'عناية', 'slug' => 'care-shop', 'is_active' => true, 'pickup' => true, 'design' => ['header' => ['bg' => '#4f1d2c']]]);

        $this->get('/s/care-shop')->assertOk()->assertSee('logo-ink-dark', false)
            ->assertSee('html:not(.dark) [data-store-header] .logo-img.logo-ink-dark', false);
    }

    /** شعار كريمي على شفاف (طلب حسن 21/12: «عناية واهتمام» بعد إزالة خلفيته العنابية): لا يُعكس داكنًا في الوضع الداكن، ويظهر أسود على الفاتح والورق */
    public function test_a_light_line_logo_turns_black_on_light_backgrounds_and_paper(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $est = $user->establishment;
        Storage::disk('local')->put('logos/cream.png', $this->png([250, 245, 235]));
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/cream.png']])]);
        $est->refresh();

        $this->assertTrue($est->logoLight());
        $this->assertFalse($est->logoMono()); // الأحادي يُعكس في الداكن فيختفي الكريمي
        $this->assertSame('logo-ink-light', $est->logoTone());
        $this->actingAs($user)->get('/')->assertOk()->assertSee('logo-ink-light', false);

        // الورق: كل بكسل ظاهر أسود بشفافيته، والشفاف يبقى شفافًا
        $paper = imagecreatefromstring(LogoBackground::forPaper(Storage::disk('local')->get('logos/cream.png')));
        $this->assertSame(0, imagecolorat($paper, 6, 10) & 0xFFFFFF);
        $this->assertSame(127, (imagecolorat($paper, 12, 10) >> 24) & 0x7F);
        $dark = $this->png([80, 20, 40]);
        $this->assertSame($dark, LogoBackground::forPaper($dark)); // الداكن يبقى كما هو

        // رأس متجر داكن لا يسوّد الشعار الفاتح
        $this->assertStringContainsString('logo-ink-light{filter:none!important}', StoreLook::logoToneCss(StoreLook::header(['bg' => '#4f1d2c'])));
    }
}
