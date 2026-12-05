<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\CategoryTree;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * قائمة أسعار (جملة، شركات، VIP…): أسعار خاصة لكل صنف/وحدة بشرائح كمية، ونسبة لتصنيف، ونسبة عامة لباقي الأصناف.
 * الأولوية: سطر الصنف (ثم قالب المتغيرات) بنفس الوحدة ← سطر الوحدة الأساسية × المعامل ← التصنيف ← النسبة العامة.
 * نفس الخوارزمية في نقطة البيع (pos.blade: listPrice) — أي تعديل هنا يتعدل هناك.
 */
class PriceList extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'adjust_pct' => 'float', 'rounding' => 'float', 'with_promotions' => 'boolean', 'is_active' => 'boolean',
            'branch_ids' => 'array', 'starts_on' => 'date', 'ends_on' => 'date',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    public function groups(): HasMany
    {
        return $this->hasMany(CustomerGroup::class);
    }

    public function parties(): HasMany
    {
        return $this->hasMany(Party::class);
    }

    /** active | scheduled | expired | paused */
    public function state(?string $today = null): string
    {
        $today ??= now(config('app.display_timezone'))->toDateString();
        if (! $this->is_active) {
            return 'paused';
        }
        if ($this->ends_on && $this->ends_on->toDateString() < $today) {
            return 'expired';
        }
        if ($this->starts_on && $this->starts_on->toDateString() > $today) {
            return 'scheduled';
        }

        return 'active';
    }

    public function appliesTo(?int $branchId): bool
    {
        return $this->state() === 'active' && (! $this->branch_ids || ! $branchId || in_array($branchId, array_map('intval', $this->branch_ids), true));
    }

    /** وصف قصير: «خصم 10% على التجزئة · 12 سعر خاص» */
    public function summary(): string
    {
        $parts = [];
        if ($this->adjust_pct != 0) {
            $pct = rtrim(rtrim(number_format(abs($this->adjust_pct), 3), '0'), '.');
            $parts[] = $this->adjust_pct < 0 ? __('خصم :pct% على التجزئة', ['pct' => $pct]) : __('زيادة :pct% على التجزئة', ['pct' => $pct]);
        }
        $n = $this->items_count ?? $this->items()->count();
        if ($n) {
            $parts[] = __(':count سطر خاص', ['count' => $n]);
        }

        return $parts ? implode(' · ', $parts) : __('أسعار التجزئة');
    }

    private function adjusted(float $base, float $pct): float
    {
        $v = $base * (1 + $pct / 100);
        if ($this->rounding > 0) {
            $v = round($v / $this->rounding) * $this->rounding;
        }

        return round(max(0, $v), 2);
    }

    /**
     * سعر وحدة البيع حسب القائمة، أو null لو القائمة ما تغيّر سعر هذا الصنف.
     * $qty بوحدة السطر، و$base سعر التجزئة لنفس الوحدة.
     *
     * @return array{price: float, source: string}|null
     */
    public function priceFor(Product $product, ?ProductUnit $unit, float $qty, float $base): ?array
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $factor = $unit ? (float) $unit->factor : 1.0;
        $pick = fn ($rows, float $q) => $rows->filter(fn ($r) => (float) $r->min_quantity <= $q + 0.0005)->sortByDesc(fn ($r) => (float) $r->min_quantity)->first();
        $value = fn ($r, float $f, float $b) => $r->price !== null ? round((float) $r->price * $f, 2) : $this->adjusted($b, (float) $r->adjust_pct);

        foreach (array_filter([$product->id, $product->parent_id]) as $pid) {
            $rows = $items->where('product_id', $pid);
            if ($unit && ($r = $pick($rows->where('product_unit_id', $unit->id), $qty))) {
                return ['price' => $value($r, 1, $base), 'source' => 'item'];
            }
            if ($r = $pick($rows->whereNull('product_unit_id'), $qty * $factor)) {
                return ['price' => $value($r, $factor, $base), 'source' => 'item'];
            }
        }
        // قاعدة التصنيف: الأقرب في سلسلة أسلافه (التصنيف نفسه ثم أبوه…)، فقاعدة التصنيف الأب تشمل فروعه (TAS-2798)
        foreach (CategoryTree::ancestorIds($product->category_id) as $catId) {
            if ($r = $pick($items->where('category_id', $catId)->whereNull('product_id'), $qty * $factor)) {
                return ['price' => $this->adjusted($base, (float) $r->adjust_pct), 'source' => 'category'];
            }
        }
        if ($this->adjust_pct != 0) {
            return ['price' => $this->adjusted($base, $this->adjust_pct), 'source' => 'list'];
        }

        return null;
    }

    /** بيانات نقطة البيع (نفس الخوارزمية في JS) */
    public function forPos(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'pct' => $this->adjust_pct, 'rounding' => $this->rounding, 'promos' => $this->with_promotions,
            'items' => $this->items->map(fn ($r) => ['p' => $r->product_id, 'u' => $r->product_unit_id, 'c' => $r->category_id, 'q' => (float) $r->min_quantity, 'price' => $r->price !== null ? (float) $r->price : null, 'pct' => $r->adjust_pct !== null ? (float) $r->adjust_pct : null])->values(),
        ];
    }
}
