<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Services\VariantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** شاشة متغيرات الصنف: الخيارات، جدول المتغيرات (رمز/باركود/سعر/تكلفة)، ومصفوفة الرصيد */
class ProductVariantController extends Controller
{
    public function __construct(private readonly VariantService $variants) {}

    public function show(Request $request, Product $product): View
    {
        $this->authorizeProduct($request, $product);
        $variants = Product::with('barcodes')->where('parent_id', $product->id)->orderBy('variant_sort')->orderBy('id')->get();
        $locations = Location::with('branch')->whereIn('branch_id', $request->user()->branchIds())->orderBy('branch_id')->get();
        $levels = DB::table('stock_levels')->whereIn('product_id', $variants->pluck('id'))->whereIn('location_id', $locations->pluck('id'))->get();
        $location = $locations->firstWhere('id', (int) $request->query('location'));
        $stock = $levels->when($location, fn ($c) => $c->where('location_id', $location->id))->groupBy('product_id')->map(fn ($g) => $g->sum('quantity'))->all();

        return view('product-variants', [
            'product' => $product->load('category'),
            'variants' => $variants,
            'locations' => $locations,
            'location' => $location,
            'levels' => $levels->groupBy('product_id'),
            'matrix' => $this->variants->matrix($product, $variants, $stock),
            'canEdit' => $request->user()->can('stock'),
            'convertible' => $product->has_variants || ! $this->variants->hasHistory($product),
        ]);
    }

    public function options(Request $request, Product $product): RedirectResponse
    {
        $this->authorizeProduct($request, $product, true);
        $data = $request->validate([
            'options' => ['required', 'array', 'max:'.VariantService::MAX_OPTIONS],
            'options.*.name' => ['nullable', 'string', 'max:30'],
            'options.*.values' => ['nullable', 'string', 'max:1000'],
        ]);
        $before = Product::where('parent_id', $product->id)->count();
        $this->variants->saveOptions($product, $data['options']);
        $added = Product::where('parent_id', $product->id)->count() - $before;

        return redirect()->route('products.variants', $product)->with('status', $added > 0 ? __('تم توليد :count متغير جديد — راجع الرموز والباركود والأسعار.', ['count' => $added]) : __('تم حفظ الخيارات.'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->authorizeProduct($request, $product, true);
        $data = $request->validate([
            'variants' => ['required', 'array'],
            'variants.*.sku' => ['required', 'alpha_dash', 'max:50'],
            'variants.*.barcode' => ['nullable', 'alpha_dash', 'max:64'],
            'variants.*.price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'variants.*.cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'variants.*.is_active' => ['nullable', 'boolean'],
        ], ['variants.*.sku.required' => __('لكل متغير رمز (SKU).'), 'variants.*.sku.alpha_dash' => __('الرمز حروف وأرقام وشرطات فقط.')]);
        $this->variants->saveRows($product, $data['variants']);

        return back()->with('status', __('تم حفظ المتغيرات.'));
    }

    private function authorizeProduct(Request $request, Product $product, bool $edit = false): void
    {
        abort_unless($product->establishment_id === $request->user()->establishment_id && ! $product->parent_id, 404);
        abort_unless(! $edit || $request->user()->can('stock'), 403);
    }
}
