<?php

namespace App\Wallet;

/**
 * أختام بطاقة الأختام مرسومة على صورة البطاقة (TAS-3805): ختم لكل زيارة أو قطعة، بلا خانة هدية إضافية (طلب حسن BUG-5124:
 * المكافأة تظهر في حقل «قسائم مجانية»). تُملأ من اليمين (اتجاه القراءة العربية)، والممتلئ دائرة بلون النص فيها شكل الختم
 * بلون الخلفية، والفارغ إطار باهت. ورسم النشاط (كالكوب) كبير بلا دائرة وعليه الشعار، والمكتسب بلونه كاملًا وغير المكتسب باهت.
 * لا نصوص في الرسم (GD لا يشكّل الحروف العربية)، فالعنوان والعدد في حقول البطاقة.
 * يُرسم على لوحة كبيرة ثم تُصغَّر، فتخرج الحواف ناعمة.
 */
class Stamps
{
    /** أشكال الختم في تصميم البطاقة */
    public const SHAPES = ['auto' => 'بحسب النشاط', 'check' => 'علامة صح', 'cup' => 'كوب', 'star' => 'نجمة', 'heart' => 'قلب', 'logo' => 'شعار المتجر', 'image' => 'صورة من اختيارك'];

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
        $slots = $of;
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
        // الشعار على الختم الباهت: لون الخلفية ممزوجًا بالنص قليلًا، فيبقى ظاهرًا خافتًا على الرسم الباهت
        $faintInk = imagecolorallocate($img, ...array_map(fn ($a, $b) => (int) round($a + ($b - $a) * 0.18), [$br, $bgc, $bb], [$fr, $fgc, $fb]));
        imagealphablending($img, true);
        $artKey = str_starts_with($shape, 'art:') ? substr($shape, 4) : null;
        // ختم التاجر (TAS-3946): صورة المكتمل، وصورة غير المكتمل أو المكتمل باهتًا
        $own = str_starts_with($shape, 'img:') ? self::ownImages(substr($shape, 4)) : null;
        $art = $artKey ? StampArt::png($artKey) : null;
        // الأختام موزعة على المساحة كلها لا مجتمعة في وسطها (مرجع حسن IMG_6734): خانة كل عمود عرض المساحة على عدد الأعمدة
        [$cw, $ch] = [$w / $perRow, $h / $rows];
        for ($i = 0; $i < $slots; $i++) {
            $row = intdiv($i, $perRow);
            $inRow = $row === $rows - 1 ? $slots - $row * $perRow : $perRow;
            $left = $x + ($w - $inRow * $cw) / 2;
            // من اليمين إلى اليسار
            $col = $inRow - 1 - ($i - $row * $perRow);
            $cx = (int) round($left + ($col + 0.5) * $cw);
            $cy = (int) round($y + ($row + 0.5) * $ch);
            $filled = $i < $have;
            if ($own) {
                // صورة التاجر بنسبة أبعادها في الخانة كلها، فالكوب الطويل يأخذ ارتفاع الصف
                self::paste($img, $filled ? $own[0] : $own[1], $cx, $cy, (int) round($cw * 0.86), (int) round($ch * 0.82));

                continue;
            }
            if ($artKey === 'cup') {
                // المقهى: كوب ورقي واقعي عليه الشعار (TAS-3949)، بأكبر ارتفاع تسمح به الخانة
                $ph = (int) round(min($ch * 0.86, $cw * 0.9 / RealCup::ASPECT));
                self::paste($img, RealCup::image($ph, $logo, $filled), $cx, $cy, (int) round($cw * 0.9), $ph);

                continue;
            }
            if ($art) {
                // رسم النشاط بلا دائرة يملأ الخانة، وعليه الشعار: المكتسب بلون النص كاملًا، وغير المكتسب باهت (مرجع حسن IMG_6727)
                self::art($img, $art, $artKey, $cx, $cy, (int) round($cell * 0.94), $filled ? $solid : $faint, $logo, $filled ? $ink : $faintInk, $filled);

                continue;
            }
            if ($filled) {
                imagefilledellipse($img, $cx, $cy, $d, $d, $solid);
                self::shape($img, $shape, $cx, $cy, $d, $ink, $logo, false);
            } else {
                imagesetthickness($img, max(2, (int) round($d * 0.05)));
                imageellipse($img, $cx, $cy, $d, $d, $faint);
                imagesetthickness($img, 1);
                self::shape($img, $shape, $cx, $cy, $d, $faint, $logo, true);
            }
        }
    }

    /** @return array{0: \GdImage, 1: \GdImage}|null صورتا الختم من «المكتمل|غير المكتمل»، وبلا الثانية تُصنع من الأولى باهتة */
    private static function ownImages(string $paths): ?array
    {
        [$on, $off] = array_pad(explode('|', $paths, 2), 2, '');
        $load = function (string $p): ?\GdImage {
            $img = $p !== '' && \Illuminate\Support\Facades\Storage::disk('local')->exists($p) ? @imagecreatefromstring(\Illuminate\Support\Facades\Storage::disk('local')->get($p)) : false;
            if (! $img) {
                return null;
            }
            imagepalettetotruecolor($img);
            imagesavealpha($img, true);

            return self::trimmed($img);
        };
        if (! ($a = $load($on))) {
            return null;
        }
        if (! ($b = $load($off))) {
            $b = imagecreatetruecolor(imagesx($a), imagesy($a));
            imagesavealpha($b, true);
            imagealphablending($b, false);
            imagecopy($b, $a, 0, 0, 0, 0, imagesx($a), imagesy($a));
            // الشفافية 0–127: الباهت نحو 30% من الظهور
            for ($x = 0; $x < imagesx($b); $x++) {
                for ($y = 0; $y < imagesy($b); $y++) {
                    $c = imagecolorat($b, $x, $y);
                    $alpha = 127 - (int) round((127 - (($c >> 24) & 0x7F)) * 0.3);
                    imagesetpixel($b, $x, $y, ($alpha << 24) | ($c & 0xFFFFFF));
                }
            }
        }

        return [$a, $b];
    }

    /** يقص الهامش الشفاف حول الصورة، فيملأ الرسم نفسه الخانة لا فراغه */
    private static function trimmed(\GdImage $img): \GdImage
    {
        [$w, $h] = [imagesx($img), imagesy($img)];
        [$x0, $y0, $x1, $y1] = [$w, $h, -1, -1];
        // خطوة تقارب 1/200 من الصورة تكفي لحدود الرسم، ولا تفحص كل بكسل في صورة كبيرة
        $step = max(1, intdiv(max($w, $h), 200));
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                if (((imagecolorat($img, $x, $y) >> 24) & 0x7F) < 120) {
                    [$x0, $y0, $x1, $y1] = [min($x0, $x), min($y0, $y), max($x1, $x), max($y1, $y)];
                }
            }
        }
        [$x0, $y0, $x1, $y1] = [max(0, $x0 - $step), max(0, $y0 - $step), min($w - 1, $x1 + $step), min($h - 1, $y1 + $step)];
        if ($x1 < $x0 || ($x0 === 0 && $y0 === 0 && $x1 === $w - 1 && $y1 === $h - 1)) {
            return $img;
        }

        if (! ($out = imagecrop($img, ['x' => $x0, 'y' => $y0, 'width' => $x1 - $x0 + 1, 'height' => $y1 - $y0 + 1]))) {
            return $img;
        }
        imagesavealpha($out, true);

        return $out;
    }

    /** يضع الصورة في وسط خانة $bw×$bh بنسبة أبعادها */
    private static function paste(\GdImage $img, \GdImage $src, int $cx, int $cy, int $bw, int $bh): void
    {
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        $k = min($bw / $sw, $bh / $sh);
        [$dw, $dh] = [max(1, (int) round($sw * $k)), max(1, (int) round($sh * $k))];
        imagealphablending($img, true);
        imagecopyresampled($img, $src, $cx - intdiv($dw, 2), $cy - intdiv($dh, 2), 0, 0, $dw, $dh, $sw, $sh);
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
    private static function art(\GdImage $img, \GdImage $src, string $key, int $cx, int $cy, int $d, int $color, ?\GdImage $logo, int $ink, bool $on = true): void
    {
        $box = $d;
        [$ox, $oy] = [$cx - intdiv($box, 2), $cy - intdiv($box, 2)];
        imagecopy($img, self::tinted($src, $box, $box, imagecolorsforindex($img, $color)), $ox, $oy, 0, 0, $box, $box);
        if ($logo && ($z = StampArt::logoBox($key))) {
            [$zw, $zh] = [max(1, (int) round($z[2] * $box / 100)), max(1, (int) round($z[3] * $box / 100))];
            $ink = imagecolorsforindex($img, $ink);
            // الشعار بخلفية مصمتة يصير كتلة إن لُوّن، فيُطبع بألوانه كملصق على الرسم (باهتًا على غير المكتسب)
            $mark = self::opaque($logo) ? self::fitted($logo, $zw, $zh, $on ? 0 : 88) : self::tinted($logo, $zw, $zh, $ink);
            imagecopy($img, $mark, $ox + (int) round($z[0] * $box / 100), $oy + (int) round($z[1] * $box / 100), 0, 0, $zw, $zh);
        }
    }

    /** شعار بلا شفافية تُذكر (خلفيته مصمتة) */
    private static function opaque(\GdImage $src): bool
    {
        [$w, $h] = [imagesx($src), imagesy($src)];
        [$solid, $n] = [0, 0];
        for ($y = 0; $y < $h; $y += max(1, intdiv($h, 24))) {
            for ($x = 0; $x < $w; $x += max(1, intdiv($w, 24))) {
                $n++;
                $solid += (imagecolorat($src, $x, $y) >> 24 & 0x7F) < 20 ? 1 : 0;
            }
        }

        return $n && $solid / $n > 0.85;
    }

    /** الصورة بألوانها مصغّرة داخل w×h بنسبتها في الوسط، وalpha شفافية إضافية (0 = كما هي) */
    private static function fitted(\GdImage $src, int $w, int $h, int $alpha): \GdImage
    {
        $tmp = imagecreatetruecolor($w, $h);
        imagesavealpha($tmp, true);
        imagealphablending($tmp, false);
        imagefill($tmp, 0, 0, imagecolorallocatealpha($tmp, 0, 0, 0, 127));
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        $k = min($w / $sw, $h / $sh);
        [$dw, $dh] = [max(1, (int) round($sw * $k)), max(1, (int) round($sh * $k))];
        imagecopyresampled($tmp, $src, intdiv($w - $dw, 2), intdiv($h - $dh, 2), 0, 0, $dw, $dh, $sw, $sh);
        // الخلفية البيضاء تُحذف (فلا يظهر مربع على الختم الباهت)، والباقي بشفافية alpha
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($tmp, $x, $y);
                $white = ($c >> 16 & 0xFF) > 232 && ($c >> 8 & 0xFF) > 232 && ($c & 0xFF) > 232;
                imagesetpixel($tmp, $x, $y, ($c & 0xFFFFFF) | ($white ? 127 : min(127, ($c >> 24 & 0x7F) + $alpha)) << 24);
            }
        }

        return $tmp;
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
}
