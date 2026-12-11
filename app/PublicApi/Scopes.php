<?php

namespace App\PublicApi;

/**
 * نطاقات الواجهة البرمجية العامة (TAS-3371): «المورد:read|write»، والكتابة تتضمن القراءة.
 * يُضاف كل مورد جديد هنا مع مساره، فتظهر في نافذة المفتاح وفي التوثيق.
 */
class Scopes
{
    public const ALL = [
        'products:read' => ['قراءة المنتجات', 'المنتجات والتصنيفات والأسعار والباركود.'],
        'products:write' => ['تعديل المنتجات', 'إضافة المنتجات والتصنيفات وتعديلها وحذف التصنيف الفارغ.'],
        'inventory:read' => ['قراءة المخزون', 'الفروع والمواقع والصناديق وأرصدة الأصناف.'],
        'inventory:write' => ['تعديل المخزون', 'تعديل رصيد صنف في موقع بالجرد أو بالفرق.'],
        'customers:read' => ['قراءة العملاء', 'العملاء ونقاطهم وأرصدتهم في المنشأة.'],
        'customers:write' => ['تعديل العملاء', 'إضافة العملاء وتعديلهم، وإضافة النقاط وخصمها.'],
        'sales:read' => ['قراءة الفواتير', 'فواتير البيع والمردودات ووسائل الدفع.'],
        'sales:write' => ['إصدار الفواتير', 'إصدار فاتورة بيع من صندوق بوردية مفتوحة.'],
        'orders:read' => ['قراءة الطلبات', 'الطلبات الإلكترونية من المتجر وزد وسلة والواجهة البرمجية.'],
        'orders:write' => ['إنشاء الطلبات', 'إدخال طلب من قناة بيع خارجية وإلغاؤه قبل فوترته.'],
        'webhooks:read' => ['قراءة Webhooks', 'نقاط الاستقبال وسجل الأحداث.'],
        'webhooks:write' => ['إدارة Webhooks', 'إضافة نقاط الاستقبال وتعديلها وإيقافها وحذفها.'],
    ];

    /** النطاقات المعروفة فقط، والكتابة تضيف قراءتها */
    public static function clean(array $scopes): array
    {
        $scopes = array_values(array_intersect(array_keys(self::ALL), $scopes));
        foreach ($scopes as $s) {
            if (str_ends_with($s, ':write') && isset(self::ALL[$r = substr($s, 0, -6).':read'])) {
                $scopes[] = $r;
            }
        }

        return array_values(array_intersect(array_keys(self::ALL), array_unique($scopes)));
    }
}
