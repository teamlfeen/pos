<?php

namespace App\Support;

/**
 * قراءة JWT والتحقق من توقيع RS256/384/512 بمفتاح JWK (n, e) — لرمز نفاذ (TAS-2961) دون مكتبة إضافية.
 * verify يعيد الحمولة إن صحّ التوقيع وكانت مدة الرمز سارية (بسماح دقيقتين)، وإلا null.
 */
class Jwt
{
    private const ALGOS = ['RS256' => OPENSSL_ALGO_SHA256, 'RS384' => OPENSSL_ALGO_SHA384, 'RS512' => OPENSSL_ALGO_SHA512];

    /** @return array{0: array, 1: array, 2: string, 3: string}|null الرأس والحمولة والتوقيع والجزء الموقّع */
    public static function parse(string $token): ?array
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 3) {
            return null;
        }
        $header = json_decode((string) self::b64($parts[0]), true);
        $payload = json_decode((string) self::b64($parts[1]), true);
        $sig = self::b64($parts[2]);

        return is_array($header) && is_array($payload) && $sig !== null ? [$header, $payload, $sig, $parts[0].'.'.$parts[1]] : null;
    }

    /**
     * @param  list<array{kty?: string, kid?: string, n?: string, e?: string}>  $keys
     */
    public static function verify(string $token, array $keys, ?int $now = null, int $leeway = 120): ?array
    {
        [$header, $payload, $sig, $signed] = self::parse($token) ?? [null, null, null, null];
        $algo = self::ALGOS[$header['alg'] ?? ''] ?? null;
        if (! $header || ! $algo || blank($header['kid'] ?? null)) {
            return null;
        }
        $jwk = collect($keys)->first(fn ($k) => ($k['kid'] ?? null) === $header['kid'] && strtoupper($k['kty'] ?? '') === 'RSA');
        $pem = $jwk ? self::pem((string) ($jwk['n'] ?? ''), (string) ($jwk['e'] ?? '')) : null;
        if (! $pem || openssl_verify($signed, $sig, $pem, $algo) !== 1) {
            return null;
        }
        $now ??= time();
        if ((isset($payload['exp']) && $payload['exp'] < $now - $leeway) || (isset($payload['nbf']) && $payload['nbf'] > $now + $leeway)) {
            return null;
        }

        return $payload;
    }

    /** مفتاح RSA العام بصيغة PEM من n وe (base64url) */
    public static function pem(string $n, string $e): ?string
    {
        $n = self::b64($n);
        $e = self::b64($e);
        if (! $n || ! $e) {
            return null;
        }
        $int = function (string $b): string {
            $b = ord($b[0]) > 0x7F ? "\x00".$b : $b;

            return "\x02".self::len(strlen($b)).$b;
        };
        $rsa = $int($n).$int($e);
        $rsa = "\x30".self::len(strlen($rsa)).$rsa;
        $bits = "\x03".self::len(strlen($rsa) + 1)."\x00".$rsa;
        $algo = "\x30\x0D\x06\x09\x2A\x86\x48\x86\xF7\x0D\x01\x01\x01\x05\x00";
        $der = "\x30".self::len(strlen($algo.$bits)).$algo.$bits;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private static function len(int $n): string
    {
        if ($n < 0x80) {
            return chr($n);
        }
        $b = ltrim(pack('N', $n), "\x00");

        return chr(0x80 | strlen($b)).$b;
    }

    private static function b64(string $s): ?string
    {
        $r = base64_decode(strtr($s, '-_', '+/').str_repeat('=', (4 - strlen($s) % 4) % 4), true);

        return $r === false ? null : $r;
    }
}
