<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * تخطيط المخزون من الحركة الفعلية: الاستهلاك (بيع − مرتجع + استخدام في الإنتاج) خلال آخر N يوم،
 * سرعة البيع اليومية، أيام التغطية، والكمية المطلوبة في أوامر شراء مفتوحة للموقع.
 * المقترح = يغطي «target» يوم × معامل الموسم (أو يرجّع الرصيد لضعف حد الطلب لو أعلى) ناقص المتوفر والمطلوب.
 */
class StockPlanning
{
    public const DAYS = [30 => 'آخر 30 يوم', 60 => 'آخر 60 يوم', 90 => 'آخر 90 يوم'];

    public const TARGETS = [30 => 'شهر', 14 => 'أسبوعين', 60 => 'شهرين']; // الأول = الافتراضي

    /** @return Collection<int, object> صف لكل (موقع، صنف) */
    public static function plan(int $estId, Collection $locationIds, int $days = 30, int $target = 30, ?int $categoryId = null): Collection
    {
        $since = now()->subDays($days);
        $demand = DB::table('stock_movements')->whereIn('location_id', $locationIds)->where('created_at', '>=', $since)
            ->whereIn('reason', ['sale', 'sale_return', 'production_use', 'free_item'])
            ->groupBy('location_id', 'product_id')->selectRaw('location_id, product_id, -SUM(quantity) as qty')
            ->get()->keyBy(fn ($r) => $r->location_id.':'.$r->product_id);
        $onOrder = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->where('o.establishment_id', $estId)->whereIn('o.location_id', $locationIds)->whereIn('o.status', ['sent', 'partial'])
            ->groupBy('o.location_id', 'i.product_id')
            ->selectRaw('o.location_id, i.product_id, SUM(CASE WHEN i.quantity > i.received_quantity THEN (i.quantity - i.received_quantity) * COALESCE(i.unit_factor, 1) ELSE 0 END) as qty')
            ->get()->keyBy(fn ($r) => $r->location_id.':'.$r->product_id);
        $lastSale = DB::table('stock_movements')->whereIn('location_id', $locationIds)->where('reason', 'sale')
            ->groupBy('location_id', 'product_id')->selectRaw('location_id, product_id, MAX(created_at) as at')
            ->get()->keyBy(fn ($r) => $r->location_id.':'.$r->product_id);
        $season = rescue(fn () => app(Seasonality::class)->factors($estId, $locationIds, $days, $target), [], false);

        return DB::table('stock_levels as s')->join('products as p', 'p.id', '=', 's.product_id')
            ->join('locations as l', 'l.id', '=', 's.location_id')->join('branches as b', 'b.id', '=', 'l.branch_id')
            ->where('p.establishment_id', $estId)->whereNull('p.deleted_at')->where('p.type', 'stock')->where('p.is_active', true)->where('p.has_variants', false)
            ->whereIn('s.location_id', $locationIds)
            ->when($categoryId, fn ($q, $v) => $q->whereIn('p.category_id', Category::subtree((int) $v)))
            ->get(['s.location_id', 's.product_id', 'p.parent_id', 'p.name', 'p.sku', 'p.cost', 'p.unit', 'b.code', 'l.name as loc', 's.quantity', 's.reorder_level'])
            ->map(function ($r) use ($demand, $onOrder, $lastSale, $days, $target, $season) {
                $k = $r->location_id.':'.$r->product_id;
                $stock = (float) $r->quantity;
                $used = max(0, (float) ($demand[$k]->qty ?? 0));
                $velocity = $used / $days;
                $ordered = round((float) ($onOrder[$k]->qty ?? 0), 3);
                $reorder = (float) $r->reorder_level;
                // معامل الموسم: قبل الذروة يكبر الاقتراح وقبل الركود يصغر (Seasonality)
                $r->season = $season[$r->parent_id ?? $r->product_id] ?? 1.0;
                $need = max($velocity * $target * $r->season, $reorder > 0 && $stock <= $reorder ? 2 * $reorder : 0);
                $r->stock = $stock;
                $r->used = $used;
                $r->velocity = round($velocity, 3);
                $r->cover = $velocity > 0 ? round(max(0, $stock) / $velocity, 1) : null;
                $r->on_order = $ordered;
                $r->suggested = max(0, ceil($need - max(0, $stock) - $ordered));
                $r->last_sale = $lastSale[$k]->at ?? null;

                return $r;
            });
    }

    /**
     * حد الطلب من سرعة البيع: يغطي مدة التوريد + أيام أمان. الأصناف اللي ما انباعت ما يتغير حدها.
     *
     * @return int عدد الأصناف اللي تغيّر حدها
     */
    public static function applyReorderLevels(int $estId, int $locationId, int $days = 30, int $leadDays = 7, int $safetyDays = 3): int
    {
        $n = 0;
        foreach (self::plan($estId, collect([$locationId]), $days)->where('velocity', '>', 0) as $r) {
            $level = (float) ceil($r->velocity * ($leadDays + $safetyDays));
            if (abs($level - (float) $r->reorder_level) > 0.0005) {
                DB::table('stock_levels')->where(['location_id' => $locationId, 'product_id' => $r->product_id])->update(['reorder_level' => $level, 'updated_at' => now()]);
                $n++;
            }
        }

        return $n;
    }

    /** أسطر أمر الشراء المقترحة لموقع */
    public static function suggestions(int $estId, int $locationId, int $days = 30, int $target = 30): array
    {
        return self::plan($estId, collect([$locationId]), $days, $target)->where('suggested', '>', 0)->sortBy('cover')
            ->map(fn ($r) => ['product_id' => $r->product_id, 'quantity' => $r->suggested])->values()->all();
    }
}
