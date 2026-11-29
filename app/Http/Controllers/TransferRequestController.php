<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\TransferRequest;
use App\Models\User;
use App\Services\TransferRequestService;
use App\Support\Barcode;
use App\Support\InvoicePdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** طلبات تحويل المخزون: يطلب الموظف لموقع فرعه من أي موقع، وأمين مخزون فرع المصدر (stock) يصرف أو يرفض */
class TransferRequestController extends Controller
{
    public const TABS = ['pending' => 'بانتظار الصرف', 'sent' => 'في الطريق', 'received' => 'مستلمة', 'rejected' => 'مرفوضة', 'all' => 'الكل'];

    public function __construct(private readonly TransferRequestService $service) {}

    public static function canRequest(User $u): bool
    {
        return $u->can('request-purchase') || $u->can('stock');
    }

    /** الطلبات اللي يشوفها: أمين المخزون = الصادرة من فروعه والواردة لها، والموظف = طلباته */
    public static function visible(User $u)
    {
        $branches = $u->branchIds();

        return TransferRequest::where('establishment_id', $u->establishment_id)
            ->where(fn ($q) => $u->can('stock')
                ? $q->whereIn('from_branch_id', $branches)->orWhereIn('to_branch_id', $branches)->orWhere('requested_by', $u->id)
                : $q->where('requested_by', $u->id));
    }

