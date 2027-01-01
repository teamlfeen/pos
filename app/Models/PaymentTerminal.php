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

    /**
     * حساب شبكة مفعّل يكفي للبيع بالشبكة: لكل فرع من نطاقه ليس فيه جهاز مفعّل تنشأ «شبكة يدوية» باسم الحساب
     * (الكاشير يدخل المبلغ في جهازه ويسجّل رقم الموافقة)، فيظهر زر «شبكة» في نقطة البيع بلا تسجيل جهاز.
     */
    public static function ensureManualFor(FinancialAccount $account): void
    {
        if ($account->type !== 'network' || $account->is_active === false) {
            return;
        }
        $branches = Branch::where('establishment_id', $account->establishment_id)
            ->when($account->branch_id && ! $account->all_branches, fn ($q) => $q->whereKey($account->branch_id))->pluck('id');
        foreach ($branches as $branchId) {
            if (self::where('branch_id', $branchId)->where('is_active', true)->exists()) {
                continue;
            }
            $t = self::withTrashed()->firstOrNew(['branch_id' => $branchId, 'terminal_id' => 'M'.$account->id]);
            $t->fill(['settlement_account_id' => $account->id, 'name' => $account->name, 'integration' => 'manual', 'is_active' => true, 'deleted_at' => null])->save();
        }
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
        return $this->belongsTo(CashRegister::class)->withoutGlobalScope(CashRegister::CHANNEL);
    }

    public function settlementAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'settlement_account_id');
    }
}
