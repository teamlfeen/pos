<?php

namespace App\Payments\LfeenPayments;

use App\Models\LfeenPaymentCall;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * عميل Lfeen Payments API v1 (TAS-2851، العقد rev 3):
 * - التوكن بـ client_credentials (وscope إن ضُبط)، يُحفظ في الكاش ويُجدَّد قبل انتهائه بدقيقتين، وعند 401 invalid_token
 *   يُطلب توكن جديد مرة واحدة ويُعاد الطلب.
 * - كل طلب يرسل Request-Id ويُسجَّل الذي يعيده الخادم (lfeen_payment_calls) بلا أجسام ولا أسرار.
 * - الخطأ يُقرأ من code لا من النص، وRetry-After يُحترم: القراءة تُعاد تلقائيًا إن كانت المهلة قصيرة، وإلا يصل للمستدعي.
 * - في وضع mock لا اتصال بالشبكة: الطلبات تذهب إلى Mock داخل التطبيق بالعقد نفسه.
 */
class Client
{
    public function mode(): string
    {
        return Settings::mode();
    }

    public function baseUrl(): string
    {
        return rtrim((string) Settings::value('base_url'), '/');
    }

    /** مكتمل الإعداد: معرّف العميل بالبادئة الصحيحة للبيئة، والسر، والرابط */
    public function configured(): bool
    {
        $id = (string) Settings::value('client_id');

        return $this->baseUrl() !== '' && filled(Settings::value('client_secret')) && str_starts_with($id, Settings::CLIENT_PREFIX[$this->mode()]);
    }

    /** GET /client: بيانات العميل كما يراها لفين (الاسم والبيئة والصلاحيات والحالة) */
    public function client(): array
    {
        return $this->get('client');
    }

    public function get(string $path, array $query = []): array
    {
        return $this->call('GET', $path, ['query' => $query]);
    }

    public function post(string $path, array $body = [], ?string $idempotencyKey = null): array
    {
        return $this->call('POST', $path, ['json' => $body], $idempotencyKey ?? (string) Str::uuid());
    }

    /** رفع ملف (multipart): fields نصية وملف واحد باسم file */
    public function upload(string $path, array $fields, string $contents, string $filename, ?string $idempotencyKey = null): array
    {
        $parts = [];
        foreach ($fields as $name => $value) {
            $parts[] = ['name' => $name, 'contents' => (string) $value];
        }
        $parts[] = ['name' => 'file', 'contents' => $contents, 'filename' => $filename];

        return $this->call('POST', $path, ['multipart' => $parts], $idempotencyKey ?? (string) Str::uuid());
    }

    public function put(string $path, array $body = []): array
    {
        return $this->call('PUT', $path, ['json' => $body]);
    }

    public function patch(string $path, array $body = []): array
    {
        return $this->call('PATCH', $path, ['json' => $body]);
    }

    public function delete(string $path): array
    {
        return $this->call('DELETE', $path, []);
    }

    /**
     * «اختبار الاتصال» في لوحة المنصة: توكن جديد ثم GET /client.
     *
     * @return array{ok: bool, mode: string, ms: int, request_id: ?string, client?: array, code?: string, message?: string, status?: int, retry_after?: ?int}
     */
    public function check(): array
    {
        $started = hrtime(true);
        $base = ['mode' => $this->mode()];
        if (! $this->configured()) {
            return $base + ['ok' => false, 'ms' => 0, 'request_id' => null, 'code' => 'not_configured', 'message' => __('أدخل معرّف العميل وسره بالبادئة الصحيحة للبيئة.')];
        }
        try {
            $this->forgetToken();
            $client = $this->client();

            return $base + ['ok' => true, 'ms' => $this->ms($started), 'request_id' => $client['_request_id'] ?? null, 'client' => $client];
        } catch (LfeenPaymentsException $e) {
            return $base + ['ok' => false, 'ms' => $this->ms($started), 'request_id' => $e->requestId, 'code' => $e->errorCode, 'message' => $e->getMessage(), 'status' => $e->status, 'retry_after' => $e->retryAfter];
        }
    }

    /** التوكن الصالح: من الكاش ما لم يقترب انتهاؤه، وإلا يُطلب جديد (قفل يمنع طلبين معًا) */
    public function token(): string
    {
        $key = $this->tokenKey();
        $cached = Cache::get($key);
        if (is_array($cached) && $cached['expires_at'] - (int) config('lfeenpay.refresh_before', 120) > now()->getTimestamp()) {
            return $cached['token'];
        }

        return Cache::lock($key.':lock', 15)->block(10, function () use ($key) {
            $cached = Cache::get($key);
            if (is_array($cached) && $cached['expires_at'] - (int) config('lfeenpay.refresh_before', 120) > now()->getTimestamp()) {
                return $cached['token'];
            }
            $form = array_filter([
                'grant_type' => 'client_credentials',
                'client_id' => Settings::value('client_id'),
                'client_secret' => Settings::value('client_secret'),
                'scope' => Settings::value('scope'),
            ], 'filled');
            $res = $this->send('POST', 'oauth/token', ['form_params' => $form], fn (PendingRequest $r) => $r->asForm());
            $this->guard($res, 'POST', 'oauth/token');
            $token = (string) $res->json('access_token');
            $ttl = max(60, (int) ($res->json('expires_in') ?? 3600));
            if ($token === '') {
                throw new LfeenPaymentsException($res->status(), 'invalid_token_response', __('لم يُرجع لفين توكنًا.'), $this->requestId($res));
            }
            Cache::put($key, ['token' => $token, 'expires_at' => now()->getTimestamp() + $ttl, 'scope' => $res->json('scope')], $ttl);

            return $token;
        });
    }

