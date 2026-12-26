<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Cheque;
use App\Models\ChequeBook;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * سند قبض من عميل (RV) أو سند صرف لمورد (PV): حركة صندوق برقم ورابط عام، تخفّض رصيد الطرف،
 * ويتسجّل معها توزيعها على أقدم الفواتير المفتوحة (نفس منطق أعمار الذمم: السداد يقفل الأقدم أول).
 * الإلغاء بحركة عكسية بنفس الطريقة والحساب، ويرجع الرصيد.
 */
class PartyVoucherService
{
    public function __construct(private readonly PaymentRecorder $recorder) {}

    /** قواعد طريقة السند المشتركة (الصندوق والطرف يتحققون في الكونترولر) */
    public static function paymentRules(): array
    {
        return [
            'method' => ['required', \Illuminate\Validation\Rule::in(array_keys(CashMovement::VOUCHER_METHODS))],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'payment_terminal_id' => ['nullable', 'integer'],
            'financial_account_id' => ['nullable', 'integer'],
            // المرجع والحقول والمرفقات حسب طريقة الدفع (PaymentMethods::check داخل create)
            'reference' => ['nullable', 'string', 'max:100'],
            'details' => ['nullable', 'array:'.implode(',', array_keys(PaymentMethods::FIELDS))],
            'details.*' => ['nullable', 'string', 'max:100'],
            'attachments' => ['nullable', 'array:'.implode(',', array_keys(PaymentMethods::ATTACHMENTS))],
            'attachments.*' => ['nullable', 'max:'.PaymentMethods::MAX_FILE_KB],
            // الشيك الصادر من دفتر: الرقم والبنك من الدفتر
            'cheque_book_id' => ['nullable', 'integer'],
            'cheque_number' => ['exclude_with:cheque_book_id', 'nullable', 'string', 'max:40', 'required_if:method,cheque'],
            'cheque_bank' => ['exclude_with:cheque_book_id', 'nullable', 'string', 'max:100', 'required_if:method,cheque'],
            'due_date' => ['nullable', 'date', 'after:2000-01-01', 'before:+5 years', 'required_if:method,cheque'],
            'description' => ['nullable', 'string', 'max:255'],
            // اختيار الفواتير يدويًا: [رقم المستند => المبلغ]
            'allocations' => ['nullable', 'array', 'max:200'],
            'allocations.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ];
    }

    public const PAYMENT_MESSAGES = [
        'reference.required_if' => 'اكتب رقم التحويل.',
        'cheque_number.required_if' => 'اكتب رقم الشيك.',
        'cheque_bank.required_if' => 'اكتب البنك المسحوب عليه الشيك.',
        'due_date.required_if' => 'حدد تاريخ استحقاق الشيك.',
    ];

    /** @param array{method: string, amount: float|string, payment_terminal_id?: int|null, financial_account_id?: int|null, reference?: string|null, custody_account_id?: int|null, cheque_number?: string, cheque_bank?: string, due_date?: string} $payment */
    public function create(Party $party, CashRegister $register, string $direction, array $payment, User $user, ?string $description = null, ?string $channel = null): CashMovement
    {
        return DB::transaction(function () use ($party, $register, $direction, $payment, $user, $description, $channel) {
            $payment = app(PaymentMethods::class)->check($register, $payment, $user);
            $locked = Party::lockForUpdate()->findOrFail($party->id);
            $amount = round((float) $payment['amount'], 2);
            $allocations = self::allocate($locked, $direction, $amount, $payment['allocations'] ?? [], self::branchScope($register));
            $movement = $this->recorder->record($register, $direction, $payment, $direction === 'in' ? 'customer_payment' : 'supplier_payment',
                $user, null, $locked->id, $description ?: $locked->name);
            $register->loadMissing('branch');
            if ($payment['method'] === 'cheque') {
                $book = $direction === 'out' && ! empty($payment['cheque_book_id']) ? $this->takeLeaf($register->branch->establishment_id, (int) $payment['cheque_book_id']) : null;
                if ($book) {
                    [$payment['cheque_number'], $payment['cheque_bank']] = [$book->format((int) $book->next_number - 1), $book->account->name];
                }
                if (empty($payment['cheque_number']) || empty($payment['cheque_bank'])) {
                    throw ValidationException::withMessages(['cheque_number' => __('اكتب رقم الشيك والبنك.')]);
                }
                $movement->forceFill(['reference' => $payment['cheque_number']]);
                Cheque::create([
                    'establishment_id' => $register->branch->establishment_id, 'branch_id' => $register->branch_id, 'direction' => $direction,
                    'party_id' => $locked->id, 'cash_movement_id' => $movement->id, 'cheque_book_id' => $book?->id, 'number' => $payment['cheque_number'],
                    'bank_name' => $payment['cheque_bank'], 'due_date' => $payment['due_date'], 'amount' => $amount,
                    // تحصيل ميداني: الورقة مع المحصّل لين يسلّمها للمكتب
                    'holder_id' => $channel === 'app' && $direction === 'in' ? $user->id : null,
                ]);
            }
            $movement->forceFill([
                'channel' => $channel,
                'voucher_number' => DocumentNumber::next($register->branch->establishment_id, $register->branch_id, $direction === 'in' ? 'receipt_voucher' : 'payment_voucher', $register->branch->code),
                'voucher_token' => Str::random(40),
                'allocations' => $allocations ?: null,
            ])->save();
            self::applyManual($allocations, 1);
            // العميل: موجب = مستحق لنا، فالقبض ينقصه. المورد: سالب = مستحق له، فالصرف يزيده نحو الصفر
            $locked->increment('balance', $direction === 'in' ? -$amount : $amount);
            $party->setRawAttributes($locked->fresh()->getAttributes(), true);

            return $movement;
        });
    }

    /**
     * توزيع المبلغ على المستندات المفتوحة (قبل تسجيل السند): المختارة يدويًا أول بمبالغها (manual)، والباقي على الأقدم.
     *
     * @param  array<int|string, float|string|null>  $manual  [رقم المستند => المبلغ]
     * @return list<array{type: string, id: int, number: string, date: string, due: string, open: float, applied: float, manual?: bool}>
     */
    public static function allocate(Party $party, string $direction, float $amount, array $manual = [], ?array $branchIds = null): array
    {
        $side = $direction === 'in' ? 'customers' : 'suppliers';
        $all = collect(Aging::parties($party->establishment_id, $side, $party->id)->first()['docs'] ?? []);
        // التقييد بالفرع يهم فقط إذا كان على الطرف مستندات مفتوحة في فرع آخر
        $scoped = $branchIds !== null && $all->contains(fn ($d) => ! in_array($d['branch_id'], $branchIds));
        $docs = ($scoped ? $all->whereIn('branch_id', $branchIds) : $all)->keyBy('id');
        $manual = collect($manual)->map(fn ($v) => round((float) $v, 2))->filter(fn ($v) => $v > 0);
        $rows = [];
        foreach ($manual as $id => $applied) {
            $d = $docs->get((int) $id);
            if (! $d) {
                throw ValidationException::withMessages(['allocations' => __('الفاتورة المختارة ليست مفتوحة على :party (ربما سُدّدت؛ حدّث الصفحة).', ['party' => $party->name])]);
            }
            if ($applied - $d['open'] > 0.004) {
                throw ValidationException::withMessages(['allocations' => __('المبلغ على :number أكبر من المتبقي فيها (:open).', ['number' => $d['number'], 'open' => number_format($d['open'], 2)])]);
            }
            $rows[] = ['type' => $d['type'], 'id' => $d['id'], 'number' => $d['number'], 'date' => $d['date'], 'due' => $d['due'], 'open' => $d['open'], 'applied' => $applied, 'manual' => true];
        }
        $left = round($amount - $manual->sum(), 2);
        if ($left < -0.004) {
            throw ValidationException::withMessages(['allocations' => __('مجموع المبالغ على الفواتير (:sum) أكبر من مبلغ السند.', ['sum' => number_format($manual->sum(), 2)])]);
        }
        foreach ($docs as $d) { // الأقدم أول
            if ($left <= 0.004) {
                break;
            }
            $open = round($d['open'] - (float) ($manual[$d['id']] ?? 0), 2);
            if ($open <= 0.004) {
                continue;
            }
            $applied = round(min($left, $open), 2);
            $left = round($left - $applied, 2);
            // التسديد المقيد بفرع يُثبَّت على مستنداته (مثل المختار يدويًا)، حتى لا يُحسب لاحقًا على مستندات فرع آخر
            $rows[] = ['type' => $d['type'], 'id' => $d['id'], 'number' => $d['number'], 'date' => $d['date'], 'due' => $d['due'], 'open' => $open, 'applied' => $applied]
                + ($scoped ? ['manual' => true] : []);
        }

        return $rows;
    }

    /** الفروع التي يسدد السند مستنداتها: فرع الصندوق فقط، أو كلها (null) إذا سمحت المنشأة بتسديد ديون الفروع من الفروع */
    public static function branchScope(CashRegister $register): ?array
    {
        $register->loadMissing('branch.establishment');

        return ($register->branch->establishment->settings['cross_branch_payments'] ?? false) ? null : [$register->branch_id];
    }

    /** الورقة التالية من دفتر الشيكات (يقفل الدفتر ويقدّمه، ويوقفه لما تخلص أوراقه) */
    private function takeLeaf(int $estId, int $bookId): ChequeBook
    {
        $book = ChequeBook::with('account')->where('establishment_id', $estId)->lockForUpdate()->find($bookId);
        if (! $book || ! $book->is_active || $book->remaining() < 1) {
            throw ValidationException::withMessages(['cheque_book_id' => __('دفتر الشيكات المختار نفدت أوراقه أو موقوف.')]);
        }
        $book->next_number++;
        $book->is_active = $book->remaining() > 0;
        $book->save();

        return $book;
    }

    /** المبالغ المختارة يدويًا تُربط بالمستند (allocated)، و$sign = -1 عند إلغاء السند */
    private static function applyManual(array $allocations, int $sign): void
    {
        foreach ($allocations as $a) {
            if (! empty($a['manual'])) {
                DB::table($a['type'] === 'invoice' ? 'invoices' : 'purchases')->where('id', $a['id'])
                    ->update(['allocated' => DB::raw('CASE WHEN allocated + '.($x = $sign * (float) $a['applied']).' > 0 THEN allocated + '.$x.' ELSE 0 END')]);
            }
        }
    }

    /** $chequeStatus: حالة الشيك المربوط بعد الإلغاء (cancelled، أو bounced من شاشة الشيكات) */
    public function cancel(CashMovement $voucher, User $user, string $reason, string $chequeStatus = 'cancelled'): CashMovement
    {
        return DB::transaction(function () use ($voucher, $user, $reason, $chequeStatus) {
            $m = CashMovement::whereKey($voucher->id)->lockForUpdate()->firstOrFail();
            if (! $m->isVoucher()) {
                throw ValidationException::withMessages(['voucher' => __('هذه الحركة ليست سند قبض أو صرف.')]);
            }
            if ($m->isCancelled()) {
                throw ValidationException::withMessages(['voucher' => __('السند ملغي بالفعل.')]);
            }
            if ($m->custody_transfer_id) {
                throw ValidationException::withMessages(['voucher' => __('سُلّم النقد للصندوق بسند :number. ألغِ سند الاستلام أولًا.', ['number' => (string) $m->custodyTransfer?->number])]);
            }
            $cheque = Cheque::where('cash_movement_id', $m->id)->lockForUpdate()->first();
            if ($cheque && $cheque->status !== 'pending') {
                throw ValidationException::withMessages(['voucher' => __('الشيك :number :status — :action', ['number' => $cheque->number, 'status' => $cheque->statusLabel(), 'action' => $cheque->status === 'collected' ? __('سجّل ارتداده من شاشة الشيكات.') : __('لا يمكن إلغاء سنده.')])]);
            }
            $account = FinancialAccount::lockForUpdate()->findOrFail($m->financial_account_id);
            if ($m->direction === 'in' && $account->type === 'cash' && (float) $m->amount - (float) $account->balance > 0.004) {
                throw ValidationException::withMessages(['voucher' => __('رصيد «:account» غير كافٍ لعكس السند.', ['account' => $account->name])]);
            }
            $register = CashRegister::withoutGlobalScope(CashRegister::CHANNEL)->with('branch', 'openSession')->findOrFail($m->cash_register_id);
            $payment = ['method' => $m->method, 'amount' => $m->amount, 'payment_terminal_id' => $m->payment_terminal_id,
                'financial_account_id' => $m->financial_account_id, 'reference' => $m->voucher_number];
            if ($m->method === 'cheque') {
                $payment['cheque_account_id'] = $account->id;
            }
            if ($m->method === 'cash' && $account->custodian_id) {
                $payment['custody_account_id'] = $account->id;
            }
            $reversal = $this->recorder->record($register, $m->direction === 'in' ? 'out' : 'in', $payment, $m->category, $user, null, $m->party_id,
                'إلغاء '.$m->voucherTitle().' '.$m->voucher_number.' — '.$reason);
            // نفس المدخلات (العهدة، الجهاز، الحساب المحوَّل) = نفس الحساب المالي للسند الأصلي
            $reversal->forceFill(['reversal_of_id' => $m->id, 'channel' => $m->channel])->save();
            $m->forceFill(['cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => $reason])->save();
            self::applyManual($m->allocations ?? [], -1);
            Party::whereKey($m->party_id)->increment('balance', $m->direction === 'in' ? (float) $m->amount : -(float) $m->amount);
            $cheque?->update($chequeStatus === 'bounced'
                ? ['status' => 'bounced', 'bounced_at' => now(), 'bounce_reason' => $reason, 'settled_by' => $user->id]
                : ['status' => 'cancelled', 'settled_by' => $user->id]);

            return $m;
        });
    }
}
