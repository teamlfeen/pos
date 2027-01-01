<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Establishment;
use App\Platform\PosControls;
use App\Models\Role;

/**
 * سجل الصلاحيات بثلاثة مستويات: القسم ← الصفحة ← الإجراء.
 *
 * كل صفحة تملك بادئات أسماء مساراتها، وإجراء كل مسار يُشتق من آخر جزء في اسمه وطريقته
 * (index ← عرض، store ← إضافة، update ← تعديل، destroy ← حذف، print ← طباعة…)، فمفتاح
 * الإجراء «الصفحة.الإجراء» مثل invoices.print. والاختبار PermissionRegistryTest يفشل إذا
 * ظهر مسار محمي بلا صفحة، فلا يُنسى إجراء.
 *
 * الصلاحيات القديمة (sell وstock وhr…) تبقى تعمل داخل الكونترولرات وواجهة التطبيق: تُشتق من
 * الإجراءات الممنوحة عند حفظ الدور (compile)، والدور القديم يُوسَّع إلى كل إجراءات صفحاته (fromLegacy).
 */
class Permissions
{
    /** علامة الدور المحفوظ بالنظام الجديد (بدونها تُقرأ صلاحياته قديمة وتُوسَّع) */
    public const MARK = '@v2';

    public const ACTIONS = [
        'view' => 'عرض',
        'create' => 'إضافة',
        'edit' => 'تعديل',
        'delete' => 'حذف',
        'approve' => 'اعتماد ورفض',
        'cancel' => 'إلغاء',
        'print' => 'طباعة',
        'export' => 'تصدير',
    ];

    /** آخر جزء في اسم المسار ← الإجراء (وما لا يرد هنا: GET عرض، والباقي تعديل) */
    private const VERBS = [
        'store' => 'create', 'create' => 'create', 'quick' => 'create', 'store-all' => 'create', 'duplicate' => 'create', 'upload' => 'create', 'import' => 'create', 'invite' => 'create', 'batch' => 'create',
        'destroy' => 'delete', 'remove' => 'delete', 'revoke' => 'delete',
        'approve' => 'approve', 'reject' => 'approve', 'accept' => 'approve', 'decide' => 'approve', 'confirm' => 'approve', 'settle' => 'approve', 'reverse' => 'approve', 'reopen' => 'approve', 'receive' => 'approve', 'release-deliver' => 'approve', 'activate' => 'approve',
        'cancel' => 'cancel', 'cancel-request' => 'cancel', 'withdraw-cancel' => 'cancel',
        'print' => 'print', 'pdf' => 'print', 'voucher' => 'print', 'label' => 'print', 'print-list' => 'print', 'test-print' => 'print', 'release-slip' => 'print', 'slips' => 'print', 'zatca-xml' => 'print', 'qr' => 'print', 'get' => 'print', 'email' => 'print',
        'export' => 'export', 'template' => 'export', 'sample' => 'export', 'errors' => 'export',
    ];

    /** مسارات متاحة لكل مستخدم داخل حسابه (لوحة التحكم، والملف الشخصي، والإشعارات…) */
    public const OPEN = ['dashboard', 'logout', 'me', 'community', 'preferences', 'my-notifications', 'brand', 'settings.home', 'subscription', 'referrals', 'password', 'payment-attachments', 'onboarding', 'print-jobs', 'parties.quick', 'desktop-link', 'desktop-app', 'icons'];

