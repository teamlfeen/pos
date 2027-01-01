<?php

namespace App\Platform;

use App\Models\Establishment;
use App\Models\PlatformSetting;

/**
 * نقاط لفين (TAS-3375): برنامج نقاط تحالفي على مستوى المنصة تفعّله إدارة لفين وحدها من /admin.
 * يكسب العميل بحسابه الموحّد في أي متجر مشارك ويستبدل في أي متجر مشارك. المتجر يدفع issue_fee عن كل نقطة يمنحها،
 * ويستحق point_value عن كل نقطة تُستبدل عنده، ويُسوّى الفرق شهريًا. والمتجر لا يستطيع تشغيل البرنامج بنفسه.
 */
class LfeenPoints
{
    public const KEY = 'lfeen_points';

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'earn_rate' => 1.0, // نقطة لكل ريال مدفوع
            'point_value' => 0.05, // ريال للنقطة عند الاستبدال
            'issue_fee' => 0.05, // ما يدفعه المتجر عن كل نقطة يمنحها
            'min_redeem' => 100, // أقل رصيد يُستبدل
            'max_redeem_pct' => 50, // أعلى نسبة من الفاتورة تُدفع بالنقاط
            'expiry_months' => 12, // صفر = لا تنتهي
            'stores' => 'all', // all | selected
            'store_ids' => [],
        ];
    }

    public static function settings(): array
    {
        $s = (PlatformSetting::get(self::KEY) ?: []) + self::defaults();
        // JSON يحفظ 2.0 عددًا صحيحًا: نعيد كل قيمة إلى نوع قيمتها الافتراضية
        foreach (self::defaults() as $k => $v) {
            $s[$k] = match (true) {
                is_bool($v) => (bool) $s[$k],
                is_float($v) => (float) $s[$k],
                is_int($v) => (int) $s[$k],
                is_array($v) => array_values(array_map('intval', (array) $s[$k])),
                default => (string) $s[$k],
            };
        }

        return $s;
    }

    public static function enabled(): bool
    {
        return (bool) self::settings()['enabled'];
    }

    /** المتجر مشارك: البرنامج مفعّل والمتجر ضمن المختارة (أو الكل)، والمتجر التجريبي لا يشارك */
    public static function participates(Establishment|int|null $store): bool
    {
        $s = self::settings();
        if (! $s['enabled'] || $store === null) {
            return false;
        }
        $store = $store instanceof Establishment ? $store : Establishment::find($store);
        if (! $store || $store->is_demo) {
            return false;
        }

        return $s['stores'] === 'all' || in_array($store->id, array_map('intval', $s['store_ids']), true);
    }

    public static function save(array $data): void
    {
        PlatformSetting::put(self::KEY, array_intersect_key($data, self::defaults()) + self::settings());
    }

    /** قيمة النقاط بالريال */
    public static function value(int $points): float
    {
        return round($points * (float) self::settings()['point_value'], 2);
    }
}
