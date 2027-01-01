<?php

namespace App\Models;

use App\Services\StorePayments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** حركة في محفظة مدفوعات المتجر الإلكتروني: دفعة عميل، ورسوم المنصة، واسترداد (TAS-2771)، وتكلفة شحنات «شحن لفين» (TAS-2858) */
class StoreWalletEntry extends Model
{
    protected $guarded = ['id'];

    public const KINDS = ['payment' => 'دفعة طلب', 'fee' => 'رسوم الدفع', 'refund' => 'استرداد', 'fee_refund' => 'رد رسوم', 'shipping' => 'تكلفة شحنة', 'ship_void' => 'رد تكلفة شحنة', 'transfer' => 'رسوم تحويل التسوية', 'services' => 'تحويل إلى رصيد الخدمات'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'available_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }

    /** ما ينتظره المبلغ المعلّق بلا موعد (TAS-3089): اكتمال الطلب، أو وصوله من تابي/تمارا إلى المنصة */
    public function waitingFor(): ?string
    {
        $p = $this->payment;
        if ($this->available_at !== null || $this->store_payout_id !== null) {
            return null;
        }

        return $p && ($p->forPos() || $p->released_at) && \App\Services\StorePayments::awaitsSettlement((string) $p->provider) && ! $p->provider_settled_at ? $p->provider : 'order';
    }

    /**
     * مرجع الحركة (TAS-3426): طلب المتجر، أو فاتورة رابط نقطة البيع، أو إشعار الدائن لحركة الاسترداد، أو رقم التسوية لرسوم التحويل.
     * invoice = المستند الذي يفتحه المرجع، وreturned = ما أُرجع من فاتورة الدفعة ورُدّ للعميل من المتجر مباشرة (نقدًا مثلًا)،
     * لا عبر البوابة، فيبقى مستحقًا للمتجر لأنه دفعه بنفسه.
     *
     * @return array{label: ?string, sub: ?string, invoice: ?Invoice, order: ?OnlineOrder, returned: ?array{numbers: list<string>, amount: float}}
     */
    public function reference(): array
    {
        if ($this->kind === 'transfer') {
            return ['label' => $this->payout?->number, 'sub' => null, 'invoice' => null, 'order' => null, 'returned' => null];
        }
        $p = $this->payment;
        $invoice = $this->order?->invoice ?? $p?->invoice;
        $returned = null;
        if ($invoice && in_array($this->kind, ['refund', 'fee_refund'], true)) {
            // إشعار الدائن المذكور في وصف الاسترداد، وإلا آخر إشعار للفاتورة
            preg_match('/\b(CN-[A-Z0-9-]+)/', (string) $this->description, $m);
            $invoice = $invoice->creditNotes->firstWhere('number', $m[1] ?? null) ?? $invoice->creditNotes->sortByDesc('id')->first() ?? $invoice;
        } elseif ($invoice && $p && $this->kind === 'payment' && $invoice->creditNotes->isNotEmpty()) {
            $amount = round((float) $invoice->creditNotes->sum('total') - (float) $p->refunded_amount, 2);
            $returned = $amount > 0.005 ? ['numbers' => $invoice->creditNotes->pluck('number')->all(), 'amount' => min($amount, (float) $p->amount)] : null;
        }

        // طلب المتجر برقمه وفاتورته معًا، والاسترداد بإشعار الدائن
        $label = $invoice?->kind === 'credit_note' ? $invoice->number : ($this->order?->number ?? $invoice?->number);
        $sub = $invoice && $invoice->number !== $label ? $invoice->number : null;

        return ['label' => $label, 'sub' => $sub, 'invoice' => $invoice, 'order' => $this->order, 'returned' => $returned];
    }

    /**
     * وصف الحركة بلغة العرض (TAS-3933): دفعة البطاقة ورسومها بنوع البطاقة وآخر أرقامها ثم المرجع، والرسوم بنسبة شبكتها
     * إن طابقت المبلغ المخصوم، والباقي بالوصف المحفوظ.
     */
    public function label(): string
    {
        $p = $this->payment;
        if (! $p || ! in_array($this->kind, ['payment', 'fee'], true)) {
            return (string) $this->description;
        }
        $ref = str_contains((string) $this->description, ' — ') ? ' — '.\Illuminate\Support\Str::after((string) $this->description, ' — ') : '';
        $rate = '';
        if ($this->kind === 'fee') {
            // نسبة الرسم إن طابقت المبلغ المخصوم، ثم تفصيل الرسم وضريبته كما في كشف البنك
            $rate = abs(StorePayments::feeFor($p->provider, (float) $p->amount, $p->card_network) - (float) $p->fee) < 0.005
                ? ' · '.($p->provider === 'hyperpay' ? StorePayments::cardRateLabel($p->card_network) : StorePayments::feeLabel($p->provider)) : '';
            if ((float) $p->fee_vat > 0) {
                $n = fn ($v) => number_format((float) $v, 2);
                $rate .= ' · '.__('الرسم :fee + الضريبة :vat', ['fee' => $n((float) $p->fee - (float) $p->fee_vat), 'vat' => $n($p->fee_vat)]);
            }
        }

        return $p->methodLabel().($p->last4 ? ' •••• '.$p->last4 : '').$ref.$rate;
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
