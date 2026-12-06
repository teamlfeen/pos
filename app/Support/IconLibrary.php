<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * مكتبة الأيقونات الكبيرة للمنيو والتصنيفات (طلب حسن #47 على TAS-3123): أكثر من 6000 أيقونة خطية من Tabler (t-…) وLucide (l-…)
 * في resources/icons (مولَّدة)، مع أسماء ومرادفات عربية للبحث (ar.php) ووسوم إنجليزية (tags.php).
 * أيقونات المنيو المرسومة (MenuArt) وأيقونات التجزئة (CategoryIcons) تبقى بمفاتيحها، وتدخل البحث بأسمائها.
 */
class IconLibrary
{
    private static ?array $paths = null;

    private static ?array $tags = null;

    private static ?array $ar = null;

    public static function paths(): array
    {
        return self::$paths ??= require resource_path('icons/library.php');
    }

    public static function has(?string $key): bool
    {
        return $key !== null && (str_starts_with($key, 't-') || str_starts_with($key, 'l-')) && isset(self::paths()[$key]);
    }

    public static function path(string $key): ?string
    {
        return self::paths()[$key] ?? null;
    }

    public static function svg(?string $key, string $class = 'size-6'): HtmlString
    {
        if (! self::has($key)) {
            return new HtmlString('');
        }

        return new HtmlString('<svg class="'.e($class).'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.self::paths()[$key].'"/></svg>');
    }

    /** اسم الأيقونة للتاجر: العربي من القاموس، أو الاسم الإنجليزي */
    public static function name(string $key): string
    {
        $ar = self::arabic()[$key] ?? null;
        if ($ar && app()->getLocale() !== 'en') {
            return explode('|', $ar)[0];
        }

        return ucfirst(str_replace('-', ' ', substr($key, 2)));
    }

    /**
     * بحث بالاسم العربي ومرادفاته أو بالإنجليزية، في الأيقونات المرسومة أولًا ثم المكتبة.
     *
     * @param  array<string, array{0: string, 1: mixed}>  $own  الأيقونات المرسومة المتاحة في الموضع: المفتاح → [الاسم العربي، …]
     * @return list<array{key: string, name: string}>
     */
    public static function search(string $q, array $own = [], int $limit = 48): array
    {
        $nq = self::norm($q);
        if (mb_strlen($nq) < 2) {
            return [];
        }
        $scores = [];
        $add = function (string $key, int $score) use (&$scores) {
            $scores[$key] = max($scores[$key] ?? 0, $score);
        };
        foreach ($own as $key => $v) {
            if (! is_string($v[1] ?? null)) {
                continue; // مجموعات CategoryIcons
            }
            $s = self::score($nq, [(string) $v[0], __((string) $v[0]), (string) $key]);
            $s && $add((string) $key, $s + 5);
        }
        foreach (self::arabic() as $key => $names) {
            $s = self::score($nq, explode('|', $names));
            $s && $add($key, $s);
        }
        if (preg_match('/[a-z]/i', $q)) {
            foreach (self::tags() as $key => $words) {
                $name = str_replace('-', ' ', substr($key, 2));
                $s = match (true) {
                    $name === $nq => 95,
                    str_starts_with($name, $nq) => 75,
                    in_array($nq, explode(' ', $words), true) => 60,
                    str_contains($words, $nq) => 35,
                    default => 0,
                };
                $s && $add($key, $s - (str_ends_with($key, '-off') ? 30 : 0));
            }
        }
        arsort($scores);

        return collect(array_slice($scores, 0, $limit, true))->keys()
            ->map(fn ($k) => ['key' => $k, 'name' => isset($own[$k]) ? __($own[$k][0]) : self::name($k)])->all();
    }

    /** أفضل أيقونة لنص (اسم الميزة أو التصنيف) أو null */
    public static function suggest(string $text, array $own = []): ?string
    {
        $hit = self::search($text, $own, 1)[0]['key'] ?? null;
        if ($hit) {
            return $hit;
        }
        // كلمة كلمة: «توصيل سريع للمنازل» → توصيل
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            if (mb_strlen($word) >= 3 && ($hit = self::search($word, $own, 1)[0]['key'] ?? null)) {
                return $hit;
            }
        }

        return null;
    }

    private static function score(string $nq, array $names): int
    {
        $best = 0;
        foreach ($names as $i => $n) {
            $nn = self::norm($n);
            if ($nn === '') {
                continue;
            }
            $s = match (true) {
                $nn === $nq || str_replace(' ', '', $nn) === str_replace(' ', '', $nq) => $i === 0 ? 100 : 90,
                str_starts_with($nn, $nq) || str_starts_with($nq, $nn) && mb_strlen($nn) >= 3 => $i === 0 ? 80 : 70,
                mb_strlen($nq) >= 2 && str_contains($nn, $nq) => 50,
                default => 0,
            };
            $best = max($best, $s);
        }

        return $best;
    }

    /** توحيد الكتابة: بلا تشكيل ولا «ال»، والهمزات والتاء المربوطة والألف المقصورة موحدة */
    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $s);
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي', '-' => ' ']);
        $s = preg_replace('/(^|\s)(ال)(?=\S{2,})/u', '$1', $s);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    private static function arabic(): array
    {
        return self::$ar ??= require resource_path('icons/ar.php');
    }

    private static function tags(): array
    {
        return self::$tags ??= require resource_path('icons/tags.php');
    }
}
