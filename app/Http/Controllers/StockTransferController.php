<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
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
        abort_unless($user->can('stock'), 403);
        $locations = Location::with('branch')->whereIn('branch_id', $user->branchIds())->where('is_active', true)->get();

        $range = DateRange::fromRequest($request);
        $ids = $locations->pluck('id');
        $filtered = StockTransfer::where('establishment_id', $user->establishment_id)
            ->where(fn ($q) => $q->whereIn('from_location_id', $ids)->orWhereIn('to_location_id', $ids))
            ->whereBetween('created_at', $range->between())
            ->when($request->integer('from_location'), fn ($q, $v) => $q->where('from_location_id', $v))
            ->when($request->integer('to_location'), fn ($q, $v) => $q->where('to_location_id', $v))
            ->when($request->integer('product'), fn ($q, $v) => $q->where(fn ($q) => $q->where('items', 'like', '%"product_id":'.$v.',%')->orWhere('items', 'like', '%"product_id":"'.$v.'"%')))
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where('number', 'like', "%{$v}%"));
        $all = (clone $filtered)->with('fromLocation:id,branch_id', 'toLocation:id,branch_id')->get(['id', 'from_location_id', 'to_location_id', 'items']);

        return view('transfers', [
            'range' => $range,
            'stats' => [
                'count' => $all->count(),
                'units' => $all->sum(fn ($t) => collect($t->items)->sum('quantity')),
                'lines' => $all->sum(fn ($t) => count($t->items)),
                'inter' => $all->filter(fn ($t) => $t->fromLocation?->branch_id !== $t->toLocation?->branch_id)->count(),
            ],
            'transfers' => (clone $filtered)->with('fromLocation.branch', 'toLocation.branch', 'creator')->latest('id')->paginate(20)->withQueryString(),
            'locations' => $locations,
            'products' => Product::where('establishment_id', $user->establishment_id)->where('type', 'stock')->orderBy('name')->get(['id', 'name', 'sku']),
        ]);
    }

    public function store(Request $request, StockTransferService $service): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $data = $request->validate([
            'from_location_id' => ['required', 'integer'],
            'to_location_id' => ['required', 'integer'],
            'items' => ['required', 'array'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
        ]);
        $allowed = Location::whereIn('branch_id', $request->user()->branchIds())->pluck('id');
        abort_unless($allowed->contains((int) $data['from_location_id']), 403);
        $data['items'] = array_values(array_filter($data['items'], fn ($i) => ! empty($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0));
        $t = $service->transfer($data, $request->user());

        return redirect()->route('transfers.index')->with('status', 'تم التحويل '.$t->number.'.');
    }
}
