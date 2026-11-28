<?php

namespace App\Accounting;

use App\Models\Establishment;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * إقفال السنة المالية: قيد يصفّر أرصدة الإيرادات والمصروفات (لكل فرع وقسم) ويرحّل الصافي للأرباح المحتجزة،
 * ويقفل الدفاتر حتى نهاية السنة. القيد يتحدّث لو تغيّر مستند تلقائي بتاريخ داخل السنة.
 */
class YearEnd
{
    public function lastClosed(int $establishmentId): ?FiscalYear
    {
        return FiscalYear::where('establishment_id', $establishmentId)->orderByDesc('end_date')->first();
    }

    /** بداية ونهاية واسم السنة اللي عليها الدور */
    public function suggest(int $establishmentId): array
    {
        $last = $this->lastClosed($establishmentId);
        $first = JournalEntry::where('establishment_id', $establishmentId)->min('entry_date');
        $start = $last ? $last->end_date->copy()->addDay() : Carbon::parse($first ?? now(config('app.display_timezone')))->startOfDay();
        $end = $start->copy()->endOfYear()->startOfDay();

        return ['start' => $start, 'end' => $end, 'name' => $start->year === $end->year ? (string) $end->year : $start->year.'/'.$end->year];
    }

    /** أرصدة الإيرادات والمصروفات حتى تاريخ (كل ما قبلها، عدا قيد إقفال السنة نفسها) لكل حساب/فرع/قسم */
    public function balances(int $establishmentId, string $end, ?int $exceptYearId = null): Collection
    {
        return JournalLine::query()
            ->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')
            ->join('ledger_accounts as a', 'a.id', '=', 'journal_lines.ledger_account_id')
            ->where('e.establishment_id', $establishmentId)->where('e.entry_date', '<=', $end)
            ->whereIn('a.type', ['revenue', 'expense'])
            ->when($exceptYearId, fn ($q) => $q->where(fn ($w) => $w->where('e.source_type', '!=', 'fiscal_year')->orWhereNull('e.source_type')->orWhere('e.source_id', '!=', $exceptYearId)))
            ->groupBy('journal_lines.ledger_account_id', 'journal_lines.branch_id', 'journal_lines.department_id', 'a.type', 'a.code', 'a.name')
            ->selectRaw('journal_lines.ledger_account_id AS account_id, journal_lines.branch_id, journal_lines.department_id, a.type, a.code, a.name, ROUND(SUM(journal_lines.debit) - SUM(journal_lines.credit), 2) AS net')
            ->get()->filter(fn ($r) => abs((float) $r->net) >= 0.005)->values();
    }

    /** ملخص قبل الإقفال: سطور كل حساب (بطبيعته) والإجماليات */
    public function preview(int $establishmentId, string $end, ?int $exceptYearId = null): array
    {
        $rows = $this->balances($establishmentId, $end, $exceptYearId);
        $accounts = $rows->groupBy('account_id')->map(fn ($g) => [
            'code' => $g->first()->code, 'name' => $g->first()->name, 'type' => $g->first()->type,
            // الإيراد بطبيعته دائن، والمصروف مدين
            'amount' => round($g->first()->type === 'revenue' ? -$g->sum('net') : $g->sum('net'), 2),
        ])->sortBy('code')->values();
        $revenue = round($accounts->where('type', 'revenue')->sum('amount'), 2);
        $expenses = round($accounts->where('type', 'expense')->sum('amount'), 2);

        return ['rows' => $rows, 'accounts' => $accounts, 'revenue' => $revenue, 'expenses' => $expenses, 'net' => round($revenue - $expenses, 2)];
    }

