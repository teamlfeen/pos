<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\SalesHistory;
use App\Services\Seasonality;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** موسمية المبيعات: في أي شهر يُباع الصنف أكثر، ومتى يُطلب ومتى يُخفَّض، مع استيراد سجل مبيعات سابق */
class SeasonalityController extends Controller
{
    public function __construct(private readonly Seasonality $service) {}

    public function index(Request $request): View
    {
        $user = $this->authorizeUser($request);
        [$locations, $loc] = $this->locations($request);
        $rows = $this->service->products($user->establishment_id, $loc ? collect([$loc->id]) : $locations->pluck('id'),
            $request->integer('category') ?: null, trim((string) $request->query('q')) ?: null);
        $action = array_key_exists($request->query('action'), Seasonality::ACTIONS) ? $request->query('action') : null;

        return view('seasonality.index', [
            'rows' => $action ? $rows->where('season.action', $action)->values() : $rows,
            'counts' => $rows->countBy(fn ($p) => $p->season['action']),
            'action' => $action, 'calendar' => Seasonality::calendar($rows), 'month' => (int) now(config('app.display_timezone'))->format('n'),
            'locations' => $locations, 'location' => $loc,
            'categories' => Category::where('establishment_id', $user->establishment_id)->orderBy('name')->get(['id', 'public_id', 'name']),
            'historyMonths' => SalesHistory::where('establishment_id', $user->establishment_id)->distinct()->count('month'),
            'canImport' => $user->can('stock'),
        ]);
    }

    public function show(Request $request, Product $product): View
    {
        $user = $this->authorizeUser($request);
        abort_unless($product->establishment_id === $user->establishment_id && $product->parent_id === null, 404);
        [$locations, $loc] = $this->locations($request);
        $series = $this->service->series($user->establishment_id, $loc ? collect([$loc->id]) : $locations->pluck('id'), [$product->id])[$product->id] ?? [];
        ksort($series);

        return view('seasonality.show', [
            'product' => $product, 'p' => $this->service->profile($series), 'series' => $series, 'locations' => $locations, 'location' => $loc,
        ]);
    }

    /** CSV: sku,month(YYYY-MM),quantity — يستبدل كمية الشهر لو موجودة */
    public function import(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:4096']], ['file.required' => __('اختر ملف CSV.')]);
        $estId = $request->user()->establishment_id;
        $skus = Product::where('establishment_id', $estId)->whereNull('parent_id')->whereNotNull('sku')->pluck('id', 'sku')->mapWithKeys(fn ($id, $sku) => [mb_strtoupper(trim($sku)) => $id]);
        $current = now(config('app.display_timezone'))->format('Y-m');
        [$saved, $skipped] = [0, []];
        $fh = fopen($request->file('file')->getRealPath(), 'r');
        for ($line = 1; ($row = fgetcsv($fh)) !== false; $line++) {
            $row = array_map(fn ($v) => trim((string) $v, " \t\n\r\0\x0B\u{FEFF}"), $row);
            if ($line === 1 && ! preg_match('/^\d{4}-\d{2}$/', $row[1] ?? '')) {
                continue; // سطر العناوين
            }
            $id = $skus[mb_strtoupper($row[0] ?? '')] ?? null;
            $month = $row[1] ?? '';
            $qty = str_replace(',', '.', $row[2] ?? '');
            if (! $id || ! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $month) || $month >= $current || ! is_numeric($qty) || (float) $qty < 0) {
                $skipped[] = $line;

                continue;
            }
            SalesHistory::updateOrCreate(['product_id' => $id, 'location_id' => null, 'month' => $month], ['establishment_id' => $estId, 'quantity' => round((float) $qty, 3)]);
            $saved++;
        }
        fclose($fh);

        return back()->with('status', __('تم استيراد :count سطرًا من سجل المبيعات.', ['count' => $saved]).($skipped ? ' '.__('أسطر لم تُستورد (رمز صنف غير معروف أو شهر/كمية غير صحيحة أو شهر غير مكتمل): :rows', ['rows' => implode('، ', array_slice($skipped, 0, 15)).(count($skipped) > 15 ? '…' : '')]) : ''));
    }

    private function authorizeUser(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('stock') || $user->can('purchase'), 403);

        return $user;
    }

    /** @return array{0: Collection, 1: ?Location} */
    private function locations(Request $request): array
    {
        $locations = Location::with('branch')->whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->orderBy('branch_id')->orderBy('id')->get();

        return [$locations, $locations->firstWhere('id', (int) $request->query('location'))];
    }
}
