<?php

namespace App\Platform;

use App\Models\Activity;
use App\Support\ActivityCatalog;

/**
 * مستشار الإعداد في التسجيل (طلب حسن 03/12، #14): يقرأ وصف المالك لنشاطه ويعيد خطة إعداد كاملة لا مجرد نشاط:
 * النشاط والأنشطة القريبة، وطريقة العمل (محل أو سحابي)، وما فهمه من الوصف (منزلي، حسب الطلب، توصيل…) مع الكلمة
 * التي دلّت عليه، وما سيجهّزه (الإضافات، والتصنيفات من منتجات الوصف، ومجموعات الخيارات مثل ساخن/مفرزن).
 * المطابقة على كلمات كاملة (لا أجزاء كلمات: «أبيع» لا تطابق «بيع»)، مع حذف «ال» و«و» من أول الكلمة.
 */
class SetupAdvisor
{
    /** كلمات عامة في أسماء الأنشطة لا تدل على نشاط بعينه */
    private const GENERIC = ['shop', 'store', 'general', 'product', 'service', 'supply', 'supplie', 'sale', 'other', 'and', 'equipment', 'tool', 'material', 'trading', 'center', 'centre'];

    /** كلمات عامة عربية */
    private const GENERIC_AR = ['بيع', 'محل', 'محلات', 'متجر', 'مستلزمات', 'خدمات', 'خدمه', 'عام', 'عامه', 'منتجات', 'تجاره', 'اخري', 'مواد', 'وخدمات', 'معدات', 'ادوات'];

    /** مرادفات يكتبها المالك ولا تطابق اسم النشاط حرفيًا (كلمة أو عبارة) */
    private const SYNONYMS = [
        'cafe' => ['كوفي', 'كافيه', 'قهوه', 'قهوه مختصه', 'coffee', 'cafe'],
        'restaurant' => ['مطعم', 'restaurant'],
        'fast_food' => ['برجر', 'برغر', 'burger', 'بروستد', 'سندويتشات'],
        'grill' => ['مشاوي', 'مندي', 'مظبي'],
        'shawarma' => ['شاورما'],
        'pizza' => ['بيتزا', 'pizza'],
        'bakery' => ['مخبوزات', 'فطاير', 'فطائر', 'خبز', 'معجنات', 'bakery'],
        'sweets' => ['حلا', 'حلي', 'حلويات', 'كيك', 'كوكيز', 'براونيز', 'كب كيك', 'تشيز كيك', 'دونات', 'معمول', 'كنافه', 'بسبوسه', 'شوكولاته', 'شوكولا', 'تارت', 'cookies', 'cookie', 'brownies', 'desserts', 'sweets', 'cake'],
        'ice_cream' => ['ايس كريم', 'ايسكريم', 'جيلاتو', 'بوظه'],
        'juice' => ['عصير', 'عصاير', 'عصائر', 'juice'],
        'catering' => ['ولائم', 'بوفيه', 'بوفيهات', 'تموين'],
        'supermarket' => ['سوبرماركت', 'سوبر ماركت', 'هايبر'],
        'mobiles' => ['جوال', 'جوالات', 'موبايل', 'phones', 'mobile'],
        'electronics' => ['electronics', 'الكترونيات'],
        'clothing' => ['ملابس', 'ازياء', 'fashion', 'clothes'],
        'abayas' => ['عبايه', 'عبايات', 'abaya'],
        'menswear' => ['ثياب رجاليه', 'شماغ', 'اشمغه'],
        'tailoring' => ['خياط', 'خياطه', 'تفصيل', 'ثياب', 'tailor'],
        'perfumes' => ['عطر', 'عطور', 'perfume'],
        'oud' => ['بخور', 'دهن عود', 'عود'],
        'pharmacy' => ['صيدليه', 'ادويه', 'pharmacy'],
        'barber' => ['حلاق', 'حلاقه', 'barber'],
        'salon' => ['مشغل نسائي', 'كوافير', 'salon'],
        'flowers' => ['ورد', 'زهور', 'flowers'],
        'jewelry' => ['ذهب', 'مجوهرات', 'jewelry'],
        'auto_parts' => ['قطع غيار', 'spare parts'],
        'laundry' => ['غسيل ملابس', 'مغسله', 'laundry'],
        'stationery' => ['قرطاسيه', 'مكتبه'],
        'furniture' => ['اثاث', 'furniture'],
        'pets' => ['قطط', 'حيوانات', 'pets'],
        'toys_gifts' => ['العاب', 'هدايا', 'toys', 'gifts'],
        'equipment_rental' => ['تاجير معدات', 'rental'],
        'building' => ['مواد بناء', 'building materials'],
        'tires' => ['كفرات', 'tyres', 'tyre', 'tires', 'tire', 'batteries', 'battery'],
        'grocery' => ['بقاله', 'دكان', 'تموينات', 'grocery', 'groceries', 'mini market', 'minimarket'],
    ];

