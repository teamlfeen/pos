<?php

namespace App\Support;

/**
 * نص عربي جاهز للرسم بـ GD (imagettftext لا يشكّل الحروف ولا يعكس الاتجاه): يحوّل كل حرف إلى شكله المتصل
 * من Arabic Presentation Forms-B (أول الكلمة ووسطها وآخرها ومنفردًا، ولام ألف مدمجة)، ويرتب الكلمات من اليمين
 * والكلمة اللاتينية أو الرقم بترتيبه. للأسماء القصيرة كاسم المتجر على صورة بطاقة المحفظة.
 */
class ArabicGlyphs
{
    /** الحرف => [أول شكل في Forms-B، عدد أشكاله]: 4 يتصل بما قبله وما بعده، و2 بما قبله فقط، و1 لا يتصل */
    private const FORMS = [
        0x0621 => [0xFE80, 1], 0x0622 => [0xFE81, 2], 0x0623 => [0xFE83, 2], 0x0624 => [0xFE85, 2], 0x0625 => [0xFE87, 2],
        0x0626 => [0xFE89, 4], 0x0627 => [0xFE8D, 2], 0x0628 => [0xFE8F, 4], 0x0629 => [0xFE93, 2], 0x062A => [0xFE95, 4],
        0x062B => [0xFE99, 4], 0x062C => [0xFE9D, 4], 0x062D => [0xFEA1, 4], 0x062E => [0xFEA5, 4], 0x062F => [0xFEA9, 2],
        0x0630 => [0xFEAB, 2], 0x0631 => [0xFEAD, 2], 0x0632 => [0xFEAF, 2], 0x0633 => [0xFEB1, 4], 0x0634 => [0xFEB5, 4],
        0x0635 => [0xFEB9, 4], 0x0636 => [0xFEBD, 4], 0x0637 => [0xFEC1, 4], 0x0638 => [0xFEC5, 4], 0x0639 => [0xFEC9, 4],
        0x063A => [0xFECD, 4], 0x0641 => [0xFED1, 4], 0x0642 => [0xFED5, 4], 0x0643 => [0xFED9, 4], 0x0644 => [0xFEDD, 4],
        0x0645 => [0xFEE1, 4], 0x0646 => [0xFEE5, 4], 0x0647 => [0xFEE9, 4], 0x0648 => [0xFEED, 2], 0x0649 => [0xFEEF, 2],
        0x064A => [0xFEF1, 4],
    ];

    /** لام + ألف => لام ألف منفردة (والمتصلة بعدها بواحد) */
    private const LAM_ALEF = [0x0622 => 0xFEF5, 0x0623 => 0xFEF7, 0x0625 => 0xFEF9, 0x0627 => 0xFEFB];

    public static function visual(string $text): string
    {
        if (! preg_match('/\p{Arabic}/u', $text)) {
            return $text;
        }
        // اتجاه كل كلمة: عربية، أو لاتينية أو رقم، أو محايدة (المسافات والرموز) تأخذ اتجاه ما حولها إن اتفق وإلا اتجاه النص
        $tokens = preg_split('/(\s+)/u', trim($text), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $dirs = array_map(fn ($t) => preg_match('/\p{Arabic}/u', $t) ? 'r' : (preg_match('/[\p{L}\p{N}]/u', $t) ? 'l' : null), $tokens);
        $base = current(array_filter($dirs)) ?: 'r';
        foreach ($dirs as $i => $d) {
            if ($d === null) {
                $before = current(array_filter(array_reverse(array_slice($dirs, 0, $i)))) ?: $base;
                $after = current(array_filter(array_slice($dirs, $i + 1))) ?: $base;
                $dirs[$i] = $before === $after ? $before : $base;
            }
        }
        $runs = [];
        foreach ($tokens as $i => $t) {
            $t = $dirs[$i] === 'r' && preg_match('/\p{Arabic}/u', $t) ? self::word($t) : $t;
            if ($runs && end($runs)[0] === $dirs[$i]) {
                $runs[array_key_last($runs)][1][] = $t;
            } else {
                $runs[] = [$dirs[$i], [$t]];
            }
        }
        $runs = array_map(fn ($r) => implode('', $r[0] === 'r' ? array_reverse($r[1]) : $r[1]), $runs);

        return implode('', $base === 'r' ? array_reverse($runs) : $runs);
    }

    /** كلمة عربية بأشكالها المتصلة، معكوسة للرسم من اليسار */
    private static function word(string $w): string
    {
        // التشكيل لا يُرسم (الحركات تتداخل في Forms-B)
        $cps = array_values(array_filter(mb_str_split($w), fn ($ch) => ! preg_match('/[\x{064B}-\x{065F}\x{0670}]/u', $ch)));
        $cps = array_map('mb_ord', $cps);
        $joinsNext = fn (?int $cp) => $cp !== null && ($cp === 0x0640 || (self::FORMS[$cp][1] ?? 0) === 4);
        $joinable = fn (?int $cp) => $cp !== null && ($cp === 0x0640 || (self::FORMS[$cp][1] ?? 0) >= 2);
        $out = [];
        for ($i = 0, $n = count($cps); $i < $n; $i++) {
            $cp = $cps[$i];
            $prev = $i > 0 && $joinsNext($cps[$i - 1]);
            if ($cp === 0x0644 && isset($cps[$i + 1], self::LAM_ALEF[$cps[$i + 1]])) {
                $out[] = self::LAM_ALEF[$cps[++$i]] + ($prev ? 1 : 0);

                continue;
            }
            if (! isset(self::FORMS[$cp])) {
                $out[] = $cp;

                continue;
            }
            [$base, $forms] = self::FORMS[$cp];
            $next = $forms === 4 && $joinable($cps[$i + 1] ?? null);
            // ترتيب Forms-B: منفرد، آخر، أول، وسط
            // المنفرد هو الحرف نفسه: بعض الخطوط (ومنها Cairo) لا تضم أشكاله المنفردة في Forms-B
            $form = match (true) {
                $forms === 1 => 0,
                $prev && $next => 3,
                $prev => 1,
                $next => 2,
                default => 0,
            };
            $out[] = $form ? $base + $form : $cp;
        }

        return implode('', array_map('mb_chr', array_reverse($out)));
    }
}
