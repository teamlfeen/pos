<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoicePayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(PaymentTerminal::class, 'payment_terminal_id');
    }

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    /** وصف البطاقة للطباعة: في الفاتورة آخر 4 أرقام، وفي المرتجع (رصيد استرجاع جديد) الرقم كامل لأنه سند العميل، مع الرصيد بعد العملية */
    /** اسم طريقة الدفع، والبطاقة باسم نوعها الصحيح: بطاقة هدية، أو رصيد استرجاع، أو قسيمة ترويجية */
    public function methodLabel(array $methods): string
    {
        if ($this->method === 'gift_card' && $this->giftCard) {
            return GiftCard::TYPES[$this->giftCard->type] ?? ($methods['gift_card'] ?? 'بطاقة هدية');
        }

        return $methods[$this->method] ?? $this->method;
    }

    public function giftLabel(): ?string
    {
        if (! $this->giftCard) {
            return null;
        }
        $card = $this->giftCard;
        $after = GiftCardTransaction::where('gift_card_id', $card->id)->where('invoice_id', $this->invoice_id)->latest('id')->value('balance_after');
        $code = $card->invoice_id === $this->invoice_id ? $card->displayCode() : $card->maskedCode();

        return $code.($after !== null ? ' · '.__('الرصيد :amount', ['amount' => number_format((float) $after, 2)]) : '');
    }

    /** حركة الصندوق: فيها حقول الطريقة (details) ومرفقاتها */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(CashMovement::class, 'cash_movement_id');
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }
}
