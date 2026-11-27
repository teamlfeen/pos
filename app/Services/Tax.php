<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Party;
use App\Models\Product;
use App\Models\TaxRate;

/**
 * نوع الضريبة الفعلي لسطر (نفس قاعدة لفين TaxRatePolicy): المنشأة غير المسجلة برقم ضريبي ما تحصّل ضريبة،
 * والمورد غير المسجل ما يحمّلنا ضريبة؛ غير كذا نوع الصنف أو النوع الافتراضي للمنشأة.
 *
 * @phpstan-type Line array{vat_rate: float, tax_category: string, tax_exemption_code: ?string, tax_exemption_reason: ?string}
 */
class Tax
{
    /** @var array<int, ?TaxRate> */
    private static array $defaults = [];

    public static function forSale(Product $product, Establishment $est): array
    {
        return $est->vat_number ? self::resolve($product, $est) : self::outOfScope('المنشأة غير مسجلة في ضريبة القيمة المضافة');
    }

    public static function forPurchase(Product $product, Establishment $est, Party $supplier, ?float $override = null): array
    {
        if (! $supplier->vat_number) {
            return self::outOfScope('المورد غير مسجل في ضريبة القيمة المضافة');
        }
        if ($override !== null) {
            return $override > 0 ? self::line('S', $override) : self::outOfScope('خارج نطاق الضريبة');
        }

        return self::resolve($product, $est);
    }

    public static function default(Establishment $est): ?TaxRate
    {
        return self::$defaults[$est->id] ??= TaxRate::where('establishment_id', $est->id)->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->first();
    }

    public static function flush(): void
    {
        self::$defaults = [];
    }

    private static function resolve(Product $product, Establishment $est): array
    {
        $t = $product->taxRate?->is_active ? $product->taxRate : self::default($est);
        if (! $t) {
            return self::line('S', (float) $est->vat_rate);
        }

        return self::line($t->category, $t->category === 'S' ? (float) $t->rate : 0.0, $t->exemption_code, $t->exemption_reason);
    }

    private static function outOfScope(string $reason): array
    {
        return self::line('O', 0, 'VATEX-SA-OOS', $reason);
    }

    private static function line(string $cat, float $rate, ?string $code = null, ?string $reason = null): array
    {
        return ['vat_rate' => $rate, 'tax_category' => $cat, 'tax_exemption_code' => $cat === 'S' ? null : $code, 'tax_exemption_reason' => $cat === 'S' ? null : $reason];
    }
}
