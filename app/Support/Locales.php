<?php

namespace App\Support;

use App\Models\User;

/**
 * لغات الواجهة: العربية والإنجليزية للجميع، ولغة الجنسية (الهندية أو البنغالية) للمستخدم المرتبط بموظف من تلك الجنسية.
 * ملفات الهندية والبنغالية lang/{hi,bn}.json وlang/js/{hi,bn}.json، وما ينقصها يُعرض بالإنجليزية (AppServiceProvider).
 */
class Locales
{
    public const BASE = ['ar', 'en'];

    public const ALL = ['ar', 'en', 'hi', 'bn'];

    /** جنسية الموظف ← لغة إضافية تظهر له */
    public const BY_NATIONALITY = ['IN' => 'hi', 'BD' => 'bn'];

    /** اسم كل لغة بلغتها، ورمز الزر المختصر */
    public const NAMES = ['ar' => 'العربية', 'en' => 'English', 'hi' => 'हिन्दी', 'bn' => 'বাংলা'];

    public const SHORT = ['ar' => 'ع', 'en' => 'EN', 'hi' => 'हि', 'bn' => 'বা'];

    /** اللغات المتاحة للمستخدم (الزائر ومشرف المنصة: العربية والإنجليزية) */
    public static function for(?object $user): array
    {
        if (! $user instanceof User) {
            return self::BASE;
        }
        $extra = self::BY_NATIONALITY[$user->employee?->nationality] ?? null;

        return $extra ? [...self::BASE, $extra] : self::BASE;
    }

    public static function rtl(?string $locale = null): bool
    {
        return ($locale ?? app()->getLocale()) === 'ar';
    }

    public static function dir(?string $locale = null): string
    {
        return self::rtl($locale) ? 'rtl' : 'ltr';
    }
}
