<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Services\MenuOrdersDesk;
use App\Services\OrderTimeline;
use App\Services\RestaurantOrders;
use App\Services\TableRequests;
use App\Support\MenuReceipt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * طلبات المنيو (TAS-3924): صفحة مستقلة بطلبات المطعم (محلي، وسفري، واستلام، وتوصيل) بتصميم طلبات المتجر نفسه:
 * فلاتر المراحل والنوع، والبحث، والإجراء التالي ظاهر (قبول طلب المنيو، أو التسليم، أو التحصيل)، و«طلب جديد» على طاولة أو بالهاتف.
 */
class MenuOrderController extends Controller
{
    /** المرتجعة: مدفوع رُد مبلغه كاملًا أو رفضه المطبخ، فلا يظهر في «المكتملة» (TAS-3930) */
    public const TABS = ['pending' => 'بانتظار القبول', 'open' => 'المفتوحة', 'paid' => 'المكتملة', 'returned' => 'المرتجعة', 'cancelled' => 'الملغاة'];

    public function __construct(private readonly MenuOrdersDesk $desk) {}

    /** فروع المستخدم التي تعمل بوضع المطعم */
    private function branches(Request $request): Collection
    {
        return Branch::with('establishment', 'activity')->whereIn('id', $request->user()->branchIds())->where('is_active', true)->orderBy('id')->get()
            ->filter(fn (Branch $b) => RestaurantOrders::branchOn($b))->values();
    }

