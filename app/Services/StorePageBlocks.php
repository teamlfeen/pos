<?php

namespace App\Services;

use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\StorePage;
use App\Support\Addons;
use App\Support\StoreDomain;
use App\Support\StoreIcons;
use App\Support\StoreMotion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * صفحات المتجر بالأقسام (TAS-2837): التاجر يبني الصفحة من أقسام جاهزة يرتبها ويلوّنها بلا كود.
 * كل قسم {type, id, style: {bg, color, align, pad}, ...حقوله}، والنصوص لها نسخة _en.
 * التطبيع هنا هو الحارس الوحيد: ما لا يعرفه يسقط، والنصوص تُقص، والألوان hex فقط، والروابط داخلية أو http(s).
 */
class StorePageBlocks
{
    public const MAX_BLOCKS = 30;

    public const MAX_ITEMS = 12;

    /** النوع => [الاسم، الوصف] بترتيب ظهورها في قائمة «إضافة قسم» */
    public const TYPES = [
        'hero' => ['بنر بعنوان وزر', 'عنوان كبير ونص وزر، فوق صورة أو لون'],
        'rich' => ['نص منسّق', 'فقرات وعناوين وقوائم'],
        'image_text' => ['صورة ونص', 'صورة بجانب عنوان ونص وزر'],
        'features' => ['بطاقات مزايا', 'أيقونة وعنوان ووصف لكل ميزة'],
        'steps' => ['خطوات مرقمة', 'كيف يعمل الشيء خطوة بخطوة'],
        'faq' => ['أسئلة شائعة', 'سؤال وجواب يُفتح بالنقر'],
        'products' => ['منتجات', 'منتجات مختارة أو من قسم أو الأكثر مبيعًا'],
        'cta' => ['زر دعوة', 'عنوان قصير وزر بارز'],
        'stats' => ['شريط أرقام', 'أرقام كبيرة بوصفها'],
        'loyalty' => ['برنامج الولاء', 'النقاط والمستويات من إعداد الولاء نفسه'],
        // صفحات الهبوط (TAS-2977)
        'countdown' => ['عدّاد تنازلي', 'الوقت المتبقي حتى نهاية العرض أو موعد الإطلاق'],
        'testimonials' => ['آراء العملاء', 'آراء تكتبها أو أحدث تقييمات متجرك'],
        'sticky_buy' => ['زر شراء ثابت', 'المنتج وسعره وزر الإضافة للسلة ثابتة أسفل الشاشة'],
        'subscribe' => ['اشتراك بالجوال', 'نموذج يجمع أرقام العملاء لعروضك على واتساب'],
        // محرر المتجر (TAS-3757)
        'gallery' => ['صور', 'صور مربعة أو عريضة، ولكل صورة رابط'],
        'divider' => ['فاصل', 'خط أو مسافة بين الأقسام'],
        // المشهد السينمائي (TAS-4253): فيديو أو صور متتابعة تتقدم مع تمرير الزائر وترجع معه
        'scene' => ['مشهد بالتمرير', 'فيديو يتحرك مع تمرير الزائر، وتظهر نصوصه على مراحل'],
        // الصورة التفاعلية (TAS-4256): نقاط على الصورة تكشف المنتج وسعره وزر السلة، على طريقة «تسوّق الإطلالة»
        'hotspots' => ['صورة تفاعلية', 'نقاط على صورة تكشف منتجاتها، ويضيفها العميل إلى السلة منها'],
        // اصنع طلبك (TAS-4258): يملأ العميل علبة أو طبقًا أو كيسًا بالمنتجات ويرى مجموعه، ثم يضيفه إلى السلة مرة واحدة
        'builder' => ['اصنع طلبك', 'يسحب العميل المنتجات من فاترينة متحركة إلى علبة أو طبق أو برطمان ويرى المجموع، ثم يضيفها إلى السلة معًا'],
        // الرف الدوّار (TAS-4276، فكرة ريل «Crema Spiral»): المنتجات على رف منحنٍ يدور، واسم النشط على مسار منحنٍ فوقه
        'shelf' => ['رف دوّار', 'منتجاتك على رف منحنٍ يدور بالسحب أو تلقائيًا، واسم المنتج فوقه وزر السلة تحته'],
    ];

    /** النصوص المترجمة في كل نوع (الحقل وحقله _en)، وحقول العناصر */
    public const TEXTS = [
        'hero' => ['title' => 200, 'text' => 600, 'button' => 40],
        'rich' => ['title' => 200, 'text' => 8000],
        'image_text' => ['title' => 200, 'text' => 2000, 'button' => 40],
        'features' => ['title' => 200, 'text' => 600],
        'steps' => ['title' => 200, 'text' => 600],
        'faq' => ['title' => 200],
        'products' => ['title' => 200, 'button' => 40],
        'cta' => ['title' => 200, 'text' => 600, 'button' => 40],
        'stats' => ['title' => 200],
        'loyalty' => ['title' => 200, 'text' => 600],
        'countdown' => ['title' => 200, 'text' => 600, 'ended' => 200, 'button' => 40],
        'testimonials' => ['title' => 200],
        'sticky_buy' => ['text' => 120, 'button' => 40],
        'subscribe' => ['title' => 200, 'text' => 600, 'button' => 40, 'done' => 200],
        'gallery' => ['title' => 200],
        'divider' => [],
        'scene' => ['title' => 200, 'text' => 600, 'button' => 40, 'ticker' => 200],
        'hotspots' => ['title' => 200, 'text' => 600],
        'builder' => ['title' => 200, 'text' => 600, 'button' => 40],
        'shelf' => ['title' => 200, 'text' => 600, 'button' => 40],
    ];

    public const ITEM_TEXTS = [
        'features' => ['title' => 120, 'text' => 400],
        'steps' => ['title' => 120, 'text' => 400, 'tag' => 30],
        'faq' => ['q' => 300, 'a' => 3000],
        'stats' => ['value' => 20, 'label' => 80],
        'testimonials' => ['text' => 600, 'name' => 80],
        'gallery' => ['caption' => 120],
        'scene' => ['title' => 120, 'text' => 400],
        'hotspots' => ['title' => 80, 'text' => 300],
    ];

    /** شكل الفاصل وصور قسم «صور» (TAS-3757) */
    public const DIVIDER_LINES = ['line' => 'خط', 'dots' => 'نقاط', 'space' => 'مسافة فقط'];

    /** المشهد بالتمرير (TAS-4253): حد الإطارات، وطول التمرير (مرات ارتفاع الشاشة)، وملاءمة الإطار، وموضع النصوص */
    public const MAX_FRAMES = 150;

    public const SCENE_LENGTHS = ['sm' => 'قصير', 'md' => 'متوسط', 'lg' => 'طويل', 'xl' => 'طويل جدًا'];

    public const SCENE_SCREENS = ['sm' => 2.5, 'md' => 4, 'lg' => 5.5, 'xl' => 7];

    public const SCENE_FITS = ['cover' => 'ملء الشاشة مع قص', 'contain' => 'الإطار كاملًا بخلفية'];

    public const SCENE_SPOTS = ['bottom' => 'أسفل المشهد', 'center' => 'وسط المشهد', 'top' => 'أعلى المشهد'];

