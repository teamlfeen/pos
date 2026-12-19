<?php

namespace App\Support;

/**
 * هوية المنصة ونطاقاتها الافتراضية (config/brand.php، TAS-2915).
 * الأغراض: pos (اللوحة ونقطة البيع)، وadmin (لوحة المنصة)، وstore (المتجر: store.lfeen.com/{slug})،
 * وmenu (المنيو: menu.lfeen.com/{token})، وmcp (خادم المساعدات الذكية)، وmed (بوابة لفين الطبي، TAS-3064)،
 * وpay (النطاق القصير لروابط الدفع: lfn.sa/{رمز}، TAS-3099)، وmaps (خريطة متاجر لفين في الجذر، وصفحة فروع المنشأة: maps.lfeen.com/b/{slug}، TAS-3204 وTAS-3206)،
 * وfit (بوابة مشتركي النادي الرياضي: fit.lfeen.com/{slug} = «عضويتي»، وبقية صفحات المتجر تحته، TAS-3617).
 * الغرض بلا نطاق يعمل على مضيف الطلب.
 */
class Brand
{
    public const PURPOSES = ['pos', 'admin', 'store', 'menu', 'mcp', 'med', 'pay', 'maps', 'fit'];

    /** أقسام القائمة الجانبية لبوابة لفين الطبي، وما يخرج منها من قائمة pos حين يكون لها نطاق */
    public const MED_GROUPS = ['لفين الطبي', 'المختبر والأشعة', 'المواعيد'];

    public const MED_ONLY_GROUPS = ['لفين الطبي', 'المختبر والأشعة'];

    /** مسارات القسم الطبي: تُفتح على نطاق لفين الطبي، ومن نطاق pos تُحوَّل إليه */
    public const MED_PATHS = ['medical', 'medical/*', 'lab', 'lab/*'];

    /** اسم المنصة بلغة الواجهة */
    /** اسم المساعد الذكي للتاجر (config brand.assistant) */
    public static function assistant(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' ? (string) config('brand.assistant_en') : (string) config('brand.assistant');
    }

    public static function name(?string $locale = null): string
    {
        if (self::onMed()) {
            return ($locale ?? app()->getLocale()) === 'en' ? (string) config('brand.med_name_en') : (string) config('brand.med_name');
        }

        return ($locale ?? app()->getLocale()) === 'en' ? (string) config('brand.name_en') : (string) config('brand.name');
    }

    /** مضيف الغرض (pos.lfeen.com) أو null إن لم يُضبط */
    public static function host(string $purpose): ?string
    {
        $h = strtolower(trim((string) config('brand.hosts.'.$purpose)));

        return $h !== '' ? $h : null;
    }

    /** جذر الغرض (https://store.lfeen.com) أو null */
    public static function root(string $purpose): ?string
    {
        $h = self::host($purpose);

        return $h ? 'https://'.$h : null;
    }

    /** غرض المضيف إن كان من نطاقات المنصة الجديدة */
    public static function purposeOf(string $host): ?string
    {
        $host = strtolower($host);
        foreach (self::PURPOSES as $p) {
            if (self::host($p) === $host) {
                return $p;
            }
        }

        return null;
    }

    /** هل الطلب الحالي على نطاق بوابة مشتركي النادي */
    public static function onFit(): bool
    {
        return self::host('fit') !== null && app()->bound('request') && strtolower(request()->getHost()) === self::host('fit');
    }

    /** هل الطلب الحالي على نطاق بوابة لفين الطبي */
    public static function onMed(): bool
    {
        return self::host('med') !== null && app()->bound('request') && strtolower(request()->getHost()) === self::host('med');
    }

    /** رابط صفحة من القسم العام (نقطة البيع…) يُبنى بنطاق pos حين يُطلب من بوابة لفين الطبي، فلا يفتح بهويتها */
    public static function posUrl(string $url): string
    {
        $root = self::root('pos');
        if (! $root || ! self::onMed()) {
            return $url;
        }
        $parts = parse_url($url);

        return $root.($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /** @return list<string> */
    public static function legacyHosts(): array
    {
        return array_values(array_filter(array_map(fn ($h) => strtolower(trim($h)), explode(',', (string) config('brand.legacy_hosts')))));
    }

    public static function isLegacy(string $host): bool
    {
        return in_array(strtolower($host), self::legacyHosts(), true);
    }

    /** كل نطاقات المنصة (الجديدة والقديمة): تُعامل نطاق منصة لا نطاق متجر، وتصدر شهاداتها @return list<string> */
    public static function hosts(): array
    {
        return array_values(array_unique([...array_filter(array_map(self::host(...), self::PURPOSES)), ...self::legacyHosts()]));
    }

    /**
     * بادئة صفحات فروع المنشآت على نطاق الخرائط: maps.lfeen.com/b/{slug}. والبادئة العربية القديمة
     * ‎/فروع/‎ (TAS-3206) تُحوَّل إليها 301، لأن الحروف العربية في الرابط تُنسخ مرمّزة وطويلة.
     */
    public const MAPS_BRANCHES = 'b';

    public const MAPS_BRANCHES_OLD = 'فروع';

    /** واجهة المتجر على نطاق النادي: fit.lfeen.com/{slug}/store، لأن ‎/{slug}‎ وحده بوابة المشترك */
    public const FIT_STORE = 'store';

    /**
     * الرابط المختصر على نطاق المتجر أو المنيو أو الخرائط: ‎/s/{slug}/…‎ ← ‎/{slug}/…‎ و‎/m/{token}…‎ ← ‎/{token}…‎،
     * و‎/places‎ (خريطة المتاجر) ← الجذر، و‎/b/{slug}…‎ يبقى كما هو.
     * وعلى نطاق النادي: ‎/s/{slug}/membership‎ ← ‎/{slug}‎، و‎/s/{slug}‎ ← ‎/{slug}/store‎، و‎/s/{slug}/…‎ ← ‎/{slug}/…‎.
     * والوسيط PlatformHosts يعيدها إلى مساراتها. غير ذلك يبقى كما هو.
     */
    public static function shortPath(string $purpose, string $path): string
    {
        if ($purpose === 'fit') {
            [$p, $q] = array_pad(explode('?', $path, 2), 2, null);
            if (preg_match('#^/s/([a-z0-9-]{3,40})(/.*)?$#', $p, $m)) {
                $rest = $m[2] ?? '';
                $p = '/'.$m[1].match ($rest) {
                    '/membership' => '', '' => '/'.self::FIT_STORE, default => $rest
                };
            }

            return $p.($q !== null ? '?'.$q : '');
        }
        if ($purpose === 'maps') {
            return $path === '/places' ? '/' : $path;
        }
        $prefix = ['store' => '/s/', 'menu' => '/m/'][$purpose] ?? null;

        return $prefix && str_starts_with($path, $prefix) ? substr($path, strlen($prefix) - 1) : $path;
    }

    /** رابط خادم MCP الذي يُلصق في Claude وChatGPT */
    public static function mcpUrl(): string
    {
        return (self::root('mcp') ?? rtrim(url('/'), '/')).'/mcp';
    }
}
