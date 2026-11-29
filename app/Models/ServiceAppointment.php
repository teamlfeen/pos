<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** موعد في مركز صيانة: محجوز ← حضر (يصير أمر شغل) أو ملغي أو لم يحضر */
class ServiceAppointment extends Model
{
    use HasPublicId;

    public const STATUSES = ['booked' => 'محجوز', 'arrived' => 'حضر', 'cancelled' => 'ملغي', 'no_show' => 'لم يحضر'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }
}
