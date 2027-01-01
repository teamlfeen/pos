<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\CustomerDeposit;
use App\Models\CustomerDepositUse;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Party;
use App\Models\PrepaidExpense;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Support\DocumentNumber;
use App\Support\ZatcaQr;
use App\Zatca\Invoicer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * المقبوضات والمدفوعات المقدمة:
 * - عربون العميل: قبض بالصندوق ← 2107 دفعات مقدمة من العملاء، ويُخصم من فواتيره (طريقة دفع «deposit») أو يُرد.
 *   الأصل سند قبض فقط، وتصدر الفاتورة الضريبية عند البيع ويُخصم العربون منها كطريقة دفع (TAS-3032).
 *   المنشأة المسجلة التي فعّلت «فاتورة الدفعة المقدمة» (establishments.prepayment_invoice): العربون الخاضع تصدر له فاتورة
 *   دفعة مقدمة ضريبية (زاتكا 386) والضريبة تستحق وقت القبض؛ الفاتورة النهائية تخصمه بسطر مرجعي، والرد إشعار دائن عليها.
 * - المصروف المقدم: دفع بالصندوق ← 1150، ويُطفأ شهريًا على حساب نوع المصروف (قيد لكل شهر).
 */
class PrepaymentService
{
    public function __construct(private readonly PaymentRecorder $payments) {}

    private function tz(): string
    {
        return config('app.display_timezone');
    }

    // ───────────────────────── العربون ─────────────────────────

    /** @param array{party_id:int, amount:float, method:string, payment_terminal_id?:int, financial_account_id?:int, reference?:string, purpose?:string, expires_on?:string, taxable?:bool} $d */
    public function receiveDeposit(CashRegister $register, array $d, User $user): CustomerDeposit
    {
        $party = Party::where('establishment_id', $user->establishment_id)->where('is_customer', true)->find($d['party_id']);
        if (! $party) {
            throw ValidationException::withMessages(['party_id' => __('اختر العميل.')]);
        }
        $register->loadMissing('branch.establishment');
        $est = $register->branch->establishment;
        $amount = round((float) $d['amount'], 2);
        $rate = $this->taxable($est, $d) ? $this->rate($est) : 0.0;

        return DB::transaction(function () use ($register, $d, $user, $party, $amount, $rate) {
            $deposit = CustomerDeposit::create([
                'establishment_id' => $user->establishment_id, 'branch_id' => $register->branch_id, 'cash_register_id' => $register->id,
                'party_id' => $party->id, 'number' => DocumentNumber::next($user->establishment_id, null, 'customer_deposit'),
                'received_on' => now($this->tz())->toDateString(), 'amount' => $amount,
                'taxable' => $rate > 0, 'vat_rate' => $rate, 'vat' => $rate > 0 ? round($amount * $rate / (100 + $rate), 2) : 0,
                'purpose' => $d['purpose'] ?? null, 'expires_on' => $d['expires_on'] ?? null, 'user_id' => $user->id, 'status' => 'open',
                'quotation_id' => $d['quotation_id'] ?? null, 'work_order_id' => $d['work_order_id'] ?? null, 'purchase_request_id' => $d['purchase_request_id'] ?? null,
            ]);
            $movement = $this->payments->record($register, 'in', $d, 'customer_deposit', $user, $deposit, $party->id,
                'عربون '.$deposit->number.' — '.$party->name.(! empty($d['purpose']) ? ' — '.$d['purpose'] : ''));
            if ($rate > 0) {
                $invoice = $this->prepaymentDocument('prepayment', $deposit, $register, $amount, (float) $deposit->vat, $movement, $user);
                $deposit->update(['invoice_id' => $invoice->id]);
            }

            return $deposit;
        });
    }

    /** فاتورة دفعة مقدمة ضريبية: المنشأة مسجلة وفعّلتها، وما اختار المستخدم «تأمين مسترد» */
    private function taxable($est, array $d): bool
    {
        return (bool) $est->vat_number && $est->prepayment_invoice && filter_var($d['taxable'] ?? true, FILTER_VALIDATE_BOOLEAN);
    }

    /** النسبة الأساسية للمنشأة (الضريبة الافتراضية لو كانت خاضعة) */
    private function rate($est): float
    {
        $t = Tax::default($est);

        return $t && $t->category === 'S' ? (float) $t->rate : (float) ($est->vat_rate ?: 15);
    }