    /** منتجات يذكرها المالك ← تصنيف بالاسم نفسه (العربي والإنجليزي) */
    private const PRODUCTS = [
        'كوكيز' => ['الكوكيز', 'Cookies'], 'cookies' => ['الكوكيز', 'Cookies'], 'cookie' => ['الكوكيز', 'Cookies'],
        'براونيز' => ['البراونيز', 'Brownies'], 'brownies' => ['البراونيز', 'Brownies'],
        'كب كيك' => ['الكب كيك', 'Cupcakes'], 'تشيز كيك' => ['التشيز كيك', 'Cheesecake'], 'كيك' => ['الكيك', 'Cakes'],
        'دونات' => ['الدونات', 'Donuts'], 'معمول' => ['المعمول', "Ma'amoul"], 'كنافه' => ['الكنافة', 'Kunafa'],
        'بسبوسه' => ['البسبوسة', 'Basbousa'], 'تارت' => ['التارت', 'Tarts'], 'شوكولاته' => ['الشوكولاتة', 'Chocolate'],
        'كرواسون' => ['الكرواسون', 'Croissants'], 'فطاير' => ['الفطائر', 'Pastries'], 'فطائر' => ['الفطائر', 'Pastries'], 'معجنات' => ['المعجنات', 'Pastries'],
        'قهوه' => ['القهوة', 'Coffee'], 'عصير' => ['العصائر', 'Juices'], 'عصاير' => ['العصائر', 'Juices'], 'عصائر' => ['العصائر', 'Juices'],
        'برجر' => ['البرجر', 'Burgers'], 'برغر' => ['البرجر', 'Burgers'], 'بيتزا' => ['البيتزا', 'Pizza'], 'شاورما' => ['الشاورما', 'Shawarma'],
        'عطور' => ['العطور', 'Perfumes'], 'عطر' => ['العطور', 'Perfumes'], 'بخور' => ['البخور', 'Incense'], 'دهن عود' => ['دهن العود', 'Oud oil'],
        'عبايات' => ['العبايات', 'Abayas'], 'عبايه' => ['العبايات', 'Abayas'], 'ورد' => ['الورد', 'Flowers'],
        'اكسسوارات' => ['الإكسسوارات', 'Accessories'], 'شنط' => ['الشنط', 'Bags'], 'جلابيات' => ['الجلابيات', 'Jalabiyas'],
    ];

    /** أبعاد الخيارات: إذا ذكر الوصف قيمتين من البعد نفسه صارت مجموعة خيارات للأصناف */
    private const OPTIONS = [
        'serve' => [['طريقة التقديم', 'Serving'], [
            'ساخن' => ['ساخن', 'Hot'], 'حار' => ['ساخن', 'Hot'], 'دافي' => ['ساخن', 'Hot'], 'hot' => ['ساخن', 'Hot'],
            'مفرزن' => ['مفرزن', 'Frozen'], 'مجمد' => ['مفرزن', 'Frozen'], 'فروزن' => ['مفرزن', 'Frozen'], 'frozen' => ['مفرزن', 'Frozen'],
            'بارد' => ['بارد', 'Cold'], 'cold' => ['بارد', 'Cold'],
        ]],
        'size' => [['الحجم', 'Size'], [
            'صغير' => ['صغير', 'Small'], 'وسط' => ['وسط', 'Medium'], 'متوسط' => ['وسط', 'Medium'], 'كبير' => ['كبير', 'Large'],
            'small' => ['صغير', 'Small'], 'medium' => ['وسط', 'Medium'], 'large' => ['كبير', 'Large'],
        ]],
    ];

