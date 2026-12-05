<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Product;

/**
 * البيع بأقل من التكلفة (TAS-3045): المالك يختار من «البيع والسياسات» السماح أو التنبيه أو المنع.
 * المقارنة بصافي سعر الوحدة بدون الضريبة (بعد الخصم) مع تكلفتها، والسعر المساوي للتكلفة ليس خسارة فلا يُنبَّه عليه.
 * الإعداد في establishments.settings.below_cost، والقديم block_below_cost (true = block) يُقرأ للمنشآت التي لم تختر بعد.
 */
class BelowCost
{
    public const MODES = [
        'allow' => ['مسموح', 'يبيع الكاشير بأي سعر دون تنبيه.'],
        'warn' => ['مسموح بعد تنبيه', 'تظهر للكاشير الخسارة قبل إصدار الفاتورة، ويتابع بعد تأكيدها.'],
        'block' => ['ممنوع إلا بموافقة مدير', 'لا يبيع الكاشير بخسارة، والمالك والمدير بلا حد خصم يتجاوزانه.'],
    ];

    public static function mode(?Establishment $est): string
    {
        $s = $est?->settings ?? [];
        $m = $s['below_cost'] ?? null;

        return is_string($m) && isset(self::MODES[$m]) ? $m : (! empty($s['block_below_cost']) ? 'block' : 'allow');
    }

    /** الإعداد بصيغة الحفظ: below_cost مع block_below_cost المتوافق معه (لمن يقرأ القديم) */
    public static function settings(string $mode): array
    {
        return ['below_cost' => $mode, 'block_below_cost' => $mode === 'block'];
    }

    /** أسطر SaleService::priceLines التي صافي وحدتها تحت تكلفتها */
    public static function lines(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $qty = max(0.0001, (float) $l['quantity']);
            $net = (float) $l['net'] / $qty;
            $cost = (float) ($l['unit_cost'] ?? 0);
            if ($cost > 0 && $net < $cost - 0.005) {
                $out[] = ['name' => $l['name'], 'price' => round((float) $l['line_total'] / $qty, 2), 'net' => round($net, 2), 'cost' => round($cost, 2),
                    'discounted' => (float) ($l['discount'] ?? 0) > 0, 'vat' => (float) ($l['vat'] ?? 0) > 0];
            }
        }

        return $out;
    }

    /** سعر الصنف (أو سعر مقترح له) مقارنة بتكلفته: null إن لم يكن تحتها */
    public static function product(Product $p, Establishment $est, ?float $price = null, ?float $cost = null): ?array
    {
        $price ??= (float) $p->price;
        $cost ??= (float) $p->cost;
        if ($cost <= 0 || $price <= 0) {
            return null;
        }
        $rate = (float) (Tax::forSale($p, $est)['vat_rate'] ?? 0);
        $calc = Pricing::line(1, $price, 0, $rate, (bool) $est->prices_include_vat);

        return self::lines([['name' => $p->name, 'quantity' => 1, 'net' => $calc['unit_price'], 'line_total' => $calc['line_total'], 'vat' => $calc['vat'], 'unit_cost' => $cost]])[0] ?? null;
    }

    /** الرسالة الموحدة: السعر كما يراه الكاشير، وصافيه بدون الضريبة إن اختلف، والتكلفة */
    public static function message(array $row): string
    {
        $f = fn ($v) => number_format((float) $v, 2);
        if ($row['vat'] && abs($row['price'] - $row['net']) > 0.004) {
            return __($row['discounted'] ? '«:name» بأقل من تكلفته: سعره بعد الخصم :price شاملًا الضريبة، أي :net بدونها، والتكلفة :cost.' : '«:name» بأقل من تكلفته: سعره :price شاملًا الضريبة، أي :net بدونها، والتكلفة :cost.',
                ['name' => $row['name'], 'price' => $f($row['price']), 'net' => $f($row['net']), 'cost' => $f($row['cost'])]);
        }

        return __($row['discounted'] ? '«:name» بأقل من تكلفته: سعره بعد الخصم :net والتكلفة :cost.' : '«:name» بأقل من تكلفته: سعره :net والتكلفة :cost.',
            ['name' => $row['name'], 'net' => $f($row['net']), 'cost' => $f($row['cost'])]);
    }

    /** رسائل كل الأسطر (حتى 5) لنافذة التنبيه */
    public static function messages(array $rows): array
    {
        $out = array_map([self::class, 'message'], array_slice($rows, 0, 5));
        if (count($rows) > 5) {
            $out[] = __('و:n أصناف أخرى.', ['n' => count($rows) - 5]);
        }

        return $out;
    }
}