    /**
     * فاتورة الدفعة المقدمة (386) أو إشعار دائن عليها (رد): سطر واحد بالمبلغ والضريبة، تدخل سلسلة زاتكا
     * والإقرار، وما تدخل المبيعات ولا المخزون (Invoice::SALES_KINDS).
     */
    private function prepaymentDocument(string $kind, CustomerDeposit $deposit, CashRegister $register, float $total, float $vat, $movement, User $user): Invoice
    {
        $deposit->loadMissing('party', 'invoice');
        $party = $deposit->party;
        $est = $register->branch->establishment;
        $refund = $kind === 'prepayment_refund';
        $invoice = Invoice::create([
            'establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'cash_register_id' => $register->id, 'register_session_id' => $register->openSession?->id,
            'party_id' => $party->id, 'buyer_name' => $party->name, 'buyer_vat_number' => $party->vat_number,
            'number' => DocumentNumber::next($est->id, $register->branch_id, $kind, $register->branch->code),
            'type' => $deposit->invoice?->type ?? ($party->vat_number ? 'standard' : 'simplified'),
            'kind' => $kind, 'original_invoice_id' => $refund ? $deposit->invoice_id : null, 'status' => 'issued', 'payment_status' => 'paid',
            'subtotal' => round($total - $vat, 2), 'discount' => 0, 'vat' => $vat, 'total' => $total, 'paid' => $total,
            'notes' => $refund ? 'رد دفعة مقدمة — العربون '.$deposit->number : ($deposit->purpose ?: null),
            'quotation_id' => $deposit->quotation_id, 'meta' => ['customer_deposit_id' => $deposit->id],
            'user_id' => $user->id, 'issued_at' => now(),
        ]);
        $invoice->items()->create([
            'name' => ($refund ? 'رد دفعة مقدمة' : 'دفعة مقدمة').($deposit->purpose ? ' — '.$deposit->purpose : '').' ('.$deposit->number.')',
            'quantity' => 1, 'unit_price' => $total, 'discount' => 0, 'vat_rate' => (float) $deposit->vat_rate, 'tax_category' => 'S',
            'vat' => $vat, 'line_total' => $total, 'unit_cost' => 0, 'unit_factor' => 1,
        ]);
        InvoicePayment::create([
            'invoice_id' => $invoice->id, 'cash_movement_id' => $movement->id, 'method' => $movement->method, 'amount' => $total,
            'payment_terminal_id' => $movement->payment_terminal_id, 'financial_account_id' => $movement->financial_account_id, 'reference' => $movement->reference,
        ]);
        $invoice->zatca_qr = ZatcaQr::forInvoice($invoice->setRelation('establishment', $est));
        app(Invoicer::class)->issue($invoice);
        $invoice->save();

        return $invoice;
    }

    /** رصيد العربون المتاح للعميل (العربونات القائمة) */
    public function available(?Party $party): float
    {
        if (! $party) {
            return 0;
        }

        return round((float) CustomerDeposit::where('party_id', $party->id)->where('status', 'open')
            ->selectRaw('COALESCE(SUM(amount - used_amount - refunded_amount), 0) v')->value('v'), 2);
    }

    /** خصم مبلغ من عربونات العميل لفاتورة: الأقدم أولًا */
    public function consume(Invoice $invoice, Party $party, float $amount, User $user): void
    {
        $left = round($amount, 2);
        // عربون أمر البيع أو الطلب المسبق المستلم بهذه الفاتورة أولًا، ثم الأقدم
        $preorders = $invoice->exists ? PurchaseRequest::where('invoice_id', $invoice->id)->pluck('id')->all() : [];
        $deposits = CustomerDeposit::where('party_id', $party->id)->where('status', 'open')
            ->when($invoice->quotation_id, fn ($q, $id) => $q->orderByRaw('CASE WHEN quotation_id = ? THEN 0 ELSE 1 END', [$id]))
            ->when($preorders, fn ($q) => $q->orderByRaw('CASE WHEN purchase_request_id IN ('.implode(',', array_map('intval', $preorders)).') THEN 0 ELSE 1 END'))
            ->orderBy('received_on')->orderBy('id')->lockForUpdate()->get();
        foreach ($deposits as $dep) {
            if ($left <= 0.004) {
                break;
            }
            $take = min($left, $dep->remaining());
            if ($take <= 0.004) {
                continue;
            }
            $dep->uses()->create(['kind' => 'invoice', 'invoice_id' => $invoice->id, 'amount' => $take, 'vat' => $dep->vatFor($take), 'note' => 'فاتورة '.$invoice->number, 'user_id' => $user->id]);
            $dep->used_amount = round((float) $dep->used_amount + $take, 2);
            $dep->refreshStatus();
            $left = round($left - $take, 2);
        }
        if ($left > 0.004) {
            throw ValidationException::withMessages(['payments' => __('رصيد العربون للعميل غير كافٍ (المتاح :available).', ['available' => number_format($amount - $left, 2)])]);
        }
    }

