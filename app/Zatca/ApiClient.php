<?php

namespace App\Zatca;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * بوابة فاتورة (gw-fatoora): الامتثال والشهادات والإبلاغ والاعتماد.
 * كل نداء يرجع [status, json] — status = 0 لو انقطع الاتصال أو انتهت المهلة.
 * ردود الشهادات (token/secret) ما تنكتب في السجلات أبداً.
 */
class ApiClient
{
    public const BASE_URLS = [
        'sandbox' => 'https://gw-fatoora.zatca.gov.sa/e-invoicing/developer-portal/',
        'simulation' => 'https://gw-fatoora.zatca.gov.sa/e-invoicing/simulation/',
        'production' => 'https://gw-fatoora.zatca.gov.sa/e-invoicing/core/',
    ];

    public function __construct(private readonly string $environment) {}

    /** شهادة الامتثال: OTP من بوابة فاتورة، بدون مصادقة */
    public function complianceCsid(string $csrPem, string $otp): array
    {
        return $this->send('compliance', ['csr' => Csr::forApi($csrPem)], null, ['OTP' => $otp]);
    }

    public function complianceInvoice(array $creds, string $hash, string $uuid, string $xmlB64): array
    {
        return $this->send('compliance/invoices', ['invoiceHash' => $hash, 'uuid' => $uuid, 'invoice' => $xmlB64], $creds);
    }

    public function productionCsid(array $creds, string $requestId): array
    {
        return $this->send('production/csids', ['compliance_request_id' => $requestId], $creds);
    }

    /** إبلاغ المبسطة (Clearance-Status 0) أو اعتماد الضريبية (1) */
    public function submit(array $creds, bool $clearance, string $hash, string $uuid, string $xmlB64): array
    {
        return $this->send($clearance ? 'invoices/clearance/single' : 'invoices/reporting/single',
            ['invoiceHash' => $hash, 'uuid' => $uuid, 'invoice' => $xmlB64], $creds, ['Clearance-Status' => $clearance ? '1' : '0']);
    }

    private function send(string $path, array $body, ?array $creds, array $headers = []): array
    {
        $req = Http::baseUrl(self::BASE_URLS[$this->environment] ?? self::BASE_URLS['simulation'])
            ->acceptJson()->asJson()->timeout(30)->connectTimeout(10)
            ->withHeaders(['Accept-Version' => 'V2', ...($creds ? ['Accept-Language' => 'en'] : []), ...$headers]);
        if ($creds) {
            $req = $req->withBasicAuth($creds[0], $creds[1]);
        }

        try {
            $res = $req->post($path, $body);
        } catch (ConnectionException $e) {
            return [0, ['errorMessages' => [['code' => 'NETWORK', 'message' => $e->getMessage()]]]];
        }

        return [$res->status(), (array) ($res->json() ?? ['raw' => mb_substr($res->body(), 0, 500)])];
    }
}
