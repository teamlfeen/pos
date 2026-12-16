<?php

namespace App\Models;

use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * تسليم لطلب إلكتروني (TAS-2928): ملف خاص على القرص المحلي أو رابط https. العميل يفتحه من صفحة تتبع طلبه برمز لا يُخمَّن،
 * والتاجر يراه في صفحة الطلب. يضيفه التاجر من صفحة الطلب أو المساعد الذكي بـ deliver_order_file (OrderDeliverables)،
 * والنص (BUG-4238) يُعرض في صفحة العميل مع زر نسخ.
 */
class OrderDeliverable extends Model
{
    protected $guarded = ['id'];

    public const KINDS = ['file' => 'ملف', 'link' => 'رابط', 'text' => 'نص'];

    protected static function booted(): void
    {
        static::creating(fn (OrderDeliverable $d) => $d->token ??= Str::random(40));
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OnlineOrderItem::class, 'online_order_item_id');
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(McpGrant::class, 'mcp_grant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** رابط العميل: الرابط نفسه، أو تحميل الملف عبر نطاق المتجر */
    public function href(): ?string
    {
        if ($this->kind === 'text') {
            return null;
        }

        return $this->kind === 'link' ? (string) $this->url : StoreDomain::route('store.deliverable', $this->token);
    }
}
