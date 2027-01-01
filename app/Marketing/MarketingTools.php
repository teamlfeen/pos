<?php

namespace App\Marketing;

use App\Models\OnlineStore;

/**
 * أدوات التسويق والتحليلات لكل متجر (TAS-4162، فوق TAS-3778):
 * - الإعدادات في online_stores.tracking: ‎{tools: {key: {on, field…}}, events: [..], server: bool, catalog: {lang, currency}, robots: text, status: {key: {ok, at, msg}}}‎.
 *   والصيغة القديمة المسطحة ‎{ga4: 'G-…'}‎ تُقرأ كأدوات مفعّلة.
 * - الرموز السرية (Access Token وapi_secret) في online_stores.marketing_secrets المشفّر، ولا تُعرض بعد الحفظ.
 * - يحفظ التاجر المعرّفات فقط (لا نصًا برمجيًا)، والقالب يكتب السكربت الرسمي لكل أداة.
 */
class MarketingTools
{
    /** الأحداث بأسمائها البرمجية (GA4) ← الاسم العربي. refund من الخادم فقط */
    public const EVENTS = [
        'page_view' => 'زيارة الصفحة',
        'search' => 'البحث',
        'view_item_list' => 'عرض قائمة المنتجات',
        'select_item' => 'اختيار منتج',
        'view_item' => 'مشاهدة منتج',
        'add_to_wishlist' => 'الإضافة إلى المفضلة',
        'add_to_cart' => 'الإضافة إلى السلة',
        'remove_from_cart' => 'الإزالة من السلة',
        'view_cart' => 'مشاهدة السلة',
        'begin_checkout' => 'بدء إتمام الطلب',
        'add_shipping_info' => 'إضافة معلومات الشحن',
        'add_payment_info' => 'إضافة معلومات الدفع',
        'purchase' => 'إتمام الشراء',
        'refund' => 'استرداد المبلغ',
    ];

    /** مجموعات العرض في الصفحة */
    public const GROUPS = [
        'google' => 'Google',
        'ads' => 'منصات الإعلانات',
        'behavior' => 'تحليل سلوك الزوار',
        'other' => 'أدوات أخرى',
    ];

