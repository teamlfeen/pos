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
            'establishment_id' => $parent->establishment_id, 'category_id' => $parent->category_id, 'brand_id' => $parent->brand_id, 'type' => 'stock', 'unit' => $parent->unit,
            'tax_rate_id' => $parent->tax_rate_id, 'track_batches' => (bool) $parent->track_batches, 'track_serials' => (bool) $parent->track_serials, 'storage' => $parent->storage, 'storage_public' => (bool) $parent->storage_public, 'name_en' => $parent->name_en, 'warranty_months' => $parent->warranty_months,
            'warranty_by' => $parent->warranty_by, 'warranty_agent_id' => $parent->warranty_agent_id, 'warranty_terms' => $parent->warranty_terms,
            'description' => $parent->description, 'is_sellable' => (bool) ($parent->is_sellable ?? true), 'is_purchasable' => (bool) ($parent->is_purchasable ?? true),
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
