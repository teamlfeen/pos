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
 * النقد يدخل عهدة المحصّل (خارج وردية الدرج) ويتسلّم للصندوق من «عهدة المندوبين»، والشبكة/التحويل على حساباتها مباشرة.
 */
class CustomerCollection
{
    public function __construct(private readonly PaymentRecorder $recorder) {}

    /** @param array{method: string, amount: float|string, register_id?: int|null, payment_terminal_id?: int|null, financial_account_id?: int|null, reference?: string|null, note?: string|null} $data */
    public function collect(Party $party, User $user, array $data): CashMovement
    {
        // الشبكة: الحركة على صندوق فرع الجهاز (الجهاز تابع لفرع وحسابه)
        $terminalBranch = $data['method'] === 'card' && ! empty($data['payment_terminal_id'])
            ? PaymentTerminal::whereIn('branch_id', $user->branchIds())->whereKey($data['payment_terminal_id'])->value('branch_id') : null;
        $register = $this->register($user, $data['register_id'] ?? null, $terminalBranch);
        $payment = ['method' => $data['method'], 'amount' => round((float) $data['amount'], 2), 'reference' => $data['reference'] ?? null,
            'payment_terminal_id' => $data['payment_terminal_id'] ?? null, 'financial_account_id' => $data['financial_account_id'] ?? null];
        if ($data['method'] === 'cash') {
            $limit = $user->custody_limit === null ? null : (float) $user->custody_limit;
            if ($limit !== null && $user->custodyBalance() + $payment['amount'] > $limit + 0.001) {
                throw ValidationException::withMessages(['amount' => 'تجاوزت حد عهدتك النقدية ('.number_format($limit, 2).' ر.س، في عهدتك الآن '.number_format($user->custodyBalance(), 2)
                    .'). سلّم النقد للصندوق أول، أو حصّل بالشبكة أو التحويل.']);
            }
            $payment['custody_account_id'] = OnlineOrderService::custodyAccount($user, (int) $register->branch_id)->id;
        }

        return DB::transaction(function () use ($party, $user, $register, $payment, $data) {
            $locked = Party::lockForUpdate()->findOrFail($party->id);
            $movement = $this->recorder->record($register, 'in', $payment, 'customer_payment', $user, null, $locked->id,
                trim('تحصيل '.$user->name.' — '.$locked->name.(empty($data['note']) ? '' : ' — '.$data['note'])));
            $movement->forceFill(['channel' => 'app'])->save();
            $locked->decrement('balance', $payment['amount']);
            $party->setRawAttributes($locked->fresh()->getAttributes(), true);

            return $movement;
        });
    }

    /** الصندوق المرجعي للحركة (الفرع وأجهزة الشبكة): المختار في التطبيق، وإلا أول صندوق في فروع الموظف */
    private function register(User $user, $id, ?int $branchId = null): CashRegister
    {
        $registers = CashRegister::with('branch', 'openSession')->whereIn('branch_id', $branchId ? [$branchId] : $user->branchIds())->where('is_active', true)->orderBy('id');
        $register = $id ? (clone $registers)->find($id) : null;

        return $register ?? $registers->first() ?? throw ValidationException::withMessages(['register_id' => 'ما فيه صندوق في فرعك تتسجل عليه الحركة.']);
    }

    /** إيصال واتساب للعميل بالمبلغ والرصيد بعده ورابط كشفه (لو مُشارك) */
    public static function receiptWhatsapp(Party $party, CashMovement $m): ?string
    {
        $phone = preg_replace('/^05/', '9665', preg_replace('/\D+/', '', (string) $party->phone));
        if (! $phone) {
            return null;
        }
        $bal = (float) $party->balance;
        $text = 'السلام عليكم '.$party->name."،\nاستلمنا منكم ".number_format((float) $m->amount, 2).' ر.س ('.CashMovement::METHODS[$m->method].') بتاريخ '
            .$m->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i').".\n"
            .($bal > 0 ? 'الرصيد المتبقي: '.number_format($bal, 2).' ر.س.' : ($bal < 0 ? 'رصيدكم الدائن: '.number_format(-$bal, 2).' ر.س.' : 'تم سداد الحساب بالكامل.'))
            .($party->statement_token ? "\nكشف الحساب: ".$party->statementUrl() : '')."\nشكراً لكم — ".$party->establishment->name;

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }
}
