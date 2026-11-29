<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** حساب في دليل الحسابات */
class LedgerAccount extends Model
{
    use HasPublicId;

    public const TYPES = [
        'asset' => 'أصول', 'liability' => 'خصوم', 'equity' => 'حقوق ملكية', 'revenue' => 'إيرادات', 'expense' => 'مصروفات',
    ];

    /** طبيعة الحساب: الأصول والمصروفات مدينة، والباقي دائن */
    public const DEBIT_NATURE = ['asset', 'expense'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_group' => 'boolean', 'is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }

    public function isDebitNature(): bool
    {
        return in_array($this->type, self::DEBIT_NATURE, true);
    }

    /** الرصيد بطبيعة الحساب (موجب = على طبيعته) */
    public function natural(float $debit, float $credit): float
    {
        return round($this->isDebitNature() ? $debit - $credit : $credit - $debit, 2);
    }

    public function label(): string
    {
        return $this->code.' — '.$this->name;
    }
}
