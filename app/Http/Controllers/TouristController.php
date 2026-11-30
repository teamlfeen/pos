<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Services\TouristSales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** إعدادات وضع السائح: الحد الأدنى والجنسية، والتصنيفات والأصناف التي تبقى عليها الضريبة للسائح */
class TouristController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('settings.tourist', [
            'est' => $est,
            'settings' => TouristSales::settings($est),
            'categories' => Category::query()->withCount('products')->where('establishment_id', $est->id)->orderBy('name')->get(['id', 'public_id', 'name', 'tourist_excluded']),
            'products' => Product::with('category:id,name')->where('establishment_id', $est->id)->where('tourist_excluded', true)->orderBy('name')->get(['id', 'public_id', 'name', 'sku', 'category_id']),
            'choices' => Product::query()->where('establishment_id', $est->id)->where('is_active', true)->where('is_sellable', true)->where('type', '!=', 'service')->where('tourist_excluded', false)->orderBy('name')->get(['id', 'name', 'sku']),
            'services' => Product::query()->where('establishment_id', $est->id)->where('type', 'service')->where('is_active', true)->count(),
            'excluded' => count(TouristSales::excludedIds($est->id)),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'min_total' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'nationality_required' => ['nullable', 'boolean'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer'],
        ], [], ['min_total' => __('الحد الأدنى')]);
        $est = $request->user()->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['tourist' => [
            'min_total' => round((float) ($data['min_total'] ?? 0), 2),
            'nationality_required' => $request->boolean('nationality_required'),
        ]])]);
        Category::query()->where('establishment_id', $est->id)->update(['tourist_excluded' => false]);
        Category::query()->where('establishment_id', $est->id)->whereIn('id', array_map('intval', $data['categories'] ?? []))->update(['tourist_excluded' => true]);

        return back()->with('status', __('حُفظت إعدادات وضع السائح.'));
    }

    public function addProducts(Request $request): RedirectResponse
    {
        $data = $request->validate(['products' => ['required', 'array', 'max:200'], 'products.*' => ['integer']], [], ['products' => __('الأصناف')]);
        $n = Product::query()->where('establishment_id', $request->user()->establishment_id)->whereIn('id', $data['products'])->update(['tourist_excluded' => true]);

        return back()->with('status', __('أُضيفت الأصناف المختارة إلى المستثناة (:n).', ['n' => $n]));
    }

    public function removeProduct(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->establishment_id === $request->user()->establishment_id, 404);
        $product->update(['tourist_excluded' => false]);

        return back()->with('status', __('صار «:name» معفى للسائح.', ['name' => $product->name]));
    }
}
