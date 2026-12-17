<?php

namespace App\Services;

use App\Accounting\Ledger;
use App\Models\CustomerAccount;
use App\Models\CustomerAccountLink;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\LfeenPointTransaction;
use App\Models\LfeenSettlement;
use App\Models\Party;
use App\Models\User;
use App\Platform\LfeenPoints;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * حركات نقاط لفين (TAS-3375): الرصيد على الحساب الموحّد للعميل (customer_accounts.lfeen_points) لا على ملفه في المتجر.
 * الكسب في أي متجر مشارك، والاستبدال في أي متجر مشارك. وفي دفتر المتجر: رسوم المنح مصروف مقابل «حساب نقاط لفين»،
 * والاستبدال يقفل الذمة مقابل الحساب نفسه، والتسوية الشهرية تصفّي صافيه مع لفين.
 */
class LfeenPointsService
{
    /** طرق الدفع التي لا يُكسب عليها (نقاط وكاش باك ونقاط لفين) */
    public const NO_EARN = ['points', 'cashback', 'lfeen_points'];

    /** الحساب الموحّد المرتبط بهذا العميل في متجره، إن كان المتجر مشاركًا */
    public function accountFor(?Party $party): ?CustomerAccount
    {
        if (! $party || ! $party->is_customer || ! LfeenPoints::participates((int) $party->establishment_id)) {
            return null;
        }

        return CustomerAccountLink::where('establishment_id', $party->establishment_id)->where('party_id', $party->id)->first()?->account;
    }

    /** أقصى مبلغ بالريال يُسدد بنقاط لفين في فاتورة بهذا الإجمالي (صفر تحت الحد الأدنى) */
    public function usable(?Party $party, float $total): float
    {
        $account = $this->accountFor($party);
        $s = LfeenPoints::settings();
        if (! $account || $account->lfeen_points < max(1, $s['min_redeem'])) {
            return 0;
        }

        return floor(min(LfeenPoints::value((int) $account->lfeen_points), $total * $s['max_redeem_pct'] / 100) * 100) / 100;
    }

    public function check(?Party $party, float $amount, float $total): void
    {
        if (! $party || ! $this->accountFor($party)) {
            throw ValidationException::withMessages(['payments' => __('نقاط لفين غير متاحة لهذا العميل.')]);
        }
        $max = $this->usable($party, $total);
        if ($amount - $max > 0.004) {
            throw ValidationException::withMessages(['payments' => __('أقصى ما يُسدّد بنقاط لفين في هذه الفاتورة :max.', ['max' => number_format($max, 2)])]);
        }
    }

    /** نقاط مبلغ معيّن بقيمة النقطة الحالية (تقريب للأعلى حتى لا يُسدد أكثر من قيمة النقاط) */
    public static function pointsFor(float $amount, float $unit): int
    {
        return $unit > 0 ? (int) ceil(round($amount / $unit, 4)) : 0;
    }

    public function redeem(Invoice $invoice, Party $party, float $amount, User $user): void
    {
        $this->check($party->fresh(), $amount, abs((float) $invoice->total));
        $unit = (float) LfeenPoints::settings()['point_value'];
        $this->record($this->accountFor($party), $party, 'redeem', -self::pointsFor($amount, $unit), $user, $invoice, value: $amount, unit: $unit);
    }

    public function earn(Invoice $invoice, User $user): int
    {
        $party = $invoice->party_id ? Party::find($invoice->party_id) : null;
        $account = $this->accountFor($party);
        if (! $account) {
            return 0;
        }
        $s = LfeenPoints::settings();
        $excluded = (float) $invoice->payments()->whereIn('method', self::NO_EARN)->sum('amount');
        $points = (int) floor(round(max(0, (float) $invoice->total - $excluded) * $s['earn_rate'], 4));
        if ($points < 1) {
            return 0;
        }
        $this->record($account, $party, 'earn', $points, $user, $invoice, $this->expiry($s), fee: round($points * $s['issue_fee'], 2), unit: (float) $s['point_value']);

        return $points;
    }

    /** حصة المرتجع من نقاط لفين المستعملة في الأصل بالريال، تُرد نقاطًا */
    public function refundShare(Invoice $original, float $returnTotal): float
    {
        $used = (float) $original->payments()->where('method', 'lfeen_points')->sum('amount');
        if ($used < 0.005 || (float) $original->total <= 0) {
            return 0;
        }
        $already = (float) LfeenPointTransaction::where('type', 'refund')
            ->whereIn('invoice_id', Invoice::where('original_invoice_id', $original->id)->select('id'))->sum('value');

        return round(max(0, min($used - $already, $used * $returnTotal / (float) $original->total, $returnTotal)), 2);
    }