    /** اتجاه المشهد (TAS-4279): المراحل تتبدل في مكانها مع التمرير، أو تنزلق يمينًا ويسارًا كأنها صفحات أفقية */
    public const SCENE_DIRS = ['v' => 'عمودي (إلى الأسفل)', 'h' => 'أفقي (يمين ويسار)'];

    /** الصورة التفاعلية (TAS-4256): قائمة المنتجات المرقمة بجانب الصورة أو تحتها، أو الصورة وحدها */
    public const SPOT_LISTS = ['side' => 'بجانب الصورة', 'below' => 'تحت الصورة', 'none' => 'الصورة وحدها'];

    /** اصنع طلبك (TAS-4258): شكل الوعاء، وعرض المجموع، ومتى يُضاف إلى السلة، وعدد الخانات */
    public const BUILDER_SHAPES = ['cookie' => 'علبة كوكيز بفواصل وغطاء شفاف', 'gift' => 'علبة هدية مجسّمة بغطاء', 'box' => 'علبة بخانات', 'plate' => 'طبق دائري', 'jar' => 'برطمان زجاجي يمتلئ', 'bag' => 'كيس يمتلئ'];

    /** ترتيب القسم (TAS-4282): فاترينة عرض تنزلق فوق الوعاء (فكرة الريل)، أو سير مخبز يدور بلا توقف (TAS-4283)، أو المنتجات بجانبه (الترتيب الأول، ويبقى للأقسام القديمة) */
    public const BUILDER_STAGES = ['belt' => 'سير مخبز يدور فوق الوعاء', 'counter' => 'فاترينة عرض متحركة فوق الوعاء', 'side' => 'المنتجات بجانب الوعاء'];

    public const BUILDER_TILLS = ['register' => 'آلة كاشير', 'receipt' => 'فاتورة تُطبع', 'bar' => 'شريط بسيط'];

    public const BUILDER_FILLS = ['full' => 'حين تمتلئ الخانات كلها', 'any' => 'بأي عدد من المنتجات'];

    public const BUILDER_SLOTS = [3, 4, 6, 8, 9, 12];

    /** الرف الدوّار (TAS-4276): الزخرفة العائمة حول الرف، والتدوير التلقائي بالثواني (0 = بالسحب والأسهم فقط) */
    public const SHELF_DECOS = ['beans' => 'حبوب قهوة', 'leaves' => 'أوراق', 'sparks' => 'نجوم لامعة', 'none' => 'بلا زخرفة'];

    public const SHELF_AUTOS = [0, 3, 5, 8];

    public const GALLERY_SHAPES = ['square' => 'مربعة', 'wide' => 'عريضة', 'tall' => 'طولية'];

    public const BGS = ['' => 'بلا خلفية', 'soft' => 'رمادي فاتح', 'dark' => 'داكن', 'brand' => 'لون المتجر', 'accent' => 'اللون الثانوي', 'custom' => 'لون تختاره'];

    public const ALIGNS = ['start' => 'بداية السطر', 'center' => 'الوسط', 'end' => 'نهاية السطر'];

    public const PADS = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير'];

    public const SOURCES = ['best' => 'الأكثر مبيعًا', 'newest' => 'الأحدث', 'category' => 'من قسم', 'picked' => 'أختارها بنفسي', 'offers' => 'عليها عرض الآن'];

    /** مصدر آراء العملاء: يكتبها التاجر، أو أحدث تقييمات المتجر المنشورة بأربع نجوم فأكثر */
    public const REVIEW_SOURCES = ['manual' => 'أكتبها بنفسي', 'reviews' => 'من تقييمات المتجر'];

    /** بعد انتهاء العدّاد: يختفي القسم، أو تظهر رسالة الانتهاء */
    public const AFTER_END = ['message' => 'تظهر رسالة الانتهاء', 'hide' => 'يختفي القسم'];

    public const TEMPLATES = ['blank' => 'صفحة فارغة', 'loyalty' => 'برنامج الولاء', 'about' => 'من نحن', 'contact' => 'تواصل معنا',
        'offer' => 'عرض لفترة محدودة', 'launch' => 'إطلاق منتج', 'ramadan' => 'عروض رمضان', 'eid' => 'عروض العيد', 'national_day' => 'اليوم الوطني', 'leads' => 'جمع أرقام العملاء'];

    /** وصف كل قالب في نافذة «+ صفحة» */
    public const TEMPLATE_HINTS = ['blank' => 'قسم نص واحد تبني عليه', 'loyalty' => 'النقاط والمستويات من إعداد الولاء', 'about' => 'قصتك ومزاياك وأرقامك', 'contact' => 'وسائل التواصل والأسئلة',
        'offer' => 'عدّاد ومنتجات العرض وآراء العملاء', 'launch' => 'قصة المنتج ومزاياه وزر شراء ثابت', 'ramadan' => 'عدّاد ومنتجات العرض بطابع رمضان', 'eid' => 'هدايا العيد وعروضه بعدّاد',
        'national_day' => 'عروض اليوم الوطني بألوانه', 'leads' => 'نموذج اشتراك بالجوال لعروضك'];

    /** قوالب الهبوط: تبدأ بلا رأس المتجر وتذييله ليبقى الزائر في الصفحة */
    public const LANDING = ['offer', 'launch', 'ramadan', 'eid', 'national_day', 'leads'];

    public const SHOW_IN = ['menu' => 'القائمة الجانبية', 'footer' => 'التذييل', 'top' => 'الشريط العلوي'];

    /** @return list<array> الأقسام بعد التطبيع */
    public static function normalize(mixed $blocks): array
    {
        $out = [];
        foreach (array_slice(is_array($blocks) ? $blocks : [], 0, self::MAX_BLOCKS) as $b) {
            if (is_array($b) && isset(self::TYPES[$b['type'] ?? '']) && ($n = self::block($b))) {
                $out[] = $n;
            }
        }

        return $out;
    }

