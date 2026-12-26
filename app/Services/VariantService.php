<?php

namespace App\Services;

use App\Models\Product;
use App\Support\OptionPresets;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * متغيرات الصنف: الأب قالب بخيارات (اللون: أسود، أبيض / المقاس: 40، 41…)، وكل تركيبة صنف مستقل
 * (رمز وباركود وسعر وتكلفة ومخزون) يُباع ويُشترى ويُجرد مثل أي صنف. الأب ما يتحرك عليه مخزون.
 */
class VariantService
{
    public const MAX_OPTIONS = 3;

    public const MAX_VARIANTS = 200;

    /** @param list<array{name:string, values:list<string>}> $options */
    public function saveOptions(Product $parent, array $options): void
    {
        $options = collect($options)->map(fn ($o) => [
            'name' => trim((string) ($o['name'] ?? '')),
            'values' => collect(is_array($o['values'] ?? null) ? $o['values'] : preg_split('/[\n,،]+/u', (string) ($o['values'] ?? '')))
                ->map(fn ($v) => trim((string) $v))->filter(fn ($v) => $v !== '')->unique()->values()->all(),
        ])->map(fn ($o) => ['name' => $o['name'], 'values' => OptionPresets::sortValues($o['values'])]) // المقاسات بترتيبها القياسي (TAS-2872)
            ->filter(fn ($o) => $o['name'] !== '' && $o['values'])->values();

        if ($options->isEmpty()) {
            throw ValidationException::withMessages(['options' => __('أضف خيارًا واحدًا على الأقل بقيمه (مثل: اللون — أسود، أبيض).')]);
        }
        if ($options->count() > self::MAX_OPTIONS || $options->pluck('name')->unique()->count() !== $options->count()) {
            throw ValidationException::withMessages(['options' => __('حتى :max خيارات بأسماء مختلفة.', ['max' => self::MAX_OPTIONS])]);
        }
        if ($options->reduce(fn ($n, $o) => $n * count($o['values']), 1) > self::MAX_VARIANTS) {
            throw ValidationException::withMessages(['options' => __('عدد التركيبات أكثر من :max — قسّم الصنف.', ['max' => self::MAX_VARIANTS])]);
        }
        if (! $parent->has_variants && $this->hasHistory($parent)) {
            throw ValidationException::withMessages(['options' => __('الصنف عليه حركات مخزون أو فواتير — أنشئ صنفًا جديدًا بمتغيرات بدل تحويله.')]);
        }

        DB::transaction(function () use ($parent, $options) {
            if (! $parent->has_variants) {
                // الأب يصير قالب: بدون رصيد ولا وحدات ولا باركود (كلها على المتغيرات)
                DB::table('stock_levels')->where('product_id', $parent->id)->delete();
                $parent->barcodes()->delete();
            }
            $parent->forceFill(['has_variants' => true, 'type' => 'stock', 'variant_options' => $options->all()])->save();
            $this->generate($parent);
        });
    }

    /** يضيف التركيبات الناقصة، ويوقف (ما يحذف) المتغيرات اللي قيمها انشالت من الخيارات */
    public function generate(Product $parent): int
    {
        $options = collect($parent->variant_options ?? []);
        $combos = $options->reduce(fn (Collection $acc, $o) => $acc->flatMap(fn ($c) => collect($o['values'])->map(fn ($v) => $c + [$o['name'] => $v])), collect([[]]));
        $existing = Product::where('parent_id', $parent->id)->get();
        $created = 0;
        $n = (int) $existing->count();
        foreach ($combos->values() as $i => $values) {
            $child = $existing->first(fn ($c) => $this->sameValues((array) $c->variant_values, $values));
            if ($child) {
                $child->forceFill(['variant_sort' => $i])->save();

                continue;
            }
            $child = Product::create($this->inherited($parent) + [
                'parent_id' => $parent->id, 'variant_values' => $values, 'variant_sort' => $i,
                'name' => $parent->name.' — '.implode(' / ', $values),
                'sku' => $this->nextSku($parent, ++$n),
                'price' => $parent->price, 'cost' => $parent->cost ?? 0, 'is_active' => true,
            ]);
            // المتغير الجديد يأخذ مجموعات خيارات القالب (TAS-2786)
            $child->modifierGroups()->sync(DB::table('product_modifier_group')->where('product_id', $parent->id)->pluck('modifier_group_id')->all());
            $created++;
        }
        foreach ($existing as $child) {
            if (! $combos->contains(fn ($v) => $this->sameValues((array) $child->variant_values, $v)) && $child->is_active) {
                $child->update(['is_active' => false]);
            }
        }

        return $created;
    }

