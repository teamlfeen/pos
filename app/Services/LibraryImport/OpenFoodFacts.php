<?php

namespace App\Services\LibraryImport;

use App\Models\ProductLibrary;
use App\Models\ProductLibraryItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * استيراد المنتجات الاستهلاكية المتداولة في السعودية من Open Food Facts (TAS-2983، ترخيص ODbL).
 *
 * المصدر search.openfoodfacts.org يعيد 10 آلاف نتيجة على الأكثر لكل استعلام، فيُقسَّم البحث ببادئة الباركود
 * (0…9، وكل بادئة تتجاوز الحد تُقسَّم إلى عشر بادئات أطول). التقدّم محفوظ في product_libraries.sync بعد كل صفحة،
 * فيُستأنف من حيث توقف. الصنف الموجود (بالباركود) يُحدَّث اسمه وحجمه وصورته دون سعره، والباركود الموجود
 * في مكتبة أخرى (مكتبات المنصة المسعّرة) لا يتكرر. لا أسعار في المصدر: السعر 0 ويكتب التاجر سعره عند الإضافة.
 */
class OpenFoodFacts
{
    public const KEY = 'off-sa';

    public const ENDPOINT = 'https://search.openfoodfacts.org/search';

    public const LICENSE_URL = 'https://world.openfoodfacts.org/terms-of-use';

    private const PAGE_SIZE = 100;

    private const MAX_WINDOW = 10000;

    private const FIELDS = 'code,product_name,product_name_ar,product_name_en,generic_name_ar,brands,product_quantity,product_quantity_unit,image_front_url,image_front_small_url';

    /** التصنيف من كلمات الاسم (الفهرس لا يعيد تصنيفات المصدر): الأدق أولًا */
    public const CATEGORIES = [
        ['أطفال', 'Baby', ['حليب اطفال', 'حفاض', 'حفايض', 'بامبرز', 'رضع', 'baby', 'infant', 'diaper', 'nappy', 'pampers']],
        ['مجمدات', 'Frozen', ['مجمد', 'ايس كريم', 'ايسكريم', 'مثلجات', 'frozen', 'ice cream']],
        ['عناية شخصية', 'Personal care', ['شامبو', 'بلسم', 'معجون اسنان', 'فرشاه اسنان', 'مزيل عرق', 'مزيل العرق', 'لوشن', 'غسول', 'صابون', 'shampoo', 'conditioner', 'toothpaste', 'toothbrush', 'deodorant', 'lotion', 'soap', 'body wash', 'shower', 'حلاقه', 'عطر', 'مرطب', 'واقي شمس', 'فوط', 'shaving', 'razor', 'perfume', 'moisturizer', 'sunscreen', 'pads', 'gel', 'rexona', 'nivea', 'dove', 'colgate', 'signal', 'pantene', 'johnson', 'gillette', 'vaseline', 'sensodyne', 'listerine']],
        ['منظفات', 'Cleaning', ['منظف', 'مسحوق غسيل', 'سائل غسيل', 'كلور', 'معطر', 'مناديل', 'detergent', 'cleaner', 'bleach', 'dishwash', 'softener', 'tissue', 'wipes', 'فيري', 'تايد', 'اريال', 'ديتول', 'كلوركس', 'اسفنج', 'اكياس', 'tide', 'ariel', 'persil', 'fairy', 'clorox', 'dettol', 'harpic', 'omo', 'sponge', 'bags']],
        ['ألبان وأجبان', 'Dairy & cheese', ['حليب', 'لبن', 'زبادي', 'لبنه', 'جبن', 'قشطه', 'زبده', 'milk', 'laban', 'labneh', 'yogurt', 'yoghurt', 'cheese', 'cream', 'butter']],
        ['لحوم ودواجن', 'Meat & poultry', ['دجاج', 'لحم', 'نقانق', 'برجر', 'مرتديلا', 'chicken', 'beef', 'meat', 'sausage', 'burger', 'mortadella', 'شاورما', 'كبده', 'ناجتس', 'سمك', 'روبيان', 'سردين', 'ديك رومي', 'kebab', 'nuggets', 'salami', 'turkey', 'fish', 'shrimp', 'sardine']],
        ['مخبوزات', 'Bakery', ['خبز', 'توست', 'صامولي', 'كرواسون', 'bread', 'toast', 'croissant', 'bun']],
        ['وجبات خفيفة وحلويات', 'Snacks & sweets', ['شيبس', 'بسكويت', 'شوكولا', 'كيك', 'حلاوه', 'وافل', 'مكسرات', 'حلوي', 'علك', 'chips', 'crisps', 'biscuit', 'cookie', 'chocolate', 'wafer', 'candy', 'cake', 'nuts', 'gum', 'snack', 'شوكل', 'بوب كورن', 'جيلي', 'مارشملو', 'bar', 'ulker', 'lotus', 'oreo', 'kitkat', 'galaxy', 'snickers', 'twix', 'pringles', 'lays', 'doritos', 'cheetos', 'popcorn', 'jelly', 'marshmallow', 'toffee', 'pretzel', 'cracker']],
        ['مشروبات', 'Beverages', ['عصير', 'مياه', 'ماء', 'مشروب', 'كولا', 'شاي', 'قهوه', 'نسكافيه', 'juice', 'water', 'drink', 'cola', 'soda', 'tea', 'coffee', 'nectar', 'energy', 'بيبسي', 'سفن اب', 'ميرندا', 'لبتون', 'icetea', 'ice tea', 'perrier', 'pepsi', '7up', 'sprite', 'fanta', 'mirinda', 'red bull', 'redbull', 'lipton', 'nescafe', 'espresso', 'latte', 'cappuccino', 'lemonade', 'smoothie']],
        ['مواد غذائية', 'Food staples', ['ارز', 'رز', 'سكر', 'طحين', 'دقيق', 'زيت', 'معكرونه', 'مكرونه', 'باستا', 'عدس', 'فول', 'حمص', 'تونه', 'صلصه', 'كاتشب', 'بهار', 'ملح', 'عسل', 'تمر', 'مربي', 'شوفان', 'كورن فليكس',
            'rice', 'sugar', 'flour', 'oil', 'pasta', 'spaghetti', 'macaroni', 'beans', 'chickpea', 'lentil', 'tuna', 'sauce', 'ketchup', 'spice', 'salt', 'honey', 'dates', 'jam', 'oats', 'cereal', 'cornflakes', 'اندومي', 'نودلز', 'خل', 'مايونيز', 'خردل', 'زيتون', 'ذره', 'بازلاء', 'شوربه', 'خميره', 'نشا', 'مخلل', 'زعتر', 'طحينه', 'كمون', 'فلفل', 'كركم', 'هيل', 'قرفه', 'برغل', 'فريكه', 'كزبره', 'يانسون',
            'penne', 'fusilli', 'casarecce', 'noodle', 'indomie', 'vinegar', 'mayonnaise', 'mustard', 'olive', 'corn', 'peas', 'tomato', 'soup', 'yeast', 'starch', 'crumbs', 'pickle', 'thyme', 'tahini', 'peanut', 'cumin', 'pepper', 'turmeric', 'cardamom', 'cinnamon', 'bulgur', 'quinoa', 'lentils', 'coconut']],
    ];

