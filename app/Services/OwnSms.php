<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\PlatformSetting;
use App\Platform\PosControls;
use App\Support\Sms;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * مزوّد الرسائل الخاص بالتاجر (TAS-3868، طلب حسن 23/12): يربط التاجر حسابه لدى مزوّد رسائل باسم مرسل خاص به،
 * فتُرسل رسائل منشأته من حسابه بلا خصم من رصيد الرسائل في المنصة. بلا ربط تبقى رسائل المنصة بحدودها كما هي.
 * establishments.settings.sms = {driver, key (مشفّر)، sender, url, verified_at, fallback}. لا يعمل إلا بعد رسالة تجريبية
 * ناجحة، وتغيير المزوّد أو المفتاح أو اسم المرسل يعيده غير مفعّل حتى يُجرَّب. والمنصة تسمح به للكل أو تمنعه
 * (platform_settings.sms_own)، وتثبّت لمنشأة غير ذلك من ضوابطها (own_sms).
 */
class OwnSms
{
    /** حالة الربط للعرض: none | pending (حُفظ ولم يُجرَّب) | active | blocked (منعته المنصة) */
    public const STATES = ['none' => 'غير مربوط', 'pending' => 'بانتظار رسالة تجريبية', 'active' => 'يعمل', 'blocked' => 'أوقفته المنصة'];

    /** إعداد المنصة العام: يسمح للتجار بمزوّد خاص (افتراضيًا نعم) */
    public static function platformAllowed(): bool
    {
        return (bool) (PlatformSetting::get('sms_own')['allowed'] ?? true);
    }

    public static function allowed(?Establishment $est): bool
    {
        return (bool) PosControls::value($est, 'own_sms', self::platformAllowed());
    }

    /** الإعداد المحفوظ كما هو (المفتاح مشفّر) */
    public static function saved(?Establishment $est): array
    {
        return (array) ($est?->settings['sms'] ?? []);
    }

    public static function state(Establishment $est): string
    {
        $s = self::saved($est);

        return match (true) {
            empty($s['driver']) => 'none',
            ! self::allowed($est) => 'blocked',
            empty($s['verified_at']) => 'pending',
            default => 'active',
        };
    }

    /** إعداد الإرسال بالمفتاح الصريح (لـ Sms::attempt)، أو null إن لم يُحفظ أو لم يُفك المفتاح */
    public static function settings(?Establishment $est): ?array
    {
        $s = self::saved($est);
        if (empty($s['driver'])) {
            return null;
        }
        try {
            $key = filled($s['key'] ?? null) ? Crypt::decryptString($s['key']) : null;
        } catch (\Throwable) {
            return null; // تغيّر APP_KEY: يعامل كغير مربوط
        }
        $out = ['driver' => $s['driver'], 'key' => $key, 'sender' => $s['sender'] ?? null, 'url' => $s['url'] ?? null, 'source' => 'merchant'];

        return Sms::driver($out) === 'log' ? null : $out;
    }

    /** إعداد الإرسال الفعّال لمنشأة: مربوط ومجرَّب ومسموح، وإلا null فتُرسل عبر المنصة */
    public static function active(Establishment|int|null $est): ?array
    {
        $est = is_int($est) ? Establishment::find($est) : $est;
        if (! $est || self::state($est) !== 'active') {
            return null;
        }

        return self::settings($est);
    }

    /** يمكن إرسال رسالة نصية لعملاء المنشأة: مزوّد المنصة، أو مزوّدها الخاص */
    public static function available(Establishment|int|null $est): bool
    {
        return Sms::available() || ($est && self::active($est) !== null);
    }

    /** عند تعذّر الإرسال من المزوّد الخاص: تُرسل عبر المنصة بحدودها ورصيدها (افتراضيًا نعم) */
    public static function fallback(Establishment $est): bool
    {
        return (bool) (self::saved($est)['fallback'] ?? true);
    }

    /** يحفظ الربط. المفتاح الفارغ يُبقي المحفوظ، وتغيير المزوّد أو المفتاح أو اسم المرسل أو الرابط يلغي التجربة السابقة */
    public static function save(Establishment $est, array $data): void
    {
        self::write($est, function (array $old) use ($data) {
            $new = [
                'driver' => $data['driver'],
                'key' => filled($data['key'] ?? null) ? Crypt::encryptString(trim($data['key'])) : ($old['key'] ?? null),
                'sender' => trim($data['sender']),
                'url' => $data['driver'] === 'madar' ? ($data['url'] ?? null) : null,
                'fallback' => (bool) ($data['fallback'] ?? true),
            ];
            $same = ($old['driver'] ?? null) === $new['driver'] && blank($data['key'] ?? null)
                && ($old['sender'] ?? null) === $new['sender'] && ($old['url'] ?? null) === $new['url'];

            return $new + ['verified_at' => $same ? ($old['verified_at'] ?? null) : null];
        });
    }

    /** رسالة تجريبية من حساب التاجر، ونجاحها يفعّل الربط: ['ok' => bool, 'error' => ?string] */
    public static function test(Establishment $est, string $phone): array
    {
        $s = self::settings($est);
        if (! $s) {
            return ['ok' => false, 'error' => __('أكمل بيانات المزوّد أولًا.')];
        }
        $r = Sms::attempt($phone, __('رسالة تجريبية من :name — مزوّد الرسائل يعمل.', ['name' => $s['sender']]), $s);
        if ($r['ok']) {
            self::write($est, fn (array $old) => array_merge($old, ['verified_at' => now()->toIso8601String()]));
        }

        return $r;
    }

    public static function remove(Establishment $est): void
    {
        self::write($est, fn () => null);
    }

    /** رصيد حساب التاجر لدى المدار (null لغيره) */
    public static function balance(Establishment $est): ?float
    {
        return ($s = self::settings($est)) ? Sms::balance($s) : null;
    }

    private static function write(Establishment $est, callable $change): void
    {
        DB::transaction(function () use ($est, $change) {
            $fresh = Establishment::query()->lockForUpdate()->findOrFail($est->id);
            $settings = $fresh->settings ?? [];
            $value = $change((array) ($settings['sms'] ?? []));
            if ($value === null) {
                unset($settings['sms']);
            } else {
                $settings['sms'] = $value;
            }
            $fresh->update(['settings' => $settings]);
            $est->setRawAttributes($fresh->getAttributes(), true);
        });
    }
}
