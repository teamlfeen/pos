<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Subscription;
use App\Platform\PlanLimits;
use App\Platform\Reminders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** صفحة الاشتراك للمالك: الباقة والحالة والاستهلاك وطلب الترقية أو التجديد */
class SubscriptionController extends Controller
{
    public function show(Request $request, PlanLimits $limits): View
    {
        $est = $request->user()->establishment;
        $sub = $est->subscription?->load('plan', 'requestedPlan');

        return view('subscription', [
            'sub' => $sub,
            'usage' => $limits->usage($est->id),
            'plans' => Plan::forPricing(),
            'payments' => $est->subscriptionPayments()->with('plan')->latest('id')->limit(12)->get(),
            'canManage' => $request->user()->isOwner(),
        ]);
    }

    public function request(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $sub = Subscription::query()->where('establishment_id', $request->user()->establishment_id)->firstOrFail();
        $data = $request->validate([
            'plan_id' => ['required', Rule::exists('plans', 'id')->where('is_active', true)],
            'cycle' => ['required', Rule::in(array_keys(Subscription::CYCLES))],
        ]);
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
}
