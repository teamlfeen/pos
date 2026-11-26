<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Services\StockTransferService;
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

        return view('transfers', [
            'transfers' => StockTransfer::with('fromLocation.branch', 'toLocation.branch', 'creator')
                ->where('establishment_id', $user->establishment_id)->latest('id')->paginate(20),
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
