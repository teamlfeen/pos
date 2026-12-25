<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Invoice;
use App\Models\InvoiceRequest;
use App\Models\Party;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\SalesTarget;
use App\Models\User;
use App\Services\DashboardFigures;
use App\Support\BusinessDay;
use App\Support\Currency;
use App\Support\Navigation;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** تطبيق «لفين — التاجر» (TAS-3384): لوحة التحكم والمبيعات والمخزون وقائمة الويب كاملة، بالأرقام نفسها التي يعرضها الويب */
class MerchantController extends Controller
{
    /** بيانات الشاشة الأولى: المنشأة والفروع والفترات والتبويبات المتاحة لدور المستخدم */
    public function home(Request $request): JsonResponse
    {
        $user = $request->user();
        $est = $user->establishment;

        return response()->json([
            'establishment' => ['name' => $est->displayBrand(), 'logo_url' => $est->logoUrl(), 'currency' => Currency::text($est->currency)],
            'user' => ['name' => $user->name, 'owner' => $user->isOwner()],
            'branches' => $this->branches($user),
            'periods' => collect(DashboardFigures::PRESETS)->map(fn ($l, $k) => ['key' => $k, 'label' => __($l)])->values(),
            'tabs' => [
                'dashboard' => self::seesDashboard($user),
                'sell' => $user->can('sell') || $user->can('request-invoice'),
                'sales' => $user->canRoute('invoices.index'),
                'stock' => $user->canRoute('products'),
            ],
            'unread_notifications' => $user->unreadNotifications()->count(),
            'web_url' => route('dashboard'),
        ]);
    }

    /** لوحة التحكم: مؤشرات الفترة مقارنة بالفترة السابقة (نفس DashboardController) */
    public function dashboard(Request $request): JsonResponse
    {
        $request->validate(self::FILTERS);
        $user = $request->user();
        abort_unless(self::seesDashboard($user), 403);
        $est = $user->establishment;
        $branchIds = $this->branchIds($request);
        $hour = BusinessDay::hour($est);
        [$preset, $from, $to, $prevFrom, $prevTo] = DashboardFigures::period($request->query('range'), $request->query('from'), $request->query('to'), $hour);
        $figures = new DashboardFigures($est->id, $branchIds, $hour);
        $now = CarbonImmutable::now();

        $target = null;
        $targets = SalesTarget::where('establishment_id', $est->id)->where('month', $now->format('Y-m'))->whereIn('branch_id', $branchIds)->sum('amount');
        if ($targets > 0) {
            $achieved = $figures->kpi($now->startOfMonth(), $now->endOfDay())['net'];
            $target = ['amount' => (float) $targets, 'achieved' => $achieved, 'percent' => $achieved / $targets * 100, 'expected_percent' => $now->day / $now->daysInMonth * 100];
        }
        [$methodsNow, $methodsPrev] = [$figures->byMethod($from, $to), $figures->byMethod($prevFrom, $prevTo)];

        return response()->json([
            'filters' => ['range' => $preset, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'branch_id' => $branchIds->count() === 1 && $request->filled('branch_id') ? $branchIds->first() : null],
            'previous_range' => ['from' => $prevFrom->toDateString(), 'to' => $prevTo->toDateString()],
            'current' => self::round($figures->figures($from, $to)),
            'previous' => self::round($figures->figures($prevFrom, $prevTo)),
            'target' => $target ? self::round($target) : null,
            'stock' => self::round($figures->stock()),
            'methods' => collect(CashMovement::REPORT_METHODS)->map(fn ($label, $m) => [
                'method' => $m, 'label' => __($label),
                'in' => round((float) $methodsNow->where('method', $m)->where('direction', 'in')->sum('t'), 2),
                'count' => (int) $methodsNow->where('method', $m)->where('direction', 'in')->sum('c'),
                'prev_in' => round((float) $methodsPrev->where('method', $m)->where('direction', 'in')->sum('t'), 2),
            ])->filter(fn ($r) => $r['in'] > 0 || $r['prev_in'] > 0)->values(),
            'top_products' => $figures->topProducts($from, $to)->map(fn ($r) => ['name' => $r->n, 'quantity' => (float) $r->q, 'total' => round((float) $r->t, 2)]),
            'by_branch' => $figures->byBranch($from, $to)->map(fn ($r) => ['name' => $r->n, 'total' => round((float) $r->t, 2), 'count' => (int) $r->c]),
            'open_sessions' => RegisterSession::whereNull('closed_at')->whereHas('cashRegister', fn ($q) => $q->whereIn('branch_id', $branchIds))->count(),
            'pending_requests' => InvoiceRequest::whereIn('branch_id', $branchIds)->where('status', 'pending')->count(),
            'receivables' => round((float) Party::where('establishment_id', $est->id)->where('balance', '>', 0)->sum('balance'), 2),
            'payables' => round((float) -Party::where('establishment_id', $est->id)->where('balance', '<', 0)->sum('balance'), 2),
        ]);
    }

