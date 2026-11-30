<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** جهاز شبكة (مدى/فيزا) — رقم الجهاز والحساب البنكي اللي يتسوّى فيه */
class PaymentTerminal extends Model
{
    use HasPublicId, SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = ['connection'];

    protected function casts(): array
    {
        return [
            'fee_percent' => 'decimal:3',
            'is_active' => 'boolean',
            'connection' => 'encrypted:array',
            'last_seen_at' => 'datetime',
            'requirements' => 'array',
        ];
    }

    public function isIntegrated(): bool
    {
        return $this->integration === 'integrated' && $this->driver !== null;
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(TerminalTransaction::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function settlementAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'settlement_account_id');
    }
}
