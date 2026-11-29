<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\StockTransfer;
use App\Services\StockTransferService;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockTransferController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('stock-transfer'), 403);
        $locations = Location::with('branch')->whereIn('branch_id', $user->branchIds())->where('is_active', true)->get();

        $range = DateRange::fromRequest($request);
        $ids = $locations->pluck('id');
        $filtered = StockTransfer::where('establishment_id', $user->establishment_id)
            ->where(fn ($q) => $q->whereIn('from_location_id', $ids)->orWhereIn('to_location_id', $ids))
            ->whereBetween('created_at', $range->between())
            ->when($request->integer('from_location'), fn ($q, $v) => $q->where('from_location_id', $v))
            ->when($request->integer('to_location'), fn ($q, $v) => $q->where('to_location_id', $v))
            ->when($request->integer('product'), fn ($q, $v) => $q->where(fn ($q) => $q->where('items', 'like', '%"product_id":'.$v.',%')->orWhere('items', 'like', '%"product_id":"'.$v.'"%')))
            ->when(in_array($request->query('status'), ['sent', 'received', 'cancelled'], true), fn ($q) => $q->where('status', $request->query('status')))
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%{$v}%")->orWhere('receipt_number', 'like', "%{$v}%")));
        $all = (clone $filtered)->with('fromLocation:id,public_id,branch_id', 'toLocation:id,public_id,branch_id')->get(['id', 'from_location_id', 'to_location_id', 'items', 'status']);
        // بانتظار الاستلام في فروعي (بغض النظر عن الفترة)
        $incoming = StockTransfer::where('establishment_id', $user->establishment_id)->where('status', 'sent')->whereIn('to_location_id', $ids)->count();

        return view('transfers', [
            'range' => $range,
            'stats' => [
                'count' => $all->count(),
                'incoming' => $incoming,
                'shortage' => $all->sum(fn ($t) => collect($t->items)->sum(fn ($i) => StockTransfer::shortage($i) + ($i['rejected_quantity'] ?? 0))),
                'units' => $all->sum(fn ($t) => collect($t->items)->sum('quantity')),
                'lines' => $all->sum(fn ($t) => count($t->items)),
                'inter' => $all->filter(fn ($t) => $t->fromLocation?->branch_id !== $t->toLocation?->branch_id)->count(),
            ],
            'transfers' => (clone $filtered)->with('fromLocation.branch', 'toLocation.branch', 'creator')->latest('id')->paginate(20)->withQueryString(),
            'locations' => $locations,
            'products' => Product::where('establishment_id', $user->establishment_id)->where('type', 'stock')->orderBy('name')->get(['id', 'public_id', 'name', 'sku', 'track_serials']),
            // القطع المتوفرة لكل صنف متتبَّع حسب الموقع (لاختيارها في التحويل)
            'serials' => SerialNumber::where('establishment_id', $user->establishment_id)->where('status', 'in_stock')->whereIn('location_id', $locations->pluck('id'))
                ->orderBy('received_on')->orderBy('id')->get(['product_id', 'location_id', 'serial'])
                ->groupBy('product_id')->map(fn ($g) => $g->groupBy('location_id')->map(fn ($l) => $l->pluck('serial')->values())),
        ]);
    }

    public function store(Request $request, StockTransferService $service): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('stock-transfer'), 403);
        $data = $request->validate([
            'from_location_id' => ['required', 'integer'],
            'to_location_id' => ['required', 'integer'],
            'items' => ['required', 'array'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.serials' => ['nullable', 'array', 'max:1000'],
            'items.*.serials.*' => ['string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
            'receive_now' => ['nullable', 'boolean'],
        ]);
        $allowed = Location::whereIn('branch_id', $user->branchIds())->pluck('id');
        abort_unless($allowed->contains((int) $data['from_location_id']), 403);
        $data['items'] = array_values(array_filter($data['items'], fn ($i) => ! empty($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0));
        // الاستلام الفوري لمن له صلاحية على الوجهة (مثلًا مستودع ↔ معرض نفس الفرع)
        $receiveNow = $request->boolean('receive_now') && $allowed->contains((int) $data['to_location_id']);
        $t = $service->transfer($data, $user, $receiveNow);

        return redirect()->route('transfers.show', $t)->with('status', $receiveNow
            ? __('تم التحويل والاستلام :number.', ['number' => $t->number])
            : __('تم إرسال التحويل :number؛ يخرج من المصدر الآن ويدخل الوجهة عند الاستلام.', ['number' => $t->number]));
    }

    public function show(Request $request, StockTransfer $transfer): View
    {
        $this->authorizeView($request, $transfer);
        $transfer->load('fromLocation.branch', 'toLocation.branch', 'creator', 'receiver', 'canceller');
        $branchIds = $request->user()->branchIds();

        return view('transfer', [
            't' => $transfer,
            'canReceive' => $transfer->status === 'sent' && $branchIds->contains($transfer->toLocation->branch_id),
            'canCancel' => $transfer->status === 'sent' && $branchIds->contains($transfer->fromLocation->branch_id),
        ]);
    }

    public function receive(Request $request, StockTransfer $transfer, StockTransferService $service): RedirectResponse
    {
        $this->authorizeView($request, $transfer);
        abort_unless($request->user()->branchIds()->contains($transfer->toLocation->branch_id), 403);
        $data = $request->validate([
            'lines' => ['nullable', 'array'],
            'lines.*.received' => ['nullable', 'numeric', 'min:0'],
            'lines.*.rejected' => ['nullable', 'numeric', 'min:0'],
            'lines.*.reason' => ['nullable', 'string', 'max:20'],
            'lines.*.action' => ['nullable', 'in:return,waste'],
            'lines.*.note' => ['nullable', 'string', 'max:500'],
            'received' => ['nullable', 'array'],
            'received.*' => ['nullable', 'numeric', 'min:0'],
            'receive_notes' => ['nullable', 'string', 'max:500'],
        ]);
        $lines = $data['lines'] ?? array_map(fn ($v) => ['received' => $v], array_filter($data['received'] ?? [], fn ($v) => $v !== null && $v !== ''));
        $t = $service->receive($transfer, $lines, $data['receive_notes'] ?? null, $request->user());

        return back()->with('status', __('تم الاستلام وصدر سند الاستلام :number.', ['number' => $t->receipt_number]));
    }

    public function cancel(Request $request, StockTransfer $transfer, StockTransferService $service): RedirectResponse
    {
        $this->authorizeView($request, $transfer);
        abort_unless($request->user()->branchIds()->contains($transfer->fromLocation->branch_id), 403);
        $service->cancel($transfer, $request->user());

        return back()->with('status', __('تم إلغاء التحويل وأُعيدت الكميات إلى المصدر.'));
    }

    /** سند صرف (issue) أو سند استلام (receipt) للطباعة */
    public function voucher(Request $request, StockTransfer $transfer, string $type): View
    {
        $this->authorizeView($request, $transfer);
        abort_if($type === 'receipt' && $transfer->status !== 'received', 404);
        $transfer->load('fromLocation.branch', 'toLocation.branch', 'creator', 'receiver');

        return view('transfers-voucher', ['t' => $transfer, 'type' => $type, 'est' => $request->user()->establishment]);
    }

    private function authorizeView(Request $request, StockTransfer $transfer): void
    {
        $user = $request->user();
        abort_unless($transfer->establishment_id === $user->establishment_id && $user->can('stock'), 404);
        $transfer->loadMissing('fromLocation', 'toLocation');
        abort_unless($user->branchIds()->intersect([$transfer->fromLocation->branch_id, $transfer->toLocation->branch_id])->isNotEmpty(), 404);
    }
}
