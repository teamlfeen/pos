<?php

namespace App\Http\Controllers;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Location;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Models\PurchaseRequest;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseRequestService;
use App\Support\SalesPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** طلبات الشراء الداخلية: الموظف يطلب (request-purchase)، ومسؤول المشتريات (purchase) يعتمد/يرفض ويحوّل لأمر شراء */
class PurchaseRequestController extends Controller
{
    public const TABS = ['pending' => 'بانتظار الاعتماد', 'approved' => 'معتمدة', 'ordered' => 'تم طلبها', 'received' => 'وصلت', 'customer' => 'طلبات العملاء', 'rejected' => 'مرفوضة', 'all' => 'الكل'];

    public function __construct(private readonly PurchaseRequestService $service) {}

    public function index(Request $request): View
    {
        $u = $request->user();
        abort_unless($u->can('request-purchase') || $u->can('purchase'), 403);
        $base = PurchaseRequest::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds())
            ->when(! $u->can('purchase'), fn ($q) => $q->where('requested_by', $u->id));
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : ($u->can('purchase') ? 'pending' : 'all');

        return view('purchase-requests.index', [
            'tab' => $tab,
            'counts' => (clone $base)->groupBy('status')->selectRaw('status, COUNT(*) c')->pluck('c', 'status'),
            'customers' => (clone $base)->where('reason', 'customer')->count(),
            'waiting' => (clone $base)->where('reason', 'customer')->where('status', 'received')->count(),
            'urgent' => (clone $base)->where('status', 'pending')->where('priority', 'urgent')->count(),
            'requests' => (clone $base)->with('items.product:id,public_id,name', 'location.branch', 'requester:id,public_id,name', 'purchaseOrder:id,public_id,number')
                ->when($tab === 'customer', fn ($q) => $q->where('reason', 'customer'))
                ->when(! in_array($tab, ['all', 'customer'], true), fn ($q) => $q->where('status', $tab))
                ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where('number', 'like', "%{$v}%"))
                ->orderByRaw("CASE WHEN status = 'pending' AND priority = 'urgent' THEN 0 ELSE 1 END")->latest('id')->paginate(20)->withQueryString(),
            'reviewer' => $u->can('purchase'),
        ]);
    }

    public function create(Request $request): View
    {
        $u = $request->user();
        abort_unless($u->can('request-purchase'), 403);
        $locations = Location::with('branch')->whereIn('branch_id', $u->branchIds())->where('is_active', true)->get();
        $loc = $locations->firstWhere('id', $request->integer('location')) ?? $locations->firstWhere('id', $request->integer('low')) ?? $locations->first();
        $rows = $request->filled('low') && $loc ? array_map(fn ($s) => ['product_id' => $s['product_id'], 'quantity' => $s['quantity']], PurchaseOrderService::suggestions($loc->id)) : [];
        $stock = $loc ? DB::table('stock_levels')->where('location_id', $loc->id)->get(['product_id', 'quantity', 'reorder_level'])->keyBy('product_id') : collect();

        return view('purchase-requests.create', [
            'locations' => $locations, 'location' => $loc, 'rows' => old('items', $rows),
            'products' => Product::with('units')->where('establishment_id', $u->establishment_id)->where('type', 'stock')->where('is_active', true)->where('is_purchasable', true)->orderBy('name')->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'unit' => Product::unitLabel($p->unit), 'stock' => (float) ($stock[$p->id]->quantity ?? 0),
                    'reorder' => (float) ($stock[$p->id]->reorder_level ?? 0),
                    'units' => $p->units->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'factor' => (float) $x->factor, 'default' => $x->is_default_purchase])->values()])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('request-purchase'), 403);
        $req = $this->service->submit($this->validated($request), $request->user());

        return redirect()->route('purchase-requests.show', $req)->with('status', __('تم إرسال طلب الشراء :number لمسؤول المشتريات.', ['number' => $req->number]));
    }

    public function show(Request $request, PurchaseRequest $purchaseRequest): View
    {
        $this->own($request, $purchaseRequest);
        $purchaseRequest->load('items.product', 'location.branch', 'requester:id,public_id,name', 'reviewer:id,public_id,name', 'purchaseOrder', 'party:id,public_id,name', 'register:id,public_id,name', 'transferRequest.fromLocation.branch');

        $reviewer = $request->user()->can('purchase');

        return view('purchase-requests.show', [
            'req' => $purchaseRequest,
            // مواقع أخرى تكفي كمياتها الطلب (لـ«طلب من فرع»)، وعربون العميل
            'sources' => $reviewer && in_array($purchaseRequest->status, ['pending', 'approved'], true) ? $this->service->sources($purchaseRequest) : collect(),
            'deposits' => $purchaseRequest->forCustomer() ? $purchaseRequest->deposits()->get() : collect(),
            // عربون الطلب المسبق جزء منه، فلا يحتاج إضافة «العربون» (خصمه في نقطة البيع لا يحتاجها أيضًا)
            'canDeposit' => $canDeposit = $purchaseRequest->forCustomer() && $purchaseRequest->party_id && ! in_array($purchaseRequest->status, ['delivered', 'rejected', 'cancelled'], true)
                && ($request->user()->can('sell') || $request->user()->can('manage-cash')),
            'payRegisters' => $canDeposit ? CashRegister::with('branch', 'openSession')->forUser($request->user())->where('is_active', true)->get() : collect(),
            'terminals' => $canDeposit ? PaymentTerminal::whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->orderBy('name')->get() : collect(),
            'accounts' => $canDeposit ? FinancialAccount::where('establishment_id', $request->user()->establishment_id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')->get() : collect(),
            'stock' => DB::table('stock_levels')->where('location_id', $purchaseRequest->location_id)->pluck('quantity', 'product_id'),
            'reviewer' => $request->user()->can('purchase'),
            // طلبات معتمدة أخرى لنفس الموقع تنجمع معه في أمر واحد
            'siblings' => $purchaseRequest->status === 'approved' ? PurchaseRequest::where('location_id', $purchaseRequest->location_id)->where('status', 'approved')
                ->where('id', '!=', $purchaseRequest->id)->get(['id', 'public_id', 'number']) : collect(),
        ]);
    }

    public function approve(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $this->own($request, $purchaseRequest, true);
        $d = $request->validate(['quantities' => ['nullable', 'array'], 'quantities.*' => ['nullable', 'numeric', 'min:0'], 'review_note' => ['nullable', 'string', 'max:500']]);
        $this->service->approve($purchaseRequest, $request->user(), $d['quantities'] ?? [], $d['review_note'] ?? null);

        return back()->with('status', __('تم اعتماد الطلب :number.', ['number' => $purchaseRequest->number]));
    }

    public function reject(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $this->own($request, $purchaseRequest, true);
        $d = $request->validate(['review_note' => ['required', 'string', 'max:500']], [], ['review_note' => __('سبب الرفض')]);
        $this->service->reject($purchaseRequest, $request->user(), $d['review_note']);

        return back()->with('status', __('تم رفض الطلب :number.', ['number' => $purchaseRequest->number]));
    }

    public function cancel(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $this->own($request, $purchaseRequest);
        $this->service->cancel($purchaseRequest, $request->user());

        return back()->with('status', __('تم إلغاء الطلب :number.', ['number' => $purchaseRequest->number]));
    }

    /**
     * الطلب المسبق من نقطة البيع (TAS-3661): صنف غير متوفر يطلبه الكاشير لعميل أو لتغذية المستودع،
     * إلى موقع الصندوق، فيصل مسؤول المشتريات طلب شراء داخليًا كغيره.
     */
    public function pos(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless($u->can('request-purchase'), 403, __('ليست لديك صلاحية طلبات الشراء.'));
        $d = $request->validate([
            'register' => ['required', 'integer'],
            'product_id' => ['required', 'integer'],
            'unit_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'numeric', 'min:0.001', 'max:1000000'],
            'reason' => ['required', 'in:customer,restock'],
            'party_id' => ['nullable', 'integer'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:20'],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['quantity' => __('الكمية'), 'needed_by' => __('مطلوب قبل')]);
        $register = CashRegister::forUser($u)->find($d['register']) ?? abort(404);
        abort_unless($register->location_id, 422, __('لا يوجد موقع مخزني لهذا الصندوق.'));
        $req = $this->service->submit([
            'location_id' => $register->location_id, 'cash_register_id' => $register->id,
            'items' => [['product_id' => $d['product_id'], 'unit_id' => $d['unit_id'] ?? null, 'quantity' => $d['quantity']]],
            'route' => SalesPolicy::for($u->establishment)['preorder']['route'],
        ] + Arr::only($d, ['reason', 'party_id', 'customer_name', 'customer_phone', 'needed_by', 'notes']), $u, 'pos');
        $req->load('transferRequest.fromLocation.branch');
        $from = $req->transferRequest ? __('طُلب من «:location».', ['location' => $req->transferRequest->fromLocation->branch->name.' — '.$req->transferRequest->fromLocation->name]) : __('أُرسل إلى مسؤول المشتريات.');

        return response()->json(['number' => $req->number, 'url' => route('purchase-requests.show', $req), 'slip' => route('purchase-requests.slip', $req),
            'customer' => $req->forCustomer(),
            'message' => ($req->forCustomer()
                ? __('سُجّل الطلب المسبق :number للعميل :name، وسيُبلَّغ عند وصول الصنف.', ['number' => $req->number, 'name' => $req->customer_name])
                : __('سُجّل الطلب المسبق :number لتغذية المستودع.', ['number' => $req->number])).' '.$from], 201);
    }

    /** مسؤول المشتريات يوفّره من فرع فيه الكمية بطلب تحويل */
    public function toBranch(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $this->own($request, $purchaseRequest, true);
        $d = $request->validate(['from_location_id' => ['required', 'integer']]);
        $r = $this->service->toBranch($purchaseRequest, (int) $d['from_location_id'], $request->user());

        return back()->with('status', __('أُرسل طلب التحويل :number إلى الفرع.', ['number' => $r->transferRequest->number]));
    }

    /** إيصال الطلب المسبق للعميل: رقم الطلب والصنف (يعطيه الكاشير للعميل، ولا يقبض منه شيئًا) */
    public function slip(Request $request, PurchaseRequest $purchaseRequest): View
    {
        $this->own($request, $purchaseRequest, sell: true);

        return view('purchase-requests.slip', ['req' => $purchaseRequest->load('items.product', 'branch', 'location'), 'est' => $request->user()->establishment]);
    }

    public function arrived(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $this->own($request, $purchaseRequest, true);
        $this->service->arrived($purchaseRequest, $request->user());

        return back()->with('status', $purchaseRequest->forCustomer()
            ? __('سُجّل وصول الطلب :number، وأُبلغ العميل.', ['number' => $purchaseRequest->number])
            : __('سُجّل وصول الطلب :number.', ['number' => $purchaseRequest->number]));
    }

    public function delivered(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $this->own($request, $purchaseRequest, sell: true);
        $this->service->delivered($purchaseRequest, $request->user());

        return back()->with('status', __('سُلّم الطلب :number للعميل.', ['number' => $purchaseRequest->number]));
    }

    /** إعادة إبلاغ العميل (لم تصله الرسالة، أو تأخر في الاستلام) */
    public function notify(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $this->own($request, $purchaseRequest, sell: true);
        abort_unless($purchaseRequest->forCustomer() && $purchaseRequest->status === 'received', 422);
        $channel = $this->service->notifyCustomer($purchaseRequest);

        return back()->with($channel === 'failed' ? 'error' : 'status', $channel === 'failed'
            ? __('تعذّر إرسال الرسالة. تحقق من رصيد الرسائل أو اتصل بالعميل.')
            : __('أُبلغ العميل بوصول طلبه.'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'location_id' => ['required', 'integer'],
            'priority' => ['nullable', 'in:normal,urgent'],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'items.*.note' => ['nullable', 'string', 'max:300'],
        ], ['items.required' => __('أضف صنفًا واحدًا على الأقل.')], ['needed_by' => __('مطلوب قبل')]);
    }

    /** $sell: التسليم للعميل وإبلاغه يقوم به أي بائع في الفرع، لا الطالب وحده */
    private function own(Request $request, PurchaseRequest $r, bool $review = false, bool $sell = false): void
    {
        $u = $request->user();
        abort_unless($r->establishment_id === $u->establishment_id && $u->canAccessBranch($r->branch_id), 404);
        abort_unless($u->can('purchase') || (! $review && $r->requested_by === $u->id) || ($sell && $u->can('sell')), 403);
    }
}
