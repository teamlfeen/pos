<?php

namespace App\Support;

use App\Models\Invoice;

/** QR الفاتورة حسب هيئة الزكاة (المرحلة الأولى): TLV ثم base64 */
class ZatcaQr
{
    public static function encode(string $seller, string $vatNumber, string $timestamp, string $total, string $vat): string
    {
        $tlv = '';
        foreach ([1 => $seller, 2 => $vatNumber, 3 => $timestamp, 4 => $total, 5 => $vat] as $tag => $value) {
            $tlv .= chr($tag).chr(strlen($value)).$value;
        }

        return base64_encode($tlv);
    }

    public static function forInvoice(Invoice $invoice): string
    {
        $est = $invoice->establishment;

        return self::encode(
            $est->name,
            (string) $est->vat_number,
            $invoice->issued_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            // الوسم 4 = المبلغ المستحق (BT-115) بعد خصم الدفعات المقدمة، والوسم 5 = ضريبة الفاتورة كاملة (BT-110)
            number_format(abs((float) $invoice->total - $invoice->prepaidDeducted()), 2, '.', ''),
            number_format(abs((float) $invoice->vat), 2, '.', ''),
        );
    }

    /** @return array<int, string> */
    public static function decode(string $base64): array
    {
        $raw = base64_decode($base64);
        $out = [];
        for ($i = 0; $i < strlen($raw);) {
            $tag = ord($raw[$i]);
            $len = ord($raw[$i + 1]);
            $out[$tag] = substr($raw, $i + 2, $len);
            $i += 2 + $len;
        }

        return $out;
    }
}
