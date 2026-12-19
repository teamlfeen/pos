<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ميزة لدى شريك (TAS-2984): نسبة أو مبلغ أو عرض خاص، على كل المشتريات أو قسم أو صنف، بحد أدنى وسقف وعدد مرات وخطط */
class DiscountBenefit extends Model
{
    use HasPublicId;

    public const TYPES = ['percent' => 'نسبة خصم', 'amount' => 'مبلغ خصم', 'offer' => 'عرض خاص'];

    public const SCOPES = ['all' => 'كل المشتريات', 'category' => 'قسم أو فئة خدمات', 'item' => 'صنف أو خدمة'];

    public const PERIODS = ['day' => 'في اليوم', 'month' => 'في الشهر', 'year' => 'في السنة', 'card' => 'طوال مدة البطاقة'];

    protected $guarded = ['id'];

    /** قيم الجدول الافتراضية على النموذج الجديد قبل إعادة قراءته */
    protected $attributes = ['is_active' => true, 'type' => 'percent', 'scope' => 'all', 'value' => 0, 'sort' => 0];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'original_price' => 'decimal:2', 'min_spend' => 'decimal:2', 'max_discount' => 'decimal:2',
            'plan_ids' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(DiscountPartner::class, 'discount_partner_id');
    }

    public function displayTitle(): string
    {
        return app()->getLocale() === 'en' && $this->title_en ? $this->title_en : $this->title;
    }

    /** الميزة سارية اليوم (مفعّلة وداخل مدتها) */
    public function running(?string $today = null): bool
    {
        $today ??= now(config('app.display_timezone'))->toDateString();

        return $this->is_active && (! $this->starts_on || $this->starts_on->toDateString() <= $today) && (! $this->ends_on || $this->ends_on->toDateString() >= $today);
    }

    public function forPlan(int $planId): bool
    {
        return ! $this->plan_ids || in_array($planId, array_map('intval', $this->plan_ids), true);
    }

    /** الشارة المختصرة: «20%» أو «50 ر.س» أو «عرض» */
    public function badge(string $currency): string
    {
        $n = rtrim(rtrim(number_format((float) $this->value, 2), '0'), '.');

        return match ($this->type) {
            'percent' => $n.'%',
            'amount' => $n.' '.$currency,
            default => app()->getLocale() === 'en' ? 'Offer' : 'عرض',
        };
    }

    /** الخصم على فاتورة بقيمة $bill (العرض الخاص يُدخل الشريك قيمته) */
    public function discountOn(float $bill, ?float $manual = null): float
    {
        $d = match ($this->type) {
            'percent' => $bill * (float) $this->value / 100,
            'amount' => (float) $this->value,
            default => (float) ($manual ?? 0),
        };
        if ($this->max_discount !== null) {
            $d = min($d, (float) $this->max_discount);
        }

        return round(max(0, min($d, $bill)), 2);
    }
}
