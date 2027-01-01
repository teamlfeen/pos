<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Support\ProductImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** إضافات الأصناف (وضع المطعم): مجموعات خيارات بأسعار تُربط بالأصناف وتُختار في نقطة البيع */
class ModifierGroupController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment_id;

        return view('restaurant.modifiers', [
            'groups' => ModifierGroup::with(['options.product:id,public_id,name,unit', 'products' => fn ($q) => $q->whereNull('products.parent_id')->select('products.id', 'products.public_id', 'products.name')])
                ->withCount(['products' => fn ($q) => $q->whereNull('products.parent_id')])->where('establishment_id', $est)->orderBy('sort')->orderBy('id')->get(),
            // الصنف ذو الأحجام يظهر بأبيه وحده، فالإضافات تُربط بالأب وتنطبق على كل أحجامه (TAS-3404)
            'products' => Product::linkable()->where(['establishment_id' => $est, 'is_active' => true, 'is_sellable' => true])->orderBy('name')->get(['id', 'public_id', 'name', 'category_id']),
            // أصناف المتجر التي يمكن أن يكون الخيار أحدها (TAS-3647): باسميها وسعرها وصورتها
            'items' => Product::query()->where(['establishment_id' => $est, 'is_active' => true, 'is_sellable' => true])->orderBy('name')->get(),
            // المكونات التي يخصمها الخيار من المخزون: الأصناف المخزنية (ومنها الخامات غير المعروضة للبيع)، بلا مستهلكات التشغيل (TAS-3963)
            'parts' => Product::query()->where(['establishment_id' => $est, 'is_active' => true])->usableIn('recipe')->orderBy('name')->get(['id', 'public_id', 'name', 'unit', 'is_sellable', 'material_kind']),
            'categories' => Category::query()->where('establishment_id', $est)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $data) {
            $group = ModifierGroup::create(['establishment_id' => $request->user()->establishment_id, 'sort' => (int) ModifierGroup::query()->where('establishment_id', $request->user()->establishment_id)->max('sort') + 1] + $this->fields($data));
            $this->sync($group, $data);
        });

        return redirect()->route('restaurant.modifiers.index')->with('status', __('أُضيفت المجموعة «:name».', ['name' => $data['name']]));
    }

    public function update(Request $request, ModifierGroup $group): RedirectResponse
    {
        $this->own($request, $group);
        $data = $this->validated($request);
        DB::transaction(function () use ($group, $data) {
            $group->update($this->fields($data) + ['is_active' => (bool) ($data['is_active'] ?? true)]);
            $this->sync($group, $data);
        });

        return redirect()->route('restaurant.modifiers.index')->with('status', __('حُفظت المجموعة «:name».', ['name' => $group->name]));
    }

    public function destroy(Request $request, ModifierGroup $group): RedirectResponse
    {
        $this->own($request, $group);
        $group->delete(); // الفواتير تحفظ نسخة الخيارات وقت البيع، فلا تتأثر

        return back()->with('status', __('حُذفت المجموعة «:name».', ['name' => $group->name]));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'name_en' => ['nullable', 'string', 'max:80'],
            'kind' => ['nullable', 'in:single,multiple'],
            'required' => ['nullable', 'boolean'],
            'min_select' => ['nullable', 'integer', 'min:1', 'max:100'],
            'max_select' => ['nullable', 'integer', 'min:1', 'max:100'],
            'allow_qty' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'options' => ['required', 'array', 'min:1', 'max:50'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.name' => ['nullable', 'string', 'max:80'],
            'options.*.name_en' => ['nullable', 'string', 'max:80'],
            'options.*.price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'options.*.is_default' => ['nullable', 'boolean'],
            'options.*.item_id' => ['nullable', 'integer'],
            'options.*.product_id' => ['nullable', 'integer'],
            'options.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'options.*.replaces_id' => ['nullable', 'integer'],
            'options.*.max_qty' => ['nullable', 'integer', 'min:1', 'max:100'],
            'options.*.image' => ['nullable', 'image', 'max:6144'],
            'options.*.remove_image' => ['nullable', 'boolean'],
            'products' => ['nullable', 'array'],
            'products.*' => ['integer'],
        ], [], ['name' => __('اسم المجموعة'), 'min_select' => __('الحد الأدنى'), 'max_select' => __('الحد الأقصى'), 'options' => __('الخيارات')]);
        // خيار من أصناف المتجر (TAS-3647): صنف بيع فعّال من المنشأة نفسها، واسماه منه
        $est = $request->user()->establishment_id;
        $itemIds = array_filter(array_map(fn ($o) => (int) ($o['item_id'] ?? 0), $data['options']));
        $items = $itemIds ? Product::query()->where(['establishment_id' => $est, 'is_sellable' => true])->whereIn('id', $itemIds)->get(['id', 'name', 'name_en', 'type'])->keyBy('id') : collect();
        foreach ($data['options'] as &$o) {
            if (empty($o['item_id'])) {
                continue;
            }
            $item = $items->get((int) $o['item_id']) ?? throw ValidationException::withMessages(['options' => __('الصنف المختار للخيار غير موجود في أصناف المتجر.')]);
            $o['name'] = mb_substr((string) $item->name, 0, 80);
            $o['name_en'] = $item->name_en ? mb_substr($item->name_en, 0, 80) : null;
            // صنف مخزني بلا خامة محددة: يُخصم هو نفسه، حبة عن كل وحدة مبيعة
            if ($item->type === 'stock' && empty($o['product_id'])) {
                $o['product_id'] = $item->id;
                $o['quantity'] = 1;
            }
        }
        unset($o);
        // الصفوف الفارغة تُهمل، ويلزم خيار واحد على الأقل
        $data['options'] = array_values(array_filter($data['options'], fn ($o) => trim((string) ($o['name'] ?? '')) !== ''));
        if (! $data['options']) {
            throw ValidationException::withMessages(['options' => __('أضف خيارًا واحدًا على الأقل.')]);
        }
        // مكوّن الخيار: صنف مخزني من المنشأة نفسها، وكميته أكبر من صفر
        // والخامة التي يحل محلها في الوصفة (TAS-3963) صنف مخزني من المنشأة أيضًا، وتلزمها خامة بديلة
        $parts = array_filter([...array_map(fn ($o) => (int) ($o['product_id'] ?? 0), $data['options']), ...array_map(fn ($o) => (int) ($o['replaces_id'] ?? 0), $data['options'])]);
        $stockRows = $parts ? Product::query()->where(['establishment_id' => $request->user()->establishment_id, 'type' => 'stock'])->whereIn('id', $parts)->get(['id', 'name', 'is_sellable', 'material_kind']) : collect();
        $stocked = $stockRows->pluck('id')->all();
        // نوع الخامة (TAS-3963): ما يخصمه الخيار مكوّن، أما التغليف فيُختار بديلًا لتغليف في الوصفة فقط (كوب كبير بدل العادي)، ومستهلكات التشغيل لا تُختار أبدًا
        $kinds = $stockRows->mapWithKeys(fn ($p) => [$p->id => $p->materialKind()]);
        foreach ($data['options'] as $o) {
            $kind = $kinds[(int) ($o['product_id'] ?? 0)] ?? null;
            if ($kind && ! Product::MATERIAL_KINDS[$kind][3] && ! ($kind === 'packaging' && ($kinds[(int) ($o['replaces_id'] ?? 0)] ?? null) === 'packaging')) {
                throw ValidationException::withMessages(['options' => __('«:name» :kind، فلا يُختار في الإضافات. يدخل الوصفة فقط، أو غيّر نوع الخامة إلى «مكوّن».', ['name' => $stockRows->firstWhere('id', (int) $o['product_id'])->name, 'kind' => __(Product::MATERIAL_KINDS[$kind][0])])]);
            }
        }
        foreach ($data['options'] as $o) {
            if (! empty($o['product_id']) && ! in_array((int) $o['product_id'], $stocked, true)) {
                throw ValidationException::withMessages(['options' => __('مكوّن «:name» يجب أن يكون صنفًا مخزنيًا.', ['name' => trim($o['name'])])]);
            }
            if (! empty($o['replaces_id']) && (empty($o['product_id']) || ! in_array((int) $o['replaces_id'], $stocked, true) || (int) $o['replaces_id'] === (int) $o['product_id'])) {
                throw ValidationException::withMessages(['options' => __('«:name» يحل محل خامة: اختر الخامة البديلة التي يخصمها، وخامة أخرى من الوصفة.', ['name' => trim($o['name'])])]);
            }
            if (! empty($o['product_id']) && empty($o['replaces_id']) && (float) ($o['quantity'] ?? 0) <= 0) {
                throw ValidationException::withMessages(['options' => __('أدخل الكمية التي يخصمها «:name» من المخزون.', ['name' => trim($o['name'])])]);
            }
        }
        $names = array_map(fn ($o) => mb_strtolower(trim($o['name'])), $data['options']);
        if (count($names) !== count(array_unique($names))) {
            throw ValidationException::withMessages(['options' => __('اسم الخيار مكرر في المجموعة.')]);
        }
        $data['rules'] = ModifierGroup::rules($data, count($data['options']));
        if ($data['rules']['max_select'] === 1 && count(array_filter($data['options'], fn ($o) => ! empty($o['is_default']))) > 1) {
            throw ValidationException::withMessages(['options' => __('المجموعة بخيار واحد: اجعل خيارًا واحدًا فقط افتراضيًا.')]);
        }

        return $data;
    }

    private function fields(array $data): array
    {
        return ['name' => trim($data['name']), 'name_en' => trim((string) ($data['name_en'] ?? '')) ?: null] + $data['rules'];
    }

    /** الخيارات بترتيبها في النافذة (الموجود يُحدَّث والمحذوف من النافذة يُحذف)، والأصناف المربوطة من المنشأة نفسها */
    private function sync(ModifierGroup $group, array $data): void
    {
        $keep = [];
        foreach ($data['options'] as $n => $o) {
            $part = (int) ($o['product_id'] ?? 0) ?: null;
            $row = ['item_id' => (int) ($o['item_id'] ?? 0) ?: null, 'name' => trim($o['name']), 'name_en' => trim((string) ($o['name_en'] ?? '')) ?: null, 'price' => round((float) ($o['price'] ?? 0), 2), 'product_id' => $part, 'quantity' => $part && (float) ($o['quantity'] ?? 0) > 0 ? round((float) $o['quantity'], 4) : null,
                'replaces_id' => $part ? ((int) ($o['replaces_id'] ?? 0) ?: null) : null,
                'max_qty' => $data['rules']['allow_qty'] && ! empty($o['max_qty']) ? (int) $o['max_qty'] : null,
                'is_default' => ! empty($o['is_default']), 'sort' => $n + 1];
            $opt = ! empty($o['id']) ? $group->options()->find((int) $o['id']) : null;
            // صورة الخيار (لون الباقة، التغليف…): الجديدة تحل محل القديمة، و«إزالة» تحذفها
            if (($o['image'] ?? null) instanceof UploadedFile || ! empty($o['remove_image'])) {
                $opt?->image && Storage::disk('local')->delete($opt->image);
                $row['image'] = ($o['image'] ?? null) instanceof UploadedFile ? ProductImage::modifierOptionImage($group->establishment_id, $o['image']) : null;
            }
            $opt ? $opt->update($row) : $opt = $group->options()->create($row);
            $keep[] = $opt->id;
        }
        $group->options()->whereNotIn('id', $keep)->delete();
        // الصنف الأب يُربط مع كل أحجامه كما في نافذة الصنف (ProductController::syncModifierGroups)
        $ids = Product::linkable()->where('establishment_id', $group->establishment_id)->whereIn('id', array_map('intval', $data['products'] ?? []))->pluck('id');
        $group->products()->sync($ids->merge(Product::whereIn('parent_id', $ids)->pluck('id')));
    }

    /** صورة خيار للمتجر واللوحة (عامة مثل صور المنتجات، باسم عشوائي) */
    public function image(string $file)
    {
        $path = 'modifier-options/'.$file;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=604800, immutable']);
    }

    private function own(Request $request, ModifierGroup $group): void
    {
        abort_unless($group->establishment_id === $request->user()->establishment_id, 404);
    }
}
