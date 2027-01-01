<?php

namespace App\Models;

use App\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** فاتورة شهر لخدمة فرع، مدفوعة بحركة صندوق (مصروف كهرباء وماء على الفرع) */
class BranchUtilityBill extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_on' => DateOnly::class, 'amount' => 'decimal:2'];
    }

    public function utility(): BelongsTo
    {
        return $this->belongsTo(BranchUtility::class, 'branch_utility_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class, 'cash_movement_id');
    }
}
