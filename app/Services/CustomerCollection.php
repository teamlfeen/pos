<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تحصيل دفعة من عميل خارج الصندوق (من التطبيق): سند قبض على رصيد العميل.
 * النقد يدخل عهدة المحصّل (خارج وردية الدرج) ويتسلّم للصندوق من «عهدة المندوبين»، والشبكة/التحويل على حساباتها مباشرة،
 * والشيك تحت التحصيل (شاشة الشيكات) لين يتحصّل في البنك أو يرتد.
 */
class CustomerCollection
{
    public function __construct(private readonly PartyVoucherService $vouchers) {}

    /** @param array{method: string, amount: float|string, register_id?: int|null, payment_terminal_id?: int|null, financial_account_id?: int|null, reference?: string|null, note?: string|null} $data */
    public function collect(Party $party, User $user, array $data): CashMovement
    {
        // الشبكة: الحركة على صندوق فرع الجهاز (الجهاز تابع لفرع وحسابه)
        $terminalBranch = $data['method'] === 'card' && ! empty($data['payment_terminal_id'])
            ? PaymentTerminal::whereIn('branch_id', $user->branchIds())->whereKey($data['payment_terminal_id'])->value('branch_id') : null;
        $register = $this->register($user, $data['register_id'] ?? null, $terminalBranch);
        $payment = ['method' => $data['method'], 'amount' => round((float) $data['amount'], 2), 'reference' => $data['reference'] ?? null,
            'payment_terminal_id' => $data['payment_terminal_id'] ?? null, 'financial_account_id' => $data['financial_account_id'] ?? null,
            'cheque_number' => $data['cheque_number'] ?? null, 'cheque_bank' => $data['cheque_bank'] ?? null, 'due_date' => $data['due_date'] ?? null,
            'allocations' => $data['allocations'] ?? [], 'details' => $data['details'] ?? null, 'attachments' => $data['attachments'] ?? null];
        return DB::transaction(function () use ($party, $user, $data, $payment, $register) {
            if ($data['method'] === 'cash') {
                // قفل صف المحصّل: تحصيلان نقديان متزامنان لا يتجاوزان حد عهدته معًا
                $limit = User::whereKey($user->id)->lockForUpdate()->value('custody_limit');
                $limit = $limit === null ? null : (float) $limit;
                if ($limit !== null && $user->custodyBalance() + $payment['amount'] > $limit + 0.001) {
                    throw ValidationException::withMessages(['amount' => __('تجاوزت حد عهدتك النقدية (:limit ر.س، في عهدتك الآن :balance). سلّم النقد للصندوق أولًا، أو حصّل بالشبكة أو التحويل.', ['limit' => number_format($limit, 2), 'balance' => number_format($user->custodyBalance(), 2)])]);
                }
                $payment['custody_account_id'] = OnlineOrderService::custodyAccount($user, (int) $register->branch_id)->id;
            }

            return $this->vouchers->create($party, $register, 'in', $payment, $user,
                trim('تحصيل '.$user->name.' — '.$party->name.(empty($data['note']) ? '' : ' — '.$data['note'])), 'app');
        });
    }

    /** الصندوق المرجعي للحركة (الفرع وأجهزة الشبكة): المختار في التطبيق، وإلا أول صندوق في فروع الموظف */
    private function register(User $user, $id, ?int $branchId = null): CashRegister
    {
        $registers = CashRegister::with('branch', 'openSession')->whereIn('branch_id', $branchId ? [$branchId] : $user->branchIds())->where('is_active', true)->orderBy('id');
        $register = $id ? (clone $registers)->find($id) : null;

        return $register ?? $registers->first() ?? throw ValidationException::withMessages(['register_id' => __('لا يوجد صندوق في فرعك تُسجَّل عليه الحركة.')]);
    }

    /** إيصال واتساب للعميل بالمبلغ والرصيد بعده ورابط كشفه (لو مُشارك) */
    public static function receiptWhatsapp(Party $party, CashMovement $m): ?string
    {
        $phone = preg_replace('/^05/', '9665', preg_replace('/\D+/', '', (string) $party->phone));
        if (! $phone) {
            return null;
        }
        $cur = \App\Support\Currency::text($party->establishment?->currency);
        $bal = (float) $party->balance;
        $text = 'السلام عليكم '.$party->name."،\nاستلمنا منكم ".number_format((float) $m->amount, 2).' '.$cur.' ('.CashMovement::VOUCHER_METHODS[$m->method].')'.($m->voucher_number ? ' بسند قبض '.$m->voucher_number : '').' بتاريخ '
            .$m->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i').".\n"
            .($bal > 0 ? 'الرصيد المتبقي: '.number_format($bal, 2).' '.$cur.'.' : ($bal < 0 ? 'رصيدكم الدائن: '.number_format(-$bal, 2).' '.$cur.'.' : 'تم سداد الحساب بالكامل.'))
            .($m->voucher_token ? "\nالسند: ".$m->voucherPublicUrl() : '')
            .($party->statement_token ? "\nكشف الحساب: ".$party->statementUrl() : '')."\nشكرًا لكم — ".$party->establishment->displayBrand('ar');

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }
}
