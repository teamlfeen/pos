<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\BulkPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * صفحة «تعديل الأسعار» (TAS-3758): خيارات التعديل مع معاينة قبل الحفظ، وجدول يُعدَّل فيه
 * سعر البيع وأقل سعر والتكلفة لكل صنف ومتغيراته، ثم حفظ واحد.
 */
class ProductPricingController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $u = $request->user();
        abort_unless($u->can('stock'), 403);
        $est = $u->establishment_id;
        $ids = array_filter(explode(',', (string) $request->query('ids')));

        $products = Product::withTemplates()->where('establishment_id', $est)->whereNull('parent_id')
            ->when($ids, fn ($q) => $q->whereIn('public_id', array_slice($ids, 0, ProductToolsController::BULK_MAX)))
            ->when(trim((string) $request->query('q')), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('name_en', 'like', "%$s%")->orWhere('sku', 'like', "%$s%")->orWhereHas('barcodes', fn ($b) => $b->where('barcode', $s))))
            ->when($request->integer('category'), fn ($q, $c) => $q->inCategory($c))
            ->when($request->integer('brand'), fn ($q, $b) => $q->where('brand_id', $b))
            ->when(in_array($request->query('status'), ['active', 'inactive'], true), fn ($q) => $q->where('is_active', $request->query('status') === 'active'))
            ->with(['variants' => fn ($q) => $q->orderBy('id')])
            ->orderBy('name')->paginate(self::PER_PAGE)->withQueryString();

        return view('products.pricing', [
            'products' => $products,
            'canCost' => $u->can('stock-cost'),
            'categories' => Category::where('establishment_id', $est)->orderBy('name')->get(['id', 'name', 'name_en']),
            'brands' => Brand::where('establishment_id', $est)->orderBy('name')->get(['id', 'name']),
            'picked' => count($ids),
        ]);
    }

    /** المعاينة: القيم الجديدة لكل صنف معروض، بلا حفظ */
    public function preview(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless($u->can('stock'), 403);
        $data = $this->options($request);
        $field = $data['target'];
        abort_if($field === 'cost' && ! $u->can('stock-cost'), 403);

        $rows = [];
        $below = 0;
        Product::withTemplates()->where('establishment_id', $u->establishment_id)->whereIn('public_id', $data['ids'])
            ->get(['id', 'public_id', 'price', 'min_price', 'cost'])->each(function (Product $p) use ($data, $field, &$rows, &$below) {
                if ($field === 'min_price' && $p->min_price === null && $data['op'] !== 'set') {
                    return; // لا حد أدنى لهذا الصنف، فلا يُزاد ولا يُنقص
                }
                $v = BulkPricing::next((float) $p->getAttribute($field), $data['op'], $data['unit'], (float) $data['value'], $data['round'] ?? 'none');
                $rows[$p->public_id] = $v;
                $price = $field === 'price' ? $v : (float) $p->price;
                $cost = $field === 'cost' ? $v : (float) $p->cost;
                if ($cost > 0 && $price < $cost) {
                    $below++;
                }
            });

        return response()->json(['field' => $field, 'rows' => $rows, 'below_cost' => $below]);
    }

    public function save(Request $request): RedirectResponse
    {
        $u = $request->user();
        abort_unless($u->can('stock'), 403);
        $request->validate([
            'rows' => ['required', 'array', 'max:'.ProductToolsController::BULK_MAX],
            'rows.*.price' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'rows.*.min_price' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'rows.*.cost' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
        ], ['rows.required' => __('لم يتغير أي سعر.')]);

        $n = BulkPricing::save($u->establishment_id, $request->input('rows'), $u->can('stock-cost'));

        return back()->with($n ? 'status' : 'warning', $n ? __('حُفظت أسعار :n صنف.', ['n' => $n]) : __('لم يتغير أي سعر.'));
    }

    private function options(Request $request): array
    {
        return $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.ProductToolsController::BULK_MAX], 'ids.*' => ['string', 'max:40'],
            'target' => ['required', Rule::in(array_keys(BulkPricing::FIELDS))],
            'op' => ['required', Rule::in(array_keys(BulkPricing::OPS))],
            'unit' => ['required', Rule::in(['amount', 'percent'])],
            'value' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'round' => ['nullable', Rule::in(array_keys(BulkPricing::ROUNDING))],
        ], ['value.required' => __('أدخل القيمة.')]);
    }
}
