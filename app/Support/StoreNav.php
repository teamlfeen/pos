<?php

namespace App\Support;

use App\Models\OnlineStore;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\PayoutAccounts;
use App\Services\StoreApproval;
use App\Services\StorePayments;

/**
 * قسم «المتجر الإلكتروني» في الإعدادات (TAS-2954): المتجر الذي تُفتح عليه صفحاته، وأقسامه بالترتيب، وقائمة جاهزيته للإطلاق.
 * المتجر الحالي = متجر الصفحة المفتوحة ← ?store ← آخر متجر فُتح في الجلسة ← أول متجر.
 */
class StoreNav
{
    public const SESSION = 'settings_store';

    public static function current(User $u): ?OnlineStore
    {
        $mine = fn () => OnlineStore::where('establishment_id', $u->establishment_id)->shops(); // حساب الدفع الداخلي وبوابة النادي ليسا متجرًا (TAS-3233، TAS-3618)
        $route = request()->route()?->parameter('store');
        $store = $route instanceof OnlineStore && $route->establishment_id === $u->establishment_id ? $route
            : ((is_string($q = request()->query('store')) && $q !== '' ? $mine()->where('public_id', $q)->first() : null)
                ?? (session(self::SESSION) ? $mine()->find((int) session(self::SESSION)) : null) ?? $mine()->orderBy('id')->first());
        if ($store && (int) session(self::SESSION) !== $store->id) {
            session([self::SESSION => $store->id]);
        }

        return $store;
    }

