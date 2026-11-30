<?php

namespace App\Http\Controllers;

use App\Accounting\Budgets;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Department;
use App\Models\FinancialAccount;
use App\Models\PaymentTerminal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashMovementController extends Controller
{
    public function index(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $filters = $request->only(['direction', 'method', 'cash_register_id', 'from', 'to', 'department_id', 'category']);

        $query = CashMovement::with(['cashRegister.branch', 'financialAccount', 'terminal', 'user', 'attachments'])
            ->where('establishment_id', $estId)
            ->when($filters['direction'] ?? null, fn ($q, $v) => $q->where('direction', $v))
            ->when($filters['method'] ?? null, fn ($q, $v) => $q->where('method', $v))
            ->whereIn('branch_id', $request->user()->branchIds())
            ->when($filters['cash_register_id'] ?? null, fn ($q, $v) => $q->where('cash_register_id', $v))
            ->when($filters['department_id'] ?? null, fn ($q, $v) => $q->where('department_id', $v))
            ->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v));

        $summary = (clone $query)->selectRaw('method, direction, SUM(amount) as total')
            ->groupBy('method', 'direction')->get()
            ->groupBy('method')
            ->map(fn ($rows) => [
                'in' => (float) $rows->firstWhere('direction', 'in')?->total,
                'out' => (float) $rows->firstWhere('direction', 'out')?->total,
            ]);

        // بطاقة النقد: الرصيد الآن في حسابات نقدية الصناديق، ومعادلة اليوم (أول اليوم + الداخل − الطالع = الآن)
        $registers = $this->registers($estId)->whereIn('branch_id', $request->user()->branchIds()->all())
            ->when($filters['cash_register_id'] ?? null, fn ($c, $v) => $c->where('id', (int) $v));
        $now = (float) FinancialAccount::whereIn('id', $registers->pluck('cash_account_id')->filter())->sum('balance');
        $today = CashMovement::where('establishment_id', $estId)->where('method', 'cash')->whereIn('cash_register_id', $registers->pluck('id'))
            ->where('created_at', '>=', now()->timezone(config('app.display_timezone'))->startOfDay()->tz(config('app.timezone')))
            ->selectRaw('direction, SUM(amount) t')->groupBy('direction')->pluck('t', 'direction');
        $cash = ['now' => $now, 'in' => (float) ($today['in'] ?? 0), 'out' => (float) ($today['out'] ?? 0)];
        $cash['open'] = round($now - $cash['in'] + $cash['out'], 2);

        return view('cash', [
            'cash' => $cash,
            'movements' => $query->latest()->paginate(20)->withQueryString(),
            'summary' => $summary,
            'filters' => $filters,
            'registers' => $this->registers($estId),
            'departments' => Department::with('branch')->whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->orderBy('branch_id')->get(),
            'accounts' => FinancialAccount::where('establishment_id', $estId)->selectable()->visibleTo($request->user())->where('is_active', true)->get(),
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
            'category' => ['required', Rule::in(['expense', 'income', 'deposit', 'withdrawal'])],
            'expense_type' => ['nullable', Rule::in(array_keys(CashMovement::EXPENSE_TYPES + CashMovement::INCOME_TYPES))],
            'department_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'financial_account_id' => ['nullable', Rule::exists('financial_accounts', 'id')->where('establishment_id', $estId)],
            'payment_terminal_id' => ['nullable', 'required_if:method,card', Rule::exists('payment_terminals', 'id')->whereIn('branch_id', $this->branchIds($estId))],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer'],
            'description' => ['nullable', 'string', 'max:255'],
            'budget_confirm' => ['nullable', 'boolean'],
        ], [
            'payment_terminal_id.required_if' => __('اختر جهاز الشبكة.'),
            'reference.required_if' => __('اكتب رقم التحويل.'),
        ]);

        $register = CashRegister::with('openSession')->findOrFail($data['cash_register_id']);
        // المصروف طالع دائمًا والدخل داخل، ونوعه إلزامي
        if (in_array($data['category'], ['expense', 'income'], true)) {
            $data['direction'] = $data['category'] === 'expense' ? 'out' : 'in';
            $types = $data['category'] === 'expense' ? CashMovement::EXPENSE_TYPES : CashMovement::INCOME_TYPES;
            if (! isset($types[$data['expense_type'] ?? ''])) {
                return back()->withErrors(['expense_type' => ($data['category'] === 'expense' ? __('اختر نوع المصروف.') : __('اختر نوع الدخل.'))])->withInput();
            }
        } else {
            $data['expense_type'] = null;
        }
        // القسم لازم يكون من فرع الصندوق (فاضي = قسم الصندوق)
        if (! empty($data['department_id']) && ! Department::where('branch_id', $register->branch_id)->whereKey($data['department_id'])->exists()) {
            return back()->withErrors(['department_id' => __('القسم ليس من فرع هذا الصندوق.')])->withInput();
        }
        $terminal = isset($data['payment_terminal_id']) ? PaymentTerminal::find($data['payment_terminal_id']) : null;

        // الحساب: النقد لحساب الصندوق، والشبكة لحساب الجهاز، والتحويل للحساب المختار
        $accountId = match ($data['method']) {
            'cash' => $register->cash_account_id,
            'card' => $terminal->settlement_account_id,
            'transfer' => $data['financial_account_id'] ?? null,
        };
        if (! $accountId) {
            return back()->withErrors(['financial_account_id' => __('اختر الحساب المحوَّل إليه.')])->withInput();
        }

        // رقابة الموازنة: التنبيه ما يمنع، والمنع يحتاج صلاحية المحاسبة وتأكيد صريح
        $overruns = $data['category'] === 'expense' ? $this->overruns($request, $register, $data) : [];
        $over = $overruns ? max(array_column($overruns, 'over')) : null;
        $blocked = collect($overruns)->contains('control', 'block');
        $confirmed = $request->boolean('budget_confirm');
        if ($blocked && ! ($confirmed && $request->user()->hasPermission('accounting'))) {
            return back()->withErrors(['budget' => $request->user()->hasPermission('accounting')
                ? __('المصروف يتجاوز الموازنة المعتمدة بـ :amount ر.س — أكّد التجاوز لتسجيله.', ['amount' => number_format($over, 2)])
                : __('المصروف يتجاوز الموازنة المعتمدة بـ :amount ر.س والموازنة تمنع التجاوز. اطلب من المحاسب تسجيله.', ['amount' => number_format($over, 2)])])->withInput();
        }
        unset($data['budget_confirm']);

        CashMovement::create([
            ...$data,
            'budget_overrun' => $over,
            'budget_override_by' => $over ? $request->user()->id : null,
            'establishment_id' => $estId,
            'branch_id' => $register->branch_id,
            'register_session_id' => $register->openSession?->id,
            'financial_account_id' => $accountId,
            'payment_terminal_id' => $data['method'] === 'card' ? $terminal->id : null,
            'user_id' => $request->user()->id,
        ]);

        return redirect()->route('cash.index')->with('status', __('تم تسجيل الحركة.'))
            ->with('warning', $over ? __('تنبيه: المصروف تجاوز موازنة الشهر بـ :amount ر.س (:account — :center).', ['amount' => number_format($over, 2), 'account' => $overruns[0]['account'], 'center' => $overruns[0]['center']]) : null);
    }

    /** فحص حي من نافذة التسجيل: هل المصروف يتجاوز الموازنة المعتمدة؟ */
    public function budgetCheck(Request $request): JsonResponse
    {
        $estId = $request->user()->establishment_id;
        $data = $request->validate([
            'cash_register_id' => ['required', Rule::exists('cash_registers', 'id')->whereIn('branch_id', $this->branchIds($estId))],
            'expense_type' => ['required', Rule::in(array_keys(CashMovement::EXPENSE_TYPES))],
            'department_id' => ['nullable', 'integer'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);
        $register = CashRegister::findOrFail($data['cash_register_id']);
        $rows = $this->overruns($request, $register, $data);

        return response()->json([
            'can_override' => $request->user()->hasPermission('accounting'),
            'items' => array_map(fn ($r) => [
                'budget' => $r['budget']->name, 'center' => $r['center'], 'account' => $r['account'], 'control' => $r['control'],
                'budget_amount' => $r['budget_amount'], 'spent' => $r['spent'], 'after' => $r['after'], 'limit' => $r['limit'], 'over' => $r['over'],
                'year_budget' => $r['year_budget'], 'year_spent' => $r['year_spent'],
            ], $rows),
        ]);
    }

    private function overruns(Request $request, CashRegister $register, array $data): array
    {
        $dept = ! empty($data['department_id']) && Department::where('branch_id', $register->branch_id)->whereKey($data['department_id'])->exists()
            ? (int) $data['department_id'] : $register->department_id;
        try {
            return app(Budgets::class)->overruns($request->user()->establishment_id, 'expense_'.($data['expense_type'] ?: 'other'),
                $register->branch_id, $dept, (float) ($data['amount'] ?? 0));
        } catch (\Throwable $e) {
            // الرقابة ما توقف الصندوق لو الدليل ناقص
            report($e);

            return [];
        }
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
