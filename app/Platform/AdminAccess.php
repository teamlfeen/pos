<?php

namespace App\Platform;

use App\Models\PlatformAdmin;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * صلاحيات فريق المنصة (TAS-3177): كل صفحة في /admin تتبع مجالًا، ولكل دور مستوى في كل مجال:
 * view = يفتح الصفحات (GET) فقط، وmanage = يعدّل أيضًا. دور «الصلاحيات الكاملة» يملك كل المجالات.
 * المسار الذي لا يتبع مجالًا ولا هو من المسارات العامة لا يفتحه إلا صاحب الصلاحيات الكاملة (الافتراضي الآمن).
 */
class AdminAccess
{
    public const LEVELS = ['view' => 'عرض فقط', 'manage' => 'عرض وإدارة'];

    /** [المجموعة => [المجال => [التسمية، الوصف]]] بترتيب القائمة */
    public const AREAS = [
        'المتاجر والاشتراكات' => [
            'stores' => ['المتاجر والاشتراكات', 'ملف المتجر، والباقة، والإيقاف، والتوثيق، وطلبات فتح الفئات وتغيير النشاط'],
            'billing' => ['التحصيل والاسترداد', 'المدفوعات الإلكترونية للاشتراكات، وتسجيل دفعة يدوية أو استرداد على متجر'],
            'plans' => ['الباقات والأسعار', 'الباقات، وأسعار الإضافات وسياساتها'],
            'services' => ['الخدمات', 'كتالوج الخدمات وطلبات التجار'],
            'messaging' => ['رصيد الرسائل', 'أسعار الرسائل وشحن رصيد المتاجر'],
            'marketers' => ['المسوقون بالعمولة', 'طلبات التسجيل والعمولات والتحويلات'],
            'preview_links' => ['روابط المعاينة', 'حسابات تجريبية بروابط دخول مؤقتة'],
            'libraries' => ['مكتبات المنتجات', 'المكتبات الجاهزة وأصنافها'],
        ],
        'الدعم' => [
            'support' => ['تذاكر الدعم', 'الرد على تذاكر التجار وإسنادها وإغلاقها'],
            'complaints' => ['الشكاوى', 'شكاوى العملاء والتجار والزوار من البوابة العامة: الرد والإسناد والحالة'],
            'data_requests' => ['طلبات البيانات', 'طلبات الاطلاع على البيانات الشخصية أو حذفها'],
            'help_center' => ['مركز المساعدة', 'أقسام مركز المساعدة ومقالاته، وتقييمات التجار وكلمات البحث'],
            'community' => ['مجتمع التجار', 'الإشراف على مجتمع التجار: الأقسام والمواضيع والبلاغات وإيقاف الأعضاء، والرد بشارة «فريق لفين»'],
        ],
        'المدفوعات' => [
            'store_payments' => ['مدفوعات المتاجر', 'اعتماد الدفع الإلكتروني للمتاجر، وحسابات التسوية، والتسويات، ولفين للمدفوعات'],
            'lfeen_points' => ['نقاط لفين', 'تفعيل نقاط لفين وقواعدها والمتاجر المشاركة، وتسويتها مع المتاجر'],
        ],
        'التكاملات والإعدادات' => [
            'integrations' => ['التكاملات', 'الشحن، والرسائل النصية، والخرائط، ونفاذ، والتحقق من الآيبان، والمساعدات الذكية'],
            'settings' => ['إعدادات المتاجر', 'الإعدادات العامة للمتاجر وفئات الأنشطة'],
            'team' => ['الفريق والصلاحيات', 'المستخدمون والأقسام والأدوار'],
        ],
    ];

    /** بادئة اسم المسار => المجال (الأطول يغلب: admin.stores.refund ← billing لا stores) */
    public const ROUTES = [
        'admin.stores.' => 'stores',
        'admin.sector-requests.' => 'stores',
        'admin.stores.payment' => 'billing',
        'admin.stores.refund' => 'billing',
        'admin.payments.' => 'billing',
        'admin.service-wallets.' => 'billing',
        'admin.plans.' => 'plans',
        'admin.addons.' => 'plans',
        'admin.services.' => 'services',
        'admin.messaging.' => 'messaging',
        'admin.stores.message-credits' => 'messaging',
        'admin.marketers.' => 'marketers',
        'admin.referrals.' => 'billing',
        'admin.preview-links.' => 'preview_links',
        'admin.libraries.' => 'libraries',
        'admin.support.' => 'support',
        'admin.data-requests.' => 'data_requests',
        'admin.help.' => 'help_center',
        'admin.community.' => 'community',
        'admin.complaints.' => 'complaints',
        'admin.store-payments.' => 'store_payments',
        'admin.lfeen-points.' => 'lfeen_points',
        'admin.stores.lfeen.' => 'store_payments',
        'admin.stores.payment-env' => 'store_payments',
        'admin.shipping.' => 'integrations',
        'admin.shipments.' => 'integrations',
        'admin.sms.' => 'integrations',
        'admin.mail.' => 'integrations',
        'admin.maps.' => 'integrations',
        'admin.nafath.' => 'integrations',
        'admin.iban-verification.' => 'integrations',
        'admin.absher.' => 'integrations',
        'admin.ai-assistants.' => 'integrations',
        'admin.ai-models.' => 'integrations',
        'admin.store-settings.' => 'settings',
        'admin.team.' => 'team',
    ];

    /** مسارات كل مشرف نشط: النظرة العامة وأمان حسابه والخروج (والدخول والدعوة خارج الحارس) */
    public const OPEN = ['admin.', 'admin.dashboard', 'admin.store-scope', 'admin.security', 'admin.security.', 'admin.logout', 'admin.login', 'admin.login.', 'admin.invite.'];

