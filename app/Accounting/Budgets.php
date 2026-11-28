<?php

namespace App\Accounting;

use App\Models\Branch;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Department;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * الموازنات التقديرية: مبلغ لكل (حساب إيراد/مصروف × مركز تكلفة × شهر)، ومقارنتها بالفعلي من القيود.
 * المبالغ «بالحجم»: الإيراد موجب والمصروف موجب، ومردودات المبيعات تُعامل كتكلفة (تنقص الربح).
 * الانحراف = الفعلي − الموازنة، وهو «في صالحك» لو الإيراد زاد أو المصروف نقص.
 */
class Budgets
{
    private function tz(): string
    {
        return config('app.display_timezone');
    }

    /** حسابات الموازنة: الحسابات الفرعية للإيرادات والمصروفات، مع kind = income | cost وsection للتجميع */
    public function accounts(int $establishmentId): Collection
    {
        return LedgerAccount::where('establishment_id', $establishmentId)->whereIn('type', ['revenue', 'expense'])
            ->where('is_group', false)->orderBy('code')->get()
            ->each(function (LedgerAccount $a) {
                $a->kind = $a->type === 'revenue' && $a->system_key !== 'sales_returns' ? 'income' : 'cost';
                $two = substr($a->code, 0, 2);
                $a->section = match (true) {
                    $a->kind === 'income' => $two === '41' ? 'sales' : 'other_income',
                    $a->system_key === 'sales_returns', $two === '51' => 'cost_of_sales',
                    $two === '53' => 'bank',
                    default => 'opex',
                };
            });
    }

    public const SECTIONS = [
        'sales' => 'إيرادات النشاط', 'cost_of_sales' => 'المردودات وتكلفة المبيعات', 'opex' => 'المصروفات التشغيلية',
        'bank' => 'المصروفات البنكية والعمولات', 'other_income' => 'إيرادات أخرى',
    ];

    /** مراكز التكلفة للنطاق: [key => الاسم]، و«none» للحركات بدون قسم/فرع */
    public function centers(int $establishmentId, string $scope): array
    {
        $out = $scope === 'branch'
            ? Branch::where('establishment_id', $establishmentId)->orderBy('id')->pluck('name', 'id')->all()
            : Department::query()->join('branches', 'branches.id', '=', 'departments.branch_id')->where('branches.establishment_id', $establishmentId)
                ->orderBy('departments.branch_id')->orderBy('departments.id')->get(['departments.id', 'departments.name', 'branches.name as branch_name'])
                ->mapWithKeys(fn ($d) => [$d->id => $d->name.' — '.$d->branch_name])->all();
        $out = array_combine(array_map('strval', array_keys($out)), $out);
        $out['none'] = $scope === 'branch' ? __('المنشأة (بدون فرع)') : __('غير موزّع على قسم');

        return $out;
    }

    /**
     * الفعلي من القيود بين تاريخين: [account_id][center][Y-m] = المبلغ بالحجم.
     */
    public function actuals(int $establishmentId, string $scope, string $from, string $to): array
    {
        $dim = 'journal_lines.'.($scope === 'branch' ? 'branch_id' : 'department_id');
        $accounts = $this->accounts($establishmentId)->keyBy('id');
        $rows = JournalLine::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->where('e.establishment_id', $establishmentId)->where('e.kind', '!=', 'closing')
            ->whereBetween('e.entry_date', [$from, $to])->whereIn('journal_lines.ledger_account_id', $accounts->keys())
            ->groupBy('journal_lines.ledger_account_id', $dim, DB::raw('SUBSTR(e.entry_date, 1, 7)'))
            ->selectRaw("journal_lines.ledger_account_id AS id, {$dim} AS c, SUBSTR(e.entry_date, 1, 7) AS ym, SUM(journal_lines.debit) AS d, SUM(journal_lines.credit) AS cr")
            ->get();
        $out = [];
        foreach ($rows as $r) {
            $a = $accounts[$r->id];
            $amount = $a->kind === 'income' ? (float) $r->cr - (float) $r->d : (float) $r->d - (float) $r->cr;
            $key = $r->c ? (string) $r->c : 'none';
            $out[$r->id][$key][$r->ym] = round(($out[$r->id][$key][$r->ym] ?? 0) + $amount, 2);
        }

        return $out;
    }

