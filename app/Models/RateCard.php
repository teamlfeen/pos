<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * قائمة أسعار لدى شركة الشحن (TAS-3370): النطاق (any = كل الشحنات، same = داخل المدينة، other = بين المدن،
 * route = من مدينة إلى مدينة)، والسعر الأساسي حتى base_weight ثم سعر كل كيلو زائد، ورسوم الدفع عند الاستلام
 * (ثابتة ونسبة من المبلغ)، وmethod_fees = فرق السعر لكل طريقة تسليم (سالب للخصم، مثل الخزانة أرخص من الباب).
 * party_id = عقد خاص لتاجر، وshipment_type_id = لنوع شحن واحد.
 */
class RateCard extends Model
{
    use HasPublicId;

    public const SCOPES = ['any' => 'كل الشحنات', 'same' => 'داخل المدينة', 'other' => 'بين المدن', 'route' => 'مسار محدد'];

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true, 'scope' => 'any'];

    protected function casts(): array
    {
        return ['method_fees' => 'array', 'is_active' => 'boolean', 'base_weight' => 'float', 'base_price' => 'float',
            'extra_kg_price' => 'float', 'cod_fee' => 'float', 'cod_percent' => 'float'];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ShipmentType::class, 'shipment_type_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withTrashed();
    }

    public function scopeLabel(): string
    {
        return $this->scope === 'route' ? $this->from_city.' ← '.$this->to_city : __(self::SCOPES[$this->scope] ?? $this->scope);
    }
}
