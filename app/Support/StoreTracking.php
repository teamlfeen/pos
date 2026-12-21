<?php

namespace App\Support;

use App\Models\OnlineStore;

/**
 * أكواد التتبع في المتجر (TAS-3778): Google Analytics 4، وGoogle Tag Manager، وMeta Pixel، وSnap Pixel، وTikTok Pixel.
 * يحفظ التاجر المعرّف فقط (لا نصًا برمجيًا)، فالقالب يكتب السكربت الرسمي لكل منصة ويطلق الأحداث نفسها عليها كلها.
 */
class StoreTracking
{
    /** المفتاح ← [الاسم، ومثال، والنمط] */
    public const PLATFORMS = [
        'ga4' => ['Google Analytics 4', 'G-XXXXXXXXXX', '/^G-[A-Z0-9]{4,15}$/i'],
        'gtm' => ['Google Tag Manager', 'GTM-XXXXXXX', '/^GTM-[A-Z0-9]{4,10}$/i'],
        'meta' => ['Meta Pixel', '123456789012345', '/^\d{8,20}$/'],
        'snap' => ['Snap Pixel', 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i'],
        'tiktok' => ['TikTok Pixel', 'CXXXXXXXXXXXXXXXXXXX', '/^[A-Z0-9]{10,30}$/i'],
    ];

    /** @return array<string, string> المعرّفات الصالحة فقط */
    public static function ids(OnlineStore $store): array
    {
        return collect((array) ($store->tracking ?? []))->only(array_keys(self::PLATFORMS))
            ->map(fn ($v) => trim((string) $v))->filter(fn ($v, $k) => $v !== '' && preg_match(self::PLATFORMS[$k][2], $v))->all();
    }

    /** أسماء الحقول في رسائل التحقق */
    public static function attributes(): array
    {
        return collect(self::PLATFORMS)->mapWithKeys(fn ($p, $k) => ["tracking.$k" => __('معرّف :platform', ['platform' => $p[0]])])->all();
    }

    /** قواعد التحقق لحقول tracking.* */
    public static function rules(): array
    {
        return ['tracking' => ['nullable', 'array']] + collect(self::PLATFORMS)->mapWithKeys(fn ($p, $k) => ["tracking.$k" => ['nullable', 'string', 'max:60', 'regex:'.$p[2]]])->all();
    }

    /** @return array<string, string>|null للحفظ: الفارغ يُحذف، والحروف الكبيرة حيث يلزم */
    public static function clean(?array $input): ?array
    {
        $out = collect((array) $input)->only(array_keys(self::PLATFORMS))->map(fn ($v, $k) => $k === 'snap' ? strtolower(trim((string) $v)) : strtoupper(trim((string) $v)))
            ->filter()->all();

        return $out ?: null;
    }
}
