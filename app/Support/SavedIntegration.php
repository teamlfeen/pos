<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Crypt;

/**
 * إعداد تكامل يُحفظ من لوحة المنصة (TAS-3050): الوضع off|live|mock والحقول، والسرّي منها مشفّر بـ enc: ولا يُعرض بعد الحفظ.
 * كل حقل غير محفوظ يؤخذ من config(CONFIG.<الحقل>)، والوضع التجريبي لا يعمل على الإنتاج.
 * الصنف المستخدم يعرّف KEY (مفتاح platform_settings) وCONFIG (ملف الإعداد) وFIELDS ([الحقل => سرّي؟]) وMODES.
 */
trait SavedIntegration
{
    /** off | live | mock */
    public static function mode(): string
    {
        $saved = PlatformSetting::get(static::KEY)['mode'] ?? null;
        $mode = in_array($saved, static::MODES, true) ? $saved : config(static::CONFIG.'.mode');
        $mode = in_array($mode, static::MODES, true) ? $mode : 'off';

        return $mode === 'mock' && app()->isProduction() ? 'off' : $mode;
    }

    public static function value(string $key): mixed
    {
        $v = array_key_exists($key, static::FIELDS) ? self::decryptSaved(PlatformSetting::get(static::KEY)[$key] ?? null) : null;

        return filled($v) ? $v : config(static::CONFIG.'.'.$key);
    }

    /** ما حُفظ من اللوحة (بلا الأسرار) لعرضه في نموذج الإعداد، ومعه نتيجة آخر اختبار */
    public static function saved(): array
    {
        $s = PlatformSetting::get(static::KEY);
        $keys = array_keys(static::FIELDS);
        $each = fn (callable $fn) => array_combine($keys, array_map($fn, $keys));

        return [
            'mode' => in_array($s['mode'] ?? null, static::MODES, true) ? $s['mode'] : null,
            'values' => $each(fn ($k) => static::FIELDS[$k] ? null : ($s[$k] ?? null)),
            'saved' => array_filter($each(fn ($k) => filled($s[$k] ?? null))),
            'env' => array_filter($each(fn ($k) => filled(config(static::CONFIG.'.'.$k)))),
            'updated_at' => $s['updated_at'] ?? null,
            'check' => $s['check'] ?? null,
        ];
    }

    /** الحقل الفارغ يبقي المحفوظ، وclear يحذف المفاتيح المحفوظة فتعود إلى إعداد الخادم، وmode null = من إعداد الخادم */
    public static function save(?string $mode, array $input, bool $clear = false): void
    {
        $old = PlatformSetting::get(static::KEY);
        $out = ['mode' => in_array($mode, static::MODES, true) ? $mode : null];
        $changed = $out['mode'] !== ($old['mode'] ?? null) || $clear;
        foreach (static::FIELDS as $k => $secret) {
            $v = trim((string) ($input[$k] ?? ''));
            $changed = $changed || ($v !== '' && $v !== ($secret ? self::decryptSaved($old[$k] ?? null) : ($old[$k] ?? null)));
            $out[$k] = $v !== '' ? ($secret ? 'enc:'.Crypt::encryptString($v) : $v) : ($clear ? null : ($old[$k] ?? null));
        }
        $out['updated_at'] = now()->toIso8601String();
        // نتيجة الاختبار تخص الإعداد الذي جُرّب، فتُمسح إذا تغيّر
        $out['check'] = $changed ? null : ($old['check'] ?? null);
        PlatformSetting::put(static::KEY, $out);
    }

    /** نتيجة آخر اختبار من اللوحة: ok، وnote قصيرة، والوضع الذي جُرّب */
    public static function recordCheck(bool $ok, ?string $note = null): void
    {
        PlatformSetting::put(static::KEY, ['check' => ['ok' => $ok, 'note' => $note ? mb_substr($note, 0, 200) : null, 'mode' => static::mode(), 'at' => now()->toIso8601String()]] + PlatformSetting::get(static::KEY));
    }

    private static function decryptSaved(mixed $v): mixed
    {
        return is_string($v) && str_starts_with($v, 'enc:') ? rescue(fn () => Crypt::decryptString(substr($v, 4)), null, false) : $v;
    }
}
