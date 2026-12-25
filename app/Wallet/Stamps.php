<?php

namespace App\Wallet;

/**
 * أختام بطاقة الأختام مرسومة على صورة البطاقة (TAS-3805): ختم لكل زيارة أو قطعة، ثم خانة الهدية.
 * تُملأ من اليمين (اتجاه القراءة العربية)، والممتلئ دائرة بلون النص فيها شكل الختم بلون الخلفية، والفارغ إطار باهت.
 * لا نصوص في الرسم (GD لا يشكّل الحروف العربية)، فالعنوان والعدد في حقول البطاقة.
 * يُرسم على لوحة كبيرة ثم تُصغَّر، فتخرج الحواف ناعمة.
 */
class Stamps
{
    /** أشكال الختم في تصميم البطاقة */
    public const SHAPES = ['auto' => 'بحسب النشاط', 'check' => 'علامة صح', 'cup' => 'كوب', 'star' => 'نجمة', 'heart' => 'قلب', 'logo' => 'شعار المتجر'];

    /** الشكل المرسوم من التصميم: «بحسب النشاط» محلول في CardDesign::for إلى art:<رسم النشاط> (TAS-3944) */
    public static function shapeOf(?array $design): string
    {
        return $design['stamp_shape'] ?? $design['stamp'] ?? 'check';
    }

    /** الأشكال التي تحتاج شعار المتجر: «شعار المتجر»، ورسوم النشاط (يُطبع الشعار على الختم المكتسب) */
    public static function usesLogo(string $shape): bool
    {
        return $shape === 'logo' || str_starts_with($shape, 'art:');
    }