    /** ملامح طريقة العمل: المفتاح ← العبارات (مطبّعة) */
    private const TRAITS = [
        'home' => ['بيتي', 'منزلي', 'البيت', 'المنزل', 'بيت', 'منزل', 'اسره منتجه', 'اسر منتجه', 'مشروع منزلي', 'homemade', 'home made', 'from home'],
        'online' => ['اونلاين', 'الكتروني', 'متجر الكتروني', 'انستقرام', 'انستغرام', 'سناب', 'تيك توك', 'واتساب', 'online', 'instagram'],
        'no_shop' => ['بدون محل', 'بلا محل', 'ما عندي محل', 'ليس لدي محل', 'لا يوجد محل', 'سحابي'],
        'order' => ['حسب الطلب', 'على الطلب', 'بالطلب', 'طلب مسبق', 'طلبات مسبقه', 'بالحجز', 'حجز مسبق', 'made to order', 'pre order', 'preorder'],
        'delivery' => ['توصيل', 'اوصل', 'نوصل', 'delivery'],
        'pickup' => ['استلام', 'تستلم', 'pickup'],
        'wholesale' => ['جمله', 'بالجمله', 'wholesale'],
        'events' => ['مناسبات', 'حفلات', 'اعراس', 'افراح', 'events'],
    ];

    /** @var list<string> */
    private array $words = [];

    /** @var list<list<string>> صيغ كل كلمة: كما هي، وبلا «و»، وبلا «ال» */
    private array $forms = [];

    public static function analyze(string $text): array
    {
        return (new self)->run($text);
    }

    private function run(string $text): array
    {
        $this->words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $this->forms = array_map(function ($w) {
            $n = self::normalize($w);
            $f = [$n];
            foreach (['/^و(?=..)/u', '/^(و|ف)?(بال|كال|فال|لل|ال)(?=...)/u'] as $re) {
                $f[] = preg_replace($re, '', end($f));
            }

            if (preg_match('/^[a-z]{4,}$/', $n)) {
                $f[] = self::singular($n); // الوصف الإنجليزي: tyres ← tyre، batteries ← battery
            }

            return array_values(array_unique($f));
        }, $this->words);

        $kinds = $this->kinds();
        $top = array_key_first($kinds);
        $traits = [];
        foreach (self::TRAITS as $key => $phrases) {
            if (($hit = $this->find($phrases)) !== null) {
                $traits[$key] = $hit;
            }
        }
        $mode = $top ? ActivityCatalog::modeOf($top) : ($this->find(['مطعم', 'مقهي', 'كافيه', 'وجبات', 'اكل', 'طعام', 'restaurant', 'cafe', 'food']) !== null ? 'restaurant' : 'retail');
        $kind = $top ?? Activity::defaultKind($mode);
        $cloud = isset($traits['home']) || isset($traits['no_shop']) || (isset($traits['online']) && ! $this->find(['محل', 'فرع', 'معرض']));

        $categories = [];
        foreach (self::PRODUCTS as $phrase => [$ar, $en]) {
            if ($this->find([$phrase]) !== null) {
                $categories[$ar] = ['name' => $ar, 'name_en' => $en];
            }
        }
        $options = [];
        foreach (self::OPTIONS as [[$name, $nameEn], $values]) {
            $found = [];
            foreach ($values as $phrase => [$ar, $en]) {
                if ($this->find([$phrase]) !== null) {
                    $found[$ar] = ['name' => $ar, 'name_en' => $en];
                }
            }
            if (count($found) >= 2) {
                $options[] = ['name' => $name, 'name_en' => $nameEn, 'options' => array_values($found)];
            }
        }

        $addons = [];
        if (isset($traits['order']) || isset($traits['events'])) {
            $addons[] = 'deposits';
        }
        if ($cloud || isset($traits['delivery']) || isset($traits['pickup']) || isset($traits['online'])) {
            $addons[] = 'online_store';
        }
        if (isset($traits['wholesale'])) {
            $addons[] = 'price_lists';
        }

        return [
            'mode' => $mode,
            'kind' => $kind,
            'kinds' => array_map(fn ($k) => ['kind' => $k, 'mode' => ActivityCatalog::modeOf($k), 'label' => __(Activity::kindLabel($k))], array_keys($kinds)),
            'site' => $cloud ? 'cloud' : 'store',
            // «أين تبيع؟» (TAS-3866): المشروع المنزلي «من البيت» بمنيو إلكتروني، وغيره بلا محل «عبر الإنترنت»
            'sells' => isset($traits['home']) ? 'home' : ($cloud ? 'online' : 'shop'),
            'matched' => $top !== null,
            'traits' => $traits,
            'categories' => array_values($categories),
            'options' => $options,
            'addons' => $addons,
            'plan' => $this->plan($mode, $kind, $top !== null, $cloud, $traits, array_values($categories), $options),
        ];
    }

