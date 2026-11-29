<?php

namespace App\Support;

/** إزالة خلفية الشعار: لون الخلفية المتصل بالحواف يصير شفافًا (ملء من الحواف)، والبياض داخل الشعار يبقى. مثل clearBackground في resources/js/logo-editor.js */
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

        $seen = array_fill(0, $w * $h, false);
        $stack = [];
        $push = function (int $x, int $y) use (&$seen, &$stack, $w, $px, $diff) {
            $p = $y * $w + $x;
            if (! $seen[$p]) {
                $c = $px($x, $y);
                if (($c >> 24 & 127) < 127 && $diff($c) < self::TOLERANCE) {
                    $seen[$p] = true;
                    $stack[] = $p;
                }
            }
        };
        for ($x = 0; $x < $w; $x++) {
            $push($x, 0);
            $push($x, $h - 1);
        }
        for ($y = 0; $y < $h; $y++) {
            $push(0, $y);
            $push($w - 1, $y);
        }
        while ($stack) {
            $p = array_pop($stack);
            $x = $p % $w;
            $y = intdiv($p, $w);
            if ($x > 0) {
                $push($x - 1, $y);
            }
            if ($x < $w - 1) {
                $push($x + 1, $y);
            }
            if ($y > 0) {
                $push($x, $y - 1);
            }
            if ($y < $h - 1) {
                $push($x, $y + 1);
            }
        }

        $clear = imagecolorallocatealpha($img, 0, 0, 0, 127);
        for ($p = 0, $n = $w * $h; $p < $n; $p++) {
            if ($seen[$p]) {
                imagesetpixel($img, $p % $w, intdiv($p, $w), $clear);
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
}
