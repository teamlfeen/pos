<?php

namespace App\Support;

use App\Models\Establishment;
use Illuminate\Support\Facades\Storage;

/**
 * الرسالة الختامية وشروط الفاتورة (الاستبدال والاسترجاع والضمان…) من إعدادات المنشأة.
 * تُطبع في وجه فاتورة A4 تحت الرسالة الختامية أو في ظهرها (صفحة مستقلة)، واختياريًا في الإيصال الحراري.
 */
class InvoiceTerms
{
    public const POSITIONS = ['front' => 'في وجه الفاتورة (تحت الرسالة الختامية)', 'back' => 'في ظهر الفاتورة (صفحة مستقلة)'];

    public const DEFAULT_CLOSING = 'شكرًا لتعاملكم معنا';

    /** ارتفاع الشعار بالملم لكل نوع طباعة: [الافتراضي، الأدنى، الأعلى] */
    public const LOGO_SIZES = ['a4' => [24, 10, 45], '80' => [18, 6, 70], '58' => [14, 6, 48]];

    /** مكان الشعار لكل نوع طباعة: A4 في رأس الصفحة، والحراري أعلى الإيصال أو أسفله. الأول هو الافتراضي */
    public const LOGO_PLACES = [
        'a4' => ['center' => 'وسط الرأس', 'start' => 'يمين الرأس فوق العنوان', 'none' => 'بلا شعار'],
        'thermal' => ['top' => 'أعلى الإيصال', 'bottom' => 'أسفل الإيصال', 'none' => 'بلا شعار'],
    ];

    /** مكان رسالة التذييل لكل نوع طباعة: أعلى = تحت رأس الفاتورة، وأسفل = تحت الرسالة الختامية */
    public const FOOTER_PLACES = ['bottom' => 'أسفل الفاتورة', 'top' => 'أعلى الفاتورة', 'none' => 'لا تُطبع'];

    /** أنواع الطباعة في إعدادات الشعار والتذييل */
    public const FORMATS = ['a4' => 'A4', '80' => 'حراري 80 ملم', '58' => 'حراري 58 ملم'];

    /** بنود مقترحة تظهر في نموذج الإعدادات حين لا توجد بنود */
    public const SUGGESTED = [
        ['title' => 'الاستبدال', 'text' => 'يمكن استبدال المنتج خلال 7 أيام من تاريخ الشراء بشرط أن يكون بحالته الأصلية وبتغليفه، مع إحضار الفاتورة.'],
        ['title' => 'الاسترجاع', 'text' => 'يُقبل الاسترجاع خلال 3 أيام من تاريخ الشراء للمنتجات غير المستخدمة، ويُرد المبلغ بطريقة الدفع نفسها.'],
        ['title' => 'المنتجات المستثناة', 'text' => 'لا تُستبدل ولا تُسترجع الملابس الداخلية والعطور المفتوحة والمنتجات المخصصة حسب الطلب.'],
    ];

    /**
     * footer: رسالة اختيارية في آخر الفاتورة (تضامن، إعلان، عرض…)، وlogo: شعار المنشأة data URI (يعمل في المتصفح وmPDF).
     *
     * logo_size: ارتفاع الشعار بالملم لكل نوع طباعة (a4 و80 و58)، وlogo_place وfooter_place: مكانهما لكل نوع (LOGO_PLACES وFOOTER_PLACES).
     *
     * @return array{closing: string, footer: ?string, logo: ?string, logo_size: array<string, int>, logo_place: array<string, string>, footer_place: array<string, string>, terms: list<array{title: ?string, text: string}>, position: string, thermal: bool, accounting_copy: bool}
     */
    public static function for(?Establishment $est, bool $print = false): array
    {
        $s = $est?->settings['invoice'] ?? [];

        return [
            'closing' => trim((string) ($s['closing'] ?? '')) ?: self::DEFAULT_CLOSING,
            'footer' => trim((string) ($s['footer'] ?? '')) ?: null,
            'logo' => $print ? self::printLogoUri($s['logo'] ?? null) : self::logoUri($s['logo'] ?? null),
            'logo_size' => collect(self::LOGO_SIZES)->map(fn ($r, $k) => max($r[1], min($r[2], (int) ($s['logo_size'][$k] ?? $r[0]))))->all(),
            'logo_place' => collect(self::FORMATS)->map(fn ($l, $k) => self::pick(self::LOGO_PLACES[$k === 'a4' ? 'a4' : 'thermal'], $s['logo_place'][$k] ?? null))->all(),
            'footer_place' => collect(self::FORMATS)->map(fn ($l, $k) => self::pick(self::FOOTER_PLACES, $s['footer_place'][$k] ?? null))->all(),
            'terms' => array_values(array_filter($s['terms'] ?? [], fn ($t) => trim((string) ($t['text'] ?? '')) !== '')),
            'position' => in_array($s['position'] ?? 'front', ['front', 'back'], true) ? ($s['position'] ?? 'front') : 'front',
            'thermal' => (bool) ($s['thermal'] ?? true),
            'accounting_copy' => (bool) ($s['accounting_copy'] ?? false),
        ];
    }

