<?php

namespace App\Notifications\Concerns;

use App\Support\Locales;

/**
 * نص الإشعار بكل لغات الواجهة: يُحفظ مع الإشعار ليُعرض في الجرس والتطبيق بلغة القارئ وقت القراءة،
 * لا بلغة الجلسة التي أرسلته (قرار المنصة يصدر من لوحتها بالعربية والتاجر يقرأ بالإنجليزية).
 */
trait LocalizedTexts
{
    /** @return array<string, array{title: string, body: string}> */
    protected function texts(): array
    {
        $was = app()->getLocale();
        $out = [];
        try {
            foreach (Locales::ALL as $locale) {
                app()->setLocale($locale);
                $out[$locale] = ['title' => $this->title(), 'body' => $this->body()];
            }
        } finally {
            app()->setLocale($was);
        }

        return $out;
    }
}
