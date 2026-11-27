<?php

namespace App\Zatca;

/** قارئ DER بسيط يكفي لاستخراج حقول الشهادة */
class Der
{
    /** @return array{0:int, 1:array{tag:int, value:string, raw:string}} الموضع التالي + العنصر */
    public static function read(string $data, int $pos): array
    {
        $start = $pos;
        $tag = ord($data[$pos++]);
        $len = ord($data[$pos++]);
        if ($len & 0x80) {
            $n = $len & 0x7F;
            $len = 0;
            for ($k = 0; $k < $n; $k++) {
                $len = ($len << 8) | ord($data[$pos++]);
            }
        }

        return [$pos + $len, ['tag' => $tag, 'value' => substr($data, $pos, $len), 'raw' => substr($data, $start, $pos + $len - $start)]];
    }

    /** @return list<array{tag:int, value:string, raw:string}> */
    public static function children(string $data): array
    {
        $out = [];
        for ($pos = 0; $pos < strlen($data);) {
            [$pos, $el] = self::read($data, $pos);
            $out[] = $el;
        }

        return $out;
    }

    public static function oid(string $bytes): string
    {
        $first = ord($bytes[0]);
        $parts = [intdiv($first, 40), $first % 40];
        $v = 0;
        for ($i = 1; $i < strlen($bytes); $i++) {
            $b = ord($bytes[$i]);
            $v = ($v << 7) | ($b & 0x7F);
            if (! ($b & 0x80)) {
                $parts[] = $v;
                $v = 0;
            }
        }

        return implode('.', $parts);
    }

    /** عدد صحيح كبير (بايتات big-endian) إلى نص عشري بدون امتدادات */
    public static function bigToDecimal(string $bytes): string
    {
        $dec = '0';
        foreach (str_split($bytes) as $byte) {
            $carry = ord($byte);
            $result = '';
            // dec = dec * 256 + carry
            for ($i = strlen($dec) - 1; $i >= 0; $i--) {
                $carry += ((int) $dec[$i]) * 256;
                $result = ($carry % 10).$result;
                $carry = intdiv($carry, 10);
            }
            while ($carry > 0) {
                $result = ($carry % 10).$result;
                $carry = intdiv($carry, 10);
            }
            $dec = ltrim($result, '0') ?: '0';
        }

        return $dec;
    }
}
