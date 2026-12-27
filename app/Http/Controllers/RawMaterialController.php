<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\Product;
use App\Rules\ItemName;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * نافذة «خامة» في صفحة المواد الخام (طلب حسن 27/12): الخامة صنف مخزني غير معروض للبيع، فلها حقولها فقط
 * (النوع، والوحدة ووحدة الشراء، والتكلفة، والمورد، والتخزين والصلاحية، والرصيد الافتتاحي وحد الطلب).
 * الحفظ لا يلمس غير هذه الحقول، فما ضُبط من «كل الإعدادات» في نافذة الصنف يبقى كما هو.
 */
class RawMaterialController extends Controller
{
    public function store(Request $request, StockService $stock): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $estId = $request->user()->establishment_id;
        $data = $this->validated($request);
        $product = DB::transaction(function () use ($request, $data, $estId, $stock) {
            $product = Product::create($this->attributes($data) + [
                'establishment_id' => $estId, 'sku' => ($data['sku'] ?? null) ?: $this->nextSku($estId), 'type' => 'stock',
                'price' => 0, 'is_sellable' => false,
            ]);
            $this->syncDetails($product, $data);
            $qty = (float) ($data['opening_qty'] ?? 0);
            $loc = null;
            if ($qty > 0 || isset($data['reorder_level'])) {
                $loc = Location::whereIn('branch_id', $request->user()->branchIds())->find($data['opening_location_id'] ?? 0)
                    ?? throw ValidationException::withMessages(['opening_location_id' => __('اختر موقع الكمية الافتتاحية.')]);
            }
            // الكمية الافتتاحية للخامة بلا دفعات (الدفعة تُستلم بتاريخ انتهائها من أمر الشراء أو الجرد)
            if ($qty > 0 && ! $product->track_batches) {
                $stock->move($loc->id, $product, $qty, 'manual_fill', null, $request->user(), (float) $product->cost);
            }
            if ($loc && isset($data['reorder_level'])) {
                DB::table('stock_levels')->updateOrInsert(['location_id' => $loc->id, 'product_id' => $product->id], ['reorder_level' => $data['reorder_level'], 'updated_at' => now()]);
            }

            return $product;
        });