    private static function block(array $b): ?array
    {
        $type = $b['type'];
        $s = (array) ($b['style'] ?? []);
        $bg = (string) ($s['bg'] ?? '');
        $bg = isset(self::BGS[$bg]) ? $bg : '';
        $out = [
            'type' => $type,
            'id' => preg_match('/^[a-z0-9]{6,12}$/', (string) ($b['id'] ?? '')) ? $b['id'] : Str::lower(Str::random(8)),
            'style' => [
                'bg' => $bg,
                'bg_color' => $bg === 'custom' ? self::hex($s['bg_color'] ?? null) ?? '#f1f5f9' : null,
                'color' => self::hex($s['color'] ?? null),
                'align' => isset(self::ALIGNS[$s['align'] ?? '']) ? $s['align'] : (in_array($type, ['hero', 'cta', 'countdown', 'subscribe', 'testimonials', 'scene', 'builder', 'shelf'], true) ? 'center' : 'start'),
                'pad' => isset(self::PADS[$s['pad'] ?? '']) ? $s['pad'] : 'md',
                'anim' => isset(self::TEXTS[$type]['title']) ? StoreMotion::anim($s['anim'] ?? null) : 'none', // العنوان المتحرك (TAS-4256)
            ],
        ];
        if (isset(self::TEXTS[$type]['title'])) {
            $out['words'] = self::str($b['words'] ?? null, 200);
            $out['words_en'] = self::str($b['words_en'] ?? null, 200);
        }
        foreach (self::TEXTS[$type] as $k => $max) {
            $out[$k] = self::str($b[$k] ?? null, $max);
            $out[$k.'_en'] = self::str($b[$k.'_en'] ?? null, $max);
        }
        if (isset(self::ITEM_TEXTS[$type])) {
            $items = [];
            foreach (array_slice((array) ($b['items'] ?? []), 0, self::MAX_ITEMS) as $it) {
                $it = (array) $it;
                $row = [];
                foreach (self::ITEM_TEXTS[$type] as $k => $max) {
                    $row[$k] = self::str($it[$k] ?? null, $max);
                    $row[$k.'_en'] = self::str($it[$k.'_en'] ?? null, $max);
                }
                if ($type === 'testimonials') {
                    $r = (int) ($it['rating'] ?? 5);
                    $row['rating'] = $r >= 1 && $r <= 5 ? $r : 5;
                }
                if ($type === 'features' || $type === 'steps') {
                    $row['icon'] = StoreIcons::has($it['icon'] ?? null) ? $it['icon'] : null;
                }
                if ($type === 'steps' || $type === 'gallery') {
                    $row['link'] = self::link($it['link'] ?? null); // الخط الزمني (TAS-3301)
                }
                if ($type === 'gallery') {
                    $row['image'] = self::image($it['image'] ?? null);
                }
                if ($type === 'scene') {
                    // منتج المرحلة (TAS-4256): تظهر بطاقته بسعره وزر الإضافة داخل المشهد مع مرحلتها
                    $row['product'] = preg_match('/^[A-Za-z0-9]{6,40}$/', (string) ($it['product'] ?? '')) ? $it['product'] : null;
                    // منتجات أخرى مع المنتج الأساسي (طلب حسن #13): تظهر معه بطاقات مائلة، حتى 3
                    $row['more'] = array_values(array_slice(array_unique(array_filter((array) ($it['more'] ?? []), fn ($v) => is_string($v) && preg_match('/^[A-Za-z0-9]{6,40}$/', $v) && $v !== $row['product'])), 0, 3));
                }
                if ($type === 'hotspots') {
                    // موضع النقطة بالنسبة المئوية من يسار الصورة وأعلاها (موضع فعلي لا يتبع اتجاه اللغة)
                    $pos = fn ($v) => is_numeric($v) ? round(min(98, max(2, (float) $v)), 1) : 50.0;
                    $row = ['x' => $pos($it['x'] ?? null), 'y' => $pos($it['y'] ?? null),
                        'product' => preg_match('/^[A-Za-z0-9]{6,40}$/', (string) ($it['product'] ?? '')) ? $it['product'] : null, 'link' => self::link($it['link'] ?? null)] + $row;
                }
                // عنصر بلا أي نص عربي يسقط (والرأي بلا نصه يسقط وإن كان له اسم، والصورة بلا ملفها)
                if (match ($type) { 'testimonials' => $row['text'], 'gallery' => $row['image'], 'hotspots', 'scene' => $row['product'] || $row['title'] || ($row['text'] ?? null), default => array_filter(array_intersect_key($row, self::ITEM_TEXTS[$type])) }) {
                    $items[] = $row;
                }
            }
            $out['items'] = $items;
        }
        if (in_array($type, ['hero', 'image_text', 'cta', 'products', 'countdown'], true)) {
            $out['link'] = self::link($b['link'] ?? null);
        }
        if (in_array($type, ['hero', 'image_text'], true)) {
            $out['image'] = self::image($b['image'] ?? null);
        }
        if ($type === 'hero') {
            $out['height'] = isset(self::PADS[$b['height'] ?? '']) ? $b['height'] : 'md';
        }
        if ($type === 'image_text') {
            $out['side'] = ($b['side'] ?? '') === 'end' ? 'end' : 'start';
        }
        if ($type === 'features') {
            $cols = (int) ($b['cols'] ?? 3);
            $out['cols'] = in_array($cols, [2, 3, 4], true) ? $cols : 3;
        }
        if ($type === 'products') {
            $out['source'] = isset(self::SOURCES[$b['source'] ?? '']) ? $b['source'] : 'best';
            $out['category'] = preg_match('/^[A-Za-z0-9]{6,40}$/', (string) ($b['category'] ?? '')) ? $b['category'] : null;
            $out['products'] = array_values(array_slice(array_filter((array) ($b['products'] ?? []), fn ($v) => is_string($v) && preg_match('/^[A-Za-z0-9]{6,40}$/', $v)), 0, self::MAX_ITEMS));
            $limit = (int) ($b['limit'] ?? 4);
            $out['limit'] = in_array($limit, [4, 8, 12], true) ? $limit : 4;
        }
        if ($type === 'steps') {
            // شكل الخط الزمني (TAS-3301)، والأقسام المحفوظة قبله تبقى بالرقم وحده
            $out += StoreLook::timelineLook($b, 'number');
        }
        if ($type === 'loyalty') {
            $out['tiers'] = (bool) ($b['tiers'] ?? true);
        }
        if ($type === 'countdown') {
            $out['ends_at'] = self::datetime($b['ends_at'] ?? null);
            $out['after'] = isset(self::AFTER_END[$b['after'] ?? '']) ? $b['after'] : 'message';
        }
        if ($type === 'testimonials') {
            $out['source'] = isset(self::REVIEW_SOURCES[$b['source'] ?? '']) ? $b['source'] : 'manual';
            $limit = (int) ($b['limit'] ?? 3);
            $out['limit'] = in_array($limit, [3, 6, 9], true) ? $limit : 3;
        }
        if ($type === 'gallery') {
            $cols = (int) ($b['cols'] ?? 3);
            $out['cols'] = in_array($cols, [1, 2, 3, 4], true) ? $cols : 3;
            $out['shape'] = isset(self::GALLERY_SHAPES[$b['shape'] ?? '']) ? $b['shape'] : 'square';
        }
        if ($type === 'divider') {
            $out['rule'] = isset(self::DIVIDER_LINES[$b['rule'] ?? '']) ? $b['rule'] : 'line';
            $out['height'] = isset(self::PADS[$b['height'] ?? '']) ? $b['height'] : 'sm';
        }
        if ($type === 'scene') {
            $out['link'] = self::link($b['link'] ?? null);
            $frames = fn ($v) => array_values(array_slice(array_filter(array_map(fn ($f) => self::image($f), (array) ($v ?? []))), 0, self::MAX_FRAMES));
            $out['frames'] = $frames($b['frames'] ?? null);
            $out['frames_mobile'] = $frames($b['frames_mobile'] ?? null); // فيديو عمودي اختياري للجوال (الفارغ = الفيديو نفسه)
            $out['length'] = isset(self::SCENE_LENGTHS[$b['length'] ?? '']) ? $b['length'] : 'md';
            $out['fit'] = isset(self::SCENE_FITS[$b['fit'] ?? '']) ? $b['fit'] : 'cover';
            $out['spot'] = isset(self::SCENE_SPOTS[$b['spot'] ?? '']) ? $b['spot'] : 'bottom';
            $out['dir'] = isset(self::SCENE_DIRS[$b['dir'] ?? '']) ? $b['dir'] : 'v';
            $out['dim'] = (bool) ($b['dim'] ?? true);
            $out['bar'] = (bool) ($b['bar'] ?? true);
        }
        if ($type === 'hotspots') {
            $out['image'] = self::image($b['image'] ?? null);
            $out['list'] = isset(self::SPOT_LISTS[$b['list'] ?? '']) ? $b['list'] : 'side';
        }
        if ($type === 'builder') {
            // المنتجات من المصادر نفسها في قسم «منتجات»، ورف المنتجات حتى 12 منتجًا
            $out['source'] = isset(self::SOURCES[$b['source'] ?? '']) ? $b['source'] : 'best';
            $out['category'] = preg_match('/^[A-Za-z0-9]{6,40}$/', (string) ($b['category'] ?? '')) ? $b['category'] : null;
            $out['products'] = array_values(array_slice(array_filter((array) ($b['products'] ?? []), fn ($v) => is_string($v) && preg_match('/^[A-Za-z0-9]{6,40}$/', $v)), 0, self::MAX_ITEMS));
            $out['shape'] = isset(self::BUILDER_SHAPES[$b['shape'] ?? '']) ? $b['shape'] : 'box';
            $out['stage'] = isset(self::BUILDER_STAGES[$b['stage'] ?? '']) ? $b['stage'] : 'side';
            $out['till'] = isset(self::BUILDER_TILLS[$b['till'] ?? '']) ? $b['till'] : 'register';
            $out['fill'] = isset(self::BUILDER_FILLS[$b['fill'] ?? '']) ? $b['fill'] : 'full';
            $slots = (int) ($b['slots'] ?? 6);
            $out['slots'] = in_array($slots, self::BUILDER_SLOTS, true) ? $slots : 6;
        }
        if ($type === 'shelf') {
            // المنتجات من المصادر نفسها في قسم «منتجات»، والرف يعرض حتى 12 منتجًا، وخلفيته داكنة ما لم يختر التاجر غيرها
            $out['source'] = isset(self::SOURCES[$b['source'] ?? '']) ? $b['source'] : 'best';
            $out['category'] = preg_match('/^[A-Za-z0-9]{6,40}$/', (string) ($b['category'] ?? '')) ? $b['category'] : null;
            $out['products'] = array_values(array_slice(array_filter((array) ($b['products'] ?? []), fn ($v) => is_string($v) && preg_match('/^[A-Za-z0-9]{6,40}$/', $v)), 0, self::MAX_ITEMS));
            $out['deco'] = isset(self::SHELF_DECOS[$b['deco'] ?? '']) ? $b['deco'] : 'none';
            $auto = (int) ($b['auto'] ?? 5);
            $out['auto'] = in_array($auto, self::SHELF_AUTOS, true) ? $auto : 5;
            $out['link'] = self::link($b['link'] ?? null);
        }
        if ($type === 'sticky_buy') {
            $out['product'] = preg_match('/^[A-Za-z0-9]{6,40}$/', (string) ($b['product'] ?? '')) ? $b['product'] : null;
        }

        return $out;
    }

