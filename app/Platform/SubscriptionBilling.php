<?php

namespace App\Platform;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\SubscriptionPayment;
use Illuminate\Support\Facades\DB;

/** تسجيل دفعة اشتراك (من المشرف أو من الدفع الإلكتروني): تمدد الفترة وتفعّل الاشتراك */
class SubscriptionBilling
{
    /**
     * تمدد الفترة من نهايتها الحالية (أو من اليوم إذا انتهت). أول دفعة فعلية تبدأ ضمان الاسترداد،
     * والاشتراك الملغى يعود بدفعة جديدة (والضمان لا يتكرر بعد استرداد سابق).
     *
     * @param  array{plan_id:int, cycle:string, periods:int, amount:float|string, method:string, reference?:?string, note?:?string, marketer_id?:?int, list_amount?:?float, discount?:float}  $data
     */
    public function record(Subscription $sub, array $data, ?int $recordedBy = null, ?int $onlinePaymentId = null): SubscriptionPayment
    {
        return DB::transaction(function () use ($sub, $data, $recordedBy, $onlinePaymentId) {
            $sub = Subscription::whereKey($sub->id)->lockForUpdate()->first();
            // الدفع أثناء التجربة المجانية لا يُضيّع ما بقي منها: الفترة المدفوعة تبدأ عند نهايتها (TAS-3386)
            $from = match (true) {
                $sub->status === 'active' && $sub->ends_at && $sub->ends_at->isFuture() => $sub->ends_at->copy(),
                $sub->status === 'trial' && $sub->trial_ends_at && $sub->trial_ends_at->isFuture() => $sub->trial_ends_at->copy(),
                default => now(),
            };
            $to = $from->copy()->addMonthsNoOverflow(Plan::CYCLE_MONTHS[$data['cycle']] * (int) $data['periods']);
            // تفصيل السعر (TAS-3164): من الدفعة الإلكترونية، أو يُحسب للدفعة اليدوية بشروط الاشتراك
            $plan = Plan::query()->find($data['plan_id']);
            $q = $data['breakdown'] ?? ($plan ? PlanPricing::forSubscription($sub, $plan, $data['cycle']) : null);
            $payment = SubscriptionPayment::create([
                'establishment_id' => $sub->establishment_id, 'plan_id' => $data['plan_id'], 'cycle' => $data['cycle'], 'periods' => $data['periods'],
                'amount' => $data['amount'], 'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null,
                'period_from' => $from, 'period_to' => $to, 'recorded_by' => $recordedBy, 'online_payment_id' => $onlinePaymentId,
                // خصم المسوّق (TAS-2975): الدفعة الإلكترونية تحمله، واليدوية تُحسب عمولتها من سعر الباقة
                'marketer_id' => $data['marketer_id'] ?? null, 'list_amount' => $data['list_amount'] ?? null, 'discount' => $data['discount'] ?? 0,
                'breakdown' => $q ? array_merge($q, ['periods' => (int) $data['periods']]) : null,
            ]);
            Marketing::recordCommission($payment);
            StoreReferrals::recordPayment($payment); // إحالة التاجر (TAS-3951)
            // بنود الفاتورة القادمة (TAS-3498) حُصّلت بهذه الدفعة
            if (! empty($q['charges'])) {
                SubscriptionCharge::query()->whereIn('id', $q['charges'])->where('subscription_id', $sub->id)->pending()->update(['subscription_payment_id' => $payment->id]);
            }
            $sub->update([
                'plan_id' => $data['plan_id'], 'cycle' => $data['cycle'], 'status' => 'active', 'ends_at' => $to, 'pay_by' => null,
                'suspend_reason' => null, 'requested_plan_id' => null, 'requested_cycle' => null, 'requested_at' => null,
                'started_at' => $sub->started_at ?? ($data['method'] !== 'free' ? ($sub->status === 'trial' ? now() : $from) : null), // الضمان من لحظة أول دفعة ولو بدأت الفترة بعد التجربة
                'renew_attempts' => 0, 'next_renew_at' => null, 'renew_error' => null,
                // الشروط المحفوظة تبقى حتى موعد التغيير المعلن، وبعده (أو بتغيير الباقة أو المدة) تصير شروط هذه الدفعة
                ...(isset($q['base']) && ! (! empty($q['kept']) && $sub->price_change_at?->isFuture()) ? ['price_terms' => PlanPricing::terms($q), 'price_change_at' => null] : []),
                // السعر الموحد (TAS-3635): من دفع بالسعر الجديد انتهت شروطه القديمة
                // ويبقى سعر الفرع القديم (TAS-3866) إلى موعده
                ...(($q['pricing'] ?? null) === 'services' && empty($q['kept']) && ($sub->price_terms['legacy'] ?? false)
                    ? (ServicePricing::keptBranch($sub) || ServicePricing::keptSingle($sub) ? ['price_terms' => array_intersect_key((array) $sub->price_terms, ['branch' => 1, 'single' => 1])] : ['price_terms' => null, 'price_change_at' => null]) : []),
            ] + ($sub->status === 'cancelled' ? ['cancel_requested_at' => null, 'cancel_reason' => null, 'cancel_refund' => false, 'cancelled_at' => null] : []));

            return $payment;
        });
    }
}