        return back()->with('status', __('أُضيفت الخامة «:name».', ['name' => $product->name]));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->can('stock') && $product->establishment_id === $request->user()->establishment_id, 403);
        abort_unless($product->type === 'stock' && ! $product->is_sellable && ! $product->has_variants, 422, __('هذا صنف بيع، فعدّله من «الأصناف والمخزون».'));
        $data = $this->validated($request, $product);
        DB::transaction(function () use ($product, $data) {
            $product->update($this->attributes($data) + ['sku' => ($data['sku'] ?? null) ?: $product->sku]);
            $this->syncDetails($product, $data);
        });

        return back()->with('status', __('حُفظت الخامة «:name».', ['name' => $product->name]));
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $estId = $request->user()->establishment_id;
        $request->merge(['barcodes' => trim((string) $request->input('barcodes'))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255', new ItemName],
            'name_en' => ['nullable', 'string', 'max:255'],
            'sku' => ['nullable', 'alpha_dash', 'max:50', Rule::unique('products', 'sku')->where('establishment_id', $estId)->ignore($product?->id)],
            'material_kind' => ['required', Rule::in(array_keys(Product::MATERIAL_KINDS))],
            'category_id' => ['nullable', Rule::exists('categories', 'id')->where('establishment_id', $estId)],
            'unit' => ['required', 'string', 'max:20'],
            'purchase_unit' => ['nullable', 'string', 'max:40', 'different:unit'],
            'purchase_factor' => ['nullable', 'required_with:purchase_unit', 'numeric', 'gt:0', 'not_in:1', 'max:100000'],
            // التكلفة يدوية (خامة تُشترى) أو حسب المكونات (خامة تُحضَّر عندنا من خامات أخرى، مثل الصلصة والعجينة)
            'costing' => ['required', Rule::in(['manual', 'components'])],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'components' => ['nullable', 'required_if:costing,components', 'array', 'max:50'],
            'components.*.component_id' => ['nullable', 'integer'],
            'components.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'preferred_supplier_id' => ['nullable', Rule::exists('parties', 'id')->where('establishment_id', $estId)->where('is_supplier', true)],
            'barcodes' => ['nullable', 'string', 'max:1000'],
            'storage' => ['nullable', Rule::in(array_keys(Product::STORAGE))],
            'track_batches' => ['boolean'],
            'is_active' => ['boolean'],
            'opening_qty' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'opening_location_id' => ['nullable', 'integer'],
            'reorder_level' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ], [
            'purchase_unit.different' => __('وحدة الشراء غير وحدة المخزون.'),
            'purchase_factor.required_with' => __('اكتب كم :unit في وحدة الشراء.', ['unit' => $request->input('unit')]),
            'purchase_factor.not_in' => __('المعامل 1 هو الوحدة الأساسية نفسها — استخدم معاملًا مختلفًا.'),
            'components.required_if' => __('أضف مكوّنًا واحدًا على الأقل لحساب التكلفة من المكونات.'),
        ]);
    }

    /** حقول الخامة وحدها: المكوّن = null كما في نافذة الصنف، والتخزين العادي = null. وما يُحضَّر عندنا لا يُشترى ولا مورّد له (TAS-3602) */
    private function attributes(array $data): array
    {
        $made = $data['costing'] === 'components';

        return [
            'name' => $data['name'], 'name_en' => $data['name_en'] ?? null, 'unit' => trim($data['unit']),
            'material_kind' => $data['material_kind'] === 'ingredient' ? null : $data['material_kind'],
            'category_id' => $data['category_id'] ?? null, 'cost' => $data['cost'] ?? 0,
            'preferred_supplier_id' => $made ? null : ($data['preferred_supplier_id'] ?? null),
            'in_house' => $made, 'is_purchasable' => ! $made,
            'storage' => ($data['storage'] ?? 'ambient') === 'ambient' ? null : $data['storage'],
            'track_batches' => (bool) ($data['track_batches'] ?? false), 'is_active' => (bool) ($data['is_active'] ?? false),
        ];
    }

    /** الباركود، والمكونات وتكلفتها، ووحدة الشراء الافتراضية (كرتون = 12 حبة)، وباقي الوحدات تبقى كما هي */
    private function syncDetails(Product $product, array $data): void
    {
        $products = app(ProductController::class);
        $products->syncBarcodes($product, $data['barcodes'] ?? '');
        $made = $data['costing'] === 'components';
        // المكونات لكل وحدة واحدة من الخامة، والتكلفة مجموع تكلفتها (والإنتاج يحدّثها بالمتوسط عند كل دفعة)
        $rows = $products->saveComponents($product, $made ? ($data['components'] ?? []) : []);
        if ($made) {
            if ($rows->isEmpty()) {
                throw ValidationException::withMessages(['components' => __('أضف مكوّنًا واحدًا على الأقل لحساب التكلفة من المكونات.')]);
            }
            $product->update(['cost' => $product->load('components')->bundleCost()]);
        }
        $unit = $product->units()->where('is_default_purchase', true)->first();
        $name = $made ? '' : trim((string) ($data['purchase_unit'] ?? ''));
        if ($name === '') {
            $unit?->delete();

            return;
        }
        if ($product->units()->where('name', $name)->when($unit, fn ($q) => $q->whereKeyNot($unit->id))->exists()) {
            throw ValidationException::withMessages(['purchase_unit' => __('للخامة وحدة بهذا الاسم.')]);
        }
        $attrs = ['name' => $name, 'factor' => (float) $data['purchase_factor'], 'is_default_purchase' => true];
        $unit ? $unit->update($attrs) : $product->units()->create($attrs + ['establishment_id' => $product->establishment_id, 'sort' => 0]);
    }

    /** رمز الخامة التالي M00001 حين يُترك الرمز فارغًا */
    private function nextSku(int $estId): string
    {
        // من الجدول مباشرة: الرمز فريد حتى مع الأصناف المحذوفة والقوالب
        $taken = fn ($q) => DB::table('products')->where('establishment_id', $estId)->tap($q);
        $n = $taken(fn ($q) => $q->where('sku', 'like', 'M%'))->count() + 1;
        do {
            $sku = 'M'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT);
        } while ($taken(fn ($q) => $q->where('sku', $sku))->exists());

        return $sku;
    }
}
