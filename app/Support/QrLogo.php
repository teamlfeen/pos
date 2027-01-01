<?php

namespace App\Support;

use App\Models\Establishment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * شعار المتجر في وسط رموز QR التي يعرضها للعملاء (TAS-3806): المنيو والطاولات، والانضمام لبطاقة الولاء، والرمز الترويجي في الإيصال.
 * الشعار مقصوص يرفعه التاجر (وإلا شعار المنشأة) على لوحة بيضاء مربعة بزوايا مستديرة أو دائرية، والرمز بتصحيح خطأ عالٍ (H، 30%)
 * والشعار نحو 22% من عرضه، فيبقى مقروءًا. ولا يمس رمز الهيئة (زاتكا) ولا رموز البطاقات والقسائم.
 * يُحفظ في establishment.settings.qr_logo: on (افتراضيًا مفعّل)، وimage (الشعار المقصوص)، وshape.
 */
class QrLogo
{
    public const SHAPES = ['rounded' => 'مربع بزوايا مستديرة', 'circle' => 'دائرة'];

    /** نسبة عرض لوحة الشعار من عرض الرمز */
    public const RATIO = 0.22;

    /** @return array{on: bool, image: ?string, shape: string} */
    public static function settings(?Establishment $est): array
    {
        $s = $est?->settings['qr_logo'] ?? [];
        $image = is_string($s['image'] ?? null) && Storage::disk('local')->exists($s['image']) ? $s['image'] : null;

        return ['on' => (bool) ($s['on'] ?? true), 'image' => $image, 'shape' => isset(self::SHAPES[$s['shape'] ?? '']) ? $s['shape'] : 'rounded'];
    }

    /** مسار الشعار الذي يوضع في الرمز: المقصوص للرمز، وإلا شعار المنشأة، وnull = بلا شعار (موقوف أو لا شعار مرفوع) */
    public static function path(?Establishment $est): ?string
    {
        $s = self::settings($est);
        if (! $est || ! $s['on']) {
            return null;
        }
        $logo = $s['image'] ?? ($est->settings['invoice']['logo'] ?? null);

        return $logo && Storage::disk('local')->exists($logo) ? $logo : null;
    }

    /**
     * لوحة الشعار PNG (مربعة بخلفية شفافة خارج الشكل): الشكل أبيض وفيه الشعار بنسبته. $mono للإيصال الحراري: رمادي بتباين عالٍ.
     * تُحفظ مرة لكل شعار وشكل ونوع.
     */
    public static function png(?Establishment $est, bool $mono = false): ?string
    {
        if (! ($path = self::path($est))) {
            return null;
        }
        $shape = self::settings($est)['shape'];

        // base64 في الذاكرة المؤقتة: مخزن قاعدة البيانات (MySQL) يرفض البايتات الخام
        $b64 = Cache::rememberForever('qr-logo:'.md5($path.'|'.$shape.'|'.(int) $mono), function () use ($path, $shape, $mono) {
            $bytes = Storage::disk('local')->get($path);
            // اللوحة بيضاء، فالشعار الخطّي الفاتح يُرسم داكنًا بشكله كما في الفاتورة (LogoBackground::forPaper)
            $src = @imagecreatefromstring(LogoBackground::forPaper($bytes));
            if (! $src) {
                return null;
            }
            imagepalettetotruecolor($src);
            $src = LogoBackground::trim($src);
            $n = 480;
            $img = imagecreatetruecolor($n, $n);
            imagesavealpha($img, true);
            imagealphablending($img, false);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
            imagealphablending($img, true);
            $white = imagecolorallocate($img, 255, 255, 255);
            if ($shape === 'circle') {
                imagefilledellipse($img, intdiv($n, 2), intdiv($n, 2), $n, $n, $white);
                $box = (int) round($n * 0.64);
            } else {
                $r = (int) round($n * 0.2);
                imagefilledrectangle($img, $r, 0, $n - $r - 1, $n - 1, $white);
                imagefilledrectangle($img, 0, $r, $n - 1, $n - $r - 1, $white);
                foreach ([[$r, $r], [$n - $r - 1, $r], [$r, $n - $r - 1], [$n - $r - 1, $n - $r - 1]] as [$cx, $cy]) {
                    imagefilledellipse($img, $cx, $cy, 2 * $r, 2 * $r, $white);
                }
                $box = (int) round($n * 0.78);
            }
            [$sw, $sh] = [imagesx($src), imagesy($src)];
            $k = min($box / $sw, $box / $sh);
            [$dw, $dh] = [max(1, (int) round($sw * $k)), max(1, (int) round($sh * $k))];
            imagecopyresampled($img, $src, intdiv($n - $dw, 2), intdiv($n - $dh, 2), 0, 0, $dw, $dh, $sw, $sh);
            if ($mono) {
                imagefilter($img, IMG_FILTER_GRAYSCALE);
                imagefilter($img, IMG_FILTER_CONTRAST, -40);
            }
            ob_start();
            imagepng($img, null, 9);

            return base64_encode((string) ob_get_clean());
        });

        return $b64 ? base64_decode($b64) : null;
    }

    /** يضع لوحة الشعار في وسط رمز SVG (من Barcode::qrSvg بتصحيح H) */
    public static function embed(string $svg, string $png, int $size): string
    {
        $w = round($size * self::RATIO, 2);
        $x = round(($size - $w) / 2, 2);

        return preg_replace('~</svg>\s*$~', '<image x="'.$x.'" y="'.$x.'" width="'.$w.'" height="'.$w.'" href="data:image/png;base64,'.base64_encode($png).'" xlink:href="data:image/png;base64,'.base64_encode($png).'" xmlns:xlink="http://www.w3.org/1999/xlink"/></svg>', $svg);
    }
}
