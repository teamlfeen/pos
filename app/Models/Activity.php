<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activity extends Model
{
    /** الفئة تحدد السلوك: التجزئة (المعرض والمستودع) أو وضع المطعم (الطاولات والمطبخ) */
    public const MODES = ['retail' => 'التجزئة', 'restaurant' => 'المطاعم والمقاهي'];

    /** النشاط الفعلي تحت كل فئة: يحدد التسمية والقوالب (تصنيفات البداية) */
    public const KINDS = [
        'retail' => [
            'general' => 'متجر عام',
            'grocery' => 'بقالة',
            'supermarket' => 'سوبر ماركت',
            'auto_parts' => 'قطع غيار',
            'electronics' => 'إلكترونيات',
            'mobiles' => 'جوالات وإكسسوارات',
            'clothing' => 'ملابس',
            'shoes_bags' => 'أحذية وحقائب',
            'perfumes' => 'عطور ومستحضرات تجميل',
            'pharmacy' => 'صيدلية',
            'stationery' => 'مكتبة وقرطاسية',
            'home' => 'أدوات منزلية',
            'building' => 'مواد بناء وعدد',
            'toys_gifts' => 'ألعاب وهدايا',
            'optics' => 'نظارات وبصريات',
            'jewelry' => 'مجوهرات وساعات',
        ],
        'restaurant' => [
            'restaurant' => 'مطعم',
            'cafe' => 'مقهى',
            'bakery' => 'مخبز',
            'sweets' => 'حلويات',
            'juice' => 'عصائر',
            'fast_food' => 'وجبات سريعة',
            'food_truck' => 'عربة طعام',
        ],
    ];

    /** تصنيفات البداية لكل نشاط عند إنشاء المتجر (القالب) */
    public const STARTER_CATEGORIES = [
        'general' => ['عام'],
        'grocery' => ['مواد غذائية', 'مشروبات', 'منظفات', 'ألبان وأجبان'],
        'supermarket' => ['مواد غذائية', 'مشروبات', 'خضار وفواكه', 'ألبان وأجبان', 'منظفات', 'عناية شخصية'],
        'auto_parts' => ['زيوت وفلاتر', 'فرامل', 'كهرباء السيارة', 'إطارات', 'إكسسوارات'],
        'electronics' => ['أجهزة', 'ملحقات', 'كيابل وشواحن', 'صوتيات'],
        'mobiles' => ['جوالات', 'أغطية وحماية', 'شواحن وكيابل', 'سماعات'],
        'clothing' => ['رجالي', 'نسائي', 'أطفال', 'إكسسوارات'],
        'shoes_bags' => ['أحذية رجالية', 'أحذية نسائية', 'حقائب'],
        'perfumes' => ['عطور', 'بخور وعود', 'مستحضرات تجميل', 'عناية'],
        'pharmacy' => ['أدوية', 'عناية شخصية', 'مكملات غذائية', 'أطفال'],
        'stationery' => ['قرطاسية', 'كتب', 'أدوات مدرسية', 'أدوات مكتبية'],
        'home' => ['مطبخ', 'تنظيف', 'تخزين', 'ديكور'],
        'building' => ['عدد يدوية', 'كهرباء', 'سباكة', 'دهانات'],
        'toys_gifts' => ['ألعاب', 'هدايا', 'تغليف'],
        'optics' => ['نظارات طبية', 'نظارات شمسية', 'عدسات', 'ملحقات'],
        'jewelry' => ['ذهب', 'فضة', 'ساعات', 'إكسسوارات'],
        'restaurant' => ['الأطباق الرئيسية', 'المقبلات والسلطات', 'المشروبات الساخنة', 'المشروبات الباردة', 'الحلويات'],
        'cafe' => ['القهوة الساخنة', 'القهوة الباردة', 'الشاي والمشروبات', 'الحلويات والمعجنات'],
        'bakery' => ['الخبز', 'المعجنات', 'الكيك والحلويات', 'المشروبات'],
        'sweets' => ['الحلويات الشرقية', 'الحلويات الغربية', 'الكيك', 'المشروبات'],
        'juice' => ['العصائر الطازجة', 'الكوكتيلات', 'السلطات والفواكه'],
        'fast_food' => ['الوجبات', 'السندويتشات', 'الأطباق الجانبية', 'المشروبات'],
        'food_truck' => ['الوجبات', 'الأطباق الجانبية', 'المشروبات'],
    ];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // كل نشاط له نوع فعلي تحت فئته (الإنشاء القديم بلا نوع يأخذ النوع الافتراضي)
        static::saving(function (self $a) {
            if (! isset(self::KINDS[$a->mode][$a->kind ?? ''])) {
                $a->kind = self::guessKind((string) $a->mode, (string) $a->name);
            }
        });
    }

    public static function defaultKind(string $mode): string
    {
        return array_key_first(self::KINDS[$mode] ?? self::KINDS['retail']);
    }

    public static function kindLabel(?string $kind): string
    {
        foreach (self::KINDS as $kinds) {
            if (isset($kinds[$kind])) {
                return $kinds[$kind];
            }
        }

        return '';
    }

    /** النوع من اسم قديم (للترحيل): يطابق تسمية أحد أنواع الفئة، وإلا النوع الافتراضي */
    public static function guessKind(string $mode, string $name): string
    {
        $kinds = self::KINDS[$mode] ?? self::KINDS['retail'];
        $name = trim($name);
        foreach ($kinds as $key => $label) {
            if ($name !== '' && (mb_strpos($name, $label) !== false || mb_strpos($label, $name) !== false)) {
                return $key;
            }
        }
        if ($mode === 'restaurant' && preg_match('/كوفي|قهوة|كافيه|مقهى/u', $name)) {
            return 'cafe';
        }

        return self::defaultKind($mode);
    }

    /** الفئة › النوع، مثل «التجزئة › سوبر ماركت» */
    public function categoryLabel(): string
    {
        return __(self::MODES[$this->mode] ?? $this->mode);
    }

    public function kindName(): string
    {
        return __(self::kindLabel($this->kind) ?: self::kindLabel(self::defaultKind($this->mode)));
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }
}
