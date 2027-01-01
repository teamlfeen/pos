<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تقييم مشترٍ موثّق لمنتج في طلب مكتمل من المتجر (TAS-2843) */
class ProductReview extends Model
{
    use HasPublicId;

    public const STATUSES = ['pending' => 'بانتظار المراجعة', 'published' => 'منشور', 'hidden' => 'مخفي'];

    public const TONES = ['pending' => 'badge badge-warn', 'published' => 'badge badge-good', 'hidden' => 'badge'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'replied_at' => 'datetime', 'edited_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(OnlineStore::class, 'online_store_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OnlineOrderItem::class, 'online_order_item_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withoutGlobalScope('templates');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'variant_id')->withoutGlobalScope('templates');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /** الاسم في المتجر: الحرف الأول ثم نجوم (م***) */
    public function maskedAuthor(): string
    {
        $first = mb_substr(trim($this->author), 0, 1);

        return ($first !== '' ? $first : __('عميل')).'***';
    }
}
