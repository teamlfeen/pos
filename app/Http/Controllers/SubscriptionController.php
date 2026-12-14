<?php

namespace App\Http\Controllers;

use App\Models\OnlinePayment;
use App\Models\PaymentCard;
use App\Models\Plan;
use App\Models\Subscription;
use App\Payments\Billing;
use App\Models\SubscriptionCharge;
use App\Platform\ExtraCharges;
use App\Platform\PlanLimits;
use App\Platform\ServicePricing;
use App\Platform\Reminders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** صفحة الاشتراك للمالك: الباقة والحالة والاستهلاك، وطلب التجديد، والإلغاء مع ضمان الاسترداد */
class SubscriptionController extends Controller
{
    public function show(Request $request, PlanLimits $limits, Billing $billing): View
    {
        $est = $request->user()->establishment;
        $sub = Subscription::query()->with('plan', 'requestedPlan')->where('establishment_id', $est->id)->first();

        return view('subscription', \App\Platform\AddonLedger::forEstablishment($est->id) + [
            'sub' => $sub,
            'usage' => $limits->usage($est->id),
            'plans' => Plan::forPricing(),
            'payments' => $est->subscriptionPayments()->with('plan')->latest('id')->limit(12)->get(),
            'canManage' => $request->user()->isOwner(),
            'paid' => $sub?->paidTotal() ?? 0,
            'methods' => $billing->methods(),
            'card' => PaymentCard::query()->where('establishment_id', $est->id)->latest('id')->first(),
            // المحاولات التي فُتحت صفحتها ولم يُدخل فيها شيء لا تهم المالك (تبقى في سجل المشرف)
            // التسعير حسب الخدمة (TAS-3498): الخدمات، وبنود الفاتورة القادمة، ونسبة المدة المتبقية لما يُضاف الآن
            'coreServices' => ServicePricing::catalog(true),
            'charges' => $sub ? SubscriptionCharge::query()->where('subscription_id', $sub->id)->whereNull('voided_at')->latest('id')->limit(20)->get() : collect(),
            'remaining' => ExtraCharges::context($est->id)['fraction'] ?? null,
            'online' => OnlinePayment::query()->where('establishment_id', $est->id)->where('purpose', '!=', 'store_order')->whereNotIn('status', ['initiated', 'expired'])->with('plan')->latest('id')->limit(12)->get(),
        ]);
    }

    /**
     * تغيير خدمات الاشتراك (TAS-3498): الإضافة أثناء الفترة المدفوعة يُضاف فرقها بنسبة المدة المتبقية إلى الفاتورة القادمة،
     * والإزالة تخفض سعر التجديد القادم. الاشتراك القديم بالباقة ينتقل إلى الخدمات ويُسعّر بها من دفعته القادمة.
     */
    public function services(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $sub = Subscription::query()->where('establishment_id', $request->user()->establishment_id)->firstOrFail();
        abort_if(in_array($sub->status, ['cancelled', 'suspended'], true), 422);
        $data = $request->validate(['services' => ['required', 'array', 'min:1'], 'services.*' => [Rule::in(ServicePricing::activeKeys())]],
            ['services.required' => __('اختر خدمة واحدة على الأقل.'), 'services.min' => __('اختر خدمة واحدة على الأقل.')], ['services' => __('الخدمات')]);
        $keys = ServicePricing::clean($data['services']);
        $sub->update(['services' => $keys, 'cycle' => in_array($sub->cycle, ServicePricing::CYCLES, true) ? $sub->cycle : 'yearly']);
        ServicePricing::enableAddons($request->user()->establishment, $keys);
        $charge = ExtraCharges::sync($sub->establishment_id);

        return back()->with('status', $charge
            ? __('حُدّثت خدماتك، وأُضيف :amount ريال إلى فاتورتك القادمة عن المدة المتبقية.', ['amount' => number_format((float) $charge->amount, 2)])
            : __('حُدّثت خدماتك، ويُطبّق السعر الجديد من دفعتك القادمة.'));
    }

    /** رمز مسوّق المنصة قبل أول اشتراك مدفوع (TAS-2975): خصم على الاشتراك وعمولة للمسوّق */
    public function marketer(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $data = $request->validate(['marketer_code' => ['required', 'string', 'max:30']], [], ['marketer_code' => __('رمز المسوّق')]);
        $m = \App\Platform\Marketing::attach($request->user()->establishment, $data['marketer_code'], $request->user());

        return back()->with('status', __('طُبّق رمز :code، ويظهر الخصم في سعر الاشتراك.', ['code' => $m->code]));
    }

