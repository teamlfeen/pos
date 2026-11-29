<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Models\PurchaseRequest;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** طلبات الشراء الداخلية: الموظف يطلب (request-purchase)، ومسؤول المشتريات (purchase) يعتمد/يرفض ويحوّل لأمر شراء */
class PurchaseRequestController extends Controller
{
    public const TABS = ['pending' => 'بانتظار الاعتماد', 'approved' => 'معتمدة', 'ordered' => 'تم طلبها', 'rejected' => 'مرفوضة', 'all' => 'الكل'];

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
            'urgent' => (clone $base)->where('status', 'pending')->where('priority', 'urgent')->count(),
            'requests' => (clone $base)->with('items.product:id,public_id,name', 'location.branch', 'requester:id,public_id,name', 'purchaseOrder:id,public_id,number')
                ->when($tab !== 'all', fn ($q) => $q->where('status', $tab))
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
        $purchaseRequest->load('items.product', 'location.branch', 'requester:id,public_id,name', 'reviewer:id,public_id,name', 'purchaseOrder');

        return view('purchase-requests.show', [
            'req' => $purchaseRequest,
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

    private function own(Request $request, PurchaseRequest $r, bool $review = false): void
    {
        $u = $request->user();
        abort_unless($r->establishment_id === $u->establishment_id && $u->canAccessBranch($r->branch_id), 404);
        abort_unless($u->can('purchase') || (! $review && $r->requested_by === $u->id), 403);
    }
}
