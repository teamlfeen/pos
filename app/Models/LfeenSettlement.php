<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** تسوية نقاط لفين الشهرية مع متجر (TAS-3375): رسوم ما منحه مقابل قيمة ما استُبدل عنده */
class LfeenSettlement extends Model
{
    public const STATUSES = ['open' => 'مستحقة', 'paid' => 'مدفوعة'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['period_start' => DateOnly::class, 'period_end' => DateOnly::class, 'issued_fee' => 'decimal:2', 'redeemed_value' => 'decimal:2', 'net' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(LfeenPointTransaction::class);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    /** الشهر بالصيغة 2026-11 */
    public function month(): string
    {
        return $this->period_start->format('Y-m');
    }
}