    /** رد المتبقي (أو جزء منه) للعميل من الصندوق */
    public function refundDeposit(CustomerDeposit $deposit, CashRegister $register, array $d, User $user): CustomerDepositUse
    {
        return DB::transaction(function () use ($deposit, $register, $d, $user) {
            $deposit = CustomerDeposit::lockForUpdate()->findOrFail($deposit->id);
            $amount = round((float) ($d['amount'] ?? $deposit->remaining()), 2);
            if ($deposit->status !== 'open' || $amount <= 0 || $amount > $deposit->remaining() + 0.004) {
                throw ValidationException::withMessages(['amount' => __('المبلغ أكبر من المتبقي في العربون (:remaining).', ['remaining' => number_format($deposit->remaining(), 2)])]);
            }
            $movement = $this->payments->record($register, 'out', ['amount' => $amount] + $d, 'customer_deposit_refund', $user, $deposit, $deposit->party_id,
                'رد عربون '.$deposit->number.' — '.$deposit->party->name);
            $vat = $deposit->vatFor($amount);
            $use = $deposit->uses()->create(['kind' => 'refund', 'cash_movement_id' => $movement->id, 'amount' => $amount, 'vat' => $vat, 'note' => $d['note'] ?? null, 'user_id' => $user->id]);
            if ($deposit->invoice_id) {
                // رد عربون عليه فاتورة دفعة مقدمة = إشعار دائن عليها يرجّع الضريبة
                $register->loadMissing('branch.establishment');
                $use->update(['credit_note_id' => $this->prepaymentDocument('prepayment_refund', $deposit, $register, $amount, $vat, $movement, $user)->id]);
            }
            $deposit->refunded_amount = round((float) $deposit->refunded_amount + $amount, 2);
            $deposit->refreshStatus();

            return $use;
        });
    }

    // ───────────────────────── المصروف المقدم ─────────────────────────

    /** @param array{expense_type:string, description:string, amount:float, months:int, start_month:string, method:string, branch_id?:int, department_id?:int, party_id?:int, reference?:string} $d */
    public function createPrepaid(CashRegister $register, array $d, User $user): PrepaidExpense
    {
        $register->loadMissing('branch');
        // فرع المصروف: فرع الصندوق، أو فرع آخر يُدفع عنه (إيجار فرع من صندوق الإدارة — TAS-2865)
        $branchId = (int) ($d['branch_id'] ?? $register->branch_id);
        $dept = ! empty($d['department_id']) && Department::where('branch_id', $branchId)->whereKey($d['department_id'])->exists()
            ? (int) $d['department_id'] : ($branchId === $register->branch_id ? $register->department_id : null);

        $prepaid = DB::transaction(function () use ($register, $d, $user, $dept, $branchId) {
            $p = PrepaidExpense::create([
                'establishment_id' => $user->establishment_id, 'branch_id' => $branchId, 'department_id' => $dept,
                'cash_register_id' => $register->id, 'party_id' => $d['party_id'] ?? null,
                'number' => DocumentNumber::next($user->establishment_id, null, 'prepaid_expense'),
                'expense_type' => $d['expense_type'], 'description' => $d['description'], 'amount' => round((float) $d['amount'], 2),
                'paid_on' => now($this->tz())->toDateString(), 'start_month' => $d['start_month'], 'months' => (int) $d['months'],
                'reference' => $d['reference'] ?? null, 'user_id' => $user->id, 'status' => 'active',
            ]);
            $this->payments->record($register, 'out', $d, 'prepaid_expense', $user, $p, $p->party_id,
                'مصروف مقدم '.$p->number.' — '.$p->description.' ('.$p->months.' شهر)');

            return $p;
        });
        $this->amortize($prepaid);

        return $prepaid->fresh();
    }