    public const OTHER = ['منتجات متنوعة', 'Miscellaneous'];

    /** المكتبة (تُنشأ أول مرة): لكل أنشطة البيع بالتجزئة الغذائية، ويُقترح صنفها بمسح باركوده في كل متجر */
    public function library(): ProductLibrary
    {
        return ProductLibrary::query()->firstOrCreate(['key' => self::KEY], [
            'name' => 'المنتجات الاستهلاكية في السعودية', 'name_en' => 'Consumer products in Saudi Arabia',
            'description' => 'من Open Food Facts بترخيص ODbL: الأغذية والمشروبات والعناية والمنظفات بالباركود والصور',
            'kinds' => ['general', 'minimarket', 'grocery', 'supermarket', 'wholesale', 'one_price', 'pharmacy'],
            'is_active' => true, 'source' => 'openfoodfacts', 'barcode_lookup' => true,
        ]);
    }

    /**
     * يستورد حتى $pages صفحة (100 صنف لكل صفحة) ويحفظ التقدّم بعد كل صفحة.
     * يعيد حالة الاستيراد: done = اكتملت الدورة (ويبدأ التشغيل التالي دورة تحديث جديدة).
     */
    public function run(int $pages = 50): array
    {
        $library = $this->library();
        $state = (array) $library->sync + ['queue' => null, 'page' => 1, 'count' => null, 'added' => 0, 'updated' => 0, 'skipped' => 0];
        if (empty($state['queue'])) {
            $state = ['queue' => array_map('strval', range(0, 9)), 'page' => 1, 'count' => null, 'added' => 0, 'updated' => 0, 'skipped' => 0, 'started_at' => now()->toIso8601String()];
        }
        unset($state['error']);

        for ($i = 0; $i < $pages && $state['queue']; $i++) {
            $prefix = $state['queue'][0];
            $data = $this->fetch($prefix, (int) $state['page']);
            $count = (int) ($data['count'] ?? 0);
            if ($state['page'] === 1 && $count >= self::MAX_WINDOW && strlen($prefix) < 13) {
                array_splice($state['queue'], 0, 1, array_map(fn ($d) => $prefix.$d, range(0, 9)));
                $this->save($library, $state);

                continue;
            }
            [$a, $u, $s] = $this->store($library, (array) ($data['hits'] ?? []));
            $state['added'] += $a;
            $state['updated'] += $u;
            $state['skipped'] += $s;
            if ($state['page'] * self::PAGE_SIZE >= min($count, self::MAX_WINDOW) || empty($data['hits'])) {
                array_shift($state['queue']);
                $state['page'] = 1;
            } else {
                $state['page']++;
            }
            $this->save($library, $state);
        }

        $done = ! $state['queue'];
        if ($done) {
            $library->forceFill(['synced_at' => now(), 'sync' => ['last' => array_intersect_key($state, array_flip(['added', 'updated', 'skipped', 'started_at']))]])->save();
        }

        return ['done' => $done, 'library' => $library->id, 'items' => $library->items()->count()] + array_intersect_key($state, array_flip(['added', 'updated', 'skipped', 'queue', 'page']));
    }

