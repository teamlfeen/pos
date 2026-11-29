<?php

namespace App\Wallet;

use App\Models\Establishment;
use Illuminate\Support\Facades\Storage;

/** صور البطاقة من شعار المنشأة (أو شعار المنصة إن لم يُرفع): أيقونة مربعة وشعار عريض، PNG بخلفية بيضاء */
class Images
{
    /** @return array<string, string> اسم الملف في البطاقة => محتوى PNG */
    public static function apple(Establishment $est): array
    {
        return [
            'icon.png' => self::fit($est, 29, 29, true), 'icon@2x.png' => self::fit($est, 58, 58, true), 'icon@3x.png' => self::fit($est, 87, 87, true),
            'logo.png' => self::fit($est, 160, 50, false), 'logo@2x.png' => self::fit($est, 320, 100, false),
        ];
    }

    /** شعار مربع لصفحة Google Wallet (رابط عام) */
    public static function square(Establishment $est, int $size = 660): string
    {
        return self::fit($est, $size, $size, true);
    }

    private static function source(Establishment $est, bool $square): string
    {
        $logo = $est->settings['invoice']['logo'] ?? null;
        if ($logo && Storage::disk('local')->exists($logo)) {
            return Storage::disk('local')->get($logo);
        }

        return (string) file_get_contents(public_path($square ? 'brand/mark.png' : 'brand/logo.png'));
    }

    /** يضع الشعار في الوسط بنسبة أبعاده داخل لوحة w×h */
    private static function fit(Establishment $est, int $w, int $h, bool $square): string
    {
        $src = @imagecreatefromstring(self::source($est, $square)) ?: imagecreatefromstring((string) file_get_contents(public_path('brand/mark.png')));
        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        $pad = $square ? 0.12 : 0.04;
        $scale = min($w * (1 - 2 * $pad) / $sw, $h * (1 - 2 * $pad) / $sh);
        [$dw, $dh] = [max(1, (int) round($sw * $scale)), max(1, (int) round($sh * $scale))];
        imagecopyresampled($canvas, $src, intdiv($w - $dw, 2), intdiv($h - $dh, 2), 0, 0, $dw, $dh, $sw, $sh);
        ob_start();
        imagepng($canvas);

        return (string) ob_get_clean();
    }
}