    /** إطفاء كل الأشهر المستحقة حتى الشهر الحالي (شاملًا) — يتكرر بدون ازدواج */
    public function amortize(PrepaidExpense $p, ?Carbon $upTo = null): int
    {
        if ($p->status !== 'active') {
            return 0;
        }
        $upTo = ($upTo ?? now($this->tz()))->format('Y-m');
        $created = 0;
        DB::transaction(function () use ($p, $upTo, &$created) {
            // الحالة والأشهر المطفأة بعد القفل: الأمر اليومي مع «إنهاء مبكر» أو إطفاء من جهاز آخر لا يكرر شهرًا
            // (فيتوقف الأمر عند القيد الفريد) ولا يعيد مصروفًا أُنهي إلى «مكتمل» (BUG-4349)
            $p->setRawAttributes(PrepaidExpense::lockForUpdate()->findOrFail($p->id)->getAttributes(), true);
            if ($p->status !== 'active') {
                return;
            }
            $done = $p->amortizations()->pluck('month')->flip();
            for ($i = 0; $i < $p->months; $i++) {
                $month = $p->startDate()->addMonthsNoOverflow($i)->format('Y-m');
                if ($month > $upTo) {
                    break;
                }
                if (! isset($done[$month])) {
                    $p->amortizations()->create(['month' => $month, 'amount' => $p->installment($i)]);
                    $created++;
                }
            }
            $this->refreshPrepaid($p);
        });

        return $created;
    }

    /** إطفاء المستحق لكل المصروفات المقدمة النشطة (أمر يومي) */
    public function amortizeAll(?int $establishmentId = null): int
    {
        $n = 0;
        PrepaidExpense::where('status', 'active')->when($establishmentId, fn ($q, $v) => $q->where('establishment_id', $v))
            ->each(function (PrepaidExpense $p) use (&$n) {
                $n += $this->amortize($p);
            });

        return $n;
    }

    /** إنهاء مبكر (إخلاء المحل، إلغاء الاشتراك): المتبقي كله مصروف في الشهر الحالي */
    public function closeEarly(PrepaidExpense $p): void
    {
        if ($p->status !== 'active') {
            throw ValidationException::withMessages(['prepaid' => __('المصروف المقدم ليس قيد الإطفاء.')]);
        }
        $this->amortize($p);
        DB::transaction(function () use ($p) {
            // أُنهي من جهاز آخر في اللحظة نفسها؟ (اكتمل بإطفاء هذه الخطوة = يُغلق كالمعتاد)
            $p->setRawAttributes(PrepaidExpense::lockForUpdate()->findOrFail($p->id)->getAttributes(), true);
            if ($p->status === 'closed') {
                throw ValidationException::withMessages(['prepaid' => __('المصروف المقدم ليس قيد الإطفاء.')]);
            }
            $rest = $p->remaining();
            if ($rest > 0.004) {
                $month = now($this->tz())->format('Y-m');
                $row = $p->amortizations()->firstOrNew(['month' => max($month, $p->start_month)]);
                $row->amount = round((float) $row->amount + $rest, 2);
                $row->is_early_close = true;
                $row->save();
            }
            $this->refreshPrepaid($p);
            $p->update(['status' => 'closed']);
        });
    }

    private function refreshPrepaid(PrepaidExpense $p): void
    {
        $p->amortized_amount = round((float) $p->amortizations()->sum('amount'), 2);
        if ($p->status === 'active' && $p->remaining() <= 0.004) {
            $p->status = 'completed';
        }
        $p->save();
    }

    /** جدول الإطفاء المتوقع: [شهر => [amount, posted]] */
    public function schedule(PrepaidExpense $p): array
    {
        $posted = $p->amortizations()->get()->keyBy('month');
        $out = [];
        for ($i = 0; $i < $p->months; $i++) {
            $m = $p->startDate()->addMonthsNoOverflow($i)->format('Y-m');
            $out[$m] = ['amount' => isset($posted[$m]) ? (float) $posted[$m]->amount : ($p->status === 'active' ? $p->installment($i) : 0), 'posted' => isset($posted[$m]), 'early' => (bool) ($posted[$m]->is_early_close ?? false)];
        }
        foreach ($posted as $m => $row) {
            $out[$m] ??= ['amount' => (float) $row->amount, 'posted' => true, 'early' => (bool) $row->is_early_close];
        }
        ksort($out);

        return $out;
    }
}
