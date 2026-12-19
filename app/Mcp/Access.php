<?php

namespace App\Mcp;

use App\Models\McpGrant;

/**
 * صلاحيات المساعد الذكي بالأقسام (TAS-2967). لكل قسم وضع: off مخفي، read قراءة فقط، write قراءة وتعديل،
 * approve تعديل ينتظر موافقة المالك. والأقفال تحجب البيانات الحساسة في الردود وترفضها في المدخلات حتى يفتحها المالك صراحة.
 * الربط القديم (access = null) يبقى على صلاحياته الدقيقة (scopes) حتى يحفظ المالك صلاحياته من الصفحة الجديدة.
 */
class Access
{
    public const MODES = ['off' => 'مخفي', 'read' => 'قراءة فقط', 'write' => 'قراءة وتعديل', 'approve' => 'تعديل بموافقتي'];

    public const SECTIONS = [
        'dashboard' => ['لوحة التحكم والتقارير', 'ملخص المبيعات والأكثر مبيعًا وكل التقارير، وملخص اليوم والتذكيرات.'],
        'catalog' => ['الأصناف والتصنيفات والأسعار', 'المنتجات والتصنيفات والأسعار ونماذج الطلب والمنتجات الرقمية والسيارات.'],
        'inventory' => ['المخزون', 'الأرصدة في كل موقع، والنواقص، وحدود إعادة الطلب، والجرد السريع، والتحويل بين المواقع.'],
        'menu' => ['المنيو وتصميمه', 'منيو كل فرع وترتيبه وساعاته، وتصميم المنيو الإلكتروني.'],
        'store' => ['المتجر الإلكتروني', 'التصميم والصفحات والبنرات والصور، والاستلام والتوصيل والدفع والمقارنة والهدايا.'],
        'promotions' => ['العروض والكوبونات', 'العروض الترويجية وأكواد الخصم ومدتها.'],
        'orders' => ['الطلبات', 'طلبات المتجر وحالتها وتسليم ملفاتها وإكمالها، وطلبات السيارات وجدول التوصيل.'],
        'customers' => ['العملاء والولاء', 'العملاء برموزهم ومشترياتهم ونقاطهم، وإضافة العملاء، وإعدادات برنامج الولاء.'],
        'branches' => ['الفروع والصناديق ونقطة البيع', 'الفروع وساعاتها، والصناديق، وإعدادات نقطة البيع.'],
        'staff' => ['الموظفون والأدوار', 'قائمة الموظفين والأدوار وصلاحياتها.'],
        'settings' => ['الإعدادات العامة', 'اسم المنشأة وبيانات التواصل والعنوان والفاتورة.'],
        'accounting' => ['المحاسبة والفواتير', 'القوائم المالية وكشوف الحسابات والقيود والضريبة وأعمار الذمم، وفواتير البيع، وعروض الأسعار وإنشاؤها ومتابعتها حتى أمر البيع، وترحيل القيود وعكسها وسندات القبض والصرف.'],
        'purchases' => ['المشتريات والموردون', 'الموردون وأوامر الشراء وفواتير الشراء، وإضافة الموردين وإنشاء أوامر الشراء واستلامها.'],
        'mail' => ['البريد الإلكتروني', 'قراءة بريد المنشأة، وإرسال الفواتير وعروض الأسعار وأوامر الشراء وكشوف الحساب والرسائل من بريدها.'],
    ];

    /**
     * الأقفال: [الاسم، الوصف، مفاتيح تُحجب في الردود وتُرفض في المدخلات]. secrets ثابت لا يُفتح.
     * customers يحجب بيانات العميل الشخصية (الاسم والجوال والبريد والعنوان) فيظهر رمزه فقط.
     */
    public const LOCKS = [
        'customers' => ['بيانات العملاء', 'الاسم والجوال والبريد والعنوان في الطلبات وقائمة العملاء. بلا إذن يظهر رمز العميل فقط.',
            ['customer_name', 'customer_phone', 'customer_email', 'customer_address', 'recipient_name', 'recipient_phone', 'sender_name', 'sender_phone']],
        'customer_files' => ['مرفقات العملاء', 'الملفات التي يرفعها العميل في نموذج الطلب (قد تحوي بيانات شخصية).', []],
        'business_ids' => ['الرقم الموحد والسجل والرقم الضريبي', 'الرقم الوطني الموحد، والسجل التجاري، والرقم الضريبي، والتراخيص.',
            ['unified_number', 'cr_number', 'commercial_registration', 'commercial_register', 'vat_number', 'tax_number', 'license_number', 'freelance_number', 'municipality_license', 'employer_cr', 'legal_id_number', 'legal_id_name', 'legal_doc_path']],
        'bank' => ['الآيبان وحساب التسوية', 'رقم الآيبان، واسم المستفيد، والبنك، وحساب تسوية مبيعات المتجر.',
            ['iban', 'account_number', 'bank_account', 'bank_name', 'beneficiary', 'beneficiary_name', 'swift', 'bic', 'payout_account', 'holder', 'landlord_iban', 'certificate_path']],
        'identity' => ['الهويات', 'أرقام الهوية والإقامة والجواز وتاريخ الميلاد، للمالك والموظفين والعملاء.',
            ['national_id', 'id_number', 'identity_number', 'iqama_number', 'passport_number', 'birth_date', 'date_of_birth', 'border_number', 'id_expiry', 'gosi_number', 'insurance_number', 'landlord_id_number',
                'legal_birth_date', 'legal_birth_hijri', 'legal_id_expiry', 'legal_id_expiry_hijri', 'legal_nationality', 'legal_id_image_path', 'legal_id_image_name', 'legal_nafath_data']],
        'secrets' => ['كلمات المرور ومفاتيح الربط', 'كلمات المرور ورموز الدخول ومفاتيح بوابات الدفع والربط. مقفلة دائمًا ولا تصل إلى أي مساعد.',
            ['password', 'password_hash', 'pin', 'secret', 'client_secret', 'api_key', 'api_secret', 'private_key', 'access_key', 'access_token', 'refresh_token', 'webhook_secret', 'merchant_key', 'remember_token', 'otp', 'pos_pin', 'credentials']],
    ];

