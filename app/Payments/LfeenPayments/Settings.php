<?php

namespace App\Payments\LfeenPayments;

use App\Models\PlatformSetting;
use Illuminate\Encryption\Encrypter;

/**
 * إعداد بوابة دفع لفين من لوحة المنصة (TAS-2851): platform_settings.lfeen_payments. الأسرار مشفّرة بمفتاح مستقل
 * عن مفتاح التطبيق (lp1:)، وتتغير من اللوحة بلا نشر. الحقل غير المحفوظ يُؤخذ من config('lfeenpay.*').
 */
class Settings
{
    public const KEY = 'lfeen_payments';

    /** الحقول القابلة للحفظ → سرّي؟ */
    public const FIELDS = [
        'base_url' => false,
        'client_id' => false,
        'client_secret' => true,
        'scope' => false,
        'webhook_secret' => true,
        'billing_merchant' => false,
    ];

    public const MODES = ['mock', 'test', 'live'];

    /** بادئة معرّف العميل لكل بيئة (المحاكي يقبل بيانات التجربة) */
    public const CLIENT_PREFIX = ['mock' => 'cli_test_', 'test' => 'cli_test_', 'live' => 'cli_live_'];

    public static function mode(): string
    {
        $saved = PlatformSetting::get(self::KEY)['mode'] ?? null;
        $mode = in_array($saved, self::MODES, true) ? $saved : config('lfeenpay.mode');
        $mode = in_array($mode, self::MODES, true) ? $mode : 'mock';

        return $mode === 'live' && config('platform.sandbox') ? 'test' : $mode; // بيئة التجربة لا تصل إلى لفين الحقيقي
    }

    /** القيمة الفعلية: المحفوظ من اللوحة، وإلا من الإعداد، وفي المحاكي بلا قيمة = بيانات المحاكي الثابتة */
    public static function value(string $key): ?string
    {
        $mode = self::mode();
        $saved = PlatformSetting::get(self::KEY);
        $v = array_key_exists($key, self::FIELDS) ? self::reveal($saved[$key] ?? null) : null;
        if (filled($v)) {
            return $v;
        }
        if ($key === 'base_url') {
            // LFEEN_PAY_BASE_URL بديل مركزي لرابط البيئة (لا يُطبَّق على المحاكي)
            return ($mode !== 'mock' ? config('lfeenpay.base_url') : null) ?: config('lfeenpay.urls.'.$mode);
        }
        if ($mode === 'mock' && in_array($key, ['client_id', 'client_secret', 'webhook_secret'], true)) {
            return config('lfeenpay.mock.'.$key);
        }

        return config('lfeenpay.'.$key);
    }

    /** للعرض في اللوحة بلا أي سر: mode المحفوظ، وما حُفظ، وما في الإعداد، والقيم غير السرية */
    public static function saved(): array
    {
        $s = PlatformSetting::get(self::KEY);
        $keys = array_combine(array_keys(self::FIELDS), array_keys(self::FIELDS));

        return [
            'mode' => in_array($s['mode'] ?? null, self::MODES, true) ? $s['mode'] : null,
            'route' => ! empty($s['route']),
            'saved' => array_filter(array_map(fn ($k) => filled($s[$k] ?? null), $keys)),
            'env' => array_filter(array_map(fn ($k) => $k !== 'base_url' && filled(config('lfeenpay.'.$k)), $keys)),
            'values' => array_map(fn ($k) => self::FIELDS[$k] ? null : ($s[$k] ?? null), $keys),
            'updated_at' => $s['updated_at'] ?? null,
            'fingerprint' => self::fingerprint(self::value('client_secret')),
        ];
    }

