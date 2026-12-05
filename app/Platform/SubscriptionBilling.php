<?php

namespace App\Platform;

use App\Models\Plan;
use App\Models\Subscription;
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
            $from = $sub->status === 'active' && $sub->ends_at && $sub->ends_at->isFuture() ? $sub->ends_at->copy() : now();
            $to = $from->copy()->addMonthsNoOverflow(Plan::CYCLE_MONTHS[$data['cycle']] * (int) $data['periods']);
            $payment = SubscriptionPayment::create([
                'establishment_id' => $sub->establishment_id, 'plan_id' => $data['plan_id'], 'cycle' => $data['cycle'], 'periods' => $data['periods'],
                'amount' => $data['amount'], 'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null,
                'period_from' => $from, 'period_to' => $to, 'recorded_by' => $recordedBy, 'online_payment_id' => $onlinePaymentId,
                // خصم المسوّق (TAS-2975): الدفعة الإلكترونية تحمله، واليدوية تُحسب عمولتها من سعر الباقة
                'marketer_id' => $data['marketer_id'] ?? null, 'list_amount' => $data['list_amount'] ?? null, 'discount' => $data['discount'] ?? 0,
            ]);
            Marketing::recordCommission($payment);
            $sub->update([
                'plan_id' => $data['plan_id'], 'cycle' => $data['cycle'], 'status' => 'active', 'ends_at' => $to, 'pay_by' => null,
                'suspend_reason' => null, 'requested_plan_id' => null, 'requested_cycle' => null, 'requested_at' => null,
                'started_at' => $sub->started_at ?? ($data['method'] !== 'free' ? $from : null),
                'renew_attempts' => 0, 'next_renew_at' => null, 'renew_error' => null,
            ] + ($sub->status === 'cancelled' ? ['cancel_requested_at' => null, 'cancel_reason' => null, 'cancel_refund' => false, 'cancelled_at' => null] : []));

            return $payment;
        });
    }
}
