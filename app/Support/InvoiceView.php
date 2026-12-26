<?php

namespace App\Support;

use App\Models\CashMovement;
use App\Models\CustomerGoalReward;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\LoyaltyTransaction;
use App\Models\OnlinePayment;
use App\Services\StorePayments;

/** بيانات العرض المشتركة بين A4 والحراري وPDF والرابط العام */
class InvoiceView
{
    /** أسماء طرق دفع الفاتورة (invoice_payments.method) */
    public const PAYMENT_METHODS = CashMovement::METHODS + ['credit' => 'آجل', 'deposit' => 'من العربون', 'points' => 'نقاط الولاء', 'cashback' => 'كاش باك', 'lfeen_points' => 'نقاط لفين', 'gift_card' => 'بطاقة هدية', 'rental_security' => 'من تأمين الإيجار', 'insurance' => 'حصة شركة التأمين', 'voucher_clawback' => 'خصم قسيمة مستخدمة'];

    /**
     * بيانات الطباعة بقالب النوع (PrintTemplates::resolve): المطلوب بمفتاحه، وإلا قالب الجهاز، وإلا افتراضي المنشأة.
     * $preview: خيارات غير محفوظة فوق القالب (المعاينة الحية في صفحة القوالب).
     */
    public static function printable(Invoice $invoice, string $format, bool $forPdf = false, ?string $template = null, array $preview = []): array
    {
        $data = self::data($invoice, $forPdf);
        $tpl = PrintTemplates::resolve($invoice->establishment, $format, $invoice->cashRegister, $template);
        $options = $preview ? PrintTemplates::normalize($preview + $tpl['options'], $format) : $tpl['options'];

        return PrintTemplates::apply($data, $format, $options) + ['templateKey' => $tpl['key']];
    }

    public static function data(Invoice $invoice, bool $forPdf = false): array
    {
        $invoice->exists && $invoice->loadMissing('establishment', 'branch', 'cashRegister', 'party.addresses', 'user', 'items.warrantyAgent', 'items.product:id,public_id,warranty_terms,name_en,sku', 'payments.terminal', 'payments.financialAccount', 'originalInvoice', 'depositUses.deposit.invoice');
        $isCredit = $invoice->isCreditNote();
        $std = $invoice->type === 'standard';
        // الدفعات المقدمة المخصومة (اللي لها فاتورة 386): تظهر تحت الإجمالي بمرجعها
        $prepaid = $invoice->kind === 'sale' ? $invoice->depositUses->filter(fn ($u) => $u->deposit?->invoice)->map(fn ($u) => [
            'number' => $u->deposit->invoice->number, 'date' => $u->deposit->invoice->issued_at,
            'net' => round((float) $u->amount - (float) $u->vat, 2), 'vat' => (float) $u->vat, 'amount' => (float) $u->amount,
        ])->values() : collect();

        // منشأة بلا رقم ضريبي (وفاتورة بلا ضريبة): فاتورة عادية، ولا يُطبع شيء عن الضريبة ولا رمز الهيئة
        $taxFree = self::taxFree($invoice);

        return [
            'invoice' => $invoice,
            'est' => $invoice->establishment,
            'taxFree' => $taxFree,
            'title' => $taxFree ? match (true) {
                $invoice->kind === 'prepayment' => 'فاتورة — دفعة مقدمة',
                $invoice->kind === 'prepayment_refund' => 'إشعار دائن — رد دفعة مقدمة',
                $isCredit => 'إشعار دائن',
                default => 'فاتورة',
            } : match (true) {
                $invoice->kind === 'prepayment' => $std ? 'فاتورة ضريبية — دفعة مقدمة' : 'فاتورة ضريبية مبسطة — دفعة مقدمة',
                $invoice->kind === 'prepayment_refund' => $std ? 'إشعار دائن ضريبي — رد دفعة مقدمة' : 'إشعار دائن مبسط — رد دفعة مقدمة',
                $isCredit => $std ? 'إشعار دائن ضريبي' : 'إشعار دائن مبسط',
                $invoice->tourist() !== null => 'فاتورة ضريبية مبسطة — سائح',
                default => $std ? 'فاتورة ضريبية' : 'فاتورة ضريبية مبسطة',
            },
            'titleEn' => $invoice->kind === 'prepayment' ? 'Prepayment Invoice' : ($isCredit ? 'Credit Note' : ($taxFree ? 'Invoice' : ($std ? 'Tax Invoice' : 'Simplified Tax Invoice'.($invoice->tourist() ? ' — Tourist' : '')))),
            'originalLabel' => $invoice->kind === 'prepayment_refund' ? 'عن فاتورة الدفعة المقدمة' : 'مرتجع للفاتورة',
            'prepaid' => $prepaid,
            'prepaidTotal' => round((float) $prepaid->sum('amount'), 2),
            'publicUrl' => StoreDomain::route('invoices.public', $invoice->public_token),
            // متجر غير مسجل في الضريبة (وفاتورة العيّنة له) بلا رمز للهيئة: لا يُرسم رمز من نص فارغ (BUG-4577)
            'zatcaQr' => filled($invoice->zatca_qr) ? Barcode::qrDataUri($invoice->zatca_qr, 200) : null,
            'linkQr' => Barcode::qrDataUri(StoreDomain::route('invoices.public', $invoice->public_token), 160),
            'barcode' => Barcode::code128DataUri($invoice->number, 40),
            'methods' => self::PAYMENT_METHODS,
            'loyalty' => self::loyalty($invoice),
            'cashback' => self::cashback($invoice),
            'visits' => self::visits($invoice),
            'forPdf' => $forPdf,
            'terms' => self::branchLogo(InvoiceTerms::forPrint($invoice->establishment), $invoice),
            // علامة الفرع (TAS-2971) فوق اسم المنشأة القانوني، وnull = لا هوية خاصة
            'branchBrand' => BranchBrand::active($invoice->branch) ? BranchBrand::name($invoice->branch, $invoice->establishment, 'ar') : null,
            'coupons' => self::coupons($invoice),
            'free' => \App\Services\FreeItems::lines($invoice), // الإضافات المجانية من الخامات (TAS-3965)
        ];
    }

