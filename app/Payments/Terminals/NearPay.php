<?php

namespace App\Payments\Terminals;

use App\Models\PaymentTerminal;
use InvalidArgumentException;

/**
 * نير باي (Terminal SDK، TAS-4030): الدفع بالبطاقة على جوال الموظف. إعداد التاجر في connection المشفّر للجهاز:
 * np_env (sandbox|production)، وnp_login (jwt = الخادم يوقّع دخول الجهاز | otp = الموظف يدخل بجواله)،
 * وnp_owner (client|merchant حسب لوحة نير باي)، وnp_uuid (Client Key أو Merchant UUID)، وnp_key (pos_key.pem).
 */
class NearPay
{
    public const ENVIRONMENTS = ['sandbox' => 'تجريبي (Sandbox)', 'production' => 'حقيقي (Production)'];

    public const LOGINS = ['jwt' => 'تلقائي من الخادم (JWT)', 'otp' => 'يدخل الموظف برمز يصل جواله (OTP)'];

    public const OWNERS = ['client' => 'لوحة العميل (Client UUID)', 'merchant' => 'لوحة التاجر (Merchant UUID)'];

    public static function environment(PaymentTerminal $terminal): string
    {
        $env = $terminal->connection['np_env'] ?? config('nearpay.environment', 'sandbox');

        return isset(self::ENVIRONMENTS[$env]) ? $env : 'sandbox';
    }

    public static function login(PaymentTerminal $terminal): string
    {
        return ($terminal->connection['np_login'] ?? 'jwt') === 'otp' ? 'otp' : 'jwt';
    }

    /** الدخول التلقائي يحتاج مفتاح التوقيع ومعرّف اللوحة، وOTP لا يحتاج شيئًا من الخادم */
    public static function ready(PaymentTerminal $terminal): bool
    {
        $c = $terminal->connection ?? [];

        return self::login($terminal) === 'otp' || (filled($c['np_key'] ?? null) && filled($c['np_uuid'] ?? null));
    }

    /** ما يحتاجه التطبيق لتهيئة Terminal SDK والدخول إلى الجهاز (بلا المفتاح الخاص) */
    public static function appConfig(PaymentTerminal $terminal): array
    {
        $login = self::login($terminal);

        return [
            'provider' => 'nearpay',
            'environment' => self::environment($terminal),
            'country' => 'SA',
            'tid' => $terminal->terminal_id,
            'login' => $login,
            'jwt' => $login === 'jwt' && self::ready($terminal) ? self::jwt($terminal) : null,
            'google_cloud_project_number' => config('nearpay.google_cloud_project_number'),
            'huawei_safety_detect_key' => config('nearpay.huawei_safety_detect_key'),
            'timeout' => (int) config('nearpay.timeout', 120),
            'reverse_seconds' => (int) config('nearpay.reverse_seconds', 60),
        ];
    }

    /** JWT دخول الجهاز كما في توثيق نير باي: data {ops: auth، client_uuid أو merchant_uuid، terminal_id} موقّع RS256 */
    public static function jwt(PaymentTerminal $terminal): string
    {
        $c = $terminal->connection ?? [];
        $owner = ($c['np_owner'] ?? 'client') === 'merchant' ? 'merchant_uuid' : 'client_uuid';

        return self::sign(['data' => ['ops' => 'auth', $owner => (string) $c['np_uuid'], 'terminal_id' => (string) $terminal->terminal_id], 'iat' => time()], (string) $c['np_key']);
    }

    public static function sign(array $payload, string $pem): string
    {
        $key = openssl_pkey_get_private($pem);
        if ($key === false) {
            throw new InvalidArgumentException('مفتاح توقيع نير باي غير صالح.');
        }
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $input = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode($payload, JSON_UNESCAPED_SLASHES));
        openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256);

        return $input.'.'.$b64($signature);
    }

    /** مفتاح RSA خاص بصيغة PEM (ملف pos_key.pem من صفحة Credentials في لوحة نير باي) */
    public static function validKey(string $pem): bool
    {
        $key = @openssl_pkey_get_private($pem);

        return $key !== false && (openssl_pkey_get_details($key)['type'] ?? null) === OPENSSL_KEYTYPE_RSA;
    }
}
