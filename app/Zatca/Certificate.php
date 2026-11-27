<?php

namespace App\Zatca;

use RuntimeException;

/**
 * شهادة الهيئة: binarySecurityToken = base64 لنص base64-DER.
 * نحتاج منها: النص للتوقيع، المُصدِر بترتيب .NET (معكوس ومفصول بـ ", ")، الرقم التسلسلي عشري، المفتاح العام DER، وتوقيع الشهادة.
 */
class Certificate
{
    public readonly string $base64Der;

    public readonly string $der;

    public function __construct(string $binarySecurityToken)
    {
        $decoded = base64_decode($binarySecurityToken, true);
        // لو التوكن أصلاً base64(DER) نتقبله
        $this->base64Der = $decoded !== false && preg_match('/^[A-Za-z0-9+\/=\s]+$/', $decoded) ? trim($decoded) : $binarySecurityToken;
        $this->der = base64_decode($this->base64Der, true) ?: throw new RuntimeException('شهادة غير صالحة.');
    }

    public static function fromPem(string $pem): self
    {
        $b64 = preg_replace('/-----[^-]+-----|\s+/', '', $pem);

        return new self(base64_encode($b64));
    }

    public function pem(): string
    {
        return "-----BEGIN CERTIFICATE-----\n".chunk_split($this->base64Der, 64, "\n")."-----END CERTIFICATE-----\n";
    }

    /** [tbs, sigAlg, signature] */
    private function parts(): array
    {
        [, $cert] = Der::read($this->der, 0);

        return Der::children($cert['value']);
    }

    public function issuerName(): string
    {
        $tbs = Der::children($this->parts()[0]['value']);
        $i = $tbs[0]['tag'] === 0xA0 ? 1 : 0; // version اختياري
        $names = [
            '2.5.4.3' => 'CN', '2.5.4.6' => 'C', '2.5.4.7' => 'L', '2.5.4.8' => 'S', '2.5.4.10' => 'O', '2.5.4.11' => 'OU',
            '0.9.2342.19200300.100.1.25' => 'DC', '1.2.840.113549.1.9.1' => 'E', '2.5.4.5' => 'SERIALNUMBER',
        ];
        $rdns = [];
        foreach (Der::children($tbs[$i + 2]['value']) as $set) {
            foreach (Der::children($set['value']) as $atv) {
                [$oid, $val] = Der::children($atv['value']);
                $o = Der::oid($oid['value']);
                $rdns[] = ($names[$o] ?? 'OID.'.$o).'='.$val['value'];
            }
        }

        return implode(', ', array_reverse($rdns));
    }

    public function serialDecimal(): string
    {
        $tbs = Der::children($this->parts()[0]['value']);
        $raw = $tbs[$tbs[0]['tag'] === 0xA0 ? 1 : 0]['value'];

        return Der::bigToDecimal($raw);
    }

    public function publicKeyDer(): string
    {
        $tbs = Der::children($this->parts()[0]['value']);
        $i = $tbs[0]['tag'] === 0xA0 ? 1 : 0;

        return $tbs[$i + 5]['raw']; // subjectPublicKeyInfo كامل
    }

    public function signature(): string
    {
        return substr($this->parts()[2]['value'], 1); // BIT STRING بدون بايت unused-bits
    }

    public function expiresAt(): ?\DateTimeImmutable
    {
        $info = openssl_x509_parse($this->pem());

        return $info ? (new \DateTimeImmutable)->setTimestamp($info['validTo_time_t']) : null;
    }
}
