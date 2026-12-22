<?php

namespace App\Wallet;

use App\Models\Establishment;
use Illuminate\Support\Facades\Storage;

/**
 * صورة وجه البطاقة في نمط Poster Generic (iOS 27، TAS-3805): artwork.png بمقاس 358×448 نقطة (4:5)، تملأ البطاقة كلها.
 * يرسم Wallet فوقها: الشعار (primaryLogo) والرأس في الأعلى، والرمز في الوسط (49–78% من الارتفاع)، وشريطًا معتمًا في الربع الأخير
 * فيه الحقل الرئيسي والتذييل، ويقص نحو 5% من كل جانب. فالمساحة الحرة هي النصف العلوي بعيدًا عن الحافتين:
 * فيها الأختام لبطاقة الأختام، وإلا الشعار كبيرًا. الخلفية من تصميم البطاقة (لون أو تدرج أو صورة).
 * بلا artwork.png تظهر البطاقة سوداء بلا شعار ولا أختام (بلاغ حسن 22/12، بطاقة كوفي رشا V60).
 */
class Poster
{
    private const W = 358;

    private const H = 448;

    /** المساحة الحرة للرسم: [يسار، أعلى، عرض، ارتفاع] نسبةً من البطاقة */
    public const ART_AREA = [0.1, 0.13, 0.8, 0.33];

    /**
     * @param  array  $c  محتوى البطاقة (WalletPass::content)، وفيه stamps للأختام
     * @param  array|null  $design  تصميم بطاقة العميل (null لغيرها)
     * @param  array{bg: string, fg: string, label: string}  $colors
     * @return array<string, string> artwork.png و@2x و@3x
     */
    public static function apple(Establishment $est, array $c, ?array $design, array $colors, ?string $logo = null): array
    {
        $big = self::image($est, $c, $design, $colors, $logo);
        $out = [];
        foreach (['artwork.png' => 1, 'artwork@2x.png' => 2, 'artwork@3x.png' => 3] as $name => $s) {
            $img = imagecreatetruecolor(self::W * $s, self::H * $s);
            imagecopyresampled($img, $big, 0, 0, 0, 0, self::W * $s, self::H * $s, imagesx($big), imagesy($big));
            ob_start();
            imagepng($img, null, 9);
            $out[$name] = (string) ob_get_clean();
        }

        return $out;
    }

    /** اللوحة بضعف مقاس @3x */
    private static function image(Establishment $est, array $c, ?array $design, array $colors, ?string $logo): \GdImage
    {
        $k = 6;
        [$w, $h] = [self::W * $k, self::H * $k];
        $img = imagecreatetruecolor($w, $h);
        $rgb = fn (string $hex) => array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [1, 3, 5]);
        $bgImage = ($design['bg_style'] ?? null) === 'image' && ! empty($design['bg_image']) ? @imagecreatefromstring((string) Storage::disk('local')->get($design['bg_image'])) : null;
        if ($bgImage) {
            // الصورة تملأ البطاقة مقصوصة من الوسط
            [$sw, $sh] = [imagesx($bgImage), imagesy($bgImage)];
            $scale = max($w / $sw, $h / $sh);
            [$cw, $ch] = [$w / $scale, $h / $scale];
            imagecopyresampled($img, $bgImage, 0, 0, (int) (($sw - $cw) / 2), (int) (($sh - $ch) / 2), $w, $h, (int) $cw, (int) $ch);
        } else {
            $from = $rgb($colors['bg']);
            $to = ($design['bg_style'] ?? null) === 'gradient' ? $rgb(CardDesign::gradientEnd($design, $colors)) : $from;
            for ($y = 0; $y < $h; $y++) {
                $t = $y / $h;
                imageline($img, 0, $y, $w, $y, imagecolorallocate($img, ...array_map(fn ($a, $b) => (int) round($a + ($b - $a) * $t), $from, $to)));
            }
        }
        if ($c['voided'] ?? false) {
            imagefilledrectangle($img, 0, 0, $w, $h, imagecolorallocatealpha($img, 0, 0, 0, 60));
        }
        [$ax, $ay, $aw, $ah] = array_map(fn ($v, $i) => (int) round($v * ($i % 2 ? $h : $w)), self::ART_AREA, array_keys(self::ART_AREA));
        $mark = Images::onDark($est, $logo);
        if (! empty($c['stamps'])) {
            Stamps::draw($img, $ax, $ay, $aw, $ah, $c['stamps'], $colors['fg'], $colors['bg'], $design['stamp'] ?? 'check', $mark[0] ?? null);
        } elseif ($mark && ($mark[1] || $bgImage === null)) {
            // الشعار كبيرًا في الوسط: الفاتح كما هو، والملوّن على لوحة بيضاء مستديرة
            [$src, $light] = $mark;
            [$sw, $sh] = [imagesx($src), imagesy($src)];
            $box = $light ? [$aw * 0.7, $ah * 0.8] : [$aw * 0.5, $ah * 0.62];
            $scale = min($box[0] / $sw, $box[1] / $sh);
            [$dw, $dh] = [(int) round($sw * $scale), (int) round($sh * $scale)];
            [$cx, $cy] = [$ax + intdiv($aw, 2), $ay + intdiv($ah, 2)];
            imagealphablending($img, true);
            if (! $light) {
                $pad = (int) round(min($dw, $dh) * 0.18);
                $white = imagecolorallocate($img, 255, 255, 255);
                $r = $pad * 2;
                [$x0, $y0, $x1, $y1] = [$cx - intdiv($dw, 2) - $pad, $cy - intdiv($dh, 2) - $pad, $cx + intdiv($dw, 2) + $pad, $cy + intdiv($dh, 2) + $pad];
                imagefilledrectangle($img, $x0 + $r, $y0, $x1 - $r, $y1, $white);
                imagefilledrectangle($img, $x0, $y0 + $r, $x1, $y1 - $r, $white);
                foreach ([[$x0 + $r, $y0 + $r], [$x1 - $r, $y0 + $r], [$x0 + $r, $y1 - $r], [$x1 - $r, $y1 - $r]] as [$px, $py]) {
                    imagefilledellipse($img, $px, $py, 2 * $r, 2 * $r, $white);
                }
            }
            imagecopyresampled($img, $src, $cx - intdiv($dw, 2), $cy - intdiv($dh, 2), 0, 0, $dw, $dh, $sw, $sh);
        }

        return $img;
    }
}