    /** للطباعة: الشروط ومعها بند سياسة الاسترجاع والاستبدال حين يُختار طبعه من «البيع والسياسات» (TAS-2769) */
    public static function forPrint(?Establishment $est): array
    {
        $terms = self::for($est, true);
        if ($term = SalesPolicy::invoiceTerm($est)) {
            $terms['terms'][] = $term;
        }

        return $terms;
    }

    /** القيمة إن كانت من الخيارات، وإلا الخيار الأول (الافتراضي) */
    private static function pick(array $options, ?string $value): string
    {
        return isset($options[$value]) ? $value : array_key_first($options);
    }

    /** الشعار المحفوظ (مسار في القرص المحلي) صورةً مضمّنة، حتى لا تعتمد الطباعة وPDF على رابط عام */
    public static function logoUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $mime = str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($path));
    }

    /**
     * الشعار في المستندات المطبوعة (الفاتورة والسندات): نسخة مصغّرة على خلفية بيضاء محفوظة بجانب الأصل، لا الأصل الكبير
     * في كل فاتورة (TAS-3643: كان شعار بعض المنشآت 0.2–2 ميجابايت في كل إيصال فيتأخر وصوله ورسمه). الشاشات تبقى على logoUri.
     */
    public static function printLogoUri(?string $path): ?string
    {
        $disk = Storage::disk('local');
        if (! $path || ! $disk->exists($path)) {
            return null;
        }
        $png = str_ends_with($path, '.png');
        $small = 'print-logos/'.md5($path.'|'.$disk->lastModified($path).'|'.$disk->size($path).'|paper').($png ? '.png' : '.jpg');
        if (! $disk->exists($small)) {
            $disk->put($small, self::shrink($png ? LogoBackground::forPaper($disk->get($path)) : $disk->get($path), $png));
        }

        return 'data:'.($png ? 'image/png' : 'image/jpeg').';base64,'.base64_encode($disk->get($small));
    }

    /**
     * أطول ضلع 600 نقطة (أكبر شعار: 70 ملم على رأس حراري 203 نقطة/بوصة = 560، و45 ملم في A4 بدقة 300 = 530)، على خلفية بيضاء
     * كالورق. والملف الثقيل بعدها يصير لوحة 256 لونًا، وهي تكفي شعارًا مطبوعًا.
     */
    private static function shrink(string $bytes, bool $png): string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src || (max(imagesx($src), imagesy($src)) <= 600 && strlen($bytes) <= 60_000)) {
            return $bytes;
        }
        $ratio = min(1, 600 / max(imagesx($src), imagesy($src)));
        $dst = imagecreatetruecolor(max(1, (int) round(imagesx($src) * $ratio)), max(1, (int) round(imagesy($src) * $ratio)));
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), imagesx($src), imagesy($src));
        $encode = function () use ($dst, $png): string {
            ob_start();
            $png ? imagepng($dst, null, 9) : imagejpeg($dst, null, 85);

            return (string) ob_get_clean();
        };
        $out = $encode();
        if ($png && strlen($out) > 60_000) {
            imagetruecolortopalette($dst, true, 256);
            $out = $encode();
        }

        return $out !== '' && strlen($out) < strlen($bytes) ? $out : $bytes;
    }
}
