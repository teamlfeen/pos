<?php

namespace App\Models;

use App\Support\ActivityCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activity extends Model
{
    /** الفئة تحدد السلوك: التجزئة (المعرض والمستودع) أو وضع المطعم (الطاولات والمطبخ) */
    public const MODES = ['retail' => 'التجزئة', 'restaurant' => 'المطاعم والمقاهي', 'courier' => 'الشحن والتوصيل'];

    /**
     * طرق البيع للأنشطة الفعّالة في المنشأة (retail، restaurant، courier). القائمة والصفحة تسألان عنها في الطلب نفسه،
     * فتُحفظ للطلب الحالي ولنسخة المنشأة نفسها (WeakMap: طلب جديد أو نسخة جديدة يقرآن من القاعدة) @return list<string>
     */
    public static function activeModes(?Establishment $est): array
    {
        return self::active($est)->pluck('mode')->unique()->values()->all();
    }

    /**
     * الأنشطة الفعّالة للمنشأة (mode وkind وis_primary)، مقروءة مرة واحدة للطلب ولنسخة المنشأة (TAS-3771): الصفحة الواحدة
     * كانت تسأل عنها خمس مرات بأشكال مختلفة (الأقسام، والنوع الافتراضي، وملاءمة الإضافات، والهدايا، والتفصيل)
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function active(?Establishment $est): \Illuminate\Support\Collection
    {
        if (! $est) {
            return collect();
        }
        self::$memo ??= new \WeakMap;
        $perRequest = self::$memo[request()] ??= new \WeakMap;

        return $perRequest[$est] ??= static::query()->where(['establishment_id' => $est->id, 'is_active' => true])->orderBy('id')->get(['id', 'mode', 'kind', 'is_primary']);
    }

    private static ?\WeakMap $memo = null;

    /** الأنشطة الفعلية حسب طريقة البيع (من دليل الأنشطة App\Support\ActivityCatalog): [mode => [kind => label]] */
    public static function kinds(?string $mode = null): array
    {
        return $mode === null
            ? array_map(fn ($m) => ActivityCatalog::kinds($m), array_combine(array_keys(self::MODES), array_keys(self::MODES)))
            : ActivityCatalog::kinds($mode);
    }

    /** تصنيفات البداية للنشاط عند إنشاء المتجر (القالب) */
    public static function starterCategories(?string $kind): array
    {
        return ActivityCatalog::starters($kind);
    }

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // حفظ نشاط أو حذفه في الطلب نفسه يعيد قراءة Activity::active (التحديث الجماعي بلا أحداث يحتاج نسخة منشأة جديدة)
        static::saved(fn () => self::$memo = null);
        static::deleted(fn () => self::$memo = null);
        // كل نشاط له نوع فعلي تحت فئته (الإنشاء القديم بلا نوع يأخذ النوع الافتراضي)
        static::saving(function (self $a) {
            if (! isset(self::kinds($a->mode)[$a->kind ?? ''])) {
                $a->kind = self::guessKind((string) $a->mode, (string) $a->name);
            }
        });
        // أول نشاط للمنشأة يصير رئيسيًا، وتغيّر نوع الرئيسي يُنسخ إلى المنشأة (business_mode/business_kind)
        static::saved(function (self $a) {
            if (! $a->is_primary && ! static::query()->where('establishment_id', $a->establishment_id)->where('is_primary', true)->exists()) {
                $a->makePrimary();
            } elseif ($a->is_primary && $a->wasChanged(['kind', 'mode', 'is_primary'])) {
                Establishment::query()->whereKey($a->establishment_id)->update(['business_mode' => $a->mode, 'business_kind' => $a->kind]);
            }
        });
    }

    /** يجعل النشاط رئيسيًا للمنشأة (واحد فقط، وفعّال دائمًا)، والسابق يصير فرعيًا */
    public function makePrimary(): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () {
            static::query()->where('establishment_id', $this->establishment_id)->whereKeyNot($this->id)->where('is_primary', true)->update(['is_primary' => false]);
            static::query()->whereKey($this->id)->update(['is_primary' => true, 'is_active' => true]);
            $this->forceFill(['is_primary' => true, 'is_active' => true])->syncOriginal();
            Establishment::query()->whereKey($this->establishment_id)->update(['business_mode' => $this->mode, 'business_kind' => $this->kind]);
        });
    }

    public static function defaultKind(string $mode): string
    {
        return array_key_first(self::kinds($mode) ?: self::kinds('retail'));
    }

    public static function kindLabel(?string $kind): string
    {
        return ActivityCatalog::kinds()[$kind] ?? '';
    }

    /** النوع من اسم قديم (للترحيل): يطابق تسمية أحد أنواع الفئة، وإلا النوع الافتراضي */
    public static function guessKind(string $mode, string $name): string
    {
        $kinds = self::kinds($mode) ?: self::kinds('retail');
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
        return ['is_active' => 'boolean', 'is_primary' => 'boolean'];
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
