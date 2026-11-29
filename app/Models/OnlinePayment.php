<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** محاولة دفع إلكتروني عبر HyperPay (اشتراك أو إضافة)، من المالك أو من التجديد التلقائي */
class OnlinePayment extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    public const METHODS = ['mada' => 'مدى', 'card' => 'فيزا وماستركارد', 'applepay' => 'Apple Pay'];

    public const STATUSES = [
        'initiated' => ['لم يكتمل', 'badge'],
        'pending' => ['قيد التأكيد', 'badge-warn'],
        'paid' => ['مدفوع', 'badge-good'],
        'failed' => ['مرفوض', 'badge-bad'],
        'expired' => ['منتهٍ', 'badge'],
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'recurring' => 'boolean',
            'save_card' => 'boolean',
            'paid_at' => 'datetime',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(PaymentCard::class, 'payment_card_id');
    }

    public function isFinal(): bool
    {
        return in_array($this->status, ['paid', 'failed', 'expired'], true);
    }

    /** ما دُفع له: اسم الباقة أو الإضافة، مع المدة */
    public function label(): string
    {
        $what = $this->purpose === 'addon'
            ? __(\App\Support\Addons::ALL[$this->addon_key][0] ?? (string) $this->addon_key)
            : ($this->plan?->name ?? __('الاشتراك'));

        return $what.' — '.__(Subscription::CYCLES[$this->cycle] ?? $this->cycle);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status][0] ?? $this->status);
    }

    public function statusBadge(): string
    {
        return self::STATUSES[$this->status][1] ?? 'badge';
    }

    public function methodLabel(): string
    {
        return __(self::METHODS[$this->method] ?? $this->method);
    }
}
