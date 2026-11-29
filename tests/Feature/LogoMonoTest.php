<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\User;
use App\Support\LogoBackground;
use App\Wallet\Images;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** الشعار بلون واحد: أبيض على الداكن وعلى بطاقة المحفظة بلا مربع، وشاشة العميل: الشعار بجوار الاسم بلا لوح */
class LogoMonoTest extends TestCase
{
    use RefreshDatabase;

    private function png(array $rgb): string
    {
        $img = imagecreatetruecolor(40, 40);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagefilledrectangle($img, 10, 10, 30, 30, imagecolorallocatealpha($img, ...[...$rgb, 0]));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    public function test_black_logo_turns_white_on_dark_and_on_the_wallet_card(): void
    {
        $this->assertTrue(LogoBackground::isMonochrome($this->png([20, 20, 20])));
        $this->assertFalse(LogoBackground::isMonochrome($this->png([200, 30, 40])));

        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $est = $owner->establishment;
        Storage::disk('local')->put('logos/mono.png', $this->png([20, 20, 20]));
        $est->update(['settings' => array_merge($est->settings ?? [], ['invoice' => ['logo' => 'logos/mono.png']])]);

        // بطاقة Apple: الشعار أبيض على شفاف (بلا المربع الأبيض)
        $logo = imagecreatefromstring(Images::apple($est->fresh())['logo@2x.png']);
        $this->assertSame(127, (imagecolorat($logo, 2, 2) >> 24) & 0x7F, 'الحافة شفافة لا مربع أبيض');
        $this->assertGreaterThan(200, (imagecolorat($logo, 50, 50) >> 16) & 0xFF, 'الشعار أبيض');

        $register = CashRegister::whereHas('openSession')->first();
        $html = $this->actingAs($owner)->get(route('pos.display', ['register' => $register->id]))->assertOk()->getContent();
        $this->assertStringContainsString('logo-img logo-mono', $html);
        $this->assertStringNotContainsString('rounded-3xl bg-white object-contain', $html, 'بلا لوح أبيض حول الشعار');
        $this->assertStringNotContainsString('h-1 w-16 rounded-full', $html, 'بلا خط تحت الاسم');
    }
}