    /** يعيد النقاط بقيمة النقطة وقت الاستبدال الأصلي */
    public function refund(Invoice $note, Party $party, float $amount, User $user): void
    {
        $original = $note->original_invoice_id ? LfeenPointTransaction::where('invoice_id', $note->original_invoice_id)->where('type', 'redeem')->first() : null;
        $account = $original?->account ?? CustomerAccountLink::where('party_id', $party->id)->first()?->account;
        if (! $account) {
            throw ValidationException::withMessages(['payments' => __('نقاط لفين غير متاحة لهذا العميل.')]);
        }
        $unit = $original ? (float) $original->unit_value : (float) LfeenPoints::settings()['point_value'];
        $this->record($account, $party, 'refund', self::pointsFor($amount, $unit), $user, $note, $this->expiry(LfeenPoints::settings()), value: -$amount, unit: $unit);
    }

    /** يلغي حصة المرتجع من نقاط الكسب، وتعود رسومها للمتجر */
    public function reverseEarned(Invoice $note, Invoice $original, User $user): int
    {
        $earn = LfeenPointTransaction::where('invoice_id', $original->id)->where('type', 'earn')->first();
        if (! $earn || (float) $original->total <= 0) {
            return 0;
        }
        $notes = Invoice::where('original_invoice_id', $original->id)->select('id');
        $already = -(int) LfeenPointTransaction::where('type', 'reverse')->whereIn('invoice_id', $notes)->sum('points');
        $excluded = fn (Invoice $i) => (float) $i->payments()->whereIn('method', self::NO_EARN)->sum('amount');
        $base = max(0.01, (float) $original->total - $excluded($original));
        $points = (int) min($earn->points - $already, round($earn->points * min(1, ((float) $note->total - $excluded($note)) / $base)));
        if ($points < 1) {
            return 0;
        }
        $fee = round((float) $earn->fee * $points / $earn->points, 2);
        // قد يصير الرصيد سالبًا لو استبدلها العميل قبل المرتجع؛ يُغطى من كسبه القادم
        $this->record($earn->account, Party::find($original->party_id), 'reverse', -$points, $user, $note, fee: -$fee, unit: (float) $earn->unit_value);

        return $points;
    }

    /** ينهي دفعات النقاط التي فات تاريخها (أمر lfeen-points:expire يوميًا). الانتهاء على المنصة، ولا يمس دفاتر المتاجر */
    public function expire(): int
    {
        $today = now(config('app.display_timezone'))->toDateString();
        $total = 0;
        LfeenPointTransaction::where('remaining', '>', 0)->whereNotNull('expires_on')->where('expires_on', '<', $today)
            ->orderBy('id')->get()->groupBy('customer_account_id')
            ->each(function ($lots, $accountId) use (&$total) {
                DB::transaction(function () use ($lots, $accountId, &$total) {
                    $account = CustomerAccount::lockForUpdate()->find($accountId);
                    // الدفعات بعد القفل: استبدال تزامن مع الأمر استهلكها فلا تُخصم مرتين (BUG-4339)
                    $lots = LfeenPointTransaction::whereKey($lots->modelKeys())->where('remaining', '>', 0)->lockForUpdate()->get();
                    if ($lots->isEmpty()) {
                        return;
                    }
                    $points = (int) $lots->sum('remaining');
                    $lots->each(fn ($l) => $l->update(['remaining' => 0]));
                    $account->decrement('lfeen_points', $points);
                    LfeenPointTransaction::create([
                        'customer_account_id' => $account->id, 'type' => 'expire', 'points' => -$points,
                        'balance_after' => $account->fresh()->lfeen_points, 'note' => 'انتهاء '.$lots->count().' دفعة',
                    ]);
                    $total += $points;
                });
            });

        return $total;
    }

    /** الحركات التي تدخل التسوية: رسوم المنح (الكسب وعكسه) وقيمة الاستبدال (الاستبدال ورده) */
    public const SETTLED = ['earn', 'reverse', 'redeem', 'refund'];

    /**
     * يُعدّ تسويات شهر (الافتراضي الشهر الماضي) لكل متجر له حركات غير مسوّاة حتى نهايته (أمر lfeen-points:settle).
     * الحركة المتأخرة عن شهر سابق تدخل أول تسوية مستحقة بعدها. صافي التسوية = قيمة المستبدل − رسوم المنح.
     *
     * @return int عدد التسويات التي أُنشئت أو حُدّثت
     */
    public function settle(?string $month = null): int
    {
        $tz = config('app.display_timezone');
        $start = $month ? Carbon::createFromFormat('Y-m-d', $month.'-01', $tz)->startOfDay() : now($tz)->subMonthNoOverflow()->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $until = $end->copy()->addSecond()->setTimezone(config('app.timezone'));
        $stores = LfeenPointTransaction::whereNull('lfeen_settlement_id')->whereNotNull('establishment_id')->whereIn('type', self::SETTLED)
            ->where('created_at', '<', $until)->distinct()->reorder()->pluck('establishment_id');
        $count = 0;
        foreach ($stores as $storeId) {
            DB::transaction(function () use ($storeId, $start, $end, $until, &$count) {
                $s = LfeenSettlement::lockForUpdate()->firstOrCreate(
                    ['establishment_id' => $storeId, 'period_start' => $start->toDateString()],
                    ['period_end' => $end->toDateString(), 'number' => 'LPS-'.$start->format('Ym').'-'.$storeId, 'status' => 'open'],
                );
                if ($s->status !== 'open') {
                    return; // دُفعت: ما يتأخر عنها يدخل تسوية الشهر التالي
                }
                LfeenPointTransaction::whereNull('lfeen_settlement_id')->where('establishment_id', $storeId)->whereIn('type', self::SETTLED)
                    ->where('created_at', '<', $until)->update(['lfeen_settlement_id' => $s->id]);
                $this->totals($s);
                $count++;
            });
        }

        return $count;
    }