    public function index(Request $request): View
    {
        $u = $request->user();
        abort_unless(self::canRequest($u), 403);
        $base = self::visible($u);
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'pending';

        return view('transfer-requests.index', [
            'tab' => $tab,
            'counts' => (clone $base)->groupBy('status')->selectRaw('status, COUNT(*) c')->pluck('c', 'status'),
            'toDispatch' => $u->can('stock') ? (clone $base)->where('status', 'pending')->whereIn('from_branch_id', $u->branchIds())->count() : 0,
            'urgent' => (clone $base)->where('status', 'pending')->where('priority', 'urgent')->count(),
            'requests' => (clone $base)->with('items.product:id,public_id,name,unit', 'fromLocation.branch', 'toLocation.branch', 'requester:id,public_id,name', 'transfer:id,public_id,number')
                ->when($tab !== 'all', fn ($q) => $q->where('status', $tab))
                ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where('number', 'like', "%{$v}%"))
                ->orderByRaw("CASE WHEN status = 'pending' AND priority = 'urgent' THEN 0 ELSE 1 END")->latest('id')->paginate(20)->withQueryString(),
            'myBranches' => $u->branchIds(),
        ]);
    }

    public function create(Request $request): View
    {
        $u = $request->user();
        abort_unless(self::canRequest($u), 403);
        $all = Location::with('branch')->whereHas('branch', fn ($q) => $q->where('establishment_id', $u->establishment_id))->where('is_active', true)->orderBy('branch_id')->get();
        $mine = $all->whereIn('branch_id', $u->branchIds())->values();
        $to = $mine->firstWhere('id', $request->integer('to')) ?? $mine->first();
        // المصدر الافتراضي: أول موقع مختلف بفرع آخر (أو مستودع)
        $from = $all->firstWhere('id', $request->integer('from')) ?? $all->first(fn ($l) => $l->id !== $to?->id && $l->type === 'warehouse') ?? $all->first(fn ($l) => $l->id !== $to?->id);
        $levels = fn ($loc) => $loc ? DB::table('stock_levels')->where('location_id', $loc->id)->pluck('quantity', 'product_id') : collect();
        [$src, $dst] = [$levels($from), $levels($to)];

        return view('transfer-requests.create', [
            'mine' => $mine, 'all' => $all, 'to' => $to, 'from' => $from, 'rows' => old('items', []),
            'products' => Product::where('establishment_id', $u->establishment_id)->where('type', 'stock')->where('is_active', true)->orderBy('name')->get(['id', 'public_id', 'name', 'sku', 'unit'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'unit' => Product::unitLabel($p->unit), 'src' => (float) ($src[$p->id] ?? 0), 'dst' => (float) ($dst[$p->id] ?? 0)])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(self::canRequest($request->user()), 403);
        $req = $this->service->submit($this->validated($request), $request->user());

        return redirect()->route('transfer-requests.show', $req)->with('status', __('تم إرسال طلب التحويل :number — بانتظار صرفه من :location.', ['number' => $req->number, 'location' => $req->fromLocation->name]));
    }

    public function show(Request $request, TransferRequest $transferRequest): View
    {
        $this->own($request, $transferRequest);
        $r = $transferRequest->load('items.product', 'fromLocation.branch', 'toLocation.branch', 'requester:id,public_id,name', 'reviewer:id,public_id,name', 'transfer');

        return view('transfer-requests.show', [
            'req' => $r,
            'src' => DB::table('stock_levels')->where('location_id', $r->from_location_id)->pluck('quantity', 'product_id'),
            'dst' => DB::table('stock_levels')->where('location_id', $r->to_location_id)->pluck('quantity', 'product_id'),
            'dispatcher' => $this->isDispatcher($request->user(), $r),
            'receiver' => $request->user()->can('stock') && $request->user()->canAccessBranch($r->to_branch_id),
        ]);
    }

    public function dispatch(Request $request, TransferRequest $transferRequest): RedirectResponse
    {
        $this->own($request, $transferRequest);
        abort_unless($this->isDispatcher($request->user(), $transferRequest), 403);
        $d = $request->validate(['quantities' => ['nullable', 'array'], 'quantities.*' => ['nullable', 'numeric', 'min:0'], 'review_note' => ['nullable', 'string', 'max:500']]);
        $t = $this->service->dispatch($transferRequest, $request->user(), $d['quantities'] ?? [], $d['review_note'] ?? null);

        return back()->with('status', __('تم صرف الطلب بالتحويل :number — خرجت الكميات من :location وتنتظر الاستلام.', ['number' => $t->number, 'location' => $transferRequest->fromLocation->name]));
    }

    public function reject(Request $request, TransferRequest $transferRequest): RedirectResponse
    {
        $this->own($request, $transferRequest);
        abort_unless($this->isDispatcher($request->user(), $transferRequest), 403);
        $d = $request->validate(['review_note' => ['required', 'string', 'max:500']], [], ['review_note' => __('سبب الرفض')]);
        $this->service->reject($transferRequest, $request->user(), $d['review_note']);

        return back()->with('status', __('تم رفض الطلب :number.', ['number' => $transferRequest->number]));
    }

    public function cancel(Request $request, TransferRequest $transferRequest): RedirectResponse
    {
        $this->own($request, $transferRequest);
        abort_unless($transferRequest->requested_by === $request->user()->id || $request->user()->can('stock'), 403);
        $this->service->cancel($transferRequest, $request->user());

        return back()->with('status', __('تم إلغاء الطلب :number.', ['number' => $transferRequest->number]));
    }

    /** سند طلب التحويل A4: قائمة تجهيز للمصدر قبل الصرف، وسند تسليم/استلام بعده */
    public function print(Request $request, TransferRequest $transferRequest): View
    {
        $this->own($request, $transferRequest);

        return view('transfer-requests.a4', $this->docData($transferRequest) + ['pdfUrl' => route('transfer-requests.pdf', $transferRequest), 'backUrl' => route('transfer-requests.show', $transferRequest)]);
    }

    public function pdf(Request $request, TransferRequest $transferRequest): Response
    {
        $this->own($request, $transferRequest);

        return response(InvoicePdf::fromHtml(view('transfer-requests.a4', $this->docData($transferRequest, true))->render(), __('طلب تحويل :number', ['number' => $transferRequest->number])), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$transferRequest->number.'.pdf"',
        ]);
    }

    private function docData(TransferRequest $r, bool $forPdf = false): array
    {
        $r->loadMissing('items.product:id,public_id,name,sku,unit', 'fromLocation.branch.establishment', 'toLocation.branch', 'requester:id,public_id,name', 'reviewer:id,public_id,name', 'transfer');
        $t = $r->transfer;

        return [
            'req' => $r, 'est' => $r->fromLocation->branch->establishment, 'forPdf' => $forPdf,
            'src' => DB::table('stock_levels')->where('location_id', $r->from_location_id)->pluck('quantity', 'product_id'),
            // المستلم والمرفوض من بنود التحويل بعد استلامه
            'got' => $t && $t->status === 'received' ? collect($t->items)->keyBy('product_id') : collect(),
            'receivedBy' => $t?->receiver?->name,
            'transfer' => $t, 'reasons' => StockTransfer::REJECT_REASONS,
            'qr' => Barcode::qrDataUri(route('transfer-requests.show', $r), 150),
            'code' => Barcode::code128DataUri($r->number, 40),
        ];
    }

    private function isDispatcher(User $u, TransferRequest $r): bool
    {
        return $u->can('stock') && $u->canAccessBranch($r->from_branch_id);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'from_location_id' => ['required', 'integer'],
            'to_location_id' => ['required', 'integer'],
            'priority' => ['nullable', 'in:normal,urgent'],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'items.*.note' => ['nullable', 'string', 'max:300'],
        ], ['items.required' => __('أضف صنفًا واحدًا على الأقل.')], ['needed_by' => __('مطلوب قبل')]);
    }

    private function own(Request $request, TransferRequest $r): void
    {
        abort_unless(self::visible($request->user())->whereKey($r->id)->exists(), 404);
    }
}
