<?php

namespace App\Wallet;

use App\Models\Establishment;
use App\Support\LogoBackground;
use Illuminate\Support\Facades\Storage;

/** صور البطاقة من شعار المنشأة (أو أيقونة المنصة الداكنة إن لم يُرفع، لأن mark.png أبيض): أيقونة مربعة وشعار عريض، PNG بخلفية بيضاء */
class Images
{
    /** @return array<string, string> اسم الملف في البطاقة => محتوى PNG. بلا شعار مرفوع: أيقونة داكنة سادة، ولا شعار في رأس البطاقة (لا يظهر شعار المنصة) */
    public static function apple(Establishment $est, ?string $logo = null): array
    {
        if (! self::storeLogo($est, $logo)) {
            return ['icon.png' => self::plainIcon(29), 'icon@2x.png' => self::plainIcon(58), 'icon@3x.png' => self::plainIcon(87)];
        }

        return [
            'icon.png' => self::fit($est, 29, 29, true, $logo), 'icon@2x.png' => self::fit($est, 58, 58, true, $logo), 'icon@3x.png' => self::fit($est, 87, 87, true, $logo),
            'logo.png' => self::tile($est, 50, $logo), 'logo@2x.png' => self::tile($est, 100, $logo), 'logo@3x.png' => self::tile($est, 150, $logo),
        ];
    }

    /** شعار البطاقة الخاص (تصميم بطاقة العميل) أو شعار المنشأة المرفوع (نافذة بيانات المنشأة) إن وُجد */
    private static function storeLogo(Establishment $est, ?string $override = null): ?string
    {
        if ($override && Storage::disk('local')->exists($override)) {
            return $override;
        }
        $logo = $est->settings['invoice']['logo'] ?? null;

        return $logo && Storage::disk('local')->exists($logo) ? $logo : null;
    }