    /** أقفال لا يفتحها أحد */
    public const FIXED = ['secrets'];

    /** القوالب الجاهزة: أوضاع الأقسام (غير المذكور مخفي) والأقفال المفتوحة */
    public const TEMPLATES = [
        'read_only' => ['قراءة فقط', 'يقرأ كل الأقسام ولا يعدّل شيئًا.', ['*' => 'read'], []],
        'designer' => ['مصمم', 'يصمم المتجر والمنيو ويقرأ الأصناف، ولا يرى الطلبات ولا العملاء.', ['store' => 'write', 'menu' => 'write', 'catalog' => 'read', 'promotions' => 'read'], []],
        'store_manager' => ['مدير متجر', 'يدير الأصناف والمخزون والمنيو والمتجر والعروض والطلبات والمشتريات، ويرسل البريد بموافقتك، ويقرأ الفروع والتقارير.',
            ['dashboard' => 'write', 'catalog' => 'write', 'inventory' => 'write', 'menu' => 'write', 'store' => 'write', 'promotions' => 'write', 'orders' => 'write', 'customers' => 'read', 'branches' => 'read', 'settings' => 'read',
                'purchases' => 'write', 'mail' => 'approve'], []],
        'accountant' => ['محاسب', 'يقرأ الدفاتر والتقارير والمبيعات والمشتريات، ويرحّل القيود والسندات ويرسل المستندات بالبريد بعد موافقتك.',
            ['dashboard' => 'read', 'catalog' => 'read', 'inventory' => 'read', 'orders' => 'read', 'promotions' => 'read', 'customers' => 'read', 'branches' => 'read', 'settings' => 'read',
                'accounting' => 'approve', 'purchases' => 'read', 'mail' => 'approve'], []],
        'full' => ['الصلاحيات الكاملة', 'يقرأ ويعدّل كل الأقسام، وتبقى البيانات الحساسة مقفلة حتى تفتحها.', ['*' => 'write'], []],
    ];

    /** الصلاحيات القديمة: [القسم، المستوى] */
    public const SCOPE_MAP = [
        'store.read' => ['store', 'read'], 'store.design' => ['store', 'write'], 'store.manage' => ['store', 'write'], 'store.media' => ['store', 'write'],
        'products.read' => ['catalog', 'read'], 'products.write' => ['catalog', 'write'], 'products.order' => ['catalog', 'write'], 'digital.write' => ['catalog', 'write'],
        'dashboard.read' => ['dashboard', 'read'], 'orders.read' => ['orders', 'read'], 'orders.fulfil' => ['orders', 'write'], 'orders.files' => ['orders', 'read'],
    ];

    /** أدوات قسمها غير قسم صلاحيتها القديمة (قائمة = يكفي أحدها) */
    public const TOOL_SECTIONS = [
        'list_products' => ['catalog', 'orders'], 'get_product' => ['catalog', 'orders'],
        'get_branch_menu' => ['menu'], 'update_branch_menu' => ['menu'], 'get_menu_link' => ['menu'], 'update_menu_link' => ['menu'], 'get_menu_design' => ['menu'], 'update_menu_design' => ['menu'], 'get_branch_brand' => ['store', 'branches'], 'update_branch_brand' => ['store'],
        'list_gift_deliveries' => ['orders'], 'list_vehicle_leads' => ['orders'], 'update_vehicle_lead' => ['orders'],
        'get_vehicle_template' => ['catalog'], 'update_vehicle_template' => ['catalog'],
        'get_gifting_settings' => ['store'], 'update_gifting_settings' => ['store'],
    ];

    /** أدوات لا تعمل إلا بقفل مفتوح (كل ما تعيده بيانات شخصية) */
    public const TOOL_LOCKS = ['list_gift_deliveries' => 'customers', 'list_vehicle_leads' => 'customers', 'update_vehicle_lead' => 'customers', 'save_customer' => 'customers'];