    /** يعيد حساب مجاميع التسوية من حركاتها */
    public function totals(LfeenSettlement $s): LfeenSettlement
    {
        $t = LfeenPointTransaction::where('lfeen_settlement_id', $s->id)->reorder()
            ->selectRaw("SUM(CASE WHEN type IN ('earn', 'reverse') THEN points ELSE 0 END) AS ip, SUM(fee) AS fee,
                SUM(CASE WHEN type IN ('redeem', 'refund') THEN points ELSE 0 END) AS rp, SUM(value) AS val")->first();
        $fee = round((float) $t->fee, 2);
        $value = round((float) $t->val, 2);
        $s->update(['issued_points' => (int) $t->ip, 'issued_fee' => $fee, 'redeemed_points' => -(int) $t->rp, 'redeemed_value' => $value, 'net' => round($value - $fee, 2)]);

        return $s;
    }

    /**
     * تسجيل دفع التسوية من إدارة لفين: الصافي الموجب تحوّله لفين للمتجر، والسالب يدفعه المتجر للفين.
     * في دفتر المتجر يُصفّى «حساب نقاط لفين» مقابل حساب التسوية المعتمد للمتجر (أو أول حساب بنكي فعّال).
     */
    public function markPaid(LfeenSettlement $settlement, string $reference, ?int $adminId = null): LfeenSettlement
    {
        return DB::transaction(function () use ($settlement, $reference, $adminId) {
            $s = LfeenSettlement::whereKey($settlement->id)->lockForUpdate()->first();
            if ($s->status !== 'open') {
                throw ValidationException::withMessages(['settlement' => __('التسوية ليست مستحقة.')]);
            }
            $bank = StorePayments::payoutAccount($s->establishment_id)
                ?? FinancialAccount::where('establishment_id', $s->establishment_id)->where('type', 'bank')->where('is_active', true)->orderBy('id')->first()
                ?? FinancialAccount::where('establishment_id', $s->establishment_id)->where('type', 'cash')->where('is_active', true)->orderBy('id')->first();
            $s->update(['status' => 'paid', 'reference' => $reference, 'paid_at' => now(), 'paid_by_admin_id' => $adminId, 'financial_account_id' => $bank?->id]);
            Ledger::queue($s);

            return $s;
        });
    }

    private function expiry(array $s): ?string
    {
        return $s['expiry_months'] > 0 ? now(config('app.display_timezone'))->addMonths($s['expiry_months'])->toDateString() : null;
    }

    private function record(CustomerAccount $account, ?Party $party, string $type, int $points, ?User $user, ?Invoice $invoice, ?string $expires = null, float $value = 0, float $fee = 0, float $unit = 0): LfeenPointTransaction
    {
        $account = CustomerAccount::lockForUpdate()->find($account->id);
        // نقاط لفين مشتركة بين المتاجر: بيعان متزامنان (ولو في متجرين) لا يصرفان النقاط نفسها مرتين
        if ($type === 'redeem' && $account->lfeen_points < -$points) {
            throw ValidationException::withMessages(['payments' => __('تغيّر رصيد العميل أثناء العملية ولم يعد يكفي (المتاح :balance). أعد المحاولة.', ['balance' => $account->lfeen_points])]);
        }
        if ($points < 0) {
            $this->consume($account, -$points);
        }
        $account->increment('lfeen_points', $points);

        return LfeenPointTransaction::create([
            'customer_account_id' => $account->id, 'establishment_id' => $invoice?->establishment_id ?? $party?->establishment_id,
            'party_id' => $party?->id, 'invoice_id' => $invoice?->id, 'type' => $type, 'points' => $points,
            'unit_value' => $unit, 'value' => round($value, 2), 'fee' => round($fee, 2), 'remaining' => max(0, $points),
            'expires_on' => $points > 0 ? $expires : null, 'balance_after' => $account->fresh()->lfeen_points, 'user_id' => $user?->id,
        ]);
    }

    /** يستهلك الدفعات الأقرب انتهاءً أولًا (التي بلا انتهاء آخرًا) */
    private function consume(CustomerAccount $account, int $points): void
    {
        $lots = LfeenPointTransaction::where('customer_account_id', $account->id)->where('remaining', '>', 0)
            ->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('id')->get();
        foreach ($lots as $lot) {
            if ($points < 1) {
                break;
            }
            $take = min($points, (int) $lot->remaining);
            $lot->update(['remaining' => $lot->remaining - $take]);
            $points -= $take;
        }
    }
}