    private static function plainIcon(int $size): string
    {
        $img = imagecreatetruecolor($size, $size);
        imagefill($img, 0, 0, imagecolorallocate($img, 9, 9, 11));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    /**
     * الشعار للخلفيات الداكنة بلا لوحة، بخلفية شفافة ومقصوصًا إلى حدوده (GdImage): الخطّي الفاتح كما هو، والأحادي الداكن أبيض،
     * والملوّن كما هو مع light=false ليوضع على لوحة بيضاء. null بلا شعار مرفوع.
     *
     * @return array{0: \GdImage, 1: bool}|null [الصورة، فاتح يُقرأ على الداكن]
     */
    public static function onDark(Establishment $est, ?string $override = null): ?array
    {
        if (! ($path = self::storeLogo($est, $override))) {
            return null;
        }
        $src = Storage::disk('local')->get($path);
        $light = LogoBackground::ink($src) === 'light';
        if (! $light && (($path === $override ? CardDesign::logoIsMono($override) : $est->logoMono())) && ($white = LogoBackground::invert($src))) {
            [$src, $light] = [$white, true];
        }
        $img = @imagecreatefromstring($src);
        if (! $img) {
            return null;
        }
        imagepalettetotruecolor($img);
        imagealphablending($img, false);
        imagesavealpha($img, true);

        return [LogoBackground::trim($img), $light];
    }

    /**
     * شعار رأس البطاقة في نمط Poster (iOS 27، TAS-3805): primaryLogo بارتفاع 30 نقطة وعرض بين 30 و126 حسب نسبة الشعار،
     * يظهر أعلى يمين البطاقة فوق تظليل الرأس الداكن. الفاتح والأحادي أبيض بلا لوحة، والملوّن على لوحة بيضاء مستديرة.
     *
     * @return array<string, string> primaryLogo.png و@2x و@3x، ولا شيء بلا شعار مرفوع
     */
    public static function primaryLogo(Establishment $est, ?string $override = null): array
    {
        if (! ($logo = self::onDark($est, $override))) {
            return [];
        }
        [$src, $light] = $logo;
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        $pad = $light ? 0.0 : 0.16;
        $out = [];
        foreach (['primaryLogo.png' => 1, 'primaryLogo@2x.png' => 2, 'primaryLogo@3x.png' => 3] as $name => $s) {
            $h = 30 * $s;
            $inner = $h * (1 - 2 * $pad);
            $w = (int) round(max(30 * $s, min(126 * $s, $inner * $sw / $sh + 2 * $pad * $h)));
            $canvas = imagecreatetruecolor($w, $h);
            imagesavealpha($canvas, true);
            imagealphablending($canvas, false);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
            imagealphablending($canvas, true);
            if (! $light) {
                $white = imagecolorallocate($canvas, 255, 255, 255);
                $r = (int) round($h * 0.24);
                imagefilledrectangle($canvas, $r, 0, $w - $r - 1, $h - 1, $white);
                imagefilledrectangle($canvas, 0, $r, $w - 1, $h - $r - 1, $white);
                foreach ([[$r, $r], [$w - $r - 1, $r], [$r, $h - $r - 1], [$w - $r - 1, $h - $r - 1]] as [$cx, $cy]) {
                    imagefilledellipse($canvas, $cx, $cy, 2 * $r, 2 * $r, $white);
                }
            }
            $k = min(($w - 2 * $pad * $h) / $sw, $inner / $sh);
            [$dw, $dh] = [max(1, (int) round($sw * $k)), max(1, (int) round($sh * $k))];
            imagecopyresampled($canvas, $src, intdiv($w - $dw, 2), intdiv($h - $dh, 2), 0, 0, $dw, $dh, $sw, $sh);
            ob_start();
            imagepng($canvas);
            $out[$name] = (string) ob_get_clean();
        }

        return $out;
    }

    /** شعار مربع لصفحة Google Wallet (رابط عام) */
    public static function square(Establishment $est, int $size = 660, ?string $logo = null): string
    {
        return self::fit($est, $size, $size, true, $logo);
    }

    private static function source(Establishment $est, bool $square, ?string $override = null): string
    {
        if ($logo = self::storeLogo($est, $override)) {
            return Storage::disk('local')->get($logo);
        }

        return (string) file_get_contents(public_path($square ? 'brand/apple-touch-icon.png' : 'brand/logo.png'));
    }

    /**
     * شعار البطاقة الداكنة: الشعار أحادي اللون يظهر أبيض بلا خلفية ولا إطار (طلب حسن)،
     * والملوّن داخل مربع أبيض بزوايا مستديرة وخارجه شفاف (حتى لا يضيع على الخلفية السوداء).
     */
    private static function tile(Establishment $est, int $size, ?string $override = null): string
    {
        $custom = self::storeLogo($est, $override) === $override && $override;
        // الشعار الخطّي الفاتح (كريمي أو أبيض على شفاف) يظهر كما هو على البطاقة الداكنة: لا يُعكس ولا يوضع على مربع أبيض يخفيه
        $src = self::source($est, true, $override);
        if (LogoBackground::ink($src) === 'light') {
            return self::transparentFit($src, $size);
        }
        if (($custom ? CardDesign::logoIsMono($override) : $est->logoMono()) && ($white = LogoBackground::invert($src))) {
            return self::transparentFit($white, $size);
        }
        $ss = 4;
        $big = $size * $ss;
        $canvas = imagecreatetruecolor($big, $big);
        imagesavealpha($canvas, true);
        imagealphablending($canvas, false);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagealphablending($canvas, true);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        $r = (int) round($big * 0.22);
        imagefilledrectangle($canvas, $r, 0, $big - $r - 1, $big - 1, $white);
        imagefilledrectangle($canvas, 0, $r, $big - 1, $big - $r - 1, $white);
        foreach ([[$r, $r], [$big - $r - 1, $r], [$r, $big - $r - 1], [$big - $r - 1, $big - $r - 1]] as [$cx, $cy]) {
            imagefilledellipse($canvas, $cx, $cy, 2 * $r, 2 * $r, $white);
        }
        $logo = imagecreatefromstring(self::fit($est, $big, $big, true, $override));
        $pad = (int) round($big * 0.06);
        imagecopyresampled($canvas, $logo, $pad, $pad, 0, 0, $big - 2 * $pad, $big - 2 * $pad, $big, $big);
        $out = imagecreatetruecolor($size, $size);
        imagesavealpha($out, true);
        imagealphablending($out, false);
        imagecopyresampled($out, $canvas, 0, 0, 0, 0, $size, $size, $big, $big);
        ob_start();
        imagepng($out);

        return (string) ob_get_clean();
    }

    /** الشعار مربعًا بلا خلفية (رأس المنيو): الشفاف يبقى شفافًا، ولا لوحة بيضاء كما في البطاقة ومعاينة الرابط */
    public static function clear(Establishment $est, int $size, ?string $logo = null): string
    {
        return self::transparentFit(self::source($est, true, $logo), $size);
    }

    /** الشعار في وسط مربع شفاف بنسبة أبعاده */
    private static function transparentFit(string $bytes, int $size): string
    {
        $src = imagecreatefromstring($bytes);
        $canvas = imagecreatetruecolor($size, $size);
        imagesavealpha($canvas, true);
        imagealphablending($canvas, false);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        $scale = min($size * 0.96 / $sw, $size * 0.96 / $sh);
        [$dw, $dh] = [max(1, (int) round($sw * $scale)), max(1, (int) round($sh * $scale))];
        imagecopyresampled($canvas, $src, intdiv($size - $dw, 2), intdiv($size - $dh, 2), 0, 0, $dw, $dh, $sw, $sh);
        ob_start();
        imagepng($canvas);

        return (string) ob_get_clean();
    }

    /** يضع الشعار في الوسط بنسبة أبعاده داخل لوحة w×h */
    private static function fit(Establishment $est, int $w, int $h, bool $square, ?string $override = null): string
    {
        $src = @imagecreatefromstring(self::source($est, $square, $override)) ?: imagecreatefromstring((string) file_get_contents(public_path('brand/apple-touch-icon.png')));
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