    /** أوضاع الأقسام من صلاحيات قديمة (للعرض وللترحيل عند أول حفظ) */
    public static function fromScopes(array $scopes, bool $approval): array
    {
        $out = array_fill_keys(array_keys(self::SECTIONS), 'off');
        foreach ($scopes as $scope) {
            [$section, $level] = self::SCOPE_MAP[$scope] ?? [null, null];
            if (! $section) {
                continue;
            }
            $mode = $level === 'write' ? ($approval ? 'approve' : 'write') : 'read';
            if (self::rank($mode) > self::rank($out[$section])) {
                $out[$section] = $mode;
            }
        }

        return $out;
    }

    public static function unlocksFromScopes(array $scopes): array
    {
        return array_keys(array_filter(['customers' => in_array('orders.read', $scopes, true), 'customer_files' => in_array('orders.files', $scopes, true)]));
    }

    /** قالب ← أوضاع الأقسام كاملة */
    public static function template(string $key): array
    {
        $modes = self::TEMPLATES[$key][2] ?? [];
        $default = $modes['*'] ?? 'off';

        return collect(self::SECTIONS)->map(fn ($s, $k) => $modes[$k] ?? $default)->all();
    }

    /** تنظيف ما يرسله النموذج */
    public static function clean(array $modes): array
    {
        return collect(self::SECTIONS)->map(fn ($s, $k) => isset(self::MODES[$modes[$k] ?? null]) ? $modes[$k] : 'off')->all();
    }

    public static function cleanUnlocks(array $unlocks): array
    {
        return array_values(array_diff(array_intersect(array_keys(self::LOCKS), $unlocks), self::FIXED));
    }

    /** صلاحيات قديمة مكافئة (تُرسل في OAuth وتبقي الأدوات القديمة تعمل) */
    public static function toScopes(array $modes, array $unlocks): array
    {
        $scopes = [];
        foreach (self::SCOPE_MAP as $scope => [$section, $level]) {
            if (self::satisfies($modes[$section] ?? 'off', $level)) {
                $scopes[] = $scope;
            }
        }
        $scopes = array_diff($scopes, array_keys(array_filter(['orders.read' => ! in_array('customers', $unlocks, true), 'orders.files' => ! in_array('customer_files', $unlocks, true)])));
        foreach ($modes as $section => $mode) {
            if ($mode !== 'off') {
                $scopes[] = $section.'.read';
                if (self::satisfies($mode, 'write')) {
                    $scopes[] = $section.'.write';
                }
            }
        }

        return array_values(array_unique($scopes));
    }

    public static function rank(string $mode): int
    {
        return ['off' => 0, 'read' => 1, 'approve' => 2, 'write' => 3][$mode] ?? 0;
    }

    /** read يكفيه أي وضع غير مخفي، وwrite يكفيه write أو approve */
    public static function satisfies(string $mode, string $level): bool
    {
        return $level === 'write' ? in_array($mode, ['write', 'approve'], true) : $mode !== 'off';
    }

    /** أقسام الأداة (يكفي أحدها) */
    public static function sectionsOf(string $tool, $scope): array
    {
        if (isset(self::TOOL_SECTIONS[$tool])) {
            return self::TOOL_SECTIONS[$tool];
        }

        return collect((array) $scope)->map(function ($s) {
            if (isset(self::SCOPE_MAP[$s])) {
                return self::SCOPE_MAP[$s][0];
            }

            return isset(self::SECTIONS[strtok($s, '.')]) ? strtok($s, '.') : null;
        })->filter()->unique()->values()->all();
    }

    /** القسم الذي يُحتسب عليه تعديل الأداة (الأول) */
    public static function sectionOf(string $tool): ?string
    {
        $def = Tools::definitions()[$tool] ?? null;

        return $def ? (self::sectionsOf($tool, $def[0])[0] ?? null) : null;
    }

    /** المفاتيح المحجوبة لهذا الربط */
    public static function lockedKeys(McpGrant $grant): array
    {
        return collect(self::LOCKS)->reject(fn ($l, $k) => $grant->unlocked($k))->flatMap(fn ($l) => $l[2])->unique()->values()->all();
    }

    /** يحجب قيم المفاتيح المقفلة في أي رد (بالاسم، على كل المستويات) */
    public static function mask(mixed $data, array $keys): mixed
    {
        if (! is_array($data) || ! $keys) {
            return $data;
        }
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), $keys, true) && $v !== null && $v !== '' && $v !== []) {
                $data[$k] = __('[محجوب]');
            } elseif (is_array($v)) {
                $data[$k] = self::mask($v, $keys);
            }
        }

        return $data;
    }

    /** أول مفتاح مقفل في المدخلات (للرفض) */
    public static function lockedInput(array $args, array $keys): ?string
    {
        foreach ($args as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), $keys, true)) {
                return $k;
            }
            if (is_array($v) && ($hit = self::lockedInput($v, $keys))) {
                return $hit;
            }
        }

        return null;
    }

    /** اسم القفل الذي يحوي المفتاح */
    public static function lockOf(string $key): ?string
    {
        return collect(self::LOCKS)->search(fn ($l) => in_array(strtolower($key), $l[2], true)) ?: null;
    }
}
