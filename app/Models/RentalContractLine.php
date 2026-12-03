<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سطر عقد الإيجار: الصنف والقطعة أو الكمية، والإيجار عن المدة، والتأمين، وحالة الإرجاع ورسومها */
class RentalContractLine extends Model
{
    /** طريقة استلام السطر (TAS-3004): null = يستلمه الآن من فرع الصندوق */
    public const FULFILMENTS = ['now' => 'يستلمه الآن', 'later' => 'يستلمه لاحقًا', 'delivery' => 'توصيل', 'location' => 'من موقع آخر'];

    public const CONDITIONS = ['ok' => 'سليمة', 'damaged' => 'تالفة', 'missing' => 'ناقصة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unit_rent' => 'decimal:2', 'amount' => 'decimal:2', 'deposit' => 'decimal:2', 'damage_fee' => 'decimal:2', 'late_fee' => 'decimal:2', 'invoiced' => 'decimal:2', 'discount' => 'decimal:2', 'handed_at' => 'datetime', 'returned_at' => 'datetime'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(RentalContract::class, 'rental_contract_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(RentalItem::class, 'rental_item_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(RentalUnit::class, 'rental_unit_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** المدة المحسوبة بلغة العرض («أسبوع و3 أيام»)، من التركيبة المحفوظة week:1|day:3 (ووحدات التاجر x1:2) */
    public function periodText(): string
    {
        return \App\Services\Rentals::describe(\App\Services\Rentals::parts((string) $this->breakdown), $this->item);
    }

    /** مفتاح الاستلام المعروض: now أو later أو delivery أو location */
    public function fulfilmentKey(): string
    {
        return $this->location_id ? 'location' : ($this->fulfilment ?: 'now');
    }

    public function fulfilmentText(): string
    {
        $k = $this->fulfilmentKey();

        return $k === 'location' ? __('من :place', ['place' => $this->location?->name]) : __(self::FULFILMENTS[$k]);
    }

    public function label(): string
    {
        return $this->item?->displayName().($this->unit ? ' — '.$this->unit->serial : '');
    }
}
