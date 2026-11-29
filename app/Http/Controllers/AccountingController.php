<?php

namespace App\Http\Controllers;

use App\Accounting\Chart;
use App\Accounting\Journal;
use App\Accounting\Ledger;
use App\Accounting\LedgerAudit;
use App\Accounting\Statements;
use App\Accounting\VatFiling;
use App\Accounting\YearEnd;
use App\Models\Branch;
use App\Models\Department;
use App\Models\DepreciationRun;
use App\Models\FinancialAccount;
use App\Models\FiscalYear;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\VatReturn;
use App\Services\FixedAssetService;
use App\Support\DateRange;
use App\Support\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** المحاسبة: دليل الحسابات، دفتر اليومية، القيود اليدوية، والقوائم المالية */
class AccountingController extends Controller
{
    public function overview(Request $request): View
    {
        $estId = $this->est($request);
        $branchId = $this->branch($request);
        $range = DateRange::fromRequest($request, 'month');
        [$from, $to] = $range->dates();
        $st = new Statements($estId, $branchId);
        $income = $st->incomeStatement($from, $to);
        $sheet = $st->balanceSheet($to);
        $closing = $st->sums(to: $to);
        $accounts = $st->accounts();
        $bal = function (string $prefixOrKey) use ($accounts, $closing) {
            $list = $accounts->filter(fn ($a) => ! $a->is_group && ($a->system_key === $prefixOrKey || str_starts_with($a->code, $prefixOrKey)));

            return round($list->sum(fn ($a) => isset($closing[$a->id]) ? $a->natural($closing[$a->id]['debit'], $closing[$a->id]['credit']) : 0), 2);
        };

        return view('accounting.overview', [
            'range' => $range, 'branches' => $this->branches($request), 'income' => $income, 'sheet' => $sheet,
            'kpi' => [
                'cash' => $bal('1101') + $bal('1103'), 'bank' => $bal('1102'), 'receivable' => $bal('receivable'), 'payable' => $bal('payable'),
                'inventory' => $bal('inventory'), 'vat' => round($bal('vat_output') - $bal('vat_input'), 2),
                'salaries' => $bal('salaries_payable') + $bal('gosi_payable'),
            ],
            'recent' => JournalEntry::with('lines.account')->where('establishment_id', $estId)
                ->when($branchId, fn ($q) => $q->whereHas('lines', fn ($l) => $l->where('branch_id', $branchId)))
                ->latest('entry_date')->latest('id')->limit(8)->get(),
            'counts' => JournalEntry::where('establishment_id', $estId)->whereBetween('entry_date', [$from, $to])
                ->selectRaw('kind, COUNT(*) c')->groupBy('kind')->pluck('c', 'kind'),
            'locked' => $request->user()->establishment->books_locked_until,
            'audit' => LedgerAudit::refresh($request->user()->establishment),
            'auditLast' => LedgerAudit::last($request->user()->establishment),
        ]);
    }

    public function chart(Request $request): View
    {
        $estId = $this->est($request);
        Chart::ensure($estId);
        $branchId = $this->branch($request);
        $st = new Statements($estId, $branchId);
        $tb = $st->trialBalance('1900-01-01', now(config('app.display_timezone'))->toDateString(), true);

        return view('accounting.chart', [
            'rows' => $tb['rows'], 'branches' => $this->branches($request),
            'groups' => LedgerAccount::where('establishment_id', $estId)->where('is_group', true)->orderBy('code')->get(),
            'usage' => JournalLine::whereIn('ledger_account_id', $tb['rows']->pluck('account.id'))->selectRaw('ledger_account_id, COUNT(*) c')->groupBy('ledger_account_id')->pluck('c', 'ledger_account_id'),
            'q' => trim((string) $request->query('q')),
        ]);
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $estId = $this->est($request);
        $data = $this->validateAccount($request, $estId);
        $parent = LedgerAccount::where('establishment_id', $estId)->where('is_group', true)->findOrFail($data['parent_id']);
        LedgerAccount::create($data + ['establishment_id' => $estId, 'type' => $parent->type, 'is_group' => $request->boolean('is_group')]);

        return back()->with('status', __('تمت إضافة الحساب :code — :name.', ['code' => $data['code'], 'name' => $data['name']]));
    }

