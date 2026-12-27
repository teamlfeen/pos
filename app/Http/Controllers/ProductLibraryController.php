<?php

namespace App\Http\Controllers;

use App\Models\ProductLibrary as Library;
use App\Models\Product;
use App\Models\ProductLibraryItem;
use App\Services\ProductLibrary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** مكتبة المنتجات الجاهزة من جهة التاجر (TAS-2978): التفعيل، والبحث، وإضافة صنف منها إلى حسابه */
class ProductLibraryController extends Controller
{
    public function __construct(private ProductLibrary $library) {}

    /**
     * صفحة المكتبة المستقلة (طلب حسن 21/12 #28): اختيار مكتبة النشاط أو تغييرها، وتصفح أصنافها أو البحث فيها، وإضافة أي صنف
     * بسعره المقترح أو بسعر التاجر. الأصناف الموجودة عند التاجر بالاسم نفسه لا تُعرض.
     */
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('stock'), 403);
        $est = $request->user()->establishment;
        $libraries = $this->library->available($est)->filter(fn ($l) => $l->items_count > 0)->values();
        abort_if($libraries->isEmpty(), 404); // نشاط بلا مكتبة لا يرى مكتبات الأنشطة الأخرى (BUG-5145)
        $chosen = $libraries->firstWhere('enabled', true);
        $q = trim((string) $request->query('q'));
        $items = null;
        if ($chosen) {
            $items = $q !== ''
                ? $this->library->search($est, $q, 48)
                : ProductLibraryItem::query()->where('product_library_id', $chosen->id)->where('is_valid', true)
                    ->whereNotIn('name', Product::query()->where('establishment_id', $est->id)->select('name'))
                    ->orderByDesc('adopted')->orderByDesc('price')->orderBy('name')->paginate(24)->withQueryString();
        }

        return view('products.library', ['libraries' => $libraries, 'chosen' => $chosen, 'items' => $items, 'q' => $q]);
    }

    public function search(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $q = (string) $request->validate(['q' => ['required', 'string', 'max:100']])['q'];

        return response()->json(['items' => $this->library->search($request->user()->establishment, $q, 8)->map(fn ($i) => $this->library->row($i))->values()]);
    }

    /** إضافة صنف المكتبة إلى حساب التاجر بسعره المقترح أو بالسعر الذي كتبه */
    public function adopt(Request $request, ProductLibraryItem $item): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403, __('إضافة الأصناف تحتاج صلاحية المخزون.'));
        $data = $request->validate(['price' => ['nullable', 'numeric', 'min:0', 'max:9999999']], [], ['price' => __('السعر')]);
        $product = $this->library->adopt($request->user()->establishment, $item, isset($data['price']) ? (float) $data['price'] : null);

        if ($request->expectsJson()) {
            return response()->json(['product' => ProductController::pickerRow($product, $request->user()->establishment)], 201);
        }

        return back()->with('status', __('أُضيف «:name» إلى أصنافك بسعر :price. عدّل السعر متى شئت.', ['name' => $product->name, 'price' => number_format((float) $product->price, 2)]));
    }

    /** اختيار مكتبة المنشأة (واحدة فقط، تحل محل السابقة — TAS-3697) أو إيقافها */
    public function toggle(Request $request, Library $library): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $on = $request->boolean('on', true);
        // الاختيار من مكتبات نشاط المنشأة فقط، والإيقاف لأي مكتبة مختارة (BUG-5145)
        abort_unless($this->library->available($request->user()->establishment)->contains('id', $library->id), 404);
        $this->library->enable($request->user()->establishment, $library, $on);

        return back()->with('status', $on
            ? __('اخترت مكتبة «:name». ابحث عن أي منتج فيها يظهر لك، واختره ليُضاف إلى أصنافك بسعره المقترح.', ['name' => $library->label()])
            : __('أوقفت مكتبة «:name». الأصناف التي أضفتها منها تبقى عندك.', ['name' => $library->label()]));
    }

    public function image(string $file): BinaryFileResponse
    {
        $item = ProductLibraryItem::query()->whereKey((int) $file)->firstOrFail();
        abort_unless($item->image_path && basename($item->image_path) === $file && Storage::disk('local')->exists($item->image_path), 404);

        return response()->file(Storage::disk('local')->path($item->image_path), ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }
}
