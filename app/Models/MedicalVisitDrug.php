<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** دواء في وصفة الزيارة (TAS-2980): يكتبه الطبيب، ويُصرف من نقطة البيع فتُربط به فاتورة الصرف */
class MedicalVisitDrug extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'days' => 'integer'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(MedicalVisit::class, 'medical_visit_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** طريقة الاستعمال في سطر: الجرعة والتكرار والمدة */
    public function usage(): string
    {
        return collect([$this->dose, $this->frequency, $this->days ? self::daysText($this->days) : null])->filter()->join(' · ');
    }

    /** المدة بصيغة العدد العربية: يوم واحد، ويومان، و3–10 أيام، و11 يومًا فأكثر */
    public static function daysText(int $n): string
    {
        return match (true) {
            $n === 1 => __('يوم واحد'), $n === 2 => __('يومان'),
            $n <= 10 => __(':n أيام', ['n' => $n]), default => __(':n يومًا', ['n' => $n]),
        };
    }
}
