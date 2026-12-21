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
     * حبر الشعار الخطّي على خلفية شفافة (طلب حسن #19 في TAS-3748): 'dark' أو 'light'، فيُعكس فوق رأس بلون مقارب
     * (الداكن أبيض فوق الرأس الداكن، والفاتح أسود فوق الفاتح). الشعار المعبّأ (شارة أو مربع بخلفيته) null فيبقى كما هو.
     */
    public static function ink(string $bytes): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return null;
        }
        if (! imageistruecolor($img)) {
            imagepalettetotruecolor($img);
        }
        $img = self::trim($img);
        if (self::coverage($img) > 0.6) {
            return null;
        }

        return self::isDarkInk($img) ? 'dark' : 'light';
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
     * الشعار على ورق أبيض (الفاتورة والإيصال والملصق): الشعار الخطّي الفاتح يُطبع أسود بشكله وشفافيته، لأنه يختفي على الورق
     * (طلب حسن 21/12: شعار كريمي بعد إزالة خلفيته العنابية). وغيره يبقى كما هو.
     */
    public static function forPaper(string $bytes): string
    {
        if (self::ink($bytes) !== 'light' || ! ($img = @imagecreatefromstring($bytes))) {
            return $bytes;
        }
        imagepalettetotruecolor($img);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefilter($img, IMG_FILTER_BRIGHTNESS, -255);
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
     * أيقونة التبويب (64×64 شفافة) لشريط تبويبات فاتح أو داكن (TAS-2922): الخلفية البيضاء المعتمة تُزال، وتُقص الحواف الفارغة
     * فيملأ الشعار المربع. الشعار أحادي اللون يُعكس متى كان لونه قريبًا من لون الشريط، والملوّن يبقى كما هو بلا مربع أبيض،
     * إلا الشعار الداكن الرفيع بلا تعبئة (خطوط على شفاف) فيوضع على شريحة بيضاء مستديرة في الوضع الداكن كي لا يختفي.
     */
    public static function tabIcon(string $bytes, bool $dark): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }
        if (self::hasWhiteBackground($src) && ($cleared = self::clear($bytes))) {
            $bytes = $cleared;
            $src = imagecreatefromstring($bytes);
        }
        imagepalettetotruecolor($src);
        $src = self::trim($src);
        $mono = self::isMonochrome($bytes);
        $chip = $dark && ! $mono && self::isDarkInk($src) && self::coverage($src) < 0.5;
        $size = 256; // يُرسم بأربعة أضعاف ثم يُصغَّر إلى 64 فتنعم الحواف
        $pad = $chip ? 32 : 4;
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

    /**
     * الشعار صورةً بديلة تملأ إطارها (TAS-2922، صور الأقسام بلا صورة): بلا خلفية بيضاء وبلا حواف فارغة، وأطول ضلع 512 بكسل.
     *
     * @return array{png: string, square: bool}|null square: قريب من المربع (الشارة والدائرة) فيملأ الإطار بلا هامش
     */
    public static function fill(string $bytes): ?array
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }
        if (self::hasWhiteBackground($src) && ($cleared = self::clear($bytes))) {
            $src = imagecreatefromstring($cleared);
        }
        imagepalettetotruecolor($src);
        $src = self::trim($src);
        [$w, $h] = [imagesx($src), imagesy($src)];
        $k = min(1, 512 / max($w, $h));
        $out = imagecreatetruecolor(max(1, (int) round($w * $k)), max(1, (int) round($h * $k)));
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $src, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        ob_start();
        imagepng($out);

        return ['png' => (string) ob_get_clean(), 'square' => $w / $h > 0.85 && $w / $h < 1.18];
    }

    /** الزوايا الأربع معتمة وقريبة من الأبيض؟ (شعار JPG أو PNG بخلفية بيضاء لم تُزل) */
    private static function hasWhiteBackground(\GdImage $img): bool
    {
        [$w, $h] = [imagesx($img), imagesy($img)];
        foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as [$x, $y]) {
            $c = imagecolorsforindex($img, imagecolorat($img, $x, $y));
            if ($c['alpha'] > 20 || min($c['red'], $c['green'], $c['blue']) < 230) {
                return false;
            }
        }

        return true;
    }

    /** الصورة مقصوصة إلى مستطيل البكسلات الظاهرة (بلا الحواف الشفافة) */
    public static function trim(\GdImage $img): \GdImage
    {
        [$w, $h] = [imagesx($img), imagesy($img)];
        [$x0, $y0, $x1, $y1] = [$w, $h, -1, -1];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if (((imagecolorat($img, $x, $y) >> 24) & 0x7F) < 100) {
                    [$x0, $x1, $y0, $y1] = [min($x0, $x), max($x1, $x), min($y0, $y), max($y1, $y)];
                }
            }
        }
        if ($x1 < 0 || ($x0 === 0 && $y0 === 0 && $x1 === $w - 1 && $y1 === $h - 1)) {
            return $img;
        }
        $out = imagecreatetruecolor($x1 - $x0 + 1, $y1 - $y0 + 1);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopy($out, $img, 0, 0, $x0, $y0, $x1 - $x0 + 1, $y1 - $y0 + 1);

        return $out;
    }

    /** نسبة البكسلات الظاهرة من مساحة الصورة (الشعار المعبّأ كالشارة والدائرة قريب من 0.8، والخطوط الرفيعة أقل من 0.3) */
    private static function coverage(\GdImage $img): float
    {
        [$w, $h] = [imagesx($img), imagesy($img)];
        $step = max(1, (int) floor(max($w, $h) / 120));
        $n = $vis = 0;
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $n++;
                $vis += ((imagecolorat($img, $x, $y) >> 24) & 0x7F) < 100 ? 1 : 0;
            }
        }

        return $n ? $vis / $n : 0;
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
