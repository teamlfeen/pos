<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Services\PurchaseOrderService;
use App\Services\PurchaseRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** طلب شراء داخلي من التطبيق: الموظف يطلب أصناف لموقع فرعه ويتابع الاعتماد وأمر الشراء */
class PurchaseRequestController extends Controller
{
    public function __construct(private readonly PurchaseRequestService $service) {}

    /** المواقع المتاحة للطلب + الأصناف تحت حد الطلب في كل موقع (للتعبئة السريعة) */
    public function locations(Request $request): JsonResponse
    {
        $this->authorizeRequests($request);
        $locations = Location::with('branch:id,public_id,name,code')->whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->get();

        return response()->json(['data' => $locations->map(fn ($l) => [
            'id' => $l->id, 'name' => $l->name, 'branch' => $l->branch->name,
            'low' => array_map(fn ($s) => ['product_id' => $s['product_id'], 'name' => $s['name'], 'stock' => $s['stock'], 'reorder' => $s['reorder'], 'quantity' => $s['quantity']],
                PurchaseOrderService::suggestions($l->id)),
        ])->values()]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeRequests($request);
        $page = PurchaseRequest::with('items.product:id,public_id,name', 'location.branch', 'purchaseOrder:id,public_id,number,status', 'reviewer:id,public_id,name')
            ->where('requested_by', $request->user()->id)
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->latest('id')->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($r) => $this->payload($r))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeRequests($request);
        $d = $request->validate([
            'location_id' => ['required', 'integer'],
            'priority' => ['nullable', 'in:normal,urgent'],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'items.*.note' => ['nullable', 'string', 'max:300'],
        ]);
        $req = $this->service->submit($d, $request->user(), 'app');

        return response()->json(['data' => $this->payload($req->load('items.product:id,public_id,name', 'location.branch', 'purchaseOrder', 'reviewer'))], 201);
    }

    public function show(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $this->own($request, $purchaseRequest);

        return response()->json(['data' => $this->payload($purchaseRequest->load('items.product:id,public_id,name', 'location.branch', 'purchaseOrder', 'reviewer'))]);
    }

    public function cancel(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $this->own($request, $purchaseRequest);
        $this->service->cancel($purchaseRequest, $request->user());

        return response()->json(['data' => $this->payload($purchaseRequest->fresh()->load('items.product:id,public_id,name', 'location.branch', 'purchaseOrder', 'reviewer'))]);
    }

    private function payload(PurchaseRequest $r): array
    {
        $stock = DB::table('stock_levels')->where('location_id', $r->location_id)->pluck('quantity', 'product_id');

        return [
            'id' => $r->id, 'key' => $r->public_id, 'number' => $r->number, 'status' => $r->status, 'status_label' => PurchaseRequest::STATUSES[$r->status],
            'priority' => $r->priority, 'needed_by' => $r->needed_by?->toDateString(), 'notes' => $r->notes,
            'reason' => $r->reason, 'customer' => $r->forCustomer() ? ['name' => $r->customer_name, 'phone' => $r->customer_phone, 'notified_at' => $r->customer_notified_at?->toIso8601String()] : null,
            'arrived_at' => $r->arrived_at?->toIso8601String(), 'delivered_at' => $r->delivered_at?->toIso8601String(),
            'location' => ['id' => $r->location_id, 'name' => $r->location->name, 'branch' => $r->location->branch->name],
            'created_at' => $r->created_at->toIso8601String(),
            'review' => $r->reviewed_at ? ['by' => $r->reviewer?->name, 'at' => $r->reviewed_at->toIso8601String(), 'note' => $r->review_note] : null,
            'purchase_order' => $r->purchaseOrder ? ['number' => $r->purchaseOrder->number, 'status' => $r->purchaseOrder->status,
                'status_label' => PurchaseOrder::STATUSES[$r->purchaseOrder->status]] : null,
            'items' => $r->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'name' => $i->product->name, 'unit_id' => $i->product_unit_id, 'unit' => $i->unit_name,
                'quantity' => $i->quantity, 'approved_quantity' => $i->approved_quantity, 'note' => $i->note,
                'stock' => round((float) ($stock[$i->product_id] ?? 0) / max(1, $i->unit_factor), 3),
            ])->values(),
        ];
    }

    private function authorizeRequests(Request $request): void
    {
        abort_unless($request->user()->can('request-purchase'), 403, __('ليست لديك صلاحية طلبات الشراء.'));
    }

    private function own(Request $request, PurchaseRequest $r): void
    {
        abort_unless($r->requested_by === $request->user()->id || ($request->user()->can('purchase') && $r->establishment_id === $request->user()->establishment_id), 403);
    }
}