    private static function str(mixed $v, int $max): ?string
    {
        $v = is_scalar($v) ? trim((string) $v) : '';

        return $v === '' ? null : Str::limit($v, $max, '');
    }

    /** موعد بتوقيت الرياض بصيغة حقل datetime-local (2026-12-31T23:59) */
    private static function datetime(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/', $v, $m) && strtotime($m[1].' '.$m[2]) ? $m[1].'T'.$m[2] : null;
    }

    /** نهاية العدّاد طابعًا زمنيًا (الموعد مكتوب بتوقيت الرياض) */
    public static function endsAt(array $b): ?int
    {
        return $b['ends_at'] ?? null ? Carbon::parse(str_replace('T', ' ', $b['ends_at']), 'Asia/Riyadh')->timestamp : null;
    }

    private static function hex(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : null;
    }

    /** رابط داخلي (/…) أو http(s) أو tel/mailto/واتساب؛ غيره يسقط (لا javascript:) */
    public static function link(mixed $v): ?string
    {
        $v = is_string($v) ? trim($v) : '';
        if ($v === '' || strlen($v) > 500) {
            return null;
        }

        return preg_match('~^(https?://[^\s]+|/(?!/)[^\s]*|#[\w-]*|tel:\+?[0-9 ]{3,20}|mailto:[^\s@]+@[^\s@]+)$~i', $v) ? $v : null;
    }

    /** صورة رفعها التاجر في مجلد صفحات المتجر فقط */
    private static function image(mixed $v): ?string
    {
        return is_string($v) && preg_match('~^store-pages/\d+/[a-z0-9]{16}\.webp$~', $v) ? $v : null;
    }

    /** النص بلغة الزائر: الإنجليزي إن وُجد في /en، وإلا العربي */
    public static function t(array $b, string $key): ?string
    {
        return app()->isLocale('en') && filled($b[$key.'_en'] ?? null) ? $b[$key.'_en'] : ($b[$key] ?? null);
    }

    /** نص منسّق آمن: Markdown بلا HTML ولا روابط خطرة، وكل سطر جديد يبقى سطرًا */
    public static function rich(?string $text): string
    {
        return $text ? Str::markdown($text, ['html_input' => 'strip', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]) : '';
    }

    public static function imageUrl(OnlineStore $store, ?string $path): ?string
    {
        return $path ? StoreDomain::route('store.page-image', [$store->slug, basename($path)]) : null;
    }

    /** صور الصفحات المحفوظة لكل متاجر المنشأة: لحذف ما لم يعد مستخدمًا */
    public static function usedImages(int $establishmentId): array
    {
        $pages = StorePage::whereIn('online_store_id', OnlineStore::where('establishment_id', $establishmentId)->select('id'))->whereNotNull('blocks')->pluck('blocks')
            ->flatMap(fn ($blocks) => self::imagesIn((array) $blocks));

        // وأقسام محرر المتجر (TAS-3757) في التصميم الحي والثيمات ونسخها
        return $pages->merge(StoreThemes::blockImages($establishmentId))->unique()->values()->all();
    }

    /** صور أقسام (صورة القسم وصور عناصره، مثل قسم «صور»، وإطارات المشهد بالتمرير) */
    public static function imagesIn(array $blocks): array
    {
        $out = [];
        $walk = function (array $a) use (&$walk, &$out) {
            foreach ($a as $k => $v) {
                if (is_array($v)) {
                    in_array($k, ['frames', 'frames_mobile'], true) ? array_push($out, ...array_filter($v, fn ($f) => is_string($f) && str_starts_with($f, 'store-pages/'))) : $walk($v);
                } elseif ($k === 'image' && is_string($v) && str_starts_with($v, 'store-pages/')) {
                    $out[] = $v;
                }
            }
        };
        $walk($blocks);

        return $out;
    }

    /** يحذف صور المجلد غير المستخدمة الأقدم من يوم (ما رُفع للتو قد يكون في مسودة لم تُحفظ بعد) */
    public static function pruneImages(int $establishmentId): void
    {
        $used = array_flip(self::usedImages($establishmentId));
        $disk = Storage::disk('local');
        foreach ($disk->files('store-pages/'.$establishmentId) as $file) {
            if (! isset($used[$file]) && $disk->lastModified($file) < now()->subDay()->timestamp) {
                $disk->delete($file);
            }
        }
    }

