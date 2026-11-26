<?php

namespace App\Services;

/** حساب سطر: السعر قد يكون شامل الضريبة أو لا حسب إعداد المنشأة */
class Pricing
{
    /**
     * @return array{unit_price: float, discount: float, vat: float, line_total: float, net: float}
     */
    public static function line(float $quantity, float $price, float $discount, float $vatRate, bool $priceIncludesVat): array
    {
        $r = $vatRate / 100;
        $gross = round($quantity * $price - $discount, 2);

        if ($priceIncludesVat) {
            $net = round($gross / (1 + $r), 2);
            $vat = round($gross - $net, 2);
            $total = $gross;
            $unitNet = $price / (1 + $r);
        } else {
            $net = $gross;
            $vat = round($net * $r, 2);
            $total = round($net + $vat, 2);
            $unitNet = $price;
        }

        return ['unit_price' => round($unitNet, 4), 'discount' => round($discount, 2), 'vat' => $vat, 'line_total' => $total, 'net' => $net];
    }
}
