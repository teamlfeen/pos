<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\StockBatch;
use App\Services\StockService;
use App\Support\Alerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** الدفعات وتاريخ الصلاحية: المنتهي والقريب من الانتهاء لكل موقع، وإتلاف دفعة */
class StockBatchController extends Controller
{
    public function index(Request $request): View
    {
        $u = $request->user();
        abort_unless($u->can('stock'), 403);
        $tz = config('app.display_timezone');
        $today = now($tz)->toDateString();
        $soon = now($tz)->addDays(StockBatch::SOON_DAYS)->toDateString();
        $locations = Location::with('branch')->whereIn('branch_id', $u->branchIds())->orderBy('branch_id')->get();
        $state = $request->query('state', 'attention');
        $base = StockBatch::query()->join('products', 'products.id', '=', 'stock_batches.product_id')
            ->where('products.establishment_id', $u->establishment_id)->whereIn('stock_batches.location_id', $locations->pluck('id'))
            ->where('stock_batches.quantity', '>', 0)
            ->when($request->integer('location'), fn ($q, $v) => $q->where('stock_batches.location_id', $v));
        $sum = fn ($q) => (clone $q)->selectRaw('COUNT(*) c, COALESCE(SUM(stock_batches.quantity * products.cost), 0) v')->first();

        $list = (clone $base)->with('product:id,public_id,name,sku,unit,cost', 'location.branch')
            ->when($request->query('q'), fn ($q, $v) => $q->where(fn ($w) => $w->where('products.name', 'like', "%{$v}%")->orWhere('products.sku', $v)->orWhere('stock_batches.batch_no', $v)))
            ->when($state === 'expired', fn ($q) => $q->where('stock_batches.expires_on', '<', $today))
            ->when($state === 'soon', fn ($q) => $q->whereBetween('stock_batches.expires_on', [$today, $soon]))
            ->when($state === 'attention', fn ($q) => $q->where('stock_batches.expires_on', '<=', $soon))
            ->select('stock_batches.*')->orderByRaw('stock_batches.expires_on IS NULL')->orderBy('stock_batches.expires_on')->orderBy('stock_batches.id')
            ->paginate(30)->withQueryString();

        return view('batches', [
            'list' => $list, 'locations' => $locations, 'state' => $state,
            'summary' => [
                'expired' => $sum((clone $base)->where('stock_batches.expires_on', '<', $today)),
                'soon' => $sum((clone $base)->whereBetween('stock_batches.expires_on', [$today, $soon])),
                'all' => $sum($base),
            ],
        ]);
    }

    /** إتلاف الكمية المتبقية في دفعة (منتهية أو تالفة) — حركة waste على نفس الدفعة */
    public function dispose(Request $request, StockBatch $batch, StockService $stock): RedirectResponse
    {
        $u = $request->user();
        $batch->load('product', 'location');
        abort_unless($u->can('stock') && $batch->product->establishment_id === $u->establishment_id && $u->branchIds()->contains($batch->location->branch_id), 403);
        $data = $request->validate(['quantity' => ['required', 'numeric', 'gt:0', 'max:'.(float) $batch->quantity], 'note' => ['nullable', 'string', 'max:255']]);
        DB::transaction(fn () => $stock->move($batch->location_id, $batch->product, -(float) $data['quantity'], 'waste', $batch, $u, null, false, ['batch_no' => $batch->batch_no]));
        Alerts::forget($u);

        return back()->with('status', __('تم إتلاف :qty من الدفعة :batch — «:product».', ['qty' => rtrim(rtrim(number_format((float) $data['quantity'], 3, '.', ''), '0'), '.'), 'batch' => $batch->batch_no, 'product' => $batch->product->name]));
    }
}
