<?php

namespace App\Support;

use Illuminate\Translation\Translator;

/** المترجم مع اسم قسم التجهيز حسب النشاط (TAS-3925): كل نص مفتاحه فيه «المطبخ» يأخذ اسم القسم من PrepStation */
class PrepTranslator extends Translator
{
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $line = parent::get($key, $replace, $locale, $fallback);

        return is_string($key) && is_string($line) && (PrepStation::current() || PrepStation::venue()) ? PrepStation::apply($key, $line, $locale ?? $this->locale) : $line;
    }
}
