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
        // المُحضَّر المعروض للبيع (TAS-4024) يبقى خامة تُحضَّر عندنا فيُعدَّل من هنا أيضًا
        abort_unless($product->type === 'stock' && (! $product->is_sellable || $product->in_house) && ! $product->has_variants, 422, __('هذا صنف بيع، فعدّله من «الأصناف والمخزون».'));
        $data = $this->validated($request, $product) + ['_old_batch' => $product->batch_unit];
        DB::transaction(function () use ($product, $data) {
            $oldYield = $product->recipeYield();
            $oldBase = Product::unitLabel($product->unit);
            $product->update($this->attributes($data) + ['sku' => ($data['sku'] ?? null) ?: $product->sku]);
            $this->syncDetails($product, $data);
            if (abs($product->recipeYield() - $oldYield) > 0.0001) {
                $this->rescaleSplit($product, $product->recipeYield() / $oldYield, $oldBase, $data['_old_batch']);
            }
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
            // وحدات الخامة (TAS-4024): units_sent = جدول «وحدات أخرى»، ووحدة الشراء اسم من بينها (أو فارغة = الأساسية).
            // وبدونه الطريقة السابقة: وحدة شراء واحدة بمعاملها
            'units_sent' => ['nullable', 'boolean'],
            'units' => ['nullable', 'array', 'max:10'],
            'units.*.id' => ['nullable', 'integer'],
            'units.*.name' => ['nullable', 'string', 'max:40'],
            'units.*.factor' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'purchase_unit' => ['nullable', 'string', 'max:40', 'different:unit'],
            'purchase_factor' => ['nullable', Rule::requiredIf(fn () => ! $request->boolean('units_sent') && filled($request->input('purchase_unit'))), 'numeric', 'gt:0', 'not_in:1', 'max:100000'],
            // التكلفة يدوية (خامة تُشترى) أو حسب المكونات (خامة تُحضَّر عندنا من خامات أخرى، مثل الصلصة والعجينة)
            'costing' => ['required', Rule::in(['manual', 'components'])],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'components' => ['nullable', 'required_if:costing,components', 'array', 'max:50'],
            'components.*.component_id' => ['nullable', 'integer'],
            'components.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'components.*.unit' => ['nullable', 'string', 'max:40'],
            'preferred_supplier_id' => ['nullable', Rule::exists('parties', 'id')->where('establishment_id', $estId)->where('is_supplier', true)],
            'barcodes' => ['nullable', 'string', 'max:1000'],
            'storage' => ['nullable', Rule::in(array_keys(Product::STORAGE))],
            'track_batches' => ['boolean'],
            'is_active' => ['boolean'],
            'opening_qty' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'opening_location_id' => ['nullable', 'integer'],
            'reorder_level' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            // التقسيم إلى حصص (TAS-4024): الكيكة الكاملة 8 قطع، والعجينة 20 كرة. للمُحضَّر عندنا فقط
            'portions' => ['nullable', 'numeric', 'gt:1', 'max:10000'],
            'portion_unit' => ['nullable', 'required_with:portions', 'string', 'max:20', 'different:unit'],
            // للبيع أيضًا أو للتحضير فقط، وسعر الحصة والوحدة الكاملة
            'sale' => ['nullable', Rule::in(['prep', 'sell'])],
            'price' => ['nullable', 'required_if:sale,sell', 'numeric', 'min:0', 'max:9999999'],
            'batch_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            // «تدخل في» (TAS-4019): الأصناف المؤشرة وكمية الخامة في وصفة كل منها، وused_in_sent يميّز «لا شيء مؤشر» عن نموذج لا يرسل القائمة
            'used_in_sent' => ['nullable', 'boolean'],
            'used_in' => ['nullable', 'array', 'max:500'],
            'used_in.*' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ], [
            'purchase_unit.different' => __('وحدة الشراء غير وحدة المخزون.'),
            'purchase_factor.required_with' => __('اكتب كم :unit في وحدة الشراء.', ['unit' => $request->input('unit')]),
            'purchase_factor.not_in' => __('المعامل 1 هو الوحدة الأساسية نفسها — استخدم معاملًا مختلفًا.'),
            'components.required_if' => __('أضف مكوّنًا واحدًا على الأقل لحساب التكلفة من المكونات.'),
            'portion_unit.required_with' => __('اكتب اسم الحصة (قطعة، شريحة، كرة).'),
            'portion_unit.different' => __('اسم الحصة غير اسم الوحدة الكاملة.'),
            'price.required_if' => __('اكتب سعر بيع الحصة.'),
        ]);
    }

    /**
     * حقول الخامة وحدها: المكوّن = null كما في نافذة الصنف، والتخزين العادي = null. وما يُحضَّر عندنا لا يُشترى ولا مورّد له (TAS-3602).
     * والمُحضَّر المقسَّم (TAS-4024) رصيده بالحصة: وحدة المخزون اسم الحصة (قطعة)، والوحدة الكاملة (كيكة) batch_unit.
     */
    private function attributes(array $data): array
    {
        $made = $data['costing'] === 'components';
        $split = $made && ! empty($data['portions']);
        $sell = $made && ($data['sale'] ?? 'prep') === 'sell';

        return [
            'name' => $data['name'], 'name_en' => $data['name_en'] ?? null, 'unit' => trim($split ? $data['portion_unit'] : $data['unit']),
            'portions' => $split ? (float) $data['portions'] : null, 'batch_unit' => $split ? trim($data['unit']) : null,
            'is_sellable' => $sell, 'price' => $sell ? (float) $data['price'] : 0,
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
        if (! empty($data['used_in_sent'])) {
            $this->syncUsedIn($product, $data['used_in'] ?? []);
        }
        $this->syncBatchUnit($product, $data);
        if (! empty($data['units_sent'])) {
            $made ? $product->units()->update(['is_default_purchase' => false]) : $this->syncUnits($product, $data);

            return;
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

    /**
     * جدول «وحدات أخرى» (TAS-4024): كل وحدة باسمها ومعاملها بالوحدة الأساسية (علبة = 500 جرام، كرتون = 6000 جرام).
     * السطر برقمه يُحدَّث فيبقى سعره وباركوده من «كل الإعدادات»، والمحذوف يُحذف، ووحدة الشراء الافتراضية ما اختاره التاجر منها.
     */
    private function syncUnits(Product $product, array $data): void
    {
        $base = Product::unitLabel($product->unit);
        $rows = collect($data['units'] ?? [])->map(fn ($u) => ['id' => $u['id'] ?? null, 'name' => trim((string) ($u['name'] ?? '')), 'factor' => $u['factor'] ?? null])->filter(fn ($u) => $u['name'] !== '')->values();
        foreach ($rows as $u) {
            if ($u['factor'] === null || $u['factor'] === '') {
                throw ValidationException::withMessages(['units' => __('اكتب كم :base في «:name».', ['base' => $base, 'name' => $u['name']])]);
            }
            if (abs((float) $u['factor'] - 1) < 0.000001 || $u['name'] === $base || $u['name'] === $product->batch_unit) {
                throw ValidationException::withMessages(['units' => __('«:name» هي الوحدة الأساسية نفسها، فاكتب وحدة أخرى أو معاملًا غير 1.', ['name' => $u['name']])]);
            }
        }
        if ($dup = $rows->pluck('name')->duplicates()->first()) {
            throw ValidationException::withMessages(['units' => __('الوحدة «:name» مكررة.', ['name' => $dup])]);
        }
        $purchase = trim((string) ($data['purchase_unit'] ?? ''));
        if ($purchase !== '' && ! $rows->contains('name', $purchase)) {
            throw ValidationException::withMessages(['purchase_unit' => __('اختر وحدة الشراء من وحدات الخامة.')]);
        }
        $existing = $product->units()->when($product->batch_unit, fn ($q) => $q->where('name', '!=', $product->batch_unit))->get()->keyBy('id');
        $keep = [];
        foreach ($rows as $i => $u) {
            $attrs = ['name' => $u['name'], 'factor' => (float) $u['factor'], 'is_default_purchase' => $u['name'] === $purchase, 'sort' => $i];
            $row = $existing[(int) $u['id']] ?? $existing->firstWhere('name', $u['name']);
            if ($row) {
                $row->update($attrs);
            } else {
                $row = $product->units()->create($attrs + ['establishment_id' => $product->establishment_id]);
            }
            $keep[] = $row->id;
        }
        $existing->except($keep)->each->delete();
    }

    /**
     * الوحدة الكاملة للمُحضَّر المقسَّم (TAS-4024): سطر في وحدات الصنف بمعامل عدد الحصص (كيكة = 8 قطع)، فتُكتب به الوصفات
     * وأوامر الإنتاج ويُباع به كاملًا بسعره. يُحدَّث مع تغيير الاسم أو العدد، ويُحذف حين يُلغى التقسيم.
     */
    private function syncBatchUnit(Product $product, array $data): void
    {
        $row = $product->units()->whereIn('name', array_filter([$product->batch_unit, $data['_old_batch'] ?? null]))->where('is_default_purchase', false)->first();
        if (! $product->portions) {
            if ($data['_old_batch'] ?? null) {
                $product->units()->where('name', $data['_old_batch'])->where('is_default_purchase', false)->delete();
            }

            return;
        }
        $attrs = ['name' => $product->batch_unit, 'factor' => $product->portions, 'price' => $product->is_sellable && isset($data['batch_price']) && $data['batch_price'] !== '' ? (float) $data['batch_price'] : null];
        $row ? $row->update($attrs) : $product->units()->create($attrs + ['establishment_id' => $product->establishment_id, 'sort' => 0]);
    }

    /**
     * تغيّر التقسيم (TAS-4024): كيكة غير مقسَّمة صارت 8 قطع، أو 8 صارت 10. وحدة المخزون صارت جزءًا من الكيكة بنسبة أخرى،
     * فيُحوَّل الرصيد والدفعات بالنسبة نفسها (كيكتان = 16 قطعة)، وتُعاد حسابات الوصفات التي تستخدمه بوحدتها المكتوبة
     * («1 كيكة» تبقى كيكة كاملة، و«1 قطعة» تبقى قطعة).
     */
    private function rescaleSplit(Product $product, float $ratio, string $oldBase, ?string $oldBatch): void
    {
        foreach (['stock_levels', 'stock_batches'] as $t) {
            DB::table($t)->where('product_id', $product->id)->update(['quantity' => DB::raw('ROUND(quantity * '.round($ratio, 6).', 3)')]);
        }
        $units = $product->load('units')->recipeUnits();
        $base = array_key_first($units);
        foreach ($product->usedIn()->get() as $parent) {
            $pv = $parent->pivot;
            $label = $pv->unit_name ?: ($pv->unit_qty !== null ? $oldBase : null);
            $qty = $pv->unit_qty !== null ? (float) $pv->unit_qty : (float) $pv->quantity * $parent->recipeYield();
            $label = $label === $oldBatch && $product->batch_unit ? $product->batch_unit : $label;
            // وحدة مكتوبة ما زالت معرّفة تأخذ معاملها الجديد، وإلا تُحوَّل الكمية إلى وحدة المخزون الجديدة بالنسبة
            if ($label !== null && isset($units[$label])) {
                $factor = $units[$label];
            } else {
                [$label, $qty, $factor] = [$base, round($qty * ($pv->unit_qty !== null ? (float) $pv->unit_factor : 1) * $ratio, 4), 1.0];
            }
            $parent->components()->updateExistingPivot($product->id, ['unit_qty' => $qty, 'unit_name' => $label === $base ? null : $label, 'unit_factor' => $factor,
                'quantity' => round($qty * $factor / $parent->recipeYield(), 4)]);
            if ($parent->isMade() || $parent->in_house) {
                $parent->update(['cost' => $parent->load('components')->bundleCost()]);
            }
        }
    }

    /** الأصناف التي يجوز أن تدخل فيها خامة من نافذتها: ما يُحضَّر عندنا بوصفة (Product::madeInHouse)، بلا الأصناف ذات المتغيرات */
    public static function recipeTargets(int $estId)
    {
        return Product::where('establishment_id', $estId)->whereNull('parent_id')->where('has_variants', false)
            ->where(fn ($q) => $q->where('type', 'made')->orWhere(fn ($w) => $w->where('type', 'stock')->where('in_house', true)));
    }

    /**
     * «تدخل في» (TAS-4019): الخامة تُضاف إلى وصفة الأصناف التي أشّرها التاجر فقط وبالكمية التي كتبها، وتُزال ممن ألغى تأشيره.
     * ما لا يظهر في القائمة (الأطقم، وأصناف المتغيرات) لا يُمس، ولا يُضاف شيء تلقائيًا.
     */
    private function syncUsedIn(Product $material, array $picked): void
    {
        $picked = collect($picked)->filter(fn ($q) => $q !== null && $q !== '')->map(fn ($q) => (float) $q)->except([$material->id]);
        $targets = self::recipeTargets($material->establishment_id)->whereKeyNot($material->id)->get();
        if ($picked->keys()->diff($targets->modelKeys())->isNotEmpty()) {
            throw ValidationException::withMessages(['used_in' => __('صنف غير صالح في «تدخل في» (يجب أن يُحضَّر عندنا بوصفة).')]);
        }
        if ($zero = $targets->first(fn ($p) => $picked->has($p->id) && $picked[$p->id] <= 0)) {
            throw ValidationException::withMessages(['used_in' => __('اكتب كمية الخامة في «:name».', ['name' => $zero->name])]);
        }
        if ($picked->isNotEmpty() && ! Product::MATERIAL_KINDS[$material->materialKind()][2]) {
            throw ValidationException::withMessages(['used_in' => __('«:name» من مستهلكات التشغيل، فلا يدخل الوصفة. غيّر نوع الخامة إن كان مكوّنًا أو تغليفًا.', ['name' => $material->name])]);
        }
        // منع الدوران: صنف مؤشر هو نفسه من مكونات هذه الخامة
        if ($loop = $targets->first(fn ($p) => $picked->has($p->id) && $material->components()->whereKey($p->id)->exists())) {
            throw ValidationException::withMessages(['used_in' => __('«:name» من مكونات هذه الخامة، فلا تدخل في وصفته.', ['name' => $loop->name])]);
        }
        // الكمية بوحدة مخزون الخامة للوصفة الكاملة من الصنف (TAS-4024: الكيكة المقسَّمة وصفتها لكيكة كاملة لا لقطعة)
        $current = DB::table('product_components')->where('component_id', $material->id)->whereIn('product_id', $targets->modelKeys())->get()->keyBy('product_id');
        foreach ($targets as $p) {
            $row = $current[$p->id] ?? null;
            $was = $row ? ($row->unit_qty !== null ? (float) $row->unit_qty * (float) $row->unit_factor : (float) $row->quantity * $p->recipeYield()) : null;
            if ($picked->has($p->id)) {
                $pivot = ['quantity' => round($picked[$p->id] / $p->recipeYield(), 4), 'unit_qty' => $picked[$p->id], 'unit_name' => null, 'unit_factor' => 1];
                if ($was === null) {
                    $p->components()->attach($material->id, $pivot);
                } elseif (abs($was - $picked[$p->id]) > 0.00001) {
                    $p->components()->updateExistingPivot($material->id, $pivot);
                } else {
                    continue;
                }
            } elseif ($was !== null) {
                $p->components()->detach($material->id);
            } else {
                continue;
            }
            // تكلفة المحضَّر عند البيع = مجموع تكلفة مكوناته (كما في ProductController::saveComponents)
            if ($p->isMade() || $p->in_house) {
                $p->update(['cost' => $p->load('components')->bundleCost()]);
            }
        }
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
