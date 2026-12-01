<?php

namespace App\Support;

/** إزالة خلفية الشعار: كل بكسل بلون الخلفية (لون الزوايا) يصير شفافًا، ومنه الفراغات داخل الشعار. مثل clearBackground في resources/js/logo-editor.js */
class LogoBackground
{
    private const TOLERANCE = 60;

    private const MAX_SIDE = 1000;

    /** @return string|null PNG بخلفية شفافة، أو null إن كانت الخلفية شفافة أصلًا أو تعذرت قراءة الصورة */
    public static function clear(string $bytes): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $k = min(1, self::MAX_SIDE / max($w, $h));
        $img = imagecreatetruecolor(max(1, (int) round($w * $k)), max(1, (int) round($h * $k)));
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagecopyresampled($img, $src, 0, 0, 0, 0, imagesx($img), imagesy($img), $w, $h);
        $w = imagesx($img);
        $h = imagesy($img);

        $px = fn (int $x, int $y) => imagecolorat($img, $x, $y);
        // ألفا GD من 0 (معتم) إلى 127 (شفاف)
        $corners = array_filter([$px(0, 0), $px($w - 1, 0), $px(0, $h - 1), $px($w - 1, $h - 1)], fn ($c) => ($c >> 24 & 127) < 20);
        if (! $corners) {
            return null;
        }
        $bg = [0, 0, 0];
        foreach ($corners as $c) {
            $bg[0] += $c >> 16 & 255;
            $bg[1] += $c >> 8 & 255;
            $bg[2] += $c & 255;
        }
        $bg = array_map(fn ($v) => $v / count($corners), $bg);
        $diff = fn (int $c) => abs(($c >> 16 & 255) - $bg[0]) + abs(($c >> 8 & 255) - $bg[1]) + abs(($c & 255) - $bg[2]);

