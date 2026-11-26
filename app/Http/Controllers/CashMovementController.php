<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\PaymentTerminal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashMovementController extends Controller
{
    public function index(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $filters = $request->only(['direction', 'method', 'cash_register_id', 'from', 'to']);

        $query = CashMovement::with(['cashRegister.branch', 'financialAccount', 'terminal', 'user'])
            ->where('establishment_id', $estId)
            ->when($filters['direction'] ?? null, fn ($q, $v) => $q->where('direction', $v))
            ->when($filters['method'] ?? null, fn ($q, $v) => $q->where('method', $v))
            ->when($filters['cash_register_id'] ?? null, fn ($q, $v) => $q->where('cash_register_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v));

        $summary = (clone $query)->selectRaw('method, direction, SUM(amount) as total')
            ->groupBy('method', 'direction')->get()
            ->groupBy('method')
            ->map(fn ($rows) => [
                'in' => (float) $rows->firstWhere('direction', 'in')?->total,
                'out' => (float) $rows->firstWhere('direction', 'out')?->total,
            ]);

        return view('cash', [
            'movements' => $query->latest()->paginate(20)->withQueryString(),
            'summary' => $summary,
            'filters' => $filters,
            'registers' => $this->registers($estId),
            'accounts' => FinancialAccount::where('establishment_id', $estId)->where('is_active', true)->get(),
            'terminals' => PaymentTerminal::whereIn('branch_id', $this->branchIds($estId))->where('is_active', true)->get(),
        ]);
    }

    /** تسجيل داخل/طالع يدوي (إيداع، سحب، مصروف) */
    public function store(Request $request): RedirectResponse
    {
        $estId = $request->user()->establishment_id;
        $data = $request->validate([
            'cash_register_id' => ['required', Rule::exists('cash_registers', 'id')->whereIn('branch_id', $this->branchIds($estId))],
            'direction' => ['required', Rule::in(['in', 'out'])],
            'method' => ['required', Rule::in(array_keys(CashMovement::METHODS))],
            'category' => ['required', Rule::in(['expense', 'deposit', 'withdrawal'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'financial_account_id' => ['nullable', Rule::exists('financial_accounts', 'id')->where('establishment_id', $estId)],
            'payment_terminal_id' => ['nullable', 'required_if:method,card', Rule::exists('payment_terminals', 'id')->whereIn('branch_id', $this->branchIds($estId))],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'payment_terminal_id.required_if' => 'اختر جهاز الشبكة.',
            'reference.required_if' => 'اكتب رقم التحويل.',
        ]);

        $register = CashRegister::with('openSession')->findOrFail($data['cash_register_id']);
        $terminal = isset($data['payment_terminal_id']) ? PaymentTerminal::find($data['payment_terminal_id']) : null;

        // الحساب: النقد لحساب الصندوق، والشبكة لحساب الجهاز، والتحويل للحساب المختار
        $accountId = match ($data['method']) {
            'cash' => $register->cash_account_id,
            'card' => $terminal->settlement_account_id,
            'transfer' => $data['financial_account_id'] ?? null,
        };
        if (! $accountId) {
            return back()->withErrors(['financial_account_id' => 'اختر الحساب المحوَّل إليه.'])->withInput();
        }

        CashMovement::create([
            ...$data,
            'establishment_id' => $estId,
            'branch_id' => $register->branch_id,
            'register_session_id' => $register->openSession?->id,
            'financial_account_id' => $accountId,
            'payment_terminal_id' => $data['method'] === 'card' ? $terminal->id : null,
            'user_id' => $request->user()->id,
        ]);

        return redirect()->route('cash.index')->with('status', 'تم تسجيل الحركة.');
    }

    private function branchIds(int $estId)
    {
        return Branch::where('establishment_id', $estId)->pluck('id');
    }

    private function registers(int $estId)
    {
        return CashRegister::with('branch')->whereIn('branch_id', $this->branchIds($estId))->get();
    }
}