    /**
     * عناصر القسم في القائمة الجانبية: [route, label, icon, visible, params]، والعنوان الفرعي [null, label]. الصفحة التي تحتاج متجرًا تُخفى بلا متجر.
     *
     * @return list<array>
     */
    public static function sidebar(User $u, ?OnlineStore $s): array
    {
        // مسارات الدفع والمحفظة لا تتبع إضافة المتجر (TAS-3233)، فالقسم كله يُخفى بلا الإضافة
        if (! Addons::on($u->establishment, 'online_store')) {
            return [];
        }
        $on = $u->can('settings');
        $p = $s ? [$s] : [];
        $has = $on && $s;

        return [
            ['online-stores.overview', 'نظرة عامة', 'M4 5h7v7H4zM13 5h7v4h-7zM13 11h7v8h-7zM4 14h7v5H4z', $on, $s ? ['store' => $s->public_id] : []],
            [null, 'العامة'],
            ['online-stores.index', 'المتاجر والحالة', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5', $on, []],
            ['online-stores.maintenance', 'صفحة الصيانة', 'M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z', $has, $p],
            [null, 'التصميم والمحتوى'],
            ['online-stores.design', 'تصميم المتجر', 'M12 3a9 9 0 000 18c1 0 1.5-.7 1.5-1.5 0-.4-.2-.8-.4-1.1-.3-.3-.4-.6-.4-1 0-.8.7-1.4 1.5-1.4H16a5 5 0 005-5c0-4.4-4-8-9-8zM7.5 12h.01M9.5 8h.01M14.5 8h.01', $has, $p],
            ['online-stores.banners', 'البنرات الإعلانية', 'M3 5h18v14H3zM3 15l5-5 4 4 3-3 6 6', $has, $p],
            [null, 'المنتجات'],
            ['online-stores.compare', 'المقارنة وشوهدت مؤخرًا', 'M9 4v16M15 4v16M4 8h5M15 8h5M4 16h5M15 16h5', $has, $p],
            ['online-stores.reviews', 'التقييمات', 'M12 3l2.7 5.5 6 .9-4.4 4.2 1 6L12 16.8 6.7 19.6l1-6L3.3 9.4l6-.9z', $on, []],
            ['online-stores.stock-alerts', 'طلبات التنبيه', 'M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 01-6 0', $on, []],
            [null, 'الدفع والشحن'],
            ['online-stores.payments', 'طرق الدفع', 'M3 6h18v12H3zM3 10h18M7 15h3', $has, $p],
            // محفظة المدفوعات الإلكترونية وتسوياتها انتقلتا إلى «المالية» في لوحة التحكم: تخص كل القنوات لا المتجر وحده (طلب حسن 25/12)
            // الشحن والتوصيل صار قسمًا مستقلًا في الإعدادات (TAS-3723)
            [null, 'العملاء والرسائل'],
            ['online-stores.carts', 'السلال المتروكة', 'M3 4h2l2.4 11h11L21 7H6M9 20h.01M18 20h.01', $on, []],
            ['online-stores.subscribers', 'مشتركو العروض', 'M3 6h18v12H3zM3 7l9 6 9-6', $on, []],
            [null, 'التسويق'],
            ['online-stores.marketing', 'أدوات التسويق والتحليلات', 'M4 19V9M10 19V5M16 19v-7M22 19H2', $has, $p],
            [null, 'الإضافات'],
            ['online-stores.addons', 'إضافات المتجر', 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM16.5 13v7M13 16.5h7', $has, $p],
        ];
    }

    /**
     * أقسام المتجر بالترتيب لصفحة «نظرة عامة»: [key, title, desc, icon, links[label, url, hint]].
     *
     * @return list<array{0:string,1:string,2:string,3:string,4:list<array{0:string,1:string,2:string}>}>
     */
    public static function sections(OnlineStore $s): array
    {
        $design = fn (string $tab, string $device = 'general') => route('online-stores.design', [$s, 'device' => $device, 'tab' => $tab]);

        return [
            ['general', 'العامة', 'الاسم والرابط والنطاق، وحالة المتجر وصفحة الصيانة.', 'M3 9l1.5-5h15L21 9M3 9h18M5 12v8h14v-8', [
                ['المتجر وحالته', route('online-stores.index'), 'الاسم والرابط والفرع والمخزون، ومفتوح أو مغلق أو صيانة'],
                ['النطاقات', route('domains.index'), 'نطاقك الخاص للمتجر بدل رابط المنصة'],
                ['إثبات ملكية النطاق', route('domain-ownership.index'), 'توثيق متجرك في فيسبوك وجوجل وتيك توك وغيرها'],
                ['صفحة الصيانة', route('online-stores.maintenance', $s), 'ما يراه الزائر والمتجر مغلق، وتنبيه الافتتاح'],
            ]],
            ['design', 'التصميم والهوية', 'الواجهة والرأس والبطاقات والألوان والخطوط.', 'M12 3a9 9 0 000 18c1 0 1.5-.7 1.5-1.5 0-.8.7-1.4 1.5-1.4H16a5 5 0 005-5c0-4.4-4-8-9-8z', [
                ['الواجهة الرئيسية', $design('home', 'desktop'), 'أقسام الرئيسية والبنر وشريط الإعلان'],
                ['الرأس والشعار', $design('icons', 'desktop'), 'ألوان الرأس والشعار والأيقونات'],
                ['بطاقات المنتجات', $design('listing', 'desktop'), 'صفحة الأقسام والبحث وشكل البطاقة'],
                ['الألوان والخط', route('appearance.index', ['surface' => 'store']), 'لون الهوية والخط للمتجر'],
                ['البنرات الإعلانية', route('online-stores.banners', $s), 'البنرات ومواعيدها وإحصاءاتها'],
            ]],
            ['pages', 'الصفحات والقوائم', 'صفحات المتجر، وشريط التنقل، والتذييل.', 'M6 3h9l3 3v15H6zM9 9h6M9 13h6M9 17h4', [
                ['الصفحات', $design('pages'), 'من نحن، وتواصل معنا، وصفحاتك بالأقسام'],
                ['التذييل', $design('footer'), 'روابط التذييل وبيانات التواصل'],
                ['شريط التنقل في الجوال', $design('nav', 'mobile'), 'الأزرار السفلية في الجوال'],
            ]],
            ['products', 'المنتجات في المتجر', 'صفحة المنتج والمقارنة والتقييمات.', 'M4 7l8-4 8 4-8 4zM4 7v10l8 4 8-4V7', [
                ['صفحة المنتج', $design('product', 'desktop'), 'شريط الشراء وما يظهر في الصفحة'],
                ['المقارنة وشوهدت مؤخرًا', route('online-stores.compare', $s), 'مقارنة المنتجات وما شاهده العميل'],
                ['التقييمات', route('online-stores.reviews'), 'مراجعة التقييمات والرد عليها'],
                ['سعر الأونلاين', route('price-lists.index'), 'قائمة الأسعار التي يبيع بها المتجر'],
            ]],
            ['payments', 'الدفع', 'طرق الدفع وإتمام الطلب.', 'M3 6h18v12H3zM3 10h18M7 15h3', [
                ['طرق الدفع', route('online-stores.payments', $s), 'الدفع عند الاستلام، ومدى والبطاقات مع Apple Pay، وتابي وتمارا'],
                ['إتمام الطلب', $design('checkout'), 'خطوات الطلب وحقوله'],
            ]],
            ['shipping', 'الشحن والتوصيل', 'الاستلام، ومناطق التوصيل، وشركات الشحن.', 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z', [
                ['مناطق التوصيل وشركات الشحن', route('shipping.zones', ['store' => $s->public_id]), 'رسوم كل منطقة، والشركات وأسعارها'],
            ]],
            ['customers', 'العملاء والحسابات', 'تسجيل العميل وصلاحياته، والسلال والمشتركون.', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1', [
                ['تسجيل الدخول والإلغاء', route('online-stores.index'), 'من «تعديل» المتجر: اشتراط الدخول، وإلغاء العميل لطلبه'],
                ['السلال المتروكة', route('online-stores.carts'), 'السلال واستعادتها بالتذكير'],
                ['مشتركو العروض', route('online-stores.subscribers'), 'من اشترك من النوافذ المنبثقة'],
                ['برنامج الولاء', route('loyalty.index'), 'النقاط في المتجر ونقطة البيع'],
            ]],
            ['messages', 'الإشعارات والرسائل', 'تذكير السلال، وتنبيه التوفر والافتتاح، والنوافذ المنبثقة.', 'M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 01-6 0', [
                ['تذكير السلال المتروكة', route('online-stores.carts'), 'متى يُرسل التذكير وبأي رسالة'],
                ['طلبات التنبيه بالتوفر', route('online-stores.stock-alerts'), 'عملاء ينتظرون صنفًا نفد'],
                ['النوافذ المنبثقة', $design('popups'), 'العروض والاشتراك عند الزيارة'],
                ['البريد الإلكتروني', route('mail-accounts.index'), 'العنوان الذي تُرسل منه رسائل المتجر'],
            ]],
            ['marketing', 'التسويق والتحليلات', 'أدوات القياس والإعلانات، والكتالوجات، ومصدر كل طلب.', 'M4 19V9M10 19V5M16 19v-7M22 19H2', [
                ['الأدوات والربط', route('online-stores.marketing', $s), 'Google، Meta، TikTok، Snapchat، X، وأدوات تحليل السلوك'],
                ['الأحداث', route('online-stores.marketing', [$s, 'tab' => 'events']), 'ما يُرسل من الزيارة حتى الشراء والاسترداد'],
                ['الكتالوجات والروابط', route('online-stores.marketing', [$s, 'tab' => 'catalog']), 'كتالوج لكل منصة، وروابط الحملات المختصرة، وrobots.txt'],
                ['التقارير التسويقية', route('online-stores.marketing', [$s, 'tab' => 'reports']), 'المبيعات لكل قناة والعائد على الإنفاق'],
            ]],
            ['policies', 'السياسات', 'الاسترجاع والاستبدال والخصوصية والشروط.', 'M9 12l2 2 4-4M7 3h10l2 2v16H5V5z', [
                ['سياسات المتجر', route('sales-policies.index'), 'مدة المرتجع والاستبدال وشروط البيع'],
                ['صفحات السياسات', $design('pages'), 'تظهر للعميل في التذييل وعند الطلب'],
            ]],
            ['addons', 'إضافات المتجر', 'ما تفعّله لهذا المتجر من الإضافات.', 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM16.5 13v7M13 16.5h7', [
                ['إضافات المتجر', route('online-stores.addons', $s), count(Addons::storeEnabled($s)) ? __(':count إضافة مفعّلة', ['count' => count(Addons::storeEnabled($s))]) : 'لا إضافة مفعّلة'],
            ]],
        ];
    }

    /**
     * ما ينقص لإطلاق المتجر: [key, label, hint, done, required, url]. حساب التسوية مطلوب فقط حين يستعمل المتجر دفع المنصة.
     *
     * @return list<array{key:string,label:string,hint:string,done:bool,required:bool,url:string}>
     */
    /**
     * بيانات المنشأة والفرع الناقصة في قائمة واحدة (TAS-3771): العنوان الوطني للفرع (لشركات الشحن والفاتورة)، وجواله وواتسابه،
     * والسجل التجاري أو وثيقة العمل الحر للدفع بحساب المنصة. التلميح يذكر الناقص بعينه، والرابط يفتح نافذة الفرع نفسه
     */
    private static function dataGaps(OnlineStore $s, bool $platformPay, \Closure $item): array
    {
        $b = $s->branch;
        if (! $b) {
            return [];
        }
        $edit = route('branches.index', ['edit' => $b->public_id]);
        $addr = $b->sellerAddress();
        $labels = ['city' => __('المدينة'), 'district' => __('الحي'), 'street' => __('الشارع'), 'building_number' => __('رقم المبنى'), 'postal_code' => __('الرمز البريدي')];
        $noAddr = array_values(array_intersect_key($labels, array_filter($labels, fn ($l, $k) => blank($addr[$k] ?? null), ARRAY_FILTER_USE_BOTH)));
        $noContact = array_values(array_filter([blank($b->phone) ? __('الجوال') : null, blank($b->whatsapp) ? __('واتساب') : null]));
        $legal = collect(StoreApproval::missing($s))->first(fn ($m) => $m[1] === route('structure'));
        $missing = fn (array $l) => __('ينقص: :list', ['list' => implode(__('، '), $l)]);

        return array_values(array_filter([
            // الشحن يحتاج عنوان المرسل كاملًا، فهو أساسي مع التوصيل
            $item('branch_address', __('العنوان الوطني لفرع «:name»', ['name' => $b->name]), $noAddr ? $missing($noAddr) : '', $noAddr === [], (bool) $s->delivery, $edit),
            $item('branch_contact', __('جوال فرع «:name» وواتسابه', ['name' => $b->name]), $noContact ? $missing($noContact) : '', $noContact === [], false, $edit),
            $platformPay ? $item('legal', __('السجل التجاري أو وثيقة العمل الحر'), $legal[0] ?? '', $legal === null, true, route('structure')) : null,
        ]));
    }

    public static function readiness(OnlineStore $s): array
    {
        $est = $s->establishment;
        $platformPay = StoreApproval::platformMethods($s) !== [];
        $payout = PayoutAccounts::for($s->establishment_id);
        $item = fn ($key, $label, $hint, $done, $required, $url) => compact('key', 'label', 'hint', 'done', 'required', 'url');

        return array_values(array_filter([
            $item('products', 'أصناف معروضة في المتجر', 'الأصناف النشطة القابلة للبيع تظهر فيه تلقائيًا', OnlineOrderService::catalogQuery($s)->exists(), true, route('products')),
            $item('fulfil', 'طريقة استلام أو توصيل', 'استلام من الفرع، أو توصيل بمناطقه أو بشركة شحن', $s->pickup || $s->delivery, true, route('shipping.zones', ['store' => $s->public_id])),
            // واتساب المتجر أو هاتفه في التذييل يكفي (TAS-3778)، والرابط يفتح نافذة المتجر على حقل الجوال مباشرة
            $item('contact', 'رقم تواصل للعملاء', 'يظهر في المتجر وفي رسائل الطلب', filled($s->phone) || filled(array_filter(array_intersect_key((array) ($s->designed()['footer']['contact'] ?? []), ['whatsapp' => 1, 'phone' => 1]))), true, route('online-stores.index', ['edit' => $s->public_id, 'focus' => 'phone'])),
            ...self::dataGaps($s, $platformPay, $item),
            $item('logo', 'شعار المنشأة', 'يظهر في رأس المتجر وفي الفاتورة', (bool) $est?->logoUrl(), false, route('structure')),
            $item('design', 'تصميم المتجر', 'رتّب الرئيسية والرأس والبطاقات بهويتك', ! empty($s->design), false, route('online-stores.design', $s)),
            $item('pages', 'صفحات التعريف والسياسات', 'من نحن، والاسترجاع، والخصوصية', $s->pages()->exists(), false, route('online-stores.design', [$s, 'device' => 'general', 'tab' => 'pages'])),
            $item('payments', 'الدفع الإلكتروني', 'البطاقات مع Apple Pay، وتابي وتمارا، بدل الدفع عند الاستلام فقط', app(StorePayments::class)->methods($s) !== [], false, route('online-stores.payments', $s)),
            $platformPay ? $item('payout', 'حساب التسوية', 'الآيبان الذي تُحوَّل إليه مدفوعات المتجر', $payout && $payout->status !== 'rejected', true, route('structure').'#payout-account') : null,
            $item('open', 'المتجر مفتوح للطلبات', 'غيّر الحالة من «تعديل» المتجر أو صفحة الصيانة', $s->state() === 'open', true, route('online-stores.maintenance', $s)),
        ]));
    }
}
