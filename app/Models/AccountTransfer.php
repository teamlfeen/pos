<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** سند تحويل بين حسابين ماليين */
class AccountTransfer extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'fee' => 'decimal:2', 'transfer_date' => 'date', 'cancelled_at' => 'datetime'];
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'from_account_id')->withTrashed();
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'to_account_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(CashMovement::class, 'source');
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }
}
