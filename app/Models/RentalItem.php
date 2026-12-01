<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** صنف قابل للتأجير (TAS-2755): أسعار بالساعة واليوم والأسبوع والشهر، وتأمين لكل قطعة، وقطع برقم تسلسلي أو كمية */
class RentalItem extends Model
{
    use HasPublicId;

    /** وحدات السعر وساعاتها (الشهر 30 يومًا) */
    public const PERIODS = ['hour' => 'ساعة', 'day' => 'يوم', 'week' => 'أسبوع', 'month' => 'شهر'];

    public const HOURS = ['hour' => 1, 'day' => 24, 'week' => 168, 'month' => 720];

    public const TRACKING = ['quantity' => 'بالكمية (قطع متماثلة)', 'serial' => 'برقم تسلسلي لكل قطعة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate_hour' => 'decimal:2', 'rate_day' => 'decimal:2', 'rate_week' => 'decimal:2', 'rate_month' => 'decimal:2',
            'deposit' => 'decimal:2', 'replacement_value' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function units(): HasMany
    {
        return $this->hasMany(RentalUnit::class)->orderBy('serial');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RentalContractLine::class);
    }

    public function isSerial(): bool
    {
        return $this->tracking === 'serial';
    }

    /** الأسعار المعرّفة: period => السعر */
    public function rates(): array
    {
        $out = [];
        foreach (array_keys(self::PERIODS) as $p) {
            if ((float) $this->{'rate_'.$p} > 0) {
                $out[$p] = (float) $this->{'rate_'.$p};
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