    /**
     * أحجام الصنف (TAS-3404): متغيرات بخيار واحد («الحجم»: عادي، وسط، كبير)، لكل حجم سعره ورمزه واسمه بالإنجليزية وترتيبه.
     * الصف بـ id متغير قائم يُعدَّل (وإعادة تسميته تنقل صوره)، وبلا id يُنشأ، والمتغير الغائب عن الصفوف يُوقف ولا يُحذف.
     * الصنف المحضَّر عند البيع أو الخدمة يبقى بنوعه (وكل حجم بنوعه)، وغيره مخزني كالمتغيرات.
     *
     * @param  list<array{id?:int|string|null, name?:string, name_en?:?string, price?:float|string|null, sku?:?string}>  $rows
     */
    public function saveSizes(Product $parent, array $rows, ?string $option = null): void
    {
        $rows = collect($rows)->map(fn ($r) => [
            'id' => (int) ($r['id'] ?? 0) ?: null,
            'name' => trim(preg_replace('/\s+/u', ' ', (string) ($r['name'] ?? ''))),
            'name_en' => ($e = trim(preg_replace('/\s+/u', ' ', (string) ($r['name_en'] ?? '')))) !== '' ? mb_substr($e, 0, 60) : null,
            'price' => is_numeric($r['price'] ?? null) ? round((float) $r['price'], 2) : null,
            'sku' => trim((string) ($r['sku'] ?? '')),
        ])->filter(fn ($r) => $r['name'] !== '')->values();

        $current = (array) ($parent->variant_options ?? []);
        if (count($current) > 1) {
            throw ValidationException::withMessages(['sizes' => __('الصنف له أكثر من خيار (مثل اللون والمقاس) — عدّل متغيراته من صفحة المتغيرات.')]);
        }
        // تحويل صنف عادي إلى أحجام يحتاج حجمين، أما الصنف القائم بأحجام فيبقى بحجم واحد إن حذف التاجر غيره (BUG-4477):
        // الحجم المحذوف يُوقف ولا يُحذف، فتبقى فواتيره ومخزونه، ويظهر الحجم الباقي في المنيو صنفًا بلا اختيار
        if ($rows->count() < ($parent->has_variants ? 1 : 2)) {
            throw ValidationException::withMessages(['sizes' => $parent->has_variants
                ? __('أبقِ حجمًا واحدًا على الأقل. لإيقاف الصنف كله أوقفه من قائمة الأصناف.')
                : __('أضف حجمين على الأقل، لكل حجم اسمه وسعره.')]);
        }
        if ($rows->count() > 20) {
            throw ValidationException::withMessages(['sizes' => __('حتى :max حجمًا للصنف.', ['max' => 20])]);
        }
        if ($rows->pluck('name')->map(fn ($n) => mb_strtolower($n))->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['sizes' => __('أسماء الأحجام مكررة.')]);
        }
        if ($rows->contains(fn ($r) => $r['price'] === null || $r['price'] < 0)) {
            throw ValidationException::withMessages(['sizes' => __('لكل حجم سعر (صفر أو أكثر).')]);
        }
        if (! $parent->has_variants && $this->hasHistory($parent)) {
            throw ValidationException::withMessages(['sizes' => __('الصنف عليه حركات مخزون أو فواتير — أنشئ صنفًا جديدًا بأحجام بدل تحويله.')]);
        }
        $this->assertFreeSkus($parent, $rows->pluck('sku')->filter()->values());
        $name = trim((string) ($option ?: ($current[0]['name'] ?? ''))) ?: 'الحجم';

