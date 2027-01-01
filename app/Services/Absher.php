<?php

namespace App\Services;

use App\Models\AbsherOtp;
use App\Models\Establishment;
use App\Models\User;
use App\Support\SaudiId;
use App\Support\SavedIntegration;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * التحقق من هوية التاجر برمز أبشر (TAS-3220)، بالطريقة نفسها في باك إند لفين/إقامتك (AbsherGateway):
 * نولّد رمزًا من 6 أرقام ونرسله مع رقم الهوية إلى خدمة أبشر (SOAP، sendOTPWithDynamicTemplate، otpType PROVIDED_4TO6_DIGITS)،
 * فيصل برسالة إلى الجوال المسجّل في أبشر لصاحب الهوية. إدخال الرمز الصحيح يثبت أن من في الصفحة يملك ذلك الجوال.
 * الحماية كما هناك: مهلة متصاعدة بين الرسائل لكل هوية، وحجز المحاولة قبل المقارنة، والقفل بعد المحاولات الخاطئة
 * (ورمز جديد لا يفتح القفل)، وحد للرسائل لكل منشأة في الساعة. الرمز لا يُحفظ بل بصمته، وكل رسالة صف في absher_otps (سجل العمليات).
 */
class Absher
{
    use SavedIntegration;

    public const CONFIG = 'absher';

    public const KEY = 'absher';

    /** الحقول القابلة للحفظ → سرّي؟ */
    public const FIELDS = [
        'base_url' => false, 'endpoint' => false, 'soap_action' => false, 'client_id' => false, 'client_authorization' => true,
        'template_id' => false, 'reason' => false, 'cert_path' => false, 'cert_password' => true, 'proxy' => true,
    ];

    public const MODES = ['off', 'live', 'mock'];

    private const OTP_NS = 'http://www.moi.gov.sa/absher/otp/AbsherOTP/';

    /** يعمل التحقق: التجريبي، أو الحقيقي بالرابط ومعرّف العميل وتفويضه */
    public static function enabled(): bool
    {
        return match (self::mode()) {
            'mock' => true,
            'live' => filled(self::value('base_url')) && filled(self::value('client_id')) && filled(self::value('client_authorization')),
            default => false,
        };
    }

    /** تحقق صاحب هذه الهوية برمز أبشر لهذه المنشأة */
    public static function verifiedFor(Establishment $est, ?string $idNumber): bool
    {
        return $est->legal_absher_at !== null && filled($idNumber) && $est->legal_absher_id === SaudiId::normalize($idNumber);
    }