    public function updateAccount(Request $request, LedgerAccount $account): RedirectResponse
    {
        $estId = $this->est($request);
        abort_unless($account->establishment_id === $estId, 404);
        $data = $this->validateAccount($request, $estId, $account);
        if ($account->system_key || $account->financial_account_id) {
            // حسابات النظام: الاسم والوصف فقط (الرمز والمكان ثابتين عشان الترحيل)
            $data = array_intersect_key($data, array_flip(['name', 'name_en', 'description']));
        } else {
            $parent = LedgerAccount::where('establishment_id', $estId)->where('is_group', true)->findOrFail($data['parent_id']);
            abort_if($parent->id === $account->id || str_starts_with($parent->code, $account->code.''), 422, __('لا يمكن نقل الحساب تحت نفسه.'));
            $data['type'] = $parent->type;
            $data['is_active'] = $request->boolean('is_active', true);
        }
        $account->update($data);

        return back()->with('status', __('تم حفظ الحساب :code.', ['code' => $account->code]));
    }

    public function journal(Request $request): View
    {
        $estId = $this->est($request);
        $range = DateRange::fromRequest($request, 'month');
        $branchId = $this->branch($request);
        $query = JournalEntry::with(['lines.account', 'lines.party', 'user'])->where('establishment_id', $estId)
            ->whereBetween('entry_date', $range->dates())
            ->when($branchId, fn ($q) => $q->whereHas('lines', fn ($l) => $l->where('branch_id', $branchId)))
            ->when($request->query('kind'), fn ($q, $v) => in_array($v, ['manual', 'opening'], true) ? $q->where('kind', $v) : $q->where('kind', 'auto')->where('source_kind', $v))
            ->when($request->query('account'), fn ($q, $v) => $q->whereHas('lines', fn ($l) => $l->where('ledger_account_id', $v)))
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('description', 'like', "%{$v}%")->orWhere('reference', 'like', "%{$v}%")));

        return view('accounting.journal', [
            'entries' => (clone $query)->latest('entry_date')->latest('id')->paginate(30)->withQueryString(),
            'summary' => ['count' => (clone $query)->count(), 'total' => (float) (clone $query)->sum('total'),
                'manual' => (clone $query)->where('kind', '!=', 'auto')->count()],
            'range' => $range, 'branches' => $this->branches($request), 'form' => $this->formData($estId),
            'locked' => $request->user()->establishment->books_locked_until,
        ]);
    }

    public function storeEntry(Request $request, Journal $journal): RedirectResponse
    {
        $estId = $this->est($request);
        $data = $request->validate([
            'entry_date' => ['required', 'date', 'before_or_equal:'.now(config('app.display_timezone'))->addYear()->toDateString()],
            'kind' => ['nullable', Rule::in(['manual', 'opening'])],
            'description' => ['required', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('establishment_id', $estId)],
            'lines' => ['required', 'array', 'min:2', 'max:100'],
            'lines.*.ledger_account_id' => ['nullable', 'integer'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.party_id' => ['nullable', 'integer'],
            'lines.*.department_id' => ['nullable', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
        ], ['description.required' => __('اكتب بيان القيد.')]);
        $entry = $journal->create($data, $request->user());

        return redirect()->route('accounting.entries.show', $entry)->with('status', __('تم ترحيل القيد :number بمبلغ :amount.', ['number' => $entry->number, 'amount' => number_format((float) $entry->total, 2)]));
    }

    public function showEntry(Request $request, JournalEntry $entry): View
    {
        abort_unless($entry->establishment_id === $this->est($request), 404);
        $entry->load(['lines.account', 'lines.party', 'lines.branch', 'lines.department', 'user', 'reversalOf']);

        return view('accounting.entry', [
            'entry' => $entry,
            'reversedBy' => JournalEntry::where('reversal_of_id', $entry->id)->first(),
        ]);
    }

    public function printEntry(Request $request, JournalEntry $entry): View
    {
        abort_unless($entry->establishment_id === $this->est($request), 404);
        $entry->load(['lines.account', 'lines.party', 'lines.branch', 'user']);

        return view('accounting.entry-print', ['entry' => $entry, 'est' => $request->user()->establishment]);
    }

    public function reverseEntry(Request $request, JournalEntry $entry, Journal $journal): RedirectResponse
    {
        abort_unless($entry->establishment_id === $this->est($request), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:400'], 'entry_date' => ['nullable', 'date']], ['reason.required' => __('اكتب سبب العكس.')]);
        $rev = $journal->reverse($entry, $request->user(), $data['reason'], $data['entry_date'] ?? null);

        return redirect()->route('accounting.entries.show', $rev)->with('status', __('تم عكس القيد :number بالقيد :reversal.', ['number' => $entry->number, 'reversal' => $rev->number]));
    }

    public function trialBalance(Request $request): View|Response
    {
        $range = DateRange::fromRequest($request, 'year');
        $tb = (new Statements($this->est($request), $this->branch($request)))->trialBalance(...[...$range->dates(), $request->boolean('closing')]);
        $level = (int) $request->query('level', 9);
        $rows = $tb['rows']->filter(fn ($r) => $r['depth'] < $level && ($request->boolean('zero') || $r['active']));
        if ($format = Spreadsheet::format($request->query('export'))) {
            return $this->csv($format, 'trial-balance', [__('الرمز'), __('الحساب'), __('افتتاحي مدين'), __('افتتاحي دائن'), __('حركة مدين'), __('حركة دائن'), __('ختامي مدين'), __('ختامي دائن')],
                $rows->map(fn ($r) => [$r['account']->code, $r['account']->name, max(0, $r['opening']), max(0, -$r['opening']), $r['debit'], $r['credit'], max(0, $r['closing']), max(0, -$r['closing'])]));
        }

        return view('accounting.trial-balance', ['rows' => $rows, 'totals' => $tb['totals'], 'range' => $range, 'branches' => $this->branches($request), 'level' => $level]);
    }

    public function incomeStatement(Request $request): View
    {
        $range = DateRange::fromRequest($request, 'month');
        [$from, $to] = $range->dates();
        $st = new Statements($this->est($request), $this->branch($request));
        // نفس طول الفترة قبلها للمقارنة
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
        $prevTo = Carbon::parse($from)->subDay();
        $prevFrom = $prevTo->copy()->subDays((int) round($days) - 1);

        return view('accounting.income', [
            'is' => $st->incomeStatement($from, $to), 'prev' => $st->incomeStatement($prevFrom->toDateString(), $prevTo->toDateString()),
            'prevLabel' => $prevFrom->toDateString().' → '.$prevTo->toDateString(), 'range' => $range, 'branches' => $this->branches($request),
        ]);
    }

    public function balanceSheet(Request $request): View
    {
        $tz = config('app.display_timezone');
        $asOf = rescue(fn () => $request->filled('date') ? Carbon::createFromFormat('Y-m-d', $request->query('date'), $tz) : null, null, false) ?? now($tz);

        return view('accounting.balance-sheet', [
            'bs' => (new Statements($this->est($request), $this->branch($request)))->balanceSheet($asOf->toDateString()),
            'asOf' => $asOf, 'branches' => $this->branches($request),
        ]);
    }

    public function statement(Request $request): View|Response
    {
        $estId = $this->est($request);
        $range = DateRange::fromRequest($request, 'month');
        $accounts = LedgerAccount::where('establishment_id', $estId)->orderBy('code')->get();
        $account = $accounts->firstWhere('id', (int) $request->query('account')) ?? $accounts->firstWhere('system_key', 'receivable');
        $partyId = (int) $request->query('party') ?: null;
        $data = (new Statements($estId, $this->branch($request)))->ledger($account, ...[...$range->dates(), $partyId]);
        if ($format = Spreadsheet::format($request->query('export'))) {
            return $this->csv($format, 'statement-'.$account->code, [__('التاريخ'), __('القيد'), __('البيان'), __('الطرف'), __('مدين'), __('دائن'), __('الرصيد')],
                collect([[$range->from->toDateString(), '', __('رصيد أول المدة'), '', '', '', $data['opening']]])->concat($data['rows']->map(fn ($r) => [
                    $r['line']->entry->entry_date->toDateString(), $r['line']->entry->number, $r['line']->description ?: $r['line']->entry->description,
                    $r['line']->party?->name, (float) $r['line']->debit, (float) $r['line']->credit, $r['balance'],
                ])));
        }

        return view('accounting.statement', $data + [
            'account' => $account, 'accounts' => $accounts, 'range' => $range, 'branches' => $this->branches($request),
            'parties' => Party::where('establishment_id', $estId)->orderBy('name')->get(['id', 'public_id', 'name']), 'partyId' => $partyId,
        ]);
    }

    public function rebuild(Request $request, Ledger $ledger): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $r = $ledger->rebuild($this->est($request));

        return back()->with('status', __('تمت إعادة الترحيل: :documents مستند، :entries قيد.', ['documents' => $r['documents'], 'entries' => $r['entries']]));
    }

    public function lock(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(['books_locked_until' => ['nullable', 'date', 'before_or_equal:today']]);
        $request->user()->establishment->update(['books_locked_until' => $data['books_locked_until'] ?? null]);

        return back()->with('status', ($data['books_locked_until'] ?? null) ? __('أُقفلت الدفاتر حتى :date.', ['date' => $data['books_locked_until']]) : __('أُلغي إقفال الدفاتر.'));
    }

    // ───────────────────────── مراكز التكلفة ─────────────────────────

    /** ربحية مراكز التكلفة: الأقسام (أو الفروع) أعمدة، وقائمة الدخل سطور */
    public function costCenters(Request $request): View|Response
    {
        $estId = $this->est($request);
        $branchId = $this->branch($request);
        $by = $request->query('by') === 'branch' ? 'branch' : 'department';
        $range = DateRange::fromRequest($request, 'month');
        [$from, $to] = $range->dates();
        $names = $by === 'branch'
            ? $this->branches($request)->when($branchId, fn ($c) => $c->where('id', $branchId))->mapWithKeys(fn ($b) => [$b->id => $b->name])->all()
            : $this->departments($estId)->when($branchId, fn ($c) => $c->where('branch_id', $branchId))->mapWithKeys(fn ($d) => [$d->id => $d->label])->all();
        $report = (new Statements($estId, $branchId))->profitBy($by.'_id', $from, $to, $names);

        if ($format = Spreadsheet::format($request->query('export'))) {
            return Spreadsheet::download('cost-centers-'.$from.'-'.$to, array_merge([__('البند')], array_column($report['columns'], 'name'), [__('الإجمالي')]),
                collect($report['rows'])->map(fn ($r) => array_merge([$r['label']], array_map(fn ($c) => number_format($r['values'][$c['key']] ?? 0, 2, '.', ''), $report['columns']), [number_format($r['total'], 2, '.', '')])),
                $format, __('مراكز التكلفة'));
        }

        return view('accounting.cost-centers', ['report' => $report, 'by' => $by, 'range' => $range, 'branches' => $this->branches($request)]);
    }

    // ───────────────────────── إقرارات الضريبة ─────────────────────────

    public function vat(Request $request, VatFiling $vat): View
    {
        $estId = $this->est($request);
        $frequency = $request->query('frequency') === 'monthly' ? 'monthly' : (VatReturn::where('establishment_id', $estId)->latest('period_end')->value('frequency') ?? 'quarterly');
        $filed = VatReturn::with(['entry', 'payments', 'user'])->where('establishment_id', $estId)->get()->keyBy(fn ($r) => $r->period_start->toDateString());
        $periods = collect($vat->periods($estId, $frequency))->map(function ($p) use ($filed, $vat, $request) {
            $p['return'] = $filed[$p['start']] ?? null;
            $p['summary'] = $vat->summary($request->user(), $p['start'], $p['end']);

            return $p;
        });

        return view('accounting.vat', [
            'periods' => $periods, 'frequency' => $frequency,
            'unsettled' => ['output' => $vat->books($estId, 'vat_output', null, now(config('app.display_timezone'))->toDateString()), 'input' => $vat->books($estId, 'vat_input', null, now(config('app.display_timezone'))->toDateString()), 'payable' => $vat->books($estId, 'vat_payable', null, now(config('app.display_timezone'))->toDateString())],
            'accounts' => FinancialAccount::where('establishment_id', $estId)->selectable()->where('is_active', true)->orderBy('type')->orderBy('name')->get(),
            'lastFiled' => $filed->sortByDesc(fn ($r) => $r->period_end)->first(),
        ]);
    }

    public function fileVat(Request $request, VatFiling $vat): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate([
            'frequency' => ['required', Rule::in(['quarterly', 'monthly'])], 'period_start' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:60'], 'filed_on' => ['required', 'date', 'before_or_equal:'.now(config('app.display_timezone'))->toDateString()],
            'notes' => ['nullable', 'string', 'max:500'], 'lock' => ['nullable', 'boolean'],
        ]);
        $r = $vat->file($request->user(), $data['frequency'], $data['period_start'], $data);

        return redirect()->route('accounting.vat', ['frequency' => $r->frequency])->with('status', __($r->booksNet() >= 0 ? 'سُجّل إقرار :period — مستحق للهيئة :amount.' : 'سُجّل إقرار :period — مسترد من الهيئة :amount.', ['period' => $r->label(), 'amount' => number_format(abs($r->booksNet()), 2)]));
    }

    public function payVat(Request $request, VatReturn $vatReturn, VatFiling $vat): RedirectResponse
    {
        abort_unless($request->user()->isOwner() && $vatReturn->establishment_id === $this->est($request), 403);
        $data = $request->validate([
            'financial_account_id' => ['required', 'integer'], 'amount' => ['required', 'numeric', 'min:0.01'],
            'paid_on' => ['required', 'date', 'before_or_equal:'.now(config('app.display_timezone'))->toDateString()], 'reference' => ['nullable', 'string', 'max:60'],
        ]);
        $m = $vat->pay($vatReturn, (int) $data['financial_account_id'], (float) $data['amount'], $data['paid_on'], $request->user(), $data['reference'] ?? null);

        return back()->with('status', __($m->direction === 'out' ? 'سُجّل سداد :amount — :period.' : 'سُجّل استلام مسترد :amount — :period.', ['amount' => number_format((float) $m->amount, 2), 'period' => $vatReturn->label()]));
    }

    public function undoVat(Request $request, VatReturn $vatReturn, VatFiling $vat): RedirectResponse
    {
        abort_unless($request->user()->isOwner() && $vatReturn->establishment_id === $this->est($request), 403);
        $vat->undo($vatReturn);

        return back()->with('status', __('أُلغي تسجيل إقرار :period.', ['period' => $vatReturn->label()]));
    }

    // ───────────────────────── الأصول الثابتة ─────────────────────────

    public function assets(Request $request): View
    {
        $estId = $this->est($request);
        $branchId = $this->branch($request);
        $all = FixedAsset::with('depreciations')->where('establishment_id', $estId)->when($branchId, fn ($q) => $q->where('branch_id', $branchId))->get();
        $active = $all->where('status', 'active');
        $status = $request->query('status', 'active');
        $list = $all->when($status !== 'all', fn ($c) => $c->where('status', $status === 'disposed' ? 'disposed' : 'active'))
            ->when($request->query('category'), fn ($c, $v) => $c->where('category', $v))
            ->sortBy('code')->values();
        $month = now(config('app.display_timezone'))->format('Y-m');
        $runs = DepreciationRun::with('entry')->where('establishment_id', $estId)->orderByDesc('month')->limit(12)->get();
        $lastRun = $runs->first()?->month;

        return view('accounting.assets', [
            'assets' => $list->load('branch', 'department'), 'status' => $status, 'runs' => $runs, 'month' => $month, 'lastRun' => $lastRun,
            'stats' => [
                'cost' => round($active->sum(fn ($a) => (float) $a->cost), 2),
                'accumulated' => round($active->sum(fn ($a) => $a->accumulated()), 2),
                'book' => round($active->sum(fn ($a) => $a->bookValue()), 2),
                'monthly' => round($active->reject(fn ($a) => $a->fullyDepreciated())->sum(fn ($a) => min($a->monthly(), $a->depreciable() - $a->accumulated())), 2),
                'count' => $active->count(),
                'pending' => $lastRun ? max(0, Carbon::createFromFormat('Y-m-d', $lastRun.'-01')->diffInMonths(Carbon::createFromFormat('Y-m-d', $month.'-01'))) : ($all->isNotEmpty() ? null : 0),
            ],
            'branches' => $this->branches($request),
        ] + $this->assetForm($estId));
    }

    private function assetForm(int $estId): array
    {
        return [
            'accounts' => FinancialAccount::where('establishment_id', $estId)->selectable()->where('is_active', true)->orderBy('type')->orderBy('name')->get(),
            'departments' => $this->departments($estId),
            'allBranches' => Branch::where('establishment_id', $estId)->orderBy('id')->get(['id', 'public_id', 'name']),
        ];
    }

    private function assetRules(int $estId, bool $create): array
    {
        return array_merge([
            'name' => ['required', 'string', 'max:150'],
            'serial' => ['nullable', 'string', 'max:100'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('establishment_id', $estId)],
            'department_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], $create ? [
            'category' => ['required', Rule::in(array_keys(FixedAsset::CATEGORIES))],
            'acquired_on' => ['required', 'date', 'before_or_equal:'.now(config('app.display_timezone'))->toDateString()],
            'cost' => ['required', 'numeric', 'min:1', 'max:999999999'],
            'vat' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'salvage_value' => ['nullable', 'numeric', 'min:0'],
            'useful_life_months' => ['required', 'integer', 'min:1', 'max:600'],
            'depreciation_start' => ['nullable', 'date_format:Y-m'],
            'funding' => ['required', Rule::in(array_keys(FixedAsset::FUNDING))],
            'financial_account_id' => ['nullable', 'integer'],
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'supplier_invoice' => ['nullable', 'string', 'max:60'],
            'opening_accumulated' => ['nullable', 'numeric', 'min:0'],
        ] : []);
    }

    private function checkDepartment(array &$data, int $estId): void
    {
        if (! empty($data['department_id'])) {
            $branch = $this->departments($estId)->firstWhere('id', (int) $data['department_id'])?->branch_id;
            abort_unless($branch, 422, __('قسم غير معروف.'));
            $data['branch_id'] = $branch; // القسم يحدد الفرع
        }
    }

    public function storeAsset(Request $request, FixedAssetService $svc): RedirectResponse
    {
        $estId = $this->est($request);
        $data = $request->validate($this->assetRules($estId, true), [], ['cost' => __('التكلفة'), 'useful_life_months' => __('العمر الإنتاجي'), 'acquired_on' => __('تاريخ الشراء')]);
        $this->checkDepartment($data, $estId);
        $asset = $svc->create($data, $request->user());

        return redirect()->route('accounting.assets.show', $asset)->with('status', __('أُضيف الأصل :code — إهلاك شهري :amount.', ['code' => $asset->code, 'amount' => number_format($asset->monthly(), 2)]));
    }

    public function showAsset(Request $request, FixedAsset $asset): View
    {
        abort_unless($asset->establishment_id === $this->est($request), 404);
        $asset->load(['branch', 'department', 'account', 'disposalAccount', 'depreciations.run']);
        // الجدول: المرحّل فعلًا + المتوقع للأشهر الباقية
        $posted = $asset->depreciations->sortBy(fn ($d) => $d->run->month)->values();
        $rows = [];
        $acc = (float) $asset->opening_accumulated;
        foreach ($posted as $d) {
            $acc = round($acc + (float) $d->amount, 2);
            $rows[] = ['month' => $d->run->month, 'amount' => (float) $d->amount, 'accumulated' => $acc, 'book' => round((float) $asset->cost - $acc, 2), 'posted' => true];
        }
        if ($asset->status === 'active') {
            $m = Carbon::createFromFormat('Y-m-d', max($asset->depreciation_start, $posted->last() ? Carbon::createFromFormat('Y-m-d', $posted->last()->run->month.'-01')->addMonth()->format('Y-m') : $asset->depreciation_start).'-01');
            for ($i = 0; $i < 600 && $acc < $asset->depreciable() - 0.004; $i++, $m->addMonth()) {
                $amount = round(min($asset->monthly(), $asset->depreciable() - $acc), 2);
                $acc = round($acc + $amount, 2);
                $rows[] = ['month' => $m->format('Y-m'), 'amount' => $amount, 'accumulated' => $acc, 'book' => round((float) $asset->cost - $acc, 2), 'posted' => false];
            }
        }

        return view('accounting.asset', [
            'asset' => $asset, 'rows' => $rows,
            'entries' => JournalEntry::where(['source_type' => 'fixed_asset', 'source_id' => $asset->id])->orderBy('entry_date')->get(),
            'branches' => $this->branches($request),
        ] + $this->assetForm($asset->establishment_id));
    }

    public function updateAsset(Request $request, FixedAsset $asset): RedirectResponse
    {
        $estId = $this->est($request);
        abort_unless($asset->establishment_id === $estId, 404);
        $data = $request->validate($this->assetRules($estId, false));
        $this->checkDepartment($data, $estId);
        $asset->update($data);

        return back()->with('status', __('تم تحديث بيانات الأصل.'));
    }

    public function disposeAsset(Request $request, FixedAsset $asset, FixedAssetService $svc): RedirectResponse
    {
        abort_unless($asset->establishment_id === $this->est($request), 404);
        $data = $request->validate([
            'disposed_on' => ['required', 'date', 'before_or_equal:'.now(config('app.display_timezone'))->toDateString()],
            'disposal_type' => ['required', Rule::in(array_keys(FixedAsset::DISPOSALS))],
            'disposal_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'disposal_account_id' => ['nullable', 'integer'],
            'disposal_note' => ['nullable', 'string', 'max:255'],
        ]);
        $svc->dispose($asset, $data, $request->user());
        $asset->refresh();
        $result = round((float) $asset->disposal_amount - $asset->bookValue(), 2);

        return back()->with('status', __($result >= 0 ? 'استُبعد الأصل :code — ربح :amount.' : 'استُبعد الأصل :code — خسارة :amount.', ['code' => $asset->code, 'amount' => number_format(abs($result), 2)]));
    }

    public function depreciate(Request $request, FixedAssetService $svc): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $runs = $svc->depreciate($this->est($request), $data['month'], $request->user());

        return back()->with('status', $runs ? __('رُحّل إهلاك :count شهر بإجمالي :amount.', ['count' => count($runs), 'amount' => number_format(collect($runs)->sum(fn ($r) => (float) $r->total), 2)]) : __('لا يوجد إهلاك جديد حتى :month.', ['month' => $data['month']]));
    }

    public function deleteRun(Request $request, DepreciationRun $run, FixedAssetService $svc): RedirectResponse
    {
        abort_unless($run->establishment_id === $this->est($request), 404);
        $svc->deleteRun($run);

        return back()->with('status', __('حُذف ترحيل إهلاك :month.', ['month' => $run->monthLabel()]));
    }

    // ───────────────────────── السنوات المالية ─────────────────────────

    public function years(Request $request, YearEnd $yearEnd): View
    {
        $estId = $this->est($request);
        $suggest = $yearEnd->suggest($estId);
        $today = now(config('app.display_timezone'))->startOfDay();
        $end = $request->filled('end') ? Carbon::parse($request->query('end'))->startOfDay() : ($suggest['end']->gt($today) ? $today : $suggest['end']);

        return view('accounting.years', [
            'years' => FiscalYear::with(['entry', 'closer'])->where('establishment_id', $estId)->orderByDesc('end_date')->get(),
            'suggest' => $suggest, 'end' => $end, 'today' => $today,
            'preview' => $yearEnd->preview($estId, $end->toDateString()),
            'yearOver' => $suggest['end']->lte($today),
        ]);
    }

    public function closeYear(Request $request, YearEnd $yearEnd): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate([
            'end_date' => ['required', 'date'], 'name' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:500'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => __('أكّد أنك راجعت الأرقام قبل الإقفال.')]);
        $year = $yearEnd->close($this->est($request), $data['end_date'], $request->user(), $data['name'] ?? null, $data['notes'] ?? null);

        return redirect()->route('accounting.years')->with('status', __($year->net_profit >= 0 ? 'أُقفلت السنة المالية :name — صافي الربح :amount رُحّل للأرباح المحتجزة، والدفاتر مقفلة حتى :date.' : 'أُقفلت السنة المالية :name — صافي الخسارة :amount رُحّل للأرباح المحتجزة، والدفاتر مقفلة حتى :date.', ['name' => $year->name, 'amount' => number_format(abs((float) $year->net_profit), 2), 'date' => $year->end_date->toDateString()]));
    }

    public function reopenYear(Request $request, FiscalYear $year, YearEnd $yearEnd): RedirectResponse
    {
        abort_unless($request->user()->isOwner() && $year->establishment_id === $this->est($request), 403);
        $yearEnd->reopen($year);

        return redirect()->route('accounting.years')->with('status', __('فُتحت السنة المالية :name وحُذف قيد إقفالها.', ['name' => $year->name]));
    }

    // ───────────────────────── مساعدات ─────────────────────────

    private function est(Request $request): int
    {
        return (int) $request->user()->establishment_id;
    }

    private function branch(Request $request): ?int
    {
        $id = (int) $request->query('branch');

        return $id && Branch::where('establishment_id', $this->est($request))->whereKey($id)->exists() ? $id : null;
    }

    private function departments(int $estId)
    {
        return Department::query()->join('branches', 'branches.id', '=', 'departments.branch_id')
            ->where('branches.establishment_id', $estId)->orderBy('departments.branch_id')->orderBy('departments.id')
            ->get(['departments.id', 'departments.name', 'departments.branch_id', 'branches.name as branch_name'])
            ->each(fn ($d) => $d->label = $d->name.' — '.$d->branch_name);
    }

    private function branches(Request $request)
    {
        return Branch::where('establishment_id', $this->est($request))->orderBy('id')->get(['id', 'public_id', 'name', 'code']);
    }

    private function formData(int $estId): array
    {
        return [
            'accounts' => LedgerAccount::where('establishment_id', $estId)->where('is_group', false)->where('is_active', true)->orderBy('code')->get(['id', 'public_id', 'code', 'name', 'system_key']),
            'parties' => Party::where('establishment_id', $estId)->orderBy('name')->get(['id', 'public_id', 'name']),
            'departments' => $this->departments($estId),
        ];
    }

    private function validateAccount(Request $request, int $estId, ?LedgerAccount $account = null): array
    {
        return $request->validate([
            'parent_id' => [$account?->system_key || $account?->financial_account_id ? 'nullable' : 'required', Rule::exists('ledger_accounts', 'id')->where('establishment_id', $estId)->where('is_group', true)],
            'code' => [$account?->system_key || $account?->financial_account_id ? 'nullable' : 'required', 'string', 'max:20', 'regex:/^[0-9]+$/',
                Rule::unique('ledger_accounts', 'code')->where('establishment_id', $estId)->ignore($account?->id)],
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
        ], ['code.regex' => __('رمز الحساب أرقام فقط.'), 'code.unique' => __('الرمز مستخدم لحساب آخر.')]);
    }

    private function csv(string $format, string $name, array $head, $rows)
    {
        return Spreadsheet::download($name.'-'.now()->format('Ymd'), $head, $rows, $format);
    }
}