    /** يحفظ سبب التوقف في حالة الاستيراد لتعرضه لوحة المنصة */
    public function fail(string $message): void
    {
        $library = $this->library();
        $library->forceFill(['sync' => ['error' => mb_substr($message, 0, 300), 'error_at' => now()->toIso8601String()] + (array) $library->sync])->save();
    }

    private function fetch(string $prefix, int $page): array
    {
        $res = Http::timeout(30)->connectTimeout(10)->retry(3, 2000, throw: false)->withUserAgent('SabeelPOS/1.0')->acceptJson()
            ->get(self::ENDPOINT, ['q' => 'countries:"en:saudi-arabia" AND code:'.$prefix.'*', 'page' => $page, 'page_size' => self::PAGE_SIZE, 'fields' => self::FIELDS]);
        if (! $res->successful() || ! is_array($res->json('hits'))) {
            throw new RuntimeException('Open Food Facts: HTTP '.$res->status().' ('.$prefix.'*, page '.$page.')');
        }

        return $res->json();
    }

    private function save(ProductLibrary $library, array $state): void
    {
        $library->forceFill(['sync' => $state])->save();
    }

    /** @return array{int, int, int} أُضيف، حُدِّث، تُخطّي */
    private function store(ProductLibrary $library, array $hits): array
    {
        $rows = collect($hits)->map(fn ($h) => self::map((array) $h))->filter()->keyBy('barcode');
        $skipped = count($hits) - $rows->count();
        if ($rows->isEmpty()) {
            return [0, 0, $skipped];
        }
        $codes = $rows->keys()->all();
        $elsewhere = ProductLibraryItem::query()->where('product_library_id', '!=', $library->id)->whereIn('barcode', $codes)->pluck('barcode')->flip();
        $existing = ProductLibraryItem::query()->where('product_library_id', $library->id)->whereIn('barcode', $codes)->get()->keyBy('barcode');
        [$added, $updated, $now, $insert] = [0, 0, now(), []];

        DB::transaction(function () use ($rows, $elsewhere, $existing, $library, $now, &$insert, &$added, &$updated, &$skipped) {
            foreach ($rows as $code => $row) {
                if ($elsewhere->has($code)) {
                    $skipped++;
                } elseif ($item = $existing->get($code)) {
                    $item->fill($row);
                    if ($item->isDirty()) {
                        $item->save();
                        $updated++;
                    }
                } else {
                    $row['search'] = ProductLibraryItem::fold(implode(' ', [$row['name'], $row['name_en'], $row['brand'], $row['category'], $row['category_en']]));
                    $insert[] = $row + ['product_library_id' => $library->id, 'unit' => 'pcs', 'price' => 0, 'adopted' => 0, 'created_at' => $now, 'updated_at' => $now];
                    $added++;
                }
            }
            if ($insert) {
                ProductLibraryItem::query()->insert($insert);
            }
        });

        return [$added, $updated, $skipped];
    }

