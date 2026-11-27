<?php

namespace App\Accounting;

use App\Models\JournalLine;
use App\Models\LedgerAccount;
use Illuminate\Support\Collection;

/**
 * القوائم المالية من القيود: ميزان المراجعة، قائمة الدخل، الميزانية العمومية، وكشف الحساب.
 * التواريخ «Y-m-d» (تاريخ القيد)، والفرع اختياري (null = كل الفروع).
 */
class Statements
{
    public function __construct(private int $establishmentId, private ?int $branchId = null) {}

    /** مجاميع المدين والدائن لكل حساب فرعي في فترة (from/to اختياريين) */
    public function sums(?string $from = null, ?string $to = null, ?string $before = null): Collection
    {
        return JournalLine::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->where('e.establishment_id', $this->establishmentId)
            ->when($this->branchId, fn ($q) => $q->where('journal_lines.branch_id', $this->branchId))
            ->when($from, fn ($q) => $q->where('e.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('e.entry_date', '<=', $to))
            ->when($before, fn ($q) => $q->where('e.entry_date', '<', $before))
            ->groupBy('journal_lines.ledger_account_id')
            ->selectRaw('journal_lines.ledger_account_id AS id, SUM(journal_lines.debit) AS debit, SUM(journal_lines.credit) AS credit')
            ->get()->keyBy('id')->map(fn ($r) => ['debit' => round((float) $r->debit, 2), 'credit' => round((float) $r->credit, 2)]);
    }

    public function accounts(): Collection
    {
        return LedgerAccount::where('establishment_id', $this->establishmentId)->orderBy('code')->get();
    }

    /**
     * ميزان المراجعة: لكل حساب (والمجموعات تجمع أبناءها) الرصيد الافتتاحي وحركة الفترة والختامي.
     * الأرصدة بالصافي (مدين موجب).
     */
    public function trialBalance(string $from, string $to): array
    {
        $accounts = $this->accounts();
        $open = $this->sums(before: $from);
        $period = $this->sums($from, $to);
        $rows = [];
        foreach ($accounts as $a) {
            $o = $open[$a->id] ?? ['debit' => 0, 'credit' => 0];
            $p = $period[$a->id] ?? ['debit' => 0, 'credit' => 0];
            $rows[$a->id] = [
                'account' => $a, 'opening' => round($o['debit'] - $o['credit'], 2),
                'debit' => $p['debit'], 'credit' => $p['credit'],
            ];
        }
        // المجموعات من تحت لفوق
        foreach ($accounts->sortByDesc(fn ($a) => strlen($a->code))->values() as $a) {
            if ($a->parent_id && isset($rows[$a->parent_id])) {
                foreach (['opening', 'debit', 'credit'] as $k) {
                    $rows[$a->parent_id][$k] = round($rows[$a->parent_id][$k] + $rows[$a->id][$k], 2);
                }
            }
        }
        foreach ($rows as &$r) {
            $r['closing'] = round($r['opening'] + $r['debit'] - $r['credit'], 2);
            $r['active'] = $r['opening'] != 0 || $r['debit'] != 0 || $r['credit'] != 0;
            $r['depth'] = $this->depth($r['account'], $accounts);
        }
        unset($r);
        $leaves = collect($rows)->filter(fn ($r) => ! $r['account']->is_group);

        return [
            'rows' => collect($rows)->values(),
            'totals' => [
                'opening_debit' => round($leaves->sum(fn ($r) => max(0, $r['opening'])), 2),
                'opening_credit' => round($leaves->sum(fn ($r) => max(0, -$r['opening'])), 2),
                'debit' => round($leaves->sum('debit'), 2), 'credit' => round($leaves->sum('credit'), 2),
                'closing_debit' => round($leaves->sum(fn ($r) => max(0, $r['closing'])), 2),
                'closing_credit' => round($leaves->sum(fn ($r) => max(0, -$r['closing'])), 2),
            ],
        ];
    }

    /** قائمة الدخل: الإيرادات − تكلفة المبيعات = مجمل الربح، − المصروفات = صافي الربح */
    public function incomeStatement(string $from, string $to): array
    {
        $sums = $this->sums($from, $to);
        $accounts = $this->accounts();
        $net = fn (LedgerAccount $a) => isset($sums[$a->id]) ? $a->natural($sums[$a->id]['debit'], $sums[$a->id]['credit']) : 0.0;
        $section = function (string $groupCode) use ($accounts, $net) {
            $group = $accounts->firstWhere('code', $groupCode);
            if (! $group) {
                return ['group' => null, 'lines' => collect(), 'total' => 0.0];
            }
            $lines = $accounts->filter(fn ($a) => ! $a->is_group && str_starts_with($a->code, $groupCode))
                ->map(fn ($a) => ['account' => $a, 'amount' => $net($a)])->filter(fn ($l) => $l['amount'] != 0)->values();

            return ['group' => $group, 'lines' => $lines, 'total' => round($lines->sum('amount'), 2)];
        };
        $sales = $section('41');
        $other = $section('42');
        $cost = $section('51');
        $opex = $section('52');
        $bank = $section('53');
        $gross = round($sales['total'] - $cost['total'], 2);
        $operating = round($gross - $opex['total'] - $bank['total'], 2);
        $netProfit = round($operating + $other['total'], 2);
        // حسابات أُضيفت يدوياً خارج المجموعات المعروفة
        $known = ['41', '42', '51', '52', '53'];
        $extraRevenue = $accounts->filter(fn ($a) => ! $a->is_group && $a->type === 'revenue' && ! in_array(substr($a->code, 0, 2), $known, true))->sum(fn ($a) => $net($a));
        $extraExpense = $accounts->filter(fn ($a) => ! $a->is_group && $a->type === 'expense' && ! in_array(substr($a->code, 0, 2), $known, true))->sum(fn ($a) => $net($a));
        $netProfit = round($netProfit + $extraRevenue - $extraExpense, 2);

        return compact('sales', 'other', 'cost', 'opex', 'bank', 'gross', 'operating', 'netProfit') + [
            'extraRevenue' => round($extraRevenue, 2), 'extraExpense' => round($extraExpense, 2),
            'margin' => $sales['total'] != 0 ? round($gross / $sales['total'] * 100, 1) : null,
            'netMargin' => $sales['total'] != 0 ? round($netProfit / $sales['total'] * 100, 1) : null,
        ];
    }

    /** الميزانية في تاريخ: الأصول = الخصوم + حقوق الملكية (ومنها أرباح الفترة غير المقفلة) */
    public function balanceSheet(string $asOf): array
    {
        $sums = $this->sums(to: $asOf);
        $accounts = $this->accounts();
        $bal = fn (LedgerAccount $a) => isset($sums[$a->id]) ? $a->natural($sums[$a->id]['debit'], $sums[$a->id]['credit']) : 0.0;
        $build = function (string $type) use ($accounts, $bal) {
            $groups = [];
            foreach ($accounts->where('type', $type)->where('is_group', false) as $a) {
                $amount = $bal($a);
                if ($amount == 0) {
                    continue;
                }
                $group = $this->sectionOf($a, $accounts);
                $groups[$group->id] ??= ['group' => $group, 'lines' => [], 'total' => 0];
                $groups[$group->id]['lines'][] = ['account' => $a, 'amount' => $amount];
                $groups[$group->id]['total'] = round($groups[$group->id]['total'] + $amount, 2);
            }
            ksort($groups);

            return ['groups' => array_values($groups), 'total' => round(array_sum(array_column($groups, 'total')), 2)];
        };
        $assets = $build('asset');
        $liabilities = $build('liability');
        $equity = $build('equity');
        $earnings = round($accounts->where('type', 'revenue')->where('is_group', false)->sum(fn ($a) => $bal($a))
            - $accounts->where('type', 'expense')->where('is_group', false)->sum(fn ($a) => $bal($a)), 2);
        $equityTotal = round($equity['total'] + $earnings, 2);

        return compact('assets', 'liabilities', 'equity', 'earnings', 'equityTotal') + [
            'liabilitiesAndEquity' => round($liabilities['total'] + $equityTotal, 2),
            'balanced' => abs($assets['total'] - ($liabilities['total'] + $equityTotal)) < 0.01,
        ];
    }

    /** كشف حساب: رصيد أول المدة + الحركات برصيد تراكمي (بطبيعة الحساب) */
    public function ledger(LedgerAccount $account, string $from, string $to, ?int $partyId = null): array
    {
        $ids = $account->is_group
            ? $this->accounts()->filter(fn ($a) => ! $a->is_group && str_starts_with($a->code, $account->code))->pluck('id')->all()
            : [$account->id];
        $base = fn () => JournalLine::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->where('e.establishment_id', $this->establishmentId)
            ->whereIn('journal_lines.ledger_account_id', $ids)
            ->when($this->branchId, fn ($q) => $q->where('journal_lines.branch_id', $this->branchId))
            ->when($partyId, fn ($q) => $q->where('journal_lines.party_id', $partyId));
        $o = $base()->where('e.entry_date', '<', $from)->selectRaw('COALESCE(SUM(journal_lines.debit),0) d, COALESCE(SUM(journal_lines.credit),0) c')->first();
        $opening = $account->natural((float) $o->d, (float) $o->c);
        $lines = $base()->whereBetween('e.entry_date', [$from, $to])
            ->with(['entry', 'party', 'account', 'branch'])
            ->orderBy('e.entry_date')->orderBy('e.id')->orderBy('journal_lines.id')
            ->select('journal_lines.*')->get();
        $running = $opening;
        $rows = $lines->map(function ($l) use (&$running, $account) {
            $running = round($running + $account->natural((float) $l->debit, (float) $l->credit), 2);

            return ['line' => $l, 'balance' => $running];
        });

        return [
            'opening' => $opening, 'rows' => $rows,
            'debit' => round($lines->sum(fn ($l) => (float) $l->debit), 2), 'credit' => round($lines->sum(fn ($l) => (float) $l->credit), 2),
            'closing' => $running,
        ];
    }

    private function depth(LedgerAccount $a, Collection $accounts): int
    {
        $d = 0;
        $byId = $accounts->keyBy('id');
        while ($a->parent_id && ($a = $byId->get($a->parent_id))) {
            $d++;
        }

        return $d;
    }

    /** المجموعة اللي تنعرض تحتها في الميزانية (المستوى الثاني، أو الأول لو ما فيه) */
    private function sectionOf(LedgerAccount $a, Collection $accounts): LedgerAccount
    {
        $byId = $accounts->keyBy('id');
        $chain = [$a];
        while ($a->parent_id && ($p = $byId->get($a->parent_id))) {
            $chain[] = $a = $p;
        }
        $chain = array_reverse($chain); // من الجذر

        return isset($chain[1]) && $chain[1]->is_group ? $chain[1] : $chain[0];
    }
}
