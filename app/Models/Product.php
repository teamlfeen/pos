<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\PriceLists;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasPublicId, SoftDeletes;

    protected $guarded = ['id'];

    /** شارات الصنف في قائمة الطعام (المفتاح => التسمية بالعربية، وترجمتها في lang/en.json) */
    /** المسببات الحساسية الأربعة عشر المعتمدة دوليًا (TAS-2970): الرمز ← الاسم والأيقونة */
    public const ALLERGENS = [
        'gluten' => ['الغلوتين', '🌾'], 'milk' => ['الحليب', '🥛'], 'eggs' => ['البيض', '🥚'], 'peanuts' => ['الفول السوداني', '🥜'],
        'nuts' => ['المكسرات', '🌰'], 'soy' => ['الصويا', '🫘'], 'fish' => ['السمك', '🐟'], 'crustaceans' => ['القشريات', '🦐'],
        'molluscs' => ['الرخويات', '🦑'], 'sesame' => ['السمسم', '⚪'], 'mustard' => ['الخردل', '🟡'], 'celery' => ['الكرفس', '🥬'],
        'sulphites' => ['الكبريتيت', '🍷'], 'lupin' => ['الترمس', '🌼'],
    ];

    /** وحدة الحجم أو الوزن الصافي للعبوة */
    public const NET_UNITS = ['g' => 'غ', 'kg' => 'كغ', 'ml' => 'مل', 'l' => 'لتر', 'pc' => 'حبة'];

    /** القيمة الغذائية (لكل 100 غ أو مل في البقالة، ولكل حصة في المطعم): الرمز ← الاسم والوحدة.
     *  المتحولة والكوليسترول والصوديوم والمضاف والكافيين للحقائق الغذائية في المنيو (TAS-3642) */
    public const NUTRIENTS = [
        'energy' => ['الطاقة', 'kcal'], 'fat' => ['الدهون', 'g'], 'saturated' => ['الدهون المشبعة', 'g'], 'trans' => ['الدهون المتحولة', 'g'],
        'cholesterol' => ['الكوليسترول', 'mg'], 'sodium' => ['الصوديوم', 'mg'], 'carbs' => ['الكربوهيدرات', 'g'], 'fiber' => ['الألياف', 'g'],
        'sugars' => ['السكريات', 'g'], 'added_sugars' => ['السكر المضاف', 'g'], 'protein' => ['البروتين', 'g'], 'salt' => ['الملح', 'g'],
        'caffeine' => ['الكافيين', 'mg'],
    ];

    /** وحدة العنصر الغذائي للعرض */
    public static function nutrientUnit(string $unit): string
    {
        return __(['kcal' => 'سعرة', 'mg' => 'ملغ'][$unit] ?? 'غ');
    }

    /** فيديو الصنف: دقيقة على الأكثر، و50 ميغابايت */
    public const VIDEO_SECONDS = 60;

    public const VIDEO_KB = 51200;

    /** شكل الدواء الصيدلاني (TAS-2980) */
    public const DRUG_FORMS = [
        'tablet' => 'أقراص', 'capsule' => 'كبسولات', 'syrup' => 'شراب', 'suspension' => 'معلق', 'drops' => 'قطرة', 'injection' => 'حقن',
        'cream' => 'كريم', 'ointment' => 'مرهم', 'gel' => 'جل', 'spray' => 'بخاخ', 'inhaler' => 'بخاخ استنشاق', 'suppository' => 'تحاميل',
        'sachet' => 'أكياس مسحوق', 'patch' => 'لصقات', 'other' => 'شكل آخر',
    ];

    /** قنوات العرض (TAS-3752): أين يظهر الصنف للبيع. products.hidden_channels = المخفي عنها، وnull = يظهر في كلها */
    public const CHANNELS = [
        'pos' => ['نقطة البيع', 'شاشة الكاشير وتطبيق الموظف'],
        'store' => ['المتجر الإلكتروني', 'صفحات المتجر والسلة'],
        'menu' => ['المنيو الإلكتروني', 'منيو الفروع والطاولات'],
    ];

    /** طريقة التحضير في المنيو (TAS-4284): قصة متحركة للعميل، والمدة بالدقائق والحرارة بالمئوية، والافتراضي لكل نوع إن تُركا فارغين */
    public const PREP_KINDS = ['ready' => ['جاهز: يُسخَّن في المايكرويف ويؤكل', 1, null], 'frozen' => ['مفرزن: يُفتح ويُخبز في الفرن', 12, 180]];

    /** قطع العلبة المفرزنة الافتراضية، ونكهات العجين المرسومة في القصة بكلماتها في الاسم (غير المعروف كلاسيك)، وكلمات المكس */
    public const PREP_PIECES = 6;

    public const PREP_FLAVORS = ['red' => ['ريد فلفت', 'red velvet'], 'marble' => ['ماربل', 'marble'], 'matcha' => ['ماتشا', 'matcha'], 'classic' => ['كلاسيك', 'classic'], 'smores' => ['سمورز', 'smores', "s'mores"], 'choco' => ['شوكولاتة', 'شوكولا', 'chocolate', 'brownie', 'براوني'], 'lotus' => ['لوتس', 'lotus', 'كراميل', 'caramel']];

    public const PREP_MIX = ['مكس', 'mix', 'تشكيلة', 'مشكل', 'منوع', 'assorted', 'your choice', 'variety'];

    public const MENU_TAGS = ['new' => 'جديد', 'chef' => 'توصية الشيف', 'spicy' => 'حار', 'vegetarian' => 'نباتي', 'vegan' => 'نباتي صرف', 'healthy' => 'صحي', 'gluten_free' => 'خالٍ من الغلوتين'];

    /**
     * الصنف الأب لمتغيرات (قالب) ما يظهر في البيع والشراء والمخزون — المتغيرات أصناف عادية.
     * شاشة الأصناف تستخدم withTemplates().
     */
    protected static function booted(): void
    {
        static::addGlobalScope('templates', fn ($q) => $q->where($q->getModel()->qualifyColumn('has_variants'), false));
        // مفتاح البدائل الجنيسة (TAS-2980): المادة الفعالة والتركيز بصيغة موحدة
        static::saving(fn (Product $p) => $p->drug_key = \App\Services\Alternatives::drugKey($p->drug_ingredient, $p->drug_strength));
        // BUG-3571: تغيير التكلفة يعيد تقييم الكمية الموجودة، فيبقى حساب المخزون = الكمية × التكلفة (الشراء يحسبها في StockService)
        // سجل المنتج (TAS-3752): الإنشاء والحقول التي تغيرت، و$logNote ملاحظة الإنشاء (مثل «نسخة من …»)
        static::created(fn (Product $p) => ProductLog::write($p, self::$logNote ? 'duplicated' : 'created', null, self::$logNote));
        static::updated(fn (Product $p) => ProductLog::recordUpdate($p, self::$logAction));
        static::updated(function (Product $p) {
            // خيارات الإضافات المأخوذة من هذا الصنف تحمل اسمه (TAS-3647)
            if ($p->wasChanged(['name', 'name_en'])) {
                ModifierOption::syncFromItem($p);
            }
            // «غير متاح حاليًا» (TAS-3409): عند إتاحته يصل إشعار واحد لكل من ينتظره، من أي مكان أُتيح (الصفحة أو MCP أو موعد العودة)
            if ($p->wasChanged('unavailable_at') && $p->unavailable_at === null && $p->getOriginal('unavailable_at') !== null) {
                \App\Jobs\NotifyBackInStock::dispatch($p->id)->afterCommit();
            }
            if ($p->type === 'stock' && $p->wasChanged('cost') && ! $p->costFromPurchase) {
                $q = CostRevaluation::onHand($p);
                $old = (float) $p->getOriginal('cost');
                CostRevaluation::record($p, $q, $old, (float) $p->cost, $q * ((float) $p->cost - $old), 'manual');
            }
        });
    }

    /** «غير متاح حاليًا» (TAS-3409): موقوف ولم يحن موعد عودته */
    public function isUnavailable(): bool
    {
        return $this->unavailable_at !== null && ($this->back_at === null || $this->back_at->isFuture());
    }

    /** ملاحظة سجل الإنشاء، ونوع سجل التعديل (bulk في الأدوات الجماعية) — يضبطهما من ينشئ أو يعدّل ثم يعيدهما */
    public static ?string $logNote = null;

    public static string $logAction = 'updated';

    /** الأصناف الظاهرة في قناة (TAS-3752) */
    public function scopeInChannel($query, string $channel)
    {
        $col = $query->getModel()->qualifyColumn('hidden_channels');

        return $query->where(fn ($w) => $w->whereNull($col)->orWhereJsonDoesntContain($col, $channel));
    }

    public function showsIn(string $channel): bool
    {
        return ! in_array($channel, (array) ($this->hidden_channels ?? []), true);
    }

    /** التكلفة الجديدة من متوسط الشراء: StockService يسجّل إعادة التقييم بنفسه */
    public bool $costFromPurchase = false;

    public static function withTemplates()
    {
        return static::withoutGlobalScope('templates');
    }

    /** ما تُربط به مجموعات الإضافات: الأصناف العادية والصنف الأب، بلا متغيراته (الأحجام تأخذ إضافات أبيها) */
    public static function linkable()
    {
        return static::withTemplates()->whereNull('parent_id');
    }

    /** عدد المتغيرات بصيغة الجمع العربية: متغير واحد، متغيران، 3–10 متغيرات، 11–99 متغيرًا، 100 متغير */
    public static function variantsLabel(int $n): string
    {
        $r = $n % 100;

        return match (true) {
            $n === 1 => __('متغير واحد'),
            $n === 2 => __('متغيران'),
            $r >= 3 && $r <= 10 => __(':n متغيرات', ['n' => $n]),
            $r >= 11 => __(':n متغيرًا', ['n' => $n]),
            default => __(':n متغير', ['n' => $n]),
        };
    }

    /** رمز الصنف التالي P00001…: المحذوف يحتفظ برمزه، والقيد الفريد يشمله */
    public static function nextSku(int $estId): string
    {
        $all = fn () => static::withTemplates()->withTrashed()->where('establishment_id', $estId);
        $n = $all()->count() + 1;
        do {
            $sku = 'P'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT);
        } while ($all()->where('sku', $sku)->exists());

        return $sku;
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return static::withTemplates()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    protected function casts(): array
    {
        return [
            'custom_fields' => 'array', 'rating_avg' => 'float',
            'price' => 'decimal:2',
            'min_price' => 'decimal:2',
            'compare_price' => 'decimal:2', // السعر قبل الخصم في المتجر (TAS-3771)
            'cost' => 'decimal:4',
            'is_weighed' => 'boolean',
            'vat_rate' => 'decimal:2',
            'is_active' => 'boolean',
            'hidden_channels' => 'array',
            'unavailable_at' => 'datetime', 'back_at' => 'datetime',
            'is_sellable' => 'boolean',
            'no_discount' => 'boolean',
            'unlimited_stock' => 'boolean',
            'weight' => 'float',
            'store_note' => 'boolean',
            'menu_note' => 'boolean',
            'store_gift' => 'boolean',
            'preorder' => 'boolean', 'preorder_eta' => 'date', 'preorder_limit' => 'float', 'preorder_deposit' => 'integer',
            'tourist_excluded' => 'boolean',
            'is_purchasable' => 'boolean',
            'in_house' => 'boolean',
            'portions' => 'float',
            'branch_pricing' => 'boolean',
            'has_variants' => 'boolean',
            'track_batches' => 'boolean',
            'track_serials' => 'boolean',
            'rx_required' => 'boolean',
            'storage_public' => 'boolean',
            'fulfilments' => 'array',
            'variant_options' => 'array',
            'variant_values' => 'array',
            'menu_tags' => 'array',
            'specs' => 'array',
            'order_form' => 'array',
            'gallery' => 'array',
            'option_images' => 'array',
            'vehicle' => 'array',
            'size_guide' => 'array',
            'digital' => 'array',
            'allergens' => 'array', 'nutrition' => 'array', 'prep' => 'array',
            'net_amount' => 'float', 'pack_count' => 'integer',
            'order_step' => 'float', 'order_min' => 'float', 'order_max' => 'float',
            'video_seconds' => 'integer',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** التصنيفات الإضافية (TAS-3751)، والأساسي يبقى category_id للتقارير وأقسام المطبخ والجرد */
    public function extraCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_product');
    }

    /**
     * المنتج في التصنيف أو أحد فروعه: بتصنيفه الأساسي أو بأي تصنيف إضافي له أو لأصله (للمتغيرات).
     * $categoryIds معرّف أو مصفوفة أو استعلام فرعي يُرجع معرّفات (مثل CategoryTree::subtree)، و$subtree يضم الفروع.
     */
    public function scopeInCategory($query, $categoryIds, bool $subtree = true)
    {
        $ids = $categoryIds instanceof \Illuminate\Database\Query\Builder ? $categoryIds : array_map('intval', (array) $categoryIds);
        if ($subtree && is_array($ids)) {
            $ids = \Illuminate\Support\Facades\DB::table('category_closure')->select('descendant_id')->whereIn('ancestor_id', $ids ?: [0]);
        }
        $table = $query->getModel()->getTable();

        return $query->where(fn ($w) => $w->whereIn($table.'.category_id', $ids)
            ->orWhereExists(fn ($s) => $s->from('category_product')->whereIn('category_product.category_id', $ids)
                ->where(fn ($p) => $p->whereColumn('category_product.product_id', $table.'.id')->orWhereColumn('category_product.product_id', $table.'.parent_id'))));
    }

    /** التصنيفات الإضافية لعدة منتجات باستعلام واحد (المتغير يرث تصنيفات أصله): [منتج => [تصنيف…]] */
    public static function extraCategoryMap(iterable $products): array
    {
        $products = collect($products);
        $heads = $products->mapWithKeys(fn ($p) => [$p->id => $p->parent_id ?: $p->id]);
        if ($heads->isEmpty()) {
            return [];
        }
        $rows = \Illuminate\Support\Facades\DB::table('category_product')->whereIn('product_id', $heads->unique()->values())
            ->orderBy('id')->get(['product_id', 'category_id'])->groupBy('product_id');

        return $heads->map(fn ($head) => ($rows[$head] ?? collect())->pluck('category_id')->map(fn ($c) => (int) $c)->all())->all();
    }

    /** ذاكرة التصنيفات الإضافية لهذه النسخة من الصنف (لا تُحفظ) */
    private ?array $extraCategoryIds = null;

    /** كل تصنيفات المنتج: الأساسي أولًا ثم الإضافية بلا تكرار */
    public function allCategoryIds(?array $extra = null): array
    {
        // المحمّلة مسبقًا (with extraCategories أو parent.extraCategories) تُغني عن الاستعلام
        $head = $this->parent_id ? ($this->relationLoaded('parent') ? $this->parent : null) : $this;
        $extra ??= $head?->relationLoaded('extraCategories') ? $head->extraCategories->pluck('id')->map(fn ($id) => (int) $id)->all()
            : ($this->extraCategoryIds ??= self::extraCategoryMap([$this])[$this->id] ?? []);

        return array_values(array_unique(array_filter([(int) $this->category_id, ...$extra])));
    }

    /** أسلاف كل تصنيفات المنتج مع ذواتها، بلا تكرار (للتطابق مع العروض وقوائم الأسعار وفلاتر الواجهات) */
    public function categoryTreeIds(?array $extra = null): array
    {
        $ids = $this->allCategoryIds($extra);
        \App\Services\CategoryTree::ancestorsOf($ids);

        return array_values(array_unique(array_merge(...array_map(fn ($c) => \App\Services\CategoryTree::ancestorIds($c), $ids ?: [0]))));
    }

    public const WARRANTY_BY = ['store' => 'المحل', 'agent' => 'الوكيل'];

    /** قاعدة الاسترجاع (TAS-3606): '' = حسب سياسة المنشأة، وnone لا يُسترجع، وdays ضمان استرجاع خاص بمدة */
    public const RETURN_RULES = ['' => 'حسب سياسة المنشأة', 'none' => 'لا يُسترجع ولا يُستبدل', 'days' => 'ضمان استرجاع خاص بالصنف'];

    /**
     * أنواع الصنف في نافذته (TAS-2887): الاسم والوصف المختصر لبطاقة الاختيار. «يُحضَّر عندنا» مع «تفعيل المخزون» (TAS-3602)
     * صنف مخزني in_house في القاعدة: تصنعه المنشأة بدفعات بوصفة وأوامر إنتاج، فلا مورّد له ولا يُشترى، وبدونه made بلا رصيد.
     */
    public const TYPES = [
        'stock' => ['جاهز من مورّد', 'يُشترى، وله رصيد ويُجرد (جاهز أو خامة)'],
        'made' => ['يُحضَّر عندنا', 'بوصفة، بلا مورّد'],
        'service' => ['خدمة', 'تُباع بلا مخزون'],
        'bundle' => ['طقم / باقة', 'يخصم مكوناته عند البيع'],
        'digital' => ['منتج رقمي', 'رموز أو ملف أو ترخيص'],
    ];

    /**
     * نوع الخامة (TAS-3963) للصنف المخزني غير المعروض للبيع: أين يجوز استخدامها. وغير المحدد والصنف المعروض للبيع = مكوّن
     * [الاسم، الوصف، تدخل الوصفة ومكونات الطقم، تدخل خيارات الإضافات]
     */
    public const MATERIAL_KINDS = [
        'ingredient' => ['مكوّن', 'يدخل الوصفات ويُختار في الإضافات، مثل البن والحليب والسيروب', true, true],
        'packaging' => ['تغليف', 'يدخل الوصفة فقط، مثل الأكواب والأغطية والأكياس', true, false],
        'supplies' => ['مستهلكات تشغيل', 'لا يدخل الوصفات ولا الإضافات، ويُصرف بالجرد، مثل المنظفات', false, false],
    ];

    /** نوع الخامة الفعلي: المعروض للبيع وغير المحدد مكوّن */
    public function materialKind(): string
    {
        return ! $this->is_sellable && isset(self::MATERIAL_KINDS[$this->material_kind]) ? $this->material_kind : 'ingredient';
    }

    /** قيد الاستعلام: الأصناف المخزنية التي يجوز استخدامها في الوصفة (recipe) أو في خيارات الإضافات (addon) */
    public function scopeUsableIn(Builder $query, string $use): Builder
    {
        $kinds = array_keys(array_filter(self::MATERIAL_KINDS, fn ($k) => $k[$use === 'addon' ? 3 : 2]));

        return $query->where('type', 'stock')->where(fn ($q) => $q->where('is_sellable', true)->orWhereNull('material_kind')->orWhereIn('material_kind', $kinds));
    }

    /** ظروف تخزين الصنف المخزني (TAS-2887): الاسم والوصف المختصر، وغير المحدد = عادي */
    public const STORAGE = [
        'ambient' => ['عادي', 'درجة حرارة الغرفة'],
        'chilled' => ['مبرد', 'من 2 إلى 8 °م'],
        'frozen' => ['مجمّد', '−18 °م أو أقل'],
        'cool_dry' => ['بعيد عن الحرارة', 'مكان بارد وجاف'],
        'fragile' => ['قابل للكسر', 'يُحمل ويُرص بعناية'],
        'hazardous' => ['مواد خطرة', 'قابلة للاشتعال أو كيميائية'],
    ];

    /** قوالب المواصفات الجاهزة: أسماء الصفوف بالعربية والإنجليزية حسب القسم */
    public const SPEC_TEMPLATES = [
        'electronics' => ['إلكترونيات', [['الطراز', 'Model'], ['المعالج', 'Processor'], ['الذاكرة', 'Memory'], ['السعة', 'Storage'], ['الشاشة', 'Display'], ['البطارية', 'Battery'], ['اللون', 'Color'], ['بلد الصنع', 'Country of origin']]],
        'fashion' => ['ملابس وأحذية', [['الخامة', 'Material'], ['المقاس', 'Size'], ['اللون', 'Color'], ['القصة', 'Fit'], ['طريقة الغسيل', 'Care'], ['بلد الصنع', 'Country of origin']]],
        'food' => ['أغذية ومشروبات', [['الوزن الصافي', 'Net weight'], ['المكونات', 'Ingredients'], ['مسببات الحساسية', 'Allergens'], ['طريقة الحفظ', 'Storage'], ['مدة الصلاحية', 'Shelf life'], ['بلد المنشأ', 'Country of origin']]],
        'beauty' => ['عطور وتجميل', [['الحجم', 'Size'], ['التركيز', 'Concentration'], ['العائلة العطرية', 'Fragrance family'], ['نوع البشرة', 'Skin type'], ['بلد الصنع', 'Country of origin']]],
        'home' => ['أثاث ومنزل', [['الأبعاد', 'Dimensions'], ['الخامة', 'Material'], ['اللون', 'Color'], ['الوزن', 'Weight'], ['التركيب', 'Assembly']]],
        'books' => ['كتب وقرطاسية', [['المؤلف', 'Author'], ['الناشر', 'Publisher'], ['عدد الصفحات', 'Pages'], ['اللغة', 'Language'], ['سنة النشر', 'Year']]],
    ];

    /** طرق الاستلام في نقطة البيع (TAS-2903): الآن من مكان الصرف، أو لاحقًا (ورقة فسح)، أو توصيل لعنوان العميل */
    public const FULFILMENTS = ['now' => 'استلام الآن', 'later' => 'استلام لاحقًا', 'delivery' => 'توصيل'];

    /** طرق الاستلام المتاحة للصنف الملموس (المخزني والطقم) بترتيبها، وغيره بلا طرق */
    public function fulfilmentOptions(): array
    {
        if (! $this->isStocked() && ! $this->isBundle()) {
            return [];
        }

        return array_values(array_intersect(array_keys(self::FULFILMENTS), $this->fulfilments ?: array_keys(self::FULFILMENTS)));
    }

    /** ما يُحفظ من اختيار النافذة: الكل أو لا شيء = null */
    public static function cleanFulfilments(?array $ways): ?array
    {
        $ways = array_values(array_intersect(array_keys(self::FULFILMENTS), $ways ?? []));

        return $ways && count($ways) < count(self::FULFILMENTS) ? $ways : null;
    }

    public function storageLabel(): ?string
    {
        return $this->storage && $this->storage !== 'ambient' && isset(self::STORAGE[$this->storage]) ? __(self::STORAGE[$this->storage][0]) : null;
    }

    /** رموز الوحدات القديمة → اسمها؛ أي نص آخر يظهر كما هو */
    public const UNIT_CODES = ['pcs' => 'حبة', 'box' => 'علبة', 'carton' => 'كرتون', 'kg' => 'كجم', 'g' => 'جرام', 'l' => 'لتر', 'ml' => 'مل', 'm' => 'متر'];

    public static function unitLabel(?string $unit): string
    {
        return self::UNIT_CODES[$unit] ?? (string) $unit;
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function warrantyAgent(): BelongsTo
    {
        return $this->belongsTo(WarrantyAgent::class);
    }

    public function hasWarranty(): bool
    {
        return (int) $this->warranty_months > 0;
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class);
    }

    /** وحدات إضافية (علبة/كرتون)؛ الأساسية هي products.unit بمعامل 1 */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderBy('sort')->orderBy('factor');
    }

    public function branchPrices(): HasMany
    {
        return $this->hasMany(ProductBranchPrice::class);
    }

    /** سعر الجملة: سطر الصنف (الوحدة الأساسية، من أول كمية) في قائمة «الجملة» للمنشأة */
    public function wholesaleItem(): HasOne
    {
        return $this->hasOne(PriceListItem::class)->whereNull('product_unit_id')->where('min_quantity', '<=', 1)
            ->whereIn('price_list_id', PriceList::where('code', PriceLists::WHOLESALE)->select('id'));
    }

    /** سعر الأونلاين: سطر الصنف في قائمة «سعر الأونلاين» التي يبيع بها المتجر الإلكتروني */
    /** إعداد الإيجار حين يكون الصنف معدة تُؤجَّر (TAS-3019) */
    public function rentalItem(): HasOne
    {
        return $this->hasOne(RentalItem::class, 'card_product_id');
    }

    public function onlineItem(): HasOne
    {
        return $this->hasOne(PriceListItem::class)->whereNull('product_unit_id')->where('min_quantity', '<=', 1)
            ->whereIn('price_list_id', PriceList::where('code', PriceLists::ONLINE)->select('id'));
    }

    /** سعر البيع: سعر الفرع للوحدة (لو الصنف يختلف سعره بين الفروع) ← سعر الوحدة ← المعامل × سعر الأساس */
    public function salePrice(?ProductUnit $unit = null, ?int $branchId = null): float
    {
        if ($this->branch_pricing && $branchId) {
            $branch = $this->branchPrices->first(fn ($bp) => (int) $bp->branch_id === $branchId && (int) $bp->product_unit_id === (int) $unit?->id);
            if ($branch) {
                return (float) $branch->price;
            }
        }
        if ($unit) {
            return $unit->price !== null ? (float) $unit->price : round((float) $this->price * (float) $unit->factor, 2);
        }

        return (float) $this->price;
    }

    /** قيم نافذة التعديل: الحقول + الوحدات بالترتيب + سعر كل فرع (base أو رقم سطر الوحدة) */
    public function formValues(): array
    {
        $index = $this->units->values()->mapWithKeys(fn ($u, $i) => [$u->id => $i]);

        return ['unit' => self::unitLabel($this->unit), 'has_variants' => $this->has_variants, 'brand' => $this->brand?->name] + $this->only(['name', 'name_en', 'description', 'description_en', 'calories', 'sku', 'category_id', 'price', 'min_price', 'compare_price', 'no_discount', 'unlimited_stock', 'weight', 'hs_code', 'origin_country', 'store_note', 'store_gift', 'seo_title', 'seo_description', 'menu_note', 'cost', 'tax_rate_id', 'preferred_supplier_id', 'is_weighed', 'scale_code', 'is_active', 'is_sellable', 'is_purchasable', 'track_batches', 'track_serials', 'branch_pricing', 'warranty_months', 'warranty_by', 'warranty_agent_id', 'warranty_terms', 'return_rule', 'return_days', 'digital_kind', 'preorder', 'preorder_pay', 'preorder_deposit', 'preorder_limit']) + [
            // المخزني in_house يُعرض «يُحضَّر عندنا» مع «تفعيل المخزون» (TAS-3602)
            'type' => $this->in_house && $this->type === 'stock' ? 'made' : $this->type, 'track_stock' => $this->type === 'stock' && $this->in_house,
            'preorder_eta' => $this->preorder_eta?->toDateString(),
            'digital_max_downloads' => $this->digital['max_downloads'] ?? null, 'digital_link_days' => $this->digital['link_days'] ?? null,
            'digital_low_at' => $this->digital['low_at'] ?? null, 'digital_pattern' => $this->digital['pattern'] ?? null, 'digital_instructions' => $this->digital['instructions'] ?? null, 'digital_send' => $this->digital['send'] ?? 'default', 'digital_prep' => $this->digital['prep'] ?? 'ready', 'digital_refund' => $this->digital['refund'] ?? 'none', 'digital_refund_days' => $this->digital['refund_days'] ?? null,
            'barcodes' => $this->barcodes->map(fn ($b) => $b->barcode.((float) $b->quantity > 1 ? '×'.(float) $b->quantity : ''))->join("\n"),
            'has_units' => $this->units->isNotEmpty(),
            'menu_tags' => $this->menu_tags ?? [],
            'channels' => array_values(array_filter(array_keys(self::CHANNELS), fn ($c) => $this->showsIn($c))), // قنوات العرض (TAS-3771)
            'extra_category_ids' => $this->id ? $this->extraCategories->pluck('id')->map(fn ($id) => (int) $id)->all() : [],
            // «غير متاح حاليًا» وموعد عودته بتوقيت العرض (TAS-3409)
            'unavailable' => $this->unavailable_at !== null, 'back_at' => $this->back_at?->tz(config('app.display_timezone'))->format('Y-m-d\TH:i'),
            // البدائل والمنتجات المشابهة وبيانات الدواء (TAS-2980)
            'relations_url' => $this->id ? route('products.relations', $this) : null, // صفوف البدائل تُجلب عند فتح النافذة
            ...$this->only(['drug_ingredient', 'drug_strength', 'drug_form', 'drug_maker', 'sfda_no', 'rx_required', 'sbs_code', 'nphies_type']),
            'modifier_groups' => $this->id ? $this->modifierGroupLinks->pluck('id')->all() : [],
            // أحجام الصنف (TAS-3404): null = ليس بأحجام، وmulti = متغيرات بأكثر من خيار تُدار من صفحة المتغيرات
            'sizes' => $this->id ? \App\Services\VariantService::sizeRows($this) : null,
            'size_option' => (array) $this->variant_options ? ($this->variant_options[0]['name'] ?? null) : null,
            'multi_variants' => count((array) $this->variant_options) > 1,
            'variants_url' => $this->id && $this->has_variants ? route('products.variants', $this) : null,
            'storage' => $this->storage ?: 'ambient', 'storage_public' => $this->storage_public, 'material_kind' => $this->material_kind ?: 'ingredient', 'prep_minutes' => $this->prep_minutes !== null ? (float) $this->prep_minutes : null,
            'fulfilments' => $this->fulfilments ?: array_keys(self::FULFILMENTS),
            'spec_rows' => array_values((array) ($this->specs ?? [])),
            'gallery' => $this->galleryItems(),
            'gallery_url' => $this->id ? route('products.gallery.store', $this) : null,
            // البقالة (TAS-2970): المسببات والقيمة الغذائية والحجم والكمية والفيديو
            'allergens' => $this->allergens ?? [], 'net_amount' => $this->net_amount, 'net_unit' => $this->net_unit, 'pack_count' => $this->pack_count,
            'order_step' => $this->order_step, 'order_min' => $this->order_min, 'order_max' => $this->order_max,
            ...collect(self::NUTRIENTS)->mapWithKeys(fn ($n, $k) => ['nutrition_'.$k => $this->nutrition[$k] ?? null])->all(),
            'prep_story' => $this->prep['kind'] ?? '', 'prep_story_minutes' => $this->prep['minutes'] ?? null, 'prep_story_temp' => $this->prep['temp'] ?? null, 'prep_story_pieces' => $this->prep['pieces'] ?? null, 'prep_story_pack_url' => isset($this->prep['pack']) ? route('products.image', basename($this->prep['pack'])) : '',
            'video' => $this->videoInfo(),
            'video_url' => $this->id ? route('products.video.store', $this) : null,
            'order_form_url' => $this->id && ! $this->parent_id ? route('products.order-form', $this) : null,
            'order_form_count' => count($this->order_form['fields'] ?? []) + count($this->order_form['addons'] ?? []),
            ...$this->rentalFormValues(),
            'wholesale_price' => $this->wholesaleItem?->price,
            'online_price' => $this->onlineItem?->price,
            'units' => $this->units->values()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (float) $u->factor, 'price' => $u->price, 'cost' => $u->cost !== null ? (float) $u->cost : null, 'barcode' => $u->barcode, 'is_default_purchase' => $u->is_default_purchase]),
            ...CustomField::formValues(CustomField::for($this->establishment_id, 'product'), $this->custom_fields),
            'bundle_rows' => $this->isBundle() || $this->isMade() || $this->in_house ? $this->components->map(fn ($c) => $this->recipeRow($c))->values() : [],
            'recipe_unit' => $this->recipeUnitLabel(),
            'branch_prices' => $this->branchPrices->groupBy('branch_id')->map(fn ($rows) => $rows->mapWithKeys(fn ($bp) => [$bp->product_unit_id ? $index[$bp->product_unit_id] ?? 'x' : 'base' => $bp->price])),
        ];
    }

    /** قسم «الإيجار» في النافذة (TAS-3019): الحقول ببادئة rental_ */
    private function rentalFormValues(): array
    {
        $r = $this->rental ? $this->rentalItem : null;

        return ['rental' => $this->rental ?? 'none', 'rental_item_id' => $r?->id, 'rental_tracking' => $r?->tracking ?? 'quantity', 'rental_quantity' => $r?->quantity ?? 1,
            'rental_serials' => $r ? $r->units->where('status', '!=', 'retired')->pluck('serial')->join("\n") : '',
            'rental_rate_hour' => $r?->rate_hour, 'rental_rate_day' => $r?->rate_day, 'rental_rate_week' => $r?->rate_week, 'rental_rate_month' => $r?->rate_month,
            'rental_deposit' => $r?->deposit ?? 0, 'rental_replacement_value' => $r?->replacement_value, 'rental_notes' => $r?->notes,
            'rental_custom_rates' => array_values((array) ($r?->custom_rates ?? [])),
            'rental_accessories' => $r ? $r->accessories->pluck('id')->map(fn ($id) => (string) $id)->all() : []];
    }

    /** المورد اللي ينطلب منه الصنف (الطلبيات الذكية، والافتراضي آخر مورد) */
    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'preferred_supplier_id');
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'stock_levels')
            ->withPivot(['quantity', 'reorder_level'])
            ->withTimestamps();
    }

    /** مكونات الصنف المصنّع (BOM): الكمية لكل وحدة واحدة من المنتج */
    public function components(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_components', 'product_id', 'component_id')->withPivot('quantity', 'unit_qty', 'unit_name', 'unit_factor');
    }

    /** الأصناف التي تدخل الخامة في وصفتها أو طقمها (عكس components) */
    public function usedIn(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_components', 'component_id', 'product_id')->withPivot('quantity', 'unit_qty', 'unit_name', 'unit_factor');
    }

    /**
     * عدد وحدات المخزون التي تُنتجها الوصفة الواحدة (TAS-4024): المُحضَّر المقسَّم إلى حصص (كيكة = 8 قطع) وصفته لكيكة كاملة
     * ورصيده بالقطعة، فالقسمة على عدد الحصص. وغيره وصفته لوحدة واحدة.
     */
    public function recipeYield(): float
    {
        return $this->portions && $this->portions > 0 ? (float) $this->portions : 1.0;
    }

    /** كمية المكوّن لكل وحدة مخزون واحدة من الصنف بلا تقريب: من كمية الوصفة بوحدتها إن وُجدت، وإلا العمود القديم */
    public function perUnit(Product $component): float
    {
        $p = $component->pivot;

        return $p->unit_qty !== null ? (float) $p->unit_qty * (float) ($p->unit_factor ?: 1) / $this->recipeYield() : (float) $p->quantity;
    }

    /** كمية المكوّن في الوصفة الكاملة بالوحدة التي كُتبت بها (لنوافذ الوصفة) */
    public function recipeRow(Product $component): array
    {
        $p = $component->pivot;

        return ['component_id' => $component->id, 'quantity' => $p->unit_qty !== null ? (float) $p->unit_qty : (float) $p->quantity * $this->recipeYield(), 'unit' => $p->unit_name ?: self::unitLabel($component->unit)];
    }

    /** وحدة الوصفة الكاملة لنوافذ الوصفة: الوحدة الكاملة للمُحضَّر المقسَّم (كيكة)، وإلا وحدة المخزون */
    public function recipeUnitLabel(): string
    {
        return $this->portions && $this->batch_unit ? $this->batch_unit : self::unitLabel($this->unit);
    }

    /** وحدات تحويل قياسية من وحدة المخزون (جرام من الكيلو، ومل من اللتر)، والاسم بالعربية كما تُحفظ الوحدة */
    private const SUB_UNITS = ['كجم' => ['جرام', 0.001], 'جرام' => ['كجم', 1000.0], 'لتر' => ['مل', 0.001], 'مل' => ['لتر', 1000.0]];

    /**
     * الوحدات التي يُكتب بها الصنف مكوّنًا في وصفة (TAS-4024) [اسم => كم وحدة مخزون]: وحدة المخزون، ووحداته (كرتون = 12، والكيكة الكاملة = 8 قطع)،
     * والتحويل القياسي (جرام ↔ كجم، ومل ↔ لتر). تحتاج تحميل units.
     */
    public function recipeUnits(): array
    {
        $base = self::unitLabel($this->unit);
        $list = [$base => 1.0];
        foreach ($this->units as $u) {
            $list[$u->name] ??= (float) $u->factor;
        }
        if ($sub = self::SUB_UNITS[$base] ?? null) {
            $list[$sub[0]] ??= $sub[1];
        }

        return $list;
    }

    /** قيم نافذة «خامة» في صفحة المواد الخام (RawMaterialController) */
    public function materialValues(): array
    {
        $purchase = $this->units->firstWhere('is_default_purchase', true);

        return [
            'id' => $this->id, 'name' => $this->name, 'name_en' => $this->name_en, 'sku' => $this->sku, 'material_kind' => $this->materialKind(),
            'category_id' => $this->category_id, 'unit' => $this->recipeUnitLabel(), 'cost' => (float) $this->cost,
            'costing' => $this->in_house && $this->components->isNotEmpty() ? 'components' : 'manual',
            'components' => $this->components->map(fn ($c) => $this->recipeRow($c))->values(),
            // كمية الخامة بوحدة مخزونها في الوصفة الكاملة من الصنف
            'used_in' => $this->usedIn->mapWithKeys(fn ($p) => [$p->id => round($p->pivot->unit_qty !== null ? (float) $p->pivot->unit_qty * (float) $p->pivot->unit_factor : (float) $p->pivot->quantity * $p->recipeYield(), 4)]),
            // التقسيم إلى حصص والبيع (TAS-4024)
            'portions' => $this->portions, 'portion_unit' => $this->portions ? self::unitLabel($this->unit) : null,
            'sale' => $this->is_sellable ? 'sell' : 'prep', 'price' => $this->is_sellable ? (float) $this->price : null,
            'batch_price' => $this->portions ? $this->units->firstWhere('name', $this->batch_unit)?->price : null,
            'purchase_unit' => $purchase?->name, 'purchase_factor' => $purchase ? (float) $purchase->factor : null,
            // وحدات الخامة الأخرى بمعاملها (TAS-4024)، بلا الوحدة الكاملة للمُحضَّر المقسَّم (يديرها التقسيم)
            'units' => $this->units->reject(fn ($u) => $this->portions && $u->name === $this->batch_unit)->values()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (float) $u->factor]),
            'preferred_supplier_id' => $this->preferred_supplier_id, 'barcodes' => $this->barcodes->map(fn ($b) => $b->barcode.((float) $b->quantity > 1 ? '×'.(float) $b->quantity : ''))->join("\n"),
            'storage' => $this->storage ?? 'ambient', 'track_batches' => (int) $this->track_batches, 'is_active' => (int) $this->is_active,
        ];
    }

    /** مجموعات الإضافات المفعّلة للصنف (وضع المطعم) بخياراتها المفعّلة */
    /** كل مجموعات الخيارات المربوطة (والموقوفة منها) لنافذة الصنف (TAS-2786) */
    public function modifierGroupLinks(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'product_modifier_group');
    }

    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'product_modifier_group')->where('modifier_groups.is_active', true)
            ->orderBy('modifier_groups.sort')->orderBy('modifier_groups.id')
            ->with(['options' => fn ($q) => $q->where('is_active', true), 'options.product:id,public_id,name,type,cost,unit']);
    }

    /** المتغيرات (لصنف أب) بترتيب الخيارات */
    public function variants(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('variant_sort')->orderBy('id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withoutGlobalScope('templates');
    }

    /** «أسود / 42» */
    /** الاسم بلغة العرض (الإنجليزي إن وُجد) — المتجر الإلكتروني */
    public function label(): string
    {
        return app()->getLocale() !== 'ar' && filled($this->name_en) ? $this->name_en : $this->name;
    }

    public function descriptionLabel(): ?string
    {
        return app()->getLocale() !== 'ar' && filled($this->description_en) ? $this->description_en : $this->description;
    }

    public function variantLabel(): string
    {
        return implode(' / ', array_values((array) $this->variant_values));
    }

    /** البدائل والمنتجات المشابهة والمكملة التي حددها التاجر من هذا الصنف (TAS-2980) */
    public function relatedLinks(): HasMany
    {
        return $this->hasMany(ProductRelation::class)->orderBy('sort')->orderBy('id');
    }

    /** وصف الدواء في سطر واحد: المادة الفعالة والتركيز والشكل */
    public function drugLabel(): ?string
    {
        if (! $this->drug_ingredient) {
            return null;
        }

        return trim($this->drug_ingredient.' '.$this->drug_strength).($this->drug_form ? ' · '.__(self::DRUG_FORMS[$this->drug_form] ?? $this->drug_form) : '');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    /** رابط الصورة (المتغير بدون صورة ياخذ صورة الأب) */
    public function imageUrl(): ?string
    {
        $path = $this->coverPath();

        return $path ? route('products.image', basename($path)) : null;
    }

    /** صورة الغلاف: الرئيسية، وإلا أول صورة في المعرض (صنف رُفعت صوره للمعرض فقط)، ثم صورة الأب للمتغير */
    public function coverPath(): ?string
    {
        $own = $this->image_path ?: (((array) ($this->gallery ?? []))[0] ?? null);

        // القالب بلا صورة يأخذ أول صورة لون
        $own = $own ?: (collect($this->option_images['values'] ?? [])->flatten()->first());

        return $own ?: ($this->optionPaths()[0] ?? ($this->parent_id && $this->parent ? $this->parent->coverPath() : null));
    }

    /** صور صفحة المنتج: الرئيسية ثم المعرض (المتغير بلا معرض يأخذ معرض الأب) */
    public function galleryUrls(): array
    {
        $extra = $this->inheritedGallery();

        return array_values(array_unique(array_filter([$this->imageUrl(), ...array_map(fn ($p) => route('products.image', basename($p)), $extra)])));
    }

    /** الصورة الثانية للبطاقة عند المرور (TAS-2841): أول صورة بعد الغلاف من المعرض (أو معرض الأب للمتغير) */
    public function hoverThumbUrl(): ?string
    {
        $extra = $this->inheritedGallery();
        $cover = $this->coverPath();
        foreach ((array) $extra as $path) {
            if ($path && $path !== $cover) {
                return route('products.thumb', basename($path));
            }
        }

        return null;
    }

    /** معرض المتغير: معرضه، وإلا صور قيمة خياره (اللون)، وإلا معرض الأب */
    private function inheritedGallery(): array
    {
        return (array) ($this->gallery ?: ($this->optionPaths() ?: ($this->parent_id ? (array) ($this->parent?->gallery ?? []) : [])));
    }

    /** صور قيمة الخيار لهذا المتغير من قالبه (TAS-2871)، مثل صور «أحمر» لكل مقاسات الأحمر */
    public function optionPaths(): array
    {
        $map = $this->parent_id ? ($this->parent?->option_images ?? null) : null;
        $value = $map ? (((array) $this->variant_values)[$map['option'] ?? ''] ?? null) : null;

        return $value !== null ? array_values((array) ($map['values'][$value] ?? [])) : [];
    }

    /** صور الخيارات لصفحة المتغيرات: {القيمة: [{file, url}]} */
    public function optionImageItems(): array
    {
        return collect($this->option_images['values'] ?? [])->map(fn ($paths) => array_map(fn ($p) => ['file' => basename($p), 'url' => route('products.thumb', basename($p))], array_values((array) $paths)))->all();
    }

    /** صور المعرض لنافذة الصنف: [{file, url}] */
    public function galleryItems(): array
    {
        return array_map(fn ($p) => ['file' => basename($p), 'url' => route('products.thumb', basename($p))], array_values((array) ($this->gallery ?? [])));
    }

    /** المسار على القرص لملف صورة باسمه (الرئيسية أو من المعرض) */
    public function imagePathFor(string $file): ?string
    {
        foreach ([$this->image_path, $this->video_poster, ...(array) ($this->gallery ?? []), ...collect($this->option_images['values'] ?? [])->flatten()->all(), ...\App\Support\Vehicles::view360Paths($this), $this->prep['pack'] ?? null] as $p) {
            if ($p && basename($p) === $file) {
                return $p;
            }
        }

        return null;
    }

    /** فيديو الصنف (TAS-2970): رابط البث وصورة الغلاف والمدة، أو null */
    public function videoInfo(): ?array
    {
        if (! $this->video_path) {
            return null;
        }

        return ['url' => route('products.video', basename($this->video_path)), 'poster' => $this->video_poster ? route('products.image', basename($this->video_poster)) : null,
            'seconds' => (int) $this->video_seconds, 'type' => str_ends_with($this->video_path, '.webm') ? 'video/webm' : 'video/mp4'];
    }

    /** الحجم أو الوزن الصافي بلغة العرض: «500 غ» أو «12 × 330 مل» أو «كرتون 12» */
    public function sizeLabel(): ?string
    {
        $net = $this->net_amount && isset(self::NET_UNITS[$this->net_unit]) ? rtrim(rtrim(number_format($this->net_amount, 3, '.', ''), '0'), '.').' '.__(self::NET_UNITS[$this->net_unit]) : null;
        $pack = $this->pack_count > 1 ? $this->pack_count : null;
        if ($net && $pack) {
            return $pack.' × '.$net;
        }

        return $net ?? ($pack ? __('عبوة :n', ['n' => $pack]) : null);
    }

    /** المسببات الحساسية المختارة بالترتيب المعتمد: [code, name, icon] */
    public function allergenList(): array
    {
        return collect(self::ALLERGENS)->only((array) ($this->allergens ?? []))->map(fn ($a, $k) => ['code' => $k, 'name' => __($a[0]), 'icon' => $a[1]])->values()->all();
    }

    /** القيمة الغذائية المكتوبة فقط: [code, name, value, unit] */
    public function nutritionRows(): array
    {
        return collect(self::NUTRIENTS)->filter(fn ($n, $k) => isset($this->nutrition[$k]))
            ->map(fn ($n, $k) => ['code' => $k, 'name' => __($n[0]), 'value' => (float) $this->nutrition[$k], 'unit' => self::nutrientUnit($n[1])])->values()->all();
    }

    /** علامة الملح في قوائم المطاعم (هيئة الغذاء والدواء، من 1 يوليو 2025): ما فيه أكثر من 5 غ ملح، أي 2000 ملغ صوديوم في الحصة (TAS-3958) */
    public const HIGH_SODIUM_MG = 2000;

    /** حرق السعرات (TAS-3958): سعرات الدقيقة لشخص بالغ وزنه 70 كغ، مشيًا بسرعة 5 كم/س (3.5 MET) وجريًا بسرعة 8 كم/س (8.3 MET) */
    public const BURN_KCAL_MIN = ['walk' => 4.3, 'run' => 10.2];

    /** الكافيين في الحصة بالملغ، أو null إن لم يُكتب */
    public function caffeineMg(): ?int
    {
        $v = ((array) $this->nutrition)['caffeine'] ?? null;

        return is_numeric($v) && $v > 0 ? (int) round((float) $v) : null;
    }

    /** الصوديوم في الحصة فوق الحد، أو الملح فوق 5 غ (الملح = الصوديوم × 2.5) */
    public function highSalt(): bool
    {
        $n = (array) $this->nutrition;

        return (float) ($n['sodium'] ?? 0) > self::HIGH_SODIUM_MG || (float) ($n['salt'] ?? 0) * 400 > self::HIGH_SODIUM_MG;
    }

    /** دقائق حرق السعرات مشيًا وجريًا، أو null بلا سعرات */
    public static function burnMinutes(?int $kcal): ?array
    {
        return $kcal > 0 ? array_map(fn ($rate) => max(1, (int) round($kcal / $rate)), self::BURN_KCAL_MIN) : null;
    }

    /** سطر حرق السعرات بلغة القائمة: «لحرقها: مشي ساعة و7 دقائق، أو جري 26 دقيقة» */
    public static function burnText(?int $kcal): ?string
    {
        $m = self::burnMinutes($kcal);

        return $m ? __('لحرقها: مشي :walk، أو جري :run', ['walk' => self::minutesText($m['walk']), 'run' => self::minutesText($m['run'])]) : null;
    }

    /** مدة بوحدتها المناسبة منصوبةً بعد «مشي» و«جري»: 45 دقيقة، ساعة و5 دقائق، ساعتين (بالإنجليزية 1 hr 5 min) */
    public static function minutesText(int $min): string
    {
        [$h, $m] = [intdiv($min, 60), $min % 60];
        if (app()->getLocale() === 'en') {
            return trim(($h ? $h.' hr ' : '').($m ? $m.' min' : ''));
        }
        $count = fn (int $n, array $f) => match (true) { $n === 1 => $f[0], $n === 2 => $f[1], $n % 100 >= 3 && $n % 100 <= 10 => $n.' '.$f[2], default => $n.' '.$f[3] };

        return collect([$h ? $count($h, ['ساعة', 'ساعتين', 'ساعات', 'ساعة']) : null, $m ? $count($m, [$h ? 'دقيقة' : 'دقيقة واحدة', 'دقيقتين', 'دقائق', 'دقيقة']) : null])->filter()->join(' و');
    }

    /**
     * طريقة التحضير بقيمها النهائية (المدة والحرارة الافتراضية للنوع إن لم تُكتب)، أو null.
     * والمفرزن علبة بعدد قطعها (6 افتراضيًا) ولكل قطعة نكهة من اسم الصنف، والمكس يوزّع النكهات كلها على قطعه
     */
    public function prepInfo(): ?array
    {
        $kind = $this->prep['kind'] ?? null;
        if (! isset(self::PREP_KINDS[$kind])) {
            return null;
        }
        [, $minutes, $temp] = self::PREP_KINDS[$kind];
        $info = ['kind' => $kind, 'minutes' => (int) ($this->prep['minutes'] ?? 0) ?: $minutes, 'temp' => $kind === 'frozen' ? ((int) ($this->prep['temp'] ?? 0) ?: $temp) : null];
        // عبوة البراند (كيسه أو علبته الحقيقية) تحل محل العبوة العامة في أول مشهد
        if ($pack = $this->prep['pack'] ?? null) {
            $info['pack'] = route('products.image', basename($pack));
        }
        $name = mb_strtolower($this->name.' '.$this->name_en);
        $one = collect(self::PREP_FLAVORS)->search(fn ($words) => Str::contains($name, $words)) ?: 'classic';
        // الجاهز قطعة واحدة تُرسم بنكهته
        if ($kind !== 'frozen') {
            return $info + ['flavors' => [$one]];
        }
        $pieces = (int) ($this->prep['pieces'] ?? 0) ?: self::PREP_PIECES;
        $mix = Str::contains($name, self::PREP_MIX);
        $all = array_keys(self::PREP_FLAVORS);

        return $info + ['pieces' => $pieces, 'mix' => $mix, 'flavors' => array_map(fn ($i) => $mix ? $all[$i % count($all)] : $one, range(0, $pieces - 1))];
    }

    /**
     * قواعد كمية الطلب في المنيو: الخطوة والحدان. الصنف الموزون يُطلب بالكيلو بخطوة 0.25 افتراضيًا،
     * وغيره بالحبة بخطوة 1 وحد أدنى 1.
     */
    public function orderRules(): array
    {
        $step = $this->order_step > 0 ? $this->order_step : ($this->is_weighed ? 0.25 : 1.0);
        $min = $this->order_min > 0 ? max($this->order_min, $step) : $step;

        return ['step' => $step, 'min' => $min, 'max' => $this->order_max > 0 ? max($this->order_max, $min) : null, 'weighed' => (bool) $this->is_weighed];
    }

    /** يرفض كمية لا تطابق الخطوة أو خارج الحدين */
    public function assertOrderQuantity(float $qty): void
    {
        $r = $this->orderRules();
        $steps = $qty / $r['step'];
        $name = $this->name;
        if ($qty < $r['min'] - 1e-9 || ($r['max'] && $qty > $r['max'] + 1e-9)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => $r['max']
                ? __('كمية «:name» بين :min و:max.', ['name' => $name, 'min' => (float) $r['min'], 'max' => (float) $r['max']])
                : __('أقل كمية من «:name» هي :min.', ['name' => $name, 'min' => (float) $r['min']])]);
        }
        if (abs($steps - round($steps)) > 1e-6) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => __('كمية «:name» تُطلب بمضاعفات :step.', ['name' => $name, 'step' => (float) $r['step']])]);
        }
    }

    /** المواصفات نصًّا للنافذة: سطر لكل «الاسم: القيمة» */
    public function specsText(): string
    {
        return collect($this->specs ?? [])->map(fn ($s) => $s['label'].': '.$s['value'])->join("\n");
    }

    /** صفوف جدول المواصفات من النافذة: الاسم والقيمة مطلوبان، والإنجليزية اختيارية، بالترتيب المرسل وحتى 30 صفًا */
    public static function cleanSpecs(array $rows): ?array
    {
        $cut = fn ($v, $n) => mb_substr(trim((string) $v), 0, $n);
        $rows = collect($rows)->map(fn ($r) => is_array($r) ? array_filter(['label' => $cut($r['label'] ?? '', 60), 'value' => $cut($r['value'] ?? '', 200),
            'label_en' => $cut($r['label_en'] ?? '', 60), 'value_en' => $cut($r['value_en'] ?? '', 200)], fn ($v) => $v !== '') : null)
            ->filter(fn ($r) => isset($r['label'], $r['value']))->take(30)->values()->all();

        return $rows ?: null;
    }

    /** المواصفات بلغة العرض: الإنجليزية إن كُتبت، وإلا العربية */
    public static function localizedSpecs(?array $specs): array
    {
        $en = app()->getLocale() === 'en';

        return collect($specs ?? [])->mapWithKeys(fn ($s) => [($en ? ($s['label_en'] ?? null) : null) ?: $s['label'] => ($en ? ($s['value_en'] ?? null) : null) ?: $s['value']])->all();
    }

    public static function parseSpecs(?string $text): ?array
    {
        $rows = collect(preg_split('/\R/u', (string) $text))->map(function ($line) {
            $parts = preg_split('/\s*[:：]\s*/u', trim($line), 2);

            return count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '' ? ['label' => mb_substr($parts[0], 0, 60), 'value' => mb_substr($parts[1], 0, 200)] : null;
        })->filter()->take(30)->values()->all();

        return $rows ?: null;
    }

    /** رابط المصغرة (400 بكسل) للبطاقات */
    public function thumbUrl(): ?string
    {
        $path = $this->coverPath();

        return $path ? route('products.thumb', basename($path)) : null;
    }

    /** نوعه كما يُعرض ويُختار في النافذة: المخزني الذي تصنعه المنشأة «produced» (TAS-3602) */
    public function kind(): string
    {
        return $this->type === 'stock' && $this->in_house ? 'produced' : $this->type;
    }

    /** تصنعه المنشأة (بدفعات أو عند البيع)، فلا مورّد له ولا يُشترى (TAS-3602) */
    public function madeInHouse(): bool
    {
        return $this->type === 'made' || ($this->type === 'stock' && $this->in_house);
    }

    /** له رصيد في المواقع: الصنف المخزني، إلا الجاهز بـ«كمية غير محدودة» (TAS-3771) فيُباع بلا رصيد */
    public function isStocked(): bool
    {
        return $this->type === 'stock' && ! $this->unlimited_stock;
    }

    /** منتج رقمي (TAS-2775): رموز وقسائم بمخزون خاص، أو ملف للتحميل، أو ترخيص يُولَّد — بلا رصيد في المواقع */
    public function isDigital(): bool
    {
        return $this->type === 'digital';
    }

    /**
     * هل تناسب المنتجاتُ الرقمية المنشأةَ (TAS-3646، سؤال حسن عن مطعم حلويات سحابي): لا تظهر شاشتها ولا نوعها في نافذة الصنف
     * لمنشأة أنشطتها الفعّالة مطاعم أو شحن فقط، إلا إن كان فيها منتج رقمي فعلًا. والتجزئة وبلا أنشطة تبقى كما هي.
     */
    public static function digitalFits(?Establishment $est): bool
    {
        if (! $est) {
            return true;
        }
        // إضافة «المنتجات الرقمية» (طلب حسن #34): لا شاشة ولا نوع صنف رقمي حتى تُفعَّل
        if (! \App\Support\Addons::on($est, 'digital_goods')) {
            return false;
        }
        $modes = Activity::activeModes($est);

        return $modes === [] || in_array('retail', $modes, true)
            || static::withTrashed()->where(['establishment_id' => $est->id, 'type' => 'digital'])->exists();
    }

    /** طقم / باقة: يُباع كصنف واحد ويخصم مكوناته من المخزون */
    public function isBundle(): bool
    {
        return $this->type === 'bundle';
    }

    /** يُحضَّر عند البيع (وجبة، عصير، طباعة…): بلا رصيد خاص ولا فحص كمية، ويخصم وصفته عند البيع إن كانت له وصفة */
    public function isMade(): bool
    {
        return $this->type === 'made';
    }

    /** البيع يخصم مكونات الصنف بدل الصنف نفسه: الطقم دائمًا، والمحضَّر عند البيع إذا كانت له وصفة */
    public function deductsComponents(): bool
    {
        return $this->isBundle() || ($this->isMade() && $this->components->isNotEmpty());
    }

    /** كم طقم ممكن يتجمع من رصيد المكونات [component_id => رصيد] */
    public function bundleAvailable($stock): float
    {
        $sets = $this->components->map(fn ($c) => ($q = $this->perUnit($c)) > 0 ? floor(((float) ($stock[$c->id] ?? 0)) / $q + 0.0001) : INF);

        return $sets->isEmpty() ? 0.0 : max(0.0, (float) $sets->min());
    }

    /** تكلفة الطقم = مجموع تكلفة مكوناته */
    public function bundleCost(): float
    {
        return round((float) $this->components->sum(fn ($c) => (float) $c->cost * $this->perUnit($c)), 4);
    }
}
