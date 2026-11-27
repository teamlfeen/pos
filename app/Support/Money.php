<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/** عرض المبالغ في القوائم المالية: السالب بين قوسين (أسلوب المحاسبين) ومعزول اتجاهه */
final class Money
{
    public static function show(float|int|string|null $value, bool $dashZero = true): HtmlString
    {
        $v = round((float) $value, 2);
        if ($dashZero && abs($v) < 0.005) {
            return new HtmlString('<span class="text-slate-400">—</span>');
        }
        $text = number_format(abs($v), 2);

        return new HtmlString('<bdi dir="ltr" class="tabular-nums'.($v < 0 ? ' text-rose-600 dark:text-rose-400' : '').'">'.($v < 0 ? '('.$text.')' : $text).'</bdi>');
    }
}
