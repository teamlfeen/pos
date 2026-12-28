<?php

namespace App\Platform;

use App\Models\Conversation;
use App\Models\DataRequest;
use App\Models\Establishment;
use App\Models\MarketerPayout;
use App\Models\OnlineStore;
use App\Models\SectorRequest;
use App\Models\StorePayout;
use App\Models\StorePayoutAccount;
use App\Models\Subscription;

/**
 * القائمة الجانبية للوحة المنصة (TAS-2948): مجموعات الصفحات، وعدد ما ينتظر الإجراء بجانب كل صفحة.
 * العدادات تُحسب مرة لكل طلب، فتتغير فور أي إجراء.
 * واللوحة مساحتان (TAS-3421): «لوحة التحكم» للعمل اليومي و«الإعدادات» للتكاملات والفريق، لكل منهما قائمتها وصفحتها الرئيسية.
 */
class AdminNav
{
    /** [المساحة => [التسمية، الأيقونة]] بترتيب المبدّل في الشريط العلوي */
    public const SPACES = [
        'control' => ['لوحة التحكم', 'M4 4h6.5v6.5H4zM13.5 4H20v6.5h-6.5zM4 13.5h6.5V20H4zM13.5 13.5H20V20h-6.5z'],
        'settings' => ['الإعدادات', 'M10.3 4.3c.4-1.7 3-1.7 3.4 0a1.7 1.7 0 002.6 1.1c1.5-.9 3.3.8 2.4 2.4a1.7 1.7 0 001 2.5c1.8.5 1.8 3 0 3.5a1.7 1.7 0 00-1 2.5c.9 1.6-.9 3.3-2.4 2.4a1.7 1.7 0 00-2.6 1.1c-.4 1.7-3 1.7-3.4 0a1.7 1.7 0 00-2.6-1.1c-1.5.9-3.3-.8-2.4-2.4a1.7 1.7 0 00-1-2.5c-1.8-.5-1.8-3 0-3.5a1.7 1.7 0 001-2.5c-.9-1.6.9-3.3 2.4-2.4a1.7 1.7 0 002.6-1.1zM15 12a3 3 0 11-6 0 3 3 0 016 0z'],
    ];

    /**
     * [المجموعة => [[المسار، التسمية، الأيقونة، مفتاح العداد أو null]]] — المجموعة '' بلا عنوان، وأول صفحة فيها الصفحة الرئيسية للمساحة.
     * بلا مساحة: مجموعات المساحتين معًا (مجموعتا '' مدموجتان).
     */
    public static function groups(?string $space = null): array
    {
        if ($space === null) {
            $all = [];
            foreach (array_keys(self::SPACES) as $key) {
                foreach (self::groups($key) as $group => $items) {
                    $all[$group] = array_merge($all[$group] ?? [], $items);
                }
            }

            return $all;
        }

        return $space === 'settings' ? self::settingsGroups() : self::controlGroups();
    }

