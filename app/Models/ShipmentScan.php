<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مسح قطعة في محطة أو كشف أو جولة (TAS-3370، المرحلة 3). السجل لا يُعدَّل */
class ShipmentScan extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = ['inbound' => 'استلام في المحطة', 'load' => 'تحميل', 'unload' => 'تفريغ', 'run' => 'إسناد لمندوب'];

    protected $guarded = ['id'];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function piece(): BelongsTo
    {
        return $this->belongsTo(ShipmentPiece::class, 'piece_id');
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
