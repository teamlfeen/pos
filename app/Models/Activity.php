<?php

namespace App\Models;

use App\Support\ActivityCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activity extends Model
{
    /** الفئة تحدد السلوك: التجزئة (المعرض والمستودع) أو وضع المطعم (الطاولات والمطبخ) */
    public const MODES = ['retail' => 'التجزئة', 'restaurant' => 'المطاعم والمقاهي'];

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
        // كل نشاط له نوع فعلي تحت فئته (الإنشاء القديم بلا نوع يأخذ النوع الافتراضي)
        static::saving(function (self $a) {
            if (! isset(self::kinds($a->mode)[$a->kind ?? ''])) {
                $a->kind = self::guessKind((string) $a->mode, (string) $a->name);
            }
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
