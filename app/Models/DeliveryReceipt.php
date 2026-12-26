<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سند استلام العميل (TAS-2757): سند واحد لكل فاتورة، ومستلم حين يُحفظ التوقيع أو صورة السند الموقّع */
class DeliveryReceipt extends Model
{
    /** سبب إنشاء السند */
    public const REASONS = [
        'amount' => 'فاتورة فوق المبلغ المحدد',
        'product' => 'صنف يتطلب سند استلام',
        'category' => 'تصنيف يتطلب سند استلام',
        'courier' => 'تسليم بمندوب المتجر',
        'manual' => 'أُنشئ من الفاتورة',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime', 'last_printed_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }

    /** [لون الشارة، النص] */
    public function badge(): array
    {
        return $this->isSigned() ? ['good', __('مستلم')] : ['warn', __('غير مستلم')];
    }
}
