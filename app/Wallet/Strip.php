<?php

namespace App\Wallet;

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

    /** @return array<string, string> strip.png وstrip@2x.png وstrip@3x.png */
    public static function apple(array $c): array
    {
        $big = self::draw($c);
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

    private static function draw(array $c): \GdImage
    {
        [$w, $h] = [self::W * self::SS, self::H * self::SS];
        $img = imagecreatetruecolor($w, $h);
        // تدرج من الرمادي الفحمي إلى الأسود، وخطوط مائلة رفيعة
        for ($y = 0; $y < $h; $y++) {
            $t = $y / $h;
            $v = (int) round(34 - 24 * $t);
            imageline($img, 0, $y, $w, $y, imagecolorallocate($img, $v, $v, $v + 2));
        }
        $line = imagecolorallocatealpha($img, 255, 255, 255, 122);
        imagesetthickness($img, 2 * self::SS);
        for ($x = -$h; $x < $w; $x += 26 * self::SS) {
            imageline($img, $x, $h, $x + $h, 0, $line);
        }
        imagesetthickness($img, 1);
        // علامة مائية كبيرة تتجاوز حافة الشريط
        self::riyal($img, (int) (-0.06 * $w), (int) (1.25 * $h), (int) (1.55 * $h), imagecolorallocatealpha($img, 255, 255, 255, 112));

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
