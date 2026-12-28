<?php

namespace App\Models;

use App\Services\StorePayments;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoicePayment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'meta' => 'array'];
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
        if ($this->isOnline()) { // رابط الدفع من نقطة البيع (TAS-3017) أو الدفع في المتجر والمنيو (TAS-2851): الطريقة الفعلية التي دفع بها العميل
            $m = $this->meta ?? [];
            $label = ! empty($m['provider']) ? StorePayments::labelFor($m['provider'], $m['brand'] ?? null, $m['network'] ?? null) : __((string) ($m['label'] ?? ''));

            return ($this->isLink() ? __('رابط الدفع') : __('الدفع الإلكتروني')).' — '.$label.(! empty($this->meta['last4']) ? ' •••• '.$this->meta['last4'] : '');
        }
        if (! empty($this->meta['card_of'])) { // رد مرتجع إلى البطاقة عبر بوابة الدفع (TAS-3358)
            return __('رد إلى البطاقة').' — '.StorePayments::labelFor($this->meta['provider'] ?? null, $this->meta['brand'] ?? null, $this->meta['network'] ?? null).(! empty($this->meta['last4']) ? ' •••• '.$this->meta['last4'] : '');
        }
        if (! empty($this->meta['bnpl_of'])) { // رد مرتجع إلى تابي أو تمارا (TAS-3200)
            return __('استرداد عبر :provider', ['provider' => __((string) ($this->meta['label'] ?? ''))]);
        }
        if ($this->method === 'card' && ! empty($this->meta['card_scheme'])) { // جهاز شبكة مربوط أو جوال الموظف (TAS-4030): نوع البطاقة وآخر أرقامها
            return ($methods['card'] ?? 'شبكة').' — '.TerminalTransaction::schemeLabel($this->meta['card_scheme']).(! empty($this->meta['masked_pan']) ? ' •••• '.substr(preg_replace('/\D/', '', $this->meta['masked_pan']), -4) : '');
        }
        if ($this->method === 'gift_card' && $this->giftCard) {
            return GiftCard::TYPES[$this->giftCard->type] ?? ($methods['gift_card'] ?? 'بطاقة هدية');
        }

        if ($this->method === 'insurance' && ($company = InsuranceCompany::find($this->meta['insurance_company_id'] ?? 0))) { // TAS-2979
            return ($methods['insurance'] ?? 'حصة شركة التأمين').' — '.$company->displayName().(! empty($this->meta['member_no']) ? ' ('.$this->meta['member_no'].')' : '');
        }

        return $methods[$this->method] ?? $this->method;
    }

    /** دفعة من رابط الدفع الإلكتروني (TAS-3017) */
    public function isLink(): bool
    {
        return ($this->meta['channel'] ?? null) === 'link';
    }

    /** رقما العملية والموافقة للدفعة الإلكترونية في الطباعة (TAS-2851)، وnull لغيرها */
    public function onlineRefs(): ?string
    {
        if (! $this->isOnline()) {
            return null;
        }
        $m = $this->meta;

        return collect([
            ! empty($m['transaction']) ? __('رقم العملية').' '.$m['transaction'] : null,
            ! empty($m['approval']) ? __('رقم الموافقة').' '.$m['approval'] : null,
        ])->filter()->implode(' · ') ?: null;
    }

    /** دفعة إلكترونية بتفاصيلها: رابط الدفع، أو الدفع في المتجر الإلكتروني أو المنيو (TAS-2851) */
    public function isOnline(): bool
    {
        return in_array($this->meta['channel'] ?? null, ['link', 'store', 'menu'], true) && ! empty($this->meta['online_payment_id']);
    }

    /**
     * تفاصيل الدفعة لصفحة الفاتورة: الوقت، والجهاز أو الحساب، وأرقام العملية والموافقة والمرجع.
     *
     * @return list<array{0: string, 1: string, 2?: bool}> [التسمية، القيمة، أرقام لاتينية؟]
     */
    public function details(): array
    {
        $tz = config('app.display_timezone');
        $m = $this->meta ?? [];
        if ($this->isOnline()) {
            return array_values(array_filter([
                ! empty($m['paid_at']) ? [__('وقت الدفع'), Carbon::parse($m['paid_at'])->timezone($tz)->format('Y-m-d H:i'), true] : null,
                ! empty($m['transaction']) ? [__('رقم العملية'), $m['transaction'], true] : null,
                ! empty($m['approval']) ? [__('رقم الموافقة'), $m['approval'], true] : null,
                ! empty($m['reference']) ? [__('المرجع'), $m['reference'], true] : null,
                $this->financialAccount ? [__('الحساب'), $this->financialAccount->name] : null,
            ]));
        }
        $tx = $this->method === 'card' && $this->cash_movement_id ? TerminalTransaction::where('cash_movement_id', $this->cash_movement_id)->where('status', 'approved')->first() : null;

        return array_values(array_filter([
            $this->movement && $this->method !== 'credit' ? [__('الوقت'), $this->movement->created_at->timezone($tz)->format('Y-m-d H:i'), true] : null,
            $this->terminal ? [__('الجهاز'), $this->terminal->name.' · TID '.$this->terminal->terminal_id] : null,
            $tx?->masked_pan ? [__('البطاقة'), trim(strtoupper((string) $tx->card_scheme).' '.$tx->masked_pan), true] : null,
            $this->financialAccount ? [__('الحساب'), $this->financialAccount->name] : null,
            $tx?->auth_code ? [__('رقم الموافقة'), $tx->auth_code, true] : null,
            // البطاقة: مع الجهاز المربوط المرجع هو RRN، ومع اليدوي هو رقم الموافقة الذي أدخله الكاشير (TAS-3113)
            $this->reference ? [$this->method === 'card' ? ($tx ? __('رقم المرجع (RRN)') : __('رقم الموافقة')) : __('المرجع'), $this->reference, true] : null,
            $this->giftCard ? [__('البطاقة'), (string) $this->giftLabel(), true] : null,
        ]));
    }

    /**
     * بيانات إيصال الشبكة لدفعة بطاقة (TAS-3113): من نتيجة الجهاز المربوط (رقم الموافقة وRRN والبطاقة)،
     * أو مما أدخله الكاشير للجهاز اليدوي (المرجع = رقم الموافقة، وآخر 4 أرقام). null لغير البطاقة.
     *
     * @return array{approval: ?string, rrn: ?string, scheme: ?string, pan: ?string, tid: ?string, mid: ?string, terminal: ?string, at: ?CarbonInterface, amount: float, receipt_print: string}|null
     */
    public function cardSlip(): ?array
    {
        if ($this->method !== 'card' || $this->isOnline()) {
            return null;
        }
        $tx = $this->cash_movement_id ? TerminalTransaction::where('cash_movement_id', $this->cash_movement_id)->where('status', 'approved')->first() : null;
        $last4 = $this->movement?->details['card_last4'] ?? null;

        return [
            'approval' => $tx?->auth_code ?: ($tx ? null : $this->reference),
            'rrn' => $tx?->rrn,
            'scheme' => $tx?->card_scheme ? strtoupper($tx->card_scheme) : null,
            'pan' => $tx?->masked_pan ?: ($last4 ? '•••• '.$last4 : null),
            'tid' => $this->terminal?->terminal_id,
            'mid' => $this->terminal?->merchant_id,
            'terminal' => $this->terminal?->name,
            'at' => $tx?->completed_at ?? $this->movement?->created_at ?? $this->created_at,
            'amount' => (float) $this->amount,
            'receipt_print' => $this->terminal?->receipt_print ?? 'terminal',
        ];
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