    /** أفضل الأنشطة: الأول، ومعه ما لا يقل عن نصف نقاطه (بحد ثلاثة) */
    private function kinds(): array
    {
        $scores = [];
        foreach (ActivityCatalog::SECTORS as $sector) {
            foreach ($sector['kinds'] as $kind => $def) {
                $score = 0;
                $label = trim(preg_replace('/[()]/u', ' ', $def[0]));
                if ($this->find([self::normalize($label)]) !== null) {
                    $score += 6;
                }
                foreach (preg_split('/\s+/u', self::normalize($label)) as $w) {
                    $w = preg_replace('/^(و|ال)(?=...)/u', '', $w);
                    if (mb_strlen($w) >= 3 && ! in_array($w, self::GENERIC_AR, true) && $this->find([$w]) !== null) {
                        $score += 2;
                    }
                }
                // اسم النشاط بالإنجليزية (الوصف قد يُكتب بها: «I sell perfumes»، «grocery store»)
                $en = self::normalize(trim(preg_replace('/[()&,]/u', ' ', __($def[0], [], 'en'))));
                if ($en !== self::normalize($label) && $this->find([$en]) !== null) {
                    $score += 6;
                }
                foreach (preg_split('/\s+/u', $en) as $w) {
                    if (preg_match('/^[a-z]{3,}$/', $w) && ! in_array(self::singular($w), self::GENERIC, true) && $this->find([self::singular($w)]) !== null) {
                        $score += 2;
                    }
                }
                foreach ($def[1] ?? [] as $cat) {
                    foreach (preg_split('/\s+/u', self::normalize($cat)) as $w) {
                        $w = preg_replace('/^(و|ال)(?=...)/u', '', $w);
                        if (mb_strlen($w) >= 4 && ! in_array($w, self::GENERIC_AR, true) && $this->find([$w]) !== null) {
                            $score += 1;
                        }
                    }
                }
                // المرادف الذي هو كلمة من اسم النشاط لا يُحسب مرتين (فيتقدم الاسم الأخص: «ملابس أطفال» على «ملابس»)
                $own = array_map(fn ($w) => preg_replace('/^(و|ال)(?=...)/u', '', $w), preg_split('/\s+/u', self::normalize($label)));
                foreach (self::SYNONYMS[$kind] ?? [] as $syn) {
                    if (! in_array(self::normalize($syn), $own, true) && $this->find([$syn]) !== null) {
                        $score += 5;
                    }
                }
                if ($score > 0) {
                    $scores[$kind] = $score;
                }
            }
        }
        arsort($scores);
        $best = reset($scores) ?: 0;

        return array_slice(array_filter($scores, fn ($s) => $s * 2 >= $best), 0, 3, true);
    }