    /** الأقسام والأدوار الافتراضية: [القسم، الوصف، [[الدور، الوصف، الصلاحيات أو '*']]] */
    public const DEFAULTS = [
        ['الإدارة العامة', 'إدارة المنصة والفريق والقرارات النهائية', [
            ['مدير المنصة', 'كل الصلاحيات، ومنها إدارة الفريق والأدوار', '*'],
        ]],
        ['خدمة العملاء', 'الرد على التجار ومتابعة تذاكرهم وطلباتهم', [
            ['موظف خدمة العملاء', 'يرد على التذاكر ويطّلع على ملفات المتاجر', ['support' => 'manage', 'stores' => 'view', 'data_requests' => 'view', 'services' => 'view']],
            ['مشرف خدمة العملاء', 'يوزّع التذاكر ويعالج طلبات المتاجر والبيانات', ['support' => 'manage', 'complaints' => 'manage', 'help_center' => 'manage', 'community' => 'manage', 'stores' => 'manage', 'data_requests' => 'manage', 'services' => 'manage', 'messaging' => 'view', 'preview_links' => 'manage', 'team' => 'view']],
        ]],
        ['المبيعات والاشتراكات', 'جذب المتاجر والاشتراكات والمسوقين', [
            ['مسؤول مبيعات', 'يتابع المتاجر ويرسل روابط المعاينة', ['stores' => 'manage', 'preview_links' => 'manage', 'plans' => 'view', 'services' => 'manage', 'marketers' => 'view', 'support' => 'view']],
            ['مدير المبيعات', 'الباقات والأسعار والمسوقون', ['stores' => 'manage', 'preview_links' => 'manage', 'plans' => 'manage', 'services' => 'manage', 'marketers' => 'manage', 'messaging' => 'manage', 'libraries' => 'view', 'support' => 'view', 'team' => 'view']],
        ]],
        ['المالية', 'التحصيل والاسترداد وتسويات المتاجر وعمولات المسوقين', [
            ['محاسب', 'التحصيل والاسترداد ومدفوعات المتاجر', ['billing' => 'manage', 'store_payments' => 'manage', 'lfeen_points' => 'manage', 'stores' => 'view', 'marketers' => 'manage', 'messaging' => 'view', 'plans' => 'view']],
        ]],
        ['التقنية والتكاملات', 'ربط الخدمات الخارجية وإعدادات المنصة والمحتوى', [
            ['مسؤول التكاملات', 'التكاملات وإعدادات المتاجر ومكتبات المنتجات', ['integrations' => 'manage', 'settings' => 'manage', 'libraries' => 'manage', 'stores' => 'view', 'store_payments' => 'view']],
        ]],
    ];

    /** @return array<string, array{0: string, 1: string}> كل المجالات مسطحة */
    public static function areas(): array
    {
        return array_merge(...array_values(self::AREAS));
    }

    /** مجال المسار، أو '' للمسار العام، أو null لمسار غير مصنف */
    public static function areaOf(?string $route): ?string
    {
        $route = (string) $route;
        $best = null;
        $len = -1;
        foreach (self::ROUTES + array_fill_keys(self::OPEN, '') as $prefix => $area) {
            $hit = str_ends_with($prefix, '.') ? ($route === $prefix || str_starts_with($route, $prefix) || $route.'.' === $prefix) : $route === $prefix;
            if ($hit && strlen($prefix) > $len) {
                [$best, $len] = [$area, strlen($prefix)];
            }
        }

        return $best;
    }

    /** المستوى المطلوب للطلب: القراءة عرض، وما عداها إدارة */
    public static function levelFor(string $method): string
    {
        return in_array(strtoupper($method), ['GET', 'HEAD'], true) ? 'view' : 'manage';
    }

    /**
     * من يُبلَّغ بحدث في مجال: المشرفون النشطون الذين يديرونه، وإن لم يوجد أحد فأصحاب الصلاحيات الكاملة
     *
     * @return Collection<int, PlatformAdmin>
     */
    public static function recipients(string $area): Collection
    {
        $active = PlatformAdmin::query()->where('is_active', true)->with('role')->get();
        $concerned = $active->filter(fn (PlatformAdmin $a) => $a->allows($area, 'manage'));

        return ($concerned->isNotEmpty() ? $concerned : $active->filter(fn (PlatformAdmin $a) => $a->hasFullAccess()))->values();
    }

    /** ينشئ الأقسام والأدوار الافتراضية (مرة واحدة، في الترحيل) ويعيد رقم دور الصلاحيات الكاملة */
    public static function seedDefaults(): int
    {
        $now = now();
        $owner = null;
        foreach (self::DEFAULTS as $i => [$dept, $about, $roles]) {
            $deptId = DB::table('platform_departments')->where('name', $dept)->value('id')
                ?? DB::table('platform_departments')->insertGetId(['name' => $dept, 'description' => $about, 'sort' => $i, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($roles as [$role, $roleAbout, $perms]) {
                $id = DB::table('platform_roles')->where('name', $role)->value('id') ?? DB::table('platform_roles')->insertGetId([
                    'name' => $role, 'description' => $roleAbout, 'department_id' => $deptId,
                    'full_access' => $perms === '*', 'is_system' => $perms === '*',
                    'permissions' => json_encode($perms === '*' ? [] : $perms), 'created_at' => $now, 'updated_at' => $now,
                ]);
                $owner ??= $perms === '*' ? $id : null;
            }
        }

        return (int) ($owner ?? DB::table('platform_roles')->where('full_access', true)->orderBy('id')->value('id'));
    }
}
