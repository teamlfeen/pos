<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** قطعة في شحنة (TAS-3370): باركودها رقم البوليصة ثم رقم القطعة، ولها ملصق مستقل */
class ShipmentPiece extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['weight' => 'float', 'length' => 'float', 'width' => 'float', 'height' => 'float'];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    /** الأبعاد «ط×ع×ر» بالسنتيمتر، أو null إن لم تُكتب */
    public function dims(): ?string
    {
        return $this->length && $this->width && $this->height
            ? collect([$this->length, $this->width, $this->height])->map(fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.'))->implode('×')
            : null;
    }
}