    public function create(int $establishmentId, array $d, User $by): Budget
    {
        $year = (int) $d['year'];
        if (Budget::where(['establishment_id' => $establishmentId, 'year' => $year, 'scope' => $d['scope']])->exists()) {
            throw ValidationException::withMessages(['year' => __('توجد موازنة :scope لسنة :year — عدّلها بدلًا من إنشاء موازنة جديدة.', ['scope' => Budget::SCOPES[$d['scope']], 'year' => $year])]);
        }
        $growth = 1 + (float) ($d['growth'] ?? 0) / 100;

        return DB::transaction(function () use ($establishmentId, $d, $by, $year, $growth) {
            $budget = Budget::create([
                'establishment_id' => $establishmentId, 'year' => $year, 'scope' => $d['scope'], 'status' => 'draft',
                'name' => ($d['name'] ?? null) ?: 'موازنة '.Budget::SCOPES[$d['scope']].' '.$year, 'notes' => $d['notes'] ?? null, 'user_id' => $by->id,
                'control' => $d['control'] ?? 'warn', 'tolerance_pct' => (float) ($d['tolerance_pct'] ?? 0),
            ]);
            $method = $d['method'] ?? 'blank';
            $cells = [];
            if ($method === 'last_year') {
                foreach ($this->actuals($establishmentId, $d['scope'], ($year - 1).'-01-01', ($year - 1).'-12-31') as $acc => $centers) {
                    foreach ($centers as $c => $months) {
                        foreach ($months as $ym => $v) {
                            $cells[] = [$acc, $c, (int) substr($ym, 5, 2), $v * $growth];
                        }
                    }
                }
            } elseif ($method === 'average') {
                // آخر 3 أشهر مكتملة قبل الشهر الحالي
                $end = now($this->tz())->startOfMonth()->subDay();
                $start = $end->copy()->subMonthsNoOverflow(2)->startOfMonth();
                foreach ($this->actuals($establishmentId, $d['scope'], $start->toDateString(), $end->toDateString()) as $acc => $centers) {
                    foreach ($centers as $c => $months) {
                        $avg = array_sum($months) / 3 * $growth;
                        foreach (range(1, 12) as $m) {
                            $cells[] = [$acc, $c, $m, $avg];
                        }
                    }
                }
            }
            $rows = [];
            foreach ($cells as [$acc, $c, $m, $v]) {
                $v = round($v); // الموازنة بالريال الصحيح
                if (abs($v) >= 1) {
                    $rows[] = ['budget_id' => $budget->id, 'ledger_account_id' => $acc, 'center_id' => $c === 'none' ? null : (int) $c, 'month' => $m, 'amount' => $v];
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                BudgetLine::insert($chunk);
            }

            return $budget;
        });
    }

    /** مصفوفة الموازنة لمركز: [account_id][month] = المبلغ */
    public function grid(Budget $budget, string $center): array
    {
        $out = [];
        foreach ($budget->lines()->where('center_id', $center === 'none' ? null : (int) $center)->get() as $l) {
            $out[$l->ledger_account_id][$l->month] = (float) $l->amount;
        }

        return $out;
    }

    /** حفظ مركز كامل: cells[account_id][month] = مبلغ */
    public function saveCenter(Budget $budget, string $center, array $cells): void
    {
        if ($budget->isApproved()) {
            throw ValidationException::withMessages(['budget' => __('الموازنة معتمدة؛ أعدها إلى مسودة أولًا لتتمكن من تعديلها.')]);
        }
        if (! array_key_exists($center, $this->centers($budget->establishment_id, $budget->scope))) {
            throw ValidationException::withMessages(['center' => __('مركز التكلفة غير موجود.')]);
        }
        $valid = $this->accounts($budget->establishment_id)->pluck('id')->flip();
        $centerId = $center === 'none' ? null : (int) $center;
        DB::transaction(function () use ($budget, $cells, $valid, $centerId) {
            $budget->lines()->where('center_id', $centerId)->delete();
            $rows = [];
            foreach ($cells as $acc => $months) {
                if (! isset($valid[(int) $acc]) || ! is_array($months)) {
                    continue;
                }
                foreach ($months as $m => $v) {
                    $v = round((float) str_replace(',', '', (string) $v), 2);
                    if ((int) $m >= 1 && (int) $m <= 12 && abs($v) >= 0.01) {
                        $rows[] = ['budget_id' => $budget->id, 'ledger_account_id' => (int) $acc, 'center_id' => $centerId, 'month' => (int) $m, 'amount' => $v];
                    }
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                BudgetLine::insert($chunk);
            }
            $budget->touch();
        });
    }

    public const CONTROLS = ['none' => 'بدون رقابة', 'warn' => 'تنبيه عند التجاوز', 'block' => 'منع التجاوز (إلا بتأكيد من المحاسبة)'];

    /**
     * رقابة الموازنة على مصروف قبل تسجيله: لكل موازنة معتمدة للسنة (أقسام و/أو فروع) يحسب
     * موازنة الشهر وما صُرف فعلًا من القيود على نفس الحساب والمركز، ويرجع التجاوزات فقط.
     * الحد = الموازنة × (1 + نسبة السماح). حساب بدون موازنة لمركزه = لا رقابة عليه.
     *
     * @return array<int, array{budget: Budget, center: string, account: string, budget_amount: float, spent: float, after: float, limit: float, over: float, control: string, year_budget: float, year_spent: float}>
     */
    public function overruns(int $establishmentId, string $accountKey, int $branchId, ?int $departmentId, float $amount, ?Carbon $at = null): array
    {
        $at = ($at ?? now())->copy()->timezone($this->tz());
        $budgets = Budget::where(['establishment_id' => $establishmentId, 'year' => $at->year, 'status' => 'approved'])
            ->where('control', '!=', 'none')->get();
        if ($budgets->isEmpty()) {
            return [];
        }
        $accountId = app(Ledger::class)->accountId($establishmentId, $accountKey);
        $accountName = LedgerAccount::whereKey($accountId)->value('name');
        $out = [];
        foreach ($budgets as $budget) {
            $centerId = $budget->scope === 'branch' ? $branchId : $departmentId;
            $lines = $budget->lines()->where('ledger_account_id', $accountId)->where('center_id', $centerId)->pluck('amount', 'month');
            if ($lines->isEmpty()) {
                continue;
            }
            $monthBudget = (float) ($lines[$at->month] ?? 0);
            $dim = 'journal_lines.'.$budget->dim();
            $spent = fn (string $from) => (float) JournalLine::query()->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
                ->where('e.establishment_id', $establishmentId)->where('e.kind', '!=', 'closing')
                ->whereBetween('e.entry_date', [$from, $at->toDateString()])
                ->where('journal_lines.ledger_account_id', $accountId)->where($dim, $centerId)
                ->selectRaw('COALESCE(SUM(journal_lines.debit - journal_lines.credit), 0) v')->value('v');
            $monthSpent = round($spent($at->copy()->startOfMonth()->toDateString()), 2);
            $limit = round($monthBudget * (1 + (float) $budget->tolerance_pct / 100), 2);
            $after = round($monthSpent + $amount, 2);
            if ($after <= $limit + 0.004) {
                continue;
            }
            $centers = $this->centers($establishmentId, $budget->scope);
            $out[] = [
                'budget' => $budget, 'center' => $centers[(string) $centerId] ?? '—', 'account' => $accountName,
                'budget_amount' => $monthBudget, 'spent' => $monthSpent, 'after' => $after, 'limit' => $limit,
                'over' => round($after - $limit, 2), 'control' => $budget->control,
                'year_budget' => (float) $lines->sum(), 'year_spent' => round($spent($at->copy()->startOfYear()->toDateString()), 2),
            ];
        }

        return $out;
    }

    /**
     * المقارنة لفترة أشهر [from..to] من سنة الموازنة، لمركز واحد أو كل المراكز.
     * ترجع الصفوف (حساب/مجموع) والملخص لكل مركز والسلسلة الشهرية لصافي الربح.
     */
    public function compare(Budget $budget, ?string $center, int $fromMonth, int $toMonth): array
    {
        $estId = $budget->establishment_id;
        $accounts = $this->accounts($estId)->keyBy('id');
        $centers = $this->centers($estId, $budget->scope);
        $from = sprintf('%d-%02d-01', $budget->year, $fromMonth);
        $to = Carbon::createFromFormat('Y-m-d', sprintf('%d-%02d-01', $budget->year, $toMonth))->endOfMonth()->toDateString();
        $actuals = $this->actuals($estId, $budget->scope, $from, $to);
        $plan = [];
        $budget->lines()->whereBetween('month', [$fromMonth, $toMonth])
            ->when($center !== null, fn ($q) => $q->where('center_id', $center === 'none' ? null : (int) $center))
            ->get()->each(function ($l) use (&$plan) {
                $plan[$l->ledger_account_id][$l->center_id ? (string) $l->center_id : 'none'][$l->month] = (float) $l->amount;
            });

        $inCenter = fn ($c) => $center === null || (string) $c === $center;
        // لكل حساب: موازنة/فعلي إجمالي، ولكل مركز، ولكل شهر
        $acc = [];
        $byCenter = [];
        $byMonth = array_fill_keys(range($fromMonth, $toMonth), ['budget' => 0.0, 'actual' => 0.0]);
        foreach ($accounts as $id => $a) {
            $sign = $a->kind === 'income' ? 1 : -1; // أثره على صافي الربح
            foreach ($plan[$id] ?? [] as $c => $months) {
                foreach ($months as $m => $v) {
                    $acc[$id]['budget'] = ($acc[$id]['budget'] ?? 0) + $v;
                    $byCenter[$c]['budget'] = ($byCenter[$c]['budget'] ?? 0) + $sign * $v;
                    $byMonth[$m]['budget'] += $sign * $v;
                }
            }
            foreach ($actuals[$id] ?? [] as $c => $months) {
                if (! $inCenter($c)) {
                    continue;
                }
                foreach ($months as $ym => $v) {
                    $m = (int) substr($ym, 5, 2);
                    $acc[$id]['actual'] = ($acc[$id]['actual'] ?? 0) + $v;
                    $byCenter[$c]['actual'] = ($byCenter[$c]['actual'] ?? 0) + $sign * $v;
                    $byMonth[$m]['actual'] += $sign * $v;
                }
            }
        }

        $line = function (string $label, float $budgetV, float $actualV, string $kind, string $style = '', ?LedgerAccount $a = null) {
            $variance = round($actualV - $budgetV, 2);
            $favorable = abs($variance) < 0.005 ? null : ($kind === 'income' ? $variance > 0 : $variance < 0);

            return [
                'label' => $label, 'account' => $a, 'budget' => round($budgetV, 2), 'actual' => round($actualV, 2), 'variance' => $variance,
                'pct' => abs($budgetV) >= 0.01 ? round($variance / abs($budgetV) * 100, 1) : null,
                'used' => abs($budgetV) >= 0.01 ? round($actualV / $budgetV * 100, 1) : null,
                'favorable' => $favorable, 'kind' => $kind, 'style' => $style,
            ];
        };
        $rows = [];
        $totals = ['income' => [0.0, 0.0], 'cost' => [0.0, 0.0]];
        foreach (self::SECTIONS as $section => $title) {
            $sectionRows = [];
            $sb = $sa = 0.0;
            $kind = in_array($section, ['sales', 'other_income'], true) ? 'income' : 'cost';
            foreach ($accounts->where('section', $section) as $id => $a) {
                $b = $acc[$id]['budget'] ?? 0.0;
                $x = $acc[$id]['actual'] ?? 0.0;
                if (abs($b) < 0.005 && abs($x) < 0.005) {
                    continue;
                }
                $sectionRows[] = $line($a->name, $b, $x, $kind, 'detail', $a);
                $sb += $b;
                $sa += $x;
            }
            if (! $sectionRows) {
                continue;
            }
            $rows[] = ['heading' => $title];
            array_push($rows, ...$sectionRows);
            $rows[] = $line(__('إجمالي :title', ['title' => $title]), $sb, $sa, $kind, 'subtotal');
            $totals[$kind][0] += $sb;
            $totals[$kind][1] += $sa;
        }
        $net = $line(__('صافي الربح'), $totals['income'][0] - $totals['cost'][0], $totals['income'][1] - $totals['cost'][1], 'income', 'total');
        $rows[] = $net;

        $summary = [];
        foreach ($centers as $key => $name) {
            if (! $inCenter($key) || (! isset($byCenter[$key]))) {
                continue;
            }
            $summary[] = $line($name, $byCenter[$key]['budget'] ?? 0.0, $byCenter[$key]['actual'] ?? 0.0, 'income') + ['key' => $key];
        }

        return [
            'rows' => $rows, 'net' => $net, 'summary' => $summary,
            'income' => $line(__('الإيرادات'), $totals['income'][0], $totals['income'][1], 'income'),
            'cost' => $line(__('التكاليف والمصروفات'), $totals['cost'][0], $totals['cost'][1], 'cost'),
            'months' => $byMonth, 'from' => $from, 'to' => $to, 'centers' => $centers,
        ];
    }
}
