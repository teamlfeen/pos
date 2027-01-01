<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * طلب وصل من منصة توصيل (TAS-3065): جديد ← مقبول (طلب مطعم توصيل وتذكرة مطبخ) ← جاهز ← استلمه المندوب (فاتورة على حساب المنصة).
 * items: سطور المنصة بعد الربط {external_id, name, quantity, price, product_id|null, remark}.
 */
class DeliveryOrder extends Model
{
    use HasPublicId;

    public const STATUSES = [
        'new' => 'جديد', 'accepted' => 'قيد التحضير', 'ready' => 'جاهز للاستلام',
        'completed' => 'استلمه المندوب', 'rejected' => 'مرفوض', 'cancelled' => 'ملغي',
    ];

    public const TONES = [
        'new' => 'badge badge-warn', 'accepted' => 'badge', 'ready' => 'badge badge-good',
        'completed' => 'badge', 'rejected' => 'badge badge-bad', 'cancelled' => 'badge badge-bad',
    ];

    /** الحالات التي يعمل عليها الفرع (تظهر في شاشة الطلبات الحية) */
    public const LIVE = ['new', 'accepted', 'ready'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'items' => 'array', 'payload' => 'array', 'paid' => 'boolean',
            'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'delivery_fee' => 'decimal:2', 'total' => 'decimal:2',
            'pickup_at' => 'datetime', 'accepted_at' => 'datetime', 'ready_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    /** أصناف لم تُربط بصنف في المنيو (لا تصل المطبخ ولا الفاتورة حتى تُربط) */
    public function unmapped(): array
    {
        return array_values(array_filter($this->items ?? [], fn ($i) => empty($i['product_id'])));
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(DeliveryChannel::class, 'delivery_channel_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function restaurantOrder(): BelongsTo
    {
        return $this->belongsTo(RestaurantOrder::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