    /** بيانات قسم الولاء من إعداد الولاء الحالي، أو null حين يكون البرنامج موقوفًا */
    public static function loyalty(OnlineStore $store): ?array
    {
        $est = $store->establishment;
        if (! Loyalty::enabled($est)) {
            return null;
        }
        $s = Loyalty::settings($est);

        return [
            'earn_rate' => $s['earn_rate'], 'point_value' => $s['point_value'], 'min_redeem' => $s['min_redeem'],
            'max_redeem_pct' => $s['max_redeem_pct'], 'expiry_months' => $s['expiry_months'], 'birthday_points' => $s['birthday_points'],
            // قيمة الريال الواحد من المشتريات بعد تحويلها نقاطًا (نسبة الاسترجاع)
            'back_pct' => round($s['earn_rate'] * $s['point_value'] * 100, 2),
            'tiers' => Loyalty::tiers($est),
            'signup_points' => $s['signup_points'],
            'boost' => Loyalty::boostAt($s), // فترة مضاعفة سارية الآن (TAS-3374)
        ];
    }

    /** تسميات حقول محرر الأقسام (محرر الصفحات والمحرر المرئي للمتجر) */
    public static function editorLabels(): array
    {
        return [
            'title' => __('العنوان'), 'text' => __('النص'), 'layout' => __('شكل الخط الزمني'), 'marker' => __('داخل الدائرة'), 'shape' => __('الشكل'), 'size' => __('الحجم'), 'line' => __('الخط بين الخطوات'), 'tone' => __('اللون'), 'tone_hex' => __('لون تختاره'), 'tag' => __('وسم فوق العنوان'), 'button' => __('نص الزر'), 'link' => __('رابط الزر'), 'image' => __('الصورة'), 'height' => __('الارتفاع'),
            'side' => __('مكان الصورة'), 'cols' => __('الأعمدة'), 'items' => __('العناصر'), 'icon' => __('الأيقونة'), 'q' => __('السؤال'), 'a' => __('الجواب'),
            'value' => __('الرقم'), 'label' => __('الوصف'), 'source' => __('المنتجات'), 'category' => __('القسم'), 'products' => __('اختر المنتجات'), 'limit' => __('العدد'),
            'tiers' => __('اعرض المستويات'), 'bg' => __('الخلفية'), 'bg_color' => __('لون الخلفية'), 'color' => __('لون النص'), 'align' => __('المحاذاة'), 'pad' => __('المسافات'),
            'addItem' => __('+ عنصر'), 'remove' => __('حذف'), 'up' => __('أعلى'), 'down' => __('أسفل'), 'copy' => __('نسخ'), 'edit' => __('تعديل'), 'hide' => __('إخفاء'),
            'upload' => __('اختر صورة'), 'uploading' => __('جارٍ الرفع…'), 'noImage' => __('بلا صورة'), 'cropTitle' => __('صورة القسم في الصفحة'), 'customColor' => __('لون مخصص'), 'search' => __('ابحث…'),
            'sideStart' => __('الصورة أولًا'), 'sideEnd' => __('الصورة ثانيًا'), 'none' => __('بلا'), 'empty' => __('لا أقسام بعد. أضف قسمًا لتبدأ.'),
            'richHint' => __('**نص عريض**، وسطر يبدأ بـ - قائمة، وسطر يبدأ بـ ## عنوان.'), 'linkHint' => __('اختر صفحة أو قسمًا، أو الصق رابطًا يبدأ بـ https://'),
            'loyaltyOff' => __('برنامج الولاء غير مفعّل، فلن يظهر هذا القسم لزوار المتجر.'), 'enHint' => __('تحرر الآن النصوص الإنجليزية، والفارغ منها يظهر بالعربية.'),
            'confirmRemove' => __('حذف هذا القسم؟'), 'uploadFail' => __('تعذّر رفع الصورة.'), 'unsaved' => __('لديك تعديلات لم تُحفظ.'), 'untitled' => __('بلا عنوان'),
            'chosen' => __(':n مختارة'),
            'ends_at' => __('ينتهي في (بتوقيت السعودية)'), 'after' => __('بعد الانتهاء'), 'ended' => __('رسالة الانتهاء'), 'product' => __('المنتج'), 'name' => __('الاسم'), 'ticker' => __('شريط نص متحرك'), 'more' => __('منتجات أخرى معه (تظهر بطاقات مائلة، حتى 3)'),
            'rating' => __('التقييم'), 'done' => __('رسالة بعد الاشتراك'), 'reviewsHint' => __('تظهر أحدث تقييمات المتجر المنشورة بأربع نجوم فأكثر.'),
            'stickyHint' => __('يبقى الشريط أسفل الشاشة طوال التمرير، وزره يضيف المنتج إلى السلة (أو يفتح صفحته إن كان له خيارات).'),
            'subscribeHint' => __('المشتركون يظهرون في «المشتركون» باسم هذه الصفحة.'), 'copied' => __('تم النسخ'),
            // قسما «صور» و«فاصل» (TAS-3757)
            'caption' => __('نص تحت الصورة'), 'rule' => __('شكل الفاصل'),
            // المشهد بالتمرير (TAS-4253)
            'frames' => __('الفيديو أو الصور المتتابعة'), 'frames_mobile' => __('فيديو أو صور للجوال (اختياري)'), 'length' => __('طول المشهد'), 'fit' => __('عرض الإطار'), 'spot' => __('موضع النصوص'), 'dir' => __('اتجاه المشهد'),
            'dim' => __('تعتيم خفيف تحت النصوص'), 'bar' => __('شريط التقدم أسفل المشهد'),
            'sceneHint' => __('ارفع فيديو قصيرًا (من 4 إلى 12 ثانية) بحركة كاميرا هادئة، أو صورًا حقيقية بترتيب أسمائها (من 2 إلى 12): الأولى للعنوان ثم صورة لكل مرحلة، فنصنع منها حركة تقريب هادئة وانتقالًا متدرجًا بينها. نجهّز الإطارات في جهازك، فيتقدم المشهد مع تمرير الزائر ويرجع معه. وكل مرحلة تظهر في جزء من المشهد بالترتيب، ثم يظهر الزر في آخره.'),
            'pickVideo' => __('اختر فيديو أو صورًا'), 'replaceVideo' => __('استبدال'), 'frameCount' => __(':n إطار'), 'extracting' => __('جارٍ استخراج الإطارات… :p٪'),
            'uploadingFrames' => __('جارٍ رفع الإطارات… :p٪'),
            // الصورة التفاعلية والعنوان المتحرك (TAS-4256)
            'spots' => __('النقاط على الصورة'), 'list' => __('قائمة المنتجات'), 'anim' => __('حركة العنوان'), 'words' => __('الكلمات المتبدلة'),
            'spotsHint' => __('انقر على الصورة لتضع نقطة جديدة، واربط كل نقطة بمنتج أو اكتب لها عنوانًا ونصًا.'), 'spotsMove' => __('انقر على الصورة لتضع النقطة :n في موضعها الجديد.'),
            'spotsNeedImage' => __('ارفع الصورة أولًا، ثم انقر عليها لتضع النقاط.'), 'spotAt' => __('النقطة :n'), 'spotMove' => __('تحريك'), 'spotMoving' => __('انقر على الصورة…'),
            // اصنع طلبك (TAS-4258)
            'till' => __('عرض المجموع'), 'slots' => __('عدد الخانات'), 'stage' => __('ترتيب القسم'), 'fill' => __('يُضاف إلى السلة'),
            'deco' => __('الزخرفة العائمة'), 'auto' => __('التدوير التلقائي'),
            'shelfHint' => __('تقف المنتجات على رف منحنٍ، والمنتج النشط في المنتصف أكبر واسمه فوقه وسعره وزر السلة تحته. يدير العميل الرف بالسحب أو بالأسهم، ويدور وحده إن اخترت ذلك. الصور المفرغة أو بخلفية موحدة تظهر أجمل.'),
            'builderHint' => __('يضع العميل المنتجات في الوعاء بالسحب أو بالضغط، ويرى المجموع يتغير، ثم يضيفها إلى السلة معًا. تظهر هنا المنتجات التي تُضاف مباشرة (بلا خيارات إجبارية).'),
            'wordsHint' => __('كلمة في كل سطر أو بينها فاصلة، وتتبدل بعد العنوان (حتى 6 كلمات).'), 'sceneFail' => __('تعذّر تجهيز المشهد. جرّب فيديو MP4 أقصر أو صورًا بصيغة JPG.'), 'stages' => __('مراحل المشهد'), 'clearScene' => __('إزالة'),
        ];
    }

