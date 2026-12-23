<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DataRequest;
use App\Models\Establishment;
use App\Models\StorePayout;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Platform\AdminNav;
use App\Platform\StoreScope;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * نظرة عامة على المنصة (TAS-2948): المؤشرات (المتاجر النشطة، والاشتراكات المنتظرة، والإيراد الشهري)، وما يحتاج إجراء،
 * والإيراد المحصّل لستة أشهر، وآخر النشاط (تسجيل متجر، ودفعة اشتراك، وطلب بيانات، وتسوية محوّلة)، والاشتراكات القريبة من الانتهاء.
 */
class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $tz = config('app.display_timezone');
        // الأرقام لنطاق المتاجر المختار: الإنتاج افتراضيًا (بلا المنشآت التجريبية، TAS-3043) أو التجربة أو الكل (TAS-3877)
        $subs = StoreScope::apply(Subscription::with('plan', 'establishment'), 'establishment')->get();
        $states = $subs->groupBy(fn ($s) => $s->state())->map->count();
        $mrr = $subs->filter(fn ($s) => $s->state() === 'active' && $s->ends_at)
            ->sum(fn ($s) => $s->plan->perMonth($s->cycle));

        // الإيراد المحصّل لكل شهر من آخر ستة (التجميع في PHP ليعمل على MySQL وSQLite)
        $from = now($tz)->startOfMonth()->subMonths(5);
        $paid = StoreScope::apply(SubscriptionPayment::query(), 'establishment')->where('created_at', '>=', $from->copy()->setTimezone(config('app.timezone')))->get(['amount', 'created_at'])
            ->groupBy(fn ($p) => $p->created_at->timezone($tz)->format('Y-m'))->map->sum('amount');
        $months = collect(range(0, 5))->map(fn ($i) => $from->copy()->addMonths($i))
            ->map(fn (Carbon $m) => ['key' => $m->format('Y-m'), 'month' => $m, 'amount' => (float) ($paid[$m->format('Y-m')] ?? 0)]);

        return view('admin.dashboard', [
            'total' => StoreScope::apply(Establishment::query())->count(),
            'counts' => AdminNav::counts(),
            'mine' => \App\Models\Conversation::where('channel', 'support')->where('status', 'open')->where('assigned_admin_id', auth('platform')->id())->count(),
            'states' => $states,
            'mrr' => $mrr,
            'revenueMonth' => $months->last()['amount'],
            'months' => $months,
            'signupsMonth' => StoreScope::apply(Establishment::query())->where('created_at', '>=', now($tz)->startOfMonth()->setTimezone(config('app.timezone')))->count(),
            'requests' => $subs->whereNotNull('requested_plan_id')->sortBy('requested_at')->values()->load('requestedPlan'),
            'refunds' => $subs->filter(fn ($s) => $s->hasOpenCancellation() && $s->cancel_refund)->sortBy('cancel_requested_at')->values(),
            'ending' => $subs->filter(fn ($s) => in_array($s->state(), ['pending', 'trial', 'active', 'grace'], true) && $s->endsOn() && $s->endsOn()->lte(now()->addDays(7)))
                ->sortBy(fn ($s) => $s->endsOn())->values(),
            'activity' => $this->activity(),
        ]);
    }

    /** آخر النشاط في المنصة: أحدث 10 أحداث من أربعة مصادر، الأحدث أولًا */
    private function activity()
    {
        return collect()
            ->concat(StoreScope::apply(Establishment::query())->latest('id')->limit(10)->get(['id', 'public_id', 'name', 'created_at'])
                ->map(fn ($e) => ['kind' => 'signup', 'at' => $e->created_at, 'title' => $e->name, 'text' => __('سجّل متجرًا جديدًا'), 'url' => route('admin.stores.show', $e)]))
            ->concat(StoreScope::apply(SubscriptionPayment::with('establishment:id,public_id,name'), 'establishment')->latest('id')->limit(10)->get()
                ->map(fn ($p) => ['kind' => 'payment', 'at' => $p->created_at, 'title' => $p->establishment?->name ?? '—', 'text' => __('دفعة اشتراك'), 'amount' => (float) $p->amount, 'url' => $p->establishment ? route('admin.stores.show', $p->establishment) : null]))
            ->concat(DataRequest::latest('id')->limit(10)->get(['id', 'type', 'name', 'created_at'])
                ->map(fn ($r) => ['kind' => 'data', 'at' => $r->created_at, 'title' => $r->name, 'text' => __(DataRequest::TYPES[$r->type] ?? $r->type), 'url' => route('admin.data-requests.index')]))
            ->concat(StoreScope::apply(StorePayout::with('establishment:id,public_id,name'), 'establishment')->whereNotNull('paid_at')->latest('paid_at')->limit(10)->get()
                ->map(fn ($p) => ['kind' => 'payout', 'at' => $p->paid_at, 'title' => $p->establishment?->name ?? '—', 'text' => __('تسوية محوّلة :n', ['n' => $p->number]), 'amount' => (float) $p->net, 'url' => route('admin.store-payments.show', $p)]))
            ->filter(fn ($a) => $a['at'])->sortByDesc(fn ($a) => $a['at']->getTimestamp())->take(10)->values();
    }
}
