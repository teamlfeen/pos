<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** صنف قابل للتأجير (TAS-2755): أسعار بالساعة واليوم والأسبوع والشهر، وتأمين لكل قطعة، وقطع برقم تسلسلي أو كمية */
class RentalItem extends Model
{
    use HasPublicId;

    /** وحدات السعر وساعاتها (الشهر 30 يومًا) */
    public const PERIODS = ['hour' => 'ساعة', 'day' => 'يوم', 'week' => 'أسبوع', 'month' => 'شهر'];

    public const HOURS = ['hour' => 1, 'day' => 24, 'week' => 168, 'month' => 720];

    /** اسم الوحدة بلغة العرض (المفتاح «يوم» مترجم days للعدّ في شاشات أخرى، فللوحدة اسمها هنا) */
    public static function periodLabel(string $p): string
    {
        return app()->getLocale() === 'en' ? (['hour' => 'Hour', 'day' => 'Day', 'week' => 'Week', 'month' => 'Month'][$p] ?? $p) : (self::PERIODS[$p] ?? $p);
    }

    public const TRACKING = ['quantity' => 'بالكمية (قطع متماثلة)', 'serial' => 'برقم تسلسلي لكل قطعة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_hour' => 'decimal:2', 'rate_day' => 'decimal:2', 'rate_week' => 'decimal:2', 'rate_month' => 'decimal:2',
            'deposit' => 'decimal:2', 'replacement_value' => 'decimal:2', 'is_active' => 'boolean', 'custom_rates' => 'array'];
    }

    public function units(): HasMany
    {
        return $this->hasMany(RentalUnit::class)->orderBy('serial');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** بطاقة الصنف في المخزون (TAS-3019): الاسم والصور والوصف والمواصفات والتصنيف */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'card_product_id')->withoutGlobalScope('templates');
    }

    /** الملحقات المقترحة مع المعدة (سلك التوصيل مع الدرل)، وكل ملحق معدة تُؤجَّر وحدها أيضًا */
    public function accessories(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'rental_item_accessories', 'rental_item_id', 'accessory_id')->withPivot('sort')->orderBy('rental_item_accessories.sort');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RentalContractLine::class);
    }

    public function isSerial(): bool
    {
        return $this->tracking === 'serial';
    }

    /** الأسعار المعرّفة: period => السعر (الساعة واليوم والأسبوع والشهر، ثم وحدات التاجر x1، x2…) */
    public function rates(): array
    {
        return array_map(fn ($r) => $r['price'], $this->pricing());
    }

    /**
     * كل وحدات السعر المعرّفة للمعدة بساعاتها واسمها (TAS-3004): الأساسية ثم ما يعرّفه التاجر (نصف يوم، نهاية أسبوع، موسم…).
     *
     * @return array<string, array{label: string, hours: int, price: float, custom: bool}>
     */
    public function pricing(): array
    {
        $out = [];
        foreach (self::PERIODS as $p => $label) {
            if ((float) $this->{'rate_'.$p} > 0) {
                $out[$p] = ['label' => self::periodLabel($p), 'hours' => self::HOURS[$p], 'price' => (float) $this->{'rate_'.$p}, 'custom' => false];
            }
        }
        $en = app()->getLocale() === 'en';
        foreach ((array) $this->custom_rates as $r) {
            if (! empty($r['key']) && (int) ($r['hours'] ?? 0) > 0 && (float) ($r['price'] ?? 0) > 0) {
                $out[$r['key']] = ['label' => ($en && ! empty($r['name_en']) ? $r['name_en'] : $r['name']), 'hours' => (int) $r['hours'], 'price' => (float) $r['price'], 'custom' => true];
            }
        }

        return $out;
    }

    /** عدد القطع القابلة للتأجير: القطع المتاحة (غير التالفة أو المفقودة) أو الكمية */
    public function fleet(): int
    {
        return $this->isSerial()
            ? ($this->relationLoaded('units') ? $this->units->where('status', 'available')->count() : $this->units()->where('status', 'available')->count())
            : (int) $this->quantity;
    }

    public function displayName(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }
}
