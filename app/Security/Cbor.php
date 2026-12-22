<?php

namespace App\Security;

/**
 * مفكك CBOR (RFC 8949) بالقدر الذي يحتاجه WebAuthn (TAS-3783): الأعداد، والنصوص والبايتات، والمصفوفات والخرائط،
 * والقيم البسيطة (false/true/null) والكسور، والوسوم تُتخطى إلى قيمتها. الأطوال غير المحددة غير مقبولة (المفاتيح لا تستعملها).
 * النص والبايتات كلاهما سلسلة PHP. decode() يرفض أي بايت زائد بعد القيمة، وdecodeAt() يرجع موضع النهاية (لمفتاح COSE داخل authData).
 */
class Cbor
{
    private const MAX_DEPTH = 16;

    public static function decode(string $data): mixed
    {
        $offset = 0;
        $value = self::item($data, $offset, 0);
        if ($offset !== strlen($data)) {
            throw new WebAuthnException('invalid', 'CBOR: trailing bytes');
        }

        return $value;
    }

    /** يفك قيمة واحدة تبدأ عند $offset، ويقدّمه إلى ما بعدها */
    public static function decodeAt(string $data, int &$offset): mixed
    {
        return self::item($data, $offset, 0);
    }

    private static function item(string $d, int &$o, int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw new WebAuthnException('invalid', 'CBOR: too deep');
        }
        $byte = ord(self::take($d, $o, 1));
        $major = $byte >> 5;
        $info = $byte & 0x1F;

        if ($major === 7) {
            return match ($info) {
                20 => false, 21 => true, 22, 23 => null,
                25 => self::half(self::take($d, $o, 2)),
                26 => unpack('G', self::take($d, $o, 4))[1],
                27 => unpack('E', self::take($d, $o, 8))[1],
                default => $info < 20 ? $info : throw new WebAuthnException('invalid', 'CBOR: unsupported simple value'),
            };
        }
        $n = self::length($d, $o, $info);

        switch ($major) {
            case 0: return $n;
            case 1: return -1 - $n;
            case 2:
            case 3: return self::take($d, $o, $n);
            case 4:
                $list = [];
                for ($i = 0; $i < $n; $i++) {
                    $list[] = self::item($d, $o, $depth + 1);
                }

                return $list;
            case 5:
                $map = [];
                for ($i = 0; $i < $n; $i++) {
                    $key = self::item($d, $o, $depth + 1);
                    if (! is_int($key) && ! is_string($key)) {
                        throw new WebAuthnException('invalid', 'CBOR: unsupported map key');
                    }
                    $map[$key] = self::item($d, $o, $depth + 1);
                }

                return $map;
            default: // 6: وسم، والقيمة بعده
                return self::item($d, $o, $depth + 1);
        }
    }

    private static function length(string $d, int &$o, int $info): int
    {
        return match (true) {
            $info < 24 => $info,
            $info === 24 => ord(self::take($d, $o, 1)),
            $info === 25 => unpack('n', self::take($d, $o, 2))[1],
            $info === 26 => unpack('N', self::take($d, $o, 4))[1],
            $info === 27 => self::uint64(self::take($d, $o, 8)),
            default => throw new WebAuthnException('invalid', 'CBOR: indefinite length is not supported'),
        };
    }

    private static function uint64(string $bytes): int
    {
        $v = unpack('J', $bytes)[1];
        if ($v < 0) {
            throw new WebAuthnException('invalid', 'CBOR: integer too large');
        }

        return $v;
    }

    private static function take(string $d, int &$o, int $n): string
    {
        if ($n < 0 || $o + $n > strlen($d)) {
            throw new WebAuthnException('invalid', 'CBOR: unexpected end of data');
        }
        $out = substr($d, $o, $n);
        $o += $n;

        return $out;
    }

    private static function half(string $bytes): float
    {
        $h = unpack('n', $bytes)[1];
        $exp = ($h >> 10) & 0x1F;
        $mant = $h & 0x3FF;
        $val = match (true) {
            $exp === 0 => $mant * 2 ** -24,
            $exp === 31 => $mant ? NAN : INF,
            default => (1 + $mant / 1024) * 2 ** ($exp - 15),
        };

        return $h & 0x8000 ? -$val : $val;
    }
}
