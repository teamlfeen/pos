<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TransferRequestController as Web;
use App\Models\Location;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\StockTransfer;
use App\Models\TransferRequest;
use App\Services\StockTransferService;
use App\Services\TransferRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** طلب تحويل مخزون من التطبيق: الموظف يطلب لموقع فرعه من أي موقع ويتابعه، وأمين المخزون يصرف الصادر من فروعه أو يرفضه ويستلم الوارد لها */
class TransferRequestController extends Controller
{
    public function __construct(private readonly TransferRequestService $service) {}

    /** to = مواقع فروعي (الاستلام)، from = كل مواقع المنشأة */
    public function locations(Request $request): JsonResponse
    {
        $this->authorizeRequests($request);
        $u = $request->user();
        $all = Location::with('branch:id,public_id,name,code')->whereHas('branch', fn ($q) => $q->where('establishment_id', $u->establishment_id))->where('is_active', true)->orderBy('branch_id')->get();
        $map = fn ($l) => ['id' => $l->id, 'name' => $l->name, 'type' => $l->type, 'branch' => $l->branch->name, 'branch_id' => $l->branch_id];

        return response()->json(['to' => $all->whereIn('branch_id', $u->branchIds())->map($map)->values(), 'from' => $all->map($map)->values()]);
    }

