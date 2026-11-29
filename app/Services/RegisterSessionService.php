<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\PaymentTerminal;
use App\Models\RegisterSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterSessionService
{
    /** الافتتاح: العهدة النقدية مكتوبة، أو مجموع جرد الفئات [القيمة => العدد] إن وُجد. الصندوق المقفل لا يُفتح */
    public function open(CashRegister $register, float $openingCash, User $user, array $denominations = []): RegisterSession
    {
        return DB::transaction(function () use ($register, $openingCash, $user, $denominations) {
            $locked = CashRegister::whereKey($register->id)->lockForUpdate()->first();
            if ($locked->is_locked) {
                throw ValidationException::withMessages(['cash_register_id' => __('الصندوق مقفل من الإدارة — لا يمكن فتح وردية عليه.')]);
            }
            if ($locked->openSession()->exists()) {
                throw ValidationException::withMessages(['cash_register_id' => __('يوجد وردية مفتوحة على هذا الصندوق.')]);
            }
            $denoms = self::countDenominations($denominations);
            if ($denoms) {
                $openingCash = array_sum(array_column($denoms, 'total'));
            }

            return RegisterSession::create([
                'cash_register_id' => $register->id,
                'opened_by' => $user->id,
                'opened_at' => now(),
                'opening_cash' => round($openingCash, 2),
                'opening_denominations' => $denoms ?: null,
            ]);
        });
    }

    /** ملخص الوردية: النقد المتوقع، وكل طريقة، وكل جهاز شبكة، والمبيعات والمرتجعات */
    public function summary(RegisterSession $session): array
    {
        $rows = CashMovement::with('terminal:id,public_id,name,terminal_id')
            ->where('register_session_id', $session->id)
            ->selectRaw('method, direction, payment_terminal_id, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('method', 'direction', 'payment_terminal_id')->get();

        $byMethod = [];
        foreach (array_keys(CashMovement::METHODS) as $m) {
            $in = (float) $rows->where('method', $m)->where('direction', 'in')->sum('total');
            $out = (float) $rows->where('method', $m)->where('direction', 'out')->sum('total');
            $byMethod[$m] = ['in' => round($in, 2), 'out' => round($out, 2), 'net' => round($in - $out, 2)];
        }

        $terminals = $rows->where('method', 'card')->groupBy('payment_terminal_id')->map(fn ($g) => [
            'id' => $g->first()->payment_terminal_id,
            'terminal' => $g->first()->terminal?->name,
            'tid' => $g->first()->terminal?->terminal_id,
            'in' => round((float) $g->where('direction', 'in')->sum('total'), 2),
            'out' => round((float) $g->where('direction', 'out')->sum('total'), 2),
            'count' => (int) $g->sum('count'),
        ])->values()->all();

        $docs = Invoice::where('register_session_id', $session->id)->where('status', 'issued')
            ->selectRaw('kind, COUNT(*) as count, SUM(total) as total, SUM(vat) as vat')->groupBy('kind')->get()->keyBy('kind');

        $voids = \App\Models\PosVoid::where('register_session_id', $session->id)
            ->selectRaw('action, COUNT(*) as count, SUM(amount) as amount')->groupBy('action')->get()->keyBy('action');

        return [
            'voids' => ['count' => (int) $voids->sum('count'), 'amount' => round((float) $voids->sum('amount'), 2),
                'cleared' => (int) ($voids['sale_cleared']->count ?? 0)],
            'opening_cash' => (float) $session->opening_cash,
            'expected_cash' => round((float) $session->opening_cash + $byMethod['cash']['net'], 2),
            'methods' => $byMethod,
            'terminals' => $terminals,
            'sales' => ['count' => (int) ($docs['sale']->count ?? 0), 'total' => round((float) ($docs['sale']->total ?? 0), 2), 'vat' => round((float) ($docs['sale']->vat ?? 0), 2)],
            'returns' => ['count' => (int) ($docs['credit_note']->count ?? 0), 'total' => round((float) ($docs['credit_note']->total ?? 0), 2)],
        ];
    }

    /** أجهزة المطابقة: المستخدمة في الوردية + النشطة المربوطة بالصندوق */
    public function terminalsFor(RegisterSession $session, array $summary)
    {
        $used = array_filter(array_column($summary['terminals'], 'id'));

        return PaymentTerminal::where('branch_id', $session->cashRegister->branch_id)
            ->where(fn ($q) => $q->whereIn('id', $used)->orWhere(fn ($q) => $q->where('cash_register_id', $session->cash_register_id)->where('is_active', true)))
            ->orderBy('name')->get();
    }

    /** فئات الريال للعدّ (ورق ثم معدن) */
    public const DENOMINATIONS = [500, 200, 100, 50, 20, 10, 5, 1, 2.0, 0.5, 0.25, 0.1, 0.05];

    /** [القيمة => العدد] → [{value, count, total}] للفئات المعروفة فقط، بترتيب الفئات */
    public static function countDenominations(array $denominations): array
    {
        $out = [];
        foreach (self::DENOMINATIONS as $v) {
            $n = (int) ($denominations[(string) $v] ?? $denominations[$v] ?? 0);
            if ($n > 0) {
                $out[] = ['value' => $v, 'count' => $n, 'total' => round($v * $n, 2)];
            }
        }

        return $out;
    }

    /**
     * الإغلاق: النقد المعدود (أو مجموع الفئات [قيمة => عدد])، ومطابقة كل جهاز شبكة مع تقرير الجهاز (terminalCounts [id => المبلغ])،
     * والفرق النقدي يُسجَّل حركة «عجز/زيادة الصندوق» فيصير رصيد حساب الصندوق = المعدود فعلًا.
     */
    public function close(RegisterSession $session, float $countedCash, User $user, ?string $notes = null, array $denominations = [], array $terminalCounts = []): RegisterSession
    {
        return DB::transaction(function () use ($session, $countedCash, $user, $notes, $denominations, $terminalCounts) {
            $session = RegisterSession::with('cashRegister.branch')->lockForUpdate()->findOrFail($session->id);
            if (! $session->isOpen()) {
                throw ValidationException::withMessages(['session' => __('الوردية مغلقة مسبقًا.')]);
            }
            $summary = $this->summary($session);

            $denoms = [];
            foreach (self::DENOMINATIONS as $v) {
                $n = (int) ($denominations[(string) $v] ?? $denominations[$v] ?? 0);
                if ($n > 0) {
                    $denoms[] = ['value' => $v, 'count' => $n, 'total' => round($v * $n, 2)];
                }
            }
            if ($denoms) {
                $countedCash = round(array_sum(array_column($denoms, 'total')), 2);
            }
            $summary['denominations'] = $denoms;
            $summary['difference'] = round($countedCash - $summary['expected_cash'], 2);

            // مطابقة أجهزة الشبكة: المتوقع من النظام مقابل تقرير الجهاز (الإجمالي في إيصال التسوية)
            $expected = collect($summary['terminals'])->keyBy('id');
            $summary['terminal_check'] = $this->terminalsFor($session, $summary)
                ->map(function ($t) use ($expected, $terminalCounts) {
                    $exp = round((float) ($expected[$t->id]['in'] ?? 0) - (float) ($expected[$t->id]['out'] ?? 0), 2);
                    $rep = array_key_exists($t->id, $terminalCounts) && $terminalCounts[$t->id] !== null && $terminalCounts[$t->id] !== '' ? round((float) $terminalCounts[$t->id], 2) : null;

                    return ['id' => $t->id, 'terminal' => $t->name, 'tid' => $t->terminal_id, 'count' => (int) ($expected[$t->id]['count'] ?? 0),
                        'expected' => $exp, 'reported' => $rep, 'difference' => $rep === null ? null : round($rep - $exp, 2)];
                })->values()->all();

            $session->update([
                'closed_by' => $user->id,
                'closed_at' => now(),
                'expected_cash' => $summary['expected_cash'],
                'counted_cash' => round($countedCash, 2),
                'totals' => $summary,
                'notes' => $notes,
            ]);

            if (abs($summary['difference']) >= 0.01 && $session->cashRegister->cash_account_id) {
                $r = $session->cashRegister;
                CashMovement::create([
                    'establishment_id' => $r->branch->establishment_id, 'branch_id' => $r->branch_id, 'cash_register_id' => $r->id,
                    'register_session_id' => $session->id, 'direction' => $summary['difference'] > 0 ? 'in' : 'out', 'method' => 'cash',
                    'amount' => abs($summary['difference']), 'financial_account_id' => $r->cash_account_id, 'category' => 'cash_over_short',
                    'source_type' => $session->getMorphClass(), 'source_id' => $session->id, 'reference' => 'SES-'.$session->id,
                    'description' => ($summary['difference'] > 0 ? 'زيادة' : 'عجز').' عند إغلاق وردية '.$r->name.' — '.$user->name, 'user_id' => $user->id,
                ]);
            }

            return $session;
        });
    }
}
