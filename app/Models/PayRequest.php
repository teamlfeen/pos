<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * رابط LFEEN Pay (TAS-2824): طلب متجر ينتظر الدفع يدفعه شخص آخر من رابط عام، مرة واحدة.
 * أو فاتورة من نقطة البيع (TAS-3003): invoice_id بلا طلب، والطرق التي اختارها الكاشير في methods، والمبلغ في amount.
 */
class PayRequest extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = [
        'open' => ['بانتظار الدفع', 'badge badge-warn'],
        'paid' => ['مدفوع', 'badge badge-good'],
        'expired' => ['منتهٍ', 'badge'],
        'cancelled' => ['ملغى', 'badge'],
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'opened_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'methods' => 'array',
            'amount' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    /** فاتورة نقطة البيع (TAS-3003) */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function forInvoice(): bool
    {
        return $this->invoice_id !== null;
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** الحالة الآن: «بانتظار الدفع» بعد انتهاء صلاحيته منتهٍ، والطلب المدفوع أو المغلق يحدد حالته */
    public function state(): string
    {
        if ($this->status !== 'open') {
            return $this->status;
        }
        if ($this->forInvoice()) {
            return $this->expires_at->isPast() ? 'expired' : 'open';
        }
        $order = $this->order;
        if ($order && ! in_array($order->status, OnlineOrder::UNPAID, true) && $order->status !== 'cancelled' && $order->paid_online) {
            return 'paid';
        }
        if ($order && in_array($order->status, ['unpaid', 'cancelled'], true)) {
            return $this->expires_at->isPast() ? 'expired' : 'cancelled';
        }

        return $this->expires_at->isPast() ? 'expired' : 'open';
    }

    public function stateLabel(): string
    {
        return __(self::STATUSES[$this->state()][0]);
    }

    public function tone(): string
    {
        return self::STATUSES[$this->state()][1];
    }
}