    /**
     * يحفظ ما أُدخل: الحقل الفارغ يبقي المحفوظ، وclear = الحقول التي تُحذف، وmode null = من إعداد الخادم.
     * تغيير البيئة أو العميل أو السر يُسقط التوكن المخزّن. route null = يبقى كما هو.
     *
     * @param  array<string, ?string>  $input
     * @param  list<string>  $clear
     */
    public static function save(?string $mode, array $input, array $clear = [], ?bool $route = null): void
    {
        $old = PlatformSetting::get(self::KEY);
        $out = ['mode' => in_array($mode, self::MODES, true) ? $mode : null, 'route' => $route ?? ! empty($old['route'])];
        foreach (self::FIELDS as $k => $secret) {
            $v = trim((string) ($input[$k] ?? ''));
            $out[$k] = $v !== '' ? ($secret ? self::seal($v) : $v) : (in_array($k, $clear, true) ? null : ($old[$k] ?? null));
        }
        $out['updated_at'] = now()->toIso8601String();
        PlatformSetting::put(self::KEY, $out);
        app(Client::class)->forgetToken();
    }

    /** يحفظ سرًا واحدًا (مشفّرًا) دون المساس ببقية الإعداد، مثل سر الإشعارات فور وصوله من لفين */
    public static function putSecret(string $key, string $plain): void
    {
        $s = PlatformSetting::get(self::KEY);
        $s[$key] = self::seal($plain);
        $s['updated_at'] = now()->toIso8601String();
        PlatformSetting::put(self::KEY, $s);
    }

    /** السر السابق بعد التبديل: يبقى مقبولًا في التوقيع حتى until (previous_secret_expires_at لدى لفين) */
    public static function putPreviousSecret(string $plain, string $until): void
    {
        $s = PlatformSetting::get(self::KEY);
        $s['webhook_secret_previous'] = self::seal($plain);
        $s['webhook_previous_until'] = $until;
        PlatformSetting::put(self::KEY, $s);
    }

    /** أسرار التوقيع المقبولة الآن: الحالي، والسابق ما دامت مهلته قائمة @return list<string> */
    public static function webhookSecrets(): array
    {
        $s = PlatformSetting::get(self::KEY);
        $previous = self::reveal($s['webhook_secret_previous'] ?? null);
        $until = $s['webhook_previous_until'] ?? null;
        $valid = $previous && $until && rescue(fn () => now()->lessThan(\Illuminate\Support\Carbon::parse($until)), false, false);

        return array_values(array_filter([(string) self::value('webhook_secret'), $valid ? $previous : null]));
    }

    /**
     * تحصيل مدفوعات المتاجر عبر لفين (المرحلة 3): مفعّل من اللوحة. المحاكي لا يُحصّل مالًا حقيقيًا،
     * فلا يُوجَّه إليه الدفع في بيئة الإنتاج أبدًا.
     */
    public static function routing(): bool
    {
        return ! empty(PlatformSetting::get(self::KEY)['route']) && ! (self::mode() === 'mock' && app()->isProduction());
    }

    public static function seal(string $plain): string
    {
        return 'lp1:'.self::encrypter()->encryptString($plain);
    }

    public static function reveal(mixed $v): ?string
    {
        if (! is_string($v) || $v === '') {
            return null;
        }

        return str_starts_with($v, 'lp1:') ? rescue(fn () => self::encrypter()->decryptString(substr($v, 4)), null, false) : $v;
    }

    /** أول 8 حروف hex من SHA-256 للسر: يُعرض ويُسجَّل بدل السر نفسه */
    public static function fingerprint(?string $secret): ?string
    {
        return filled($secret) ? substr(hash('sha256', $secret), 0, 8) : null;
    }

    /** المفتاح المستقل: LFEEN_PAY_KEY، وإلا HKDF من APP_KEY بسياق خاص بلفين */
    private static function encrypter(): Encrypter
    {
        $key = (string) config('lfeenpay.encryption_key');
        if ($key !== '') {
            $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7)) : $key;
        } else {
            $app = (string) config('app.key');
            $app = str_starts_with($app, 'base64:') ? base64_decode(substr($app, 7)) : $app;
            $raw = hash_hkdf('sha256', $app, 32, 'lfeen-payments-secrets-v1');
        }

        return new Encrypter(strlen($raw) === 32 ? $raw : hash('sha256', $raw, true), 'aes-256-gcm');
    }
}
