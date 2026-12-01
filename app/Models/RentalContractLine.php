<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سطر عقد الإيجار: الصنف والقطعة أو الكمية، والإيجار عن المدة، والتأمين، وحالة الإرجاع ورسومها */
class RentalContractLine extends Model
{
    public const CONDITIONS = ['ok' => 'سليمة', 'damaged' => 'تالفة', 'missing' => 'ناقصة'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unit_rent' => 'decimal:2', 'amount' => 'decimal:2', 'deposit' => 'decimal:2', 'damage_fee' => 'decimal:2', 'late_fee' => 'decimal:2'];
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

    /** المدة المحسوبة بلغة العرض («أسبوع و3 أيام»)، من التركيبة المحفوظة week:1|day:3 */
    public function periodText(): string
    {
        return \App\Services\Rentals::describe(\App\Services\Rentals::parts((string) $this->breakdown));
    }

    public function label(): string
    {
        return $this->item?->displayName().($this->unit ? ' — '.$this->unit->serial : '');
    }
}
