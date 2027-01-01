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

        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{M}\p{N}\s]+/u', ' ', $s)));
    }

    /** كلمات السؤال التي لا تحدد موضوعًا (أدوات السؤال وأفعال عامة)، فلا يُشترط وجودها في المقالة */
    private const STOP = ['كيف', 'ماذا', 'ما', 'هل', 'لماذا', 'متي', 'اين', 'في', 'من', 'علي', 'عن', 'الي', 'مع', 'او', 'ثم', 'هذا', 'هذه', 'ذلك', 'اريد', 'ابي', 'ابغي',
        'اعمل', 'اسوي', 'اضيف', 'اضافه', 'انشئ', 'اسجل', 'جديد', 'جديده', 'طريقه', 'كيفيه', 'يمكن', 'ممكن', 'لا', 'لم', 'عند', 'كل', 'how', 'do', 'i', 'to', 'the', 'a', 'an', 'what', 'new', 'add',
        // الإنجليزية (طلب حسن 28/12): «How do I make a return for an invoice» كانت تشترط make وfor فلا يُجد شيء
        'make', 'for', 'of', 'in', 'on', 'at', 'by', 'with', 'from', 'about', 'and', 'or', 'is', 'are', 'was', 'be', 'it', 'its', 'my', 'me', 'we', 'our', 'you', 'your',
        'can', 'could', 'should', 'would', 'will', 'does', 'did', 'have', 'has', 'where', 'why', 'when', 'which', 'who', 'this', 'that', 'there', 'want', 'need', 'please',
        'way', 'use', 'get', 'create', 'any', 'some', 'find', 'see', 'only', 'just', 'give',
        // أفعال الطلب والبحث العامة (مراجعة TAS-4069)
        'اجد', 'القي', 'الاقي', 'وين', 'شلون', 'ليش', 'اعرف', 'ابحث', 'اعطي', 'اعطيه', 'واعطيه', 'فقط', 'بس', 'اذا', 'لو', 'عشان', 'لكي'];

    /** كلمات الموضوع بالهندية والبنغالية ومقابلها الإنجليزي في المقالات وشرح الشاشات */
    private const GLOSSARY = [
        'रिटर्न' => 'return', 'वापसी' => 'return', 'रिफंड' => 'refund', 'बिल' => 'invoice', 'चालान' => 'invoice', 'इनवॉइस' => 'invoice', 'रसीद' => 'receipt',
        'शिफ्ट' => 'shift', 'पाली' => 'shift', 'कैश' => 'cash', 'नकद' => 'cash', 'कार्ड' => 'card', 'भुगतान' => 'payment', 'पेमेंट' => 'payment',
        'उत्पाद' => 'product', 'प्रोडक्ट' => 'product', 'सामान' => 'product', 'आइटम' => 'item', 'कीमत' => 'price', 'दाम' => 'price', 'मूल्य' => 'price',
        'स्टॉक' => 'stock', 'इन्वेंटरी' => 'inventory', 'ग्राहक' => 'customer', 'कस्टमर' => 'customer', 'छूट' => 'discount', 'डिस्काउंट' => 'discount',
        'प्रिंट' => 'print', 'प्रिंटर' => 'printer', 'रिपोर्ट' => 'report', 'टैक्स' => 'tax', 'वैट' => 'vat', 'कर्मचारी' => 'employee', 'स्टाफ' => 'employee',
        'शाखा' => 'branch', 'ब्रांच' => 'branch', 'ऑर्डर' => 'order', 'मेनू' => 'menu', 'श्रेणी' => 'category', 'कैटेगरी' => 'category', 'बारकोड' => 'barcode',
        'सप्लायर' => 'supplier', 'खरीद' => 'purchase', 'बिक्री' => 'sale', 'सेल' => 'sale', 'वेतन' => 'payroll', 'सैलरी' => 'payroll', 'छुट्टी' => 'leave',
        'ফেরত' => 'return', 'রিটার্ন' => 'return', 'রিফান্ড' => 'refund', 'বিল' => 'invoice', 'চালান' => 'invoice', 'ইনভয়েস' => 'invoice', 'রসিদ' => 'receipt',
        'শিফট' => 'shift', 'ক্যাশ' => 'cash', 'নগদ' => 'cash', 'কার্ড' => 'card', 'পেমেন্ট' => 'payment', 'পণ্য' => 'product', 'প্রোডাক্ট' => 'product',
        'দাম' => 'price', 'মূল্য' => 'price', 'স্টক' => 'stock', 'গ্রাহক' => 'customer', 'কাস্টমার' => 'customer', 'ছাড়' => 'discount', 'ডিসকাউন্ট' => 'discount',
        'প্রিন্ট' => 'print', 'প্রিন্টার' => 'printer', 'রিপোর্ট' => 'report', 'ট্যাক্স' => 'tax', 'ভ্যাট' => 'vat', 'কর্মচারী' => 'employee', 'শাখা' => 'branch',
        'অর্ডার' => 'order', 'মেনু' => 'menu', 'ক্যাটাগরি' => 'category', 'বারকোড' => 'barcode', 'সরবরাহকারী' => 'supplier', 'ক্রয়' => 'purchase',
        'বিক্রি' => 'sale', 'বিক্রয়' => 'sale', 'বেতন' => 'payroll', 'ছুটি' => 'leave',
    ];

    /** جموع التكسير الشائعة في الأسئلة وأفعال لا يردها الجذر، بعد التطبيع وحذف «ال» والتاء المربوطة */
    private const PLURALS = ['عملاء' => 'عميل', 'موردون' => 'مورد', 'موردين' => 'مورد', 'تقارير' => 'تقرير', 'فواتير' => 'فاتور', 'فروع' => 'فرع',
        'موظفون' => 'موظف', 'موظفين' => 'موظف', 'اجهز' => 'جهاز', 'عروض' => 'عرض', 'احول' => 'تحويل', 'انقل' => 'نقل',
        'اطبع' => 'طباع', 'يطبع' => 'طباع', 'طبع' => 'طباع'];

    /**
     * جذر خفيف للكلمة المطبّعة (مراجعة TAS-3767): بلا «ال» وحروف الجر الملتصقة بها، وبلا ألف التنوين وجمع «ات»، وجمع «أفعال» إلى مفرده،
     * فتتطابق «صنفًا» و«الأصناف»، و«مرتجعًا» و«المرتجعات». يُطبَّق على السؤال والنص معًا.
     */
    public static function stem(string $w): string
    {
        $w = preg_replace('/^(وال|فال|بال|كال|لل|ال)(?=\p{L}{2,})/u', '', $w);
        if (mb_strlen($w) >= 5) {
            $w = preg_replace('/ات$/u', '', $w);
        }
        if (mb_strlen($w) >= 4) {
            $w = preg_replace('/ا$/u', '', $w);
        }
        // التاء المربوطة: «طابعة» و«طابعات» جذر واحد، و«وردية» و«ورديات»
        if (mb_strlen($w) >= 4) {
            $w = preg_replace('/ه$/u', '', $w);
        }
        if (isset(self::PLURALS[$w])) {
            return self::PLURALS[$w];
        }
        if (preg_match('/^ا(\p{L}{2})ا(\p{L})$/u', $w, $m)) {
            $w = $m[1].$m[2];
        }
        // فعل المتكلم إلى أصله: «أفتح» ← «فتح»، و«أغلق» ← «غلق» (كيف أفتح وردية؟ لم يجد «فتح الوردية»)
        if (preg_match('/^ا([^ال\P{Arabic}]\p{Arabic}{2})$/u', $w, $m)) {
            $w = $m[1];
        }
        // جمع الإنجليزية إلى مفرده: invoices ← invoice، categories ← category
        if (preg_match('/^[a-z]{4,}$/', $w)) {
            $w = preg_replace(['/ies$/', '/(?<!s)s$/'], ['y', ''], $w);
        }

        return $w;
    }

    /** كلمات البحث المؤثرة في السؤال: بلا أدوات السؤال، وإن لم يبق شيء فكل الكلمات */
    public static function terms(string $q): array
    {
        // الهندية والبنغالية (TAS-4069): المقالات عربية وإنجليزية، فتُترجم كلمات الموضوع بالمعجم، وما سواها (أدوات وأفعال) يُهمل
        $words = array_map(fn ($w) => preg_match('/[\p{Devanagari}\p{Bengali}]/u', $w) ? (self::GLOSSARY[$w] ?? '') : $w, explode(' ', self::norm($q)));
        $words = array_values(array_unique(array_filter($words, fn ($w) => mb_strlen($w) > 1)));
        $content = array_values(array_filter($words, fn ($w) => ! in_array($w, self::STOP, true) && ! in_array(self::stem($w), self::STOP, true)));

        return $content ?: $words;
    }

    /**
     * درجة صلة نص بالسؤال: لكل كلمة وزن أول حقل يحويها (نصًا أو بجذرها). null = لم تتحقق الكلمات المطلوبة:
     * كلها لسؤال من كلمة أو كلمتين، وثلثاها لما هو أطول. والمرن ($loose) يكتفي بثلثها: سياق المساعد الذكي يحتاج كل شرح قريب
     * ليختار منه (مراجعة TAS-4069: «أين أجد تقرير المبيعات اليومي حسب الكاشير» لم يطابق شرح التقارير فرد النموذج بلا مراجع).
     *
     * @param  array<int, array{0: string, 1: int}>  $fields  [النص، الوزن]
     */
    public static function score(array $terms, array $fields, bool $loose = false): ?int
    {
        if (! $terms) {
            return null;
        }
        $fields = array_map(function ($f) {
            $n = self::norm($f[0]);

            return [$n, $f[1], array_flip(array_map([self::class, 'stem'], explode(' ', $n)))];
        }, $fields);
        $score = $hits = 0;
        foreach ($terms as $w) {
            $stem = self::stem($w);
            $s = 0;
            foreach ($fields as [$text, $weight, $stems]) {
                if (str_contains($text, $w) || (mb_strlen($stem) > 1 && isset($stems[$stem]))) {
                    $s += $weight;
                }
            }
            $hits += $s > 0 ? 1 : 0;
            $score += $s;
        }
        $need = match (true) {
            count($terms) <= 2 => $loose ? 1 : count($terms),
            $loose => (int) ceil(count($terms) / 3),
            default => (int) ceil(count($terms) * 2 / 3),
        };

        if ($hits < $need) {
            return null;
        }

        // المرن يقدّم ما طابق كلمات أكثر من السؤال (وزن الكلمة الواحدة لا يتجاوز 10)، فلا يسبق «product» وحدها «product barcode»
        return $loose ? $hits * 10 + $score : $score;
    }

    /**
     * المقالات المنشورة المطابقة للبحث (بالعربية أو الإنجليزية)، مرتبة بالصلة:
     * العنوان أثقل من الملخص، والملخص أثقل من النص والأسئلة. المحتوى صغير فيُبحث فيه بعد التطبيع لا في SQL.
     */
    public static function search(string $q, int $limit = 30, bool $loose = false): Collection
    {
        $terms = self::terms($q);
        if (! $terms) {
            return collect();
        }

        return HelpArticle::query()->live()->with('category')->get()
            ->map(function (HelpArticle $a) use ($terms, $loose) {
                $score = self::score($terms, [[$a->title.' '.$a->title_en, 6], [$a->summary.' '.$a->summary_en, 3],
                    [$a->body.' '.$a->body_en.' '.collect($a->faqs ?? [])->flatten()->implode(' '), 1]], $loose);
                if ($score === null) {
                    return null;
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
