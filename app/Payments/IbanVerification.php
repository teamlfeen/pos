<?php

namespace App\Payments;

use App\Support\SavedIntegration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * التحقق الآلي من الآيبان عند مزوّد vIBAN (TAS-2960) كما في باك إند لفين/إقامتك (RealIbanService):
 * POST {base_url}{endpoint} بهيدري app-id وapp-key، والجسم {showName: true, reqIBANValidation: [{iban, identitynumber}]}،
 * والرد قائمة أولها {iban, identityNumber, beneficiaryName, status, error, bank: {bankName, bankIdentifier}}.
 * status 1 بلا خطأ = الآيبان صحيح ويخص صاحب الرقم، و0 = غير صحيح أو لا يخصه، وغيرهما = تعذّر التحقق عند المزوّد.
 * الإعداد في platform_settings.iban_verification (SavedIntegration: app_key مشفّر، وكل حقل غير محفوظ يؤخذ من config('iban.*')).
 */
class IbanVerification
{
    use SavedIntegration;

    public const CONFIG = 'iban';

    public const KEY = 'iban_verification';

    /** الحقول القابلة للحفظ → سرّي؟ */
    public const FIELDS = ['base_url' => false, 'endpoint' => false, 'app_id' => false, 'app_key' => true];

    public const MODES = ['off', 'live', 'mock'];

    public const VERIFIED = 'verified';

    public const MISMATCH = 'mismatch';

    public const UNAVAILABLE = 'unavailable';

    /** فشل التحقق الآلي مرتين فأُحيل الآيبان إلى فريق المنصة (TAS-3629)، ثم «موثّق يدويًا» بعد اعتماده */
    public const MANUAL_REVIEW = 'manual_review';

    public const MANUAL = 'manual';

    /** يعمل التحقق الآلي: التجريبي، أو الحقيقي بكامل مفاتيحه */
    public static function enabled(): bool
    {
        return match (self::mode()) {
            'mock' => true,
            'live' => filled(self::value('base_url')) && filled(self::value('app_id')) && filled(self::value('app_key')),
            default => false,
        };
    }

    /**
     * @param  string  $identity  الرقم الموحد للمنشأة، أو رقم هوية صاحب وثيقة العمل الحر
     * @param  string|null  $nameHint  الاسم الذي يعيده الوضع التجريبي
     * @return array{status: string, name: ?string, bank: ?string, bank_code: ?string, note: ?string}
     */
    public function verify(string $iban, string $identity, ?string $nameHint = null): array
    {
        $out = fn (string $status, ?string $note = null, array $r = []) => [
            'status' => $status, 'name' => filled($r['beneficiaryName'] ?? null) ? trim($r['beneficiaryName']) : null,
            'bank' => data_get($r, 'bank.bankName'), 'bank_code' => data_get($r, 'bank.bankIdentifier'), 'note' => $note,
        ];
        if (self::mode() === 'mock') {
            return $out(self::VERIFIED, 'mock', ['beneficiaryName' => $nameHint ?: 'Mock Success Name', 'bank' => ['bankIdentifier' => substr($iban, 4, 2)]]);
        }
        if (! self::enabled()) {
            return $out(self::UNAVAILABLE, 'disabled');
        }

        try {
            $res = Http::withHeaders(['app-id' => (string) self::value('app_id'), 'app-key' => (string) self::value('app_key')])
                ->acceptJson()->timeout(max(5, (int) config('iban.timeout')))
                ->post(rtrim((string) self::value('base_url'), '/').'/'.ltrim((string) (self::value('endpoint') ?: '/api/validate'), '/'), [
                    'showName' => true,
                    'reqIBANValidation' => [['iban' => $iban, 'identitynumber' => $identity]],
                ]);
        } catch (Throwable $e) {
            Log::warning('vIBAN request failed', ['iban' => $iban, 'error' => $e->getMessage()]);

            return $out(self::UNAVAILABLE, 'connection');
        }
        if (! $res->successful()) {
            Log::warning('vIBAN non-success', ['iban' => $iban, 'status' => $res->status(), 'body' => mb_substr($res->body(), 0, 500)]);

            return $out(self::UNAVAILABLE, 'http '.$res->status());
        }
        $r = $res->json();
        $r = is_array($r) && array_is_list($r) ? ($r[0] ?? null) : $r;
        if (! is_array($r) || ! array_key_exists('status', $r)) {
            return $out(self::UNAVAILABLE, 'empty');
        }
        $error = trim((string) ($r['error'] ?? ''));
        // رسالة المزوّد تُسجَّل ولا تُعرض للتاجر (غير مترجمة وقد تكون تقنية)، وتظهر للمنصة في الملاحظة.
        // بمستوى warning ليبقى سببها في سجل الإنتاج (BUG-3833: رد status 1 ومعه خطأ لم يُعرف نصه)
        $error === '' || Log::warning('vIBAN result', ['iban' => $iban, 'status' => $r['status'], 'error' => $error]);

        return match (true) {
            (int) $r['status'] === 1 && $error === '' => $out(self::VERIFIED, null, $r),
            (int) $r['status'] === 0 => $out(self::MISMATCH, mb_substr($error, 0, 200) ?: null, $r),
            default => $out(self::UNAVAILABLE, mb_substr('status '.$r['status'].($error === '' ? '' : ' — '.$error), 0, 200), $r),
        };
    }
}
