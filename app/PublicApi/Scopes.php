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
