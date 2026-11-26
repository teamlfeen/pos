<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** جهاز شبكة (مدى/فيزا) — رقم الجهاز والحساب البنكي اللي يتسوّى فيه */
class PaymentTerminal extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['fee_percent' => 'decimal:3', 'is_active' => 'boolean'];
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
