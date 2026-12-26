<?php

namespace App\Security;

use Illuminate\Http\Request;

/**
 * خادم WebAuthn لمفاتيح المرور (TAS-3783) بلا مكتبات: PHP وext-openssl فقط.
 *
 * - التحدي 32 بايتًا عشوائيًا (base64url) في الجلسة لغرض محدد (تسجيل أو دخول، تاجر أو عميل متجر)، صالح 5 دقائق ولمرة واحدة:
 *   يُسحب من الجلسة عند أول تحقق، نجح أم فشل.
 * - rp.id = نطاق الطلب نفسه، والأصل (origin) يجب أن يساوي scheme+host الطلب، فلا يصلح مفتاح نطاق على نطاق آخر.
 * - التسجيل: clientDataJSON (النوع والتحدي والأصل)، وattestationObject (CBOR): ‏rpIdHash وعلامة UP، ومفتاح COSE ‏(ES256 ‏-7 أو RS256 ‏-257)
 *   يتحوّل إلى PEM ‏(SPKI DER). الشهادة: none، وpacked (ذاتية أو x5c يُتحقق من توقيعها دون سلسلة الثقة)، وغيرهما يُعامل كـ none
 *   لأننا نطلب attestation "none" ولا نعتمد على مصدر المفتاح.
 * - الدخول: الفحوص نفسها، ثم التوقيع على authData || sha256(clientDataJSON) بـ openssl_verify، وعدّاد التوقيع يجب أن يتقدّم إن لم يكن صفرًا.
 */
class WebAuthn
{
    public const ES256 = -7;

    public const RS256 = -257;

    public const TTL_SECONDS = 300;

    public const TIMEOUT_MS = 120000;

    private const FLAG_UP = 0x01;

    private const FLAG_UV = 0x04;

    private const FLAG_AT = 0x40;

    // ── الخيارات ─────────────────────────────────────────────────────────

