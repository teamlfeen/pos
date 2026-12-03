<?php

namespace App\Payments;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * التحقق الآلي من الآيبان عند مزوّد vIBAN (TAS-2960) كما في باك إند لفين/إقامتك (RealIbanService):
 * POST {base_url}{endpoint} بهيدري app-id وapp-key، والجسم {showName: true, reqIBANValidation: [{iban, identitynumber}]}،
 * والرد قائمة أولها {iban, identityNumber, beneficiaryName, status, error, bank: {bankName, bankIdentifier}}.
 * status 1 بلا خطأ = الآيبان صحيح ويخص صاحب الرقم، و0 = غير صحيح أو لا يخصه، وغيرهما = تعذّر التحقق عند المزوّد.
 * الإعداد في platform_settings.iban_verification (app_key مشفّر بـ enc:)، وكل حقل غير محفوظ يؤخذ من config('iban.*').
 */
class IbanVerification
{
    public const KEY = 'iban_verification';

    /** الحقول القابلة للحفظ → سرّي؟ */
    public const FIELDS = ['base_url' => false, 'endpoint' => false, 'app_id' => false, 'app_key' => true];

    public const MODES = ['off', 'live', 'mock'];

    public const VERIFIED = 'verified';

    public const MISMATCH = 'mismatch';

    public const UNAVAILABLE = 'unavailable';

    /** off | live | mock — والتجريبي لا يعمل على الإنتاج */
    public static function mode(): string
    {
        $saved = PlatformSetting::get(self::KEY)['mode'] ?? null;
        $mode = in_array($saved, self::MODES, true) ? $saved : config('iban.mode');
        $mode = in_array($mode, self::MODES, true) ? $mode : 'off';

        return $mode === 'mock' && app()->isProduction() ? 'off' : $mode;
    }

    public static function value(string $key): mixed
    {
        $v = array_key_exists($key, self::FIELDS) ? self::decrypt(PlatformSetting::get(self::KEY)[$key] ?? null) : null;

        return filled($v) ? $v : config('iban.'.$key);
    }

    /** يعمل التحقق الآلي: التجريبي، أو الحقيقي بكامل مفاتيحه */
    public static function enabled(): bool
    {
        return match (self::mode()) {
            'mock' => true,
            'live' => filled(self::value('base_url')) && filled(self::value('app_id')) && filled(self::value('app_key')),
            default => false,
        };
    }

    /** ما حُفظ من اللوحة (بلا الأسرار) لعرضه في نموذج الإعداد */
    public static function saved(): array
    {
        $s = PlatformSetting::get(self::KEY);

        return [
            'mode' => in_array($s['mode'] ?? null, self::MODES, true) ? $s['mode'] : null,
            'values' => array_map(fn ($k) => self::FIELDS[$k] ? null : ($s[$k] ?? null), array_combine(array_keys(self::FIELDS), array_keys(self::FIELDS))),
            'saved' => array_filter(array_map(fn ($k) => filled($s[$k] ?? null), array_combine(array_keys(self::FIELDS), array_keys(self::FIELDS)))),
            'env' => array_filter(array_map(fn ($k) => filled(config('iban.'.$k)), array_combine(array_keys(self::FIELDS), array_keys(self::FIELDS)))),
            'updated_at' => $s['updated_at'] ?? null,
        ];
    }

    /** الحقل الفارغ يبقي المحفوظ، وclear يحذف المفاتيح المحفوظة فتعود إلى .env، وmode '' = من إعداد الخادم */
    public static function save(?string $mode, array $input, bool $clear = false): void
    {
        $old = PlatformSetting::get(self::KEY);
        $out = ['mode' => in_array($mode, self::MODES, true) ? $mode : null];
        foreach (self::FIELDS as $k => $secret) {
            $v = trim((string) ($input[$k] ?? ''));
            $out[$k] = $v !== '' ? ($secret ? 'enc:'.Crypt::encryptString($v) : $v) : ($clear ? null : ($old[$k] ?? null));
        }
        $out['updated_at'] = now()->toIso8601String();
        PlatformSetting::put(self::KEY, $out);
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
        // رسالة المزوّد تُسجَّل ولا تُعرض للتاجر: غير مترجمة وقد تكون تقنية
        $error === '' || Log::info('vIBAN result', ['iban' => $iban, 'status' => $r['status'], 'error' => $error]);

        return match (true) {
            (int) $r['status'] === 1 && $error === '' => $out(self::VERIFIED, null, $r),
            (int) $r['status'] === 0 => $out(self::MISMATCH, mb_substr($error, 0, 200) ?: null, $r),
            default => $out(self::UNAVAILABLE, 'status '.$r['status'], $r),
        };
    }

    private static function decrypt(mixed $v): mixed
    {
        return is_string($v) && str_starts_with($v, 'enc:') ? rescue(fn () => Crypt::decryptString(substr($v, 4)), null, false) : $v;
    }
}
