<?php

namespace App\Http\Controllers;

use App\Models\OnlineStore;
use App\Models\Product;
use App\Services\OrderForms;
use App\Support\StoreDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** نموذج الطلب لكل منتج (TAS-2924): الحقول المخصصة والخدمات الإضافية المسعّرة وإعدادات التنفيذ، على المنتج الأب (المتغيرات ترثه) */
class ProductOrderFormController extends Controller
{
    public function show(Request $request, Product $product): View
    {
        $this->authorizeProduct($request, $product);
        $store = OnlineStore::where('establishment_id', $product->establishment_id)->orderByDesc('is_active')->orderBy('id')->first();

        return view('product-order-form', [
            'product' => $product,
            'form' => OrderForms::of($product),
            'products' => Product::where('establishment_id', $product->establishment_id)->whereNull('parent_id')->where('is_active', true)->whereKeyNot($product->id)
                ->where('sku', '!=', 'DELIVERY')->orderBy('name')->limit(500)->get(['id', 'name', 'sku']),
            'storeUrl' => $store ? StoreDomain::route('store.product', [$store->slug, $product->public_id]) : null,
            'canEdit' => $request->user()->can('stock'),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->authorizeProduct($request, $product, true);
        $request->validate(['form_json' => ['required', 'string', 'max:200000']]);
        $raw = json_decode($request->input('form_json'), true);
        if (! is_array($raw)) {
            throw ValidationException::withMessages(['form_json' => __('تعذّر قراءة النموذج. حدّث الصفحة وأعد المحاولة.')]);
        }
        $product->forceFill(['order_form' => OrderForms::normalize($raw, $product->establishment_id, $product->id)])->save();

        return back()->with('status', __('حُفظ نموذج الطلب.'));
    }

    private function authorizeProduct(Request $request, Product $product, bool $edit = false): void
    {
        abort_unless($product->establishment_id === $request->user()->establishment_id && ! $product->parent_id, 404);
        abort_unless(! $edit || $request->user()->can('stock'), 403);
    }
}
