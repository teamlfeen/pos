<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حركة على رصيد الخدمات (TAS-3762): الموجب إضافة والسالب خصم، ومعها الرصيد بعدها ومصدرها */
class ServiceWalletEntry extends Model
{
    public const UPDATED_AT = null;

    /** الإضافة إلى الرصيد */
    public const CREDIT_TYPES = ['topup', 'transfer', 'refund', 'adjust'];

    public const TYPES = [
        'topup' => 'شحن', 'transfer' => 'تحويل من محفظة المدفوعات', 'subscription' => 'اشتراك', 'addon' => 'إضافة',
        'shipment' => 'بوليصة شحن', 'messages' => 'رسائل', 'ai' => 'ذكاء اصطناعي', 'service' => 'خدمة من المنصة',
        'refund' => 'استرداد', 'adjust' => 'تعديل من المنصة',
    ];

    public const SOURCES = ['card' => 'بطاقة', 'mada' => 'مدى', 'applepay' => 'Apple Pay', 'store_wallet' => 'محفظة المدفوعات', 'bank' => 'تحويل بنكي', 'platform' => 'المنصة'];

    /** نوع الحركة لغرض الدفعة الإلكترونية */
    public const PURPOSE_TYPES = ['subscription' => 'subscription', 'addon' => 'addon', 'credits' => 'messages', 'service' => 'service'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'balance_after' => 'decimal:2', 'refunded' => 'decimal:2'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return __(self::TYPES[$this->type] ?? $this->type);
    }

    /** خصم يمكن ردّه (كله أو ما بقي منه) */
    public function refundable(): float
    {
        return (float) $this->amount < 0 ? round(-(float) $this->amount - (float) $this->refunded, 2) : 0.0;
    }
}