    /**
     * يرسل رمزًا إلى جوال صاحب الهوية المسجّل في أبشر.
     *
     * @return array{0: AbsherOtp, 1: ?string} الرسالة، والرمز نفسه في الوضع التجريبي فقط (ليظهر في الصفحة)
     *
     * @throws ValidationException
     */
    public function send(Establishment $est, ?User $user, string $idNumber, ?string $ip): array
    {
        $id = SaudiId::normalize($idNumber);
        if (! SaudiId::valid($id)) {
            throw ValidationException::withMessages(['id_number' => __('رقم الهوية غير صحيح: هوية وطنية تبدأ بـ 1 أو إقامة تبدأ بـ 2، بعشرة أرقام، وتحقّق من الأرقام.')]);
        }
        $this->assertNotLocked($id, 'id_number');
        // المهلة بين رسالتين للهوية نفسها: 30 ثانية ثم تتضاعف (حتى 10 دقائق) خلال عشر دقائق
        if ($wait = self::cooldownLeft($id)) {
            throw ValidationException::withMessages(['id_number' => __('انتظر :sec ثانية قبل طلب رمز جديد.', ['sec' => $wait])]);
        }
        $key = 'absher:'.$est->id;
        if (RateLimiter::tooManyAttempts($key, max(1, (int) config('absher.per_hour', 6)))) {
            throw ValidationException::withMessages(['id_number' => __('تجاوزت عدد رسائل أبشر لهذه الساعة. حاول بعد :min دقيقة.', ['min' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))])]);
        }
        RateLimiter::hit($key, 3600);
        $sends = (int) Cache::get('absher:sends:'.$id, 0) + 1;
        Cache::put('absher:sends:'.$id, $sends, now()->addMinutes(10));
        Cache::put('absher:next:'.$id, now()->addSeconds((int) min(600, 30 * 2 ** ($sends - 1)))->timestamp, now()->addMinutes(10));

        // الرمز السابق لا يبقى صالحًا بعد طلب رمز جديد
        AbsherOtp::where('establishment_id', $est->id)->where('status', 'sent')->update(['status' => 'expired']);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otp = AbsherOtp::create([
            'establishment_id' => $est->id, 'user_id' => $user?->id, 'national_id' => $id, 'status' => 'sent', 'mode' => self::mode(), 'ip' => $ip,
            'expires_at' => now()->addMinutes(max(1, (int) config('absher.ttl', 5))),
        ]);
        $otp->update(['code_hash' => self::hash($otp, $code)]);

        if (self::mode() === 'mock') {
            $otp->update(['provider_tx' => 'mock-'.Str::lower(Str::random(10))]);

            return [$otp, $code];
        }
        $r = $this->deliver($id, $code);
        if (! $r['ok']) {
            $otp->update(['status' => 'error', 'code_hash' => null, 'provider_tx' => $r['tx'], 'error' => $r['error']]);
            Cache::forget('absher:next:'.$id);
            throw ValidationException::withMessages(['id_number' => $r['code'] === 'not_registered'
                ? __('لم يقبل أبشر رقم الهوية هذا. تأكد من الرقم ومن أن لصاحبه حسابًا في أبشر بجوال مسجّل.')
                : __('تعذّر إرسال الرمز عبر أبشر الآن. حاول بعد دقائق.')]);
        }
        $otp->update(['provider_tx' => $r['tx']]);

        return [$otp, null];
    }

    /**
     * يتحقق من الرمز المُدخل. الصحيح يثبّت الهوية على المنشأة (رقمها، والوقت، ومن أدخل الرمز).
     *
     * @throws ValidationException
     */
    public function verify(AbsherOtp $otp, string $code, ?User $user): AbsherOtp
    {
        $code = SaudiId::normalize($code);
        $this->assertNotLocked($otp->national_id, 'code');
        if (! $otp->isOpen()) {
            $otp->status === 'sent' && $otp->update(['status' => 'expired']);
            throw ValidationException::withMessages(['code' => __('انتهت صلاحية الرمز. اطلب رمزًا جديدًا.')]);
        }
        $max = max(1, (int) config('absher.max_attempts', 5));
        // الرمز الخاطئ نفسه إذا أُعيد للرسالة نفسها (إرسال تلقائي ثم زر «تحقق»، أو ضغطتان) لا يُحسب محاولة جديدة،
        // فتكراره لا يكشف شيئًا. والحجز ذري، فالطلبان المتزامنان بالرمز نفسه يُحسبان مرة واحدة
        $hash = self::hash($otp, $code);
        if (! hash_equals((string) $otp->code_hash, $hash)
            && ! Cache::add('absher:tried:'.$otp->id.':'.$hash, 1, $otp->expires_at ?? now()->addMinutes(15))) {
            $left = max(0, $max - (int) $otp->fresh()->attempts);
            throw ValidationException::withMessages(['code' => __('الرمز غير صحيح. المحاولات الباقية: :count.', ['count' => $left])]);
        }
        // المحاولة تُحجز قبل المقارنة، فلا تتجاوز المحاولات المتزامنة الحد
        $attempts = AbsherOtp::whereKey($otp->id)->where('status', 'sent')->where('attempts', '<', $max)->increment('attempts');
        $otp->refresh();
        if (! $attempts) {
            throw ValidationException::withMessages(['code' => __('انتهت صلاحية الرمز. اطلب رمزًا جديدًا.')]);
        }
        if (! hash_equals((string) $otp->code_hash, $hash)) {
            $left = $max - $otp->attempts;
            if ($left <= 0) {
                $otp->update(['status' => 'failed', 'code_hash' => null]);
                Cache::put('absher:lock:'.$otp->national_id, now()->addMinutes(max(1, (int) config('absher.lock_minutes', 15)))->timestamp, now()->addMinutes(max(1, (int) config('absher.lock_minutes', 15))));
                $this->assertNotLocked($otp->national_id, 'code');
            }
            throw ValidationException::withMessages(['code' => __('الرمز غير صحيح. المحاولات الباقية: :count.', ['count' => $left])]);
        }

        $otp->update(['status' => 'verified', 'code_hash' => null, 'verified_at' => now()]);
        Cache::forget('absher:sends:'.$otp->national_id);
        Cache::forget('absher:next:'.$otp->national_id);
        $otp->establishment->forceFill(['legal_absher_id' => $otp->national_id, 'legal_absher_at' => now(), 'legal_absher_by' => $user?->id ?? $otp->user_id])->save();

        return $otp;
    }

    /**
     * إرسال تجريبي من لوحة المنصة إلى هوية يكتبها المشرف (يصل الرمز فعلًا إلى جوال صاحبها)، بلا منشأة.
     *
     * @return array{ok: bool, note: ?string, tx: ?string}
     */
    public function probe(string $idNumber, ?string $ip): array
    {
        $id = SaudiId::normalize($idNumber);
        $otp = AbsherOtp::create(['national_id' => $id, 'status' => 'expired', 'mode' => self::mode(), 'ip' => $ip, 'error' => 'admin test']);
        if (self::mode() === 'mock') {
            $otp->update(['provider_tx' => 'mock-test']);

            return ['ok' => true, 'note' => 'mock', 'tx' => 'mock-test'];
        }
        $r = $this->deliver($id, str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT));
        $otp->update(['status' => $r['ok'] ? 'expired' : 'error', 'provider_tx' => $r['tx'], 'error' => $r['ok'] ? 'admin test' : $r['error']]);

        return ['ok' => $r['ok'], 'note' => $r['error'], 'tx' => $r['tx']];
    }

    /** الثواني الباقية قبل السماح برسالة جديدة لهذه الهوية (0 = مسموح) */
    public static function cooldownLeft(string $id): int
    {
        return max(0, (int) Cache::get('absher:next:'.$id, 0) - now()->timestamp);
    }

    /** @throws ValidationException */
    private function assertNotLocked(string $id, string $field): void
    {
        $until = (int) Cache::get('absher:lock:'.$id, 0);
        if ($until > now()->timestamp) {
            throw ValidationException::withMessages([$field => __('أُقفل التحقق لهذه الهوية بعد محاولات خاطئة. حاول بعد :min دقيقة.', ['min' => max(1, (int) ceil(($until - now()->timestamp) / 60))])]);
        }
    }

    private static function hash(AbsherOtp $otp, string $code): string
    {
        return hash_hmac('sha256', $otp->id.'|'.$otp->national_id.'|'.$code, (string) config('app.key'));
    }

    /**
     * نداء أبشر: يعيد ok ورقم العملية، أو الخطأ بلا أسرار (code: not_registered حين يرفض أبشر الهوية نفسها).
     *
     * @return array{ok: bool, tx: ?string, error: ?string, code: ?string}
     */
    private function deliver(string $id, string $code): array
    {
        $lang = str_starts_with(app()->getLocale(), 'ar') ? 'AR' : 'EN';
        try {
            $res = $this->client()->withBody($this->envelope($id, $code, $lang), 'text/xml; charset=utf-8')
                ->post(rtrim((string) self::value('base_url'), '/').'/'.ltrim((string) self::value('endpoint'), '/'));
        } catch (Throwable $e) {
            Log::warning('Absher request failed', ['error' => preg_replace('#//[^/@\s]+@#', '//', $e->getMessage())]);

            return ['ok' => false, 'tx' => null, 'error' => 'connection', 'code' => null];
        }
        if (! $res->successful()) {
            Log::warning('Absher non-success', ['status' => $res->status(), 'body' => mb_substr($res->body(), 0, 500)]);

            return ['ok' => false, 'tx' => null, 'error' => 'http '.$res->status(), 'code' => null];
        }

        return self::parse($res->body());
    }

    /** @return array{ok: bool, tx: ?string, error: ?string, code: ?string} */
    public static function parse(string $xml): array
    {
        $fail = fn (string $error, ?string $tx = null, ?string $code = null) => ['ok' => false, 'tx' => $tx, 'error' => Str::limit($error, 190, ''), 'code' => $code];
        $doc = new DOMDocument;
        if (trim($xml) === '' || ! @$doc->loadXML($xml, LIBXML_NONET)) {
            return $fail('invalid response');
        }
        $xp = new DOMXPath($doc);
        $res = $xp->query("//*[local-name()='Body']/*[1]")->item(0);
        if (! $res) {
            return $fail('invalid response');
        }
        // الحقول مباشرة تحت عنصر الرد، أو داخل <return>
        $box = $xp->query("*[local-name()='return']", $res)->item(0) ?? $res;
        $field = fn (string $n) => ($node = $xp->query("*[local-name()='{$n}']", $box)->item(0)) ? trim($node->textContent) : null;
        $status = $field('status');
        $tx = $field('transactionId') ?: null;
        if ($res->localName === 'Fault') {
            return $fail('fault: '.($xp->query("*[local-name()='faultstring']", $res)->item(0)?->textContent ?? ''));
        }
        if ($status === null || ! is_numeric($status)) {
            return $fail('status: '.($status ?? '—'), $tx);
        }
        if ((int) $status === 0) {
            return ['ok' => true, 'tx' => $tx, 'error' => null, 'code' => null];
        }
        $errorCode = $field('errorCode');
        $message = $field('errorMessage') ?? $field('message');
        Log::warning('Absher refused', ['status' => $status, 'code' => $errorCode, 'message' => $message]);
        // رفض متعلق بالهوية نفسها (غير مسجلة، أو بلا جوال في أبشر) يُعرض بنص خاص
        $notRegistered = preg_match('/not.?(found|registered|exist)|invalid.?(id|customer)|no.?mobile/i', (string) $message.' '.(string) $errorCode) === 1;

        return $fail('status '.$status.($errorCode ? ' / '.$errorCode : '').($message ? ': '.$message : ''), $tx, $notRegistered ? 'not_registered' : null);
    }

    private function envelope(string $id, string $code, string $lang): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $message = $lang === 'AR' ? config('absher.message_ar') : config('absher.message_en');

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:otp="'.self::OTP_NS.'"><soapenv:Header/><soapenv:Body>'
            .'<otp:sendOTPWithDynamicTemplate>'
            .'<clientId>'.$e(self::value('client_id')).'</clientId>'
            .'<clientAuthorization>'.$e(self::value('client_authorization')).'</clientAuthorization>'
            .'<operatorId>'.$e($id).'</operatorId><customerId>'.$e($id).'</customerId>'
            .'<language>'.$lang.'</language><reason>'.$e(self::value('reason')).'</reason>'
            .'<otpType>PROVIDED_4TO6_DIGITS</otpType><otpCode>'.$e($code).'</otpCode>'
            .'<otpTemplate><otpTemplateId>'.$e(self::value('template_id')).'</otpTemplateId>'
            .'<otpParams><Param><Name>Param1</Name><Value>'.$e($message).'</Value></Param></otpParams></otpTemplate>'
            .'</otp:sendOTPWithDynamicTemplate></soapenv:Body></soapenv:Envelope>';
    }

    private function client(): PendingRequest
    {
        $cert = self::value('cert_path');
        $proxy = self::value('proxy');
        $options = [];
        if (filled($cert)) {
            $options['cert'] = filled(self::value('cert_password')) ? [$cert, (string) self::value('cert_password')] : $cert;
            // شهادة ‎.p12 أو ‎.pfx تحتاج نوعها صراحة. Guzzle يرفض CURLOPT_SSLCERTTYPE في خيار curl، فيُمرَّر بخياره cert_type (TAS-3355)
            preg_match('/\.(p12|pfx)$/i', (string) $cert) && $options['cert_type'] = 'P12';
        }
        filled($proxy) && $options['proxy'] = ['http' => $proxy, 'https' => $proxy];

        return Http::withHeaders(['SOAPAction' => (string) self::value('soap_action'), 'Accept' => 'text/xml', 'User-Agent' => 'Apache-HttpClient/4.5'])
            ->timeout(max(5, (int) config('absher.timeout', 20)))->withOptions($options);
    }
}
