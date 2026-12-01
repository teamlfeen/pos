<?php

namespace App\Mcp;

/** صلاحيات ربط المساعد الذكي (TAS-2839): يختارها التاجر عند الربط ويعدّلها من الإعدادات */
class Scopes
{
    public const ALL = [
        'store.read' => ['قراءة المتجر', 'إعدادات المتجر وتصميمه وأقسامه وصفحاته وألوانه.'],
        'store.design' => ['تصميم المتجر', 'تعديل الأقسام وشريط الإعلان والشريط العلوي والتذييل وصفحات المتجر وألوان الهوية.'],
        'products.read' => ['قراءة المنتجات', 'المنتجات والتصنيفات والأسعار.'],
        'products.write' => ['تسجيل المنتجات', 'إضافة المنتجات والتصنيفات وتعديل الأسماء والأوصاف والأسعار.'],
        'products.order' => ['ترتيب المنتجات', 'ترتيب التصنيفات واختيار الأصناف المميزة وترتيبها.'],
        'dashboard.read' => ['لوحة التحكم', 'ملخص المبيعات والطلبات والأصناف الأكثر مبيعًا.'],
        'store.manage' => ['إدارة المتجر', 'إنشاء متجر إلكتروني وتعديل إعداداته (الاسم والرابط والتواصل والاستلام والتوصيل) وتفعيله.'],
        'store.media' => ['صور المتجر', 'رفع الشعار والبنرات وصور المنتجات.'],
        'digital.write' => ['المنتجات الرقمية', 'رفع ملفات المنتجات الرقمية ورموزها وإعداد تسليمها بعد الدفع.'],
    ];

    /** المطلوبة من العميل (نص مفصول بمسافات) بعد إسقاط غير المعروفة؛ بلا طلب = القراءة فقط */
    public static function parse(?string $requested): array
    {
        $want = array_values(array_intersect(array_keys(self::ALL), preg_split('/\s+/', trim((string) $requested)) ?: []));

        return $want ?: ['store.read', 'products.read', 'dashboard.read'];
    }

    public static function clean(array $scopes): array
    {
        return array_values(array_intersect(array_keys(self::ALL), $scopes));
    }
}
