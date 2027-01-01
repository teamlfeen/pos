<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** جلسة جرد لموقع واحد (معرض أو مستودع) */
class StockCount extends Model
{
    use HasPublicId;

    public const STATUSES = ['open' => 'قيد الجرد', 'approved' => 'معتمد', 'cancelled' => 'ملغي'];

    public const SCOPES = ['full' => 'جرد كامل للموقع', 'category' => 'جرد تصنيف'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['blind' => 'boolean', 'approved_at' => 'datetime', 'cancelled_at' => 'datetime', 'shortage_value' => 'float', 'surplus_value' => 'float'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockCountItem::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** ملخص السطور: المعدود، المطابق، العجز والزيادة (كمية وقيمة بالتكلفة) */
    public function summary(): array
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $counted = $items->whereNotNull('counted_quantity');
        $diff = fn ($i) => $i->variance !== null ? (float) $i->variance : (float) $i->counted_quantity - (float) $i->system_quantity;
        $short = $counted->filter(fn ($i) => $diff($i) < -0.0005);
        $plus = $counted->filter(fn ($i) => $diff($i) > 0.0005);

        return [
            'lines' => $items->count(),
            'counted' => $counted->count(),
            'matched' => $counted->count() - $short->count() - $plus->count(),
            'short_lines' => $short->count(),
            'plus_lines' => $plus->count(),
            'short_value' => $short->sum(fn ($i) => -$diff($i) * (float) $i->unit_cost),
            'plus_value' => $plus->sum(fn ($i) => $diff($i) * (float) $i->unit_cost),
            'system_value' => $items->sum(fn ($i) => (float) $i->system_quantity * (float) $i->unit_cost),
            'progress' => $items->count() ? $counted->count() / $items->count() * 100 : 0,
        ];
    }

    /** نطاق الجرد للعرض: كامل، أو تصنيف، أو ظروف تخزين (TAS-2887) */
    public function scopeLabel(bool $long = false): string
    {
        return match ($this->scope) {
            'category' => __('تصنيف: :name', ['name' => $this->category?->name]),
            'storage' => __('التخزين: :name', ['name' => __(Product::STORAGE[$this->storage][0] ?? (string) $this->storage)]),
            default => $long ? __('جرد كامل للموقع') : __('كامل'),
        };
    }
}
