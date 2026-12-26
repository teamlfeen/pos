<?php

namespace App\Wallet;

/**
 * كوب ورقي واقعي لختم المقهى (TAS-3949، طلب حسن: «جيب كوب حقيقي وضع عليه الشعار»): جسم مخروطي بتظليل أسطواني
 * (إضاءة من اليسار، ولمعة، وحواف أغمق)، وغطاء بحافة، وشعار المتجر ملتف على الجسم بانحناء الأسطوانة ومظلل معه.
 * المكتسب بألوانه، وغير المكتسب رمادي باهت. يُرسم بثلاثة أضعاف المقاس ثم يُصغَّر فتنعم الحواف، ويُحفظ لكل مقاس وشعار.
 */
class RealCup
{
    /** عرض الكوب إلى ارتفاعه */
    public const ASPECT = 0.74;

    /** @var array<string, \GdImage> */
    private static array $cache = [];

    /** صورة الكوب بارتفاع $h على خلفية شفافة */
    public static function image(int $h, ?\GdImage $logo, bool $on = true): \GdImage
    {
        $h = max(24, min(900, $h));
        $key = $h.'|'.($logo ? spl_object_id($logo) : 0).'|'.(int) $on;

        return self::$cache[$key] ??= self::render($h, $logo, $on);
    }

    /** @return array{0: string, 1: string} صورتا المكتسب وغير المكتسب (data URI) لمعاينة صفحة التصميم */
    public static function preview(?\GdImage $logo, int $h = 240): array
    {
        return array_map(function (bool $on) use ($logo, $h) {
            ob_start();
            imagepng(self::image($h, $logo, $on));

            return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
        }, [true, false]);
    }

    private static function render(int $h, ?\GdImage $logo, bool $on): \GdImage
    {
        $k = 3;
        [$H, $W] = [$h * $k, (int) round($h * self::ASPECT) * $k];
        $img = self::canvas($W, $H);
        $cx = $W / 2;
        // الجسم: من أسفل الغطاء إلى القاع، يضيق نحو الأسفل، وحافتاه العلوية والسفلية قوسان (نراه من فوق قليلًا)
        [$y0, $y1, $top, $bot, $e] = [0.15 * $H, 0.97 * $H, 0.43 * $W, 0.32 * $W, 0.022 * $H];
        $half = fn (float $y) => $top + ($bot - $top) * ($y - $y0) / ($y1 - $y0);
        $mark = $logo ? self::logoMap($logo, $half(0.53 * $H), 0.30 * $H, 0.53 * $H) : null;
        for ($y = (int) $y0; $y <= (int) ($y1 + $e); $y++) {
            $hw = $half(min($y, $y1));
            for ($x = (int) floor($cx - $hw); $x <= (int) ceil($cx + $hw); $x++) {
                $nx = ($x - $cx) / $hw;
                if (abs($nx) > 1) {
                    continue;
                }
                $arc = $e * sqrt(1 - $nx * $nx);
                if ($y > $y1 + $arc || $y < $y0 + $arc * 0.6) {
                    continue;
                }
                $l = self::light($nx);
                $c = [246 * $l, 244 * $l, 240 * $l];
                // خط القاع الملفوف: ظل رفيع فوق الحافة السفلية
                if ($y > $y1 + $arc - 0.012 * $H) {
                    $c = array_map(fn ($v) => $v * 0.86, $c);
                }
                if ($mark && ($p = $mark($nx, $y)) !== null) {
                    // الشعار مطبوع على الورق: يمتزج بنسبة شفافيته ويأخذ تظليل الجسم
                    [$pr, $pg, $pb, $pa] = $p;
                    $c = [$c[0] + ($pr * $l - $c[0]) * $pa, $c[1] + ($pg * $l - $c[1]) * $pa, $c[2] + ($pb * $l - $c[2]) * $pa];
                }
                self::put($img, $x, $y, $c);
            }
        }
        // الغطاء: حافة عريضة تبرز عن الجسم، فوقها قبة أضيق، وفتحة الشرب
        self::band($img, $cx, 0.085 * $H, 0.155 * $H, 0.485 * $W, 0.475 * $W, [232, 230, 226], 0.012 * $H);
        self::band($img, $cx, 0.03 * $H, 0.09 * $H, 0.40 * $W, 0.455 * $W, [240, 238, 234], 0.010 * $H);
        imagefilledellipse($img, (int) round($cx + 0.16 * $W), (int) round(0.045 * $H), (int) round(0.12 * $W), (int) round(0.022 * $H), imagecolorallocatealpha($img, 150, 146, 140, 30));
        if (! $on) {
            self::faded($img);
        }
        $out = self::canvas($W / $k, $h);
        imagecopyresampled($out, $img, 0, 0, 0, 0, intdiv($W, $k), $h, $W, $H);

        return $out;
    }

