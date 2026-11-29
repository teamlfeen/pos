<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** بطاقة محفوظة للتجديد التلقائي: رمز التسجيل لدى HyperPay (registration id) لا رقم البطاقة */
class PaymentCard extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected $hidden = ['registration_id'];

    protected function casts(): array
    {
        return ['registration_id' => 'encrypted'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function label(): string
    {
        $brand = match (strtoupper((string) $this->brand)) {
            'MADA' => __('مدى'),
            'VISA' => 'Visa',
            'MASTER' => 'Mastercard',
            default => $this->brand ?: __(OnlinePayment::METHODS[$this->method] ?? $this->method),
        };

        return $brand.' •••• '.$this->last4;
    }

    public function expiryText(): ?string
    {
        return $this->expiry_month && $this->expiry_year ? sprintf('%02d/%d', $this->expiry_month, $this->expiry_year) : null;
    }

    /** تنتهي صلاحية البطاقة قبل التاريخ المعطى (آخر يوم في شهر الانتهاء) */
    public function expiresBefore(\Carbon\CarbonInterface $at): bool
    {
        if (! $this->expiry_month || ! $this->expiry_year) {
            return false;
        }

        return \Carbon\Carbon::create($this->expiry_year, $this->expiry_month, 1)->endOfMonth()->lt($at);
    }
}