    public function request(Request $request, Billing $billing): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        // الدفع إلكتروني فقط حين تعمل البوابة (TAS-3030)، والطلب بالتحويل يبقى بديلًا حين لا تعمل
        abort_if($billing->methods() !== [], 404);
        $sub = Subscription::query()->where('establishment_id', $request->user()->establishment_id)->firstOrFail();
        $data = $request->validate([
            'plan_id' => ['required', Rule::exists('plans', 'id')->where('is_active', true)],
            'cycle' => ['required', Rule::in(array_keys(Subscription::CYCLES))],
        ]);
        abort_unless(in_array($data['cycle'], Plan::query()->findOrFail($data['plan_id'])->cycles(), true), 422);
        $sub->update(['requested_plan_id' => $data['plan_id'], 'requested_cycle' => $data['cycle'], 'requested_at' => now()]);
        app(Reminders::class)->upgradeRequested($sub, $request->user());

        return back()->with('status', __('تم إرسال الطلب. حوّل المبلغ إلى الحساب البنكي الظاهر، وسيُفعَّل الاشتراك بعد تأكيد التحويل.'));
    }

    public function cancelRequest(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        Subscription::query()->where('establishment_id', $request->user()->establishment_id)
            ->update(['requested_plan_id' => null, 'requested_cycle' => null, 'requested_at' => null]);

        return back()->with('status', __('تم إلغاء الطلب.'));
    }

    /**
     * إلغاء الاشتراك في أي وقت: في مدة الضمان يُسترد كامل المدفوع ويتوقف الدخول عند تنفيذ الاسترداد،
     * وبعدها يبقى الاشتراك حتى نهاية الفترة المدفوعة بلا تجديد. ومن لم يدفع بعد يُلغى اشتراكه فورًا.
     */
    public function cancel(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $sub = Subscription::query()->where('establishment_id', $request->user()->establishment_id)->firstOrFail();
        abort_if($sub->hasOpenCancellation() || in_array($sub->status, ['cancelled', 'suspended'], true), 422);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => __('أكّد أنك تريد إلغاء الاشتراك.')], ['reason' => __('سبب الإلغاء')]);

        if ($sub->paidTotal() <= 0) {
            $sub->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_requested_at' => now(), 'cancel_reason' => $data['reason'], 'auto_renew' => false,
                'requested_plan_id' => null, 'requested_cycle' => null, 'requested_at' => null]);

            return back()->with('status', __('تم إلغاء الاشتراك. لم تُسجَّل لك أي دفعة، فلا يوجد مبلغ للاسترداد.'));
        }

        $refund = $sub->inGuarantee();
        // الإلغاء يوقف التجديد التلقائي، والتراجع عنه لا يشغّله (يشغّله المالك بنفسه)
        $sub->update(['cancel_requested_at' => now(), 'cancel_reason' => $data['reason'], 'cancel_refund' => $refund, 'auto_renew' => false,
            'requested_plan_id' => null, 'requested_cycle' => null, 'requested_at' => null]);
        app(Reminders::class)->cancellationRequested($sub, $request->user());

        return back()->with('status', $refund
            ? __('استلمنا طلب الإلغاء. سنحوّل لك كامل ما دفعته (:amount ريال) خلال :days يوم عمل، ويبقى الدخول متاحًا حتى تنفيذ التحويل.', ['amount' => number_format($sub->paidTotal(), 2), 'days' => config('platform.refund_days')])
            : __('تم إلغاء التجديد. يبقى اشتراكك فعالًا حتى نهاية الفترة المدفوعة ثم يتوقف.'));
    }

    /** التراجع عن طلب الإلغاء قبل تنفيذه */
    public function withdrawCancel(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $sub = Subscription::query()->where('establishment_id', $request->user()->establishment_id)->firstOrFail();
        abort_unless($sub->hasOpenCancellation(), 404);
        $sub->update(['cancel_requested_at' => null, 'cancel_reason' => null, 'cancel_refund' => false]);

        return back()->with('status', __('تم التراجع عن الإلغاء، واشتراكك مستمر.'));
    }
}
