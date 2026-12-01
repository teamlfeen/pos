<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Illuminate\View\View;

/** نظرة عامة على المنصة: المتاجر حسب الحالة، والإيراد الشهري المتكرر، والطلبات والاشتراكات القريبة من الانتهاء */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $subs = Subscription::with('plan', 'establishment')->get();
        $states = $subs->groupBy(fn ($s) => $s->state())->map->count();
        $mrr = $subs->filter(fn ($s) => $s->state() === 'active' && $s->ends_at)
            ->sum(fn ($s) => $s->plan->perMonth($s->cycle));

        return view('admin.dashboard', [
            'total' => Establishment::count(),
            'legalPending' => Establishment::where('legal_status', 'pending')->count(),
            'states' => $states,
            'mrr' => $mrr,
            'revenueMonth' => (float) SubscriptionPayment::where('created_at', '>=', now()->startOfMonth())->sum('amount'),
            'signupsMonth' => Establishment::where('created_at', '>=', now()->startOfMonth())->count(),
            'requests' => $subs->whereNotNull('requested_plan_id')->sortBy('requested_at')->values()->load('requestedPlan'),
            'refunds' => $subs->filter(fn ($s) => $s->hasOpenCancellation() && $s->cancel_refund)->sortBy('cancel_requested_at')->values(),
            'ending' => $subs->filter(fn ($s) => in_array($s->state(), ['pending', 'trial', 'active', 'grace'], true) && $s->endsOn() && $s->endsOn()->lte(now()->addDays(7)))
                ->sortBy(fn ($s) => $s->endsOn())->values(),
            'recent' => Establishment::with('subscription.plan')->latest('id')->limit(8)->get(),
        ]);
    }
}