    /** إضاءة الأسطوانة عند nx (−1 يسار … 1 يمين): ضوء من اليسار، ولمعة رفيعة، وحواف أغمق */
    private static function light(float $nx): float
    {
        $t = asin($nx);
        $diffuse = 0.70 + 0.30 * cos($t + 0.55);
        $spec = 0.22 * exp(-(($nx + 0.42) / 0.13) ** 2);
        $edge = 1 - 0.18 * $nx ** 8;

        return min(1.08, ($diffuse + $spec) * $edge);
    }

    /** حلقة من الغطاء بين y0 وy1، نصف عرضها من w0 إلى w1، بتظليل أسطواني وحافة سفلية مقوسة */
    private static function band(\GdImage $img, float $cx, float $y0, float $y1, float $w0, float $w1, array $base, float $e): void
    {
        for ($y = (int) $y0; $y <= (int) ($y1 + $e); $y++) {
            $hw = $w0 + ($w1 - $w0) * max(0, min(1, ($y - $y0) / ($y1 - $y0)));
            for ($x = (int) floor($cx - $hw); $x <= (int) ceil($cx + $hw); $x++) {
                $nx = ($x - $cx) / $hw;
                if (abs($nx) > 1) {
                    continue;
                }
                $arc = $e * sqrt(1 - $nx * $nx);
                if ($y > $y1 + $arc || $y < $y0 - $arc * 0.5) {
                    continue;
                }
                $l = self::light($nx) * ($y > $y1 + $arc - $e * 0.8 ? 0.84 : 1);
                self::put($img, $x, $y, array_map(fn ($v) => $v * $l, $base));
            }
        }
    }

    /**
     * الشعار ملفوفًا على الأسطوانة حول الارتفاع $ym: يأخذ زاوية حتى ±0.95 راديان حول الوسط وارتفاعًا حتى $lh، بنسبة أبعاده.
     * يُرجع دالة (nx، y) ← [r، g، b، alpha 0–1] أو null خارجه.
     */
    private static function logoMap(\GdImage $logo, float $r, float $lh, float $ym): \Closure
    {
        [$sw, $sh] = [imagesx($logo), imagesy($logo)];
        // طول القوس المتاح r×2a، والارتفاع lh: نأخذ الأصغر بنسبة الشعار
        $a = 0.95;
        $len = min(2 * $a * $r, $lh * $sw / $sh);
        [$a, $lh] = [$len / (2 * $r), $len * $sh / $sw];
        $y0 = $ym - $lh / 2;
        $src = self::canvas(max(1, (int) round($len)), max(1, (int) round($lh)));
        imagecopyresampled($src, $logo, 0, 0, 0, 0, imagesx($src), imagesy($src), $sw, $sh);
        $white = self::opaque($src);
        if (! $white) {
            self::inkWhite($src);
        }
        [$tw, $th] = [imagesx($src), imagesy($src)];

        return function (float $nx, int $y) use ($src, $a, $tw, $th, $white, $y0) {
            $u = (asin($nx) + $a) / (2 * $a);
            $v = ($y - $y0) / $th;
            if ($u < 0 || $u >= 1 || $v < 0 || $v >= 1) {
                return null;
            }
            $c = imagecolorat($src, (int) ($u * $tw), (int) ($v * $th));
            $alpha = 1 - (($c >> 24) & 0x7F) / 127;
            [$cr, $cg, $cb] = [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF];
            // خلفية الشعار البيضاء المصمتة لا تُطبع (فلا يظهر مربع على الكوب)
            if ($white && $cr > 232 && $cg > 232 && $cb > 232) {
                return null;
            }
            return $alpha < 0.04 ? null : [$cr, $cg, $cb, $alpha];
        };
    }

