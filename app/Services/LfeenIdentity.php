<?php

namespace App\Services;

use App\Models\NafathCall;
use App\Payments\LfeenPayments\LfeenPaymentsException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * عميل موديول Lfeen Identity v1 (TAS-3228، العقد من TAS-3183): لفين هي التي تكلّم نفاذ من عنوانها المسجّل، ونحن عميل OAuth2 لديها.
 * - التوكن بـ client_credentials (معرّف وسر منفصلان عن بوابة الدفع)، يُحفظ في الكاش ويُجدَّد قبل انتهائه، وعند 401 invalid_token مرة واحدة.
 * - POST nafath/requests بـ Idempotency-Key، وGET للمتابعة (من قاعدة لفين لا من نفاذ)، وcancel محلي لديهم.
 * - webhook_endpoint بسر whsec مستقل، والحدث identity.nafath.completed موقّع بـ Lfeen-Signature كالدفع.
 * الأخطاء LfeenPaymentsException (الشكل نفسه {error:{type,code,message,param,request_id}} في كل واجهات لفين).
 */
class LfeenIdentity
{
    public function baseUrl(): string
    {
        return rtrim((string) Nafath::value('identity_url'), '/');
    }

    public function configured(): bool
    {
        return $this->baseUrl() !== '' && filled(Nafath::value('identity_client_id')) && filled(Nafath::value('identity_client_secret'));
    }

    /** يبدأ تحققًا: national_id وreference وlocale وconsent_at، ويعيد كائن identity.nafath_request */
    public function create(string $nationalId, string $reference, \DateTimeInterface $consentAt, string $idempotencyKey): array
    {
        return $this->call('POST', 'nafath/requests', ['json' => [
            'national_id' => $nationalId, 'reference' => $reference, 'locale' => config('nafath.locale', 'ar'),
            'consent_at' => \Illuminate\Support\Carbon::instance($consentAt)->utc()->format('Y-m-d\TH:i:s\Z'),
        ]], $idempotencyKey);
    }

    public function find(string $id): array
    {
        return $this->call('GET', 'nafath/requests/'.rawurlencode($id), []);
    }

    public function cancel(string $id): array
    {
        return $this->call('POST', 'nafath/requests/'.rawurlencode($id).'/cancel', [], (string) Str::uuid());
    }

    public function client(): array
    {
        $this->forgetToken();

        return $this->call('GET', 'client', []);
    }

    /** يسجّل رابط الإشعارات ويحفظ السر إن وصل (يصل مع أول تسجيل فقط، وإلا يُبدَّل) */
    public function registerWebhook(string $url): bool
    {
        $r = $this->call('PUT', 'webhook_endpoint', ['json' => ['url' => $url]]);
        if (blank($r['secret'] ?? null) && blank(Nafath::value('identity_webhook_secret'))) {
            $r = $this->call('POST', 'webhook_endpoint/rotate_secret', [], (string) Str::uuid());
        }
        if (is_string($r['secret'] ?? null) && $r['secret'] !== '') {
            Nafath::putSecret('identity_webhook_secret', $r['secret']);

            return true;
        }

        return false;
    }

    public function testWebhook(): array
    {
        return $this->call('POST', 'webhook_endpoint/test', [], (string) Str::uuid());
    }

    /** Lfeen-Signature: t=<unix>,v1=<HMAC-SHA256 لـ "t.body">، ويُقبل إن طابق أي v1 ولم يمضِ على t أكثر من 5 دقائق */
    public static function validSignature(string $body, ?string $header): bool
    {
        $secret = (string) Nafath::value('identity_webhook_secret');
        if ($secret === '' || ! $header) {
            return false;
        }
        $t = null;
        $sigs = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            $k === 't' ? $t = $v : ($k === 'v1' ? $sigs[] = $v : null);
        }
        if (! ctype_digit((string) $t) || abs(now()->getTimestamp() - (int) $t) > 300) {
            return false;
        }
        $expected = hash_hmac('sha256', $t.'.'.$body, $secret);

