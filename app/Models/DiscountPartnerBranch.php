<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** فرع شريك في شبكة بطاقات الخصم (TAS-2984): المدينة والحي والعنوان والإحداثيات والهاتف وساعات العمل */
class DiscountPartnerBranch extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(DiscountPartner::class, 'discount_partner_id');
    }

    public function located(): bool
    {
        return $this->lat !== null && $this->lng !== null;
    }

    /** رابط الاتجاهات في خرائط Google */
    public function directionsUrl(): ?string
    {
        return $this->located() ? 'https://www.google.com/maps/dir/?api=1&destination='.$this->lat.','.$this->lng : null;
    }
}
