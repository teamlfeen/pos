<?php

namespace App\Support;

use App\Models\HelpArticle;
use App\Models\HelpSearch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * مركز المساعدة (TAS-3748): البحث في المقالات المنشورة، وتسجيل كلمات البحث، ومقالات شاشة في لوحة التاجر،
 * وعرض نص المقالة (Markdown آمن، بعناوين لها معرّفات للفهرس، وتنويهات من الاقتباس).
 */
class HelpCenter
{
    /** تطبيع النص للبحث: الحروف الصغيرة، وبلا تشكيل ولا تطويل، والهمزات ألف، والتاء المربوطة هاء، والألف المقصورة ياء */
    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s);
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي']);

        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $s)));
    }

    /**
     * المقالات المنشورة التي تحوي كل كلمات البحث (بالعربية أو الإنجليزية)، مرتبة بالصلة:
     * العنوان أثقل من الملخص، والملخص أثقل من النص والأسئلة. المحتوى صغير فيُبحث فيه بعد التطبيع لا في SQL.
     */
    public static function search(string $q, int $limit = 30): Collection
    {
        $words = array_values(array_filter(explode(' ', self::norm($q)), fn ($w) => mb_strlen($w) > 1));
        if (! $words) {
            return collect();
        }

        return HelpArticle::query()->live()->with('category')->get()
            ->map(function (HelpArticle $a) use ($words) {
                $title = self::norm($a->title.' '.$a->title_en);
                $summary = self::norm($a->summary.' '.$a->summary_en);
                $rest = self::norm($a->body.' '.$a->body_en.' '.collect($a->faqs ?? [])->flatten()->implode(' '));
                $score = 0;
                foreach ($words as $w) {
                    $s = (str_contains($title, $w) ? 6 : 0) + (str_contains($summary, $w) ? 3 : 0) + (str_contains($rest, $w) ? 1 : 0);
                    if ($s === 0) {
                        return null;
                    }
                    $score += $s;
                }
                $a->score = $score + ($a->is_featured ? 1 : 0);

                return $a;
            })
            ->filter()->sortByDesc(fn ($a) => [$a->score, $a->views])->take($limit)->values();
    }

    /** يسجّل كلمة البحث وهل وجدت نتيجة (للإحصاءات في لوحة المنصة) */
    public static function record(string $q, int $found): void
    {
        $term = Str::limit(self::norm($q), 100, '');
        if (mb_strlen($term) < 2) {
            return;
        }
        $row = HelpSearch::firstOrCreate(['term' => $term]);
        // العرض بالصيغة التي كتبها الزائر آخر مرة، والتجميع بالمطبّعة
        $row->forceFill(['label' => Str::limit(trim(preg_replace('/\s+/u', ' ', $q)), 100, ''), 'last_at' => now()])->save();
        $row->increment($found > 0 ? 'hits' : 'misses');
    }

    /** المقالات المنشورة المرتبطة بشاشة لوحة التاجر: اسم المسار نفسه، أو بادئة منه (settings.shipping ← settings.shipping.zones) */
    public static function forScreen(?string $route, int $limit = 4): Collection
    {
        if (! $route) {
            return collect();
        }

        return HelpArticle::query()->live()->whereNotNull('screens')->with('category')->orderByDesc('is_featured')->orderBy('sort')->get()
            ->filter(fn ($a) => collect($a->screens)->contains(fn ($s) => $s === $route || str_starts_with($route, rtrim($s, '.').'.')))
            ->take($limit)->values();
    }

    /** يزيد المشاهدات مرة لكل زائر في الجلسة */
    public static function countView(HelpArticle $a): void
    {
        $key = 'help-viewed.'.$a->id;
        if (! session()->has($key)) {
            session()->put($key, true);
            DB::table('help_articles')->where('id', $a->id)->increment('views');
        }
    }

    /**
     * نص المقالة HTML آمن، وفهرس عناوينه [[المعرّف، العنوان، المستوى]].
     * الاقتباس الذي يبدأ بـ «تنويه:» أو «تنبيه:» أو «نصيحة:» (أو Note/Warning/Tip) يصبح بطاقة تنويه بنوعها.
     */
    public static function render(string $markdown): array
    {
        $html = Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $toc = [];
        $used = [];
        $html = preg_replace_callback('~<h([23])>(.*?)</h\1>~s', function ($m) use (&$toc, &$used) {
            $text = trim(strip_tags($m[2]));
            $id = Str::slug($text, '-', null) ?: 's'.(count($toc) + 1);
            $id = isset($used[$id]) ? $id.'-'.(++$used[$id]) : $id;
            $used[$id] ??= 1;
            $toc[] = [$id, $text, (int) $m[1]];

            return '<h'.$m[1].' id="'.$id.'">'.$m[2].'</h'.$m[1].'>';
        }, $html);
        $html = preg_replace_callback('~<blockquote>\s*<p>(?:<strong>)?(تنويه|تنبيه|نصيحة|Note|Warning|Tip)\s*[:：](?:</strong>)?~u', function ($m) {
            $tone = match ($m[1]) {
                'تنبيه', 'Warning' => 'warn', 'نصيحة', 'Tip' => 'tip', default => 'note'
            };

            return '<blockquote class="help-callout" data-tone="'.$tone.'"><p><strong>'.$m[1].':</strong>';
        }, $html);
        // الروابط الخارجية تُفتح في نافذة جديدة
        $html = preg_replace('~<a href="(https?://(?!'.preg_quote(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost', '~').')[^"]+)"~', '<a href="$1" target="_blank" rel="noopener nofollow"', $html);

        return ['html' => $html, 'toc' => $toc];
    }

    /** رابط صفحة عامة في المركز بلغة العرض الحالية */
    public static function url(string $name, mixed $params = []): string
    {
        return route(app()->getLocale() === 'en' ? 'help.en.'.$name : 'help.'.$name, $params);
    }

    /** رابط الصفحة نفسها باللغة الأخرى */
    public static function switchUrl(string $name, mixed $params = []): string
    {
        return route(app()->getLocale() === 'en' ? 'help.'.$name : 'help.en.'.$name, $params);
    }
}
