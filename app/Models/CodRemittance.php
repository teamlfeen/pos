<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * كشف تسوية تاجر لدى شركة الشحن (TAS-3370، المرحلة 7): المحصَّل من شحناته عند التسليم ناقص رسوم شحنها = الصافي
 * (موجب يُدفع للتاجر، وسالب يحصَّل منه). draft حتى تأكيد الدفع، ثم paid بقيده في الدفاتر.
 */
class CodRemittance extends Model
{
    use HasPublicId;

    public const STATUSES = ['draft' => 'مسودة', 'paid' => 'مدفوع'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['period_from' => 'date', 'period_to' => 'date', 'paid_at' => 'datetime',
            'collected' => 'float', 'fees' => 'float', 'net' => 'float'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id')->withTrashed();
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class, 'remittance_id');
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }
}
