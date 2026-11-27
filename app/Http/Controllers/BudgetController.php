<?php

namespace App\Http\Controllers;

use App\Accounting\Budgets;
use App\Models\Budget;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** الموازنات التقديرية لمراكز التكلفة ومقارنتها بالفعلي (صلاحية accounting) */
class BudgetController extends Controller
{
    public function __construct(private readonly Budgets $budgets) {}

    private function own(Request $request, Budget $budget): void
    {
        abort_unless($budget->establishment_id === $request->user()->establishment_id, 404);
    }

    public function index(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $year = (int) now(config('app.display_timezone'))->format('Y');
        $month = (int) now(config('app.display_timezone'))->format('n');
        $list = Budget::with('user', 'approver')->where('establishment_id', $estId)->orderByDesc('year')->orderBy('scope')->get()
            ->each(function (Budget $b) use ($year, $month) {
                // ملخص حتى الشهر الحالي لسنة جارية، والسنة كاملة لغيرها
                $to = $b->year === $year ? $month : 12;
                $b->ytd = $b->year <= $year ? $this->budgets->compare($b, null, 1, $to) : null;
                $b->annual = (float) $b->lines()->sum('amount');
            });

        return view('accounting.budgets', ['list' => $list, 'year' => $year]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'scope' => ['required', Rule::in(array_keys(Budget::SCOPES))],
            'name' => ['nullable', 'string', 'max:120'],
            'method' => ['required', Rule::in(array_keys(Budget::METHODS))],
            'growth' => ['nullable', 'numeric', 'min:-90', 'max:500'],
            'notes' => ['nullable', 'string', 'max:255'],
            'control' => ['nullable', Rule::in(array_keys(Budgets::CONTROLS))],
            'tolerance_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [], ['year' => 'السنة', 'scope' => 'النطاق', 'growth' => 'نسبة النمو']);
        $budget = $this->budgets->create($request->user()->establishment_id, $data, $request->user());

        return redirect()->route('accounting.budgets.edit', $budget)->with('status', 'أُنشئت '.$budget->name.'. راجع الأرقام لكل مركز تكلفة واعتمدها.');
    }

    private function period(Request $request, Budget $budget): array
    {
        $now = now(config('app.display_timezone'));
        $current = $budget->year === (int) $now->format('Y') ? (int) $now->format('n') : ($budget->year < (int) $now->format('Y') ? 12 : 1);
        $period = $request->query('period', 'ytd');
        $m = max(1, min(12, $request->integer('month', $current)));

        return match ($period) {
            'month' => [$m, $m, 'month', $m],
            'quarter' => [intdiv($m - 1, 3) * 3 + 1, intdiv($m - 1, 3) * 3 + 3, 'quarter', $m],
            'year' => [1, 12, 'year', $m],
            default => [1, $m, 'ytd', $m],
        };
    }

    public function show(Request $request, Budget $budget): View|StreamedResponse
    {
        $this->own($request, $budget);
        [$from, $to, $period, $month] = $this->period($request, $budget);
        $centers = $this->budgets->centers($budget->establishment_id, $budget->scope);
        $center = $request->query('center');
        $center = $center !== null && array_key_exists($center, $centers) ? (string) $center : null;
        $report = $this->budgets->compare($budget, $center, $from, $to);

        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($report) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['البند', 'الموازنة', 'الفعلي', 'الانحراف', 'الانحراف %', 'التقييم']);
                foreach ($report['rows'] as $r) {
                    if (isset($r['heading'])) {
                        fputcsv($out, [$r['heading']]);
                        continue;
                    }
                    fputcsv($out, [$r['label'], number_format($r['budget'], 2, '.', ''), number_format($r['actual'], 2, '.', ''), number_format($r['variance'], 2, '.', ''),
                        $r['pct'] === null ? '' : $r['pct'], $r['favorable'] === null ? '' : ($r['favorable'] ? 'في صالحك' : 'ضدك')]);
                }
                fclose($out);
            }, 'budget-'.$budget->year.'-'.$budget->scope.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $overrides = \App\Models\CashMovement::where('establishment_id', $budget->establishment_id)->whereNotNull('budget_overrun')
            ->whereYear('created_at', $budget->year)->count();

        return view('accounting.budget', compact('budget', 'report', 'centers', 'center', 'period', 'month', 'from', 'to', 'overrides'));
    }

    public function edit(Request $request, Budget $budget): View
    {
        $this->own($request, $budget);
        $centers = $this->budgets->centers($budget->establishment_id, $budget->scope);
        $center = (string) $request->query('center', array_key_first($centers));
        abort_unless(array_key_exists($center, $centers), 404);
        $filled = $budget->lines()->selectRaw('center_id, SUM(amount) AS s')->groupBy('center_id')->pluck('s', 'center_id')
            ->mapWithKeys(fn ($s, $c) => [$c ? (string) $c : 'none' => (float) $s])->all();

        return view('accounting.budget-edit', [
            'budget' => $budget, 'centers' => $centers, 'center' => $center, 'filled' => $filled,
            'accounts' => $this->budgets->accounts($budget->establishment_id), 'grid' => $this->budgets->grid($budget, $center),
            'sections' => Budgets::SECTIONS,
        ]);
    }

    public function save(Request $request, Budget $budget): RedirectResponse
    {
        $this->own($request, $budget);
        $request->validate(['center' => ['required', 'string'], 'cells' => ['nullable', 'array']]);
        $this->budgets->saveCenter($budget, $request->input('center'), $request->input('cells', []));
        $name = $this->budgets->centers($budget->establishment_id, $budget->scope)[$request->input('center')] ?? '';

        return back()->with('status', 'حُفظت موازنة «'.$name.'».');
    }

    public function status(Request $request, Budget $budget): RedirectResponse
    {
        $this->own($request, $budget);
        $approve = $request->input('status') === 'approved';
        $budget->update($approve
            ? ['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]
            : ['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);

        return back()->with('status', $approve ? 'اعتُمدت '.$budget->name.'.' : 'رجعت '.$budget->name.' مسودة للتعديل.');
    }

    /** رقابة المصروفات تتعدّل حتى بعد الاعتماد (ما تغيّر أرقام الموازنة) */
    public function control(Request $request, Budget $budget): RedirectResponse
    {
        $this->own($request, $budget);
        $data = $request->validate([
            'control' => ['required', Rule::in(array_keys(Budgets::CONTROLS))],
            'tolerance_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [], ['tolerance_pct' => 'نسبة السماح']);
        $budget->update(['control' => $data['control'], 'tolerance_pct' => (float) ($data['tolerance_pct'] ?? 0)]);

        return back()->with('status', 'حُفظت رقابة المصروفات: '.Budgets::CONTROLS[$data['control']].'.');
    }

    public function destroy(Request $request, Budget $budget): RedirectResponse
    {
        $this->own($request, $budget);
        abort_if($budget->isApproved(), 422, 'الموازنة معتمدة.');
        $budget->delete();

        return redirect()->route('accounting.budgets')->with('status', 'حُذفت '.$budget->name.'.');
    }
}
