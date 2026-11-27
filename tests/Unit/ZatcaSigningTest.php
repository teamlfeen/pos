<?php

namespace Tests\Unit;

use App\Zatca\Certificate;
use App\Zatca\Csr;
use App\Zatca\Qr;
use App\Zatca\Signer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** مطابقة التوقيع مع عينات موقّعة حقيقية من مشروع لفين (نفس خوارزمية الهاش والتوقيع والـ QR) */
class ZatcaSigningTest extends TestCase
{
    public static function samples(): array
    {
        return [['1-simplified-invoice-388.xml'], ['2-simplified-credit-note-381.xml']];
    }

    #[DataProvider('samples')]
    public function test_hash_signature_and_qr_match_reference_samples(string $file): void
    {
        $xml = file_get_contents(__DIR__.'/../Fixtures/zatca/'.$file);
        preg_match('#Id="invoiceSignedData".*?<ds:DigestValue>(.*?)<#s', $xml, $digest);
        preg_match('#<ds:X509Certificate>(.*?)<#s', $xml, $c);
        preg_match('#<ds:SignatureValue>(.*?)<#s', $xml, $sig);
        preg_match('#<xades:CertDigest>.*?<ds:DigestValue>(.*?)<#s', $xml, $certDigest);
        preg_match('#<ds:X509IssuerName>(.*?)</ds:X509IssuerName>.*?<ds:X509SerialNumber>(.*?)<#s', $xml, $issuer);
        preg_match('#<cbc:ID>QR</cbc:ID>.*?mimeCode="text/plain">(.*?)<#s', $xml, $qr);

        $hash = Signer::hash($xml);
        $this->assertSame($digest[1], $hash);
        $cert = new Certificate(base64_encode($c[1]));
        $this->assertSame(1, openssl_verify(base64_decode($hash), base64_decode($sig[1]), openssl_pkey_get_public($cert->pem()), OPENSSL_ALGO_SHA256));
        $this->assertSame($certDigest[1], base64_encode(hash('sha256', $cert->base64Der)));
        $this->assertSame(html_entity_decode($issuer[1]), $cert->issuerName());
        $this->assertSame($issuer[2], $cert->serialDecimal());
        $tags = Qr::decode($qr[1]);
        $this->assertSame($hash, $tags[6]);
        $this->assertSame($cert->publicKeyDer(), $tags[8]);
        $this->assertSame($cert->signature(), $tags[9]);
    }

    public function test_resigning_a_sample_with_own_key_verifies(): void
    {
        $xml = file_get_contents(__DIR__.'/../Fixtures/zatca/1-simplified-invoice-388.xml');
        // نرجّع النسخة غير الموقعة: نحذف الإعلان وUBLExtensions وQR وSignature
        $unsigned = preg_replace(['#<\?xml[^>]*\?>#', '#<ext:UBLExtensions>.*?</ext:UBLExtensions>#s', '#<cac:AdditionalDocumentReference><cbc:ID>QR</cbc:ID>.*?</cac:AdditionalDocumentReference>#s', '#<cac:Signature>.*?</cac:Signature>#s'], '', $xml);

        $keys = Csr::generate(['common_name' => 'T-1', 'organization' => 'اختبار', 'unit' => 'فرع', 'vat' => '399999999900003', 'serial' => '1-T|2-1|3-x', 'invoice_types' => '1100', 'address' => 'RRRD2929', 'category' => 'Retail'], 'sandbox');
        $x509 = openssl_csr_sign($keys['csr'], null, $keys['private_key'], 1, ['digest_alg' => 'sha256']);
        openssl_x509_export($x509, $pem);
        $cert = Certificate::fromPem($pem);

        $r = Signer::sign($unsigned, $keys['private_key'], $cert, ['seller' => 'اختبار', 'vat' => '399999999900003', 'timestamp' => '2026-01-01T10:00:00', 'total' => '115.00', 'tax' => '15.00']);
        $this->assertSame(Signer::hash($xml), $r['hash'], 'الهاش ما يتأثر بالتوقيع');
        $this->assertSame($r['hash'], Signer::hash($r['xml']));
        $this->assertSame(1, openssl_verify(base64_decode($r['hash']), base64_decode($r['signature']), openssl_pkey_get_public($pem), OPENSSL_ALGO_SHA256));
        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?><Invoice', $r['xml']);
        $this->assertSame('اختبار', Qr::decode($r['qr'])[1]);
    }
}
