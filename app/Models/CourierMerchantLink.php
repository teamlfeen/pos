<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ربط تاجر بشركة الشحن (TAS-3370، المرحلة 6): التاجر عميل لدى الشركة (party) بعقد أسعاره، ويضع مفتاح الربط في إعدادات
 * الشحن بمتجره على لفين فتُنشأ شحناته لدى الشركة مباشرة. المفتاح يُحفظ ببصمته فقط، وkey_hint آخر 4 أحرف منه للتعرّف عليه.
 */
class CourierMerchantLink extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_used_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withTrashed();
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ShipmentType::class, 'shipment_type_id');
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Establishment::class, 'merchant_establishment_id');
    }
}
