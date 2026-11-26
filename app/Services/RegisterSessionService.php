<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\RegisterSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterSessionService
{
    public function open(CashRegister $register, float $openingCash, User $user): RegisterSession
    {
        return DB::transaction(function () use ($register, $openingCash, $user) {
            $locked = CashRegister::whereKey($register->id)->lockForUpdate()->first();
            if ($locked->openSession()->exists()) {
                throw ValidationException::withMessages(['cash_register_id' => 'يوجد وردية مفتوحة على هذا الصندوق.']);
            }

            return RegisterSession::create([
                'cash_register_id' => $register->id,
                'opened_by' => $user->id,
                'opened_at' => now(),
                'opening_cash' => round($openingCash, 2),
            ]);
        });
    }

    /** ملخص الوردية: النقد المتوقع، وكل طريقة، وكل جهاز شبكة، والمبيعات والمرتجعات */
    public function summary(RegisterSession $session): array
    {
        $rows = CashMovement::with('terminal:id,name,terminal_id')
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
            'terminal' => $g->first()->terminal?->name,
            'tid' => $g->first()->terminal?->terminal_id,
            'in' => round((float) $g->where('direction', 'in')->sum('total'), 2),
            'out' => round((float) $g->where('direction', 'out')->sum('total'), 2),
            'count' => (int) $g->sum('count'),
        ])->values()->all();

        $docs = Invoice::where('register_session_id', $session->id)->where('status', 'issued')
            ->selectRaw('kind, COUNT(*) as count, SUM(total) as total, SUM(vat) as vat')->groupBy('kind')->get()->keyBy('kind');

        return [
            'opening_cash' => (float) $session->opening_cash,
            'expected_cash' => round((float) $session->opening_cash + $byMethod['cash']['net'], 2),
            'methods' => $byMethod,
            'terminals' => $terminals,
            'sales' => ['count' => (int) ($docs['sale']->count ?? 0), 'total' => round((float) ($docs['sale']->total ?? 0), 2), 'vat' => round((float) ($docs['sale']->vat ?? 0), 2)],
            'returns' => ['count' => (int) ($docs['credit_note']->count ?? 0), 'total' => round((float) ($docs['credit_note']->total ?? 0), 2)],
        ];
    }

    public function close(RegisterSession $session, float $countedCash, User $user, ?string $notes = null): RegisterSession
    {
        if (! $session->isOpen()) {
            throw ValidationException::withMessages(['session' => 'الوردية مغلقة مسبقاً.']);
        }
        $summary = $this->summary($session);
        $summary['difference'] = round($countedCash - $summary['expected_cash'], 2);

        $session->update([
            'closed_by' => $user->id,
            'closed_at' => now(),
            'expected_cash' => $summary['expected_cash'],
            'counted_cash' => round($countedCash, 2),
            'totals' => $summary,
            'notes' => $notes,
        ]);

        return $session;
    }
}
