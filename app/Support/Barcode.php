<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** رموز SVG للفواتير: QR (زاتكا أو رابط) وباركود Code128 لرقم الفاتورة */
class Barcode
{
    private const C128 = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    /** $high = تصحيح أخطاء عالٍ (30%) ليُوضع الشعار في وسط الرمز ويبقى مقروءًا */
    public static function qrSvg(string $text, int $size = 180, bool $high = false): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd);

        return preg_replace('/^<\?xml[^>]*>\s*/', '', (new Writer($renderer))->writeString($text, Encoder::DEFAULT_BYTE_MODE_ENCODING, $high ? ErrorCorrectionLevel::H() : null));
    }

    public static function qrDataUri(string $text, int $size = 180, bool $high = false): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::qrSvg($text, $size, $high));
    }

    /** Code128-B (حروف ASCII المطبوعة) */
    public static function code128Svg(string $text, int $height = 50, float $module = 1.6): string
    {
        $text = preg_replace('/[^\x20-\x7E]/', '', $text);
        $codes = [104];
        foreach (str_split($text) as $ch) {
            $codes[] = ord($ch) - 32;
        }
        $sum = 104;
        foreach (array_slice($codes, 1) as $i => $c) {
            $sum += $c * ($i + 1);
        }
        $codes[] = $sum % 103;
        $codes[] = 106;

        $x = 10 * $module; // quiet zone
        $bars = '';
        foreach ($codes as $code) {
            foreach (str_split(self::C128[$code]) as $i => $w) {
                $width = (int) $w * $module;
                if ($i % 2 === 0) {
                    $bars .= sprintf('<rect x="%.2f" y="0" width="%.2f" height="%d"/>', $x, $width, $height);
                }
                $x += $width;
            }
        }
        $total = $x + 10 * $module;

        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %.2f %d" width="%.2f" height="%d" preserveAspectRatio="none"><rect width="100%%" height="100%%" fill="#fff"/><g fill="#000">%s</g></svg>', $total, $height, $total, $height, $bars);
    }

    public static function code128DataUri(string $text, int $height = 50): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::code128Svg($text, $height));
    }
}