    /**
     * الأبيض في شعار الخلفيات الداكنة يختفي على الورق الأبيض، فيُطبع داكنًا. ويبقى أبيض ما كان داخل شكل ملوّن
     * (لون على يمينه ويساره في السطر نفسه)، كالحروف على مربع أو حرف في دائرة.
     */
    private static function inkWhite(\GdImage $src): void
    {
        [$w, $h] = [imagesx($src), imagesy($src)];
        $kind = function (int $c): int {
            if ((($c >> 24) & 0x7F) > 100) {
                return 0;
            }

            return (($c >> 16) & 0xFF) * 0.3 + (($c >> 8) & 0xFF) * 0.59 + ($c & 0xFF) * 0.11 > 215 ? 2 : 1;
        };
        imagealphablending($src, false);
        for ($y = 0; $y < $h; $y++) {
            $row = [];
            for ($x = 0; $x < $w; $x++) {
                $row[$x] = imagecolorat($src, $x, $y);
            }
            $kinds = array_map($kind, $row);
            // أقرب ما ليس أبيض على اليسار وعلى اليمين: 1 ملوّن، 0 شفاف أو حافة الصورة
            [$left, $right, $last] = [[], [], 0];
            for ($x = 0; $x < $w; $x++) {
                $kinds[$x] !== 2 && $last = $kinds[$x];
                $left[$x] = $last;
            }
            for ($x = $w - 1, $last = 0; $x >= 0; $x--) {
                $kinds[$x] !== 2 && $last = $kinds[$x];
                $right[$x] = $last;
            }
            for ($x = 0; $x < $w; $x++) {
                if ($kinds[$x] === 2 && ! ($left[$x] === 1 && $right[$x] === 1)) {
                    imagesetpixel($src, $x, $y, ($row[$x] & 0x7F000000) | 0x222222);
                }
            }
        }
    }

    /** صورة بلا شفافية تُذكر (خلفيتها مصمتة) */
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

    /** غير المكتسب: رمادي بنحو 35% من الظهور */
    private static function faded(\GdImage $img): void
    {
        imagefilter($img, IMG_FILTER_GRAYSCALE);
        imagealphablending($img, false);
        for ($y = 0; $y < imagesy($img); $y++) {
            for ($x = 0; $x < imagesx($img); $x++) {
                $c = imagecolorat($img, $x, $y);
                $alpha = ($c >> 24) & 0x7F;
                if ($alpha < 127) {
                    imagesetpixel($img, $x, $y, ((127 - (int) round((127 - $alpha) * 0.35)) << 24) | ($c & 0xFFFFFF));
                }
            }
        }
    }

    private static function put(\GdImage $img, int $x, int $y, array $c): void
    {
        [$r, $g, $b] = array_map(fn ($v) => max(0, min(255, (int) round($v))), $c);
        imagesetpixel($img, $x, $y, ($r << 16) | ($g << 8) | $b);
    }

    private static function canvas(int|float $w, int|float $h): \GdImage
    {
        $img = imagecreatetruecolor(max(1, (int) $w), max(1, (int) $h));
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));

        return $img;
    }
}
