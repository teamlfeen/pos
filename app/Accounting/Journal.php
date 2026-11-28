<?php

namespace App\Accounting;

use App\Models\Establishment;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** القيود اليدوية والافتتاحية، وعكسها */
class Journal
{
    /**
     * @param  array  $data  entry_date, kind (manual|opening), description, reference, branch_id?, lines[] {ledger_account_id, debit, credit, party_id?, branch_id?, description?}
     */
    public function create(array $data, User $user): JournalEntry
    {
        $estId = $user->establishment_id;
        $date = Carbon::parse($data['entry_date'])->toDateString();
        $this->assertOpen($estId, $date);

        $lines = collect($data['lines'] ?? [])->map(fn ($l) => [
            'ledger_account_id' => (int) ($l['ledger_account_id'] ?? 0),
            'debit' => round((float) ($l['debit'] ?? 0), 2), 'credit' => round((float) ($l['credit'] ?? 0), 2),
            'party_id' => ($l['party_id'] ?? null) ?: null, 'department_id' => ($l['department_id'] ?? null) ?: null, 'branch_id' => ($l['branch_id'] ?? null) ?: ($data['branch_id'] ?? null) ?: null,
            'description' => isset($l['description']) && $l['description'] !== '' ? mb_substr($l['description'], 0, 255) : null,
        ])->filter(fn ($l) => $l['ledger_account_id'] && ($l['debit'] > 0 || $l['credit'] > 0))->values();

        if ($lines->count() < 2) {
            throw ValidationException::withMessages(['lines' => __('القيد يحتاج سطرين على الأقل (مدين ودائن).')]);
        }
        foreach ($lines as $i => $l) {
            if ($l['debit'] > 0 && $l['credit'] > 0) {
                throw ValidationException::withMessages(['lines' => __('السطر :line: إما مدين أو دائن، وليس الاثنين معًا.', ['line' => $i + 1])]);
            }
        }
        $debit = round($lines->sum('debit'), 2);
        $credit = round($lines->sum('credit'), 2);
        if (abs($debit - $credit) >= 0.005) {
            throw ValidationException::withMessages(['lines' => __('القيد غير متوازن: المدين :debit والدائن :credit (الفرق :diff).', ['debit' => number_format($debit, 2), 'credit' => number_format($credit, 2), 'diff' => number_format(abs($debit - $credit), 2)])]);
        }

        $accounts = LedgerAccount::where('establishment_id', $estId)->whereIn('id', $lines->pluck('ledger_account_id'))->get()->keyBy('id');
        foreach ($lines as $i => $l) {
            $a = $accounts[$l['ledger_account_id']] ?? null;
            if (! $a || $a->is_group || ! $a->is_active) {
                throw ValidationException::withMessages(['lines' => __('السطر :line: اختر حسابًا فرعيًا فعّالًا (المجموعات للعرض فقط).', ['line' => $i + 1])]);
            }
        }
        $parties = $lines->pluck('party_id')->filter()->unique();
        if ($parties->isNotEmpty() && Party::where('establishment_id', $estId)->whereIn('id', $parties)->count() !== $parties->count()) {
            throw ValidationException::withMessages(['lines' => __('عميل/مورد غير معروف.')]);
        }
        // مركز التكلفة (القسم) يحدد فرع السطر
        $depts = $lines->pluck('department_id')->filter()->unique();
        if ($depts->isNotEmpty()) {
            $deptBranch = DB::table('departments')->join('branches', 'branches.id', '=', 'departments.branch_id')
                ->where('branches.establishment_id', $estId)->whereIn('departments.id', $depts)->pluck('departments.branch_id', 'departments.id');
            if ($deptBranch->count() !== $depts->count()) {
                throw ValidationException::withMessages(['lines' => __('مركز تكلفة (قسم) غير معروف.')]);
            }
            $lines = $lines->map(fn ($l) => $l['department_id'] ? array_merge($l, ['branch_id' => $deptBranch[$l['department_id']]]) : $l)->values();
        }
        $branches = $lines->pluck('branch_id')->push($data['branch_id'] ?? null)->filter()->unique();
        if ($branches->isNotEmpty() && DB::table('branches')->where('establishment_id', $estId)->whereIn('id', $branches)->count() !== $branches->count()) {
            throw ValidationException::withMessages(['branch_id' => __('فرع غير معروف.')]);
        }

        return DB::transaction(function () use ($data, $user, $estId, $date, $lines, $debit) {
            $entry = JournalEntry::create([
                'establishment_id' => $estId, 'branch_id' => ($data['branch_id'] ?? null) ?: null,
                'number' => DocumentNumber::next($estId, null, 'journal'),
                'entry_date' => $date, 'kind' => ($data['kind'] ?? 'manual') === 'opening' ? 'opening' : 'manual',
                'description' => mb_substr((string) $data['description'], 0, 500),
                'reference' => isset($data['reference']) ? mb_substr((string) $data['reference'], 0, 100) : null,
                'total' => $debit, 'user_id' => $user->id,
            ]);
            $entry->lines()->createMany($lines->all());

            return $entry;
        });
    }

    /** عكس قيد يدوي بقيد مقابل (القيد الأصلي يبقى للتدقيق) */
    public function reverse(JournalEntry $entry, User $user, string $reason, ?string $date = null): JournalEntry
    {
        if ($entry->kind === 'closing') {
            throw ValidationException::withMessages(['entry' => __('لا يمكن عكس قيد الإقفال: افتح السنة المالية من شاشة السنوات المالية.')]);
        }
        if ($entry->kind === 'auto') {
            throw ValidationException::withMessages(['entry' => __('القيود التلقائية تتبع مستنداتها: ألغِ المستند أو أنشئ له مرتجعًا.')]);
        }
        if ($entry->status !== 'posted' || $entry->reversal_of_id) {
            throw ValidationException::withMessages(['entry' => __('القيد معكوس أو هو نفسه قيد عكس.')]);
        }
        $date = Carbon::parse($date ?? now(config('app.display_timezone')))->toDateString();
        $this->assertOpen($entry->establishment_id, $date);

        return DB::transaction(function () use ($entry, $user, $reason, $date) {
            $rev = JournalEntry::create([
                'establishment_id' => $entry->establishment_id, 'branch_id' => $entry->branch_id,
                'number' => DocumentNumber::next($entry->establishment_id, null, 'journal'),
                'entry_date' => $date, 'kind' => $entry->kind, 'description' => 'عكس القيد '.$entry->number.' — '.mb_substr($reason, 0, 400),
                'reference' => $entry->number, 'total' => $entry->total, 'reversal_of_id' => $entry->id, 'user_id' => $user->id,
            ]);
            $rev->lines()->createMany($entry->lines->map(fn ($l) => [
                'ledger_account_id' => $l->ledger_account_id, 'party_id' => $l->party_id, 'branch_id' => $l->branch_id,
                'department_id' => $l->department_id, 'description' => $l->description, 'debit' => $l->credit, 'credit' => $l->debit,
            ])->all());
            $entry->update(['status' => 'reversed']);

            return $rev;
        });
    }

    public function assertOpen(int $establishmentId, string $date): void
    {
        $locked = Establishment::whereKey($establishmentId)->value('books_locked_until');
        if ($locked && $date <= Carbon::parse($locked)->toDateString()) {
            throw ValidationException::withMessages(['entry_date' => __('الدفاتر مقفلة حتى :date؛ اختر تاريخًا بعده.', ['date' => Carbon::parse($locked)->toDateString()])]);
        }
    }
}
