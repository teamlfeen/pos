<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حركة في محفظة مدفوعات المتجر الإلكتروني: دفعة عميل، ورسوم المنصة، واسترداد (TAS-2771)، وتكلفة شحنات «شحن لفين» (TAS-2858) */
class StoreWalletEntry extends Model
{
    protected $guarded = ['id'];

    public const KINDS = ['payment' => 'دفعة طلب', 'fee' => 'رسوم الدفع', 'refund' => 'استرداد', 'fee_refund' => 'رد رسوم', 'shipping' => 'تكلفة شحنة', 'ship_void' => 'رد تكلفة شحنة', 'transfer' => 'رسوم تحويل التسوية'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'available_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(StorePayout::class, 'store_payout_id');
    }

    /** معلّق (الطلب لم يكتمل أو في مدة الحجز)، أو متاح، أو في تسوية */
    public function state(): string
    {
        return match (true) {
            $this->store_payout_id !== null => 'settled',
            $this->available_at === null || $this->available_at->isFuture() => 'pending',
            default => 'available',
        };
    }
}
