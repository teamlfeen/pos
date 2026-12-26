<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Purchase extends Model
{
    use HasPublicId;

    public const RETURN_REASONS = ['damaged' => 'تالف', 'expired' => 'منتهي أو قريب الانتهاء', 'wrong' => 'غير مطابق للطلب', 'excess' => 'زيادة عن الحاجة', 'quality' => 'مشكلة في الجودة', 'other' => 'سبب آخر'];

    public const REFUND_METHODS = ['credit' => 'خصم من رصيد المورد', 'cash' => 'استرداد نقدي للصندوق', 'transfer' => 'استرداد بتحويل لحساب'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'vat' => 'decimal:2',
            'total' => 'decimal:2',
            'paid' => 'decimal:2',
            'purchase_date' => 'date',
            'due_date' => 'date',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(CashMovement::class, 'source');
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(Purchase::class, 'original_purchase_id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(Purchase::class, 'original_purchase_id');
    }

    public function isReturn(): bool
    {
        return $this->kind === 'purchase_return';
    }

    /** الكمية المرتجعة سابقًا لكل سطر من الفاتورة الأصلية [item_id => qty] */
    public function returnedQuantities(): array
    {
        return PurchaseItem::whereIn('purchase_id', $this->returns()->select('id'))->whereNotNull('original_item_id')
            ->groupBy('original_item_id')->selectRaw('original_item_id, SUM(quantity) q')->pluck('q', 'original_item_id')
            ->map(fn ($q) => (float) $q)->all();
    }

    public function cashRegister(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class)->withoutGlobalScope(CashRegister::CHANNEL);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
