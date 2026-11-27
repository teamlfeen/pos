<?php

namespace App\Zatca;

use RuntimeException;

/** QR المرحلة الثانية: TLV (وسم بايت، طول بايت، قيمة) للوسوم 1..9 ثم base64 */
class Qr
{
    /** @param array<int, string> $tags */
    public static function encode(array $tags): string
    {
        $out = '';
        foreach ($tags as $tag => $value) {
            $value = (string) $value;
            if (strlen($value) > 255) {
                throw new RuntimeException("قيمة الوسم $tag أطول من 255 بايت.");
            }
            $out .= chr($tag).chr(strlen($value)).$value;
        }

        return base64_encode($out);
    }

    /** @return array<int, string> */
    public static function decode(string $b64): array
    {
        $raw = base64_decode($b64);
        $tags = [];
        for ($i = 0; $i + 1 < strlen($raw);) {
            $tag = ord($raw[$i]);
            $len = ord($raw[$i + 1]);
            $tags[$tag] = substr($raw, $i + 2, $len);
            $i += 2 + $len;
        }

        return $tags;
    }
}
