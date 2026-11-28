<?php

namespace App\Support;

/** نصوص سكربتات الواجهة بالإنجليزية (lang/js/en.json: النص العربي ← الإنجليزي). تُمرَّر إلى window.I18N، وwindow.__ يترجم بها */
class JsLang
{
    private static ?array $en = null;

    public static function current(): array|object
    {
        if (app()->getLocale() !== 'en') {
            return (object) [];
        }

        return self::$en ??= (json_decode((string) @file_get_contents(lang_path('js/en.json')), true) ?: []);
    }
}
