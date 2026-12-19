<?php

namespace App\Support;

/**
 * مطابقة البحث في المتجر (TAS-2867): توحيد الحروف العربية (أ/إ/آ ← ا، ة ← ه، ى ← ي، ؤ ← و، ئ ← ي) وحذف التشكيل والتطويل
 * والأرقام الهندية، ثم كل كلمة من البحث يجب أن توجد في النص، أو تقارب كلمة فيه بحرف (وبحرفين للكلمة الطويلة) عند الأخطاء الإملائية.
 */
class SearchMatch
{
    private const MAP = ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'];

    /** @var list<string> كلمات البحث بعد التوحيد */
    public readonly array $tokens;

    public function __construct(string $query)
    {
        $this->tokens = array_values(array_filter(explode(' ', self::norm($query)), fn ($t) => $t !== ''));
    }

    /** موضع الكلمة في النص، و«ال» في أولها اختيارية («القهوه» تجد «قهوة»): [الموضع، الطول] أو null */
    private static function find(string $hay, string $t): ?array
    {
        $pos = mb_strpos($hay, $t);
        if ($pos !== false) {
            return [$pos, mb_strlen($t)];
        }
        if (mb_strlen($t) > 4 && str_starts_with($t, 'ال')) {
            $pos = mb_strpos($hay, mb_substr($t, 2));

            return $pos === false ? null : [$pos, mb_strlen($t) - 2];
        }

        return null;
    }

    public function empty(): bool
    {
        return $this->tokens === [];
    }

    public static function norm(string $s): string
    {
        return self::normMap($s)[0];
    }

    /**
     * النص الموحّد مع موضع كل حرف منه في النص الأصلي (لتمييز الكلمة المطابقة في الاسم كما كُتب).
     *
     * @return array{0: string, 1: list<int>}
     */
    private static function normMap(string $s): array
    {
        $out = '';
        $map = [];
        $space = true;
        foreach (mb_str_split(mb_strtolower($s)) as $i => $ch) {
            if (preg_match('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', $ch)) {
                continue; // التشكيل والتطويل
            }
            $ch = self::MAP[$ch] ?? $ch;
            if (preg_match('/[\s\p{P}]/u', $ch) && $ch !== '.' && $ch !== '-') {
                if ($space) {
                    continue;
                }
                $ch = ' ';
            }
            $space = $ch === ' ';
            $out .= $ch;
            $map[] = $i;
        }

        return [rtrim($out), $map];
    }

    /**
     * درجة المطابقة (الأقل أفضل) أو null: 0 الاسم يبدأ بالبحث، 1 كل كلمة بداية كلمة، 2 داخل النص، 3 بتسامح إملائي.
     * $name الاسم المعروض، و$extra نص إضافي يُبحث فيه (أسماء المتغيرات والماركة).
     */
    public function score(string $name, string $extra = ''): ?int
    {
        if ($this->empty()) {
            return 2;
        }
        $n = self::norm($name);
        $hay = $n.' '.self::norm($extra);
        if (collect($this->tokens)->every(fn ($t) => self::find($hay, $t) !== null)) {
            if (str_starts_with($n, implode(' ', $this->tokens))) {
                return 0;
            }

            return collect($this->tokens)->every(fn ($t) => str_starts_with($hay, $t) || str_contains($hay, ' '.$t) || str_contains($hay, ' ال'.$t)) ? 1 : 2;
        }
        $words = array_unique(explode(' ', $hay));

        return collect($this->tokens)->every(fn ($t) => self::find($hay, $t) !== null || $this->near($t, $words)) ? 3 : null;
    }

    /** كلمة البحث قريبة من كلمة في النص أو من بدايتها (ما زال يكتب): فرق حرف لـ 4 أحرف فأكثر، وحرفين لـ 7 فأكثر */
    private function near(string $t, array $words): bool
    {
        $len = mb_strlen($t);
        if ($len < 4) {
            return false;
        }
        $max = $len >= 7 ? 2 : 1;
        foreach ($words as $w) {
            foreach (array_unique([$w, mb_substr($w, 0, $len), str_starts_with($w, 'ال') ? mb_substr($w, 2) : $w]) as $c) {
                if (abs(mb_strlen($c) - $len) <= $max && self::distance($t, $c) <= $max) {
                    return true;
                }
            }
        }

        return false;
    }

    /** مسافة التحرير بين نصين متعددي البايت: يُحوَّل كل حرف إلى بايت واحد ثم levenshtein */
    private static function distance(string $a, string $b): int
    {
        $dict = [];
        $enc = function (string $s) use (&$dict) {
            return implode('', array_map(function ($ch) use (&$dict) {
                return $dict[$ch] ??= chr(count($dict) % 256);
            }, mb_str_split($s)));
        };

        return levenshtein($enc($a), $enc($b));
    }

    /**
     * مواضع تمييز كلمات البحث في الاسم كما كُتب: [[البداية، الطول]…] بالأحرف.
     *
     * @return list<array{0: int, 1: int}>
     */
    public function highlight(string $name): array
    {
        [$n, $map] = self::normMap($name);
        $ranges = [];
        foreach ($this->tokens as $t) {
            if (! $hit = self::find($n, $t)) {
                continue;
            }
            [$pos, $len] = $hit;
            $end = $pos + $len - 1;
            $ranges[] = [$map[$pos], $map[$end] - $map[$pos] + 1];
        }
        usort($ranges, fn ($a, $b) => $a[0] <=> $b[0]);
        // دمج المتداخل
        $out = [];
        foreach ($ranges as $r) {
            $last = count($out) - 1;
            if ($last >= 0 && $r[0] <= $out[$last][0] + $out[$last][1]) {
                $out[$last][1] = max($out[$last][1], $r[0] + $r[1] - $out[$last][0]);
            } else {
                $out[] = $r;
            }
        }

        return $out;
    }
}