    /** شعار هوية الفرع بدل شعار المنشأة في الفاتورة (TAS-2971)، والبيانات الضريبية للمنشأة كما هي */
    private static function branchLogo(array $terms, Invoice $invoice): array
    {
        if (BranchBrand::ownLogo($invoice->branch)) {
            $terms['logo'] = InvoiceTerms::printLogoUri(BranchBrand::logoPath($invoice->branch)) ?? $terms['logo'];
        }

        return $terms;
    }

    /**
     * القسائم الصادرة مع الفاتورة لتُطبع معها: قسيمة هدف الشراء (ترويجية)، ورصيد الاسترجاع في إشعار الدائن.
     *
     * @return list<array{type: string, title: string, amount: float, code: string, pin: ?string, expires: ?string, barcode: string, qr: string}>
     */
    public static function coupons(Invoice $invoice): array
    {
        if (! $invoice->exists) {
            return []; // فاتورة العيّنة (SampleInvoice)
        }
        $ids = CustomerGoalReward::where('invoice_id', $invoice->id)->where('reward_type', 'voucher')->whereNotNull('gift_card_id')->pluck('gift_card_id');
        $cards = GiftCard::where('establishment_id', $invoice->establishment_id)
            ->where(fn ($q) => $q->whereIn('id', $ids)->orWhere(fn ($c) => $c->where('invoice_id', $invoice->id)->where('type', 'credit')))
            ->where('status', '!=', 'cancelled')->orderBy('id')->get();

        return $cards->map(fn ($c) => [
            'type' => $c->type,
            'title' => $c->type === 'credit' ? 'رصيد استرجاع' : 'قسيمة شراء — مكافأة هدف الشراء',
            'amount' => (float) $c->initial_amount,
            'code' => $c->displayCode(),
            'pin' => $c->pin,
            'expires' => $c->expires_on?->format('Y-m-d'),
            'barcode' => Barcode::code128DataUri($c->code, 40),
            'qr' => Barcode::qrDataUri(StoreDomain::route('gift-cards.public', $c->public_token), 140),
        ])->values()->all();
    }

