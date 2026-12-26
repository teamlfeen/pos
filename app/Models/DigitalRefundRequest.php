<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب استرجاع منتج رقمي من العميل (TAS-3960): items = [{online_order_item_id, product_id, name, quantity}] */
class DigitalRefundRequest extends Model
{
    public const STATUSES = ['pending' => 'بانتظار موافقة المتجر', 'approved' => 'تمت الموافقة واسترُد المبلغ', 'rejected' => 'رُفض الطلب'];

    public const TONES = ['pending' => 'badge badge-warn', 'approved' => 'badge badge-good', 'rejected' => 'badge badge-bad'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'amount' => 'decimal:2', 'decided_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'credit_note_id');
    }
}