    /** المبيعات: فواتير الفترة (بيع ومرتجع) مع ملخصها */
    public function sales(Request $request): JsonResponse
    {
        $request->validate(self::FILTERS + ['q' => ['nullable', 'string', 'max:60'], 'kind' => ['nullable', 'in:sale,credit_note']]);
        $user = $request->user();
        abort_unless($user->canRoute('invoices.index'), 403);
        $hour = BusinessDay::hour($user->establishment);
        [$preset, $from, $to] = DashboardFigures::period($request->query('range'), $request->query('from'), $request->query('to'), $hour);
        $figures = new DashboardFigures($user->establishment_id, $this->branchIds($request), $hour);
        $page = $figures->invoices($from, $to)->with('branch:id,name', 'user:id,name')
            ->when($request->query('kind'), fn ($q, $v) => $q->where('kind', $v))
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('buyer_name', 'like', "%{$v}%")))
            ->latest('issued_at')->latest('id')->paginate(30);

        return response()->json([
            'filters' => ['range' => $preset, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
            'summary' => self::round($figures->kpi($from, $to)),
            'data' => $page->getCollection()->map(fn (Invoice $i) => [
                'number' => $i->number, 'kind' => $i->kind, 'customer' => $i->buyer_name, 'branch' => $i->branch?->name, 'cashier' => $i->user?->name,
                'total' => round((float) $i->total, 2), 'paid' => round((float) $i->paid, 2), 'payment_status' => $i->payment_status,
                'issued_at' => $i->issued_at?->toIso8601String(), 'url' => route('invoices.show', $i),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** المخزون: الأصناف المخزنية بكمياتها في مواقع الفروع، وفلتر المنخفض والنافد */
    public function stock(Request $request): JsonResponse
    {
        $request->validate(['branch_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:60'], 'filter' => ['nullable', 'in:all,low,out']]);
        $user = $request->user();
        abort_unless($user->canRoute('products'), 403);
        $branchIds = $this->branchIds($request);
        $levels = DB::table('stock_levels')->join('locations', 'locations.id', '=', 'stock_levels.location_id')->whereIn('locations.branch_id', $branchIds)
            ->groupBy('stock_levels.product_id')
            ->selectRaw('stock_levels.product_id, SUM(stock_levels.quantity) qty, SUM(stock_levels.reorder_level) reorder_level');
        $query = DB::table('products')->leftJoinSub($levels, 'lv', 'lv.product_id', '=', 'products.id')
            ->where('products.establishment_id', $user->establishment_id)->where('products.type', 'stock')->where('products.has_variants', false)->whereNull('products.deleted_at')
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('products.name', 'like', "%{$v}%")->orWhere('products.sku', 'like', "%{$v}%")))
            ->when($request->query('filter') === 'out', fn ($q) => $q->whereRaw('COALESCE(lv.qty, 0) <= 0'))
            ->when($request->query('filter') === 'low', fn ($q) => $q->whereRaw('COALESCE(lv.reorder_level, 0) > 0 AND COALESCE(lv.qty, 0) <= lv.reorder_level'));
        $counts = DB::table('products')->leftJoinSub($levels, 'lv', 'lv.product_id', '=', 'products.id')
            ->where('products.establishment_id', $user->establishment_id)->where('products.type', 'stock')->where('products.has_variants', false)->whereNull('products.deleted_at')
            ->selectRaw('COUNT(*) items, SUM(CASE WHEN COALESCE(lv.qty, 0) <= 0 THEN 1 ELSE 0 END) out_count, SUM(CASE WHEN COALESCE(lv.reorder_level, 0) > 0 AND COALESCE(lv.qty, 0) <= lv.reorder_level THEN 1 ELSE 0 END) low_count')
            ->first();
        $page = $query->orderBy('products.name')->select('products.id', 'products.name', 'products.sku', 'products.unit', 'products.price', 'products.cost', 'lv.qty', 'lv.reorder_level')->paginate(40);

        return response()->json([
            'summary' => ['items' => (int) $counts->items, 'out' => (int) $counts->out_count, 'low' => (int) $counts->low_count]
                + self::round((new DashboardFigures($user->establishment_id, $branchIds))->stock()),
            'data' => collect($page->items())->map(fn ($p) => [
                'name' => $p->name, 'sku' => $p->sku, 'unit' => __(Product::unitLabel($p->unit)), 'price' => round((float) $p->price, 2), 'cost' => round((float) $p->cost, 2),
                'quantity' => round((float) $p->qty, 3), 'reorder_level' => round((float) $p->reorder_level, 3),
                'status' => (float) $p->qty <= 0 ? 'out' : ((float) $p->reorder_level > 0 && (float) $p->qty <= (float) $p->reorder_level ? 'low' : 'ok'),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** قائمة الويب كما يراها المستخدم (الأقسام والإعدادات)، وكل عنصر برابطه */
    public function menu(Request $request): JsonResponse
    {
        $user = $request->user();
        $map = fn (array $groups) => collect($groups)->map(fn ($items, $title) => [
            'title' => $title === '' ? null : __($title),
            'items' => collect($items)->map(fn ($i) => $i[0] === null ? ['heading' => __($i[1])]
                : ['label' => __($i[1]), 'icon' => $i[2], 'url' => route($i[0], $i[4] ?? [])])->values(),
        ])->values();

        return response()->json([
            'main' => $map(Navigation::groups($user, false)),
            'settings' => $user->can('settings-area') ? $map(Navigation::groups($user, true)) : [],
        ]);
    }

    /** رابط لمرة واحدة يفتح صفحة الويب داخل التطبيق بجلسة المستخدم نفسه (دقيقة واحدة) */
    public function webSession(Request $request): JsonResponse
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:2000']]);
        $path = self::localPath($data['url']);
        abort_if($path === null, 422, __('الرابط ليس من صفحات النظام.'));
        $token = Str::random(48);
        Cache::put('merchant-web:'.hash('sha256', $token), ['user' => $request->user()->id, 'to' => $path], now()->addMinute());

        return response()->json(['url' => route('merchant.web-enter', ['token' => $token]), 'expires_in' => 60]);
    }

    /** مسار داخلي فقط من رابط كامل على نطاق النظام أو مسار يبدأ بـ / (لا تحويل لموقع خارجي) */
    public static function localPath(string $url): ?string
    {
        $parts = parse_url($url);
        if ($parts === false || isset($parts['user']) || str_starts_with($url, '//') || str_contains($url, '\\')) {
            return null;
        }
        if (isset($parts['host']) && strcasecmp($parts['host'], (string) parse_url(url('/'), PHP_URL_HOST)) !== 0) {
            return null;
        }
        $path = '/'.ltrim($parts['path'] ?? '/', '/');

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }

    private const FILTERS = [
        'range' => ['nullable', 'in:today,yesterday,week,7d,30d,month,custom'],
        'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'branch_id' => ['nullable', 'integer'],
    ];

    /** فروع المستخدم، أو فرع واحد منها إن اختاره */
    private function branchIds(Request $request): Collection
    {
        $ids = $request->user()->branchIds();
        if ($request->filled('branch_id')) {
            abort_unless($ids->contains((int) $request->query('branch_id')), 403);

            return collect([(int) $request->query('branch_id')]);
        }

        return $ids;
    }

    /** لوحة التاجر للمالك ولمن له التقارير؛ والموظف يبدأ التطبيق بالبيع والإرسال للصندوق */
    public static function seesDashboard(User $user): bool
    {
        return $user->canRoute('dashboard') && ($user->isOwner() || $user->can('reports'));
    }

    private function branches(User $user): Collection
    {
        return Branch::where('establishment_id', $user->establishment_id)->whereIn('id', $user->branchIds())->orderBy('id')->get(['id', 'name'])
            ->map(fn ($b) => ['id' => $b->id, 'name' => $b->name]);
    }

    private static function round(array $a): array
    {
        return array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $a);
    }
}
