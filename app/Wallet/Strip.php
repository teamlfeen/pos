<?php

namespace App\Wallet;

use App\Support\CustomTheme;
use Illuminate\Support\Facades\Storage;

/**
 * الشريط العلوي لبطاقة Apple Wallet (strip): خلفية داكنة متدرجة، ورمز الريال الجديد علامةً مائية،
 * ورصيد بطاقة الهدية بخط كبير مع رمز الريال (لا يدعمه خط المحفظة نصًّا، فيُرسم من مسار SVG).
 * تُرسم اللوحة بأربعة أضعاف ثم تُصغَّر، فتخرج الحواف ناعمة.
 */
class Strip
{
    private const W = 375;

    private const H = 144;

    private const SS = 4;

    /**
     * @param  array|null  $design  تصميم بطاقة العميل (null لبطاقة الهدية): strip = pattern|image|none
     * @param  array|null  $colors  ألوان البطاقة، فيُرسم النقش من خلفيتها
     * @return array<string, string> strip.png وstrip@2x.png وstrip@3x.png (لا شيء بلا شريط)
     */
    public static function apple(array $c, ?array $design = null, ?array $colors = null, ?\GdImage $stampLogo = null): array
    {
        $big = self::image($c, $design, $colors);
        if (! $big) {
            return [];
        }
        // أختام بطاقة الأختام فوق الشريط (TAS-3805)
        if (! empty($c['stamps']) && $colors) {
            [$bw, $bh] = [imagesx($big), imagesy($big)];
            Stamps::draw($big, (int) ($bw * 0.05), (int) ($bh * 0.1), (int) ($bw * 0.9), (int) ($bh * 0.8), $c['stamps'], $colors['fg'], $colors['bg'], Stamps::shapeOf($design), $stampLogo);
        }
        $out = [];
        foreach (['strip.png' => 1, 'strip@2x.png' => 2, 'strip@3x.png' => 3] as $name => $scale) {
            $img = imagecreatetruecolor(self::W * $scale, self::H * $scale);
            imagecopyresampled($img, $big, 0, 0, 0, 0, self::W * $scale, self::H * $scale, imagesx($big), imagesy($big));
            ob_start();
            imagepng($img, null, 9);
            $out[$name] = (string) ob_get_clean();
        }

        return $out;
    }