        return collect($sigs)->contains(fn ($s) => hash_equals($expected, (string) $s));
    }

    public function forgetToken(): void
    {
        Cache::forget($this->tokenKey());
    }

    private function token(): string
    {
        $cached = Cache::get($key = $this->tokenKey());
        if (is_array($cached) && $cached['expires_at'] - 120 > now()->getTimestamp()) {
            return $cached['token'];
        }
        $res = $this->send('POST', 'oauth/token', ['form_params' => [
            'grant_type' => 'client_credentials', 'client_id' => Nafath::value('identity_client_id'), 'client_secret' => Nafath::value('identity_client_secret'),
        ]], fn (PendingRequest $r) => $r->asForm());
        $this->guard($res, 'oauth/token');
        $token = (string) $res->json('access_token');
        if ($token === '') {
            throw new LfeenPaymentsException($res->status(), 'invalid_token_response', __('لم يُرجع لفين توكنًا.'), $res->header('Request-Id') ?: null);
        }
        $ttl = max(60, (int) ($res->json('expires_in') ?? 3600));
        Cache::put($key, ['token' => $token, 'expires_at' => now()->getTimestamp() + $ttl], $ttl);

        return $token;
    }

    private function call(string $method, string $path, array $options, ?string $idempotencyKey = null): array
    {
        $retried = false;
        while (true) {
            $token = $this->token();
            $res = $this->send($method, $path, $options, fn (PendingRequest $r) => $r->withToken($token)->withHeaders(array_filter(['Idempotency-Key' => $idempotencyKey])));
            if ($res->status() === 401 && ! $retried && $this->errorCode($res) === 'invalid_token') {
                $retried = true;
                $this->forgetToken();

                continue;
            }
            $this->guard($res, $path);

            return ((array) $res->json()) + ['_status' => $res->status(), '_replayed' => $res->header('Idempotent-Replayed') === 'true'];
        }
    }

    private function send(string $method, string $path, array $options, callable $prepare): Response
    {
        $started = hrtime(true);
        $log = fn (?int $status, ?string $error) => rescue(fn () => NafathCall::create([
            'action' => self::action($method, $path), 'via' => 'lfeen', 'status' => $status, 'error' => $error ? Str::limit($error, 117) : null,
            'duration_ms' => (int) round((hrtime(true) - $started) / 1e6),
        ]), null, false);
        try {
            $res = $prepare(Http::baseUrl($this->baseUrl().'/')->acceptJson()->timeout(max(5, (int) config('nafath.timeout', 20)))->connectTimeout(10)
                ->withUserAgent('LfeenPOS/1 lfeen-identity')->withHeaders(['Request-Id' => (string) Str::uuid()]))->send($method, $path, $options);
        } catch (ConnectionException $e) {
            $log(null, 'connection_failed');
            throw new LfeenPaymentsException(0, 'connection_failed', __('تعذّر الاتصال بلفين.'));
        }
        $log($res->status(), $res->successful() ? null : $this->errorCode($res));

        return $res;
    }

    private static function action(string $method, string $path): string
    {
        return match (true) {
            $path === 'oauth/token' => 'token',
            $path === 'client' => 'client',
            $path === 'nafath/requests' => 'request',
            str_ends_with($path, '/cancel') => 'cancel',
            str_starts_with($path, 'nafath/requests/') => 'status',
            str_starts_with($path, 'webhook_endpoint') => 'webhook',
            default => 'other',
        };
    }

    private function guard(Response $res, string $path): void
    {
        if ($res->successful()) {
            return;
        }
        $h = $res->header('Retry-After');
        $e = new LfeenPaymentsException($res->status(), $this->errorCode($res), (string) (data_get($res->json(), 'error.message') ?? $res->json('error_description') ?? $res->reason()),
            $res->header('Request-Id') ?: data_get($res->json(), 'error.request_id'), is_numeric($h) ? (int) $h : null, data_get($res->json(), 'error.param'), data_get($res->json(), 'error.existing_id'));
        Log::warning('lfeen-identity: '.$path.' → '.$res->status().' '.$e->errorCode, ['request_id' => $e->requestId]);
        throw $e;
    }

    private function errorCode(Response $res): string
    {
        $j = $res->json();
        $code = data_get($j, 'error.code') ?? (is_string($j['error'] ?? null) ? $j['error'] : null);

        return is_string($code) && $code !== '' ? Str::limit($code, 60, '') : 'http_'.$res->status();
    }

    /** التوكن مرتبط بالرابط والعميل وبصمة السر */
    private function tokenKey(): string
    {
        return 'lfeen-identity:token:'.substr(sha1($this->baseUrl().'|'.Nafath::value('identity_client_id').'|'.hash('sha256', (string) Nafath::value('identity_client_secret'))), 0, 16);
    }
}
