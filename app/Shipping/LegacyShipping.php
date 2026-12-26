<?php

namespace App\Shipping;

use App\Models\OnlineStoreZone;
use App\Models\PlatformCarrier;
use App\Models\ShippingCarrier;
use Illuminate\Support\Collection;

/**
 * ترحيل الربط القديم «كل شركات الشحن المتاحة» (TAS-3760، طلب حسن 21/12): كل متجر عليه تُفعَّل له الشركات التي فعّلتها المنصة
 * في /admin/shipping، بسعر المنصة + هامشه الحالي، ثم يتوقف الربط القديم. لا يتوقف قبل أن تُفعَّل له شركة واحدة على الأقل،
 * فلا يفقد المتجر خيار الشحن، والشحنات القائمة عليه تكمل (السطر يبقى موقوفًا لا محذوفًا).
 * يعمل في ترحيل قاعدة البيانات، وكلما فعّلت المنصة شركة (فيُرحَّل ما بقي إن كانت القائمة فارغة وقت النشر).
 */
final class LegacyShipping
{
    /** @return int عدد المتاجر المرحَّلة */
    public static function migrate(): int
    {
        $catalog = PlatformCarrier::catalog();
        if ($catalog->isEmpty()) {
            return 0;
        }
        $done = 0;
        ShippingCarrier::where('code', PlatformTorod::CODE)->where('is_active', true)->get()
            ->each(function (ShippingCarrier $legacy) use ($catalog, &$done) {
                if (self::migrateOne($legacy, $catalog)) {
                    $done++;
                }
            });

        return $done;
    }

    private static function migrateOne(ShippingCarrier $legacy, Collection $catalog): bool
    {
        $margin = round((float) ($legacy->settings['margin'] ?? 0), 2);
        $rows = ShippingCarrier::where('online_store_id', $legacy->online_store_id)->get()->keyBy('code');
        $added = 0;
        foreach ($catalog as $pc) {
            $row = $rows[$pc->code] ?? null;
            // شركة فعّلها المتجر بنفسه (من القائمة أو بحسابه لديها) تبقى كما هي
            if ($row?->is_active) {
                $added++;

                continue;
            }
            $values = [
                'base_fee' => max(0, round((float) $pc->cost + $margin, 2)), 'base_weight' => (float) $pc->base_weight,
                'per_kg' => (float) $pc->cost_per_kg, 'item_weight' => (float) ($legacy->item_weight ?: 0.5),
                'free_over' => $legacy->free_over, 'eta' => $pc->eta, 'credentials' => null, 'test_mode' => false, 'is_active' => true,
                'settings' => ['via' => 'platform', 'pricing' => 'fixed', 'catalog' => true, 'type' => $legacy->settings['type'] ?? 'normal',
                    'cities' => $legacy->settings['cities'] ?? [], 'from_legacy' => true],
            ];
            $row ? $row->update($values) : ShippingCarrier::create($values + ['establishment_id' => $legacy->establishment_id, 'online_store_id' => $legacy->online_store_id, 'code' => $pc->code]);
            $added++;
        }
        if (! $added) {
            return false;
        }
        // مناطق التوصيل التي اختارت الربط القديم تأخذ الشركات التي حلّت محله
        OnlineStoreZone::where('online_store_id', $legacy->online_store_id)->get()
            ->filter(fn (OnlineStoreZone $z) => is_array($z->carriers) && in_array(PlatformTorod::CODE, $z->carriers, true))
            ->each(fn (OnlineStoreZone $z) => $z->update(['carriers' => array_values(array_unique([...$z->carriers, ...$catalog->pluck('code')->all()]))]));
        $legacy->forceFill(['is_active' => false, 'settings' => ['migrated_at' => now()->toIso8601String()] + ($legacy->settings ?? [])])->save();

        return true;
    }
}
