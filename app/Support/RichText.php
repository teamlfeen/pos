<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * تنسيق بسيط وآمن لوصف المنتج في المتجر (TAS-2786): النص يُهرَّب كله أولًا ثم يُطبَّق التنسيق،
 * فلا يدخل أي HTML من التاجر. المدعوم: **غامق**، و# عنوان في أول السطر، و- أو • لعناصر القائمة، والسطر الفارغ فقرة جديدة.
 */
class RichText
{
    public static function render(?string $text): HtmlString
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $text));
        if ($text === '') {
            return new HtmlString('');
        }
        $html = [];
        foreach (preg_split('/\n\s*\n/u', $text) as $block) {
            $list = [];
            $lines = [];
            $flush = function () use (&$list, &$lines, &$html) {
                if ($lines) {
                    $html[] = '<p>'.implode('<br>', $lines).'</p>';
                    $lines = [];
                }
                if ($list) {
                    $html[] = '<ul>'.implode('', array_map(fn ($l) => '<li>'.$l.'</li>', $list)).'</ul>';
                    $list = [];
                }
            };
            foreach (explode("\n", $block) as $line) {
                $line = trim($line);
                if (preg_match('/^(?:[-*•·]|\d+[.)])\s+(.+)$/u', $line, $m)) {
                    if ($lines) {
                        $html[] = '<p>'.implode('<br>', $lines).'</p>';
                        $lines = [];
                    }
                    $list[] = self::inline($m[1]);
                } elseif (preg_match('/^#{1,3}\s+(.+)$/u', $line, $m)) {
                    $flush();
                    $html[] = '<h3>'.self::inline($m[1]).'</h3>';
                } elseif ($line !== '') {
                    if ($list) {
                        $flush();
                    }
                    $lines[] = self::inline($line);
                }
            }
            $flush();
        }

        return new HtmlString(implode('', $html));
    }

    /** النص العادي بلا رموز التنسيق (لوصف الصفحة في محركات البحث والمشاركة) */
    public static function plain(?string $text): string
    {
        return trim(preg_replace(['/\*\*(.+?)\*\*/u', '/^\s*(?:#{1,3}|[-*•·])\s+/mu'], ['$1', ''], (string) $text));
    }

    private static function inline(string $s): string
    {
        return preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e($s));
    }
}
