<?php

namespace App\Support;

use App\Models\Establishment;

/**
 * الرسالة الختامية وشروط الفاتورة (الاستبدال والاسترجاع والضمان…) من إعدادات المنشأة.
 * تُطبع في وجه فاتورة A4 تحت الرسالة الختامية أو في ظهرها (صفحة مستقلة)، واختياريًا في الإيصال الحراري.
 */
class InvoiceTerms
{
    public const POSITIONS = ['front' => 'في وجه الفاتورة (تحت الرسالة الختامية)', 'back' => 'في ظهر الفاتورة (صفحة مستقلة)'];

    public const DEFAULT_CLOSING = 'شكرًا لتعاملكم معنا';

    /** بنود مقترحة تظهر في نموذج الإعدادات حين لا توجد بنود */
    public const SUGGESTED = [
        ['title' => 'الاستبدال', 'text' => 'يمكن استبدال المنتج خلال 7 أيام من تاريخ الشراء بشرط أن يكون بحالته الأصلية وبتغليفه، مع إحضار الفاتورة.'],
        ['title' => 'الاسترجاع', 'text' => 'يُقبل الاسترجاع خلال 3 أيام من تاريخ الشراء للمنتجات غير المستخدمة، ويُرد المبلغ بطريقة الدفع نفسها.'],
        ['title' => 'المنتجات المستثناة', 'text' => 'لا تُستبدل ولا تُسترجع الملابس الداخلية والعطور المفتوحة والمنتجات المخصصة حسب الطلب.'],
    ];

    /** @return array{closing: string, terms: list<array{title: ?string, text: string}>, position: string, thermal: bool} */
    public static function for(?Establishment $est): array
    {
        $s = $est?->settings['invoice'] ?? [];

        return [
            'closing' => trim((string) ($s['closing'] ?? '')) ?: self::DEFAULT_CLOSING,
            'terms' => array_values(array_filter($s['terms'] ?? [], fn ($t) => trim((string) ($t['text'] ?? '')) !== '')),
            'position' => in_array($s['position'] ?? 'front', ['front', 'back'], true) ? ($s['position'] ?? 'front') : 'front',
            'thermal' => (bool) ($s['thermal'] ?? true),
        ];
    }
}
