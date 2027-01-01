<?php

namespace App\Support;

/** نصوص سكربتات الواجهة (lang/js/<اللغة>.json: النص العربي ← الترجمة). تُمرَّر إلى window.I18N، وwindow.__ يترجم بها. ما ينقص الهندية والبنغالية يُؤخذ من الإنجليزية */
class JsLang
{
    private static array $cache = [];

    public static function current(): array|object
    {
        $locale = app()->getLocale();
        $lines = $locale === 'ar' ? [] : (self::$cache[$locale] ??= $locale === 'en' ? self::file('en') : self::file($locale) + self::file('en'));
        // اسم قسم التجهيز حسب النشاط (TAS-3925): «المطبخ» في النصوص يصير «ركن التحضير» أو «المعمل» أو «قسم التجهيز»
        $prep = PrepStation::jsLines($lines);

        return $prep || $lines ? $prep + $lines : (object) [];
    }

    /** كل مفاتيح نصوص السكربت (النص العربي) */
    public static function keys(): array
    {
        return self::$cache['en'] ??= self::file('en');
    }

    private static function file(string $locale): array
    {
        return json_decode((string) @file_get_contents(lang_path("js/$locale.json")), true) ?: [];
    }
}