    /** لا رقم ضريبي للمنشأة ولا ضريبة في الفاتورة (فاتورة قديمة فيها ضريبة تبقى ضريبية) */
    public static function taxFree(Invoice $invoice): bool
    {
        return ! $invoice->establishment?->vat_number && abs((float) $invoice->vat) < 0.005;
    }

    /** نقاط الفاتورة للطباعة: المكتسبة (أو الملغاة بالمرتجع)، المستخدمة، والرصيد بعدها */
    public static function loyalty(Invoice $invoice): ?array
    {
        if (! $invoice->exists) {
            return null;
        }
        $tx = LoyaltyTransaction::where('invoice_id', $invoice->id)->orderBy('id')->get();
        if ($tx->isEmpty()) {
            return null;
        }

        return [
            'earned' => (int) $tx->whereIn('type', ['earn', 'reverse'])->sum('points'),
            'used' => (int) $tx->whereIn('type', ['redeem', 'refund'])->sum('points'),
            'balance' => (int) $tx->last()->balance_after,
        ];
    }

    /** بطاقات الزيارات في إيصال البيع (TAS-3407): التقدّم الحالي لكل بطاقة فعّالة، مثل «بطاقة القهوة: 3 من 10 زيارات» */
    public static function visits(Invoice $invoice): array
    {
        if (! $invoice->exists || $invoice->kind !== 'sale' || ! $invoice->party) {
            return [];
        }

        return collect(\App\Services\CustomerGoals::progressAll($invoice->party))->where('metric', 'visits')
            ->map(fn ($g) => ['name' => $g['name'], 'into' => (int) $g['into'], 'goal' => (int) $g['goal'], 'reward' => $g['reward']])->values()->all();
    }

    /** كاش باك الفاتورة للطباعة (TAS-3373): المكتسب (أو الملغى بالمرتجع)، والمستعمل، والرصيد بعدها */
    public static function cashback(Invoice $invoice): ?array
    {
        if (! $invoice->exists) {
            return null;
        }
        $tx = \App\Models\CashbackTransaction::where('invoice_id', $invoice->id)->orderBy('id')->get();
        if ($tx->isEmpty()) {
            return null;
        }

        return [
            'earned' => round((float) $tx->whereIn('type', ['earn', 'reverse'])->sum('amount'), 2),
            'used' => round((float) $tx->whereIn('type', ['redeem', 'refund'])->sum('amount'), 2),
            'balance' => (float) $tx->last()->balance_after,
        ];
    }

    /** رمز الريال صورةً (SVG من خط SaudiRiyal) حتى يظهر في mPDF أيضًا؛ $px = الارتفاع */
    public static function sar(int $px = 11, bool $bold = false, string $color = '#18181b'): string
    {
        static $svg = [];
        $svg[$bold] ??= (string) file_get_contents(public_path('fonts/sar/riyal-'.($bold ? 'bold' : 'regular').'.svg'));
        $data = base64_encode(str_replace('#18181b', $color, $svg[$bold]));

        return '<img src="data:image/svg+xml;base64,'.$data.'" alt="ر.س" style="height:'.$px.'px;width:'.round($px * 0.9).'px;vertical-align:middle">';
    }

    /**
     * تفصيل الخصم قبل الضريبة حسب الأصول: الإجمالي قبل الخصم، والخصم (خصم السطر والعروض وخصم الفاتورة)، والإجمالي بعده = subtotal.
     * سعر الوحدة محفوظ قبل الضريبة، فالإجمالي قبل الخصم = مجموع الكمية × سعر الوحدة. null إن لم يكن هناك خصم.
     *
     * @return array{before: float, discount: float, after: float}|null
     */
    public static function discountSplit(Invoice $invoice): ?array
    {
        $before = round((float) $invoice->items->sum(fn ($i) => (float) $i->quantity * (float) $i->unit_price), 2);
        $discount = round($before - (float) $invoice->subtotal, 2);

        return $discount >= 0.01 ? ['before' => $before, 'discount' => $discount, 'after' => (float) $invoice->subtotal] : null;
    }

