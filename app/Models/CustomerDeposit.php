<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** عربون / دفعة مقدمة من عميل: التزام على المنشأة حتى يُخصم من فاتورة أو يُرد */
class CustomerDeposit extends Model
{
    public const STATUSES = ['open' => 'قائم', 'used' => 'مستخدم بالكامل', 'refunded' => 'مردود'];

    public const TONES = ['open' => 'badge-warn', 'used' => 'badge-good', 'refunded' => 'badge'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_on' => DateOnly::class, 'expires_on' => DateOnly::class, 'amount' => 'decimal:2', 'used_amount' => 'decimal:2', 'refunded_amount' => 'decimal:2'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function uses(): HasMany
    {
        return $this->hasMany(CustomerDepositUse::class);
    }

    /** حركة القبض في الصندوق (والرد حركة طالعة مصدرها نفس العربون) */
    public function movements(): MorphMany
    {
        return $this->morphMany(CashMovement::class, 'source');
    }

    public function remaining(): float
    {
        return round((float) $this->amount - (float) $this->used_amount - (float) $this->refunded_amount, 2);
    }

    public function isExpired(): bool
    {
        return $this->status === 'open' && $this->expires_on && $this->expires_on->lt(now(config('app.display_timezone'))->startOfDay());
    }

    /** الحالة بعد أي استخدام/رد */
    public function refreshStatus(): void
    {
        $this->status = $this->remaining() > 0.004 ? 'open' : ((float) $this->refunded_amount > 0 && (float) $this->used_amount < 0.005 ? 'refunded' : 'used');
        $this->save();
    }
}
