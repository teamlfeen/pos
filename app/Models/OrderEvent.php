<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حدث في سجل الطلب (TAS-3928): الإلغاء وسببه، والاسترجاع، والقبول والرفض، ونقل التذكرة في المطبخ، ومن قام به */
class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    public const EVENTS = [
        'accepted' => 'قُبل الطلب', 'rejected' => 'رُفض الطلب', 'kitchen_preparing' => 'بدأ التحضير', 'kitchen_ready' => 'جاهز',
        'kitchen_served' => 'قُدّم', 'kitchen_ack' => 'أقرّ المطبخ بالإلغاء', 'cancelled' => 'أُلغي الطلب', 'items_cancelled' => 'أُلغيت أصناف', 'returned' => 'مرتجع',
        'refund_requested' => 'طلب العميل الاسترجاع', 'refund_approved' => 'وافق المتجر على الاسترجاع', 'refund_rejected' => 'رفض المتجر الاسترجاع',
    ];

    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** يسجّل الحدث على طلب المطعم أو طلب المتجر */
    public static function log(RestaurantOrder|OnlineOrder $order, string $event, ?User $user = null, ?string $note = null): self
    {
        return self::create([
            'establishment_id' => $order->establishment_id,
            ($order instanceof RestaurantOrder ? 'restaurant_order_id' : 'online_order_id') => $order->id,
            'event' => $event, 'user_id' => $user?->id, 'note' => $note !== null ? mb_substr($note, 0, 255) : null,
        ]);
    }
}
