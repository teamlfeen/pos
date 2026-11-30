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
    public static function for(?Establishment $est): array
    {
        $s = $est?->settings['invoice'] ?? [];

        return [
            'closing' => trim((string) ($s['closing'] ?? '')) ?: self::DEFAULT_CLOSING,
            'footer' => trim((string) ($s['footer'] ?? '')) ?: null,
            'logo' => self::logoUri($s['logo'] ?? null),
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
        $terms = self::for($est);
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
}