    private static function controlGroups(): array
    {
        return [
            '' => [
                ['admin.dashboard', 'نظرة عامة', 'M4 4h6.5v6.5H4zM13.5 4H20v6.5h-6.5zM4 13.5h6.5V20H4zM13.5 13.5H20V20h-6.5z', null],
            ],
            'المتاجر والاشتراكات' => [
                ['admin.stores.index', 'المتاجر', 'M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6', 'stores'],
                ['admin.plans.services', 'الخدمات الأساسية وأسعارها', 'M4 6h16M4 12h16M4 18h10M18 16l2 2-2 2', null],
                ['admin.plans.index', 'الباقات والأسعار', 'M20.6 13.4l-7.2 7.2a2 2 0 01-2.8 0L3 13V3h10l7.6 7.6a2 2 0 010 2.8zM7.5 7.5h.01', null],
                ['admin.addons.index', 'أسعار الإضافات', 'M12 4v16m8-8H4', null],
                ['admin.services.index', 'الخدمات', 'M3 11l15-6v14L3 13zM7 12.5V18a2 2 0 004 0v-4', 'services'],
                ['admin.messaging.edit', 'رصيد الرسائل', 'M4 5h16v11H8l-4 4zM9 10h6', null],
                ['admin.marketers.index', 'المسوقون بالعمولة', 'M17 20h5v-2a3 3 0 00-5.4-1.8M17 20H7m10 0v-2c0-.7-.1-1.3-.4-1.8M7 20H2v-2a3 3 0 015.4-1.8M7 20v-2c0-.7.1-1.3.4-1.8m0 0a5 5 0 019.2 0M15 7a3 3 0 11-6 0 3 3 0 016 0z', 'marketers'],
                ['admin.referrals.index', 'إحالات التجار', 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8zM19 8v6M22 11h-6', 'billing'],
                ['admin.preview-links.index', 'روابط المعاينة', 'M10 14a5 5 0 007 0l3-3a5 5 0 00-7-7l-1 1M14 10a5 5 0 00-7 0l-3 3a5 5 0 007 7l1-1', null],
                ['admin.libraries.index', 'مكتبات المنتجات', 'M4 19.5V5a2 2 0 012-2h3v18H6a2 2 0 01-2-1.5zM9 3h4v18H9zM14.5 4.2l3.8-1 3.6 16.6-3.8 1z', null],
            ],
            'الشحن' => [
                ['admin.shipments.index', 'سجل الشحنات', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zm10 0a2 2 0 100-4 2 2 0 000 4z', null],
                // المزودون الوسطاء (TAS-3962): صفحة لكلٍّ منهم بحسابه وأسعاره وشحناته
                ['admin.shipping.provider.torod', 'منصة طرود', 'M21 8l-9-5-9 5v8l9 5 9-5zM3 8l9 5 9-5M12 13v8', null],
                ['admin.shipping.provider.oto', 'OTO', 'M21 8l-9-5-9 5v8l9 5 9-5zM3 8l9 5 9-5M12 13v8', null],
            ],
            'الدعم' => [
                ['admin.support.index', 'تذاكر الدعم', 'M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12zM9.5 9.5a2.5 2.5 0 114 2c-.9.5-1.5 1-1.5 2M12 16.5h.01', 'support'],
                ['admin.complaints.index', 'الشكاوى', 'M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z', 'complaints'],
                ['admin.help.index', 'مركز المساعدة', 'M4 5a2 2 0 012-2h13v16H6a2 2 0 00-2 2zM4 5v16M8 7h7M8 11h5', null],
                ['admin.community.index', 'مجتمع التجار', 'M17 20h5v-2a3 3 0 00-5.4-1.8M9 20H2v-2a3 3 0 015.4-1.8M15 7a3 3 0 11-6 0 3 3 0 016 0zM7 20v-2a5 5 0 0110 0v2', 'community'],
                ['admin.help.news.index', 'أخبار المنصة', 'M4 5h13v14H6a2 2 0 01-2-2zM17 9h3v8a2 2 0 01-2 2M8 9h5M8 13h5', null],
            ],
            'المدفوعات' => [
                ['admin.payments.index', 'المدفوعات الإلكترونية', 'M3 6h18v12H3zM3 10h18M7 15h3', null],
                ['admin.service-wallets.index', 'رصيد الخدمات', 'M3 7h18v12H3zM3 7l2-3h14l2 3M16 13h2', null],
                ['admin.store-payments.index', 'مدفوعات المتاجر', 'M12 8c-2 0-3 .9-3 2s1 2 3 2 3 .9 3 2-1 2-3 2m0-8V6m0 10v2M4 4h16v16H4z', 'store_payments'],
                ['admin.lfeen-points.index', 'نقاط لفين', 'M12 2.5l2.9 5.9 6.6 1-4.8 4.6 1.1 6.5L12 17.4l-5.8 3.1 1.1-6.5L2.5 9.4l6.6-1z', null],
            ],
        ];
    }

    private static function settingsGroups(): array
    {
        return [
            '' => [
                ['admin.settings', 'كل الإعدادات', self::SPACES['settings'][1], null],
            ],
            'التكاملات' => [
                ['admin.shipping.edit', 'الشحن عبر المنصة', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zm10 0a2 2 0 100-4 2 2 0 000 4z', null],
                ['admin.sms.edit', 'الرسائل النصية', 'M4 5h16v11H8l-4 4z', null],
                ['admin.mail.edit', 'البريد', 'M3 6h18v12H3zM3 7l9 6 9-6', null],
                ['admin.maps.edit', 'الخرائط', 'M9 4L3 6v14l6-2 6 2 6-2V4l-6 2zM9 4v14M15 6v14', null],
                ['admin.nafath.edit', 'نفاذ', 'M3 5h18v14H3zM7 10a2 2 0 104 0 2 2 0 00-4 0M5.5 16c.5-1.7 1.8-2.5 3.5-2.5s3 .8 3.5 2.5M14 9h5M14 12h5M14 15h3', null],
                ['admin.absher.edit', 'أبشر', 'M7 2.5h10a2 2 0 012 2v15a2 2 0 01-2 2H7a2 2 0 01-2-2v-15a2 2 0 012-2zM10.5 18.5h3M9.5 10.5l2 2 3.5-3.5', null],
                ['admin.iban-verification.edit', 'التحقق من الآيبان', 'M3 10l9-6 9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 20h18', null],
                ['admin.ai-assistants.edit', 'المساعدات الذكية', 'M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z', null],
                ['admin.ai-models.edit', 'نماذج الذكاء للدعم', 'M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.4-4 8-9 8a9.8 9.8 0 01-4-.8L3 20l1.4-3.7A7.5 7.5 0 013 12c0-4.4 4-8 9-8s9 3.6 9 8z', null],
            ],
            'المنصة' => [
                ['admin.team.index', 'الفريق والصلاحيات', 'M16 19v-1a4 4 0 00-4-4H6a4 4 0 00-4 4v1M9 10a3.5 3.5 0 100-7 3.5 3.5 0 000 7zM22 19v-1a4 4 0 00-3-3.9M16 3.1a3.5 3.5 0 010 6.8', null],
                ['admin.store-settings.edit', 'إعدادات المتاجر', 'M10.3 4.3c.4-1.7 3-1.7 3.4 0a1.7 1.7 0 002.6 1.1c1.5-.9 3.3.8 2.4 2.4a1.7 1.7 0 001 2.5c1.8.5 1.8 3 0 3.5a1.7 1.7 0 00-1 2.5c.9 1.6-.9 3.3-2.4 2.4a1.7 1.7 0 00-2.6 1.1c-.4 1.7-3 1.7-3.4 0a1.7 1.7 0 00-2.6-1.1c-1.5.9-3.3-.8-2.4-2.4a1.7 1.7 0 00-1-2.5c-1.8-.5-1.8-3 0-3.5a1.7 1.7 0 001-2.5c-.9-1.6.9-3.3 2.4-2.4a1.7 1.7 0 002.6-1.1zM15 12a3 3 0 11-6 0 3 3 0 016 0z', null],
                ['admin.data-requests.index', 'طلبات البيانات', 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z', 'data_requests'],
            ],
        ];
    }

    /**
     * المجموعات بالصفحات التي يفتحها المشرف فقط (TAS-3177)، والمجموعة الفارغة تختفي.
     * ورئيسية الإعدادات لا تظهر وحدها: تُفتح لمن يفتح صفحة أخرى في المساحة (TAS-3421).
     */
    public static function visible(?\App\Models\PlatformAdmin $admin, ?string $space = null): array
    {
        if ($space === null) {
            $all = [];
            foreach (array_keys(self::SPACES) as $key) {
                foreach (self::visible($admin, $key) as $group => $items) {
                    $all[$group] = array_merge($all[$group] ?? [], $items);
                }
            }

            return $all;
        }
        $groups = collect(self::groups($space))
            ->map(fn ($items) => array_values(array_filter($items, fn ($i) => $admin?->canOpenRoute($i[0]))))
            ->filter();

        return $space === 'settings' && $groups->except('')->isEmpty() ? [] : $groups->all();
    }

    /** المساحات التي يفتحها المشرف: [المفتاح => [التسمية، الأيقونة، رابط الصفحة الرئيسية]] — المساحة الفارغة تختفي */
    public static function spaces(?\App\Models\PlatformAdmin $admin): array
    {
        $out = [];
        foreach (self::SPACES as $key => [$label, $icon]) {
            if ($groups = self::visible($admin, $key)) {
                $out[$key] = [$label, $icon, collect($groups)->flatten(1)->first()[0]];
            }
        }

        return $out;
    }

    /** مساحة الصفحة الحالية من أطول مسار مطابق، أو null لصفحة خارج المساحتين (أمان الحساب) */
    public static function spaceOf(?string $current): ?string
    {
        $route = self::active($current);
        foreach (array_keys(self::SPACES) as $key) {
            if ($route && collect(self::groups($key))->flatten(1)->contains(fn ($i) => $i[0] === $route)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * ما ينتظر الإجراء: stores = طلبات اشتراك وتغيير باقة وإلغاء وتوثيق وفتح فئة نشاط، store_payments = متاجر تنتظر اعتماد الدفع وحسابات تسوية تنتظر المراجعة وتسويات مستحقة،
     * data_requests = طلبات بيانات جديدة. ومعها التفصيل لصفحة النظرة العامة.
     */
    public static function counts(): array
    {
        $attrs = request()->attributes;
        if ($attrs->has('admin_nav_counts')) {
            return $attrs->get('admin_nav_counts');
        }
        // ما يخص المتاجر يتبع نطاق المتاجر المختار (TAS-3877)، والدعم والشكاوى وطلبات البيانات للكل
        $scoped = fn ($query) => StoreScope::apply($query, 'establishment');
        $detail = [
            'subscription_requests' => $scoped(Subscription::whereNotNull('requested_plan_id'))->count(),
            'cancellations' => $scoped(Subscription::whereNotNull('cancel_requested_at')->where('status', '!=', 'cancelled'))->count(),
            'legal' => StoreScope::apply(Establishment::where('legal_status', 'pending'))->count(),
            'sector_requests' => $scoped(SectorRequest::where('status', 'pending'))->count(),
            'payments_review' => $scoped(OnlineStore::where('payments_status', 'pending'))->count(),
            'payouts_due' => $scoped(StorePayout::where('status', 'pending'))->count(),
            'payout_accounts' => $scoped(StorePayoutAccount::where('status', 'pending'))->count(),
            'data_requests' => DataRequest::where('status', 'new')->count(),
            'marketer_payouts' => MarketerPayout::where('status', 'pending')->count(),
            'service_orders' => $scoped(\App\Models\ServiceOrder::where('status', 'new'))->count(),
            'community_reports' => \App\Models\CommunityReport::where('status', 'open')->count(),
            'support' => Conversation::where('channel', 'support')->where('status', 'open')->where('last_sender', 'merchant')->count(),
        ];

        $counts = [
            'stores' => $detail['subscription_requests'] + $detail['cancellations'] + $detail['legal'] + $detail['sector_requests'],
            'store_payments' => $detail['payments_review'] + $detail['payouts_due'] + $detail['payout_accounts'],
            'data_requests' => $detail['data_requests'],
            'marketers' => $detail['marketer_payouts'],
            'support' => $detail['support'],
            'community' => $detail['community_reports'],
            'services' => $detail['service_orders'],
            'detail' => $detail,
        ];
        $attrs->set('admin_nav_counts', $counts);

        return $counts;
    }

    /** المسار النشط = أطول بادئة مطابقة (admin.store-payments.show → «مدفوعات المتاجر» لا «المتاجر») */
    public static function active(?string $current): ?string
    {
        $current = (string) $current;

        return collect(self::groups())->flatten(1)->pluck(0)
            ->map(fn ($r) => [$r, $current === $r ? 1000 : (str_starts_with($current, ($base = preg_replace('/\.(index|edit)$/', '', $r)).'.') ? strlen($base) : -1)])
            ->filter(fn ($x) => $x[1] >= 0)->sortByDesc(1)->first()[0] ?? null;
    }
}
