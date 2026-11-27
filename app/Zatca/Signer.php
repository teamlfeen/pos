<?php

namespace App\Zatca;

use DOMDocument;
use DOMXPath;
use RuntimeException;

/**
 * توقيع الفاتورة (XAdES) بنفس خطوات مشروع لفين:
 * hash = base64(sha256(C14N بعد حذف UBLExtensions وSignature وQR))،
 * التوقيع ECDSA-SHA256 على بايتات الهاش، وdigest الشهادة والخصائص = base64(hex(sha256(نص))).
 */
class Signer
{
    public static function hash(string $xml): string
    {
        $dom = new DOMDocument;
        $dom->preserveWhiteSpace = true;
        $dom->loadXML($xml) ?: throw new RuntimeException('XML غير صالح.');
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('ext', 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2');
        $xp->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xp->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        foreach (['//ext:UBLExtensions', '//cac:Signature', "//cac:AdditionalDocumentReference[cbc:ID='QR']"] as $q) {
            foreach (iterator_to_array($xp->query($q)) as $node) {
                $node->parentNode->removeChild($node);
            }
        }

        return base64_encode(hash('sha256', $dom->documentElement->C14N(false, false), true));
    }

    /**
     * @return array{xml:string, hash:string, qr:string, signature:string}
     */
    public static function sign(string $unsignedXml, string $privateKeyPem, Certificate $cert, array $qrData, ?string $signingTimeUtc = null): array
    {
        $hash = self::hash($unsignedXml);
        openssl_sign(base64_decode($hash), $sig, $privateKeyPem, OPENSSL_ALGO_SHA256) ?: throw new RuntimeException('فشل التوقيع: '.openssl_error_string());
        $signature = base64_encode($sig);

        $certDigest = base64_encode(hash('sha256', $cert->base64Der));
        $time = $signingTimeUtc ?? gmdate('Y-m-d\TH:i:s');
        $props = fn (string $ns) => '<xades:SignedSignatureProperties><xades:SigningTime>'.$time.'</xades:SigningTime><xades:SigningCertificate><xades:Cert><xades:CertDigest>'
            .'<ds:DigestMethod'.$ns.' Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/><ds:DigestValue'.$ns.'>'.$certDigest.'</ds:DigestValue></xades:CertDigest>'
            .'<xades:IssuerSerial><ds:X509IssuerName'.$ns.'>'.htmlspecialchars($cert->issuerName(), ENT_XML1).'</ds:X509IssuerName><ds:X509SerialNumber'.$ns.'>'.$cert->serialDecimal().'</ds:X509SerialNumber></xades:IssuerSerial>'
            .'</xades:Cert></xades:SigningCertificate></xades:SignedSignatureProperties>';
        $propsDigest = base64_encode(hash('sha256',
            '<xades:SignedProperties xmlns:xades="http://uri.etsi.org/01903/v1.3.2#" Id="xadesSignedProperties">'.$props(' xmlns:ds="http://www.w3.org/2000/09/xmldsig#"').'</xades:SignedProperties>'));

        $qr = Qr::encode([
            1 => $qrData['seller'], 2 => $qrData['vat'], 3 => $qrData['timestamp'], 4 => $qrData['total'], 5 => $qrData['tax'],
            6 => $hash, 7 => $signature, 8 => $cert->publicKeyDer(), 9 => $cert->signature(),
        ]);

        $extensions = '<ext:UBLExtensions><ext:UBLExtension><ext:ExtensionURI>urn:oasis:names:specification:ubl:dsig:enveloped:xades</ext:ExtensionURI><ext:ExtensionContent>'
            .'<sig:UBLDocumentSignatures xmlns:sig="urn:oasis:names:specification:ubl:schema:xsd:CommonSignatureComponents-2" xmlns:sac="urn:oasis:names:specification:ubl:schema:xsd:SignatureAggregateComponents-2" xmlns:sbc="urn:oasis:names:specification:ubl:schema:xsd:SignatureBasicComponents-2">'
            .'<sac:SignatureInformation><cbc:ID>urn:oasis:names:specification:ubl:signature:1</cbc:ID><sbc:ReferencedSignatureID>urn:oasis:names:specification:ubl:signature:Invoice</sbc:ReferencedSignatureID>'
            .'<ds:Signature xmlns:ds="http://www.w3.org/2000/09/xmldsig#" Id="signature"><ds:SignedInfo><ds:CanonicalizationMethod Algorithm="http://www.w3.org/2006/12/xml-c14n11"/>'
            .'<ds:SignatureMethod Algorithm="http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256"/><ds:Reference Id="invoiceSignedData" URI=""><ds:Transforms>'
            .'<ds:Transform Algorithm="http://www.w3.org/TR/1999/REC-xpath-19991116"><ds:XPath>not(//ancestor-or-self::ext:UBLExtensions)</ds:XPath></ds:Transform>'
            .'<ds:Transform Algorithm="http://www.w3.org/TR/1999/REC-xpath-19991116"><ds:XPath>not(//ancestor-or-self::cac:Signature)</ds:XPath></ds:Transform>'
            .'<ds:Transform Algorithm="http://www.w3.org/TR/1999/REC-xpath-19991116"><ds:XPath>not(//ancestor-or-self::cac:AdditionalDocumentReference[cbc:ID=\'QR\'])</ds:XPath></ds:Transform>'
            .'<ds:Transform Algorithm="http://www.w3.org/2006/12/xml-c14n11"/></ds:Transforms><ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/><ds:DigestValue>'.$hash.'</ds:DigestValue></ds:Reference>'
            .'<ds:Reference Type="http://www.w3.org/2000/09/xmldsig#SignatureProperties" URI="#xadesSignedProperties"><ds:DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/><ds:DigestValue>'.$propsDigest.'</ds:DigestValue></ds:Reference></ds:SignedInfo>'
            .'<ds:SignatureValue>'.$signature.'</ds:SignatureValue><ds:KeyInfo><ds:X509Data><ds:X509Certificate>'.$cert->base64Der.'</ds:X509Certificate></ds:X509Data></ds:KeyInfo>'
            .'<ds:Object><xades:QualifyingProperties xmlns:xades="http://uri.etsi.org/01903/v1.3.2#" Target="signature"><xades:SignedProperties Id="xadesSignedProperties">'.$props('').'</xades:SignedProperties></xades:QualifyingProperties></ds:Object>'
            .'</ds:Signature></sac:SignatureInformation></sig:UBLDocumentSignatures></ext:ExtensionContent></ext:UBLExtension></ext:UBLExtensions>';
        $qrRef = '<cac:AdditionalDocumentReference><cbc:ID>QR</cbc:ID><cac:Attachment><cbc:EmbeddedDocumentBinaryObject mimeCode="text/plain">'.$qr.'</cbc:EmbeddedDocumentBinaryObject></cac:Attachment></cac:AdditionalDocumentReference>';
        $signatureRef = '<cac:Signature><cbc:ID>urn:oasis:names:specification:ubl:signature:Invoice</cbc:ID><cbc:SignatureMethod>urn:oasis:names:specification:ubl:dsig:enveloped:xades</cbc:SignatureMethod></cac:Signature>';

        // UBLExtensions أول ابن، وQR + Signature بعد مرجع PIH مباشرة
        $rootEnd = strpos($unsignedXml, '>') + 1;
        $pihAt = strpos($unsignedXml, '<cbc:ID>PIH</cbc:ID>') ?: throw new RuntimeException('PIH مفقود.');
        $pihEnd = strpos($unsignedXml, '</cac:AdditionalDocumentReference>', $pihAt) + strlen('</cac:AdditionalDocumentReference>');
        $signed = '<?xml version="1.0" encoding="UTF-8"?>'.substr($unsignedXml, 0, $rootEnd).$extensions
            .substr($unsignedXml, $rootEnd, $pihEnd - $rootEnd).$qrRef.$signatureRef.substr($unsignedXml, $pihEnd);

        return ['xml' => $signed, 'hash' => $hash, 'qr' => $qr, 'signature' => $signature];
    }
}
