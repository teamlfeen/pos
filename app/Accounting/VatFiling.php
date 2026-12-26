<?php

namespace App\Accounting;

use App\Models\CashMovement;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Models\VatReturn;
use App\Reports\Tax\VatReturn as VatReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * فترات إقرار ضريبة القيمة المضافة: مطابقة أرقام الإقرار (من المستندات) مع أرصدة 2102/1130 في الدفاتر،
 * والتقديم (قيد تسوية إلى 2106 وإقفال الدفاتر)، والسداد للهيئة أو استلام المسترد.
 */
class VatFiling
{
    private function tz(): string
    {
        return config('app.display_timezone');
    }

    /** الفترات من أول مستند حتى الفترة الحالية (الأحدث أولًا) */
    public function periods(int $establishmentId, string $frequency): array
    {
        $first = collect([
            DB::table('invoices')->where('establishment_id', $establishmentId)->where('status', 'issued')->min('issued_at'),
            DB::table('purchases')->where('establishment_id', $establishmentId)->min('purchase_date'),
            DB::table('fixed_assets')->where('establishment_id', $establishmentId)->where('vat', '>', 0)->min('acquired_on'),
        ])->filter()->min();
        $now = now($this->tz());
        $start = $first ? Carbon::parse($first)->timezone($this->tz()) : $now->copy();
        $start = $frequency === 'monthly' ? $start->startOfMonth() : $start->firstOfQuarter();
        $out = [];
        for ($p = $start->copy(); $p->lte($now) && count($out) < 120; $frequency === 'monthly' ? $p->addMonthNoOverflow() : $p->addMonthsNoOverflow(3)) {
            $end = $frequency === 'monthly' ? $p->copy()->endOfMonth() : $p->copy()->lastOfQuarter();
            $out[] = ['start' => $p->toDateString(), 'end' => $end->toDateString(), 'label' => VatReturn::periodLabel($frequency, $p), 'ended' => $end->lt($now->copy()->startOfDay())];
        }

        return array_reverse($out);
    }

    /** رصيد حساب ضريبة (بطبيعته) من الدفاتر: حتى تاريخ، أو حركة فترة بدون قيود التسوية */
    public function books(int $establishmentId, string $key, ?string $from, string $to): float
    {
        $a = LedgerAccount::where('establishment_id', $establishmentId)->where('system_key', $key)->first();
        if (! $a) {
            return 0.0;
        }
        $q = JournalLine::join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')->where('journal_lines.ledger_account_id', $a->id)
            ->where('e.entry_date', '<=', $to)
            ->when($from, fn ($q) => $q->where('e.entry_date', '>=', $from)->where(fn ($w) => $w->whereNull('e.source_kind')->orWhere('e.source_kind', '!=', 'vat_settlement')))
            ->selectRaw('COALESCE(SUM(journal_lines.debit),0) d, COALESCE(SUM(journal_lines.credit),0) c')->first();

        return round($a->natural((float) $q->d, (float) $q->c), 2);
    }

    /** ملخص فترة: أرقام الإقرار + حركة الدفاتر في الفترة + الفرق */
    public function summary(User $user, string $from, string $to): array
    {
        $f = VatReport::figures($user, $from, $to);
        $est = $user->establishment_id;
        $bo = $this->books($est, 'vat_output', $from, $to);
        $bi = $this->books($est, 'vat_input', $from, $to);

        return $f + ['books_output' => $bo, 'books_input' => $bi, 'diff' => round(($f['output'] - $f['input']) - ($bo - $bi), 2)];
    }

    public function file(User $user, string $frequency, string $start, array $d): VatReturn
    {
        $est = $user->establishment_id;
        $period = collect($this->periods($est, $frequency))->firstWhere('start', Carbon::parse($start)->toDateString());
        if (! $period) {
            throw ValidationException::withMessages(['period' => __('فترة غير معروفة.')]);
        }
        if (! $period['ended']) {
            throw ValidationException::withMessages(['period' => __('الفترة لم تنتهِ بعد (:end).', ['end' => $period['end']])]);
        }
        $last = VatReturn::where('establishment_id', $est)->orderByDesc('period_end')->first();
        if ($last && $period['start'] <= $last->period_end->toDateString()) {
            throw ValidationException::withMessages(['period' => __('يوجد إقرار مقدّم يغطي هذه الفترة أو بعدها (:period).', ['period' => $last->label()])]);
        }
        $f = VatReport::figures($user, $period['start'], $period['end']);

        return DB::transaction(function () use ($user, $est, $frequency, $period, $d, $f) {
            $estModel = Establishment::whereKey($est)->lockForUpdate()->firstOrFail();
            $lock = $estModel->books_locked_until ? Carbon::parse($estModel->books_locked_until)->toDateString() : null;
            $r = VatReturn::create([
                'establishment_id' => $est, 'frequency' => $frequency, 'period_start' => $period['start'], 'period_end' => $period['end'],
                'output_vat' => $f['output'], 'input_vat' => $f['input'], 'net' => $f['net'],
                // كل الرصيد غير المسوّى حتى نهاية الفترة (يشمل فروقات الفترات السابقة)
                'books_output' => $this->books($est, 'vat_output', null, $period['end']),
                'books_input' => $this->books($est, 'vat_input', null, $period['end']),
                'reference' => $d['reference'] ?? null, 'filed_on' => $d['filed_on'] ?? now($this->tz())->toDateString(),
                'previous_lock' => $lock, 'notes' => $d['notes'] ?? null, 'user_id' => $user->id,
            ]);
            app(Ledger::class)->vatReturn($r);
            if (! empty($d['lock']) && (! $lock || $lock < $period['end'])) {
                $estModel->update(['books_locked_until' => $period['end']]);
            }

            return $r;
        });
    }