        DB::transaction(function () use ($parent, $rows, $name) {
            if (! $parent->has_variants) {
                DB::table('stock_levels')->where('product_id', $parent->id)->delete();
                $parent->barcodes()->delete();
                $parent->units()->delete();
            }
            $type = in_array($parent->type, ['made', 'service'], true) ? $parent->type : 'stock';
            $children = Product::where('parent_id', $parent->id)->get()->keyBy('id');
            $images = (array) ($parent->option_images ?? []);
            $kept = [];
            $n = $children->count();
            foreach ($rows as $i => $r) {
                $child = $r['id'] ? $children->get($r['id']) : null;
                // حجم بالاسم نفسه موقوف سابقًا يعود بدل إنشاء نسخة
                $child ??= $children->first(fn ($c) => ! in_array($c->id, $kept, true) && array_values((array) $c->variant_values) === [$r['name']]);
                $old = $child ? (string) (array_values((array) $child->variant_values)[0] ?? '') : null;
                $attrs = ['variant_values' => [$name => $r['name']], 'variant_en' => $r['name_en'], 'variant_sort' => $i, 'name' => $parent->name.' — '.$r['name'], 'price' => $r['price'], 'is_active' => true];
                if ($child) {
                    if ($old !== null && $old !== $r['name'] && isset($images['values'][$old])) {
                        $images['values'][$r['name']] = $images['values'][$old];
                        unset($images['values'][$old]);
                    }
                    $child->update($attrs + ($r['sku'] !== '' ? ['sku' => $r['sku']] : []));
                } else {
                    $parent->type = $type;
                    $child = Product::create($this->inherited($parent) + $attrs + [
                        'parent_id' => $parent->id, 'cost' => $parent->cost ?? 0,
                        'sku' => $r['sku'] !== '' ? $r['sku'] : $this->nextSku($parent, ++$n),
                    ]);
                    $child->modifierGroups()->sync(DB::table('product_modifier_group')->where('product_id', $parent->id)->pluck('modifier_group_id')->all());
                    // الحجم الجديد من صنف محضَّر يبدأ بوصفة الصنف، ثم تُعدَّل كمياته لكل حجم
                    if ($type === 'made') {
                        $child->components()->sync(DB::table('product_components')->where('product_id', $parent->id)->pluck('quantity', 'component_id')->map(fn ($q) => ['quantity' => $q])->all());
                    }
                }
                $kept[] = $child->id;
            }
            Product::where('parent_id', $parent->id)->whereNotIn('id', $kept)->where('is_active', true)->update(['is_active' => false]);
            $values = $rows->pluck('name')->all();
            $images['option'] = $name;
            $images['values'] = array_intersect_key((array) ($images['values'] ?? []), array_flip($values));
            $parent->forceFill(['has_variants' => true, 'type' => $type, 'variant_options' => [['name' => $name, 'values' => $values]], 'option_images' => $images])->save();
        });
    }

    /** صفوف «الأحجام» لنافذة الصنف: null إن لم يكن الصنف بأحجام (بلا متغيرات، أو بأكثر من خيار) */
    public static function sizeRows(Product $parent): ?array
    {
        if (! $parent->has_variants || count((array) $parent->variant_options) !== 1) {
            return null;
        }
        $images = $parent->optionImageItems();

        return Product::where('parent_id', $parent->id)->where('is_active', true)->orderBy('variant_sort')->orderBy('id')->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->variantLabel(), 'name_en' => $c->variant_en, 'price' => (float) $c->price, 'sku' => $c->sku, 'img' => $images[$c->variantLabel()][0]['url'] ?? null])->all();
    }

    /** نوع المتغير: الحجم من صنف محضَّر عند البيع أو خدمة يبقى بنوعه، وغيره مخزني */
    private static function childType(Product $parent): string
    {
        return in_array($parent->type, ['made', 'service'], true) && count((array) $parent->variant_options) <= 1 ? $parent->type : 'stock';
    }

    /** الرمز فريد في المنشأة: رمز حجم مكتوب مكرر أو لصنف آخر (غير أحجام هذا الصنف) يُرفض قبل الحفظ */
    private function assertFreeSkus(Product $parent, Collection $skus): void
    {
        $own = Product::withTrashed()->where('parent_id', $parent->id)->pluck('id')->push($parent->id)->all();
        $taken = $skus->duplicates()->merge(Product::withTemplates()->withTrashed()->where('establishment_id', $parent->establishment_id)
            ->whereNotIn('id', $own)->whereIn('sku', $skus->all())->pluck('sku'));
        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages(['sizes' => __('الرمز مستخدم: :values', ['values' => $taken->unique()->join('، ')])]);
        }
    }

    /** تعديل الأب (الاسم/التصنيف/الضريبة/الوحدة/الضمان) ينزل على المتغيرات */
    public function syncFromParent(Product $parent): void
    {
        if (! $parent->has_variants) {
            return;
        }
        foreach (Product::where('parent_id', $parent->id)->get() as $child) {
            $child->update($this->inherited($parent) + ['name' => $parent->name.' — '.$child->variantLabel()]);
        }
    }

    /**
     * حفظ جدول المتغيرات: لكل متغير الرمز والباركود والسعر والتكلفة والتفعيل.
     *
     * @param  array<int, array{sku?:string, barcode?:?string, price?:float, cost?:float, is_active?:bool, variant_desc?:?string, variant_desc_en?:?string}>  $rows  [child_id => row]
     */
    public function saveRows(Product $parent, array $rows): void
    {
        $children = Product::where('parent_id', $parent->id)->get()->keyBy('id');
        $rows = collect($rows)->only($children->keys()->all());
        $skus = $rows->map(fn ($r) => trim((string) ($r['sku'] ?? '')));
        $codes = $rows->map(fn ($r) => preg_replace('/\s+/', '', (string) ($r['barcode'] ?? '')))->filter();

        $errors = [];
        foreach ([[$skus, __('الرمز')], [$codes, __('الباركود')]] as [$list, $label]) {
            $dups = $list->filter()->duplicates();
            if ($dups->isNotEmpty()) {
                $errors[] = __(':label مكرر بين المتغيرات: :values', ['label' => $label, 'values' => $dups->unique()->join('، ')]);
            }
        }
        $ids = $children->keys()->push($parent->id)->all();
        $est = $parent->establishment_id;
        $taken = DB::table('products')->where('establishment_id', $est)->whereNotIn('id', $ids)->whereIn('sku', $skus->merge($codes)->filter()->all())->pluck('sku')
            ->merge(DB::table('product_barcodes')->where('establishment_id', $est)->whereNotIn('product_id', $ids)->whereIn('barcode', $skus->merge($codes)->filter()->all())->pluck('barcode'))
            ->merge(DB::table('product_units')->where('establishment_id', $est)->whereNotIn('product_id', $ids)->whereIn('barcode', $codes->all())->pluck('barcode'));
        if ($taken->isNotEmpty()) {
            $errors[] = __('مستخدم لصنف آخر: :values', ['values' => $taken->unique()->join('، ')]);
        }
        if ($skus->contains('')) {
            $errors[] = __('لكل متغير رمز (SKU).');
        }
        if ($errors) {
            throw ValidationException::withMessages(['variants' => implode(' — ', $errors)]);
        }

        DB::transaction(function () use ($rows, $children) {
            foreach ($rows as $id => $r) {
                $child = $children[$id];
                $child->update([
                    'sku' => trim((string) $r['sku']),
                    'price' => round((float) ($r['price'] ?? $child->price), 2),
                    'cost' => round((float) ($r['cost'] ?? $child->cost), 4),
                    'is_active' => filter_var($r['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    // وصف خيار الشراء في المنيو (TAS-3046)، والحقل الغائب يبقي القديم
                    ...collect(['variant_desc', 'variant_desc_en'])->filter(fn ($k) => array_key_exists($k, $r))
                        ->mapWithKeys(fn ($k) => [$k => ($v = trim(preg_replace('/\s+/u', ' ', (string) $r[$k]))) !== '' ? mb_substr($v, 0, 160) : null])->all(),
                ]);
                $code = preg_replace('/\s+/', '', (string) ($r['barcode'] ?? ''));
                // الباركود الأساسي للمتغير (سطر واحد بكمية 1) — باركودات الكرتون تبقى
                $child->barcodes()->where('quantity', 1)->delete();
                if ($code !== '') {
                    $child->barcodes()->create(['barcode' => $code, 'quantity' => 1, 'establishment_id' => $child->establishment_id]);
                }
            }
        });
    }

    /** مصفوفة الرصيد لخيارين (صفوف × أعمدة) لكل المواقع المسموحة */
    public function matrix(Product $parent, Collection $variants, array $stock): ?array
    {
        $options = $parent->variant_options ?? [];
        if (count($options) !== 2) {
            return null;
        }
        [$rows, $cols] = $options;
        $cells = [];
        foreach ($variants as $v) {
            $vals = (array) $v->variant_values;
            $cells[$vals[$rows['name']] ?? ''][$vals[$cols['name']] ?? ''] = ['qty' => (float) ($stock[$v->id] ?? 0), 'active' => $v->is_active];
        }

        return ['rows' => $rows, 'cols' => $cols, 'cells' => $cells];
    }

    public function hasHistory(Product $p): bool
    {
        return DB::table('stock_movements')->where('product_id', $p->id)->exists()
            || DB::table('invoice_items')->where('product_id', $p->id)->exists()
            || DB::table('purchase_items')->where('product_id', $p->id)->exists();
    }

    private function inherited(Product $parent): array
    {
        return [
            'establishment_id' => $parent->establishment_id, 'category_id' => $parent->category_id, 'brand_id' => $parent->brand_id, 'type' => self::childType($parent), 'unit' => $parent->unit,
            'tax_rate_id' => $parent->tax_rate_id, 'track_batches' => (bool) $parent->track_batches, 'track_serials' => (bool) $parent->track_serials, 'storage' => $parent->storage, 'storage_public' => (bool) $parent->storage_public, 'name_en' => $parent->name_en, 'warranty_months' => $parent->warranty_months,
            'warranty_by' => $parent->warranty_by, 'warranty_agent_id' => $parent->warranty_agent_id, 'warranty_terms' => $parent->warranty_terms,
            'return_rule' => $parent->return_rule, 'return_days' => $parent->return_days,
            'description' => $parent->description, 'is_sellable' => (bool) ($parent->is_sellable ?? true), 'is_purchasable' => (bool) ($parent->is_purchasable ?? true),
            'unlimited_stock' => (bool) $parent->unlimited_stock, // كمية غير محدودة (TAS-3771)
            // بيانات الشحن (TAS-3774، TAS-3759): الوزن ورمز التنسيق الجمركي وبلد المنشأ تُعدَّل في الصنف الأب
            'weight' => $parent->weight, 'hs_code' => $parent->hs_code, 'origin_country' => $parent->origin_country,
        ];
    }

    private function nextSku(Product $parent, int $n): string
    {
        do {
            $sku = $parent->sku.'-'.str_pad((string) $n++, 2, '0', STR_PAD_LEFT);
        } while (Product::withTemplates()->withTrashed()->where('establishment_id', $parent->establishment_id)->where('sku', $sku)->exists());

        return $sku;
    }

    private function sameValues(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return $a == $b;
    }
}