    /** بحث أصناف مع رصيدها عند المصدر والوجهة */
    public function products(Request $request): JsonResponse
    {
        $this->authorizeRequests($request);
        $d = $request->validate(['from' => ['required', 'integer'], 'to' => ['required', 'integer'], 'q' => ['nullable', 'string', 'max:100']]);
        $u = $request->user();
        $q = trim((string) ($d['q'] ?? ''));
        $products = Product::where('establishment_id', $u->establishment_id)->where('type', 'stock')->where('is_active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('sku', $q)->orWhereHas('barcodes', fn ($b) => $b->where('barcode', $q))))
            ->orderBy('name')->limit(30)->get(['id', 'name', 'sku', 'unit']);
        $lv = fn ($loc) => DB::table('stock_levels')->where('location_id', $loc)->whereIn('product_id', $products->pluck('id'))->pluck('quantity', 'product_id');
        [$src, $dst] = [$lv($d['from']), $lv($d['to'])];

        return response()->json(['data' => $products->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'unit' => Product::unitLabel($p->unit),
            'src' => (float) ($src[$p->id] ?? 0), 'dst' => (float) ($dst[$p->id] ?? 0)])->values()]);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeRequests($request);
        // أمين المخزون يشوف طلبات فروعه (عشان يستلم الوارد ويصرف الصادر)، والموظف طلباته — box=to_dispatch = المعلّق المطلوب منه صرفه
        $u = $request->user();
        $toDispatch = fn () => Web::visible($u)->where('status', 'pending')->whereIn('from_branch_id', $u->can('stock') ? $u->branchIds() : [0]);
        $page = ($request->query('box') === 'to_dispatch' ? $toDispatch() : Web::visible($u))->with($this->with())
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->orderByRaw("CASE WHEN status = 'pending' AND priority = 'urgent' THEN 0 ELSE 1 END")->latest('id')->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($r) => $this->payload($r, $request))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
                'can_dispatch' => $u->can('stock'), 'to_dispatch' => $u->can('stock') ? $toDispatch()->count() : 0],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeRequests($request);
        $d = $request->validate([
            'from_location_id' => ['required', 'integer'], 'to_location_id' => ['required', 'integer'],
            'priority' => ['nullable', 'in:normal,urgent'], 'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['required', 'integer'], 'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'items.*.note' => ['nullable', 'string', 'max:300'],
        ]);
        $req = $this->service->submit($d, $request->user(), 'app');

        return response()->json(['data' => $this->payload($req->load($this->with()), $request)], 201);
    }

    public function show(Request $request, TransferRequest $transferRequest): JsonResponse
    {
        $this->own($request, $transferRequest);

        return response()->json(['data' => $this->payload($transferRequest->load($this->with()), $request)]);
    }

    public function cancel(Request $request, TransferRequest $transferRequest): JsonResponse
    {
        $this->own($request, $transferRequest);
        abort_unless($transferRequest->requested_by === $request->user()->id || $request->user()->can('stock'), 403);
        $this->service->cancel($transferRequest, $request->user());

        return response()->json(['data' => $this->payload($transferRequest->fresh()->load($this->with()), $request)]);
    }

    /** صرف (أمين مخزون فرع المصدر): quantities [item_id => الكمية المصروفة] (الفاضي = المطلوب) → تحويل مُرسل */
    public function dispatch(Request $request, TransferRequest $transferRequest): JsonResponse
    {
        $this->own($request, $transferRequest);
        abort_unless($this->canDispatch($request, $transferRequest), 403, __('الصرف لأمين مخزون فرع المصدر.'));
        $d = $request->validate(['quantities' => ['nullable', 'array'], 'quantities.*' => ['nullable', 'numeric', 'min:0', 'max:1000000'], 'review_note' => ['nullable', 'string', 'max:500'],
            'serials' => ['nullable', 'array'], 'serials.*' => ['array', 'max:1000'], 'serials.*.*' => ['string', 'max:60']]);
        $this->service->dispatch($transferRequest, $request->user(), $d['quantities'] ?? [], $d['review_note'] ?? null, $d['serials'] ?? []);

        return response()->json(['data' => $this->payload($transferRequest->fresh()->load($this->with()), $request)]);
    }

    public function reject(Request $request, TransferRequest $transferRequest): JsonResponse
    {
        $this->own($request, $transferRequest);
        abort_unless($this->canDispatch($request, $transferRequest), 403, __('الرفض لأمين مخزون فرع المصدر.'));
        $d = $request->validate(['review_note' => ['required', 'string', 'max:500']], [], ['review_note' => __('سبب الرفض')]);
        $this->service->reject($transferRequest, $request->user(), $d['review_note']);

        return response()->json(['data' => $this->payload($transferRequest->fresh()->load($this->with()), $request)]);
    }

    /**
     * استلام (أمين مخزون فرع الوجهة): lines [product_id => الكمية المستلمة] أو [product_id => {received, rejected, reason, action, note}]
     * (الفاضي = كامل المرسل). المرفوض يحتاج سبب من REJECT_REASONS ويرجع للمصدر أو يُتلف، والعجز يحتاج notes أو note الصنف.
     */
    public function receive(Request $request, TransferRequest $transferRequest, StockTransferService $transfers): JsonResponse
    {
        $this->own($request, $transferRequest);
        abort_unless($this->canReceive($request, $transferRequest), 403, __('الاستلام لأمين مخزون فرع الوجهة.'));
        $d = $request->validate([
            'lines' => ['nullable', 'array'],
            'lines.*' => [fn ($a, $v, $fail) => is_array($v) || $v === null || $v === '' || (is_numeric($v) && $v >= 0) ? null : $fail(__('الكمية المستلمة غير صحيحة.'))],
            'lines.*.received' => ['nullable', 'numeric', 'min:0'], 'lines.*.rejected' => ['nullable', 'numeric', 'min:0'],
            'lines.*.reason' => ['nullable', Rule::in(array_keys(StockTransfer::REJECT_REASONS))], 'lines.*.action' => ['nullable', Rule::in(array_keys(StockTransfer::REJECT_ACTIONS))],
            'lines.*.note' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $lines = array_filter($request->input('lines', []), fn ($v) => $v !== null && $v !== '');
        $transfers->receive($transferRequest->transfer, $lines, $d['notes'] ?? null, $request->user());

        return response()->json(['data' => $this->payload($transferRequest->fresh()->load($this->with()), $request)]);
    }

    private function with(): array
    {
        return ['items.product:id,public_id,name,unit,track_serials', 'fromLocation.branch', 'toLocation.branch', 'requester:id,public_id,name', 'reviewer:id,public_id,name', 'transfer'];
    }

    private function canDispatch(Request $request, TransferRequest $r): bool
    {
        return $r->status === 'pending' && $request->user()->can('stock') && $request->user()->canAccessBranch($r->from_branch_id);
    }

    private function canReceive(Request $request, TransferRequest $r): bool
    {
        return $r->status === 'sent' && $r->transfer?->status === 'sent' && $request->user()->can('stock') && $request->user()->canAccessBranch($r->to_branch_id);
    }

    private function payload(TransferRequest $r, Request $request): array
    {
        $src = DB::table('stock_levels')->where('location_id', $r->from_location_id)->pluck('quantity', 'product_id');
        $dispatch = $this->canDispatch($request, $r);
        // القطع المتوفرة في المصدر للأصناف المتتبَّعة (لاختيارها عند الصرف)
        $sn = $dispatch && $r->status === 'pending' ? SerialNumber::where('location_id', $r->from_location_id)->where('status', 'in_stock')
            ->whereIn('product_id', $r->items->filter(fn ($i) => $i->product->track_serials)->pluck('product_id'))
            ->orderBy('received_on')->orderBy('id')->get(['product_id', 'serial'])->groupBy('product_id') : collect();
        $loc = fn ($l) => ['id' => $l->id, 'name' => $l->name, 'branch' => $l->branch->name];

        return [
            'id' => $r->id, 'key' => $r->public_id, 'number' => $r->number, 'status' => $r->status, 'status_label' => TransferRequest::STATUSES[$r->status],
            'priority' => $r->priority, 'needed_by' => $r->needed_by?->toDateString(), 'notes' => $r->notes,
            'from' => $loc($r->fromLocation), 'to' => $loc($r->toLocation), 'created_at' => $r->created_at->toIso8601String(),
            'review' => $r->reviewed_at ? ['by' => $r->reviewer?->name, 'at' => $r->reviewed_at->toIso8601String(), 'note' => $r->review_note] : ($r->review_note ? ['note' => $r->review_note] : null),
            'transfer' => $r->transfer ? ['number' => $r->transfer->number, 'status' => $r->transfer->status, 'status_label' => StockTransfer::STATUSES[$r->transfer->status],
                'receipt_number' => $r->transfer->receipt_number] : null,
            'requester' => $r->requester?->name,
            'can_dispatch' => $dispatch,
            'can_receive' => $can = $this->canReceive($request, $r),
            'reject_reasons' => $can ? StockTransfer::REJECT_REASONS : null,
            'reject_actions' => $can ? StockTransfer::REJECT_ACTIONS : null,
            'items' => $r->items->map(fn ($i) => [
                'item_id' => $i->id, 'product_id' => $i->product_id, 'name' => $i->product->name, 'unit' => Product::unitLabel($i->product->unit),
                'quantity' => $i->quantity, 'sent_quantity' => $i->sent_quantity, 'note' => $i->note, 'src' => (float) ($src[$i->product_id] ?? 0),
                'track' => (bool) $i->product->track_serials,
                'sn' => $i->product->track_serials ? ($sn[$i->product_id] ?? collect())->pluck('serial')->values() : null,
                'serials' => $r->transfer ? (collect($r->transfer->items)->firstWhere('product_id', $i->product_id)['serials'] ?? null) : null,
            ])->values(),
        ];
    }

    private function authorizeRequests(Request $request): void
    {
        abort_unless(Web::canRequest($request->user()), 403, __('ليست لديك صلاحية طلبات التحويل.'));
    }

    private function own(Request $request, TransferRequest $r): void
    {
        abort_unless(Web::visible($request->user())->whereKey($r->id)->exists(), 404);
    }
}
