<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\NafathCall;
use App\Models\NafathRequest;
use App\Models\User;
use App\Support\Jwt;
use App\Support\SavedIntegration;
use App\Support\SaudiId;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * نفاذ عند طلب التوثيق (TAS-2961)، بالطريقة نفسها في باك إند لفين/إقامتك:
 * 1) start: طلب نفاذ برقم الهوية → transId وrandom، فيختار صاحب الهوية الرقم في تطبيق نفاذ.
 * 2) callback: نفاذ يرسل رمز JWT موقّعًا (مفاتيحه من api/v1/mfa/jwk) فيه الحالة وبيانات صاحب الهوية؛ يُقبل فقط إن صحّ توقيعه،
 *    وطابق transId الطلب، وطابق رقم الهوية الرقم المطلوب. عند COMPLETED يُثبَّت الاسم الرسمي على المنشأة.
 * 3) refresh: الصفحة تسأل كل ثوانٍ، فيُسأل نفاذ عن الحالة (REJECTED/EXPIRED تُغلق الطلب) وتنتهي المهلة محليًا.
 * لا يُرسل طلب التوثيق إلا بعد نجاح نفاذ لرقم الهوية نفسه حين يكون مفعّلًا (LegalVerification::request).
 */
class Nafath
{
    use SavedIntegration;

    /** الإعداد من لوحة المنصة («التكاملات» ← «نفاذ»، TAS-3050) ويُرجع إلى config('nafath.*') */
    public const KEY = 'nafath';

    public const CONFIG = 'nafath';

    /** الحقول القابلة للحفظ → سرّي؟ */
    public const FIELDS = ['base_url' => false, 'app_id' => false, 'app_key' => true, 'service' => false, 'platform_ip' => false, 'proxy' => true];

    public const MODES = ['off', 'live', 'mock'];

    public static function enabled(): bool
    {
        return match (self::mode()) {
            'mock' => true,
            'live' => filled(self::value('base_url')) && filled(self::value('app_id')) && filled(self::value('app_key'))
                && (self::via() === 'proxy' || ! config('nafath.require_proxy')),
            default => false,
        };
    }

    /** مسار الخروج إلى نفاذ (TAS-3073): proxy = عبر خادم لفين المسجَّل في القائمة البيضاء، direct = من خادم نقطة البيع نفسه */
    public static function via(): string
    {
        return filled(self::value('proxy')) ? 'proxy' : 'direct';
    }

    /** المضيف والمنفذ فقط من رابط خادم الخروج، للعرض بلا اسم مستخدم ولا كلمة مرور */
    public static function proxyHost(): ?string
    {
        $u = parse_url((string) self::value('proxy'));

        return isset($u['host']) ? $u['host'].(isset($u['port']) ? ':'.$u['port'] : '') : null;
    }

    /** تحقق نفاذ ناجح على المنشأة لهذا الرقم */
    public static function verifiedFor(Establishment $est, ?string $idNumber): bool
    {
        return $est->legal_nafath_at && filled($idNumber) && $est->legal_nafath_id === SaudiId::normalize($idNumber);
    }