    /** سداد الصافي للهيئة (أو استلام المسترد) من/إلى حساب مالي */
    public function pay(VatReturn $r, int $accountId, float $amount, string $date, User $user, ?string $reference = null): CashMovement
    {
        // المتبقي يُحسب على الإقرار المقفول، فلا يسجّل طلبان متزامنان (نقرتان) السداد مرتين (BUG-4278)
        return DB::transaction(fn () => $this->payLocked(VatReturn::whereKey($r->id)->lockForUpdate()->firstOrFail(), $accountId, $amount, $date, $user, $reference));
    }

    private function payLocked(VatReturn $r, int $accountId, float $amount, string $date, User $user, ?string $reference): CashMovement
    {
        $r->load('payments');
        $open = $r->outstanding();
        $amount = round($amount, 2);
        if (abs($open) < 0.005) {
            throw ValidationException::withMessages(['amount' => __('الإقرار مسوّى بالكامل.')]);
        }
        if ($amount <= 0 || $amount - abs($open) > 0.004) {
            throw ValidationException::withMessages(['amount' => __('المبلغ بين 0.01 و:max.', ['max' => number_format(abs($open), 2)])]);
        }
        $account = FinancialAccount::where('establishment_id', $r->establishment_id)->selectable()->where('is_active', true)->lockForUpdate()->find($accountId);
        if (! $account) {
            throw ValidationException::withMessages(['financial_account_id' => __('اختر حسابًا ماليًا فعّالًا.')]);
        }
        $out = $open > 0;
        if ($out && $account->type === 'cash' && $amount - (float) $account->balance > 0.004) {
            throw ValidationException::withMessages(['financial_account_id' => __('رصيد «:account» غير كافٍ.', ['account' => $account->name])]);
        }
        $m = new CashMovement([
            'establishment_id' => $r->establishment_id,
            'branch_id' => $account->branch_id ?? DB::table('branches')->where('establishment_id', $r->establishment_id)->orderBy('id')->value('id'),
            'direction' => $out ? 'out' : 'in', 'method' => $account->type === 'cash' ? 'cash' : 'transfer', 'amount' => $amount,
            'financial_account_id' => $account->id, 'reference' => $reference ?: $r->reference, 'category' => 'vat',
            'source_type' => 'vat_return', 'source_id' => $r->id,
            'description' => ($out ? 'سداد ضريبة القيمة المضافة — ' : 'استرداد ضريبة القيمة المضافة — ').$r->label(), 'user_id' => $user->id,
        ]);
        if ($date !== now($this->tz())->toDateString()) {
            $m->created_at = Carbon::parse($date, $this->tz())->setTimeFrom(now($this->tz()));
        }
        $m->save();

        return $m;
    }

    /** التراجع عن آخر إقرار ما عليه سداد */
    public function undo(VatReturn $r): void
    {
        $last = VatReturn::where('establishment_id', $r->establishment_id)->orderByDesc('period_end')->first();
        if ($last?->id !== $r->id || $r->payments()->exists()) {
            throw ValidationException::withMessages(['return' => __('يتراجع عن آخر إقرار فقط، وبدون سداد مسجّل.')]);
        }
        DB::transaction(function () use ($r) {
            $est = Establishment::whereKey($r->establishment_id)->lockForUpdate()->firstOrFail();
            app(Ledger::class)->remove($r, 'vat_settlement');
            $lock = $est->books_locked_until ? Carbon::parse($est->books_locked_until)->toDateString() : null;
            if ($lock === $r->period_end->toDateString()) {
                $est->update(['books_locked_until' => $r->previous_lock?->toDateString()]);
            }
            $r->delete();
        });
    }
}
