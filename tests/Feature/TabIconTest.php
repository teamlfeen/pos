<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LogoBackground;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** أيقونة التبويب تتبدل حسب وضع المتصفح: داكنة على الشريط الفاتح وفاتحة على الداكن */
class TabIconTest extends TestCase
{
    use RefreshDatabase;

    /** شعار 100×100: مربع ملء بلون على خلفية شفافة */
    private function logo(int $r, int $g, int $b): string
    {
        $img = imagecreatetruecolor(100, 100);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagefilledrectangle($img, 20, 20, 79, 79, imagecolorallocate($img, $r, $g, $b));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    /** [r, g, b, alpha] لبكسل من الأيقونة */
    private function pixel(string $png, int $x, int $y): array
    {
        $img = imagecreatefromstring($png);
        $c = imagecolorat($img, $x, $y);

        return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF, ($c >> 24) & 0x7F];
    }

    public function test_monochrome_logo_is_inverted_against_the_tab_bar(): void
    {
        $black = $this->logo(20, 20, 20);
        $this->assertSame([20, 20, 20, 0], $this->pixel(LogoBackground::tabIcon($black, false), 32, 32)); // داكن على الفاتح كما هو
        [$r, , , $a] = $this->pixel(LogoBackground::tabIcon($black, true), 32, 32);
        $this->assertGreaterThan(200, $r); // أبيض على الداكن
        $this->assertSame(0, $a);
        $this->assertSame(127, $this->pixel(LogoBackground::tabIcon($black, true), 0, 0)[3]); // الخلفية تبقى شفافة

        $white = $this->logo(240, 240, 240);
        $this->assertLessThan(50, $this->pixel(LogoBackground::tabIcon($white, false), 32, 32)[0]); // الأبيض يصير داكنًا على الفاتح
        $this->assertSame(240, $this->pixel(LogoBackground::tabIcon($white, true), 32, 32)[0]);
    }

    public function test_filled_colored_logo_fills_the_icon_without_a_white_square(): void
    {
        $red = $this->logo(220, 30, 30); // مربع 60×60 داخل 100×100: الحواف الشفافة تُقص
        foreach ([false, true] as $dark) {
            $icon = LogoBackground::tabIcon($red, $dark);
            $this->assertSame([220, 30, 30, 0], $this->pixel($icon, 32, 32));
            $this->assertSame([220, 30, 30, 0], $this->pixel($icon, 32, 3)); // يملأ المربع حتى الحافة
            $this->assertSame([220, 30, 30, 0], $this->pixel($icon, 3, 3)); // بلا شريحة بيضاء مستديرة
        }
    }

    public function test_thin_dark_colored_logo_gets_a_white_chip_on_dark(): void
    {
        // إطار رفيع أزرق داكن على شفاف: يختفي على الشريط الداكن لولا الشريحة
        $img = imagecreatetruecolor(100, 100);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagesetthickness($img, 6);
        imagerectangle($img, 10, 10, 89, 89, imagecolorallocate($img, 20, 30, 120));
        ob_start();
        imagepng($img);
        $thin = (string) ob_get_clean();

        $this->assertSame(127, $this->pixel(LogoBackground::tabIcon($thin, false), 32, 32)[3]); // الفاتح بلا شريحة
        $dark = LogoBackground::tabIcon($thin, true);
        $this->assertSame([255, 255, 255, 0], $this->pixel($dark, 32, 32)); // الشريحة البيضاء
        $this->assertSame(127, $this->pixel($dark, 0, 0)[3]); // الزاوية مستديرة
    }

    public function test_white_background_is_removed_and_the_logo_trimmed(): void
    {
        // شعار JPG: دائرة خضراء على خلفية بيضاء معتمة
        $img = imagecreatetruecolor(200, 200);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imagefilledellipse($img, 100, 100, 120, 120, imagecolorallocate($img, 20, 110, 60));
        ob_start();
        imagejpeg($img, null, 95);
        $jpg = (string) ob_get_clean();

        foreach ([false, true] as $dark) {
            $icon = LogoBackground::tabIcon($jpg, $dark);
            $this->assertSame(127, $this->pixel($icon, 1, 1)[3]); // الزاوية شفافة: لا مربع أبيض
            $this->assertLessThan(10, $this->pixel($icon, 32, 2)[3]); // الدائرة تلمس الحافة بعد القص
            $this->assertLessThan(60, $this->pixel($icon, 32, 32)[0]);
        }
    }

    public function test_page_links_an_icon_per_color_scheme(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $est = $owner->establishment;
        // بلا شعار: الحرف الأول بـ SVG يتبدل لونه بنفسه
        $this->actingAs($owner)->get(route('invoices.index'))->assertSee(rawurlencode('@media (prefers-color-scheme:dark)'), false);

        Storage::fake('local');
        Storage::disk('local')->put('logos/x.png', $this->logo(20, 20, 20));
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/x.png']])]);
        $est = $est->fresh();
        $this->actingAs($owner->fresh())->get(route('invoices.index'))
            ->assertSee('href="'.e($est->tabIconUrl('light')).'" media="(prefers-color-scheme: light)"', false)
            ->assertSee('href="'.e($est->tabIconUrl('dark')).'" media="(prefers-color-scheme: dark)"', false);

        $res = $this->get($est->tabIconUrl('dark'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('immutable', $res->headers->get('Cache-Control'));
        $this->assertGreaterThan(200, $this->pixel($res->getContent(), 32, 32)[0]);
        $this->assertSame([20, 20, 20, 0], $this->pixel($this->get($est->tabIconUrl('light'))->getContent(), 32, 32));
        $this->assertSame(Storage::disk('local')->get('logos/x.png'), $this->get($est->logoUrl())->getContent()); // بلا theme: الأصل
    }
}
