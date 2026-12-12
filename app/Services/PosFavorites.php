<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * الأصناف الأكثر استخدامًا في نقطة البيع (TAS-3111): المثبتة من التاجر بترتيبه أولًا (settings.pos_favorites)،
 * ثم الأكثر مبيعًا في فرع الصندوق خلال آخر DAYS يومًا (مخزّنة مؤقتًا TTL ثانية)، حتى MAX صنف.
 */
class PosFavorites
{
    public const MAX = 12;

    public const PINNED_MAX = 12;

    public const DAYS = 30;

    public const TTL = 600;

    /** @return array{pinned: list<int>, top: list<int>} */
    public static function for(Establishment $est, int $branchId): array
    {
        $pinned = self::pinned($est);
        $top = Cache::remember("pos-favorites:{$est->id}:{$branchId}", self::TTL, fn () => DB::table('invoice_items')
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('products', 'products.id', '=', 'invoice_items.product_id')
            ->where('invoices.establishment_id', $est->id)->where('invoices.branch_id', $branchId)
            ->where('invoices.kind', 'sale')->where('invoices.status', 'issued')
            ->where('invoices.issued_at', '>=', now()->subDays(self::DAYS))
            ->where('products.is_active', true)->where('products.is_sellable', true)->where('products.sku', '!=', 'DELIVERY')
            ->groupBy('invoice_items.product_id')
            ->orderByRaw('COUNT(DISTINCT invoices.id) DESC')->orderBy('invoice_items.product_id')
            ->limit(self::MAX)->pluck('invoice_items.product_id')->map(fn ($id) => (int) $id)->all());

        return ['pinned' => $pinned, 'top' => array_values(array_diff($top, $pinned))];
    }

    /** المثبتة التي ما زالت أصنافًا فعّالة قابلة للبيع في المنشأة @return list<int> */
    public static function pinned(Establishment $est): array
    {
        $ids = array_values(array_unique(array_map('intval', $est->settings['pos_favorites'] ?? [])));
        if (! $ids) {
            return [];
        }
        $ok = Product::where('establishment_id', $est->id)->whereIn('id', $ids)->where('is_active', true)->where('is_sellable', true)->pluck('id')->all();

        return array_values(array_intersect($ids, array_map('intval', $ok)));
    }

    /** @param list<int> $ids */
    public static function pin(Establishment $est, array $ids): array
    {
        $settings = $est->settings ?? [];
        $settings['pos_favorites'] = array_slice(array_values(array_unique(array_map('intval', $ids))), 0, self::PINNED_MAX);
        $est->update(['settings' => $settings]);

        return self::pinned($est);
    }
}
