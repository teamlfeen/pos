<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** خدمة في الزيارة (كشف، إجراء، دواء يُصرف في العيادة…) وموافقة التأمين عليها */
class MedicalVisitItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'price' => 'decimal:2', 'approved_amount' => 'decimal:2', 'needs_approval' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(InsuranceApproval::class, 'insurance_approval_id');
    }

    public function total(): float
    {
        return round((float) $this->quantity * (float) $this->price, 2);
    }
}
