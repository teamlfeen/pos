<?php

namespace App\Nphies;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * الإرسال إلى نفيس (TAS-3063): حزمة الرسالة إلى نقطة $process-message عبر HTTPS بشهادة المنشأة (mutual TLS).
 * موقوف (services.nphies.enabled) حتى يكتمل التسجيل وتصل الشهادة.
 */
class Client
{
    public static function enabled(): bool
    {
        return (bool) config('services.nphies.enabled') && filled(config('services.nphies.cert'));
    }

    /** يرسل الحزمة ويعيد حزمة الرد */
    public function send(array $bundle): array
    {
        if (! self::enabled()) {
            throw new RuntimeException(__('الإرسال إلى نفيس غير مفعّل بعد: ينتظر التسجيل في البوابة وشهادة الربط.'));
        }
        $c = config('services.nphies');
        $cert = $c['cert'];
        $response = Http::withOptions([
            'cert' => $c['key_password'] ? [$cert, $c['key_password']] : $cert,
            'ssl_key' => $c['key'] ?: null,
        ])->timeout($c['timeout'])->acceptJson()
            ->withHeaders(['Content-Type' => 'application/fhir+json'])
            ->withBody(json_encode($bundle, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'application/fhir+json')
            ->post($c['url']);

        if (! $response->successful()) {
            throw new RuntimeException(__('ردت نفيس بالخطأ :status.', ['status' => $response->status()]));
        }

        return (array) $response->json();
    }

    /** خلاصة الرد: المخرجات والأخطاء من ClaimResponse أو CoverageEligibilityResponse أو OperationOutcome */
    public static function outcome(array $response): array
    {
        $res = collect($response['entry'] ?? [])->pluck('resource')
            ->first(fn ($r) => in_array($r['resourceType'] ?? null, ['ClaimResponse', 'CoverageEligibilityResponse', 'OperationOutcome'], true)) ?? [];

        return [
            'type' => $res['resourceType'] ?? null,
            'outcome' => $res['outcome'] ?? null, // complete | error | partial | queued
            'reference' => $res['preAuthRef'] ?? ($res['identifier'][0]['value'] ?? null),
            'errors' => collect($res['error'] ?? $res['issue'] ?? [])->map(fn ($e) => $e['code']['coding'][0]['display'] ?? $e['code']['coding'][0]['code'] ?? $e['diagnostics'] ?? $e['code'] ?? '')->filter()->values()->all(),
        ];
    }
}