    /** وقت انتهاء التوكن المخزّن (للعرض)، أو null */
    public function tokenExpiresAt(): ?int
    {
        return Cache::get($this->tokenKey())['expires_at'] ?? null;
    }

    public function forgetToken(): void
    {
        Cache::forget($this->tokenKey());
    }

    /** نداء بالتوكن: إعادة واحدة عند invalid_token، وإعادة واحدة للقراءة عند Retry-After قصيرة */
    private function call(string $method, string $path, array $options, ?string $idempotencyKey = null): array
    {
        $path = ltrim($path, '/');
        $tokenRetried = $waitRetried = false;
        while (true) {
            $token = $this->token();
            $res = $this->send($method, $path, $options, function (PendingRequest $r) use ($token, $idempotencyKey, $options) {
                isset($options['multipart']) && $r->asMultipart();

                return $r->withToken($token)->withHeaders(array_filter(['Idempotency-Key' => $idempotencyKey]));
            });
            if ($res->status() === 401 && ! $tokenRetried && $this->errorCode($res) === 'invalid_token') {
                $tokenRetried = true;
                $this->forgetToken();

                continue;
            }
            $wait = $this->retryAfter($res);
            if (in_array($res->status(), [429, 503], true) && $method === 'GET' && ! $waitRetried && $wait !== null && $wait <= (int) config('lfeenpay.max_auto_retry_after', 3)) {
                $waitRetried = true;
                Sleep::for($wait)->seconds();

                continue;
            }
            $this->guard($res, $method, $path);

            return ((array) $res->json()) + ['_request_id' => $this->requestId($res), '_status' => $res->status()];
        }
    }

    /** يرسل الطلب ويسجّله. انقطاع الاتصال = LfeenPaymentsException برمز connection_failed */
    private function send(string $method, string $path, array $options, callable $prepare): Response
    {
        $rid = (string) Str::uuid();
        $started = hrtime(true);
        try {
            $res = $prepare($this->http()->withHeaders(['Request-Id' => $rid]))->send($method, $path, $options);
        } catch (ConnectionException $e) {
            $this->record($method, $path, null, 'connection_failed', $rid, $started);
            throw new LfeenPaymentsException(0, 'connection_failed', __('تعذّر الاتصال ببوابة لفين.'), $rid);
        }
        $this->record($method, $path, $res->status(), $res->successful() ? null : $this->errorCode($res), $this->requestId($res) ?? $rid, $started);

        return $res;
    }

    private function guard(Response $res, string $method, string $path): void
    {
        if ($res->successful()) {
            return;
        }
        $e = new LfeenPaymentsException($res->status(), $this->errorCode($res), $this->errorMessage($res), $this->requestId($res), $this->retryAfter($res), $res->json('error.param'), $res->json('error.existing_id'));
        Log::warning('lfeen-payments: '.$method.' '.$path.' → '.$res->status().' '.$e->errorCode, ['request_id' => $e->requestId]);
        throw $e;
    }

    private function http(): PendingRequest
    {
        $http = Http::baseUrl($this->baseUrl().'/')->acceptJson()
            ->timeout((int) config('lfeenpay.timeout', 20))->connectTimeout(10)
            ->withUserAgent('SabeelPOS/1 lfeen-payments');

        return $this->mode() === 'mock' ? $http->setHandler(app(Mock::class)) : $http;
    }

    /** code من العقد: error.code، أو error النصي في ردود OAuth، أو code في الجذر، وإلا http_<status> */
    private function errorCode(Response $res): string
    {
        $j = $res->json();
        $code = data_get($j, 'error.code') ?? (is_string($j['error'] ?? null) ? $j['error'] : null) ?? ($j['code'] ?? null);

        return is_string($code) && $code !== '' ? Str::limit($code, 60, '') : 'http_'.$res->status();
    }

    private function errorMessage(Response $res): string
    {
        $j = $res->json();

        return (string) (data_get($j, 'error.message') ?? ($j['error_description'] ?? null) ?? ($j['message'] ?? null) ?? $res->reason());
    }

    private function requestId(Response $res): ?string
    {
        return $res->header('Request-Id') ?: (data_get($res->json(), 'error.request_id') ?: null);
    }

    private function retryAfter(Response $res): ?int
    {
        $h = $res->header('Retry-After');

        return is_numeric($h) ? max(0, (int) $h) : null;
    }

    private function record(string $method, string $path, ?int $status, ?string $code, ?string $rid, int $started): void
    {
        rescue(fn () => LfeenPaymentCall::create([
            'mode' => $this->mode(), 'method' => $method, 'path' => Str::limit('/'.$path, 190, ''),
            'status' => $status, 'code' => $code, 'request_id' => $rid ? Str::limit($rid, 100, '') : null, 'duration_ms' => $this->ms($started),
        ]), null, false);
    }

    private function ms(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1e6);
    }

    /** التوكن مرتبط بالبيئة والرابط والعميل وبصمة السر، فتغيير أي منها يطلب توكنًا جديدًا */
    private function tokenKey(): string
    {
        return 'lfeenpay:token:'.substr(sha1($this->mode().'|'.$this->baseUrl().'|'.Settings::value('client_id').'|'.Settings::fingerprint(Settings::value('client_secret')).'|'.Settings::value('scope')), 0, 16);
    }
}
