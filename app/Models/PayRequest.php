<?php

namespace App\Models;

use App\Support\Brand;
use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Builder;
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

    /** حروف الرابط المختصر بلا المتشابه (0/O، 1/l/I) */
    private const SHORT_ALPHABET = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    protected static function booted(): void
    {
        static::creating(fn (self $r) => $r->short_code ??= self::newShortCode());
    }

    /** رمز مختصر عشوائي من 8 أحرف (57^8 ≈ 1.1×10^14) غير مستخدم */
    public static function newShortCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::SHORT_ALPHABET[random_int(0, strlen(self::SHORT_ALPHABET) - 1)];
            }
        } while (self::where('short_code', $code)->exists());

        return $code;
    }

    /** الرابط الذي يصل العميل (TAS-3099): المختصر إن وُجد، ويحوّل إلى صفحة الدفع الكاملة عند الفتح */
    public function shareUrl(): string
    {
        if ($this->short_code && ($root = Brand::root('pay'))) {
            return $root.'/'.$this->short_code;
        }

        return $this->short_code
            ? StoreDomain::route('store.lfeen.short', $this->short_code)
            : StoreDomain::route('store.lfeen', $this->token);
    }

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'opened_at' => 'datetime',
            'paid_at' => 'datetime',
            'sent_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'draft_closed_at' => 'datetime',
            'methods' => 'array',
            'sale' => 'array',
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

    /** رابط من نقطة البيع: على فاتورة صادرة (TAS-3003)، أو على طلب لا تُصدر فاتورته إلا بعد الدفع (TAS-3017) */
    public function forInvoice(): bool
    {
        return $this->invoice_id !== null || $this->cash_register_id !== null || $this->appointment_id !== null || $this->table_request_id !== null || $this->isTopup();
    }

    /** شحن الرصيد المدفوع مسبقًا من حساب العميل (TAS-3372) */
    public function isTopup(): bool
    {
        return $this->purpose === 'topup';
    }

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    /** عربون موعد (TAS-2981) */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** طلب المنيو الإلكتروني المدفوع مسبقًا (TAS-3389) */
    public function tableRequest(): BelongsTo
    {
        return $this->belongsTo(TableRequest::class);
    }

    /** طلب نقطة البيع ينتظر الدفع ولم تصدر فاتورته بعد */
    public function pendingSale(): bool
    {
        return $this->invoice_id === null && $this->appointment_id === null && $this->table_request_id === null && ! $this->isTopup() && $this->sale !== null;
    }

    /**
     * مسودة «لم يتم الدفع» (TAS-3279): طلب نقطة البيع لم يُدفع (أُلغي رابطه، أو انتهت مهلته، أو رفضه المزود)
     * فيبقى بسلته حتى يكمل الكاشير دفعه بأي طريقة أو يحذفه. لا فاتورة ولا قيد ولا رفع للهيئة قبل ذلك.
     */
    public function isUnpaidDraft(): bool
    {
        return $this->pendingSale() && $this->cash_register_id !== null && $this->draft_closed_at === null && in_array($this->state(), ['cancelled', 'expired'], true);
    }

    public function scopeUnpaidDrafts(Builder $q): Builder
    {
        return $q->whereNull('invoice_id')->whereNull('appointment_id')->whereNull('table_request_id')->whereNull('purpose')->whereNotNull('sale')->whereNotNull('cash_register_id')->whereNull('draft_closed_at')
            ->where(fn ($q) => $q->where('status', 'cancelled')->orWhere(fn ($q) => $q->where('status', 'open')->where('expires_at', '<=', now())));
    }

    public function draftInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'draft_invoice_id');
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id')->withoutGlobalScope(CashRegister::CHANNEL);
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /** المبلغ المطلوب الآن: المتبقي على الفاتورة، أو مبلغ الطلب قبل إصدارها */
    public function due(): float
    {
        if ($this->invoice_id) {
            return $this->invoice ? \App\Services\PosPayLinks::open($this->invoice) : 0.0;
        }

        return $this->status === 'open' ? (float) $this->amount : 0.0;
    }

    /** رقم يُعرض للعميل: رقم الفاتورة، أو مرجع الطلب قبلها */
    public function reference(): string
    {
        return $this->invoice?->number ?? ($this->sale['reference'] ?? 'PL-'.$this->id);
    }

    /** الأسطر للعرض وللمزود: {name, sku, quantity, price, line_total} */
    public function lines(): array
    {
        if ($this->invoice) {
            return $this->invoice->items->map(fn ($i) => ['name' => $i->name, 'sku' => (string) ($i->product?->sku ?: $i->product_id), 'quantity' => (float) $i->quantity,
                'price' => round((float) $i->line_total / max(0.001, (float) $i->quantity), 2), 'line_total' => (float) $i->line_total])->all();
        }

        return $this->sale['lines'] ?? [];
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