    /** الخطة المعروضة: ما سنجهّزه ولماذا (الكلمة التي دلّت عليه من الوصف) */
    private function plan(string $mode, string $kind, bool $matched, bool $cloud, array $traits, array $categories, array $options): array
    {
        $plan = [];
        if ($matched) {
            $plan[] = ['title' => __('النشاط: :kind', ['kind' => __(Activity::kindLabel($kind))]),
                'detail' => match (true) { // بلا محل لا ذكر لشاشة البيع ونقطة البيع (TAS-3922)
                    $mode === 'restaurant' => $cloud ? __('أصناف بالتصنيفات، وتذاكر المطبخ.') : __('شاشة بيع باللمس بالتصنيفات، وتذاكر المطبخ.'),
                    default => $cloud ? __('أصناف بالباركود والمخزون.') : __('نقطة بيع بالباركود والمخزون.'),
                }];
        }
        if ($cloud) {
            $why = $traits['home'] ?? $traits['no_shop'] ?? $traits['online'] ?? null;
            $plan[] = ['title' => __('متجر سحابي بلا محل'), 'detail' => ($mode === 'restaurant' ? __('بلا طاولات: البيع سفري واستلام وتوصيل.') : __('فواتيرك بعنوان المنشأة.')), 'why' => $why];
        }
        if (isset($traits['order']) || isset($traits['events'])) {
            $plan[] = ['title' => __('الطلب المسبق بعربون'), 'detail' => __('تستلم عربونًا عند الطلب ويُخصم من الفاتورة عند التسليم.'), 'why' => $traits['order'] ?? $traits['events']];
        }
        if ($cloud || isset($traits['delivery']) || isset($traits['pickup']) || isset($traits['online'])) {
            $plan[] = ['title' => __('متجر إلكتروني للطلب'), 'detail' => __('رابط تشاركه مع عملائك، والطلبات استلامًا أو توصيلًا تصلك بحالاتها.'), 'why' => $traits['delivery'] ?? $traits['pickup'] ?? $traits['online'] ?? $traits['home'] ?? $traits['no_shop'] ?? null];
        }
        if (isset($traits['wholesale'])) {
            $plan[] = ['title' => __('أسعار الجملة'), 'detail' => __('قائمة سعر لعملاء الجملة.'), 'why' => $traits['wholesale']];
        }
        if ($mode === 'restaurant') {
            foreach ($options as $o) {
                $plan[] = ['title' => __('خيار «:name» للأصناف', ['name' => __($o['name'])]), 'detail' => implode(' · ', array_map(fn ($v) => __($v['name']), $o['options'])), 'why' => null];
            }
        }
        if ($categories) {
            $plan[] = ['key' => 'categories', 'title' => __('التصنيفات'), 'detail' => implode(' · ', array_map(fn ($c) => app()->getLocale() === 'en' ? $c['name_en'] : $c['name'], $categories))];
        }

        return $plan;
    }

    /** أول عبارة من القائمة تظهر في الوصف (كلمات متتالية كاملة) ← نصها كما كتبه المالك */
    private function find(array $phrases): ?string
    {
        foreach ($phrases as $phrase) {
            $parts = preg_split('/\s+/u', self::normalize(trim($phrase)));
            $n = count($parts);
            for ($i = 0; $i + $n <= count($this->forms); $i++) {
                $ok = true;
                foreach ($parts as $j => $p) {
                    if (! in_array($p, $this->forms[$i + $j], true)) {
                        $ok = false;
                        break;
                    }
                }
                if ($ok) {
                    return implode(' ', array_slice($this->words, $i, $n));
                }
            }
        }

        return null;
    }

    /** مفرد الكلمة الإنجليزية للمطابقة (batteries ← battery، perfumes ← perfume، glass ← glass) */
    private static function singular(string $w): string
    {
        return match (true) {
            str_ends_with($w, 'ies') && strlen($w) > 4 => substr($w, 0, -3).'y',
            str_ends_with($w, 'ss') || ! str_ends_with($w, 's') || strlen($w) < 4 => $w,
            default => substr($w, 0, -1),
        };
    }

    /** توحيد الهمزات والتاء المربوطة والياء والتشكيل للمطابقة */
    public static function normalize(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $s);
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي']);

        return preg_replace('/\s+/u', ' ', $s);
    }
}
