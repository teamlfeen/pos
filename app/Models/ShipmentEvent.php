<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حدث في سجل الشحنة (TAS-3370): الحالة الجديدة، والمحطة، والموظف، والملاحظة، وهل وصلت المستلمَ رسالة */
class ShipmentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['notified' => 'boolean'];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(ServicePoint::class, 'service_point_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
