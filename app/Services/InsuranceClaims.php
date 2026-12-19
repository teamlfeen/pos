<?php

namespace App\Services;

use App\Accounting\Ledger;
use App\Models\CashRegister;
use App\Models\InsuranceClaim;
use App\Models\InsuranceClaimLine;
use App\Models\InsuranceCompany;
use App\Models\Party;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * مطالبات التأمين الطبي (TAS-2979): مسودة من حصص الفواتير غير المطالب بها حتى تاريخ، ثم الإرسال،
 * ثم رد الشركة (رفض كلي أو جزئي لكل بند بسبب) فيُسجل المرفوض في الدفاتر، ثم السداد بسند قبض على حساب الشركة.
 */
class InsuranceClaims
{
    public function __construct(private readonly PartyVoucherService $vouchers, private readonly Ledger $ledger) {}

    public function create(InsuranceCompany $company, User $user, ?string $to = null): InsuranceClaim
    {
        return DB::transaction(function () use ($company, $user, $to) {
            // البنود تُقفل، فمطالبتان متزامنتان لا تأخذان البند نفسه
            $lines = InsuranceClaimLine::where('insurance_company_id', $company->id)->whereNull('insurance_claim_id')
                ->when($to, fn ($q) => $q->where('service_date', '<=', $to))->lockForUpdate()->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['company' => __('لا حصص غير مطالب بها لهذه الشركة.')]);
            }
            $claim = InsuranceClaim::create([
                'establishment_id' => $company->establishment_id, 'insurance_company_id' => $company->id,
                'number' => DocumentNumber::next($company->establishment_id, null, 'insurance_claim'), 'user_id' => $user->id,
                'period_from' => $lines->min('service_date'), 'period_to' => $lines->max('service_date'),
            ]);
            InsuranceClaimLine::whereIn('id', $lines->pluck('id'))->update(['insurance_claim_id' => $claim->id]);

            return $this->totals($claim);
        });
    }

    /** إخراج بند من المسودة: يعود إلى غير المطالب بها */
    public function detach(InsuranceClaim $claim, InsuranceClaimLine $line): InsuranceClaim
    {
        return DB::transaction(function () use ($claim, $line) {
            $claim = $this->locked($claim, ['draft']);
            $line->update(['insurance_claim_id' => null]);
            if (! $claim->lines()->exists()) {
                $claim->delete();

                return $claim;
            }

            return $this->totals($claim);
        });
    }

    public function submit(InsuranceClaim $claim): InsuranceClaim
    {
        return DB::transaction(function () use ($claim) {
            $claim = $this->locked($claim, ['draft']);
            $claim->update(['status' => 'submitted', 'submitted_at' => now()]);

            return $claim;
        });
    }

    /**
     * رد الشركة: [line_id => [rejected, reason]]. يُعاد الرد ما لم تُسدد المطالبة كاملة،
     * وفرق المرفوض يُعدّل رصيد حساب الشركة والقيد.
     */
    public function respond(InsuranceClaim $claim, array $rejections): InsuranceClaim
    {
        return DB::transaction(function () use ($claim, $rejections) {
            // المسدد والمرفوض السابق من الصف المقفول، لا من نسخة قُرئت قبل سداد أو رد متزامن
            $claim = $this->locked($claim, ['submitted', 'accepted', 'partial', 'rejected']);
            $before = (float) $claim->rejected;
            foreach ($claim->lines as $line) {
                $r = $rejections[$line->id] ?? [];
                $amount = round(min(max((float) ($r['rejected'] ?? 0), 0), (float) $line->amount), 2);
                if ($amount > 0 && blank($r['reason'] ?? null)) {
                    throw ValidationException::withMessages(['reason' => __('اكتب سبب الرفض لكل بند مرفوض.')]);
                }
                $line->update(['rejected' => $amount, 'reject_reason' => $amount > 0 ? mb_substr((string) $r['reason'], 0, 255) : null]);
            }
            $claim = $this->totals($claim);
            if ((float) $claim->paid - ((float) $claim->claimed - (float) $claim->rejected) > 0.004) {
                throw ValidationException::withMessages(['reason' => __('المرفوض أكبر من الباقي بعد ما سُدد.')]);
            }
            $status = (float) $claim->rejected <= 0.004 ? 'accepted' : ((float) $claim->accepted <= 0.004 ? 'rejected' : 'partial');
            $claim->update(['status' => $claim->due() <= 0.004 && (float) $claim->paid > 0 ? 'paid' : $status, 'responded_at' => now()]);
            // ذمة الشركة تنقص بالمرفوض (يُخفض الإيراد في Ledger::insuranceClaim)
            Party::whereKey($claim->company->party_id)->decrement('balance', round((float) $claim->rejected - $before, 2));
            $this->ledger->enqueue('insurance_claim', $claim->id);

            return $claim;
        });
    }

    /** سداد الشركة (كله أو دفعة منه) بسند قبض على حسابها */
    public function pay(InsuranceClaim $claim, CashRegister $register, array $payment, User $user)
    {
        $amount = round((float) $payment['amount'], 2);

        return DB::transaction(function () use ($claim, $register, $payment, $user, $amount) {
            // الباقي يُحسب بعد القفل: سدادان متزامنان لا يتجاوزان المطالبة ولا يضيع أحدهما من «المسدد»
            $claim = $this->locked($claim, ['accepted', 'partial']);
            if ($amount - $claim->due() > 0.004) {
                throw ValidationException::withMessages(['amount' => __('المبلغ أكبر من الباقي على الشركة (:due).', ['due' => number_format($claim->due(), 2)])]);
            }
            $movement = $this->vouchers->create($claim->company->party, $register, 'in', ['amount' => $amount] + $payment, $user,
                __('سداد مطالبة التأمين :number', ['number' => $claim->number]));
            $claim->paid = round((float) $claim->paid + $amount, 2);
            $claim->forceFill(['cash_movement_id' => $movement->id, 'reference' => $payment['reference'] ?? $claim->reference]);
            if ($claim->due() <= 0.004) {
                $claim->forceFill(['status' => 'paid', 'paid_at' => now()]);
            }
            $claim->save();

            return $movement;
        });
    }

    /** ملف المطالبة (CSV) لرفعه في بوابة الشركة أو إرساله لها */
    public function csv(InsuranceClaim $claim): string
    {
        $rows = [['claim', 'invoice', 'service_date', 'patient', 'national_id', 'member_no', 'approval', 'gross', 'patient_share', 'claimed', 'rejected', 'reason']];
        foreach ($claim->lines()->with('invoice', 'party', 'policy')->orderBy('service_date')->get() as $l) {
            $rows[] = [$claim->number, $l->invoice->number, $l->service_date->toDateString(), $l->party->name, $l->party->national_id, $l->policy?->member_no,
                $l->approval_ref, $l->gross, $l->patient_share, $l->amount, $l->rejected, $l->reject_reason];
        }
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $r) {
            fputcsv($out, $r, ',', '"', '');
        }
        rewind($out);

        return "\u{FEFF}".stream_get_contents($out);
    }

    private function totals(InsuranceClaim $claim): InsuranceClaim
    {
        $claimed = (float) $claim->lines()->sum('amount');
        $rejected = (float) $claim->lines()->sum('rejected');
        $claim->update(['claimed' => round($claimed, 2), 'rejected' => round($rejected, 2), 'accepted' => round($claimed - $rejected, 2)]);

        return $claim->refresh();
    }

    private function locked(InsuranceClaim $claim, array $allowed): InsuranceClaim
    {
        $claim = InsuranceClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();
        $this->assertStatus($claim, $allowed);

        return $claim;
    }

    private function assertStatus(InsuranceClaim $claim, array $allowed): void
    {
        if (! in_array($claim->status, $allowed, true)) {
            throw ValidationException::withMessages(['claim' => __('لا يمكن هذا الإجراء والمطالبة :status.', ['status' => __(InsuranceClaim::STATUSES[$claim->status][0])])]);
        }
    }
}