    /**
     * شريط بطاقة الموظف (طلب حسن BUG-5124، كالشكل الأول IMG_6722): شعار المتجر كبيرًا في الوسط على لون البطاقة نفسه بلا تدرج ولا نقش.
     * الشعار الفاتح أو الأحادي بلا لوحة، والملوّن الداكن على بطاقة داكنة فوق لوحة بيضاء مستديرة مصمتة وإلا لا يُقرأ.
     *
     * @return array<string, string> strip.png و@2x و@3x، ولا شيء بلا شعار مرفوع
     */
    public static function staff(\App\Models\Establishment $est, ?string $logo, array $colors, bool $plate = true): array
    {
        if (! ($mark = Images::onDark($est, $logo))) {
            return [];
        }
        [$src, $light] = $mark;
        $rgb = fn (string $hex) => array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [1, 3, 5]);
        [$r, $g, $b] = $rgb($colors['bg']);
        $plate = $plate && ! $light && (0.299 * $r + 0.587 * $g + 0.114 * $b) < 140;
        [$w, $h] = [self::W * self::SS, self::H * self::SS];
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));
        imagealphablending($img, true);
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        // ارتفاع الشعار ثلاثة أرباع الشريط، وعرضه حتى ثلثي البطاقة
        $boxH = (int) round($h * 0.76);
        $pad = $plate ? (int) round($boxH * 0.12) : 0;
        $k = min(($w * 0.66 - 2 * $pad) / $sw, ($boxH - 2 * $pad) / $sh);
        [$dw, $dh] = [max(1, (int) round($sw * $k)), max(1, (int) round($sh * $k))];
        [$cx, $cy] = [intdiv($w, 2), intdiv($h, 2)];
        if ($plate) {
            $pw = max($dw + 2 * $pad, $boxH);
            [$x0, $y0, $x1, $y1] = [$cx - intdiv($pw, 2), $cy - intdiv($boxH, 2), $cx + intdiv($pw, 2), $cy + intdiv($boxH, 2)];
            $white = imagecolorallocate($img, 255, 255, 255);
            $rr = (int) round($boxH * 0.22);
            imagefilledrectangle($img, $x0 + $rr, $y0, $x1 - $rr, $y1, $white);
            imagefilledrectangle($img, $x0, $y0 + $rr, $x1, $y1 - $rr, $white);
            foreach ([[$x0 + $rr, $y0 + $rr], [$x1 - $rr, $y0 + $rr], [$x0 + $rr, $y1 - $rr], [$x1 - $rr, $y1 - $rr]] as [$ex, $ey]) {
                imagefilledellipse($img, $ex, $ey, 2 * $rr, 2 * $rr, $white);
            }
        }
        imagecopyresampled($img, $src, $cx - intdiv($dw, 2), $cy - intdiv($dh, 2), 0, 0, $dw, $dh, $sw, $sh);
        $out = [];
        foreach (['strip.png' => 1, 'strip@2x.png' => 2, 'strip@3x.png' => 3] as $name => $scale) {
            $small = imagecreatetruecolor(self::W * $scale, self::H * $scale);
            imagecopyresampled($small, $img, 0, 0, 0, 0, self::W * $scale, self::H * $scale, $w, $h);
            ob_start();
            imagepng($small, null, 9);
            $out[$name] = (string) ob_get_clean();
        }

        return $out;
    }

    /** الشريط بأكبر مقاس (@3x) لصورة Google Wallet العريضة وصفحة البطاقة، أو null بلا شريط */
    public static function png(array $c, ?array $design = null, ?array $colors = null, ?\GdImage $stampLogo = null): ?string
    {
        return self::apple($c, $design, $colors, $stampLogo)['strip@3x.png'] ?? null;
    }

    private static function image(array $c, ?array $design, ?array $colors): ?\GdImage
    {
        $mode = $design['strip'] ?? 'pattern';
        if ($mode === 'none' && empty($c['stamps'])) {
            return null;
        }
        if ($mode === 'image' && ($img = @imagecreatefromstring((string) Storage::disk('local')->get($design['strip_image'])))) {
            if ($c['voided'] ?? false) {
                imagefilledrectangle($img, 0, 0, imagesx($img), imagesy($img), imagecolorallocatealpha($img, 0, 0, 0, 50));
            }

            return $img;
        }

        return self::draw($c, $design !== null ? $colors : null, $design);
    }

    private static function draw(array $c, ?array $colors = null, ?array $design = null): \GdImage
    {
        [$w, $h] = [self::W * self::SS, self::H * self::SS];
        $img = imagecreatetruecolor($w, $h);
        $rgb = fn (string $hex) => array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [1, 3, 5]);
        // تدرج من الرمادي الفحمي إلى الأسود (أو من لون البطاقة أفتح قليلًا إلى أغمق)، وخطوط مائلة رفيعة بلون النص
        $from = $colors ? $rgb(CustomTheme::mix($colors['bg'], $colors['fg'], 0.12)) : [34, 34, 36];
        $to = $colors ? $rgb(CustomTheme::mix($colors['bg'], '#000000', 0.18)) : [10, 10, 12];
        // خلفية البطاقة المتدرجة (TAS-2966): المحفظة تقبل لونًا واحدًا، فيظهر التدرج في الشريط
        if ($colors && ($design['bg_style'] ?? null) === 'gradient') {
            [$from, $to] = [$rgb($colors['bg']), $rgb(CardDesign::gradientEnd($design, $colors))];
        } elseif ($colors && ! empty($c['stamps'])) {
            // بطاقة الأختام: الأختام على لون البطاقة نفسه بلا نقش ولا علامة مائية، فتبدو منظمة واضحة (طلب حسن BUG-5124)
            [$from, $to] = [$rgb($colors['bg']), $rgb($colors['bg'])];
        }
        $plain = $colors && ! empty($c['stamps']);
        for ($y = 0; $y < $h; $y++) {
            $t = $y / $h;
            imageline($img, 0, $y, $w, $y, imagecolorallocate($img, ...array_map(fn ($a, $b) => (int) round($a + ($b - $a) * $t), $from, $to)));
        }
        [$fr, $fgc, $fb] = $colors ? $rgb($colors['fg']) : [255, 255, 255];
        $art = ! empty($c['art']) ? \App\Support\GiftCardArt::png($c['art'], 'strip') : null;
        if ($art && ($png = @imagecreatefrompng($art))) {
            // تصميم بطاقة الهدية حسب النشاط (TAS-3283): نقش ورسم أبيض شفاف في اليسار، والرصيد يبقى في اليمين
            imagealphablending($img, true);
            imagecopyresampled($img, $png, 0, 0, 0, 0, $w, $h, imagesx($png), imagesy($png));
        } elseif (! $plain) {
            $line = imagecolorallocatealpha($img, $fr, $fgc, $fb, 122);
            imagesetthickness($img, 2 * self::SS);
            for ($x = -$h; $x < $w; $x += 26 * self::SS) {
                imageline($img, $x, $h, $x + $h, 0, $line);
            }
            imagesetthickness($img, 1);
            // علامة مائية كبيرة تتجاوز حافة الشريط
            self::riyal($img, (int) (-0.06 * $w), (int) (1.25 * $h), (int) (1.55 * $h), imagecolorallocatealpha($img, $fr, $fgc, $fb, 112));
        }

        $white = imagecolorallocate($img, 255, 255, 255);
        $grey = imagecolorallocate($img, 161, 161, 170);
        $font = base_path('vendor/mpdf/mpdf/ttfonts/DejaVuSans-Bold.ttf');
        $value = $c['kind'] === 'gift' ? $c['balance'] : null;
        if ($value !== null && is_file($font)) {
            // الرقم الصحيح كبير، والهللات أصغر، ثم رمز الريال، وكلها محاذاة لليمين
            [$int, $dec] = explode('.', number_format((float) $value, 2, '.', ','));
            $s = self::SS;
            $baseline = (int) (0.74 * $h);
            $right = $w - 24 * $s;
            $intSize = (strlen($int) > 6 ? 32 : (strlen($int) > 4 ? 40 : 48)) * $s;
            $decBox = imagettfbbox(22 * $s, 0, $font, '.'.$dec);
            $decW = $decBox[2] - $decBox[0];
            $intBox = imagettfbbox($intSize, 0, $font, $int);
            $intW = $intBox[2] - $intBox[0];
            $x = $right - $decW;
            imagettftext($img, 22 * $s, 0, $x, $baseline, $grey, $font, '.'.$dec);
            $x -= $intW + 4 * $s;
            imagettftext($img, $intSize, 0, $x, $baseline, $white, $font, $int);
            $symH = (int) ($intSize * 0.78);
            self::riyal($img, $x - (int) ($symH * 0.95) - 10 * $s, $baseline, $symH, $white);
        }
        if ($c['voided'] ?? false) {
            imagefilledrectangle($img, 0, 0, $w, $h, imagecolorallocatealpha($img, 0, 0, 0, 50));
        }

        return $img;
    }

    /** يرسم رمز الريال (U+20C1) من مساره: x يسار الرمز، وbaseline أسفله، وheight ارتفاعه بالبكسل */
    private static function riyal(\GdImage $img, int $x, int $baseline, int $height, int $color): void
    {
        // المسار من public/fonts/sar/riyal-bold.svg بإحداثيات الخط (المحور الصاعد للأعلى)
        $d = 'M711 6C716 57 730 105 750 149L1174 240C1169 189 1156 141 1136 96ZM1136 367 711 276V547L579 519V369C579 355 575 342 568 332L499 230C482 205 456 187 425 180L50 101C55 151 68 200 88 244L447 320V491L112 419C117 470 131 518 151 563L447 626V1151C483 1196 528 1234 579 1262V654L711 682V1085C748 1130 793 1168 843 1196V710L1174 780C1169 730 1156 681 1136 637L843 575V440L1174 510C1169 459 1156 411 1136 367Z';
        $k = $height / 1256;
        $map = fn (float $px, float $py) => [(int) round($x + ($px - 50) * $k), (int) round($baseline - ($py - 6) * $k)];
        preg_match_all('/([MLHVCZ])([^MLHVCZ]*)/', $d, $m, PREG_SET_ORDER);
        $shapes = [];
        $pts = [];
        [$cx, $cy] = [0.0, 0.0];
        foreach ($m as [, $cmd, $args]) {
            $n = array_map('floatval', preg_split('/[\s,]+/', trim($args), -1, PREG_SPLIT_NO_EMPTY));
            switch ($cmd) {
                case 'M':
                    if ($pts) {
                        $shapes[] = $pts;
                    }
                    $pts = [];
                    for ($i = 0; $i + 1 < count($n); $i += 2) {
                        [$cx, $cy] = [$n[$i], $n[$i + 1]];
                        $pts[] = [$cx, $cy];
                    }
                    break;
                case 'L':
                    for ($i = 0; $i + 1 < count($n); $i += 2) {
                        [$cx, $cy] = [$n[$i], $n[$i + 1]];
                        $pts[] = [$cx, $cy];
                    }
                    break;
                case 'H':
                    $cx = $n[0];
                    $pts[] = [$cx, $cy];
                    break;
                case 'V':
                    $cy = $n[0];
                    $pts[] = [$cx, $cy];
                    break;
                case 'C':
                    for ($i = 0; $i + 5 < count($n); $i += 6) {
                        [$x1, $y1, $x2, $y2, $x3, $y3] = array_slice($n, $i, 6);
                        for ($t = 1; $t <= 12; $t++) {
                            $u = $t / 12;
                            $a = (1 - $u) ** 3;
                            $b = 3 * (1 - $u) ** 2 * $u;
                            $cc = 3 * (1 - $u) * $u ** 2;
                            $e = $u ** 3;
                            $pts[] = [$a * $cx + $b * $x1 + $cc * $x2 + $e * $x3, $a * $cy + $b * $y1 + $cc * $y2 + $e * $y3];
                        }
                        [$cx, $cy] = [$x3, $y3];
                    }
                    break;
                case 'Z':
                    if ($pts) {
                        $shapes[] = $pts;
                        [$cx, $cy] = $pts[0];
                    }
                    $pts = [];
                    break;
            }
        }
        foreach ($shapes as $shape) {
            $flat = [];
            foreach ($shape as [$px, $py]) {
                array_push($flat, ...$map($px, $py));
            }
            if (count($flat) >= 6) {
                imagefilledpolygon($img, $flat, $color);
            }
        }
    }
}