    public function close(int $establishmentId, string $end, User $user, ?string $name = null, ?string $notes = null): FiscalYear
    {
        $end = Carbon::parse($end)->toDateString();
        $today = now(config('app.display_timezone'))->toDateString();
        $last = $this->lastClosed($establishmentId);
        if ($end > $today) {
            throw ValidationException::withMessages(['end_date' => __('لا يمكن إقفال سنة قبل انتهائها: يجب أن يكون تاريخ النهاية اليوم أو قبله.')]);
        }
        if ($last && $end <= $last->end_date->toDateString()) {
            throw ValidationException::withMessages(['end_date' => __('السنة المالية :name مقفلة حتى :date؛ اختر نهاية بعدها.', ['name' => $last->name, 'date' => $last->end_date->toDateString()])]);
        }
        $suggest = $this->suggest($establishmentId);
        $start = $last ? $suggest['start']->toDateString() : min($suggest['start']->toDateString(), $end);
        $name = trim((string) $name) ?: (substr($start, 0, 4) === substr($end, 0, 4) ? substr($end, 0, 4) : substr($start, 0, 4).'/'.substr($end, 0, 4));
        if (FiscalYear::where('establishment_id', $establishmentId)->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => __('يوجد سنة مالية بنفس الاسم.')]);
        }

        return DB::transaction(function () use ($establishmentId, $start, $end, $user, $name, $notes) {
            $est = Establishment::whereKey($establishmentId)->lockForUpdate()->firstOrFail();
            $lock = $est->books_locked_until ? Carbon::parse($est->books_locked_until)->toDateString() : null;
            $year = FiscalYear::create([
                'establishment_id' => $establishmentId, 'name' => $name, 'start_date' => $start, 'end_date' => $end,
                'previous_lock' => $lock, 'notes' => $notes ? mb_substr($notes, 0, 500) : null,
                'closed_by' => $user->id, 'closed_at' => now(),
            ]);
            $this->refresh($year);
            if (! $lock || $lock < $end) {
                $est->update(['books_locked_until' => $end]);
            }

            return $year->fresh();
        });
    }

    /** يعيد حساب قيد الإقفال (بعد تغيّر مستند داخل السنة أو إعادة الترحيل) */
    public function refresh(FiscalYear $year): void
    {
        $p = $this->preview($year->establishment_id, $year->end_date->toDateString(), $year->id);
        $lines = [];
        foreach ($p['rows'] as $r) {
            $ctx = ['branch_id' => $r->branch_id, 'department_id' => $r->department_id];
            $lines[] = [(int) $r->account_id, -(float) $r->net] + $ctx;
            $lines[] = ['retained_earnings', (float) $r->net] + ['branch_id' => $r->branch_id, 'department_id' => $r->department_id];
        }
        app(Ledger::class)->write($year, 'closing', $year->establishment_id, null, $year->end_date->toDateString(),
            'قيد إقفال السنة المالية '.$year->name.' — ترحيل صافي '.($p['net'] >= 0 ? 'الربح' : 'الخسارة').' للأرباح المحتجزة',
            'FY-'.$year->name, $lines, $year->closed_by, 'closing');
        $year->update(['revenue' => $p['revenue'], 'expenses' => $p['expenses'], 'net_profit' => $p['net']]);
    }

    /** مستند تلقائي اتغيّر بتاريخ داخل سنة مقفلة → حدّث قيد إقفالها */
    public function refreshFor(int $establishmentId, string $date): void
    {
        $year = FiscalYear::where('establishment_id', $establishmentId)->where('end_date', '>=', $date)->orderBy('end_date')->first();
        if ($year) {
            $this->refresh($year);
        }
    }

    public function refreshAll(int $establishmentId): void
    {
        FiscalYear::where('establishment_id', $establishmentId)->orderBy('end_date')->get()->each(fn ($y) => $this->refresh($y));
    }

    /** فتح آخر سنة مقفلة: يحذف قيد إقفالها ويرجّع تاريخ إقفال الدفاتر لما كان قبلها */
    public function reopen(FiscalYear $year): void
    {
        $last = $this->lastClosed($year->establishment_id);
        if (! $last || $last->id !== $year->id) {
            throw ValidationException::withMessages(['year' => __('يمكن فتح آخر سنة مقفلة فقط (:name).', ['name' => $last?->name])]);
        }
        DB::transaction(function () use ($year) {
            $est = Establishment::whereKey($year->establishment_id)->lockForUpdate()->firstOrFail();
            JournalEntry::where(['source_type' => 'fiscal_year', 'source_id' => $year->id])->delete();
            $lock = $est->books_locked_until ? Carbon::parse($est->books_locked_until)->toDateString() : null;
            if ($lock && $lock <= $year->end_date->toDateString()) {
                $prev = $year->previous_lock?->toDateString();
                $est->update(['books_locked_until' => $prev && $prev < $year->start_date->toDateString() ? $prev : ($prev ? $year->start_date->copy()->subDay()->toDateString() : null)]);
            }
            $year->delete();
        });
    }
}