    /**
     * القسم ← [التسمية، الصفحات]. الصفحة ← [التسمية، بادئات المسارات، الصلاحيات القديمة (أيٌّ منها؛ null = كل الأدوار)،
     * صلاحيات خاصة داخل الصفحة (مفتاح قديم ← تسمية)، وصلاحية قديمة لإجراء بعينه].
     */
    public const SECTIONS = [
        'sales' => ['المبيعات', [
            'pos' => ['نقطة البيع', ['pos', 'terminals'], ['sell', 'request-invoice'], [
                'discount' => 'إعطاء خصم على الأصناف (ضمن حد الدور)',
                'approve' => 'الموافقة على خصم الكاشير فوق حده (برمز سري)',
                'price-override' => 'تعديل سعر البيع',
            ]],
            'returns' => ['المرتجعات', ['pos.returns', 'invoices.returns'], ['return']],
            'invoices' => ['الفواتير', ['invoices'], null],
            'quotations' => ['عروض الأسعار وأوامر البيع', ['quotations', 'pos.orders'], ['quote', 'sell']],
            'deposits' => ['العربون والدفعات المقدمة', ['deposits'], ['sell', 'manage-cash']],
            'gift-cards' => ['بطاقات الهدايا والقسائم', ['gift-cards'], ['sell', 'manage-cash', 'settings']],
            'kitchen' => ['شاشة المطبخ', ['kitchen', 'restaurant.tickets', 'restaurant.sold-out', 'order-labels'], ['kitchen', 'sell']],
            'restaurant-orders' => ['طلبات المطعم', ['restaurant.orders', 'restaurant.requests', 'restaurant.changes'], ['sell']],
            'delivery-orders' => ['طلبات تطبيقات التوصيل', ['restaurant.delivery'], ['sell']],
        ]],
        'orders' => ['الطلبات', [
            'online-orders' => ['طلبات المتجر الإلكتروني', ['online-orders'], ['sell', 'manage-cash'], [
                'deliver' => 'توصيل الطلبات (مندوب: التسليم والتحصيل)',
            ]],
            'menu-orders' => ['طلبات المنيو', ['menu-orders'], ['sell']],
            'invoice-requests' => ['طلبات الفواتير', ['invoice-requests'], ['request-invoice', 'sell']],
            'transfer-requests' => ['طلبات التحويل', ['transfer-requests'], ['stock', 'request-purchase']],
            'purchase-requests' => ['طلبات الشراء الداخلية', ['purchase-requests'], ['request-purchase', 'purchase'], [], ['approve' => 'purchase']],
        ]],
        'customers' => ['العملاء والعروض', [
            'parties' => ['العملاء والموردون', ['customers', 'suppliers', 'parties'], ['sell', 'quote', 'return', 'purchase', 'collect', 'deliver', 'manage-cash', 'reports', 'settings'], [
                'collect' => 'تحصيل دفعات العملاء من التطبيق (النقد عهدة على المحصّل)',
            ]],
            'price-lists' => ['قوائم الأسعار والمجموعات', ['price-lists', 'customer-groups'], ['settings']],
            'promotions' => ['العروض الترويجية والأهداف', ['promotions', 'sales-targets'], ['settings']],
            'influencers' => ['المؤثرون والتسويق بالعمولة', ['influencers'], ['settings']],
            'mail' => ['البريد الإلكتروني (الوارد والمرسل)', ['mail'], ['sell', 'quote', 'purchase', 'settings']],
            'inbox' => ['المراسلة مع العملاء', ['inbox'], ['sell', 'settings']],
        ]],
        'service' => ['الصيانة والضمان', [
            'work-orders' => ['أوامر الشغل', ['work-orders'], ['sell', 'request-invoice', 'settings']],
            'warranty' => ['الضمانات والوكلاء', ['warranty'], ['sell', 'stock']],
        ]],
        'rental' => ['إيجار المعدات', [
            'rentals' => ['عقود الإيجار وتقويم التوفر', ['rentals'], ['sell']],
            'rental-items' => ['المعدات وأسعارها وإعدادات الإيجار', ['rentals.items', 'rentals.settings'], ['stock', 'settings']],
            'vehicles' => ['السيارات: المواصفات والفئات والصور والمزايا', ['vehicles'], ['stock']],
            'vehicle-settings' => ['مواصفات السيارات والتمويل والعربون', ['vehicles.settings'], ['settings']],
            'gifting' => ['الهدايا والورد: جدول التوصيل وبطاقات الإهداء وصورة التسليم', ['gifting'], ['sell']],
            'gifting-settings' => ['إعدادات الهدايا والمناسبات', ['gifting.settings'], ['settings']],
            'appointments' => ['حجز المواعيد: التقويم والحضور وإعادة الجدولة', ['appointments'], ['sell']],
            'appointment-settings' => ['الخدمات ومقدموها وسياسة الحجز', ['appointments.setup'], ['settings']],
            'lab' => ['المختبر والأشعة: الطلبات والعينات والنتائج والتسليم', ['lab'], ['sell']],
            'discount-cards' => ['بطاقات الخصم: الإصدار والتجديد والاستخدام', ['discount-cards'], ['sell']],
            'discount-network' => ['شبكة الشركاء ومزاياهم والفئات والخطط', ['discount-cards.network'], ['settings']],
            'gym' => ['النادي الرياضي: المشتركون والتجميد والتعويض والدخول', ['gym'], ['sell']],
            'gym-settings' => ['باقات النادي الرياضي وإعداداته', ['gym.plans', 'gym.settings', 'gym.portal.design'], ['settings']],
            'lab-catalog' => ['دليل الفحوص والقيم المرجعية والباقات', ['lab.catalog'], ['settings']],
            'medical' => ['المجمع الطبي: المرضى والزيارات والموافقات والفوترة بالتأمين', ['medical'], ['sell']],
            'medical-setup' => ['العيادات والأطباء وشركات التأمين وفئاتها', ['medical.setup'], ['settings']],
            'medical-claims' => ['مطالبات التأمين الطبي وسدادها', ['medical.claims'], ['manage-cash', 'reports']],
        ]],
        'courier' => ['الشحن والتوصيل', [
            'courier-shipments' => ['الشحنات: الإنشاء والبوليصة والحالة', ['courier.shipments'], ['deliver']],
            'courier-sorting' => ['الفرز: المسح في المحطات وكشوف التحميل', ['courier.scan', 'courier.manifests'], ['stock', 'deliver']],
            'courier-runs' => ['جولات المندوبين والتسليم', ['courier.runs'], ['deliver']],
            'courier-network' => ['شبكة الشحن: الفروع ومراكز الفرز ونقاط الاستلام والخزائن', ['courier.network'], ['settings']],
            'courier-merchants' => ['التجار: ربط متاجرهم بمفتاح', ['courier.merchants'], ['settings']],
            'courier-remittances' => ['تسوية التجار: كشوف المحصَّل ودفعها', ['courier.remittances'], ['settings']],
            'courier-setup' => ['أنواع الشحن وقوائم الأسعار', ['courier.types', 'courier.rates'], ['settings']],
        ]],
        'stock' => ['المخزون', [
            'products' => ['الأصناف', ['products', 'categories', 'pos.products', 'stock-planning'], null, [
                'stock-cost' => 'رؤية التكلفة والهامش',
            ], ['create' => 'stock', 'edit' => 'stock', 'delete' => 'stock', 'export' => 'stock']],
            'stock-counts' => ['جرد المخزون وتعديل الرصيد', ['stock-counts', 'products.adjust'], ['stock-count']],
            'transfers' => ['تحويل المخزون', ['transfers'], ['stock-transfer']],
            'stock-orders' => ['التعبئة والإنتاج والإتلاف', ['stock-orders'], ['stock-orders']],
            'labels' => ['ملصقات الباركود', ['labels'], ['stock', 'purchase']],
            'serials' => ['الأرقام التسلسلية', ['serials'], ['stock', 'sell']],
            'digital' => ['المنتجات الرقمية', ['digital'], ['stock', 'sell']],
            'batches' => ['الدفعات والصلاحية', ['batches'], ['stock']],
            'recalls' => ['استدعاء المنتجات', ['recalls'], ['stock', 'sell']],
        ]],
        'purchases' => ['المشتريات', [
            'purchase-orders' => ['أوامر الشراء', ['purchase-orders'], ['purchase']],
            'purchases' => ['فواتير المشتريات', ['purchases'], ['purchase']],
            'smart-reorder' => ['الطلبيات الذكية', ['smart-reorder'], ['purchase']],
            'seasonality' => ['موسمية المبيعات', ['seasonality'], ['purchase', 'stock']],
            'stock-turnover' => ['دوران المخزون', ['stock-turnover'], ['stock', 'purchase']],
        ]],
        'cash' => ['الصندوق', [
            'sessions' => ['الورديات', ['sessions'], null, [], ['edit' => 'open-registers']],
            'cash' => ['حركة الصندوق', ['cash', 'pos.cash'], null],
            'vouchers' => ['سندات القبض والصرف', ['vouchers'], ['manage-cash', 'reports']],
            'cheques' => ['الشيكات', ['cheques'], ['manage-cash', 'reports']],
            'account-transfers' => ['التحويل بين الحسابات', ['account-transfers'], ['manage-cash']],
        ]],
        'accounting' => ['المحاسبة', [
            'accounting' => ['النظرة المحاسبية والقوائم المالية', ['accounting.home', 'accounting.income', 'accounting.balance-sheet', 'accounting.trial-balance', 'accounting.statement', 'accounting.rebuild', 'accounting.lock', 'accounting.lfeen-points'], ['accounting']],
            'journal' => ['دفتر اليومية والقيود', ['accounting.journal', 'accounting.entries'], ['accounting']],
            'chart' => ['دليل الحسابات ومراكز التكلفة', ['accounting.chart', 'accounting.accounts', 'accounting.cost-centers'], ['accounting']],
            'budgets' => ['الموازنات', ['accounting.budgets'], ['accounting']],
            'vat' => ['الإقرار الضريبي', ['accounting.vat'], ['accounting']],
            'assets' => ['الأصول الثابتة', ['accounting.assets'], ['accounting']],
            'prepaids' => ['المصروفات المقدمة', ['accounting.prepaids'], ['accounting']],
            'branch_costs' => ['ربح الفروع ودفع إيجارها وفواتير خدماتها', ['accounting.branch-profit', 'branch-lease-payments', 'branch-utilities.bills'], ['accounting']],
            'years' => ['السنوات المالية', ['accounting.years'], ['accounting']],
        ]],
        'hr' => ['الموارد البشرية', [
            'employees' => ['الموظفون', ['hr.index', 'hr.employees', 'hr.exit-visas', 'hr.settings'], ['hr'], [
                'hr-salaries' => 'رؤية الرواتب والبدلات',
            ], ['create' => 'hr-employees-manage', 'edit' => 'hr-employees-manage', 'delete' => 'hr-employees-manage']],
            'attendance' => ['الحضور والانصراف', ['hr.attendance'], ['hr-attendance']],
            'leaves' => ['الإجازات', ['hr.leaves'], ['hr-leaves']],
            'advances' => ['السلف', ['hr.advances', 'hr.advance-types'], ['hr-advances'], [
                'advance-special' => 'السلف الاستثنائية: الأنواع الخاصة بالمدير، وتجاوز حدود النوع، والصرف بتاريخ سابق',
            ]],
            'payroll' => ['مسيرات الرواتب', ['hr.payroll'], ['hr-payroll']],
            'eos' => ['نهاية الخدمة والمخصص', ['hr.eos'], ['hr-eos']],
        ]],
        'reports' => ['التقارير', [
            'reports' => ['التقارير والإحصائيات', ['reports'], ['reports'], [
                'reports-sales' => 'تقارير المبيعات',
                'reports-stock' => 'تقارير المخزون',
                'reports-purchases' => 'تقارير المشتريات',
                'reports-parties' => 'تقارير العملاء والموردين',
                'reports-finance' => 'التقارير المالية والضريبية',
            ]],
        ]],
        'settings' => ['الإعدادات', [
            'structure' => ['المنشأة والفروع والوثائق', ['structure', 'manage', 'org-documents', 'branches', 'branch-leases', 'branch-utilities', 'domains', 'domain-ownership', 'branches-page-settings', 'sales-policies', 'payout-account', 'legal-request', 'activity-access'], ['settings']],
            'registers' => ['الصناديق وأجهزة الشبكة', ['registers'], ['settings']],
            'fill-documents' => ['تعبئة المستندات والاتفاقيات وقوالبها', ['fill-documents'], null],
            'price-checkers' => ['معاينة الأسعار للعملاء', ['price-checkers'], ['settings']],
            'display-screens' => ['شاشات العرض الإعلانية', ['display-screens'], ['settings']],
            'customer-screen' => ['شاشة العميل', ['customer-screen'], ['settings']],
            'desktop' => ['تطبيق سطح المكتب', ['desktop'], ['settings']],
            'pos-favorites' => ['الأصناف المثبتة في نقطة البيع', ['pos-favorites'], ['settings']],
            'financial-accounts' => ['طرق الدفع', ['accounts', 'payment-methods'], ['settings']],
            'print-templates' => ['الطباعة والقوالب', ['print-templates', 'label-templates'], ['settings']],
            'printers' => ['الطابعات وسجل الطباعة', ['printers'], ['settings']],
            'mail-accounts' => ['ربط البريد الإلكتروني', ['mail-accounts'], ['settings']],
            'custom-fields' => ['الحقول الإضافية', ['custom-fields'], ['settings']],
            'taxes' => ['الضرائب', ['taxes'], ['settings']],
            'tourist' => ['وضع السائح', ['tourist'], ['settings']],
            'appearance' => ['تخصيص المظهر', ['appearance'], ['settings']],
            'ai-assistants' => ['المساعدات الذكية', ['ai-assistants', 'mcp.oauth'], ['settings']],
            'zatca' => ['الفوترة الإلكترونية', ['zatca'], ['settings']],
            'addons' => ['الإضافات', ['addons'], ['settings']],
            'message-credits' => ['رصيد الرسائل', ['message-credits'], ['settings']],
            'service-wallet' => ['رصيد الخدمات', ['service-wallet'], ['settings']],
            'platform-services' => ['خدمات المنصة (الإعلان والترويج)', ['platform-services'], ['settings']],
            'support' => ['دعم المنصة (تذاكر الدعم)', ['support'], ['settings']],
            'online-stores' => ['المتجر الإلكتروني', ['online-stores'], ['settings'], [
                'store-code' => 'الكود الخاص في المتجر: CSS أو JavaScript (المحرر المرئي ← تخصيص متقدم)',
            ]],
            'shipping' => ['الشحن والتوصيل', ['shipping'], ['settings']],
            'online-payments' => ['الدفع الإلكتروني', ['online-payments'], ['settings']],
            'integrations' => ['ربط زد وسلة', ['integrations'], ['settings']],
            'developers' => ['الواجهة البرمجية: المفاتيح والتطبيقات ونقاط Webhooks وسجل الطلبات', ['developers', 'oauth-apps'], ['settings']],
            'loyalty' => ['برنامج الولاء', ['loyalty', 'parties.loyalty', 'parties.cashback'], ['settings']],
            'imports' => ['استيراد البيانات', ['imports'], null],
            'restaurant' => ['الطاولات وأقسام المطبخ والإضافات والمنيو الإلكتروني', ['restaurant.tables', 'restaurant.stations', 'restaurant.modifiers', 'menu-settings'], ['settings']],
            'delivery-apps' => ['تطبيقات التوصيل', ['restaurant.delivery-apps'], ['settings']],
        ]],
        'access' => ['المستخدمون والصلاحيات', [
            'users' => ['المستخدمون', ['users'], ['users']],
            'roles' => ['الأدوار والصلاحيات', ['roles'], ['users']],
        ]],
    ];