    /** @throws ValidationException */
    public function start(Establishment $est, ?User $user, string $idNumber, ?string $ip): NafathRequest
    {
        $id = SaudiId::normalize($idNumber);
        if (! SaudiId::valid($id)) {
            throw ValidationException::withMessages(['id_number' => __('رقم الهوية غير صحيح: هوية وطنية تبدأ بـ 1 أو إقامة تبدأ بـ 2، بعشرة أرقام، وتحقّق من الأرقام.')]);
        }
        // طلب ما زال ينتظر لنفس الرقم يُعاد بدل إرسال إشعار جديد إلى جوال صاحب الهوية
        $open = NafathRequest::where('establishment_id', $est->id)->where('national_id', $id)->where('status', 'pending')->latest('id')->first();
        if ($open && $open->secondsLeft() > 15) {
            return $open;
        }
        $key = 'nafath:'.$est->id;
        if (RateLimiter::tooManyAttempts($key, max(1, (int) config('nafath.per_hour', 5)))) {
            throw ValidationException::withMessages(['id_number' => __('تجاوزت عدد طلبات نفاذ. حاول بعد :min دقيقة.', ['min' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))])]);
        }
        RateLimiter::hit($key, 3600);
        NafathRequest::where('establishment_id', $est->id)->where('status', 'pending')->update(['status' => 'expired']);

        $req = new NafathRequest(['establishment_id' => $est->id, 'user_id' => $user?->id, 'national_id' => $id, 'request_id' => (string) Str::uuid(), 'status' => 'pending']);
        if (self::mode() === 'mock') {
            $req->fill(['trans_id' => (string) Str::uuid(), 'random' => (string) random_int(10, 99)])->save();

            return $req;
        }

        try {
            $res = $this->client($ip)->post('api/v1/mfa/request?'.http_build_query(['local' => config('nafath.locale', 'ar'), 'requestId' => $req->request_id]), [
                'nationalId' => $id, 'service' => self::value('service'),
            ]);
        } catch (Throwable $e) {
            Log::warning('Nafath request failed', ['error' => $e->getMessage()]);
            $res = null;
        }
        if (! $res?->successful() || blank($res->json('transId')) || blank($res->json('random'))) {
            $res && Log::warning('Nafath request rejected', ['status' => $res->status(), 'body' => mb_substr($res->body(), 0, 500)]);
            throw ValidationException::withMessages(['id_number' => __('تعذّر الاتصال بنفاذ الآن. حاول بعد دقائق.')]);
        }
        $req->fill(['trans_id' => (string) $res->json('transId'), 'random' => (string) $res->json('random')])->save();

        return $req;
    }

    /** يحدّث الطلب المنتظر: المهلة، وحالة نفاذ (كل 4 ثوانٍ على الأكثر). التجريبي ينجح بعد ثوانٍ */
    public function refresh(NafathRequest $req, ?string $ip = null): NafathRequest
    {
        if (! $req->isPending()) {
            return $req;
        }
        if ($req->secondsLeft() === 0) {
            $req->update(['status' => 'expired']);

            return $req;
        }
        if ($req->polled_at && $req->polled_at->gt(now()->subSeconds(4))) {
            return $req;
        }
        $req->update(['polled_at' => now()]);
        if (self::mode() === 'mock') {
            if ($req->created_at->lte(now()->subSeconds(3))) {
                $est = $req->establishment;
                $this->complete($req, $est->legal_id_name ?: (User::find($req->user_id)?->name ?? $est->name), null);
            }

            return $req;
        }
        try {
            $status = strtoupper((string) $this->client($ip)->post('api/v1/mfa/request/status', [
                'nationalId' => $req->national_id, 'transId' => $req->trans_id, 'random' => $req->random,
            ])->json('status'));
        } catch (Throwable $e) {
            return $req;
        }
        // COMPLETED هنا لا يكفي: البيانات تصل في الرمز الموقّع إلى رابط الاستدعاء
        in_array($status, ['REJECTED', 'EXPIRED'], true) && $req->update(['status' => strtolower($status)]);

        return $req;
    }

    /** رابط الاستدعاء من نفاذ: true إن قُبل الرمز وطُبّق */
    public function callback(?string $transId, ?string $token): bool
    {
        $req = filled($transId) ? NafathRequest::where('trans_id', $transId)->first() : null;
        if (! $req || ! $req->isPending() || blank($token)) {
            return false;
        }
        $claims = $this->claims($token);
        if ($claims === null) {
            Log::warning('Nafath callback: token rejected', ['trans' => $transId]);

            return false;
        }
        // الرمز يخص هذا الطلب نفسه، ولا يُعاد رمز طلب آخر عليه
        $tokenTrans = $claims['transId'] ?? $claims['transid'] ?? null;
        if (($tokenTrans !== null || config('nafath.verify_jwt')) && (string) $tokenTrans !== (string) $transId) {
            Log::warning('Nafath callback: transId mismatch', ['trans' => $transId]);

            return false;
        }
        $status = strtoupper((string) ($claims['status'] ?? 'REJECTED'));
        if ($status === 'WAITING') {
            return true;
        }
        if ($status !== 'COMPLETED') {
            $req->update(['status' => $status === 'EXPIRED' ? 'expired' : 'rejected']);

            return true;
        }
        $sid = (string) ($claims['iqamaNumber'] ?? $claims['nin'] ?? $claims['sub'] ?? $claims['PersonId'] ?? '');
        if (SaudiId::normalize($sid) !== $req->national_id) {
            Log::warning('Nafath callback: identity mismatch', ['trans' => $transId]);
            $req->update(['status' => 'failed', 'error' => 'identity mismatch']);

            return false;
        }
        $join = fn (array $keys) => trim(preg_replace('/\s+/u', ' ', implode(' ', array_map(fn ($k) => (string) ($claims[$k] ?? ''), $keys)))) ?: null;
        $nameAr = isset($claims['iqamaNumber'])
            ? $join(['firstName', 'secondName', 'thirdName', 'lastName'])
            : ($join(['firstName', 'fatherName', 'grandFatherName', 'familyName']) ?? $join(['first', 'second', 'third', 'last']));
        $nameEn = $join(['englishFirstName', 'englishSecondName', 'englishThirdName', 'englishLastName']);
        $this->complete($req, $nameAr ?? $nameEn ?? '', $nameEn, self::person($claims));

        return true;
    }

    /**
     * بيانات صاحب الهوية من الرمز (TAS-3052) إن أعادها نفاذ: الميلاد وانتهاء الهوية (ميلادي، ومعه الهجري إن وُجد) والجنسية.
     * التاريخ يأتي dd-mm-yyyy أو yyyy-mm-dd، والهجري يُحوَّل إلى ميلادي إن غاب الميلادي.
     */
    public static function person(array $claims): array
    {
        $ymd = function ($v): ?array {
            if (! is_string($v) || ! preg_match('/^(\d{1,4})[-\/](\d{1,2})[-\/](\d{1,4})$/', trim($v), $m)) {
                return null;
            }

            return strlen($m[1]) === 4 ? [(int) $m[1], (int) $m[2], (int) $m[3]] : [(int) $m[3], (int) $m[2], (int) $m[1]];
        };
        $out = [];
        foreach (['birth' => ['dateOfBirthG', 'dobG', 'birthDateG'], 'expiry' => ['idExpiryDateG', 'iqamaExpiryDateG', 'expiryDateG']] as $key => $names) {
            $g = $ymd(collect($names)->map(fn ($n) => $claims[$n] ?? null)->filter()->first());
            $h = $ymd($claims[str_replace('G', 'H', $names[0])] ?? $claims[$names[0] === 'dateOfBirthG' ? 'dobH' : 'iqamaExpiryDateH'] ?? null);
            if ($h && ! \App\Support\Hijri::valid(...$h)) {
                $h = null;
            }
            if ($g && checkdate($g[1], $g[2], $g[0])) {
                $out[$key] = sprintf('%04d-%02d-%02d', ...$g);
            } elseif ($h) {
                $out[$key] = \App\Support\Hijri::toGregorian(...$h)->format('Y-m-d');
            }
            if ($h && isset($out[$key])) {
                $out[$key.'_hijri'] = sprintf('%04d-%02d-%02d', ...$h);
            }
        }
        $nat = strtoupper((string) ($claims['nationalityCode'] ?? $claims['nationalityIso'] ?? ''));
        if (! isset(\App\Support\Nationalities::ALL[$nat])) {
            $desc = trim((string) ($claims['nationalityDesc'] ?? $claims['nationality'] ?? ''));
            $nat = collect(\App\Support\Nationalities::ALL)->search(fn ($n) => $desc !== '' && (str_contains($desc, $n[0]) || strcasecmp($desc, $n[1]) === 0)) ?: null;
        }
        if (! isset($claims['iqamaNumber'])) {
            $nat = 'SA';
        }
        $nat && $out['nationality'] = $nat;

        return $out;
    }

    /**
     * اختبار من لوحة المنصة برقم هوية المشرف: يرسل طلب نفاذ حقيقيًا (يصل إشعار إلى جوال صاحب الرقم) دون منشأة ولا سجل،
     * ويعيد الرقم الذي يختاره في التطبيق. النتيجة تُحفظ «آخر فحص».
     *
     * @return array{ok: bool, trans_id: ?string, random: ?string, note: ?string}
     */
    public function probe(string $idNumber, ?string $ip): array
    {
        $id = SaudiId::normalize($idNumber);
        if (! SaudiId::valid($id)) {
            throw ValidationException::withMessages(['id_number' => __('رقم الهوية غير صحيح: هوية وطنية تبدأ بـ 1 أو إقامة تبدأ بـ 2، بعشرة أرقام، وتحقّق من الأرقام.')]);
        }
        $out = function (bool $ok, ?string $note, ?string $trans = null, ?string $random = null) {
            self::recordCheck($ok, $note);

            return ['ok' => $ok, 'trans_id' => $trans, 'random' => $random, 'note' => $note];
        };
        if (self::mode() === 'mock') {
            return $out(true, 'mock', (string) Str::uuid(), (string) random_int(10, 99));
        }
        if (! self::enabled()) {
            return $out(false, 'disabled');
        }
        try {
            $res = $this->client($ip)->post('api/v1/mfa/request?'.http_build_query(['local' => config('nafath.locale', 'ar'), 'requestId' => (string) Str::uuid()]), [
                'nationalId' => $id, 'service' => self::value('service'),
            ]);
        } catch (Throwable $e) {
            Log::warning('Nafath probe failed', ['error' => $e->getMessage()]);

            return $out(false, 'connection');
        }
        if (! $res->successful() || blank($res->json('transId')) || blank($res->json('random'))) {
            Log::warning('Nafath probe rejected', ['status' => $res->status(), 'body' => mb_substr($res->body(), 0, 500)]);
            $code = $res->json('code') ?? $res->json('message');

            return $out(false, 'http '.$res->status().(is_string($code) && $code !== '' ? ' '.mb_substr($code, 0, 80) : ''));
        }

        return $out(true, null, (string) $res->json('transId'), (string) $res->json('random'));
    }

    /** حالة طلب الاختبار في نفاذ: WAITING أو COMPLETED أو REJECTED أو EXPIRED، أو null إن تعذّر السؤال */
    public function probeStatus(string $idNumber, string $transId, string $random, ?string $ip): ?string
    {
        if (self::mode() === 'mock') {
            return 'COMPLETED';
        }
        try {
            $status = strtoupper((string) $this->client($ip)->post('api/v1/mfa/request/status', [
                'nationalId' => SaudiId::normalize($idNumber), 'transId' => $transId, 'random' => $random,
            ])->json('status'));
        } catch (Throwable) {
            return null;
        }

        return $status !== '' ? $status : null;
    }

    private function complete(NafathRequest $req, string $nameAr, ?string $nameEn, array $person = []): void
    {
        $nameAr = Str::limit(trim($nameAr), 150, '');
        $req->update(['status' => 'completed', 'name_ar' => $nameAr, 'name_en' => $nameEn ? Str::limit($nameEn, 150, '') : null, 'completed_at' => now()]);
        $req->establishment->forceFill([
            'legal_nafath_id' => $req->national_id, 'legal_nafath_name' => $nameAr, 'legal_nafath_name_en' => $req->name_en, 'legal_nafath_at' => now(),
            'legal_nafath_data' => $person ?: null,
        ])->save();
    }

    /** حمولة الرمز بعد التحقق من توقيعه بمفاتيح نفاذ (تُخزَّن ساعة، وتُجلب من جديد مرة إن لم يوجد المفتاح) */
    private function claims(string $token): ?array
    {
        if (! config('nafath.verify_jwt') && ! app()->isProduction()) {
            return Jwt::parse($token)[1] ?? null;
        }
        $kid = Jwt::parse($token)[0]['kid'] ?? null;
        if (! $kid) {
            return null;
        }
        $keys = Cache::get('nafath.jwk', []);
        if (! collect($keys)->contains('kid', $kid)) {
            $keys = rescue(fn () => $this->client(null)->get('api/v1/mfa/jwk')->throw()->json('keys'), [], false);
            is_array($keys) && $keys && Cache::put('nafath.jwk', $keys, 3600);
        }

        return is_array($keys) ? Jwt::verify($token, $keys) : null;
    }

    /** فحص الاتصال من لوحة المنصة بلا إشعار لأي جوال: مفاتيح التوقيع (api/v1/mfa/jwk) عبر مسار الخروج نفسه */
    public function ping(): array
    {
        if (self::mode() === 'mock') {
            self::recordCheck(true, 'mock');

            return ['ok' => true, 'note' => 'mock'];
        }
        if (! self::enabled()) {
            return ['ok' => false, 'note' => 'disabled'];
        }
        try {
            $res = $this->client(null)->get('api/v1/mfa/jwk');
            $ok = $res->successful() && is_array($res->json('keys'));
            $note = $ok ? null : 'http '.$res->status();
        } catch (Throwable $e) {
            Log::warning('Nafath ping failed', ['via' => self::via(), 'error' => $e->getMessage()]);
            [$ok, $note] = [false, 'connection'];
        }
        self::recordCheck($ok, $note);

        return ['ok' => $ok, 'note' => $note];
    }

    private function client(?string $ip): PendingRequest
    {
        // IP المستخدم ثم IP المنصة، والعناوين المحلية تُستبدل بعنوان عام كما في إقامتك
        $ip = in_array($ip, [null, '', '127.0.0.1', '::1'], true) ? '8.8.8.8' : $ip;
        $proxy = self::value('proxy');

        // عبر خادم لفين: نفق CONNECT يمرّ فيه TLS إلى نفاذ كما هو، فلا يرى الخادم المفاتيح ولا البيانات
        return Http::baseUrl(rtrim((string) self::value('base_url'), '/').'/')
            ->withHeaders(['APP-ID' => (string) self::value('app_id'), 'APP-KEY' => (string) self::value('app_key'),
                'X-Forwarded-For' => filled(self::value('platform_ip')) ? $ip.','.self::value('platform_ip') : $ip])
            ->when(filled($proxy), fn (PendingRequest $http) => $http->withOptions(['proxy' => ['http' => $proxy, 'https' => $proxy]]))
            ->withMiddleware($this->recorder(filled($proxy) ? 'proxy' : 'direct'))
            ->acceptJson()->asJson()->timeout(max(5, (int) config('nafath.timeout', 20)));
    }

    /** يسجّل كل نداء في nafath_calls: نوعه ومساره ونتيجته ومدته، وفشل الاتصال برسالته المختصرة */
    private function recorder(string $via): callable
    {
        return fn (callable $handler) => function ($request, array $options) use ($handler, $via) {
            $path = $request->getUri()->getPath();
            $action = match (true) {
                str_ends_with($path, 'mfa/request/status') => 'status',
                str_ends_with($path, 'mfa/request') => 'request',
                str_ends_with($path, 'mfa/jwk') => 'jwk',
                default => 'other',
            };
            $started = hrtime(true);
            $log = fn (?int $status, ?string $error) => rescue(fn () => NafathCall::create([
                'action' => $action, 'via' => $via, 'status' => $status, 'error' => $error ? Str::limit(preg_replace('#//[^/@\s]+@#', '//', $error), 117) : null,
                'duration_ms' => (int) round((hrtime(true) - $started) / 1e6),
            ]), null, false);

            try {
                $promise = $handler($request, $options);
            } catch (Throwable $e) {
                $log(null, $e->getMessage());

                throw $e;
            }

            return $promise->then(
                function ($response) use ($log) {
                    $log($response->getStatusCode(), null);

                    return $response;
                },
                function ($reason) use ($log) {
                    $log(null, $reason instanceof Throwable ? $reason->getMessage() : 'connection');

                    return \GuzzleHttp\Promise\Create::rejectionFor($reason);
                },
            );
        };
    }
}