    /**
     * @param  array{have: int, of: int}  $s
     * @param  \GdImage|null  $logo  شعار المتجر بخلفية شفافة لشكل «شعار المتجر»
     */
    public static function draw(\GdImage $img, int $x, int $y, int $w, int $h, array $s, string $fg, string $bg, string $shape = 'check', ?\GdImage $logo = null): void
    {
        $of = max(1, min(30, (int) $s['of']));
        $have = max(0, min($of, (int) $s['have']));
        $slots = $of + 1;
        // عدد الصفوف الذي يعطي أكبر ختم في المساحة: صف واحد في الشريط العريض، وصفان أو أكثر في وجه Poster
        [$rows, $perRow, $cell] = [1, $slots, 0.0];
        for ($r = 1; $r <= min(4, $slots); $r++) {
            $per = (int) ceil($slots / $r);
            if (($size = min($w / $per, $h / $r)) > $cell) {
                [$rows, $perRow, $cell] = [$r, $per, $size];
            }
        }
        $d = (int) round($cell * 0.8);
        $rgb = fn (string $hex) => array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [1, 3, 5]);
        [$fr, $fgc, $fb] = $rgb($fg);
        [$br, $bgc, $bb] = $rgb($bg);
        $solid = imagecolorallocate($img, $fr, $fgc, $fb);
        $faint = imagecolorallocatealpha($img, $fr, $fgc, $fb, 88);
        $ink = imagecolorallocate($img, $br, $bgc, $bb);
        imagealphablending($img, true);
        $artKey = str_starts_with($shape, 'art:') ? substr($shape, 4) : null;
        $art = $artKey ? StampArt::png($artKey) : null;
        $top = $y + (int) round(($h - $rows * $cell) / 2);
        for ($i = 0; $i < $slots; $i++) {
            $row = intdiv($i, $perRow);
            $inRow = $row === $rows - 1 ? $slots - $row * $perRow : $perRow;
            $left = $x + (int) round(($w - $inRow * $cell) / 2);
            // من اليمين إلى اليسار
            $col = $inRow - 1 - ($i - $row * $perRow);
            $cx = (int) round($left + ($col + 0.5) * $cell);
            $cy = (int) round($top + ($row + 0.5) * $cell);
            $gift = $i === $of;
            $filled = ! $gift && $i < $have;
            if ($art && ! $gift) {
                // رسم النشاط: المكتسب أبيض واضح بإطار وعليه الشعار، وغير المكتسب باهت بلا شعار
                imagesetthickness($img, max(2, (int) round($d * 0.04)));
                imageellipse($img, $cx, $cy, $d, $d, $filled ? $solid : $faint);
                imagesetthickness($img, 1);
                self::art($img, $art, $artKey, $cx, $cy, $d, $filled ? $solid : $faint, $filled ? $logo : null, $ink);

                continue;
            }
            if ($filled || ($gift && $have >= $of)) {
                imagefilledellipse($img, $cx, $cy, $d, $d, $solid);
                $gift ? self::gift($img, $cx, $cy, $d, $ink) : self::shape($img, $shape, $cx, $cy, $d, $ink, $logo, false);
            } else {
                imagesetthickness($img, max(2, (int) round($d * 0.05)));
                imageellipse($img, $cx, $cy, $d, $d, $gift ? $solid : $faint);
                imagesetthickness($img, 1);
                $gift ? self::gift($img, $cx, $cy, $d, $solid) : self::shape($img, $shape, $cx, $cy, $d, $faint, $logo, true);
            }
        }
    }

    private static function shape(\GdImage $img, string $shape, int $cx, int $cy, int $d, int $color, ?\GdImage $logo, bool $empty): void
    {
        $u = $d / 100;
        $pt = fn (array $xy) => array_merge(...array_map(fn ($p) => [(int) round($cx + $p[0] * $u), (int) round($cy + $p[1] * $u)], $xy));
        switch ($shape === 'logo' && ! $logo ? 'check' : $shape) {
            case 'logo':
                $box = (int) round($d * 0.62);
                $tmp = imagecreatetruecolor($box, $box);
                imagesavealpha($tmp, true);
                imagealphablending($tmp, false);
                imagefill($tmp, 0, 0, imagecolorallocatealpha($tmp, 0, 0, 0, 127));
                [$sw, $sh] = [imagesx($logo), imagesy($logo)];
                $k = min($box / $sw, $box / $sh);
                [$dw, $dh] = [max(1, (int) round($sw * $k)), max(1, (int) round($sh * $k))];
                imagecopyresampled($tmp, $logo, intdiv($box - $dw, 2), intdiv($box - $dh, 2), 0, 0, $dw, $dh, $sw, $sh);
                // ظل الشعار بلون الختم: يظهر على الدائرة الممتلئة وفي الفارغة مهما كانت ألوان الشعار
                $rgba = imagecolorsforindex($img, $color);
                imagefilter($tmp, IMG_FILTER_BRIGHTNESS, -255);
                imagefilter($tmp, IMG_FILTER_COLORIZE, $rgba['red'], $rgba['green'], $rgba['blue'], $empty ? 70 : 0);
                imagealphablending($img, true);
                imagecopy($img, $tmp, $cx - intdiv($box, 2), $cy - intdiv($box, 2), 0, 0, $box, $box);
                break;
            case 'star':
                $p = [];
                for ($k = 0; $k < 10; $k++) {
                    $r = $k % 2 ? 15 : 34;
                    $a = deg2rad(-90 + $k * 36);
                    $p[] = [cos($a) * $r, sin($a) * $r + 2];
                }
                imagefilledpolygon($img, $pt($p), $color);
                break;
            case 'heart':
                imagefilledellipse($img, (int) round($cx - 14 * $u), (int) round($cy - 8 * $u), (int) round(32 * $u), (int) round(32 * $u), $color);
                imagefilledellipse($img, (int) round($cx + 14 * $u), (int) round($cy - 8 * $u), (int) round(32 * $u), (int) round(32 * $u), $color);
                imagefilledpolygon($img, $pt([[-29.5, -3], [29.5, -3], [0, 30]]), $color);
                break;
            case 'cup':
                // كوب بمقبض وصحن وبخار
                imagefilledpolygon($img, $pt([[-24, -10], [18, -10], [14, 22], [-20, 22]]), $color);
                imagesetthickness($img, max(2, (int) round(6 * $u)));
                imagearc($img, (int) round($cx + 20 * $u), (int) round($cy + 4 * $u), (int) round(20 * $u), (int) round(20 * $u), 270, 90, $color);
                imageline($img, (int) round($cx - 30 * $u), (int) round($cy + 29 * $u), (int) round($cx + 24 * $u), (int) round($cy + 29 * $u), $color);
                foreach ([-12, 2] as $sx) {
                    imagearc($img, (int) round($cx + $sx * $u), (int) round($cy - 22 * $u), (int) round(8 * $u), (int) round(14 * $u), 90, 270, $color);
                }
                imagesetthickness($img, 1);
                break;
            default:
                imagesetthickness($img, max(3, (int) round(9 * $u)));
                imageline($img, (int) round($cx - 20 * $u), (int) round($cy + 1 * $u), (int) round($cx - 6 * $u), (int) round($cy + 16 * $u), $color);
                imageline($img, (int) round($cx - 6 * $u), (int) round($cy + 16 * $u), (int) round($cx + 22 * $u), (int) round($cy - 16 * $u), $color);
                imagesetthickness($img, 1);
        }
    }

    /** رسم النشاط في وسط الختم، وشعار المتجر بلون الخلفية في مكانه على الرسم (جسم الكوب، وباب السيارة…) */
    private static function art(\GdImage $img, \GdImage $src, string $key, int $cx, int $cy, int $d, int $color, ?\GdImage $logo, int $ink): void
    {
        $box = (int) round($d * 0.7);
        [$ox, $oy] = [$cx - intdiv($box, 2), $cy - intdiv($box, 2)];
        imagecopy($img, self::tinted($src, $box, $box, imagecolorsforindex($img, $color)), $ox, $oy, 0, 0, $box, $box);
        if ($logo && ($z = StampArt::logoBox($key))) {
            [$zw, $zh] = [max(1, (int) round($z[2] * $box / 100)), max(1, (int) round($z[3] * $box / 100))];
            imagecopy($img, self::tinted($logo, $zw, $zh, imagecolorsforindex($img, $ink)), $ox + (int) round($z[0] * $box / 100), $oy + (int) round($z[1] * $box / 100), 0, 0, $zw, $zh);
        }
    }

    /** الصورة مصغّرة داخل w×h بنسبتها في الوسط، بلون واحد مع شفافيتها */
    private static function tinted(\GdImage $src, int $w, int $h, array $rgba): \GdImage
    {
        $tmp = imagecreatetruecolor($w, $h);
        imagesavealpha($tmp, true);
        imagealphablending($tmp, false);
        imagefill($tmp, 0, 0, imagecolorallocatealpha($tmp, 0, 0, 0, 127));
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        $k = min($w / $sw, $h / $sh);
        [$dw, $dh] = [max(1, (int) round($sw * $k)), max(1, (int) round($sh * $k))];
        imagecopyresampled($tmp, $src, intdiv($w - $dw, 2), intdiv($h - $dh, 2), 0, 0, $dw, $dh, $sw, $sh);
        imagefilter($tmp, IMG_FILTER_BRIGHTNESS, -255);
        imagefilter($tmp, IMG_FILTER_COLORIZE, $rgba['red'], $rgba['green'], $rgba['blue'], $rgba['alpha']);

        return $tmp;
    }

    /** خانة الهدية: صندوق بشريط وفيونكة */
    private static function gift(\GdImage $img, int $cx, int $cy, int $d, int $color): void
    {
        $u = $d / 100;
        $r = fn ($v) => (int) round($v * $u);
        imagesetthickness($img, max(2, $r(5)));
        imagerectangle($img, $cx - $r(22), $cy - $r(4), $cx + $r(22), $cy + $r(24), $color);
        imagerectangle($img, $cx - $r(26), $cy - $r(14), $cx + $r(26), $cy - $r(4), $color);
        imageline($img, $cx, $cy - $r(14), $cx, $cy + $r(24), $color);
        imageellipse($img, $cx - $r(9), $cy - $r(20), $r(18), $r(12), $color);
        imageellipse($img, $cx + $r(9), $cy - $r(20), $r(18), $r(12), $color);
        imagesetthickness($img, 1);
    }
}