    /** @var array<string, array{section:string,label:string,routes:list<string>,legacy:?list<string>,extras:array<string,string>,actionLegacy:array<string,string>}>|null */
    private static ?array $pages = null;

    /** @var array<string, ?string> */
    private static array $routeCache = [];

    /** @var array<string, list<string>> */
    private static array $legacyCache = [];

    public static function pages(): array
    {
        if (self::$pages === null) {
            self::$pages = [];
            foreach (self::SECTIONS as $section => [, $pages]) {
                foreach ($pages as $key => $p) {
                    self::$pages[$key] = ['section' => $section, 'label' => $p[0], 'routes' => $p[1], 'legacy' => $p[2], 'extras' => $p[3] ?? [], 'actionLegacy' => $p[4] ?? []];
                }
            }
        }

        return self::$pages;
    }

    /** الصفحة التي يتبعها المسار (أطول بادئة)، أو null */
    public static function pageFor(string $route): ?string
    {
        $best = null;
        $len = -1;
        foreach (self::pages() as $key => $p) {
            foreach ($p['routes'] as $prefix) {
                if (($route === $prefix || str_starts_with($route, $prefix.'.')) && strlen($prefix) > $len) {
                    [$best, $len] = [$key, strlen($prefix)];
                }
            }
        }

        return $best;
    }

