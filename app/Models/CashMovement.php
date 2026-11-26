<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** حركة داخل/طالع من الصندوق أو الحساب */
class CashMovement extends Model
{
    public const METHODS = ['cash' => 'نقد', 'card' => 'شبكة', 'transfer' => 'تحويل'];

    public const CATEGORIES = [
        'sale' => 'مبيعات',
        'sale_return' => 'مرتجع مبيعات',
        'purchase' => 'مشتريات',
        'expense' => 'مصروف',
        'deposit' => 'إيداع',
        'withdrawal' => 'سحب',
        'transfer' => 'تحويل بين حسابات',
        'customer_payment' => 'سند قبض من عميل',
        'supplier_payment' => 'سند صرف لمورد',
    ];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // رصيد الحساب يمشي مع كل حركة
        static::created(function (CashMovement $m) {
            FinancialAccount::whereKey($m->financial_account_id)->increment('balance', $m->signedAmount());
        });
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(RegisterSession::class, 'register_session_id');
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(PaymentTerminal::class, 'payment_terminal_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function signedAmount(): float
    {
        return $this->direction === 'in' ? (float) $this->amount : -(float) $this->amount;
    }
}
