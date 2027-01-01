<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** صنف في مكتبة المنتجات: الاسمان والباركود والتصنيف والحجم والوحدة والصورة والسعر المقترح (شاملًا الضريبة) */
class ProductLibraryItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'float', 'net_amount' => 'float', 'pack' => 'integer', 'issues' => 'array', 'is_valid' => 'boolean'];
    }

    /** أسباب مخالفة القاعدة (TAS-3103) بنصوصها للوحة المنصة */
    public const ISSUES = [
        'ar' => 'لا اسم عربي', 'en' => 'لا اسم إنجليزي', 'brand' => 'بلا علامة تجارية', 'size' => 'بلا حجم',
        'pattern' => 'الاسم لا يتبع القاعدة (العلامة + المنتج + الحجم)', 'category' => 'بلا تصنيف', 'symbols' => 'رموز غير مقبولة في الاسم',
        'duplicate' => 'مكرر',
    ];

    /** وحدة الحجم بالإنجليزية في الاسم: 1L، 500ml، 200g، 24 pcs */
    public const NET_UNITS_EN = ['g' => 'g', 'kg' => 'kg', 'ml' => 'ml', 'l' => 'L', 'pc' => ' pcs'];

    protected static function booted(): void
    {
        static::saving(function (self $item) {
            $item->search = self::fold(implode(' ', [$item->name, $item->name_en, $item->brand, $item->brand_en, $item->category, $item->category_en]));
            // الفحص عند كل حفظ؛ «مكرر» يُحسب على مستوى المكتبة (library:audit) فيبقى كما هو
            $dup = in_array('duplicate', (array) $item->issues, true) && ! $item->isDirty(['name', 'name_en']) ? ['duplicate'] : [];
            $issues = [...$item->problems(), ...$dup];
            $item->issues = $issues ?: null;
            $item->is_valid = ! $issues;
        });
    }

    /**
     * قاعدة التسمية (TAS-3103): «العلامة + المنتج + النوع/النكهة + الحجم» بالعربية والإنجليزية،
     * مثل «المراعي حليب طازج كامل الدسم 1 لتر» / «Almarai Fresh Full Fat Milk 1L».
     * الصنف السائب بالكيلو بلا علامة ولا حجم، والعلامة والحجم مطلوبان حسب المكتبة (requires_brand/requires_size).
     *
     * @return list<string> مفاتيح ISSUES
     */
    public function problems(?ProductLibrary $library = null): array
    {
        $library ??= $this->library;
        $loose = $this->unit === 'kg' && ! $this->net_amount;
        $name = (string) $this->name;
        $en = (string) $this->name_en;
        $arabic = preg_match_all('/\p{Arabic}/u', $name);
        $issues = [];
        if (! $arabic || preg_match_all('/\p{Latin}/u', $name) > $arabic) {
            $issues[] = 'ar';
        }
        if ($en === '' || preg_match('/\p{Arabic}/u', $en) || ! preg_match('/\p{Latin}{2}/u', $en)) {
            $issues[] = 'en';
        }
        if (($library->requires_brand ?? true) && ! $loose && (! $this->brand || ! $this->brand_en)) {
            $issues[] = 'brand';
        }
        if (($library->requires_size ?? true) && ! $loose && ! $this->net_amount) {
            $issues[] = 'size';
        }
        $starts = fn (string $text, ?string $brand) => ! $brand || str_starts_with(self::fold($text), self::fold($brand));
        $ends = fn (string $text, string $size) => str_ends_with(self::fold($text), self::fold($size));
        if (! array_intersect($issues, ['ar', 'en']) && (! $starts($name, $this->brand) || ! $starts($en, $this->brand_en)
            || ($this->net_amount && (! $ends($name, (string) $this->sizeText(true)) || ! $ends($en, (string) $this->sizeText(false)))))) {
            $issues[] = 'pattern';
        }
        if (! $this->category || $this->category === \App\Services\LibraryImport\OpenFoodFacts::OTHER[0]) {
            $issues[] = 'category';
        }
        // رموز تعبيرية أو أحرف تحكم، أو اسم إنجليزي بأحرف كبيرة كله (أكثر من كلمتين)
        if (preg_match('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\p{Cc}]|\s{2}/u', $name.' '.$en)
            || (preg_match_all('/\b[A-Z]{3,}\b/u', $en) >= 3 && ! preg_match('/[a-z]/', $en))) {
            $issues[] = 'symbols';
        }

        return $issues;
    }

    /** الحجم في الاسم: «330 مل × 40» / «330ml x 40»، و«24 حبة» / «24 pcs» */
    public function sizeText(bool $arabic): ?string
    {
        return self::formatSize($this->net_amount, $this->net_unit, $this->pack, $arabic);
    }

    public static function formatSize(?float $amount, ?string $unit, ?int $pack, bool $arabic): ?string
    {
        if (! $amount || ! isset(Product::NET_UNITS[$unit])) {
            return null;
        }
        $n = rtrim(rtrim(number_format($amount, 3, '.', ''), '0'), '.');
        // العدد من 3 إلى 10 بالجمع: «10 حبات»، وغيره «24 حبة»
        $label = $unit === 'pc' && $amount >= 3 && $amount <= 10 && floor($amount) == $amount ? 'حبات' : Product::NET_UNITS[$unit];
        $text = $arabic ? $n.' '.$label : $n.self::NET_UNITS_EN[$unit];

        return $pack > 1 ? $text.($arabic ? ' × ' : ' x ').$pack : $text;
    }

    /** الاسم من أجزائه بالقاعدة: العلامة (إن لم تكن في أوله) + المنتج + الحجم */
    public static function compose(?string $brand, string $product, ?float $amount, ?string $unit, ?int $pack, bool $arabic): string
    {
        $product = trim(preg_replace('/\s+/u', ' ', $product));
        $prefix = $brand && ! str_starts_with(self::fold($product), self::fold($brand)) ? $brand.' ' : '';

        return trim($prefix.$product.' '.self::formatSize($amount, $unit, $pack, $arabic));
    }

    /**
     * نص البحث المطبّع (TAS-2983): أحرف صغيرة، وتوحيد الألف والتاء المربوطة والألف المقصورة، وحذف التشكيل والتطويل،
     * والأرقام العربية إلى لاتينية. يُطبَّق على النص المحفوظ وعلى كلمات البحث معًا.
     */
    public static function fold(?string $text): string
    {
        $t = mb_strtolower((string) $text);
        $t = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $t);
        $t = strtr($t, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ی' => 'ي', 'ک' => 'ك', 'ؤ' => 'و', 'ئ' => 'ي',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);

        return trim(preg_replace('/\s+/u', ' ', $t));
    }

    public function library(): BelongsTo
    {
        return $this->belongsTo(ProductLibrary::class, 'product_library_id');
    }

    public function label(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }

    /** العلامة بلغة الواجهة، وإلا المتاحة منهما */
    public function brandLabel(): ?string
    {
        return app()->getLocale() === 'en' ? ($this->brand_en ?: $this->brand) : ($this->brand ?: $this->brand_en);
    }

    public function categoryLabel(): ?string
    {
        return app()->getLocale() === 'en' && $this->category_en ? $this->category_en : $this->category;
    }

    /** الحجم للعرض: «1 لتر»، «500 غ» */
    public function sizeLabel(): ?string
    {
        return $this->sizeText(app()->getLocale() !== 'en');
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? route('library.image', basename($this->image_path)) : ($this->image_url ?: null);
    }
}