    /**
     * خيارات navigator.credentials.create.
     *
     * @param  array{id:string,name:string,displayName:string}  $user  id = معرّف ثابت غير كاشف (bytes)
     * @param  list<string>  $exclude  معرّفات المفاتيح المسجّلة (base64url) فلا يُسجَّل المفتاح نفسه مرتين
     */
    public static function creationOptions(Request $request, string $purpose, array $user, string $rpName, array $exclude = []): array
    {
        return [
            'challenge' => self::challenge($request, $purpose),
            'rp' => ['id' => self::rpId($request), 'name' => $rpName],
            'user' => ['id' => self::b64u($user['id']), 'name' => $user['name'], 'displayName' => $user['displayName']],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => self::ES256], ['type' => 'public-key', 'alg' => self::RS256]],
            'timeout' => self::TIMEOUT_MS,
            'attestation' => 'none',
            'authenticatorSelection' => ['residentKey' => 'preferred', 'requireResidentKey' => false, 'userVerification' => 'preferred'],
            'excludeCredentials' => array_map(fn ($id) => ['type' => 'public-key', 'id' => $id], array_values($exclude)),
        ];
    }

    /** خيارات navigator.credentials.get: بلا allowCredentials (مفاتيح قابلة للاكتشاف، بلا اسم مستخدم) */
    public static function requestOptions(Request $request, string $purpose): array
    {
        return [
            'challenge' => self::challenge($request, $purpose),
            'rpId' => self::rpId($request),
            'timeout' => self::TIMEOUT_MS,
            'userVerification' => 'preferred',
            'allowCredentials' => [],
        ];
    }

    public static function rpId(Request $request): string
    {
        return strtolower($request->getHost());
    }

    public static function origin(Request $request): string
    {
        return strtolower($request->getSchemeAndHttpHost());
    }

    // ── التسجيل ─────────────────────────────────────────────────────────

    /**
     * يتحقق من رد navigator.credentials.create، ويرجع ما يُحفظ.
     *
     * @return array{credential_id:string,credential_hash:string,public_key:string,alg:int,sign_count:int,transports:?array,aaguid:?string,user_verified:bool,rp_id:string}
     */
    public static function verifyRegistration(Request $request, string $purpose, array $credential): array
    {
        $challenge = self::takeChallenge($request, $purpose);
        $response = (array) ($credential['response'] ?? []);
        $rawId = self::b64uDecode((string) ($credential['rawId'] ?? $credential['id'] ?? ''));
        if (($credential['type'] ?? 'public-key') !== 'public-key' || $rawId === '' || strlen($rawId) > 1023) {
            throw new WebAuthnException('invalid', 'bad credential id');
        }
        $clientJson = self::b64uDecode((string) ($response['clientDataJSON'] ?? ''));
        self::checkClientData($request, $clientJson, 'webauthn.create', $challenge);

        $att = Cbor::decode(self::b64uDecode((string) ($response['attestationObject'] ?? '')));
        if (! is_array($att) || ! is_string($att['authData'] ?? null) || ! is_string($att['fmt'] ?? null) || ! is_array($att['attStmt'] ?? null)) {
            throw new WebAuthnException('invalid', 'bad attestation object');
        }
        $auth = self::parseAuthData($att['authData'], true);
        self::checkAuthData($request, $auth);
        if (! hash_equals($auth['credentialId'], $rawId)) {
            throw new WebAuthnException('invalid', 'credential id mismatch');
        }
        [$pem, $alg] = self::coseToPem($auth['cose']);
        self::checkAttestation($att['fmt'], $att['attStmt'], $att['authData'].hash('sha256', $clientJson, true), $pem, $alg);

        $transports = array_values(array_filter((array) ($response['transports'] ?? []), fn ($t) => is_string($t) && preg_match('/^[a-z-]{2,20}$/', $t)));
        $aaguid = bin2hex($auth['aaguid']);

        return [
            'credential_id' => self::b64u($rawId),
            'credential_hash' => hash('sha256', $rawId),
            'public_key' => $pem,
            'alg' => $alg,
            'sign_count' => $auth['signCount'],
            'transports' => $transports ? array_slice($transports, 0, 8) : null,
            'aaguid' => trim($aaguid, '0') === '' ? null : vsprintf('%s-%s-%s-%s-%s', [substr($aaguid, 0, 8), substr($aaguid, 8, 4), substr($aaguid, 12, 4), substr($aaguid, 16, 4), substr($aaguid, 20)]),
            'user_verified' => $auth['uv'],
            'rp_id' => self::rpId($request),
        ];
    }

    // ── الدخول ──────────────────────────────────────────────────────────

    /** بصمة معرّف المفتاح في رد navigator.credentials.get (للبحث عنه في الجدول) */
    public static function credentialHash(array $credential): string
    {
        $raw = self::b64uDecode((string) ($credential['rawId'] ?? $credential['id'] ?? ''));
        if ($raw === '' || strlen($raw) > 1023) {
            throw new WebAuthnException('invalid', 'bad credential id');
        }

        return hash('sha256', $raw);
    }

    /**
     * يتحقق من رد navigator.credentials.get. $find(credential_hash, rp_id) يرجع المفتاح المحفوظ (public_key، sign_count، flagged_at)
     * أو null. التحدي يُستهلك قبل أي شيء. يرجع [المفتاح المحفوظ، عدّاد التوقيع الجديد، هل تحقق المستخدم (UV)].
     *
     * @param  \Closure(string,string):(object|null)  $find
     * @return array{0:object,1:int,2:bool}
     */
    public static function verifyAssertion(Request $request, string $purpose, array $credential, \Closure $find): array
    {
        $challenge = self::takeChallenge($request, $purpose);
        if (($credential['type'] ?? 'public-key') !== 'public-key') {
            throw new WebAuthnException('invalid', 'bad type');
        }
        $stored = $find(self::credentialHash($credential), self::rpId($request));
        if (! $stored) {
            throw new WebAuthnException('unknown', 'credential not registered for this relying party');
        }
        if ($stored->flagged_at ?? null) {
            throw new WebAuthnException('flagged', 'credential is flagged');
        }
        $response = (array) ($credential['response'] ?? []);
        $clientJson = self::b64uDecode((string) ($response['clientDataJSON'] ?? ''));
        self::checkClientData($request, $clientJson, 'webauthn.get', $challenge);
        $authData = self::b64uDecode((string) ($response['authenticatorData'] ?? ''));
        $auth = self::parseAuthData($authData, false);
        self::checkAuthData($request, $auth);

        $signature = self::b64uDecode((string) ($response['signature'] ?? ''));
        if ($signature === '' || ! self::verifySignature($authData.hash('sha256', $clientJson, true), $signature, (string) $stored->public_key)) {
            throw new WebAuthnException('invalid', 'bad signature');
        }
        $old = (int) $stored->sign_count;
        if (($auth['signCount'] !== 0 || $old !== 0) && $auth['signCount'] <= $old) {
            throw new WebAuthnException('counter', 'sign count did not increase');
        }

        return [$stored, $auth['signCount'], $auth['uv']];
    }

    // ── الفحوص ──────────────────────────────────────────────────────────

    private static function checkClientData(Request $request, string $json, string $type, string $challenge): void
    {
        $c = json_decode($json, true);
        if (! is_array($c) || ($c['type'] ?? null) !== $type) {
            throw new WebAuthnException('invalid', 'clientData type');
        }
        $got = self::b64uDecode((string) ($c['challenge'] ?? ''));
        if ($got === '' || ! hash_equals(self::b64uDecode($challenge), $got)) {
            throw new WebAuthnException('invalid', 'clientData challenge');
        }
        if (! is_string($c['origin'] ?? null) || strtolower(rtrim($c['origin'], '/')) !== self::origin($request)) {
            throw new WebAuthnException('invalid', 'clientData origin');
        }
        if (($c['crossOrigin'] ?? false) === true) {
            throw new WebAuthnException('invalid', 'cross-origin request');
        }
    }

    /** @param array{rpIdHash:string,up:bool} $auth */
    private static function checkAuthData(Request $request, array $auth): void
    {
        if (! hash_equals(hash('sha256', self::rpId($request), true), $auth['rpIdHash'])) {
            throw new WebAuthnException('invalid', 'rpIdHash');
        }
        if (! $auth['up']) {
            throw new WebAuthnException('invalid', 'user not present');
        }
    }

    /** @return array{rpIdHash:string,up:bool,uv:bool,signCount:int,aaguid:string,credentialId:string,cose:?array} */
    public static function parseAuthData(string $data, bool $attested): array
    {
        if (strlen($data) < 37) {
            throw new WebAuthnException('invalid', 'authData too short');
        }
        $flags = ord($data[32]);
        $out = [
            'rpIdHash' => substr($data, 0, 32), 'up' => (bool) ($flags & self::FLAG_UP), 'uv' => (bool) ($flags & self::FLAG_UV),
            'signCount' => unpack('N', substr($data, 33, 4))[1], 'aaguid' => '', 'credentialId' => '', 'cose' => null,
        ];
        if (! $attested) {
            return $out;
        }
        if (! ($flags & self::FLAG_AT) || strlen($data) < 55) {
            throw new WebAuthnException('invalid', 'no attested credential data');
        }
        $out['aaguid'] = substr($data, 37, 16);
        $len = unpack('n', substr($data, 53, 2))[1];
        if ($len < 1 || $len > 1023 || strlen($data) < 55 + $len) {
            throw new WebAuthnException('invalid', 'credential id length');
        }
        $out['credentialId'] = substr($data, 55, $len);
        $offset = 55 + $len;
        $cose = Cbor::decodeAt($data, $offset);
        if (! is_array($cose)) {
            throw new WebAuthnException('invalid', 'COSE key');
        }
        $out['cose'] = $cose;

        return $out;
    }

    private static function checkAttestation(string $fmt, array $stmt, string $signed, string $credentialPem, int $credentialAlg): void
    {
        if ($fmt === 'none') {
            if ($stmt !== []) {
                throw new WebAuthnException('invalid', 'none attestation with a statement');
            }

            return;
        }
        if ($fmt !== 'packed') {
            return; // طلبنا attestation "none": صيغ المصنّعين الأخرى لا يُعتمد عليها، فتُعامل كـ none
        }
        $alg = $stmt['alg'] ?? null;
        $sig = $stmt['sig'] ?? null;
        if (! in_array($alg, [self::ES256, self::RS256], true) || ! is_string($sig) || $sig === '') {
            throw new WebAuthnException('invalid', 'packed statement');
        }
        if (isset($stmt['x5c'])) {
            $cert = is_array($stmt['x5c']) && is_string($stmt['x5c'][0] ?? null) ? $stmt['x5c'][0] : throw new WebAuthnException('invalid', 'x5c');
            $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($cert), 64, "\n")."-----END CERTIFICATE-----\n";
            $key = openssl_pkey_get_public($pem);
        } else {
            if ($alg !== $credentialAlg) {
                throw new WebAuthnException('invalid', 'self attestation alg');
            }
            $key = openssl_pkey_get_public($credentialPem);
        }
        if (! $key || openssl_verify($signed, $sig, $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new WebAuthnException('invalid', 'packed signature');
        }
    }

    private static function verifySignature(string $data, string $signature, string $pem): bool
    {
        $key = openssl_pkey_get_public($pem);

        return $key && openssl_verify($data, $signature, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    // ── مفاتيح COSE ─────────────────────────────────────────────────────

    /** @return array{0:string,1:int} [PEM، الخوارزمية] */
    public static function coseToPem(array $cose): array
    {
        $kty = $cose[1] ?? null;
        $alg = $cose[3] ?? null;
        if ($kty === 2 && $alg === self::ES256) {
            $x = $cose[-2] ?? null;
            $y = $cose[-3] ?? null;
            if (($cose[-1] ?? null) !== 1 || ! is_string($x) || ! is_string($y) || strlen($x) !== 32 || strlen($y) !== 32) {
                throw new WebAuthnException('invalid', 'EC2 key');
            }
            // SPKI لـ P-256: ‏id-ecPublicKey + prime256v1، ثم النقطة غير المضغوطة
            $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200')."\x04".$x.$y;
        } elseif ($kty === 3 && $alg === self::RS256) {
            $n = $cose[-1] ?? null;
            $e = $cose[-2] ?? null;
            if (! is_string($n) || ! is_string($e) || strlen($n) < 256 || strlen($n) > 1024 || $e === '' || strlen($e) > 8) {
                throw new WebAuthnException('invalid', 'RSA key');
            }
            $rsa = self::der(0x30, self::derInt($n).self::derInt($e));
            $der = self::der(0x30, self::der(0x30, hex2bin('06092a864886f70d0101010500')).self::der(0x03, "\x00".$rsa));
        } else {
            throw new WebAuthnException('invalid', 'unsupported key type or algorithm');
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
        if (! openssl_pkey_get_public($pem)) {
            throw new WebAuthnException('invalid', 'public key rejected by openssl');
        }

        return [$pem, $alg];
    }

    private static function der(int $tag, string $body): string
    {
        $len = strlen($body);
        if ($len < 0x80) {
            return chr($tag).chr($len).$body;
        }
        $bytes = ltrim(pack('N', $len), "\x00");

        return chr($tag).chr(0x80 | strlen($bytes)).$bytes.$body;
    }

    private static function derInt(string $unsigned): string
    {
        $v = ltrim($unsigned, "\x00");
        if ($v === '' || ord($v[0]) & 0x80) {
            $v = "\x00".$v;
        }

        return self::der(0x02, $v);
    }

    // ── التحدي ──────────────────────────────────────────────────────────

    private static function challenge(Request $request, string $purpose): string
    {
        $c = self::b64u(random_bytes(32));
        $request->session()->put(self::key($purpose), ['c' => $c, 'exp' => now()->getTimestamp() + self::TTL_SECONDS, 'rp' => self::rpId($request)]);

        return $c;
    }

    /** يسحب التحدي من الجلسة (مرة واحدة)، ويرفض المنتهي أو المولَّد لنطاق آخر */
    private static function takeChallenge(Request $request, string $purpose): string
    {
        $s = $request->session()->pull(self::key($purpose));
        if (! is_array($s) || empty($s['c']) || ($s['exp'] ?? 0) < now()->getTimestamp() || ($s['rp'] ?? null) !== self::rpId($request)) {
            throw new WebAuthnException('expired', 'challenge missing, used or expired');
        }

        return $s['c'];
    }

    private static function key(string $purpose): string
    {
        return 'webauthn.'.$purpose;
    }

    // ── base64url ───────────────────────────────────────────────────────

    public static function b64u(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function b64uDecode(string $text): string
    {
        if ($text === '' || ! preg_match('/^[A-Za-z0-9_\-+\/]+={0,2}$/', $text)) {
            return '';
        }
        $out = base64_decode(strtr($text, '-_', '+/'), true);

        return $out === false ? '' : $out;
    }
}