    /** خيارات المحرر: الأقسام وقيم الحقول وأيقونات المزايا ووجهات الروابط */
    public static function editorOptions(OnlineStore $store): array
    {
        $tr = fn (array $a) => array_map(fn ($v) => is_array($v) ? array_map('__', $v) : __($v), $a);
        $route = fn ($name, $params = []) => StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
        $base = rtrim($route('show'), '/');
        $path = fn (string $url) => '/'.ltrim(Str::after($url, $base), '/');
        $links = [['/', __('الرئيسية')], [$path($route('products')), __('كل المنتجات')]];
        foreach ($store->pages()->where('is_active', true)->orderBy('sort')->get() as $p) {
            $links[] = [$path($p->url($store)), $p->title];
        }
        $cats = Category::where('establishment_id', $store->establishment_id)->orderBy('name')->limit(300)->get(['public_id', 'name']);
        foreach ($cats as $c) {
            $links[] = [$path($route('products')).'?cat='.$c->public_id, $c->name];
        }

        return [
            'lines' => $tr(self::DIVIDER_LINES), 'shapes' => $tr(self::GALLERY_SHAPES),
            'spotLists' => $tr(self::SPOT_LISTS), 'builder' => ['shapes' => $tr(self::BUILDER_SHAPES), 'stages' => $tr(self::BUILDER_STAGES), 'tills' => $tr(self::BUILDER_TILLS), 'fills' => $tr(self::BUILDER_FILLS), 'slots' => array_combine(self::BUILDER_SLOTS, self::BUILDER_SLOTS)], 'anims' => $tr(StoreMotion::TITLE_ANIMS),
            'shelf' => ['decos' => $tr(self::SHELF_DECOS), 'autos' => collect(self::SHELF_AUTOS)->mapWithKeys(fn ($n) => [$n => $n ? __(':n ثوانٍ', ['n' => $n]) : __('بلا تدوير تلقائي')])->all()],
            'scene' => ['lengths' => $tr(self::SCENE_LENGTHS), 'fits' => $tr(self::SCENE_FITS), 'spots' => $tr(self::SCENE_SPOTS), 'dirs' => $tr(self::SCENE_DIRS), 'max' => self::MAX_FRAMES],
            'types' => $tr(self::TYPES), 'bgs' => $tr(self::BGS), 'aligns' => $tr(self::ALIGNS), 'pads' => $tr(self::PADS), 'sources' => $tr(self::SOURCES), 'reviewSources' => $tr(self::REVIEW_SOURCES), 'afterEnd' => $tr(self::AFTER_END),
            // خيارات الخط الزمني في قسم «خطوات مرقمة» (TAS-3301)
            'tl' => ['layout' => $tr(StoreLook::STEP_LAYOUTS), 'marker' => $tr(StoreLook::STEP_MARKERS), 'shape' => $tr(StoreLook::STEP_SHAPES), 'size' => $tr(StoreLook::STEP_SIZES), 'line' => $tr(StoreLook::STEP_LINES), 'tone' => $tr(StoreLook::STEP_COLORS)],
            'icons' => collect(StoreIcons::ALL)->map(fn ($i, $k) => ['key' => $k, 'label' => __($i[1]), 'svg' => $i[2]])->values()->all(),
            'cats' => $cats->map(fn ($c) => ['id' => $c->public_id, 'name' => $c->name])->all(),
            'products' => OnlineOrderService::catalogQuery($store)->whereNull('parent_id')->orderBy('name')->limit(500)->get(['public_id', 'name'])->map(fn ($p) => ['id' => $p->public_id, 'name' => $p->name])->all(),
            'links' => $links, 'base' => $base,
            'loyalty' => (bool) self::loyalty($store), 'loyaltyAddon' => Addons::on($store->establishment, 'loyalty'),
        ];
    }

