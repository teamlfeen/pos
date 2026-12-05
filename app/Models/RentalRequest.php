<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب استئجار من منيو التأجير الإلكتروني (TAS-3005): ينتظر في نقطة التأجير حتى يحمّله الكاشير في عقد أو يرفضه */
class RentalRequest extends Model
{
    use HasPublicId;

    public const STATUSES = ['pending' => 'جديد', 'accepted' => 'قيد التنفيذ', 'done' => 'صدر العقد', 'rejected' => 'مرفوض'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'items' => 'array', 'services' => 'array', 'identity' => 'array',
            'delivery_fee' => 'decimal:2', 'estimate' => 'decimal:2', 'handled_at' => 'datetime'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(RentalContract::class, 'rental_contract_id');
    }
}
