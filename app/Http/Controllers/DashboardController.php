<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\GymPlan;
use App\Models\InvoiceRequest;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\RegisterSession;
use App\Models\SalesTarget;
use App\Models\User;
use App\Platform\Onboarding;
use App\Platform\PosControls;
use App\Services\BranchChannels;
use App\Services\ChannelCards;
use App\Services\DashboardFigures;
use App\Services\GymMemberships;
use App\Services\SalesAnalytics;
use App\Services\StockPlanning;
use App\Services\StoreDashboard;
use App\Services\StoreLiveCards;
use App\Support\Addons;
use App\Support\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** لوحة المعلومات: مؤشرات الفترة + اتجاه المبيعات + الفروع والأصناف والكاشير + تنبيهات */
class DashboardController extends Controller
{
    public function __invoke(Request $request, SalesAnalytics $analytics): View
    {
        $user = $request->user();
        $est = $user->establishment;
        $branchIds = $user->branchIds();
        if ($request->filled('branch_id') && $branchIds->contains((int) $request->query('branch_id'))) {
            $branchIds = collect([(int) $request->query('branch_id')]);
        }

        $presets = array_map(fn ($l) => __($l), DashboardFigures::PRESETS);
        // الفترة السابقة بنفس الطول للمقارنة
        $hour = BusinessDay::hour($est);
        [$preset, $from, $to, $prevFrom, $prevTo] = DashboardFigures::period($request->query('range'), $request->query('from'), $request->query('to'), $hour);
        $now = BusinessDay::now($hour);
        $figures = new DashboardFigures($est->id, $branchIds, $hour);

        // لوحة المتجر الإلكتروني (TAS-2885): ‎?store=<public_id>‎ بالفترة نفسها، والمبدّل بين الفروع والمتاجر أعلى الصفحة
        $stores = Addons::on($est, 'online_store') && $user->can('sell')
            ? OnlineStore::where('establishment_id', $est->id)->orderBy('id')->get(['id', 'public_id', 'establishment_id', 'name', 'slug']) : collect();
        if (is_string($request->query('store')) && ($store = $stores->firstWhere('public_id', $request->query('store')))) {
            $live = self::liveCards($user, $store->public_id);

            return view('dashboard.store', (new StoreDashboard($store))->build($from, $to, $prevFrom, $prevTo) + [
                'store' => $store,
                // البطاقات الحية لهذا المتجر وحده (TAS-3769، ونُقلت من لوحة الفروع في TAS-4285)
                'live' => $live ? collect(StoreLiveCards::CARDS)->mapWithKeys(fn ($c) => [$c => $live->card($c)]) : null,
                'stores' => $stores,
                'filters' => ['range' => $preset, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
                'prevRange' => [$prevFrom->toDateString(), $prevTo->toDateString()],
            ]);
        }

        $invoices = fn ($a, $b) => $figures->invoices($a, $b);
        $kpi = fn ($a, $b) => $figures->kpi($a, $b);
        $current = $figures->figures($from, $to);
        $previous = $figures->figures($prevFrom, $prevTo);

        // هدف الشهر الحالي: مجموع أهداف الفروع المختارة مقابل صافي مبيعات الشهر حتى الآن
        $month = $now->format('Y-m');
        $targetRows = SalesTarget::where('establishment_id', $est->id)->where('month', $month)->whereIn('branch_id', $branchIds)->pluck('amount', 'branch_id');
        $target = null;
        if ($targetRows->isNotEmpty()) {
            $achieved = $kpi($now->startOfMonth(), $now->endOfDay())['net'];
            $amount = (float) $targetRows->sum();
            $daysInMonth = $now->daysInMonth;
            $daysLeft = $daysInMonth - $now->day + 1;
            $expected = $amount * $now->day / $daysInMonth;
            $target = [
                'month' => $month,
                'amount' => $amount,
                'achieved' => $achieved,
                'percent' => $amount > 0 ? $achieved / $amount * 100 : 0,
                'expected_percent' => $now->day / $daysInMonth * 100,
                'pace' => $expected > 0 ? $achieved / $expected * 100 : 0,
                'remaining' => max(0, $amount - $achieved),
                'per_day' => max(0, $amount - $achieved) / max(1, $daysLeft),
                'days_left' => $daysLeft,
            ];
        }

        // الرسم له فلتر خاص: الفترة + التجميع + المؤشر
        $chartPresets = ['week' => __('هذا الأسبوع'), 'month' => __('هذا الشهر'), 'last_month' => __('الشهر الماضي'), 'quarter' => __('آخر 3 أشهر'), 'year' => __('هذه السنة'), 'custom' => __('مخصص')];
        $cRange = array_key_exists($request->query('c_range'), $chartPresets) ? $request->query('c_range') : 'month';
        $customDate = fn ($k, $fallback) => rescue(fn () => CarbonImmutable::parse($request->query($k, $fallback)), CarbonImmutable::parse($fallback), false);
        [$cFrom, $cTo] = match ($cRange) {
            'week' => [SalesAnalytics::weekStart($now), $now],
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            'quarter' => [$now->subMonthsNoOverflow(2)->startOfMonth(), $now],
            'year' => [$now->startOfYear(), $now],
            'custom' => [$customDate('c_from', $now->startOfMonth()->toDateString()), $customDate('c_to', $now->toDateString())],
            default => [$now->startOfMonth(), $now],
        };
        if ($cFrom->gt($cTo)) {
            [$cFrom, $cTo] = [$cTo, $cFrom];
        }
        $cFrom = max($cFrom, $cTo->subYears(3)); // سقف معقول للرسم
        $cDays = $cFrom->startOfDay()->diffInDays($cTo->startOfDay()) + 1;
        $cGroup = array_key_exists($request->query('c_group'), SalesAnalytics::GROUPS) ? $request->query('c_group') : ($cDays > 120 ? 'month' : ($cDays > 45 ? 'week' : 'day'));
        if ($cGroup === 'day' && $cDays > 400) {
            $cGroup = 'week';
        }
        $cMetric = array_key_exists($request->query('c_metric'), SalesAnalytics::METRICS) ? $request->query('c_metric') : 'net';
        $chart = $analytics->series($est->id, $branchIds, $cFrom, $cTo, $cGroup, hour: $hour);

        [$methodsNow, $methodsPrev] = [$figures->byMethod($from, $to), $figures->byMethod($prevFrom, $prevTo)];

        // صحة المخزون (نفس حسابات تقرير تخطيط المخزون: بيع آخر 30 يوم)
        $plan = StockPlanning::plan($est->id, DB::table('locations')->whereIn('branch_id', $branchIds)->pluck('id'));
        $runout = $plan->filter(fn ($r) => $r->velocity > 0 && $r->suggested > 0 && ($r->stock <= 0 || $r->cover < 7));
        $dead = $plan->filter(fn ($r) => $r->stock > 0 && $r->used <= 0);
        $stockHealth = [
            'runout' => $runout->count(),
            'out' => $runout->filter(fn ($r) => $r->stock <= 0)->count(),
            'below' => $plan->filter(fn ($r) => $r->reorder_level > 0 && $r->stock <= $r->reorder_level)->count(),
            'dead' => $dead->count(),
            'dead_value' => round($dead->sum(fn ($r) => $r->stock * (float) $r->cost), 2),
            'buy_cost' => round($plan->sum(fn ($r) => $r->suggested * (float) $r->cost), 2),
            'soon' => $runout->sortBy(fn ($r) => $r->stock <= 0 ? -1 : $r->cover)->take(5)->values(),
        ];

        // قائمة «ابدأ هنا» (TAS-2976): للمالك حتى يكتمل الإعداد أو يخفيها
        $flow = $user->isOwner() ? Onboarding::for($est) : null;
        $steps = $flow?->steps();

        return view('dashboard', [
            'stores' => $stores,
            'onboarding' => $flow && $flow->visible($steps) ? ['steps' => $steps, 'progress' => $flow->progress($steps), 'next' => $flow->next(null, $steps)] : null,
            'stockHealth' => $stockHealth,
            // بطاقات القنوات (TAS-3921): لكل قناة فعّلتها المنشأة أرقامها، ولا تُذكر «الفروع» لمتجر إلكتروني وحده
            'channelCards' => ChannelCards::for($user, $branchIds),
            'storeOnly' => BranchChannels::forEstablishment($est) === ['store'] && ! in_array('pos', PosControls::scopes($est), true),
            // النادي الرياضي (TAS-3615): أرقام اليوم لمنشأة لها باقات
            'gym' => Addons::on($est, 'gym') && $user->can('sell') && GymPlan::where('establishment_id', $est->id)->exists() ? app(GymMemberships::class)->figures($est) : null,
            'filters' => ['range' => $preset, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'branch_id' => $request->query('branch_id')],
            'presets' => $presets,
            'branches' => Branch::where('establishment_id', $est->id)->whereIn('id', $user->branchIds())->get(),
            'current' => $current,
            'previous' => $previous,
            'prevRange' => [$prevFrom->toDateString(), $prevTo->toDateString()],
            'target' => $target,
            'targetMonth' => $month,
            'targetsByBranch' => $targetRows,
            'stock' => $figures->stock(),
            'chart' => $chart,
            'chartFilters' => ['range' => $cRange, 'from' => $cFrom->toDateString(), 'to' => $cTo->toDateString(), 'group' => $cGroup, 'metric' => $cMetric],
            'chartPresets' => $chartPresets,
            'methods' => collect(CashMovement::REPORT_METHODS)->map(fn ($label, $m) => [
                'label' => $label,
                'in' => (float) $methodsNow->where('method', $m)->where('direction', 'in')->sum('t'),
                'count' => (int) $methodsNow->where('method', $m)->where('direction', 'in')->sum('c'),
                'out' => (float) $methodsNow->where('method', $m)->where('direction', 'out')->sum('t'),
                'prev_in' => (float) $methodsPrev->where('method', $m)->where('direction', 'in')->sum('t'),
            ])->reject(fn ($r, $m) => $m === 'online' && ! $r['in'] && ! $r['out'] && ! $r['prev_in']), // «دفع إلكتروني» لمن له دفع إلكتروني (BUG-5123)
            'byBranch' => $figures->byBranch($from, $to),
            'byCashier' => $invoices($from, $to)->join('users', 'users.id', '=', 'invoices.user_id')->where('kind', 'sale')
                ->selectRaw('users.name n, SUM(total) t, COUNT(*) c')->groupBy('users.name')->orderByDesc('t')->limit(6)->get(),
            'topProducts' => $figures->topProducts($from, $to),
            'openSessions' => RegisterSession::with('cashRegister.branch', 'opener')->whereNull('closed_at')
                ->whereHas('cashRegister', fn ($q) => $q->whereIn('branch_id', $branchIds))->get(),
            'pendingRequests' => InvoiceRequest::whereIn('branch_id', $branchIds)->where('status', 'pending')->count(),
            'receivables' => (float) Party::where('establishment_id', $est->id)->where('balance', '>', 0)->sum('balance'),
            'payables' => (float) -Party::where('establishment_id', $est->id)->where('balance', '<', 0)->sum('balance'),
            'recent' => CashMovement::with(['cashRegister', 'financialAccount', 'terminal'])
                ->where('establishment_id', $est->id)->whereIn('branch_id', $branchIds)->latest()->limit(8)->get(),
        ]);
    }

    /** بطاقة حية واحدة لزر التحديث (TAS-3769): تُعاد بطاقة HTML كاملة تحل محل القديمة، لمتجر ‎?store=‎ */
    public function live(Request $request, string $card): View
    {
        abort_unless(is_string($request->query('store')) && ($live = self::liveCards($request->user(), $request->query('store'))), 404);

        return view('dashboard.live', ['card' => $card] + $live->card($card));
    }

    /** البطاقات الحية لمن يملك إضافة المتجر الإلكتروني وصلاحية البيع، لمتجر واحد من متاجر فروعه */
    public static function liveCards(User $user, string $store): ?StoreLiveCards
    {
        $est = $user->establishment;
        if (! $est || ! Addons::on($est, 'online_store') || ! $user->can('sell')) {
            return null;
        }
        $stores = OnlineStore::with('establishment')->where('establishment_id', $est->id)->whereIn('branch_id', $user->branchIds())->where('public_id', $store)->get();

        return $stores->isEmpty() ? null : new StoreLiveCards($user, $stores);
    }
}
