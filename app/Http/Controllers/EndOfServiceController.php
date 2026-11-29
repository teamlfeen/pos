<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EosRun;
use App\Models\EosSettlement;
use App\Models\FinancialAccount;
use App\Models\User;
use App\Services\EndOfServiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** مكافأة نهاية الخدمة: المخصص الشهري لكل موظف، والمخالصة النهائية عند انتهاء الخدمة */
class EndOfServiceController extends Controller
{
    public function __construct(private readonly EndOfServiceService $eos) {}

    private function tz(): string
    {
        return config('app.display_timezone');
    }

    private function guard(Request $request): User
    {
        abort_unless($request->user()->can('hr-eos'), 403);

        return $request->user();
    }

    private function employees(User $u)
    {
        return Employee::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds());
    }

    private function ownSettlement(Request $request, EosSettlement $s): User
    {
        $u = $this->guard($request);
        abort_unless($s->establishment_id === $u->establishment_id && $u->branchIds()->contains($s->branch_id), 404);

        return $u;
    }

    public function index(Request $request): View
    {
        $u = $this->guard($request);
        $estId = $u->establishment_id;
        $balances = $this->eos->balances($estId);
        $today = now($this->tz())->startOfDay();
        $employees = $this->employees($u)->with('branch', 'department')->orderByRaw("CASE status WHEN 'terminated' THEN 1 ELSE 0 END")->orderBy('name')->get();
        $settlements = EosSettlement::with('employee', 'account')->where('establishment_id', $estId)->whereIn('branch_id', $u->branchIds())->latest('end_date')->latest('id')->get();
        $paid = $settlements->where('status', 'paid')->keyBy('employee_id');
        $rows = $employees->map(function (Employee $e) use ($balances, $paid, $today) {
            $settled = $paid->get($e->id);
            $excluded = in_array($e->employment_type, EndOfServiceService::EXCLUDED_TYPES, true);
            $now = $settled || $excluded ? null : $e->endOfService(false, $today);

            return [
                'e' => $e, 'settled' => $settled, 'excluded' => $excluded, 'now' => $now,
                'resign' => $now ? round($now['full'] * EosSettlement::ratioFor('resignation', $now['years']), 2) : null,
                'balance' => $balances[$e->id] ?? 0.0,
            ];
        });
        $runs = EosRun::with('user')->where('establishment_id', $estId)->latest('month')->get();
        $last = $runs->first();
        $current = $rows->whereNotNull('now');

        return view('hr.end-of-service', [
            'rows' => $rows,
            'runs' => $runs,
            'settlements' => $settlements,
            'stats' => [
                'provision' => round($current->sum('balance'), 2),
                'liability' => round($current->sum(fn ($r) => $r['now']['full']), 2),
                'last' => $last,
                'last_total' => $last ? (float) $last->total : 0.0,
                'paid' => round((float) $settlements->where('status', 'paid')->sum('net'), 2),
                'count' => $current->count(),
            ],
            'nextMonth' => $this->eos->nextMonth($estId),
            'accounts' => FinancialAccount::where('establishment_id', $estId)->selectable()->where('is_active', true)->orderBy('type')->orderBy('name')->get(),
            'active' => $rows->filter(fn ($r) => ! $r['settled'])->pluck('e'),
        ]);
    }

    public function accrue(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']], [], ['month' => __('الشهر')]);
        $runs = $this->eos->accrue($u->establishment_id, $data['month'], $u);
        $total = array_sum(array_map(fn ($r) => (float) $r->total, $runs));

        return back()->with('status', __('رُحّل مخصص نهاية الخدمة لـ:count شهر بمصروف :amount.', ['count' => count($runs), 'amount' => number_format($total, 2)]));
    }

    public function destroyRun(Request $request, EosRun $run): RedirectResponse
    {
        $u = $this->guard($request);
        abort_unless($run->establishment_id === $u->establishment_id, 404);
        $this->eos->deleteRun($run);

        return back()->with('status', __('حُذف ترحيل مخصص :month.', ['month' => $run->monthLabel()]));
    }

    private function settlementRules(): array
    {
        return [
            'end_date' => ['required', 'date', 'before_or_equal:'.now($this->tz())->addMonths(3)->toDateString()],
            'reason' => ['required', Rule::in(array_keys(EosSettlement::REASONS))],
            'leave_days' => ['nullable', 'numeric', 'min:0', 'max:365'],
            'other_dues' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'other_deductions' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'financial_account_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** معاينة المخالصة (JSON) لنافذة التسوية */
    public function quote(Request $request, string $employee): JsonResponse
    {
        $u = $this->guard($request);
        $e = $this->employees($u)->where('public_id', $employee)->firstOrFail();
        $d = $request->validate(['end_date' => ['required', 'date']] + array_diff_key($this->settlementRules(), ['end_date' => 1, 'financial_account_id' => 1, 'notes' => 1]));
        $q = $this->eos->quote($e, $d['end_date'], $d['reason'], isset($d['leave_days']) ? (float) $d['leave_days'] : null, (float) ($d['other_dues'] ?? 0), (float) ($d['other_deductions'] ?? 0));
        unset($q['advances']);

        return response()->json($q);
    }

    public function settle(Request $request, string $employee): RedirectResponse
    {
        $u = $this->guard($request);
        $e = $this->employees($u)->where('public_id', $employee)->firstOrFail();
        $data = $request->validate($this->settlementRules(), [], [
            'end_date' => __('تاريخ انتهاء الخدمة'), 'reason' => __('السبب'), 'leave_days' => __('أيام الإجازة'), 'financial_account_id' => __('الحساب'),
        ]);
        $s = $this->eos->settle($e, $data, $u);

        return redirect()->route('hr.eos.voucher', $s)->with('status', __('صُرفت المخالصة :number لـ:name بصافي :amount.', ['number' => $s->number, 'name' => $e->name, 'amount' => number_format((float) $s->net, 2)]));
    }

    public function cancel(Request $request, EosSettlement $settlement): RedirectResponse
    {
        $u = $this->ownSettlement($request, $settlement);
        $this->eos->cancel($settlement, $u);

        return redirect()->route('hr.eos')->with('status', __('أُلغيت المخالصة :number وعاد الموظف إلى حالته السابقة.', ['number' => $settlement->number]));
    }

    public function voucher(Request $request, EosSettlement $settlement): View
    {
        $this->ownSettlement($request, $settlement);
        $settlement->load('employee.branch', 'employee.department', 'account', 'user');

        return view('hr.eos-voucher', ['s' => $settlement, 'e' => $settlement->employee, 'est' => $request->user()->establishment]);
    }
}
