<?php

namespace App\Support;

/**
 * أيقونة افتراضية لبطاقة الأرقام (x-stat) من عنوانها، بالعربية أو الإنجليزية،
 * حتى تأخذ البطاقات القديمة أيقونة مناسبة دون تعديل كل شاشة.
 */
class StatIcon
{
    /** الكلمة (عربي|إنجليزي) ← اسم الأيقونة في x-icon؛ الترتيب مهم: الأدق أولًا */
    private const WORDS = [
        'تنبيه|حد الطلب|منتهي|انتهاء|تالف|alert|expir|low stock|reorder|damaged' => 'alert',
        'راتب|رواتب|أجور|salar|payroll|wage' => 'money',
        'حضور|attendance|present' => 'check',
        'إجازة|إجازات|leave|vacation' => 'calendar',
        'سعودة|رأس العمل|saudization|headcount|on duty' => 'users',
        'مرتجع|استرداد|return|refund' => 'return',
        'ضريب|vat|tax' => 'percent',
        'خصم|عرض|discount|promo|offer' => 'tag',
        'نقاط|ولاء|points|loyalty' => 'star',
        'قسيم|بطاق|هدية|gift|voucher|card' => 'gift',
        'ربح|هامش|نمو|profit|margin|growth' => 'trend',
        'مصروف|سحب|عجز|خسار|expense|withdraw|loss|shortage' => 'down',
        'بنك|شيك|تحويل|bank|cheque|transfer' => 'bank',
        'صندوق|نقد|درج|عهدة|سلف|cash|drawer|custody|advance' => 'wallet',
        'مستحق|ذمم|رصيد|دين|متأخر|receivable|payable|balance|due|overdue' => 'scale',
        'فاتور|سند|قيد|إيصال|invoice|voucher|entry|receipt' => 'receipt',
        'مخزون|صنف|أصناف|كمية|منتج|stock|item|product|qty|quantity' => 'box',
        'مبيع|بيع|طلب|sale|order' => 'cart',
        'عميل|عملاء|مورد|موظف|مستخدم|customer|supplier|employee|user' => 'users',
        'شحن|توصيل|سائق|delivery|driver|shipment' => 'truck',
        'مكتمل|مدفوع|مسدد|done|paid|complete' => 'check',
        'يوم|شهر|مدة|ساعة|انتظار|day|month|hour|pending|wait' => 'clock',
        'ضمان|صيان|ورشة|warranty|repair|workshop' => 'wrench',
        'عدد|count|number' => 'hash',
    ];

    public static function guess(string $label, bool $money = false): string
    {
        $l = mb_strtolower($label);
        foreach (self::WORDS as $words => $icon) {
            foreach (explode('|', $words) as $w) {
                if (str_contains($l, $w)) {
                    return $icon;
                }
            }
        }

        return $money ? 'money' : 'chart';
    }
}
