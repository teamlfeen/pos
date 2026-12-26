<?php

namespace App\Payments;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;

/**
 * مفاتيح HyperPay لحساب المنصة من لوحة المنصة (TAS-2949): تُحفظ في platform_settings.hyperpay (الأسرار مشفّرة بـ enc:)،
 * وكل حقل محفوظ يتقدّم على config('hyperpay.*') من .env، والحقل غير المحفوظ يبقى من .env.
 */
class HyperPaySettings
{
    public const KEY = 'hyperpay';

    /** الحقول القابلة للحفظ → سرّي؟ */
    public const FIELDS = [
        'token' => true,
        'entities.mada' => false,
        'entities.card' => false,
        'entities.applepay' => false,
        'entities.default' => false,
        'recurring_entities.mada' => false,
        'recurring_entities.card' => false,
        'webhook_secret' => true,
    ];

    public const MODES = ['test', 'live'];

    /** القيمة الفعلية: المحفوظ من اللوحة، وإلا config('hyperpay.<key>') */
    public static function value(string $key): mixed
    {
        $saved = PlatformSetting::get(self::KEY);
        if ($key === 'mode') {
            return in_array($saved['mode'] ?? null, self::MODES, true) ? $saved['mode'] : config('hyperpay.mode');
        }
        $v = array_key_exists($key, self::FIELDS) ? self::decrypt(data_get($saved, $key)) : null;

        return filled($v) ? $v : config('hyperpay.'.$key);
    }

    /** ما حُفظ من اللوحة (بلا فك تشفير الأسرار): mode، وsaved = الحقول المحفوظة، وupdated_at */
    public static function saved(): array
    {
        $s = PlatformSetting::get(self::KEY);

        return [
            'mode' => in_array($s['mode'] ?? null, self::MODES, true) ? $s['mode'] : null,
            'saved' => array_filter(array_map(fn ($k) => filled(data_get($s, $k)), array_combine(array_keys(self::FIELDS), array_keys(self::FIELDS)))),
            'env' => array_filter(array_map(fn ($k) => filled(config('hyperpay.'.$k)), array_combine(array_keys(self::FIELDS), array_keys(self::FIELDS)))),
            'values' => array_map(fn ($k) => self::FIELDS[$k] ? null : data_get($s, $k), array_combine(array_keys(self::FIELDS), array_keys(self::FIELDS))),
            'updated_at' => $s['updated_at'] ?? null,
        ];
    }

    /**
     * يحفظ ما أُدخل: الحقل الفارغ يبقي المحفوظ، وclear = أسماء الحقول التي تُحذف (فتعود إلى .env)، وmode '' = من إعداد الخادم.
     *
     * @param  array<string, ?string>  $input  بالمفاتيح المنقوطة في FIELDS
     * @param  list<string>  $clear
     */
    public static function save(?string $mode, array $input, array $clear = []): void
    {
        $old = PlatformSetting::get(self::KEY);
        $out = ['mode' => in_array($mode, self::MODES, true) ? $mode : null];
        foreach (self::FIELDS as $k => $secret) {
            $v = trim((string) ($input[$k] ?? ''));
            $value = $v !== '' ? ($secret ? 'enc:'.Crypt::encryptString($v) : $v) : (in_array($k, $clear, true) ? null : data_get($old, $k));
            data_set($out, $k, $value);
        }
        $out['updated_at'] = now()->toIso8601String();
        PlatformSetting::put(self::KEY, $out);
    }

    private static function decrypt(mixed $v): mixed
    {
        return is_string($v) && str_starts_with($v, 'enc:') ? rescue(fn () => Crypt::decryptString(substr($v, 4)), null, false) : $v;
    }
}
