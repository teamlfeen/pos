<?php

namespace App\Support;

use App\Models\PartyPaymentMethod;

/** الآيبان السعودي (TAS-2953): التوحيد، والتحقق بالطول وخانة الفحص (ISO 13616 mod 97)، واستنتاج البنك، والعرض مقسّمًا */
class Iban
{
    public static function normalize(?string $iban): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', (string) $iban));
    }

    /** SA ثم 22 رقمًا، وباقي القسمة على 97 يساوي 1 */
    public static function valid(?string $iban): bool
    {
        $iban = self::normalize($iban);
        if (! preg_match('/^SA\d{22}$/', $iban)) {
            return false;
        }
        $digits = '';
        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $ch) {
            $digits .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
        }
        $rem = 0;
        foreach (str_split($digits, 7) as $part) {
            $rem = (int) ($rem.$part) % 97;
        }

        return $rem === 1;
    }

    public static function bank(?string $iban): ?string
    {
        return PartyPaymentMethod::bankFromIban(self::normalize($iban));
    }

    /** SA03 8000 0000 6080 1016 7519 */
    public static function format(?string $iban): string
    {
        return trim(chunk_split(self::normalize($iban), 4, ' '));
    }
}