        // كل بكسل بلون الخلفية يصير شفافًا: المتصل بالحواف والفراغات داخل الشعار (مثل فتحة حرف P)
        $clear = imagecolorallocatealpha($img, 0, 0, 0, 127);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = $px($x, $y);
                if (($c >> 24 & 127) < 127 && $diff($c) < self::TOLERANCE) {
                    imagesetpixel($img, $x, $y, $clear);
                }
            }
        }
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    /**
     * شعار بلون واحد (أسود أو رمادي على خلفية شفافة أو بيضاء)؟ يُعكس أبيض في الوضع الداكن وعلى البطاقة السوداء،
     * والشعار الملوّن يبقى كما هو.
     */
    public static function isMonochrome(string $bytes): bool
    {
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return false;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $step = max(1, (int) floor(max($w, $h) / 120));
        $visible = $colored = 0;
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $c = imagecolorat($img, $x, $y);
                $a = imageistruecolor($img) ? ($c >> 24) & 0x7F : imagecolorsforindex($img, $c)['alpha'];
                if ($a > 100) {
                    continue;
                }
                [$r, $g, $b] = imageistruecolor($img) ? [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF] : array_values(array_slice(imagecolorsforindex($img, $c), 0, 3));
                $visible++;
                if (max($r, $g, $b) - min($r, $g, $b) > 40) {
                    $colored++;
                }
            }
        }

        return $visible > 0 && $colored / $visible < 0.03;
    }

    /**
     * الألوان الغالبة في الشعار (TAS-2864) لاقتراح لوني الهوية: تُجمع البكسلات الظاهرة في خانات (‎4 بت لكل قناة)
     * بلا الأبيض والشفاف، وتُقدَّم الألوان المشبعة على الرمادية، ويُحذف اللون القريب من لون سبقه. الأكثر انتشارًا أولًا.
     */
    public static function palette(string $bytes, int $max = 3): array
    {
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return [];
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $step = max(1, (int) floor(max($w, $h) / 120));
        $bins = [];
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $c = imagecolorat($img, $x, $y);
                $a = imageistruecolor($img) ? ($c >> 24) & 0x7F : imagecolorsforindex($img, $c)['alpha'];
                if ($a > 100) {
                    continue;
                }
                [$r, $g, $b] = imageistruecolor($img) ? [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF] : array_values(array_slice(imagecolorsforindex($img, $c), 0, 3));
                if (min($r, $g, $b) > 232) {
                    continue;
                }
                $k = ($r >> 4) << 8 | ($g >> 4) << 4 | ($b >> 4);
                $bins[$k] ??= [0, 0, 0, 0];
                $bins[$k][0]++;
                $bins[$k][1] += $r;
                $bins[$k][2] += $g;
                $bins[$k][3] += $b;
            }
        }
        $colors = array_map(fn ($v) => [$v[0], (int) round($v[1] / $v[0]), (int) round($v[2] / $v[0]), (int) round($v[3] / $v[0])], array_values($bins));
        // المشبع أولًا ثم الأكثر انتشارًا: الشعار الملوّن على خلفية رمادية يُقترح لونه لا خلفيته
        usort($colors, fn ($a, $b) => [(max($b[1], $b[2], $b[3]) - min($b[1], $b[2], $b[3])) > 40, $b[0]] <=> [(max($a[1], $a[2], $a[3]) - min($a[1], $a[2], $a[3])) > 40, $a[0]]);
        $total = array_sum(array_column($colors, 0)) ?: 1;
        $out = [];
        foreach ($colors as [$n, $r, $g, $b]) {
            if ($n / $total < 0.01) {
                continue;
            }
            foreach ($out as [$r2, $g2, $b2]) {
                if (abs($r - $r2) + abs($g - $g2) + abs($b - $b2) < 90) {
                    continue 2;
                }
            }
            $out[] = [$r, $g, $b];
            if (count($out) >= $max) {
                break;
            }
        }

        return array_map(fn ($c) => sprintf('#%02x%02x%02x', ...$c), $out);
    }

    /** نسخة معكوسة (الأسود أبيض) مع إبقاء الشفافية، للشعار أحادي اللون على خلفية داكنة */
    public static function invert(string $bytes): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return null;
        }
        imagepalettetotruecolor($img);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefilter($img, IMG_FILTER_NEGATE);
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    /**
     * نسخة بلونين فقط (أسود على شفاف) للطابعة الحرارية: البكسل الظاهر الأغمق من الحد يصير أسود، والفاتح والشفاف يُحذفان.
     * تُصغَّر إلى 600 بكسل على الأكثر لأن الملصق صغير.
     */
    public static function mono(string $bytes, int $threshold = 190): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $k = min(1, 600 / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $k)), max(1, (int) round($h * $k))];
        $img = imagecreatetruecolor($nw, $nh);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        $clear = imagecolorallocatealpha($img, 255, 255, 255, 127);
        imagefill($img, 0, 0, $clear);
        imagecopyresampled($img, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $black = imagecolorallocatealpha($img, 0, 0, 0, 0);
        for ($y = 0; $y < $nh; $y++) {
            for ($x = 0; $x < $nw; $x++) {
                $c = imagecolorat($img, $x, $y);
                $lum = 0.299 * (($c >> 16) & 0xFF) + 0.587 * (($c >> 8) & 0xFF) + 0.114 * ($c & 0xFF);
                imagesetpixel($img, $x, $y, (($c >> 24) & 0x7F) < 64 && $lum < $threshold ? $black : $clear);
            }
        }
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    /**
     * أيقونة التبويب (64×64 شفافة) لشريط تبويبات فاتح أو داكن: الشعار أحادي اللون يُعكس متى كان لونه قريبًا من لون الشريط
     * (الداكن على الداكن أو الفاتح على الفاتح)، والملوّن يوضع على شريحة بيضاء مستديرة في الوضع الداكن.
     */
    public static function tabIcon(string $bytes, bool $dark): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }
        imagepalettetotruecolor($src);
        $mono = self::isMonochrome($bytes);
        $chip = $dark && ! $mono;
        $size = 256; // يُرسم بأربعة أضعاف ثم يُصغَّر إلى 64 فتنعم الحواف
        $pad = $chip ? 32 : 8;
        $icon = imagecreatetruecolor($size, $size);
        imagealphablending($icon, false);
        imagesavealpha($icon, true);
        imagefill($icon, 0, 0, imagecolorallocatealpha($icon, 0, 0, 0, 127));
        imagealphablending($icon, true);
        if ($chip) {
            self::roundedRect($icon, $size, 56, imagecolorallocate($icon, 255, 255, 255));
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(($size - 2 * $pad) / $w, ($size - 2 * $pad) / $h);
        [$dw, $dh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        imagecopyresampled($icon, $src, (int) (($size - $dw) / 2), (int) (($size - $dh) / 2), 0, 0, $dw, $dh, $w, $h);
        if ($mono && self::isDarkInk($src) === $dark) {
            imagealphablending($icon, false);
            imagefilter($icon, IMG_FILTER_NEGATE);
        }
        $out = imagecreatetruecolor(64, 64);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $icon, 0, 0, 0, 0, 64, 64, $size, $size);
        ob_start();
        imagepng($out);

        return (string) ob_get_clean();
    }

    /** متوسط سطوع البكسلات الظاهرة أقل من النصف؟ (حبر داكن) */
    private static function isDarkInk(\GdImage $img): bool
    {
        [$w, $h] = [imagesx($img), imagesy($img)];
        $step = max(1, (int) floor(max($w, $h) / 120));
        $sum = $n = 0;
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $c = imagecolorat($img, $x, $y);
                if ((($c >> 24) & 0x7F) > 100) {
                    continue;
                }
                $sum += 0.299 * (($c >> 16) & 0xFF) + 0.587 * (($c >> 8) & 0xFF) + 0.114 * ($c & 0xFF);
                $n++;
            }
        }

        return $n === 0 || $sum / $n < 128;
    }

    private static function roundedRect(\GdImage $img, int $size, int $r, int $color): void
    {
        imagefilledrectangle($img, $r, 0, $size - 1 - $r, $size - 1, $color);
        imagefilledrectangle($img, 0, $r, $size - 1, $size - 1 - $r, $color);
        foreach ([[$r, $r], [$size - 1 - $r, $r], [$r, $size - 1 - $r], [$size - 1 - $r, $size - 1 - $r]] as [$cx, $cy]) {
            imagefilledellipse($img, $cx, $cy, 2 * $r, 2 * $r, $color);
        }
    }
}