    /** أقسام القالب الجاهز بنصوص عربية وإنجليزية، وبيانات المتجر (التواصل، والولاء) حيث تلزم */
    public static function template(string $key, OnlineStore $store): array
    {
        $id = fn () => Str::lower(Str::random(8));
        $c = $store->designed()['footer']['contact'] ?? [];
        $wa = OnlineStore::waLink($c['whatsapp'] ?? null);
        $shop = ['link' => '/', 'button' => 'تسوّق الآن', 'button_en' => 'Shop now'];
        // قوالب الهبوط (TAS-2977): موعد العدّاد بعد أيام من الآن، وقسم منتجات العرض بمعرّف ثابت تشير إليه الأزرار
        $at = fn (int $days) => now('Asia/Riyadh')->addDays($days)->setTime(23, 59)->format('Y-m-d\TH:i');
        $offers = ['type' => 'products', 'id' => 'offers', 'title' => 'منتجات العرض', 'title_en' => 'On offer', 'source' => 'offers', 'limit' => 8];
        $faq = ['type' => 'faq', 'title' => 'أسئلة شائعة', 'title_en' => 'FAQ', 'items' => [
            ['q' => 'كيف أدفع؟', 'q_en' => 'How can I pay?', 'a' => 'طرق الدفع المتاحة: {طرق_الدفع}.', 'a_en' => 'Available payment methods: {payment_methods}.'], // تتحدث مع الإعداد (TAS-3771)
            ['q' => 'كيف يصلني طلبي؟', 'q_en' => 'How do I get my order?', 'a' => '{طرق_الاستلام}.', 'a_en' => '{fulfilment}.'],
            ['q' => 'هل يمكنني الإرجاع؟', 'q_en' => 'Can I return my order?', 'a' => 'نعم، حسب سياسة الإرجاع في المتجر.', 'a_en' => "Yes, according to the store's return policy."],
        ]];
        $first = in_array($key, ['launch'], true) ? OnlineOrderService::catalogQuery($store)->whereNull('parent_id')->where('price', '>', 0)->latest('id')->value('public_id') : null;
        $occ = match ($key) {
            'eid' => ['عروض العيد', 'Eid offers', 'كل عام وأنتم بخير، واختاروا هدايا العيد بأسعار خاصة.', 'Eid Mubarak — pick your Eid gifts at special prices.', ['bg' => 'accent'], 'هدايا العيد بانتظارك', 'Your Eid gifts are waiting'],
            'national_day' => ['اليوم الوطني السعودي', 'Saudi National Day', 'نحتفل معكم بيومنا الوطني بعروض خاصة.', 'We celebrate our National Day with you with special offers.', ['bg' => 'custom', 'bg_color' => '#006c35', 'color' => '#ffffff'], 'دام عزك يا وطن', 'Happy National Day'],
            default => ['عروض رمضان', 'Ramadan offers', 'رمضان كريم، وعروضنا لكم طوال الشهر.', 'Ramadan Kareem — our offers last all month.', ['bg' => 'brand'], 'رمضان كريم', 'Ramadan Kareem'],
        };
        $blocks = match ($key) {
            'loyalty' => [
                ['type' => 'hero', 'title' => 'برنامج الولاء', 'title_en' => 'Loyalty program', 'text' => 'كل ريال تنفقه يعود عليك نقاطًا تستبدلها بخصومات في مشترياتك القادمة.', 'text_en' => 'Every riyal you spend earns points you can redeem on your next orders.', 'style' => ['bg' => 'brand', 'pad' => 'lg']] + $shop,
                ['type' => 'steps', 'title' => 'كيف يعمل؟', 'title_en' => 'How it works', 'items' => [
                    ['title' => 'سجّل حسابك', 'title_en' => 'Sign up', 'text' => 'سجّل برقم جوالك عند أول طلب.', 'text_en' => 'Sign in with your mobile number on your first order.'],
                    ['title' => 'تسوّق واكسب', 'title_en' => 'Shop and earn', 'text' => 'تُضاف النقاط إلى رصيدك مع كل طلب.', 'text_en' => 'Points are added to your balance with every order.'],
                    ['title' => 'استبدل نقاطك', 'title_en' => 'Redeem', 'text' => 'استخدم رصيدك خصمًا عند الدفع.', 'text_en' => 'Use your balance as a discount at checkout.'],
                ]],
                ['type' => 'loyalty', 'title' => 'النقاط والمستويات', 'title_en' => 'Points and tiers', 'tiers' => true, 'style' => ['bg' => 'soft']],
                ['type' => 'faq', 'title' => 'أسئلة شائعة', 'title_en' => 'FAQ', 'items' => [
                    ['q' => 'هل تنتهي النقاط؟', 'q_en' => 'Do points expire?', 'a' => 'تنتهي النقاط بعد المدة المذكورة أعلاه من تاريخ كسبها.', 'a_en' => 'Points expire after the period shown above from the date they were earned.'],
                    ['q' => 'هل أكسب نقاطًا على الطلبات المرتجعة؟', 'q_en' => 'Do returned orders earn points?', 'a' => 'لا، تُلغى نقاط الجزء المرتجع من الطلب.', 'a_en' => 'No, points for the returned part of an order are cancelled.'],
                ]],
                ['type' => 'cta', 'title' => 'ابدأ بجمع نقاطك اليوم', 'title_en' => 'Start earning today', 'style' => ['bg' => 'accent']] + $shop,
            ],
            'about' => [
                ['type' => 'hero', 'title' => 'من نحن', 'title_en' => 'About us', 'text' => $store->tagline ?: 'قصتنا، وما نقدمه لعملائنا.', 'text_en' => 'Our story and what we offer our customers.', 'style' => ['bg' => 'soft', 'pad' => 'lg']],
                ['type' => 'image_text', 'title' => 'قصتنا', 'title_en' => 'Our story', 'text' => 'اكتب هنا كيف بدأ متجرك، وما الذي يميز منتجاتك.', 'text_en' => 'Tell your customers how your store started and what makes your products special.'],
                ['type' => 'stats', 'items' => [
                    ['value' => '+1000', 'label' => 'عميل سعيد', 'label_en' => 'Happy customers'],
                    ['value' => '{عدد_المنتجات}', 'value_en' => '{product_count}', 'label' => 'منتج', 'label_en' => 'Products'],
                    ['value' => '24/7', 'label' => 'دعم', 'label_en' => 'Support'],
                ], 'style' => ['bg' => 'dark', 'align' => 'center']],
                ['type' => 'features', 'title' => 'لماذا نحن؟', 'title_en' => 'Why us?', 'cols' => 3, 'items' => [
                    ['icon' => 'star', 'title' => 'جودة مضمونة', 'title_en' => 'Guaranteed quality', 'text' => 'نختار منتجاتنا بعناية.', 'text_en' => 'We choose our products carefully.'],
                    ['icon' => 'truck', 'title' => 'توصيل سريع', 'title_en' => 'Fast delivery', 'text' => 'يصلك طلبك في أسرع وقت.', 'text_en' => 'Your order arrives quickly.'],
                    ['icon' => 'heart', 'title' => 'خدمة تهتم بك', 'title_en' => 'Caring service', 'text' => 'فريقنا جاهز لمساعدتك.', 'text_en' => 'Our team is ready to help.'],
                ]],
                ['type' => 'products', 'title' => 'الأكثر مبيعًا', 'title_en' => 'Best sellers', 'source' => 'best', 'limit' => 4],
                ['type' => 'cta', 'title' => 'اكتشف منتجاتنا', 'title_en' => 'Discover our products', 'style' => ['bg' => 'brand']] + $shop,
            ],
            'contact' => [
                ['type' => 'hero', 'title' => 'تواصل معنا', 'title_en' => 'Contact us', 'text' => 'يسعدنا سماعك، واختر الطريقة الأنسب لك.', 'text_en' => 'We are happy to hear from you — pick the way that suits you.', 'style' => ['bg' => 'soft']],
                ['type' => 'features', 'cols' => 3, 'items' => array_values(array_filter([
                    $wa ? ['icon' => 'chat', 'title' => 'واتساب', 'title_en' => 'WhatsApp', 'text' => $c['whatsapp'], 'text_en' => $c['whatsapp']] : null,
                    filled($c['phone'] ?? null) ? ['icon' => 'phone', 'title' => 'الهاتف', 'title_en' => 'Phone', 'text' => $c['phone'], 'text_en' => $c['phone']] : null,
                    filled($c['email'] ?? null) ? ['icon' => 'mail', 'title' => 'البريد الإلكتروني', 'title_en' => 'Email', 'text' => $c['email'], 'text_en' => $c['email']] : null,
                    ['icon' => 'clock', 'title' => 'أوقات العمل', 'title_en' => 'Working hours', 'text' => 'من الأحد إلى الخميس، 9 صباحًا إلى 10 مساءً', 'text_en' => 'Sunday to Thursday, 9 am to 10 pm'],
                ]))],
                ['type' => 'faq', 'title' => 'أسئلة شائعة', 'title_en' => 'FAQ', 'items' => [
                    ['q' => 'كيف أدفع؟', 'q_en' => 'How can I pay?', 'a' => 'طرق الدفع المتاحة: {طرق_الدفع}.', 'a_en' => 'Available payment methods: {payment_methods}.'], // تتحدث مع الإعداد (TAS-3771)
                    ['q' => 'كيف يصلني طلبي؟', 'q_en' => 'How do I get my order?', 'a' => '{طرق_الاستلام}.', 'a_en' => '{fulfilment}.'],
                    ['q' => 'كيف أتابع طلبي؟', 'q_en' => 'How do I track my order?', 'a' => 'يصلك رابط المتابعة برسالة بعد تأكيد الطلب.', 'a_en' => 'You receive a tracking link by message once the order is confirmed.'],
                ]],
                $wa ? ['type' => 'cta', 'title' => 'نرد عليك خلال دقائق', 'title_en' => 'We reply within minutes', 'button' => 'راسلنا على واتساب', 'button_en' => 'Message us on WhatsApp', 'link' => $wa, 'style' => ['bg' => 'brand']] : null,
            ],
            'offer' => [
                ['type' => 'hero', 'title' => 'عرض لفترة محدودة', 'title_en' => 'Limited-time offer', 'text' => 'خصومات على منتجات مختارة، والعرض ينتهي قريبًا.', 'text_en' => 'Discounts on selected products — the offer ends soon.', 'button' => 'تسوّق العرض', 'button_en' => 'Shop the offer', 'link' => '#b-offers', 'style' => ['bg' => 'brand', 'pad' => 'lg']],
                ['type' => 'countdown', 'title' => 'ينتهي العرض خلال', 'title_en' => 'The offer ends in', 'ends_at' => $at(3), 'ended' => 'انتهى العرض، وتابعنا لعروض قادمة.', 'ended_en' => 'This offer has ended — stay tuned for the next one.', 'style' => ['bg' => 'dark']],
                $offers,
                ['type' => 'testimonials', 'title' => 'ماذا يقول عملاؤنا', 'title_en' => 'What our customers say', 'source' => 'reviews', 'limit' => 3, 'style' => ['bg' => 'soft']],
                $faq,
                ['type' => 'cta', 'title' => 'لا تفوّت العرض', 'title_en' => "Don't miss the offer", 'button' => 'تسوّق الآن', 'button_en' => 'Shop now', 'link' => '#b-offers', 'style' => ['bg' => 'accent']],
            ],
            'launch' => [
                ['type' => 'hero', 'title' => 'منتجنا الجديد وصل', 'title_en' => 'Our new product is here', 'text' => 'اكتب هنا جملة واحدة تلخص ما يميز منتجك الجديد.', 'text_en' => 'One sentence that sums up what makes your new product special.', 'style' => ['bg' => 'dark', 'pad' => 'lg']],
                ['type' => 'image_text', 'title' => 'صُنع ليناسبك', 'title_en' => 'Made for you', 'text' => 'احكِ قصة المنتج: لماذا صنعته، ومن أي شيء، وكيف يُستعمل.', 'text_en' => 'Tell the story: why you made it, what it is made of and how to use it.'],
                ['type' => 'features', 'title' => 'لماذا ستحبه؟', 'title_en' => "Why you'll love it", 'cols' => 3, 'items' => [
                    ['icon' => 'star', 'title' => 'جودة عالية', 'title_en' => 'High quality', 'text' => 'خامات مختارة بعناية.', 'text_en' => 'Carefully chosen materials.'],
                    ['icon' => 'truck', 'title' => 'يصلك بسرعة', 'title_en' => 'Fast delivery', 'text' => 'نشحن طلبك في اليوم نفسه.', 'text_en' => 'We ship your order the same day.'],
                    ['icon' => 'heart', 'title' => 'ضمان الرضا', 'title_en' => 'Satisfaction guaranteed', 'text' => 'إن لم يعجبك فالإرجاع سهل.', 'text_en' => "Easy returns if it's not for you."],
                ]],
                ['type' => 'testimonials', 'title' => 'أول من جرّبه', 'title_en' => 'First impressions', 'source' => 'manual', 'items' => [
                    ['text' => 'أفضل ما اشتريت هذا العام.', 'text_en' => 'The best thing I bought this year.', 'name' => 'سارة', 'name_en' => 'Sarah', 'rating' => 5],
                    ['text' => 'الجودة أعلى مما توقعت.', 'text_en' => 'Better quality than I expected.', 'name' => 'محمد', 'name_en' => 'Mohammed', 'rating' => 5],
                    ['text' => 'وصلني في يوم واحد.', 'text_en' => 'It arrived in one day.', 'name' => 'نورة', 'name_en' => 'Noura', 'rating' => 5],
                ], 'style' => ['bg' => 'soft']],
                $faq,
                ['type' => 'sticky_buy', 'text' => 'متوفر الآن', 'text_en' => 'Available now', 'product' => $first],
            ],
            'ramadan', 'eid', 'national_day' => [
                ['type' => 'hero', 'title' => $occ[0], 'title_en' => $occ[1], 'text' => $occ[2], 'text_en' => $occ[3], 'button' => 'تسوّق العروض', 'button_en' => 'Shop the offers', 'link' => '#b-offers', 'style' => $occ[4] + ['pad' => 'lg']],
                ['type' => 'countdown', 'title' => 'تنتهي العروض خلال', 'title_en' => 'Offers end in', 'ends_at' => $at(7), 'ended' => 'انتهت عروض المناسبة، وشكرًا لكم.', 'ended_en' => 'The offers have ended — thank you.', 'style' => $occ[4]],
                $offers,
                ['type' => 'products', 'title' => 'الأكثر طلبًا', 'title_en' => 'Most popular', 'source' => 'best', 'limit' => 4],
                ['type' => 'cta', 'title' => $occ[5], 'title_en' => $occ[6]] + $shop + ['style' => ['bg' => 'soft']],
            ],
            'leads' => [
                ['type' => 'hero', 'title' => 'كن أول من يعرف', 'title_en' => 'Be the first to know', 'text' => 'اشترك برقم جوالك لتصلك عروضنا الحصرية والمنتجات الجديدة قبل الجميع.', 'text_en' => 'Subscribe with your mobile number to get exclusive offers and new products before anyone else.', 'style' => ['bg' => 'soft', 'pad' => 'lg']],
                ['type' => 'features', 'cols' => 3, 'items' => [
                    ['icon' => 'gift', 'title' => 'عروض حصرية', 'title_en' => 'Exclusive offers', 'text' => 'خصومات للمشتركين فقط.', 'text_en' => 'Discounts for subscribers only.'],
                    ['icon' => 'star', 'title' => 'الجديد أولًا', 'title_en' => 'New arrivals first', 'text' => 'تعرف على المنتجات قبل إطلاقها.', 'text_en' => 'Hear about products before launch.'],
                    ['icon' => 'chat', 'title' => 'رسائل قليلة', 'title_en' => 'Few messages', 'text' => 'نرسل المهم فقط على واتساب.', 'text_en' => 'Only what matters, on WhatsApp.'],
                ]],
                ['type' => 'subscribe', 'title' => 'اشترك الآن', 'title_en' => 'Subscribe now', 'text' => 'اكتب رقم جوالك، ويمكنك إلغاء الاشتراك متى شئت.', 'text_en' => 'Enter your mobile number — you can unsubscribe at any time.', 'style' => ['bg' => 'brand']],
                ['type' => 'faq', 'title' => 'أسئلة شائعة', 'title_en' => 'FAQ', 'items' => [
                    ['q' => 'كم رسالة ستصلني؟', 'q_en' => 'How many messages will I get?', 'a' => 'رسائل قليلة بالعروض المهمة فقط.', 'a_en' => 'A few messages with the important offers only.'],
                    ['q' => 'كيف ألغي الاشتراك؟', 'q_en' => 'How do I unsubscribe?', 'a' => 'راسلنا في أي وقت ونلغيه فورًا.', 'a_en' => 'Message us at any time and we will remove you right away.'],
                ]],
            ],
            default => [['type' => 'rich', 'title' => null, 'text' => null]],
        };

        return self::normalize(array_values(array_filter($blocks)));
    }
}
