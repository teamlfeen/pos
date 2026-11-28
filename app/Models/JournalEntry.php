<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** قيد يومية (تلقائي من مستند، أو يدوي، أو افتتاحي) */
class JournalEntry extends Model
{
    public const KINDS = ['auto' => 'تلقائي', 'manual' => 'يدوي', 'opening' => 'افتتاحي', 'closing' => 'إقفال سنة'];

    public const SOURCE_KINDS = [
        'sale' => 'فاتورة مبيعات', 'credit_note' => 'مرتجع مبيعات', 'prepayment' => 'فاتورة دفعة مقدمة', 'prepayment_refund' => 'رد دفعة مقدمة', 'cogs' => 'تكلفة المبيعات',
        'purchase' => 'فاتورة مشتريات', 'purchase_return' => 'مردود مشتريات', 'cash' => 'حركة صندوق/حساب',
        'payroll' => 'استحقاق رواتب', 'stock' => 'حركة مخزون', 'opening_cash' => 'رصيد افتتاحي لحساب مالي',
        'opening_stock' => 'مخزون افتتاحي',
        'asset_purchase' => 'إضافة أصل ثابت', 'asset_disposal' => 'استبعاد أصل ثابت', 'depreciation' => 'إهلاك الأصول', 'loyalty' => 'نقاط الولاء', 'vat_settlement' => 'تسوية إقرار الضريبة',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entry_date' => DateOnly::class, 'total' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function isVoid(): bool
    {
        return $this->status === 'void';
    }

    public function typeLabel(): string
    {
        return __($this->kind === 'auto' ? (self::SOURCE_KINDS[$this->source_kind] ?? 'تلقائي') : self::KINDS[$this->kind]);
    }

    /** رابط المستند الأصلي (لو له شاشة) */
    public function sourceUrl(): ?string
    {
        if (! $this->source_type || ! $this->source_id) {
            return null;
        }

        return match ($this->source_type) {
            'invoice' => route('invoices.show', $this->source_id),
            'purchase' => route('purchases.show', $this->source_id),
            'stock_count' => route('stock-counts.show', $this->source_id),
            'transfer' => route('transfers.show', $this->source_id),
            'payroll_run' => route('hr.payroll.show', $this->source_id),
            'fiscal_year' => route('accounting.years'),
            'fixed_asset' => route('accounting.assets.show', $this->source_id),
            'depreciation_run' => route('accounting.assets'),
            'vat_return' => route('accounting.vat'),
            default => null,
        };
    }
}