    /**
     * الأداة ← [الاسم، المجموعة، الحقول، الأحداث التي تستقبلها ('*' = كلها، [] = زيارات فقط)، وصف قصير].
     * الحقل ← [التسمية، المثال، النمط، إجباري، سري].
     */
    public const TOOLS = [
        'ga4' => ['Google Analytics 4', 'google', [
            'id' => ['معرّف القياس (Measurement ID)', 'G-XXXXXXXXXX', '/^G-[A-Z0-9]{4,15}$/i', true, false],
            'api_secret' => ['المفتاح السري لبروتوكول القياس (للإرسال من الخادم)', 'xxxxxxxxxxxxxxxxxxxxxx', '/^[A-Za-z0-9_-]{10,64}$/', false, true],
        ], '*', 'الزيارات والتجارة الإلكترونية كاملة.'],
        'gtm' => ['Google Tag Manager', 'google', [
            'id' => ['معرّف الحاوية (Container ID)', 'GTM-XXXXXXX', '/^GTM-[A-Z0-9]{4,10}$/i', true, false],
        ], '*', 'كل الأحداث في طبقة البيانات (dataLayer) بصيغة GA4.'],
        'gads' => ['Google Ads', 'google', [
            'id' => ['معرّف التحويل (Conversion ID)', 'AW-123456789', '/^AW-\d{6,15}$/i', true, false],
            'label' => ['تصنيف التحويل (Conversion Label)', 'AbC-D_efG12hIjKl', '/^[A-Za-z0-9_-]{5,40}$/', true, false],
        ], ['purchase'], 'تحويل الشراء بقيمته ورقم الطلب.'],
        'gsc' => ['Google Search Console', 'google', [], [], 'رابط المتجر وخريطة الموقع، وإثبات الملكية من صفحة النطاق.'],
        'gmc' => ['Google Merchant Center', 'google', [], [], 'كتالوج المنتجات يتحدّث تلقائيًا.'],
        'meta' => ['Meta Pixel', 'ads', [
            'id' => ['معرّف البكسل (Pixel ID)', '123456789012345', '/^\d{8,20}$/', true, false],
        ], '*', 'فيسبوك وإنستغرام.'],
        'meta_capi' => ['Meta Conversions API', 'ads', [
            'id' => ['معرّف البكسل (Pixel ID)', '123456789012345', '/^\d{8,20}$/', true, false],
            'token' => ['رمز الوصول (Access Token)', 'EAAB…', '/^[A-Za-z0-9_-]{20,400}$/', true, true],
            'test_code' => ['رمز أحداث الاختبار (اختياري)', 'TEST12345', '/^[A-Za-z0-9]{4,20}$/', false, false],
        ], ['purchase'], 'الإرسال من الخادم، فلا تضيع التحويلات مع مانعات الإعلانات.'],
        'tiktok' => ['TikTok Pixel', 'ads', [
            'id' => ['معرّف البكسل', 'CXXXXXXXXXXXXXXXXXXX', '/^[A-Z0-9]{10,30}$/i', true, false],
        ], ['page_view', 'search', 'view_item', 'add_to_wishlist', 'add_to_cart', 'begin_checkout', 'add_payment_info', 'purchase'], ''],
        'tiktok_api' => ['TikTok Events API', 'ads', [
            'id' => ['معرّف البكسل', 'CXXXXXXXXXXXXXXXXXXX', '/^[A-Z0-9]{10,30}$/i', true, false],
            'token' => ['رمز الوصول (Access Token)', 'xxxxxxxxxxxxxxxxxxxxxxxx', '/^[A-Za-z0-9_-]{20,400}$/', true, true],
            'test_code' => ['رمز أحداث الاختبار (اختياري)', 'TEST12345', '/^[A-Za-z0-9]{4,20}$/', false, false],
        ], ['purchase'], 'الإرسال من الخادم بالربط اليدوي.'],
        'snap' => ['Snapchat Ads', 'ads', [
            'org' => ['معرّف المؤسسة (Organization ID)', 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', false, false],
            'account' => ['معرّف الحساب الإعلاني (Ad Account ID)', 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', false, false],
            'id' => ['معرّف البكسل (Pixel ID)', 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', true, false],
            'token' => ['رمز Conversions API (اختياري، للإرسال من الخادم)', 'xxxxxxxxxxxxxxxxxxxxxxxx', '/^[A-Za-z0-9._-]{20,600}$/', false, true],
        ], ['page_view', 'search', 'view_item_list', 'view_item', 'add_to_wishlist', 'add_to_cart', 'begin_checkout', 'add_payment_info', 'purchase'], 'من Snapchat Ads Manager ← Events Manager.'],
        'x' => ['X Pixel', 'ads', [
            'id' => ['معرّف البكسل', 'o1abc', '/^[a-z0-9]{4,10}$/i', true, false],
            // معرّف حدث X لكل حدث يختاره التاجر: tw-<pixel>-<event>
            'events' => ['معرّفات الأحداث', 'tw-o1abc-o1abd', '/^tw-[a-z0-9]{4,10}-[a-z0-9]{4,10}$/i', false, false],
        ], ['page_view', 'search', 'view_item', 'add_to_wishlist', 'add_to_cart', 'begin_checkout', 'add_payment_info', 'purchase'], 'لكل حدث معرّفه من X Ads Manager.'],
        'clarity' => ['Microsoft Clarity', 'behavior', [
            'id' => ['معرّف المشروع (Project ID)', 'abcd1234ef', '/^[a-z0-9]{6,14}$/i', true, false],
        ], [], 'تسجيلات الجلسات والخرائط الحرارية.'],
        'hotjar' => ['Hotjar', 'behavior', [
            'id' => ['معرّف الموقع (Site ID)', '1234567', '/^\d{5,10}$/', true, false],
        ], [], ''],
        'crazyegg' => ['Crazy Egg', 'behavior', [
            'id' => ['رقم الحساب', '00123456', '/^\d{8}$/', true, false],
        ], [], ''],
        'contentsquare' => ['Contentsquare', 'behavior', [
            'id' => ['معرّف التتبّع', 'a1b2c3d4e5f6', '/^[a-f0-9]{8,20}$/i', true, false],
        ], [], ''],
        'yandex' => ['Yandex Metrica', 'other', [
            'id' => ['معرّف العدّاد', '12345678', '/^\d{5,10}$/', true, false],
        ], '*', 'الزيارات وأهداف الأحداث.'],
        'smartarget' => ['Smartarget', 'other', [
            'id' => ['معرّف المستخدم', 'AbCd1234', '/^[A-Za-z0-9_-]{6,64}$/', true, false],
        ], [], 'أدوات التواصل والإشعارات على الصفحة.'],
    ];

    /** الأدوات التي ترسل من الخادم (purchase وrefund) */
    public const SERVER = ['ga4', 'meta_capi', 'tiktok_api', 'snap'];

    /** أدوات بلا خانات: تظهر في القائمة دائمًا كربط جاهز */
    public const BUILTIN = ['gsc', 'gmc'];

    /** @return array{tools: array<string, array>, events: list<string>, server: bool, catalog: array{lang: string, currency: ?string, rate: ?float}, robots: string, status: array} */
    public static function settings(OnlineStore $store): array
    {
        $raw = (array) ($store->tracking ?? []);
        if (! isset($raw['tools']) && ! isset($raw['events'])) {
            // الصيغة القديمة (TAS-3778): ‎{ga4: 'G-…', meta: '…'}‎ كلها مفعّلة
            $raw = ['tools' => collect($raw)->filter(fn ($v, $k) => is_string($v) && $v !== '')->map(fn ($v) => ['on' => true, 'id' => $v])->all()];
        }
        $tools = collect((array) ($raw['tools'] ?? []))->only(array_keys(self::TOOLS))->map(fn ($t) => is_array($t) ? $t : [])->all();

        return [
            'tools' => $tools,
            'events' => array_values(array_intersect(array_keys(self::EVENTS), (array) ($raw['events'] ?? array_keys(self::EVENTS)))),
            'server' => (bool) ($raw['server'] ?? true),
            'catalog' => ['lang' => in_array($raw['catalog']['lang'] ?? null, ['ar', 'en'], true) ? $raw['catalog']['lang'] : 'ar', 'currency' => $raw['catalog']['currency'] ?? null, 'rate' => isset($raw['catalog']['rate']) ? (float) $raw['catalog']['rate'] : null],
            'robots' => (string) ($raw['robots'] ?? ''),
            'status' => (array) ($raw['status'] ?? []),
        ];
    }

    /** الرموز السرية المحفوظة ‎{tool: {field: value}}‎ */
    public static function secrets(OnlineStore $store): array
    {
        return (array) ($store->marketing_secrets ?? []);
    }

    /** قيمة حقل: العادي من الإعدادات، والسري من العمود المشفّر */
    public static function value(OnlineStore $store, string $tool, string $field, ?array $set = null): ?string
    {
        $secret = self::TOOLS[$tool][2][$field][4] ?? false;
        $v = $secret ? (self::secrets($store)[$tool][$field] ?? null) : (($set ?? self::settings($store))['tools'][$tool][$field] ?? null);

        return is_string($v) && $v !== '' ? $v : null;
    }

    /**
     * الأدوات المفعّلة وخاناتها الإجبارية صحيحة ← حقولها (العادية فقط، فلا يصل سر إلى الصفحة).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function active(OnlineStore $store, ?array $set = null): array
    {
        $set ??= self::settings($store);
        $out = [];
        foreach ($set['tools'] as $k => $t) {
            if (! ($t['on'] ?? false) || in_array($k, self::BUILTIN, true) || self::problem($store, $k, $set)) {
                continue;
            }
            $out[$k] = collect(self::TOOLS[$k][2])->reject(fn ($f) => $f[4])->keys()->mapWithKeys(fn ($f) => [$f => $t[$f] ?? null])->all();
        }

        return $out;
    }

    /** سبب عدم جاهزية الأداة (خانة إجبارية ناقصة أو غير صالحة)، وnull = جاهزة */
    public static function problem(OnlineStore $store, string $tool, ?array $set = null): ?string
    {
        foreach (self::TOOLS[$tool][2] as $f => [$label, , $re, $required]) {
            if ($f === 'events') {
                continue;
            }
            $v = self::value($store, $tool, $f, $set);
            if ($v === null ? $required : ! preg_match($re, $v)) {
                return __('أكمل خانة «:field».', ['field' => __($label)]);
            }
        }

        return null;
    }

    /**
     * حالة الاتصال للعرض: off (معطلة)، incomplete (ناقصة)، ready (جاهزة تنتظر أول حدث)، ok (آخر إرسال أو اختبار نجح)، error.
     *
     * @return array{0: string, 1: string, 2: ?string} [الحالة، النص، التفاصيل]
     */
    public static function state(OnlineStore $store, string $tool, ?array $set = null): array
    {
        $set ??= self::settings($store);
        if (in_array($tool, self::BUILTIN, true)) {
            return ['ok', __('جاهز'), null];
        }
        if (! ($set['tools'][$tool]['on'] ?? false)) {
            return ['off', __('معطّلة'), null];
        }
        if ($p = self::problem($store, $tool, $set)) {
            return ['incomplete', __('ناقصة'), $p];
        }
        $st = $set['status'][$tool] ?? null;
        if ($st) {
            $at = isset($st['at']) ? \Illuminate\Support\Carbon::parse($st['at'])->timezone(config('app.display_timezone'))->translatedFormat('j M، H:i') : null;

            return ($st['ok'] ?? false) ? ['ok', __('متصلة'), $at ? __('آخر نجاح :at', ['at' => $at]) : null] : ['error', __('خطأ في الاتصال'), trim(($st['msg'] ?? '').($at ? ' — '.$at : ''))];
        }

        return ['ready', __('مفعّلة'), __('تنتظر أول حدث من المتجر.')];
    }

    /** الأحداث التي تستقبلها الأداة من الأحداث التي اختارها التاجر */
    public static function eventsFor(string $tool, array $chosen): array
    {
        $supported = self::TOOLS[$tool][3];

        return $supported === '*' ? $chosen : array_values(array_intersect($chosen, $supported));
    }

    /** تسجيل نتيجة اختبار أو إرسال من الخادم */
    public static function report(OnlineStore $store, string $tool, bool $ok, ?string $msg = null): void
    {
        $set = self::settings($store->refresh());
        $set['status'][$tool] = ['ok' => $ok, 'at' => now()->toIso8601String(), 'msg' => $msg ? mb_substr($msg, 0, 200) : null];
        $store->forceFill(['tracking' => self::pack($set)])->saveQuietly();
    }

    /** شكل المعرّف كما تكتبه المنصة: حروف كبيرة لمعرّفات Google وTikTok، وصغيرة لـ Snapchat وX */
    public static function normalize(string $tool, string $field, string $v): string
    {
        return match (true) {
            in_array($tool, ['ga4', 'gtm', 'gads', 'tiktok', 'tiktok_api'], true) && $field === 'id' => strtoupper($v),
            in_array($tool, ['snap', 'x'], true) && $field !== 'token' => strtolower($v),
            default => $v,
        };
    }

    /** الإعدادات للحفظ في العمود */
    public static function pack(array $set): array
    {
        return collect($set)->only(['tools', 'events', 'server', 'catalog', 'robots', 'status'])->all();
    }
}