    /** صنف المصدر بشكل المكتبة، أو null إن لم يكن له باركود صالح أو اسم */
    public static function map(array $h): ?array
    {
        $code = preg_replace('/\D/', '', (string) ($h['code'] ?? ''));
        if (strlen($code) < 8 || strlen($code) > 14 || ltrim($code, '0') === '') {
            return null;
        }
        // ضجيج المصدر: السعرات المنسوخة من الملصق («في 30 غرام 70 سعرة حرارية») والباركود في أول الاسم
        $clean = fn ($n) => trim(preg_replace(['/\s+(?:في|لكل)\s+(?:\S+\s+){0,4}سعر[ةه]\s+حراري[ةه].*$/u', '/^'.$code.'\s*/'], '', trim(preg_replace('/\s+/u', ' ', strip_tags((string) $n)))));
        $names = array_map($clean, [$h['product_name_ar'] ?? '', $h['product_name'] ?? '', $h['product_name_en'] ?? '', $h['generic_name_ar'] ?? '']);
        $ar = collect($names)->first(fn ($n) => preg_match('/\p{Arabic}/u', $n) && mb_strlen($n) >= 2);
        $en = collect($names)->first(fn ($n) => ! preg_match('/\p{Arabic}/u', $n) && preg_match('/\p{Latin}{2}/u', $n));
        if (! $ar && ! $en) {
            return null;
        }
        $brand = collect((array) ($h['brands'] ?? []))->map(fn ($b) => trim(preg_replace('/^[a-z]{2}:/', '', (string) $b)))
            ->first(fn ($b) => $b !== '' && mb_strlen($b) <= 60 && ! preg_match('/\d|سعر|ريال|price|sar\b/iu', $b));
        [$amount, $unit] = self::size($h['product_quantity'] ?? null, (string) ($h['product_quantity_unit'] ?? ''));
        $label = fn (string $name, bool $arabic) => mb_substr(trim(implode(' ', array_filter([
            $brand && preg_match('/\p{Arabic}/u', $brand) === (int) $arabic && ! str_contains(ProductLibraryItem::fold($name), ProductLibraryItem::fold($brand)) ? $brand : null,
            $name,
            $amount && ! preg_match('/\d/u', $name) ? self::sizeText($amount, $unit, $arabic) : null,
        ]))), 0, 255);
        [$cat, $catEn] = self::category(implode(' ', [$ar, $en]));
        $image = collect([$h['image_front_url'] ?? null, $h['image_front_small_url'] ?? null])->first(fn ($u) => is_string($u) && str_starts_with($u, 'https://images.openfoodfacts.org/') && strlen($u) <= 500);

        return [
            'barcode' => $code, 'name' => $label($ar ?: $en, (bool) $ar), 'name_en' => $en ? $label($en, false) : null, 'brand' => $brand ? mb_substr($brand, 0, 120) : null,
            'category' => $cat, 'category_en' => $catEn, 'net_amount' => $amount, 'net_unit' => $unit, 'image_url' => $image,
        ];
    }

    /** @return array{?float, ?string} */
    private static function size(mixed $amount, string $unit): array
    {
        $amount = is_numeric($amount) ? (float) $amount : 0;
        [$amount, $unit] = match (strtolower(trim($unit))) {
            'g', 'gr' => [$amount, 'g'], 'kg' => [$amount, 'kg'], 'ml' => [$amount, 'ml'], 'cl' => [$amount * 10, 'ml'], 'l', 'lt' => [$amount, 'l'],
            default => [0, null],
        };
        if ($amount <= 0 || $amount > 100000) {
            return [null, null];
        }
        // 1000 غ = 1 كغ، و1000 مل = 1 لتر
        if (in_array($unit, ['g', 'ml'], true) && $amount >= 1000 && fmod($amount, 100) == 0) {
            [$amount, $unit] = [$amount / 1000, $unit === 'g' ? 'kg' : 'l'];
        }

        return [round($amount, 3), $unit];
    }

    private static function sizeText(float $amount, string $unit, bool $arabic): string
    {
        $n = rtrim(rtrim(number_format($amount, 3, '.', ''), '0'), '.');

        return $n.' '.($arabic ? \App\Models\Product::NET_UNITS[$unit] : ['g' => 'g', 'kg' => 'kg', 'ml' => 'ml', 'l' => 'L'][$unit]);
    }

    /** @return array{string, string} */
    public static function category(string $text): array
    {
        $t = ' '.ProductLibraryItem::fold($text).' ';
        foreach (self::CATEGORIES as [$ar, $en, $words]) {
            foreach ($words as $w) {
                // العربية من أول الكلمة (مع حروف الجر وأل التعريف)، والإنجليزية كلمة كاملة أو جمعها
                $hit = preg_match('/\p{Arabic}/u', $w) ? preg_match('/\s(?:[وبلف])?(?:ال)?'.preg_quote($w, '/').'/u', $t) : preg_match('/\b'.preg_quote($w, '/').'s?\b/u', $t);
                if ($hit) {
                    return [$ar, $en];
                }
            }
        }

        return self::OTHER;
    }
}
