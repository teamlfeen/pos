<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\StorePayments;
use App\Support\Addons;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** محاولة دفع إلكتروني: اشتراك أو إضافة عبر HyperPay (من المالك أو التجديد التلقائي)، أو طلب في المتجر الإلكتروني (البطاقات وتابي وتمارا) */
class OnlinePayment extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    public const METHODS = ['mada' => 'مدى', 'card' => 'فيزا وماستركارد', 'applepay' => 'Apple Pay', 'wallet' => 'رصيد الخدمات'];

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
            'list_amount' => 'decimal:2',
            'breakdown' => 'array',
            'discount' => 'decimal:2',
            'recurring' => 'boolean',
            'save_card' => 'boolean',
            'paid_at' => 'datetime',
            'link_expires_at' => 'datetime',
            'fee' => 'decimal:2',
            'fee_vat' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'refunded_at' => 'datetime',
            'released_at' => 'datetime',
            'provider_settled_at' => 'datetime',
            'provider_fee' => 'decimal:2',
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

    /** طلب المتجر الإلكتروني (purpose = store_order) */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    /** فاتورة نقطة البيع التي يسددها رابط الدفع (TAS-3003)، والطلب حينها null */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** رابط دفع نقطة البيع الذي بدأت منه الدفعة (TAS-3017)، وقد يسبق إصدار الفاتورة */
    public function payRequest(): BelongsTo
    {
        return $this->belongsTo(PayRequest::class);
    }

    /** دفعة من رابط نقطة البيع (على فاتورة صادرة، أو على طلب ينتظر الدفع قبل إصدارها) */
    public function forPos(): bool
    {
        return $this->invoice_id !== null || $this->pay_request_id !== null;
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
    /** طلب خدمة المنصة المدفوع بهذه الدفعة (TAS-3147) */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function label(): string
    {
        if ($this->purpose === 'store_order') {
            return $this->forPos() ? __('فاتورة نقطة البيع').' '.($this->invoice?->number ?? $this->payRequest?->reference() ?? '') : __('طلب المتجر الإلكتروني').' '.($this->order?->number ?? '');
        }
        if ($this->purpose === 'credits') {
            return __('رصيد الرسائل — :amount ريال', ['amount' => number_format((float) $this->credits, 2)]);
        }
        if ($this->purpose === 'service') {
            return $this->serviceOrder?->title() ?? __('خدمة');
        }
        $what = $this->purpose === 'addon'
            ? __(Addons::name((string) $this->addon_key))
            : ($this->plan?->label() ?? __('الاشتراك'));

        return $what.' — '.__(($this->purpose === 'addon' ? AddonSubscription::CYCLES : Subscription::CYCLES)[$this->cycle] ?? $this->cycle);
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
        if ($this->purpose === 'store_order') {
            return StorePayments::labelFor($this->provider, $this->brand, $this->card_network);
        }

        if (isset(\App\Payments\Bnpl::NAMES[$this->provider])) {
            return __(\App\Payments\Bnpl::NAMES[$this->provider]); // تابي أو تمارا (TAS-3178)
        }
        // نوع البطاقة الفعلي من البوابة (paymentBrand) بدل اسم الطريقة العام «فيزا وماستركارد»
        $brand = ['MADA' => 'مدى', 'VISA' => 'فيزا', 'MASTER' => 'ماستركارد', 'APPLEPAY' => 'Apple Pay'][strtoupper((string) $this->brand)] ?? null;

        return __($brand ?? self::METHODS[$this->method] ?? $this->method);
    }
}
