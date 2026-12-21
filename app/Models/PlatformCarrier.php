<?php

namespace App\Models;

use App\Shipping\Carriers;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * شركة شحن في قائمة المنصة (TAS-3723): المنصة تفعّلها وتحدد سعرين، سعر المنصة (ما يُخصم من محفظة التاجر للشحنة)
 * وسعر البيع المقترح للعميل. الأساسي يشمل base_weight كجم، وكل كجم زائد بسعره. التاجر يفعّل منها ما يتعامل معه بسعره.
 */
class PlatformCarrier extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'cost' => 'decimal:2', 'cost_per_kg' => 'decimal:2', 'price' => 'decimal:2', 'price_per_kg' => 'decimal:2', 'base_weight' => 'decimal:2'];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /** كل الشركات الفعلية التي يمكن شحنها عبر حساب المنصة، المحفوظة وغيرها (غير المحفوظة موقوفة) */
    public static function board(): Collection
    {
        $saved = self::query()->get()->keyBy('code');

        return new Collection(collect(array_keys(Carriers::MATCH))
            ->map(fn ($code) => $saved[$code] ?? new self(['code' => $code, 'is_active' => false, 'base_weight' => 1]))
            ->sortBy(fn (self $c) => [! $c->is_active, $c->sort ?: 999, array_search($c->code, array_keys(Carriers::MATCH), true)])
            ->values()->all());
    }

    /** ما فعّلته المنصة للتجار */
    public static function catalog(): Collection
    {
        return self::query()->where('is_active', true)->whereIn('code', array_keys(Carriers::MATCH))->orderBy('sort')->orderBy('id')->get();
    }

    public static function for(string $code): ?self
    {
        return self::query()->where('code', $code)->where('is_active', true)->first();
    }

    public function name(): string
    {
        return __(Carriers::name($this->code));
    }

    private function extraKg(float $weight): int
    {
        return max(0, (int) ceil($weight - (float) $this->base_weight - 0.0001));
    }

    /** سعر المنصة لشحنة بوزن معيّن */
    public function costFor(float $weight): float
    {
        return round((float) $this->cost + $this->extraKg($weight) * (float) $this->cost_per_kg, 2);
    }
}