    public static function isOpen(string $route): bool
    {
        foreach (self::OPEN as $prefix) {
            if ($route === $prefix || str_starts_with($route, $prefix.'.')) {
                return true;
            }
        }

        return false;
    }

    public static function actionFor(string $route, string $method): string
    {
        $verb = substr(strrchr('.'.$route, '.'), 1);

        return self::VERBS[$verb] ?? (in_array(strtoupper($method), ['GET', 'HEAD'], true) ? 'view' : 'edit');
    }

    /** مفتاح الإجراء المطلوب للمسار (pos.create)، أو null للمسارات المفتوحة وغير المسجلة */
    public static function keyFor(string $route, string $method = 'GET'): ?string
    {
        $cacheKey = $method.' '.$route;
        if (! array_key_exists($cacheKey, self::$routeCache)) {
            $page = self::isOpen($route) ? null : self::pageFor($route);
            self::$routeCache[$cacheKey] = $page ? $page.'.'.self::actionFor($route, $method) : null;
        }

        return self::$routeCache[$cacheKey];
    }

    /** إجراءات الصفحة الفعلية حسب مساراتها، بترتيب ACTIONS @return list<string> */
    public static function actionsOf(string $page): array
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (app('router')->getRoutes() as $r) {
                $name = $r->getName();
                if ($name && ! self::isOpen($name) && ($p = self::pageFor($name))) {
                    foreach ($r->methods() as $m) {
                        if ($m !== 'HEAD') {
                            $map[$p][self::actionFor($name, $m)] = true;
                        }
                    }
                }
            }
        }

        return array_values(array_filter(array_keys(self::ACTIONS), fn ($a) => isset($map[$page][$a])));
    }

    /** كل المفاتيح الصالحة في محرر الأدوار: إجراءات الصفحات والصلاحيات الخاصة @return list<string> */
    public static function keys(): array
    {
        $keys = [];
        foreach (self::pages() as $key => $p) {
            foreach (self::actionsOf($key) as $a) {
                $keys[] = $key.'.'.$a;
            }
            array_push($keys, ...array_keys($p['extras']));
        }

        return $keys;
    }

    /**
     * صفحات لا تُعرض للمنشأة في نافذة الدور: صفحات إضافة غير مفعّلة بقاعدة القائمة الجانبية نفسها (Addons::routeOn، ‏BUG-5318)،
     * وتحويل المخزون لفرع فعلي واحد (TAS-3532). صلاحياتها المحفوظة تبقى في الدور عند الحفظ.
     *
     * @return list<string>
     */
    public static function hiddenPages(?Establishment $est): array
    {
        $hidden = StockSites::hiddenPages($est);
        if ($est?->exists) {
            // قنوات المنشأة كالقائمة الجانبية: نقطة البيع وصناديقها وورديّاتها لمن يبيع من المحل (TAS-3558)، والمطبخ لنشاط مطعم فعّال
            if (! in_array('pos', PosControls::scopes($est), true)) {
                array_push($hidden, 'pos', 'invoice-requests', 'sessions', 'cash', 'registers', 'customer-screen', 'desktop', 'pos-favorites');
            }
            $food = in_array('restaurant', Activity::activeModes($est), true);
            if (! $food) {
                array_push($hidden, 'kitchen', 'menu-orders');
            }
            if (! $food && ! Addons::on($est, 'digital_menu')) {
                $hidden[] = 'restaurant';
            }
        }
        foreach (self::pages() as $key => $p) {
            if (! collect($p['routes'])->contains(fn ($r) => Addons::routeOn($est, $r.'.'))) {
                $hidden[] = $key;
            }
        }

        return array_values(array_unique($hidden));
    }

    /** الصلاحية القديمة التي يحتاجها إجراء الصفحة داخل الكونترولرات (null = لا شيء) */
    public static function legacyFor(string $page, string $action): ?string
    {
        $p = self::pages()[$page];

        return $p['actionLegacy'][$action] ?? ($p['legacy'][0] ?? null);
    }

    /**
     * الدور المحفوظ من المحرر: الإجراءات المختارة + الصلاحيات القديمة المشتقة منها (لتعمل الفحوص داخل
     * الكونترولرات والتطبيق) + علامة النظام الجديد.
     *
     * @param  list<string>  $selected
     * @return list<string>
     */
    public static function compile(array $selected): array
    {
        $valid = array_flip(self::keys());
        $out = [self::MARK];
        $shared = [];
        // مفاتيح قديمة (sell، stock…) من عميل قديم للواجهة: تبقى كما هي وتُوسَّع إلى إجراءات صفحاتها
        $legacy = array_values(array_intersect($selected, array_diff(Role::keys(), array_keys($valid))));
        if ($legacy) {
            array_push($out, ...$legacy);
            $selected = [...$selected, ...array_filter(self::fromLegacy($legacy), fn ($k) => str_contains($k, '.'))];
        }
        foreach ($selected as $key) {
            if (! isset($valid[$key])) {
                continue;
            }
            $out[] = $key; // الصلاحية الخاصة (discount…) هي مفتاحها القديم نفسه
            if (! str_contains($key, '.')) {
                continue;
            }
            [$page, $action] = explode('.', $key, 2);
            $p = self::pages()[$page];
            if (isset($p['actionLegacy'][$action]) || count($p['legacy'] ?? []) === 1) {
                $out[] = self::legacyFor($page, $action);
            } elseif ($p['legacy']) {
                $shared[] = $p['legacy'];
            }
        }
        // صفحة مشتركة بين أكثر من صلاحية (الفواتير: البيع أو التقارير…): يكفي ما اشتُق من غيرها، وإلا فالأولى
        foreach ($shared as $alternatives) {
            if (! array_intersect($alternatives, $out)) {
                $out[] = $alternatives[0];
            }
        }
        // الصلاحية الفرعية تحتاج قسمها (hr-attendance ← hr)
        foreach ($out as $key) {
            if ($parent = Role::parentOf($key)) {
                $out[] = $parent;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * يوسّع صلاحيات قديمة إلى كل إجراءات الصفحات التابعة لها، فلا يفقد الدور أي وصول كان له.
     *
     * @param  list<string>  $legacy
     * @return list<string>
     */
    public static function fromLegacy(array $legacy): array
    {
        $cacheKey = implode(',', $legacy);
        if (isset(self::$legacyCache[$cacheKey])) {
            return self::$legacyCache[$cacheKey];
        }
        $has = fn (string $k) => in_array($k, $legacy, true) && (($parent = Role::parentOf($k)) === null || in_array($parent, $legacy, true));
        $out = [self::MARK, ...array_values(array_filter($legacy, fn ($k) => $k !== self::MARK && ! str_contains($k, '.')))];
        foreach (self::pages() as $key => $p) {
            if ($p['legacy'] === null || array_filter($p['legacy'], $has)) {
                foreach (self::actionsOf($key) as $a) {
                    // إجراء له صلاحية خاصة (إضافة صنف ← stock) لا يُمنح إلا لمن يملكها
                    if (! isset($p['actionLegacy'][$a]) || $has($p['actionLegacy'][$a])) {
                        $out[] = $key.'.'.$a;
                    }
                }
            }
        }

        return self::$legacyCache[$cacheKey] = array_values(array_unique($out));
    }

    /** صلاحيات الدور بصيغة النظام الجديد (الدور القديم يُوسَّع) @param list<string> $permissions */
    public static function normalize(array $permissions): array
    {
        return in_array(self::MARK, $permissions, true) ? $permissions : self::fromLegacy($permissions);
    }
}