    /**
     * سطر «منه كود الخصم» (TAS-3702): جزء من «الخصم» فلا يزيد عنه، ويساويه إن كان الكود هو الخصم الوحيد
     * (المخزَّن مجموع قبل التقريب، و«الخصم» من السطور بعد تقريب كل سطر، فقد يختلفان بهللة).
     *
     * @return array{code: string, discount: float}|null
     */
    public static function promoCodeLine(Invoice $invoice, ?array $split): ?array
    {
        $pc = $invoice->meta['promo_code'] ?? null;
        if (! $pc || ! $split) {
            return null;
        }
        $isCode = fn ($i) => isset($pc['id']) ? (int) $i->promotion_id === (int) $pc['id'] : $i->promotion_name === ($pc['name'] ?? null);
        $sole = $invoice->items->every(fn ($i) => (float) $i->discount < 0.005
            || ($isCode($i) && abs((float) $i->discount - (float) $i->promotion_discount) < 0.005));

        return ['code' => (string) $pc['code'], 'discount' => $sole ? $split['discount'] : min((float) $pc['discount'], $split['discount'])];
    }

    /**
     * دفعات الفاتورة لصفحتها (TAS-3017): لكل دفعة اسم طريقتها الفعلية وتفاصيلها. الآجل الذي سُدّد بعد الإصدار يظهر بطريقة سداده:
     * رابط الدفع بتفاصيل العملية (الروابط قبل TAS-3017)، أو سند قبض، والباقي آجل على العميل.
     *
     * @return list<array{label: string, amount: float, details: list<array>, movement: ?CashMovement, kind: string}>
     */
    public static function payments(Invoice $invoice, array $methods): array
    {
        $rows = [];
        $credit = 0.0;
        foreach ($invoice->payments as $p) {
            if ($p->method === 'credit') {
                $credit += (float) $p->amount;

                continue;
            }
            $rows[] = ['label' => $p->methodLabel($methods), 'amount' => (float) $p->amount, 'details' => $p->details(), 'movement' => $p->movement, 'kind' => $p->isOnline() ? 'link' : 'paid'];
        }
        if ($credit <= 0.004) {
            return $rows;
        }
        $settled = min((float) $invoice->allocated, $credit);
        $tz = config('app.display_timezone');
        if ($settled > 0.004) {
            foreach (OnlinePayment::where('invoice_id', $invoice->id)->where('status', 'paid')->orderBy('id')->get() as $o) {
                $take = min((float) $o->amount, $settled);
                if ($take <= 0.004) {
                    break;
                }
                $rows[] = ['label' => __('رابط الدفع').' — '.StorePayments::labelFor($o->provider, $o->brand, $o->card_network).($o->last4 ? ' •••• '.$o->last4 : ''), 'amount' => $take, 'movement' => null, 'kind' => 'link',
                    'details' => array_values(array_filter([
                        $o->paid_at ? [__('وقت الدفع'), $o->paid_at->timezone($tz)->format('Y-m-d H:i'), true] : null,
                        $o->gateway_id ? [__('رقم العملية'), $o->gateway_id, true] : null,
                        $o->approval_code ? [__('رقم الموافقة'), $o->approval_code, true] : null,
                        [__('المرجع'), $o->merchant_reference, true],
                    ]))];
                $settled = round($settled - $take, 2);
                $credit = round($credit - $take, 2);
            }
            if ($settled > 0.004) {
                $rows[] = ['label' => __('سند قبض بعد الإصدار'), 'amount' => $settled, 'details' => [], 'movement' => null, 'kind' => 'paid'];
                $credit = round($credit - $settled, 2);
            }
        }
        if ($credit > 0.004) {
            $rows[] = ['label' => __('آجل على العميل'), 'amount' => $credit, 'movement' => null, 'kind' => 'credit',
                'details' => $invoice->due_date ? [[__('تاريخ الاستحقاق'), $invoice->due_date->format('Y-m-d'), true]] : []];
        }

        return $rows;
    }

    public static function money($v): string
    {
        return number_format((float) $v, 2);
    }

    public static function qty($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    }
}
