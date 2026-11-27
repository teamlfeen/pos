<?php

namespace App\Zatca;

use RuntimeException;

/**
 * مفتاح secp256k1 + CSR بالحقول اللي تطلبها الهيئة.
 * ترتيب الامتدادات مهم: certificateTemplateName أولًا ثم subjectAltName (غير كذا ترد Invalid-CSR).
 */
class Csr
{
    public const TEMPLATES = ['sandbox' => 'TSTZATCA-Code-Signing', 'simulation' => 'PREZATCA-Code-Signing', 'production' => 'ZATCA-Code-Signing'];

    /**
     * @param  array{common_name:string, organization:string, unit:string, vat:string, serial:string, invoice_types:string, address:string, category:string}  $s
     * @return array{private_key:string, csr:string}  PEM
     */
    public static function generate(array $s, string $environment): array
    {
        $clean = fn ($v) => str_replace(["\n", "\r", '"'], ' ', trim((string) $v));
        // حقول SAN تنقرأ ASCII في OpenSSL (العربي يتشفّر مرتين)، فالنشاط والعنوان المختصر لازم إنجليزي
        foreach (['address', 'category', 'serial', 'vat', 'common_name'] as $k) {
            if (preg_match('/[^\x20-\x7E]/', (string) $s[$k])) {
                throw new RuntimeException("الحقل {$k} يجب أن يكون بالإنجليزية.");
            }
        }
        $cnf = tempnam(sys_get_temp_dir(), 'zcsr');
        file_put_contents($cnf, implode("\n", [
            'oid_section = OIDs',
            '[OIDs]',
            'certificateTemplateName = 1.3.6.1.4.1.311.20.2',
            '[req]',
            'distinguished_name = dn',
            'req_extensions = v3_req',
            'prompt = no',
            'utf8 = yes',
            'string_mask = utf8only',
            '[dn]',
            '[v3_req]',
            '1.3.6.1.4.1.311.20.2 = ASN1:PRINTABLESTRING:'.(self::TEMPLATES[$environment] ?? self::TEMPLATES['simulation']),
            'subjectAltName = dirName:alt_names',
            '[alt_names]',
            'SN = '.$clean($s['serial']),
            'UID = '.$clean($s['vat']),
            'title = '.$clean($s['invoice_types']),
            'registeredAddress = '.$clean($s['address']),
            'businessCategory = '.$clean($s['category']),
            '',
        ]));

        try {
            $key = openssl_pkey_new(['ec' => ['curve_name' => 'secp256k1']])
                ?: throw new RuntimeException('تعذّر توليد المفتاح: '.openssl_error_string());
            $dn = ['C' => 'SA', 'OU' => $clean($s['unit']), 'O' => $clean($s['organization']), 'CN' => $clean($s['common_name'])];
            $csr = openssl_csr_new($dn, $key, ['config' => $cnf, 'req_extensions' => 'v3_req', 'digest_alg' => 'sha256'])
                ?: throw new RuntimeException('تعذّر إنشاء CSR: '.openssl_error_string());
            openssl_csr_export($csr, $csrPem);
            openssl_pkey_export($key, $keyPem);

            return ['private_key' => $keyPem, 'csr' => $csrPem];
        } finally {
            @unlink($cnf);
        }
    }

    /** الصيغة المرسلة للهيئة: base64 لنص الـ PEM كامل */
    public static function forApi(string $csrPem): string
    {
        return base64_encode($csrPem);
    }
}
