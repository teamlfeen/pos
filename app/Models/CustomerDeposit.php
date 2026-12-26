<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** عربون / دفعة مقدمة من عميل: التزام على المنشأة حتى يُخصم من فاتورة أو يُرد */
class CustomerDeposit extends Model
{
    use HasPublicId;

    public const STATUSES = ['open' => 'قائم', 'used' => 'مستخدم بالكامل', 'refunded' => 'مردود'];

    public const TONES = ['open' => 'badge-warn', 'used' => 'badge-good', 'refunded' => 'badge'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_on' => DateOnly::class, 'expires_on' => DateOnly::class, 'amount' => 'decimal:2', 'taxable' => 'boolean', 'vat_rate' => 'decimal:2', 'vat' => 'decimal:2', 'used_amount' => 'decimal:2', 'refunded_amount' => 'decimal:2'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id')->withoutGlobalScope(CashRegister::CHANNEL);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** فاتورة الدفعة المقدمة الضريبية (386) */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** الضريبة في جزء من العربون (يتوزع بالنسبة، والأخير يأخذ الباقي) */
    public function vatFor(float $amount): float
    {
        if (! $this->invoice_id || (float) $this->amount <= 0) {
            return 0;
        }
        $left = round((float) $this->vat - (float) $this->uses()->sum('vat'), 2);

        return abs($amount - $this->remaining()) < 0.005 ? $left : min($left, round($amount * (float) $this->vat / (float) $this->amount, 2));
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
