<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockOrder;
use App\Services\StockOrderService;
use App\Support\DateRange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StockOrderController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('stock-orders'), 403);
        $estId = $user->establishment_id;
        $type = array_key_exists((string) $request->query('type'), StockOrder::TYPES) ? $request->query('type') : null;
        $range = DateRange::fromRequest($request);
        $locations = Location::with('branch')->whereIn('branch_id', $user->branchIds())->where('is_active', true)->orderBy('branch_id')->get();

        $base = StockOrder::where('establishment_id', $estId)->whereIn('location_id', $locations->pluck('id'))
            ->whereBetween('created_at', $range->between())
            ->when($request->integer('location'), fn ($q, $v) => $q->where('location_id', $v));
        $stats = (clone $base)->selectRaw('type, count(*) as n, sum(total_cost) as cost')->groupBy('type')->get()->keyBy('type');

        return view('stock-orders', [
            'orders' => (clone $base)->with('location.branch', 'user')->when($type, fn ($q) => $q->where('type', $type))
                ->when(trim((string) $request->query('q')), fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', "%{$s}%")->orWhere('items', 'like', "%{$s}%")))
                ->latest('id')->paginate(20)->withQueryString(),
            'stats' => $stats,
            'type' => $type,
            'range' => $range,
            'locations' => $locations,
            'products' => Product::where('establishment_id', $estId)->where('type', 'stock')->withCount('components')->orderBy('name')->get(['id', 'public_id', 'name', 'sku', 'cost', 'unit', 'portions', 'batch_unit'])
                ->map(fn ($p) => $p->setAttribute('unit', __(Product::unitLabel($p->unit)))),
        ]);
    }

    public function store(Request $request, StockOrderService $service): RedirectResponse
    {
        abort_unless($request->user()->can('stock-orders'), 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(StockOrder::TYPES))],
            'location_id' => ['required', 'integer'],
            'reason' => ['nullable', Rule::in(array_keys(StockOrder::WASTE_REASONS))],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'max:200'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'items.*.unit' => ['nullable', Rule::in(['batch'])], // الوحدة الكاملة للمُحضَّر المقسَّم (TAS-4024)
        ]);
        $order = $service->create($data['type'], $data, $request->user());

        return redirect()->route('stock-orders.index', ['type' => $order->type])
            ->with('status', __(':type :number — تم.', ['type' => __(StockOrder::TYPES[$order->type]), 'number' => $order->number]));
    }
}
