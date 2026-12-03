<?php

namespace App\Payments\LfeenPayments;

use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;

/**
 * محاكي Lfeen Payments API v1 داخل التطبيق (TAS-2851) حتى يُفتح الـ Sandbox: معالج Guzzle يرد بشكل العقد rev 3 بلا اتصال بالشبكة.
 * المرحلة 1: POST oauth/token وGET client، وأخطاء invalid_client وinvalid_token وrate_limited (Retry-After)، وRequest-Id في كل رد.
 * المرحلة 2: المنشآت والمستندات والنطاقات (MockMerchants)، وIdempotency-Key إجباري على كل POST: المفتاح نفسه بالطلب نفسه
 * يعيد الرد المحفوظ مع Idempotent-Replayed، وبطلب مختلف = 422 idempotency_key_reused.
 * المرحلة 3: نيات الدفع والإلغاء والاسترداد ورابط الإشعارات (MockPayments)، وتوقيع الإشعارات (sign).
 */
class Mock
{
    // أسماء الصلاحيات بالنقطة كما في لفين (TAS-3040)
    private const SCOPES = ['merchants.read', 'merchants.write', 'payments.read', 'payments.write', 'refunds.write', 'webhooks.write', 'events.read'];

    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        return Create::promiseFor($this->handle($request));
    }

    /** يُبطل كل التوكنات الصادرة (لتجربة invalid_token) */
    public static function revokeTokens(): void
    {
        Cache::forever('lfeenpay:mock:generation', (int) Cache::get('lfeenpay:mock:generation', 0) + 1);
    }

    /** الطلبات التالية (عددها times) تُرد بـ 429 وRetry-After = seconds */
    public static function throttleNext(int $seconds, int $times = 1): void
    {
        Cache::put('lfeenpay:mock:throttle', ['seconds' => $seconds, 'times' => $times], 300);
    }

    /** توقيع إشعار كما يرسله لفين: Lfeen-Signature: t=<unix>,v1=<HMAC-SHA256(t.body) بسر الإشعارات> */
    public static function sign(string $body, string $secret, ?int $t = null): string
    {
        $t ??= now()->getTimestamp();

        return 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, $secret);
    }

    private function handle(RequestInterface $request): Response
    {
        $path = (string) Str::of($request->getUri()->getPath())->afterLast('/v1/')->trim('/');
        $method = $request->getMethod();

        if ($throttle = Cache::get('lfeenpay:mock:throttle')) {
            $throttle['times']--;
            $throttle['times'] > 0 ? Cache::put('lfeenpay:mock:throttle', $throttle, 300) : Cache::forget('lfeenpay:mock:throttle');

            return $this->error(429, 'rate_limited', 'Too many requests.', 'rate_limit_error', ['Retry-After' => (string) $throttle['seconds']]);
        }

        if ($method === 'POST' && $path === 'oauth/token') {
            return $this->token($request);
        }
        $client = $this->authenticate($request);
        if (! $client) {
            return $this->error(401, 'invalid_token', 'The access token is invalid or has expired.', 'authentication_error', ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
        }

        return match (true) {
            $method === 'GET' && $path === 'client' => $this->json(200, [
                'object' => 'client',
                'id' => config('lfeenpay.mock.client_id'),
                'name' => 'Sabeel POS (mock)',
                'livemode' => false,
                'status' => 'active',
                'scopes' => $client['scopes'],
                'created_at' => '2026-12-03T00:00:00Z',
            ]),
            default => $this->resource($request, $method, $path, $client),
        };
    }

    private function resource(RequestInterface $request, string $method, string $path, array $client): Response
    {
        $scope = match (true) {
            str_starts_with($path, 'merchants') || str_starts_with($path, 'return_domains') => 'merchants.'.($method === 'GET' ? 'read' : 'write'),
            str_starts_with($path, 'payment_intents') => 'payments.'.($method === 'GET' ? 'read' : 'write'),
            str_starts_with($path, 'refunds') => 'refunds.write',
            str_starts_with($path, 'webhook_endpoint') && $method !== 'GET' => 'webhooks.write',
            default => null,
        };
        if ($scope && ! in_array($scope, $client['scopes'], true)) {
            return $this->error(403, 'insufficient_scope', 'The token lacks the '.$scope.' scope.', 'authentication_error');
        }
        $body = (string) $request->getBody();
        $multipart = str_contains($request->getHeaderLine('Content-Type'), 'multipart/form-data') ? $this->parseMultipart($request, $body) : [];
        $json = $multipart ? [] : (array) (json_decode($body, true) ?: []);
        $idemKey = null;
        if ($method === 'POST') {
            $idemKey = $request->getHeaderLine('Idempotency-Key');
            if ($idemKey === '') {
                return $this->error(400, 'idempotency_key_required', 'Send an Idempotency-Key header with every POST.', 'invalid_request_error');
            }
            // البصمة من المحتوى لا من حدود multipart
            $hash = hash('sha256', $method.' '.$path.' '.($multipart ? json_encode(array_map(fn ($p) => [$p['filename'] ?? null, hash('sha256', (string) $p['contents'])], $multipart)) : $body));
            $saved = Cache::get('lfeenpay:mock:idem:'.config('lfeenpay.mock.client_id').':'.$idemKey);
            if ($saved) {
                if ($saved['hash'] !== $hash) {
                    return $this->error(422, 'idempotency_key_reused', 'This Idempotency-Key was used with a different request.', 'idempotency_error');
                }

                return $this->json($saved['status'], $saved['body'], ['Idempotent-Replayed' => 'true']);
            }
        }
        $query = [];
        parse_str($request->getUri()->getQuery(), $query);
        $result = (new MockPayments((string) config('lfeenpay.mock.client_id')))->route($method, $path, $json)
            ?? (new MockMerchants((string) config('lfeenpay.mock.client_id')))->route($method, $path, $json, $multipart, $query);
        if (! $result) {
            return $this->error(404, 'resource_missing', 'No such endpoint: '.$method.' /'.$path, 'invalid_request_error');
        }
        [$status, $out] = $result;
        if (isset($out['error'])) {
            $rid = $this->rid();
            $out['error']['request_id'] = $rid;
            $res = $this->json($status, $out, [], $rid);
        } else {
            $res = $this->json($status, $out);
        }
        if ($idemKey !== null && $status < 500) {
            Cache::put('lfeenpay:mock:idem:'.config('lfeenpay.mock.client_id').':'.$idemKey, ['hash' => $hash, 'status' => $status, 'body' => $out], 86400);
        }

        return $res;
    }

    /** @return array<string, array{contents: string, filename?: string}> */
    private function parseMultipart(RequestInterface $request, string $body): array
    {
        if (! preg_match('/boundary="?([^";]+)"?/', $request->getHeaderLine('Content-Type'), $b)) {
            return [];
        }
        $parts = [];
        foreach (explode('--'.$b[1], $body) as $chunk) {
            if (! str_contains($chunk, "\r\n\r\n")) {
                continue;
            }
            [$head, $content] = explode("\r\n\r\n", ltrim($chunk, "\r\n"), 2);
            if (! preg_match('/name="([^"]+)"/', $head, $n)) {
                continue;
            }
            $part = ['contents' => substr($content, 0, -2)];
            preg_match('/filename="([^"]*)"/', $head, $f) && $part['filename'] = $f[1];
            $parts[$n[1]] = $part;
        }

        return $parts;
    }

    private function token(RequestInterface $request): Response
    {
        parse_str((string) $request->getBody(), $form);
        if (($form['grant_type'] ?? null) !== 'client_credentials') {
            return $this->json(400, ['error' => 'unsupported_grant_type', 'error_description' => 'Only client_credentials is supported.']);
        }
        if (! hash_equals((string) config('lfeenpay.mock.client_id'), (string) ($form['client_id'] ?? ''))
            || ! hash_equals((string) config('lfeenpay.mock.client_secret'), (string) ($form['client_secret'] ?? ''))) {
            return $this->json(401, ['error' => 'invalid_client', 'error_description' => 'Client authentication failed.']);
        }
        $asked = array_filter(explode(' ', (string) ($form['scope'] ?? '')));
        $unknown = array_diff($asked, self::SCOPES);
        if ($unknown) {
            return $this->json(400, ['error' => 'invalid_scope', 'error_description' => 'Unknown scope: '.implode(' ', $unknown)]);
        }
        $scopes = $asked ?: self::SCOPES;
        $ttl = (int) config('lfeenpay.mock.token_ttl', 3600);
        $token = 'mock_at_'.Str::random(40);
        Cache::put('lfeenpay:mock:tok:'.hash('sha256', $token), ['scopes' => $scopes, 'gen' => (int) Cache::get('lfeenpay:mock:generation', 0)], $ttl);

        return $this->json(200, ['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => $ttl, 'scope' => implode(' ', $scopes)]);
    }

    private function authenticate(RequestInterface $request): ?array
    {
        $token = Str::after($request->getHeaderLine('Authorization'), 'Bearer ');
        $t = $token !== '' ? Cache::get('lfeenpay:mock:tok:'.hash('sha256', $token)) : null;

        return is_array($t) && $t['gen'] === (int) Cache::get('lfeenpay:mock:generation', 0) ? $t : null;
    }

    private function error(int $status, string $code, string $message, string $type, array $headers = []): Response
    {
        $rid = $this->rid();

        return $this->json($status, ['error' => ['type' => $type, 'code' => $code, 'message' => $message, 'request_id' => $rid]], $headers, $rid);
    }

    private function json(int $status, array $body, array $headers = [], ?string $rid = null): Response
    {
        return new Response($status, ['Content-Type' => 'application/json', 'Request-Id' => $rid ?? $this->rid()] + $headers, json_encode($body, JSON_UNESCAPED_SLASHES));
    }

    private function rid(): string
    {
        return 'req_mock_'.Str::lower(Str::random(20));
    }
}
