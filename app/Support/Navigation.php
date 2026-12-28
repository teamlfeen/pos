<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Product;
use App\Models\User;
use App\Platform\PosControls;
use App\Services\BranchChannels;
use App\Services\DiningLayout;

/**
 * أقسام القائمة الجانبية وعناصرها كما يراها المستخدم (الصلاحيات والإضافات المفعّلة)، مشتركة بين واجهة الويب وتطبيق التاجر (TAS-3384).
 * كل عنصر [route, label, icon, visible, params?]، و[null, label] عنوان فرعي داخل القسم.
 */
class Navigation
{
    /** كل شاشات القائمة الرئيسية والإعدادات، الظاهرة منها والمخفية عن المستخدم @return array<string, true> */
    public static function allRoutes(User $u): array
    {
        return collect([...array_values(self::items($u, false)), ...array_values(self::items($u, true))])->flatten(1)->pluck(0)->filter()->flip()->map(fn () => true)->all();
    }

    /** روابط القائمة قبل التصفية: [route, label, icon, visible, params?] @return array<string, list<array>> */
    private static function items(User $u, bool $inSettings): array
    {
        $cars = Vehicles::on($u->establishment); // قسم السيارات لمعرض السيارات (TAS-2931)
        $gifts = Gifting::on($u->establishment); // محل الهدايا والورد (TAS-2934)
        // شاشات المطعم تظهر للمنشأة التي لها نشاط «مطاعم» فعّال (والإضافة مفعّلة)
        $food = in_array('restaurant', Activity::activeModes($u->establishment), true);
        // [route, label, icon, visible, params?]، و[null, label] عنوان فرعي داخل القسم
        $storeCtx = $inSettings && Addons::on($u->establishment, 'online_store') ? StoreNav::current($u) : null;
        // بلا رقم ضريبي لا تظهر الضرائب ولا الفوترة الإلكترونية (طلب حسن #120): تظهران بعد إضافته في بيانات المنشأة
        $hasVat = filled($u->establishment?->vat_number);
        // تحويل المخزون وطلباته لمنشأة لها فرعان فعليان على الأقل، فلا تُحسب الفروع السحابية (TAS-3532)
        $transfers = StockSites::canTransfer($u->establishment);
        // نقطة البيع وصناديقها وشاشة العميل لمن يبيع من المحل، لا لمتجر إلكتروني وحده (TAS-3558)
        $pos = ! $u->establishment || in_array('pos', PosControls::scopes($u->establishment), true);
        // المنيو للمطعم أو لمن فعّل المنيو الرقمي للتجزئة
        $menu = $food || Addons::on($u->establishment, 'digital_menu');
        $wallet = ! $inSettings && $u->can('settings') && \App\Services\StorePayments::hasWalletCached($u->establishment_id);
        // قنوات المنشأة (TAS-3920): null لحساب بلا منشأة
        $channels = $u->establishment ? BranchChannels::forEstablishment($u->establishment) : null;
        $groups = $inSettings ? [
            '' => [
                ['settings.home', 'نظرة عامة', 'M4 5h7v7H4zM13 5h7v4h-7zM13 11h7v8h-7zM4 14h7v5H4z', true],
                // الإضافات مستقلة في الأعلى: تتحكم بما يظهر في القائمة كلها، لا بإعدادات المنشأة
                ['addons.index', 'الإضافات', 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM16.5 13v7M13 16.5h7', $u->can('settings')],
                // خدمات المنصة (TAS-3147): الإعلان والترويج بدفعة واحدة
                ['platform-services.index', 'الخدمات', 'M3 11l15-6v14L3 13zM7 12.5V18a2 2 0 004 0v-4', $u->can('settings')],
            ],
            // أقسام الإعدادات (طلب حسن #115): كل قسم بعناصره بدل جمعها كلها تحت «المنشأة»
            'المنشأة' => [
                ['structure', 'بيانات المنشأة', 'M4 21V5a2 2 0 012-2h8l6 6v12M9 21v-6h6v6', $u->can('settings')],
                // تعبئة المستندات والاتفاقيات (TAS-4065)
                ['fill-documents.index', 'تعبئة المستندات', 'M7 3h7l5 5v13H7zM14 3v5h5M10 17l1-3 5-5 2 2-5 5z', $u->can('fill-documents.view')],
                ['branches.index', 'الفروع', 'M3 21h18M5 21V10l7-5 7 5v11M9 21v-5h6v5M9 12h.01M15 12h.01', $u->can('settings')],
                ['branches-page-settings.index', 'صفحة الفروع', 'M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z', $u->can('settings')],
                ['domains.index', 'النطاقات', 'M4 5h16v6H4zM4 13h16v6H4zM8 8h.01M8 16h.01', $u->can('settings')],
                ['domain-ownership.index', 'إثبات ملكية النطاق', 'M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6zM9 12l2 2 4-4', $u->can('settings')],
                ['subscription.show', 'الاشتراك', 'M3 6h18v12H3zM3 10h18M7 15h3', $u->isOwner()],
                ['referrals.show', 'ادعُ تاجرًا', 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8zM19 8v6M22 11h-6', $u->isOwner()],
                ['service-wallet.show', 'رصيد الخدمات', 'M4 7a2 2 0 012-2h12v4M4 7v10a2 2 0 002 2h14V9H6a2 2 0 01-2-2zM16 14h.01', $u->can('settings')],
                ['message-credits.show', 'رصيد الرسائل', 'M4 5h16v11H8l-4 4zM9 10h6', $u->can('settings')],
            ],
            'البيع والمدفوعات' => [
                ['sales-policies.index', 'البيع والسياسات', 'M9 12l2 2 4-4M7 3h10l2 2v16H5V5z', $u->can('settings')],
                ['registers', 'الصناديق وأجهزة الشبكة', 'M3 7h18v10H3zM7 11h4M15 15h2', $pos && $u->can('settings')],
                ['customer-screen.edit', 'شاشة العميل', 'M3 4h18v12H3zM8 20h8M12 16v4M7 8h6M7 11h10', $pos && $u->can('settings')],
                ['accounts', 'طرق الدفع', 'M3 6h18v12H3zM3 10h18M7 15h3', $u->can('settings')],
                // الدفع الإلكتروني قسم مستقل للمنشأة كلها لا تابع للمتجر الإلكتروني (TAS-3233)
                ['online-payments.index', 'الدفع الإلكتروني', 'M2.5 7.5h19v10h-19zM2.5 11h19M6 15h3M15.5 4.5l3 3-3 3', $u->can('settings')],
                ['taxes.index', 'الضرائب', 'M19 5L5 19M7.5 8a1.5 1.5 0 100-3 1.5 1.5 0 000 3zm9 11a1.5 1.5 0 100-3 1.5 1.5 0 000 3z', $u->can('settings') && $hasVat],
                ['zatca.index', 'الفوترة الإلكترونية', 'M7 3h10l2 2v16l-3-2-2 2-2-2-2 2-2-2-3 2V5zM9 9h6M9 13h6', $u->can('settings') && $hasVat],
                ['loyalty.index', 'برنامج الولاء', 'M12 3l2.7 5.5 6 .9-4.4 4.2 1 6L12 16.8 6.7 19.6l1-6L3.3 9.4l6-.9z', $u->can('settings')],
                ['tourist.index', 'وضع السائح', 'M12 21a9 9 0 100-18 9 9 0 000 18zM3.6 9h16.8M3.6 15h16.8M12 3a14 14 0 010 18M12 3a14 14 0 000 18', $u->can('settings')],
            ],
            // الشحن قسم مستقل لا تابع للمتجر الإلكتروني (TAS-3723): الشحن قد يكون من المتجر أو من المحل
            'الشحن والتوصيل' => [
                ['shipping.index', 'شركات الشحن', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z', $u->can('settings') && Addons::on($u->establishment, 'online_store')],
                ['shipping.zones', 'مناطق التوصيل', 'M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z', $u->can('settings') && Addons::on($u->establishment, 'online_store')],
                ['shipping.international', 'الشحن الدولي', 'M12 21a9 9 0 100-18 9 9 0 000 18zM3.6 9h16.8M3.6 15h16.8M12 3a14 14 0 010 18M12 3a14 14 0 000 18', $u->can('settings') && Addons::on($u->establishment, 'online_store')],
            ],
            'المطعم والمنيو' => [
                ['menu-settings.index', 'المنيو الإلكتروني', 'M6 3h12v18H6zM9 7h6M9 11h6M9 15h3', $menu && $u->can('settings')],
                ['menu-settings.design', 'تصميم المنيو', 'M4 20l4-1 11-11-3-3L5 16zM14 6l3 3M4 4h6M4 8h3', $food && $u->can('settings')],
                // للفرع الذي فيه صالة فقط، والمطبخ السحابي بلا طاولات (TAS-3616)
                ['restaurant.tables.index', 'الطاولات', 'M4 10h16M6 10v10M18 10v10M8 6h8', $food && $u->can('settings') && DiningLayout::branches($u->establishment_id)->where('is_active', true)->exists()],
                ['restaurant.stations.index', 'أقسام المطبخ', 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h16v7H4z', $food && $u->can('settings')],
                ['restaurant.modifiers.index', 'إضافات الأصناف', 'M12 5v14M5 12h14M4 4h4M16 20h4', $food && $u->can('settings')],
                ['restaurant.delivery-apps.index', 'تطبيقات التوصيل', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z', $food && $u->can('settings')],
            ],
            // المتجر الإلكتروني قسم مستقل بعناوينه الفرعية (TAS-2954)، وروابطه على المتجر الحالي
            'المتجر الإلكتروني' => StoreNav::sidebar($u, $storeCtx),
            'الطباعة والتواصل' => [
                ['print-templates.index', 'الطباعة والقوالب', 'M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2M6 14h12v7H6z', $u->can('settings')],
                ['printers.index', 'الطابعات', 'M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2M6 14h12v7H6zM17 12h.01', $u->can('settings')],
                ['mail-accounts.index', 'البريد الإلكتروني', 'M3 6h18v12H3zM3 7l9 6 9-6', $u->can('settings')],
            ],
            'التخصيص' => [
                ['appearance.index', 'تخصيص المظهر', 'M12 3a9 9 0 000 18c1 0 1.5-.7 1.5-1.5 0-.4-.2-.8-.4-1.1-.3-.3-.4-.6-.4-1 0-.8.7-1.4 1.5-1.4H16a5 5 0 005-5c0-4.4-4-8-9-8zM7.5 12h.01M9.5 8h.01M14.5 8h.01', $u->can('settings')],
                ['custom-fields.index', 'الحقول الإضافية', 'M4 6h16M4 12h10M4 18h7m9-3v6m-3-3h6', $u->can('settings')],
            ],
            'الربط والذكاء' => [
                ['integrations.index', 'ربط زد وسلة', 'M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1', $u->can('settings')],
                ['developers.index', 'الواجهة البرمجية', 'M8 9l-4 3 4 3M16 9l4 3-4 3M14 5l-4 14', $u->can('settings')],
                ['ai-assistants.index', 'المساعدات الذكية', 'M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z', $u->can('settings')],
            ],
            'الوصول' => [
                ['users.index', 'المستخدمين', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1', $u->can('users')],
                ['roles.index', 'الأدوار والصلاحيات', 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z', $u->can('users')],
            ],
        ] : [
            '' => [
                ['dashboard', 'لوحة التحكم', 'M3 12l9-9 9 9M5 10v10h14V10', true],
                ['reports.index', 'التقارير', 'M4 20V10M10 20V4M16 20v-7M22 20H2', $u->can('reports')],
                ['support.index', 'دعم المنصة', 'M12 21a9 9 0 100-18 9 9 0 000 18zM9.5 9.5a2.5 2.5 0 114 2c-.9.5-1.5 1-1.5 2M12 16.5h.01', $u->can('support.view')],
            ],
            'المبيعات' => [
                ['pos', 'نقطة البيع', 'M3 3h18v4H3zM5 7v13h14V7M9 11h6', $pos && $u->can('sell')],
                // لا يُثبَّت على الجوال، فلا رابط له هناك (TAS-3273)
                ['desktop-app', 'تطبيق سطح المكتب', 'M3 4h18v12H3zM8 20h8M12 7v6m-3-3l3 3 3-3', $pos && $u->can('sell') && ! preg_match('/Android|iPhone|iPod|Mobile/i', (string) request()->userAgent())],
                ['kitchen.index', 'شاشة المطبخ', 'M7 3v8a2 2 0 002 2v8M5 3v5a2 2 0 002 2M9 3v5a2 2 0 01-2 2M17 21V3c-2 0-4 2-4 6v5h4', $food && $u->can('kitchen')],
                // طلبات تطبيقات التوصيل لمن ربط تطبيقًا (هنقرستيشن، جاهز…) لا لكل مطعم (طلب حسن 25/12)، والربط نفسه في الإعدادات
                ['restaurant.delivery.index', 'طلبات التطبيقات', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z', $food && $u->can('sell') && \App\Models\DeliveryChannel::query()->where('establishment_id', $u->establishment_id)->exists()],
                // «الطلبات» تحت المبيعات (طلب حسن 25/12، TAS-3930): صفحة طلبات القناة، ويُسمّى المتجر باسمه فقط إن ظهرت معه صفحة المنيو
                ['menu-orders.index', 'الطلبات', 'M6 3h12v18H6zM9 7h6M9 11h6M9 15h3', $menuOrders = $u->can('sell') && $food && in_array('menu', $channels ?? [], true)],
                // لوحة المراحل الحية صفحة مستقلة عن قوائم الطلبات (طلب حسن 25/12، TAS-3941)
                ['menu-orders.tracking', 'متابعة الطلبات', 'M4 5h4v14H4zM10 5h4v9h-4zM16 5h4v6h-4z', $menuOrders],
                ['online-orders.index', $menuOrders ? 'طلبات المتجر الإلكتروني' : 'الطلبات', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5', $u->can('sell') && (! $channels || in_array('store', $channels, true) || (in_array('menu', $channels, true) && ! $food))],
                // طلب الفاتورة يُدفع على الصندوق، والورديات للصناديق، فلا تظهران لمتجر إلكتروني وحده (TAS-3558)
                ['invoice-requests.index', 'طلبات الفواتير', 'M8 10h8M8 14h5M5 4h14v16H5z', $pos && $u->can('request-invoice')],
                // إعدادات المنيو في الإعدادات وحدها، وطلباته في «المبيعات ← الطلبات» (طلب حسن 25/12، TAS-3928 وTAS-3930)
                ['invoices.index', 'الفواتير والمرتجعات', 'M7 3h10l2 2v16l-3-2-2 2-2-2-2 2-2-2-3 2V5z', $u->can('sell') || $u->can('reports')],
                ['quotations.index', 'عروض الأسعار والطلبات', 'M9 5h6M9 3h6v4H9zM6 5H5v16h14V5h-1M8 12h8M8 16h5', $u->can('quote')],
                ['deposits.index', 'العربون والدفعات المقدمة', 'M12 8c-2 0-3 .9-3 2s1 2 3 2 3 .9 3 2-1 2-3 2m0-8V6m0 10v2M3 6h18v12H3z', $u->can('sell') || $u->can('manage-cash')],
                ['gift-cards.index', 'بطاقات الهدايا والقسائم', 'M3 8h18v4H3zM5 12v8h14v-8M12 8v12M12 8c-1.5-3-5-3.5-5-1s3.5 1 5 1c1.5 0 5 1.5 5-1s-3.5-2-5 1', $u->can('sell') || $u->can('manage-cash')],
            ],
            'الطلبات الداخلية' => [
                ['transfer-requests.index', 'طلبات التحويل', 'M4 7h12l-3-3M20 17H8l3 3M9 12h6', $transfers && ($u->can('stock') || $u->can('request-purchase'))],
                ['purchase-requests.index', 'طلبات الشراء الداخلية', 'M9 5h6M9 3h6v4H9zM6 5H5v16h14V5h-1M12 11v6M9 14h6', $u->can('purchase') || $u->can('request-purchase')],
            ],
            'العملاء والعروض' => [
                ['customers', 'العملاء', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1', $u->can('sell') || $u->can('reports') || $u->can('manage-cash')],
                ['price-lists.index', 'قوائم الأسعار والمجموعات', 'M4 6h16M4 12h10M4 18h7M17 15l2 2 4-4', $u->can('settings')],
                ['promotions.index', 'العروض الترويجية', 'M7 7h.01M3 11V4a1 1 0 011-1h7l10 10-8 8L3 11z', $u->can('settings')],
                ['promotions.slow-stock', 'المخزون الراكد', 'M4 7l8-4 8 4v10l-8 4-8-4zM4 7l8 4 8-4M12 11v10', $u->can('settings')],
                ['influencers.index', 'المؤثرون والتسويق بالعمولة', 'M11 5L6 9H3v6h3l5 4zM15.5 8.5a5 5 0 010 7M18.5 5.5a9 9 0 010 13', $u->can('settings')],
                ['inbox.index', 'رسائل العملاء', 'M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12zM8 10h8M8 14h5', $u->can('inbox.view')],
                ['mail.index', 'البريد الإلكتروني', 'M3 6h18v12H3zM3 7l9 6 9-6', $u->can('mail.view')],
            ],
            'معرض السيارات' => [
                ['vehicles.index', 'سيارات المعرض', 'M5 17h14M5 17a2 2 0 104 0M15 17a2 2 0 104 0M3 17v-5l2-5h14l2 5v5M3 12h18', $cars && $u->can('stock')],
                ['vehicles.leads', 'طلبات السيارات', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zM9 16l2 2 4-4', $cars && $u->can('stock')],
                ['vehicles.settings', 'المواصفات والتمويل', 'M4 6h16M4 12h10M4 18h7M17 15l2 2 4-4', $cars && $u->can('settings')],
            ],
            'الهدايا والورد' => [
                ['gifting.index', 'جدول التوصيل', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zM12 14v3l2 1', $gifts && $u->can('sell')],
                ['restaurant.modifiers.index', 'تصميم الباقات والإضافات', 'M12 3c2 3 5 4 5 8a5 5 0 01-10 0c0-4 3-5 5-8zM12 16v5M9 21h6', $gifts && $u->can('settings')],
                ['gifting.settings', 'إعدادات الهدايا والمناسبات', 'M3 8h18v4H3zM5 12v9h14v-9M12 8v13M12 8S10.5 3 8 4s0 4 4 4zm0 0s1.5-5 4-4 0 4-4 4z', $gifts && $u->can('settings')],
            ],
            'المواعيد' => [
                ['appointments.index', 'تقويم المواعيد', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zM9 15l2 2 4-4', $u->can('sell')],
                ['appointments.setup', 'الخدمات ومقدموها', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1M19 8v6M16 11h6', $u->can('settings')],
            ],
            'لفين الطبي' => [
                ['medical.index', 'الاستقبال والزيارات', 'M12 21s-7-4.4-7-10a4 4 0 017-2.6A4 4 0 0119 11c0 5.6-7 10-7 10zM12 9v4M10 11h4', $u->can('sell')],
                ['medical.patients.index', 'ملفات المرضى', 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z', $u->can('sell')],
                ['medical.claims.index', 'مطالبات التأمين', 'M9 12h6M9 16h6M7 3h7l5 5v12a1 1 0 01-1 1H7a1 1 0 01-1-1V4a1 1 0 011-1z', $u->can('manage-cash') || $u->can('reports')],
                ['medical.setup.index', 'العيادات والتأمين', 'M10.3 4.3a1.7 1.7 0 013.4 0 1.7 1.7 0 002.6 1.1 1.7 1.7 0 012.4 2.4 1.7 1.7 0 001 2.6 1.7 1.7 0 010 3.4 1.7 1.7 0 00-1 2.6 1.7 1.7 0 01-2.4 2.4 1.7 1.7 0 00-2.6 1 1.7 1.7 0 01-3.4 0 1.7 1.7 0 00-2.6-1 1.7 1.7 0 01-2.4-2.4 1.7 1.7 0 00-1-2.6 1.7 1.7 0 010-3.4 1.7 1.7 0 001-2.6 1.7 1.7 0 012.4-2.4 1.7 1.7 0 002.6-1.1zM12 15a3 3 0 100-6 3 3 0 000 6z', $u->can('settings')],
            ],
            'المختبر والأشعة' => [
                ['lab.index', 'طلبات الفحص', 'M9 3h6M10 3v6L4.5 18.5A2 2 0 006.2 21h11.6a2 2 0 001.7-2.5L14 9V3M7 15h10', $u->can('sell')],
                ['lab.catalog.index', 'دليل الفحوص', 'M4 6h16M4 12h16M4 18h10', $u->can('settings')],
            ],
            'بطاقات الخصم' => [
                ['discount-cards.index', 'البطاقات', 'M3 7a2 2 0 012-2h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2zM3 10h18M7 15h3', $u->can('sell')],
                ['discount-cards.network.index', 'شبكة الشركاء', 'M12 21s-6-5.3-6-10a6 6 0 0112 0c0 4.7-6 10-6 10zM12 13a2 2 0 100-4 2 2 0 000 4z', $u->can('settings')],
                ['discount-cards.report', 'تقرير البطاقات', 'M4 20V10M10 20V4M16 20v-7M22 20H2', $u->can('reports')],
            ],
            // النادي الرياضي (TAS-3615)
            'النادي الرياضي' => [
                ['gym.reception', 'الاستقبال والدخول', 'M4 7V5a1 1 0 011-1h2M17 4h2a1 1 0 011 1v2M20 17v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2M8 8h3v3H8zM13 13h3v3h-3zM13 8h3M8 16h3', $u->can('sell')],
                ['gym.index', 'مشتركو النادي', 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z', $u->can('sell')],
                ['gym.checkins', 'سجل دخول النادي', 'M9 5h6M9 3h6a1 1 0 011 1v1h2a1 1 0 011 1v14a1 1 0 01-1 1H6a1 1 0 01-1-1V6a1 1 0 011-1h2V4a1 1 0 011-1zM9 12h6M9 16h4', $u->can('sell')],
                ['gym.reports', 'تقارير النادي', 'M4 20V10M10 20V4M16 20v-7M22 20H2', $u->can('reports')],
                ['gym.plans', 'الباقات والإعدادات', 'M6 8v8M18 8v8M3 10v4M21 10v4M6 12h12', $u->can('settings')],
                ['gym.portal.design', 'تصميم البوابة', 'M4 5h16v10H4zM8 19h8M12 15v4', $u->can('settings')],
            ],
            // شركة الشحن والتوصيل (TAS-3370)
            'الشحن والتوصيل' => [
                ['courier.shipments.index', 'الشحنات', 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8M7.5 5.5l9 5', $u->can('deliver')],
                ['courier.scan', 'المسح في المحطات', 'M4 7V5a1 1 0 011-1h2M17 4h2a1 1 0 011 1v2M20 17v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2M8 8v8M11 8v8M14 8v8M17 8v8', $u->can('stock') || $u->can('deliver')],
                ['courier.manifests.index', 'كشوف التحميل', 'M9 5h6M9 3h6a1 1 0 011 1v1h2a1 1 0 011 1v14a1 1 0 01-1 1H6a1 1 0 01-1-1V6a1 1 0 011-1h2V4a1 1 0 011-1zM9 12h6M9 16h4', $u->can('stock') || $u->can('deliver')],
                ['courier.runs.index', 'جولات المندوبين', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z', $u->can('deliver')],
                ['courier.network.index', 'الشبكة والخزائن', 'M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z', $u->can('settings')],
                ['courier.types.index', 'أنواع الشحن', 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8', $u->can('settings')],
                ['courier.merchants.index', 'التجار', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1', $u->can('settings')],
                ['courier.remittances.index', 'تسوية التجار', 'M4 7h16v10H4zM12 14a2 2 0 100-4 2 2 0 000 4zM4 10h2M18 14h2', $u->can('settings')],
                ['courier.rates.index', 'قوائم الأسعار', 'M7 7h.01M3 11V3h8l10 10-8 8z', $u->can('settings')],
            ],
            'إيجار المعدات' => [
                ['rentals.pos', 'نقطة التأجير', 'M3 7h18v12H3zM3 11h18M7 15h2M16 3H8l-2 4h12z', $u->can('sell')],
                ['rentals.index', 'عقود الإيجار', 'M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6', $u->can('sell')],
                ['rentals.calendar', 'تقويم التوفر', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z', $u->can('sell')],
                ['rentals.items', 'المعدات وأسعارها', 'M4 7l8-4 8 4-8 4zM4 7v10l8 4 8-4V7', $u->can('stock') || $u->can('settings')],
            ],
            'الصيانة والضمان' => [
                ['work-orders.index', 'أوامر الشغل', 'M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z', $u->can('sell') || $u->can('request-invoice')],
                ['warranty.index', 'الضمانات', 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7zM9 12l2 2 4-4', $u->can('sell') || $u->can('stock')],
                ['warranty.agents', 'الوكلاء ومراكز الصيانة', 'M12 21s-7-6-7-11a7 7 0 0114 0c0 5-7 11-7 11zM12 12a2 2 0 100-4 2 2 0 000 4z', $u->can('stock') || $u->can('sell')],
            ],
            'المخزون' => [
                ['products', 'الأصناف والمخزون', 'M20 7l-8-4-8 4m16 0v10l-8 4m8-14l-8 4m0 10L4 17V7m8 14V11', true],
                // المواد الخام (طلب حسن 27/12): مكوّنات الوصفات والتغليف ومستهلكات التشغيل في قسم مستقل
                ['products.materials', 'المواد الخام', 'M6 8h12l-1.2 12H7.2zM9 8V6a3 3 0 016 0v2M10 13h4', $u->can('stock')],
                ['products.library', 'مكتبة المنتجات', 'M4 19.5V5a2 2 0 012-2h3v18H6a2 2 0 01-2-1.5zM9 3h4v18H9zM14.5 4.2l3.8-1 3.6 16.6-3.8 1z', $u->can('stock') && app(\App\Services\ProductLibrary::class)->offered($u->establishment)],
                ['stock-counts.index', 'جرد المخزون', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4', $u->can('stock-count')],
                ['transfers.index', 'تحويل المخزون', 'M7 7h13l-3-3M17 17H4l3 3', $transfers && $u->can('stock-transfer')],
                ['stock-orders.index', 'التعبئة والإنتاج والإتلاف', 'M4 7l8-4 8 4-8 4zM4 7v10l8 4 8-4V7M12 11v10', $u->can('stock-orders')],
                ['labels.index', 'ملصقات الباركود', 'M4 6v12M7 6v12M10 6v12M13 6v12M17 6v12M20 6v12', $u->can('stock') || $u->can('purchase')],
                ['serials.index', 'الأرقام التسلسلية', 'M8 3h8a1 1 0 011 1v16a1 1 0 01-1 1H8a1 1 0 01-1-1V4a1 1 0 011-1zm2 15h4M10 7h4m-4 3h4', $u->can('stock') || $u->can('sell')],
                ['digital.index', 'المنتجات الرقمية', 'M12 4v11m0 0l-4-4m4 4l4-4M5 19h14', ($u->can('stock') || $u->can('sell')) && Product::digitalFits($u->establishment)],
                ['batches.index', 'الدفعات والصلاحية', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zm7 9v3m0-3h.01', $u->can('stock')],
                ['recalls.index', 'استدعاء المنتجات', 'M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z', $u->can('stock') || $u->can('sell')],
            ],
            'المشتريات' => [
                ['purchase-orders.index', 'أوامر الشراء', 'M9 5h6M9 3h6v4H9zM6 5H5v16h14V5h-1M9 12h6M9 16h4', $u->can('purchase')],
                ['purchases.index', 'فواتير المشتريات', 'M3 3h2l2 12h11l2-8H6M9 20a1 1 0 100-2 1 1 0 000 2zm9 0a1 1 0 100-2 1 1 0 000 2z', $u->can('purchase')],
                ['suppliers', 'الموردين', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zm10 0a2 2 0 100-4 2 2 0 000 4z', $u->can('purchase') || $u->can('reports') || $u->can('manage-cash')],
                ['stock-turnover.index', 'دوران المخزون', 'M4 12a8 8 0 0114-5.3M20 12a8 8 0 01-14 5.3M18 3v4h-4M6 21v-4h4', $u->can('stock') || $u->can('purchase')],
                ['smart-reorder.index', 'الطلبيات الذكية', 'M13 2L4 14h7l-1 8 9-12h-7z', $u->can('purchase')],
                ['seasonality.index', 'موسمية المبيعات', 'M3 3v18h18M7 15l4-4 3 3 5-6', $u->can('purchase') || $u->can('stock')],
            ],
            // الصندوق وحركته لمن يبيع من المحل، والسندات والشيكات والتحويلات للجميع باسم «المالية» (TAS-3920)
            ($pos ? 'الصندوق' : 'المالية') => [
                ['sessions.index', 'الورديات', 'M12 8v4l3 2M12 21a9 9 0 110-18 9 9 0 010 18z', $pos && $u->can('manage-cash')],
                ['cash.index', 'حركة الصندوق', 'M12 4v16m-6-6l6 6 6-6', $pos && $u->can('manage-cash')],
                ['vouchers.index', 'سندات القبض والصرف', 'M7 3h10l2 2v16H5V5zM9 9h6M9 13h6M9 17h3', $u->can('manage-cash') || $u->can('reports')],
                ['cheques.index', 'الشيكات', 'M3 6h18v12H3zM7 10h6M7 14h3M15 14h3', $u->can('manage-cash') || $u->can('reports')],
                ['account-transfers.index', 'التحويل بين الحسابات', 'M4 7h14l-3-3M20 17H6l3 3', $u->can('manage-cash')],
                // المدفوعات الإلكترونية من كل القنوات (المتجر والمنيو وروابط الدفع ونقطة البيع)، لا تخص المتجر وحده
                ['online-stores.wallet', 'محفظة المدفوعات الإلكترونية', 'M4 7h16v12H4zM16 13h.01M4 7l12-4v4', $wallet],
                ['online-stores.payouts', 'التسويات', 'M3 10h18M5 10v8m4-8v8m6-8v8m4-8v8M3 21h18M12 3l9 5H3z', $wallet],
            ],
            'المحاسبة' => [
                ['accounting.home', 'نظرة محاسبية', 'M9 7h6m-6 4h6m-6 4h3M5 3h14v18H5z', $u->can('accounting')],
                ['accounting.journal', 'دفتر اليومية', 'M4 5a2 2 0 012-2h12v16H6a2 2 0 00-2 2zm0 0v16M8 7h6', $u->can('accounting')],
                ['accounting.chart', 'دليل الحسابات', 'M4 4h6v6H4zM14 14h6v6h-6zM7 10v7h7M17 4v10', $u->can('accounting')],
                ['accounting.income', 'القوائم المالية', 'M4 20V10M10 20V4M16 20v-7M22 20H2', $u->can('accounting')],
            ],
            'الموارد البشرية' => [
                ['hr.index', 'الموظفين', 'M17 20h5v-1a4 4 0 00-5-3.9M9 20H2v-1a5 5 0 0110 0v1M12 7a3 3 0 11-6 0 3 3 0 016 0zm8 2a2 2 0 11-4 0 2 2 0 014 0z', $u->can('hr')],
                ['hr.attendance', 'الحضور والانصراف', 'M12 8v4l3 2M12 21a9 9 0 110-18 9 9 0 010 18z', $u->can('hr-attendance')],
                ['hr.leaves', 'الإجازات', 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z', $u->can('hr-leaves')],
                ['hr.advances', 'السلف', 'M12 8c-2 0-3 .9-3 2s1 2 3 2 3 .9 3 2-1 2-3 2m0-8V6m0 10v2M4 4h16v16H4z', $u->can('hr-advances')],
                ['hr.eos', 'نهاية الخدمة', 'M9 12l2 2 4-4M7 3h10l4 4v14H3V3h4z', $u->can('hr-eos')],
                ['hr.payroll', 'مسيرات الرواتب', 'M3 6h18v12H3zM3 10h18M7 15h3', $u->can('hr-payroll')],
            ],
        ];

        return $groups;
    }

    /** @return array<string, list<array>> */
    public static function groups(User $u, bool $inSettings): array
    {
        $groups = self::items($u, $inSettings);
        // بوابة لفين الطبي (TAS-3064): قائمتها أقسام الطبي والمختبر والمواعيد وحدها، وحين يكون لها نطاق يخرج القسم الطبي والمختبر من قائمة pos
        if (! $inSettings && Brand::host('med')) {
            $groups = Brand::onMed() ? array_filter(array_map(fn ($g) => $groups[$g] ?? null, array_combine(Brand::MED_GROUPS, Brand::MED_GROUPS)))
                : array_diff_key($groups, array_flip(Brand::MED_ONLY_GROUPS));
        }
        // الإضافات غير المفعّلة لا تظهر شاشاتها (قسم «الإضافات» في الإعدادات يفعّلها)، ولا الصفحات التي لا يملك الدور عرضها
        $groups = array_filter(array_map(fn ($items) => array_values(array_filter($items, fn ($i) => $i[0] === null || ($i[3] && $u->canRoute($i[0]) && Addons::routeOn($u->establishment, $i[0])))), $groups));
        // العنوان الفرعي يبقى فقط إن تبعه رابط، والقسم الذي فيه عناوين بلا روابط يُحذف
        $groups = array_filter(array_map(fn ($items) => array_values(array_filter($items, fn ($i, $k) => $i[0] !== null || (($items[$k + 1][0] ?? null) !== null), ARRAY_FILTER_USE_BOTH)), $groups));

        return $groups;
    }
}