    public function index(Request $request): View|RedirectResponse
    {
        // المتابعة صفحة مستقلة (طلب حسن 25/12، TAS-3941): الرابط القديم للتبويب يذهب إليها
        if ($request->query('tab') === 'board') {
            return redirect()->route('menu-orders.tracking');
        }
        $branches = $this->branches($request);
        abort_if($branches->isEmpty(), 404);
        $ids = $branches->pluck('id');
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'open';
        $service = array_key_exists((string) $request->query('service'), RestaurantOrder::SERVICES) ? $request->query('service') : null;
        $q = trim((string) $request->query('q'));
        // رقم طلب المنيو (8 أرقام، أو رمزه القديم) يجد الطلب في تبويبه: المنتظر بين طلبات القبول، والمقبول برقمه الداخلي (TAS-3943)
        $found = $q !== '' ? MenuReceipt::findRef($q) : null;
        $found = $found && $found->kind === 'order' && $ids->contains($found->branch_id) ? $found : null;
        if ($found?->status === 'pending') {
            $tab = 'pending';
        }
        $digits = preg_replace('/\D+/', '', $q) ?: $q;
        $base = RestaurantOrder::whereIn('branch_id', $ids)->whereNull('delivery_order_id')
            ->when($service, fn ($w) => $w->where('service', $service))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('number', ctype_digit($q) ? (int) $q : -1)->orWhere('delivery', 'like', '%'.$digits.'%')
                ->when($found?->restaurant_order_id, fn ($y) => $y->orWhere('id', $found->restaurant_order_id))));
        $pending = TableRequest::with('diningTable:id,name,open_seating', 'branch:id,name')->whereIn('branch_id', $ids)->where(['kind' => 'order', 'status' => 'pending'])
            ->when($q !== '', fn ($w) => $found ? $w->whereKey($found->id) : $w->where('contact->phone', 'like', '%'.$digits.'%'));
        $today = now(config('app.display_timezone'))->startOfDay()->tz(config('app.timezone'));
        $counts = (clone $base)->where(fn ($w) => $w->where('status', 'open')->orWhere('closed_at', '>=', $today))->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $closedToday = fn () => (clone $base)->where('closed_at', '>=', $today);
        $counts['returned'] = $closedToday()->returned()->count();
        $counts['paid'] = ($counts['paid'] ?? 0) - $counts['returned'];
        $counts['pending'] = (clone $pending)->count();

        return view('menu-orders.index', [
            'tab' => $tab, 'service' => $service, 'counts' => $counts, 'branches' => $branches,
            'requests' => $tab === 'pending' ? $pending->orderBy('id')->limit(100)->get() : collect(),
            'orders' => $tab === 'pending' ? null : (clone $base)->with('diningTable:id,name,open_seating', 'party:id,public_id,name,phone', 'user:id,name', 'branch:id,name', 'prepaidRequest', 'menuRequest', 'onlineOrder:id,number')
                ->with(['invoice' => fn ($w) => $w->select('id', 'public_id', 'number', 'kind', 'status', 'total')->withSum('creditNotes as returned_total', 'total')])
                ->withExists(['events as kitchen_rejected' => fn ($w) => $w->whereIn('event', ['rejected', 'cancelled'])])
                ->when(in_array($tab, ['paid', 'returned'], true), fn ($w) => $w->returned($tab === 'returned'), fn ($w) => $w->where('status', $tab))->when($tab !== 'open', fn ($w) => $w->where('closed_at', '>=', now()->subDays(30))->latest('closed_at'), fn ($w) => $w->oldest())
                ->paginate(30)->withQueryString(),
            'today' => ['count' => (clone $base)->where('created_at', '>=', $today)->where('status', '!=', 'cancelled')->count(),
                'sales' => (float) $closedToday()->returned(false)->sum('total')],
            'form' => $this->form($request, $branches),
        ]);
    }

    /** صفحة «متابعة الطلبات» (TAS-3941): اللوحة الحية وحدها بكامل الصفحة، تصلح لشاشة معلقة في المطعم */
    public function tracking(Request $request): View
    {
        abort_if($this->branches($request)->isEmpty(), 404);

        return view('menu-orders.tracking');
    }

    /** لوحة المتابعة (TAS-3935): الطلبات الحية بمراحلها، يحدّثها السكربت كل بضع ثوانٍ */
    public function board(Request $request): JsonResponse
    {
        $branches = $this->branches($request);
        abort_if($branches->isEmpty(), 404);

        return response()->json(['now' => now()->toIso8601String()] + \App\Services\OrderBoard::build($branches));
    }

    /** بيانات «طلب جديد»: الفروع بأنواع طلبها وطاولاتها، والأصناف، والعملاء */
    private function form(Request $request, Collection $branches): array
    {
        $est = $request->user()->establishment_id;
        $busy = RestaurantOrder::whereIn('branch_id', $branches->pluck('id'))->where('status', 'open')->whereNotNull('dining_table_id')->pluck('dining_table_id')->all();

        return [
            'branches' => $branches->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name, 'services' => collect(RestaurantOrders::services($b))->map(fn ($s) => ['key' => $s, 'name' => __(RestaurantOrder::serviceName($s))])->values(),
                'tables' => DiningTable::where(['branch_id' => $b->id, 'is_active' => true])->orderBy('id')->get(['id', 'name', 'open_seating'])->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'busy' => ! $t->open_seating && in_array($t->id, $busy, true)])->values()])->values(),
            'products' => Product::with('units')->where('establishment_id', $est)->where('is_active', true)->where('is_sellable', true)->where('has_variants', false)
                ->where('track_serials', false)->where('track_batches', false)->orderBy('name')->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->label(), 'sku' => $p->sku, 'barcode' => $p->barcode ?? null, 'price' => (float) $p->price, 'unit' => Product::unitLabel($p->unit),
                    'units' => $p->units->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'factor' => (float) $x->factor])->values()])->values(),
            'parties' => Party::where('establishment_id', $est)->where('is_customer', true)->orderBy('name')->get(['id', 'name', 'phone']),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $branches = $this->branches($request);
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::in($branches->pluck('id')->all())],
            'service' => ['required', Rule::in(array_keys(RestaurantOrder::SERVICES))],
            'table_id' => ['nullable', 'integer'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:500'],
            'party_id' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:300', 'required_if:service,delivery'],
            'time' => ['nullable', 'string', 'max:40'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'max:100'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:10000'],
            'items.*.note' => ['nullable', 'string', 'max:200'],
        ]);
        [$order] = $this->desk->place($request->user(), $branches->firstWhere('id', (int) $data['branch_id']), $data);

        return redirect()->route('menu-orders.index', ['tab' => 'open'])->with('status', $order->held
            ? __('حُفظ الطلب رقم :n، ويصل المطبخ بعد الدفع.', ['n' => $order->number]) : __('أُرسل الطلب رقم :n إلى المطبخ.', ['n' => $order->number]));
    }

    private function authorizeOrder(Request $request, int $branchId): Branch
    {
        return $this->branches($request)->firstWhere('id', $branchId) ?? abort(403);
    }

    /** قبول طلب المنيو أو رفضه من الصفحة (الصندوق: صندوق القناة لفرع بلا محل، وإلا صندوق الفرع) */
    public function request(Request $request, TableRequest $tableRequest, string $action, TableRequests $service): RedirectResponse
    {
        $branch = $this->authorizeOrder($request, (int) $tableRequest->branch_id);
        $register = MenuOrdersDesk::register($branch);
        if ($action === 'accept') {
            [$order] = $service->accept($tableRequest, $request->user(), $register);

            return back()->with('status', $order ? __('قُبل الطلب رقم :n.', ['n' => $order->number]) : __('تم.'));
        }
        $service->reject($tableRequest, $request->user(), $register, $this->reason($request, __('سبب الرفض')));

        return back()->with('status', __('رُفض الطلب.'));
    }

    /** الإجراء التالي للطلب المفتوح: تسليم المدفوع مسبقًا، أو التحصيل في فرع بلا محل، أو الإلغاء */
    public function action(Request $request, RestaurantOrder $order, string $action, RestaurantOrders $orders): RedirectResponse
    {
        $this->authorizeOrder($request, (int) $order->branch_id);
        $user = $request->user();
        if ($action === 'deliver') {
            $orders->deliver($order, $user);
        } elseif ($action === 'complete') {
            $d = $request->validate(['method' => ['required', 'in:cash,transfer'], 'financial_account_id' => ['nullable', 'integer', 'required_if:method,transfer',
                Rule::exists('financial_accounts', 'id')->where('establishment_id', $user->establishment_id)->where('type', 'bank')], 'reference' => ['nullable', 'string', 'max:60', 'required_if:method,transfer']]);
            $this->desk->complete($order, $user, $d['method'], isset($d['financial_account_id']) ? (int) $d['financial_account_id'] : null, $d['reference'] ?? null);
        } else {
            abort_unless(! $order->tickets()->exists() || $user->can('approve'), 403, __('إلغاء طلب وصل المطبخ يحتاج صلاحية الاعتماد.'));
            $orders->cancel($order, $user, null, $this->reason($request, __('سبب الإلغاء')));
        }

        return back()->with('status', __('الطلب رقم :n', ['n' => $order->number]).': '.['deliver' => __('سُلّم وصدرت فاتورته.'), 'complete' => __('حُصّل وصدرت فاتورته.'), 'cancel' => __('أُلغي.')][$action]);
    }

    /** الخط الزمني للطلب (TAS-3928) */
    public function timeline(Request $request, RestaurantOrder $order): JsonResponse
    {
        $this->authorizeOrder($request, (int) $order->branch_id);

        return response()->json(['title' => __('الطلب رقم :n', ['n' => $order->number]), 'rows' => OrderTimeline::restaurant($order)]);
    }

    /** الحسابات البنكية لتحصيل التحويل في فرع بلا محل */
    public static function banks(int $establishmentId): Collection
    {
        return FinancialAccount::where('establishment_id', $establishmentId)->where('is_active', true)->where('type', 'bank')->get(['id', 'name']);
    }

    /** سبب الرفض أو الإلغاء: أحد الخيارات، أو «سبب آخر» (__other) بنص يكتبه الموظف */
    private function reason(Request $request, string $label): string
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:200'], 'reason_other' => ['required_if:reason,__other', 'nullable', 'string', 'max:200']], [], ['reason' => $label, 'reason_other' => $label]);

        return $d['reason'] === '__other' ? trim((string) $d['reason_other']) : $d['reason'];
    }
}
