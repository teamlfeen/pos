<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Services\VariantService;
use App\Support\OptionPresets;
use App\Support\ProductSections;
use App\Support\ProductImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
            // قوالب الخيارات المناسبة لنشاط المنشأة أولًا، وجداول المقاسات الجاهزة (TAS-2872)
            'presets' => OptionPresets::forEstablishment($request->user()->establishment?->loadMissing('activities')),
            'guides' => OptionPresets::guides(),
            // دليل المقاسات لأنشطة الأزياء والرياضة فقط، أو لصنف له دليل محفوظ (TAS-3429)
            'sizes' => ProductSections::for($product->establishment ?? $request->user()->establishment)['sizes'] || $product->size_guide,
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
        // القالب الجاهز يضيف جدول مقاساته إن لم يكن للصنف دليل (TAS-2872)
        $preset = OptionPresets::PRESETS[(string) $request->input('guide_preset')]['guide'] ?? null;
        if ($preset && ! $product->size_guide) {
            $product->forceFill(['size_guide' => OptionPresets::guide($preset)])->save();
        }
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
            'variants.*.variant_desc' => ['nullable', 'string', 'max:160'], 'variants.*.variant_desc_en' => ['nullable', 'string', 'max:160'],
        ], ['variants.*.sku.required' => __('لكل متغير رمز (SKU).'), 'variants.*.sku.alpha_dash' => __('الرمز حروف وأرقام وشرطات فقط.')]);
        $this->variants->saveRows($product, $data['variants']);

        return back()->with('status', __('تم حفظ المتغيرات.'));
    }

    /** دليل المقاسات (TAS-2872): جدول يعدّله التاجر ويظهر في صفحة المنتج، وguide فارغ يوقفه */
    public function sizeGuide(Request $request, Product $product): RedirectResponse
    {
        $this->authorizeProduct($request, $product, true);
        $data = $request->validate([
            'guide' => ['nullable', 'json', 'max:20000'],
        ]);
        $guide = OptionPresets::cleanGuide(json_decode((string) ($data['guide'] ?? ''), true) ?: null);
        $product->forceFill(['size_guide' => $guide])->save();

        return redirect()->to(route('products.variants', $product).'#tab-guide')->with('status', $guide ? __('تم حفظ دليل المقاسات.') : __('أُوقف دليل المقاسات.'));
    }

    /** الخيار الذي تُربط به الصور (اللون عادةً)، أو إيقاف الصور حسب الخيار (TAS-2871) */
    public function imageOption(Request $request, Product $product): JsonResponse
    {
        $this->authorizeProduct($request, $product, true);
        $names = collect($product->variant_options ?? [])->pluck('name')->all();
        $data = $request->validate(['option' => ['nullable', 'string', Rule::in($names)]]);
        $map = (array) ($product->option_images ?? []);
        $product->forceFill(['option_images' => ['option' => $data['option'] ?? null, 'values' => $map['values'] ?? []]])->save();

        return response()->json($this->imagesPayload($product));
    }

    /** يرفع صورة لقيمة خيار؛ transparent يبقي الشفافية بعد إزالة الخلفية، وoriginal أصل الصورة قبل إزالتها */
    public function addImage(Request $request, Product $product): JsonResponse
    {
        $this->authorizeProduct($request, $product, true);
        $option = collect($product->variant_options ?? [])->firstWhere('name', $product->option_images['option'] ?? null);
        abort_unless($option, 422, __('اختر الخيار الذي تتبعه الصور أولًا.'));
        $rule = ['file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:8192'];
        $data = $request->validate([
            'value' => ['required', 'string', Rule::in($option['values'])],
            'image' => ['required', ...$rule],
            'original' => ['nullable', ...$rule],
            'transparent' => ['nullable', 'boolean'],
        ], ['image.max' => __('الصورة أكبر من 8 ميغابايت.'), 'original.max' => __('الصورة أكبر من 8 ميغابايت.')]);
        ProductImage::addOptionImage($product, $data['value'], $request->file('image'), $request->boolean('transparent'), $request->file('original'));

        return response()->json($this->imagesPayload($product));
    }

    public function removeImage(Request $request, Product $product, string $file): JsonResponse
    {
        $this->authorizeProduct($request, $product, true);
        ProductImage::removeOptionImage($product, $file);

        return response()->json($this->imagesPayload($product));
    }

    /** ترتيب صور قيمة: الأولى غلاف اللون في المتجر ونقطة البيع */
    public function orderImages(Request $request, Product $product): JsonResponse
    {
        $this->authorizeProduct($request, $product, true);
        $data = $request->validate(['value' => ['required', 'string', 'max:60'], 'files' => ['required', 'array', 'max:'.ProductImage::MAX_GALLERY], 'files.*' => ['string', 'max:40']]);
        ProductImage::orderOptionImages($product, $data['value'], $data['files']);

        return response()->json($this->imagesPayload($product));
    }

    private function imagesPayload(Product $product): array
    {
        return ['option' => $product->option_images['option'] ?? null, 'images' => (object) $product->optionImageItems()];
    }

    private function authorizeProduct(Request $request, Product $product, bool $edit = false): void
    {
        abort_unless($product->establishment_id === $request->user()->establishment_id && ! $product->parent_id, 404);
        abort_unless(! $edit || $request->user()->can('stock'), 403);
    }
}
