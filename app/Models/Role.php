<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** دور مخصص للمنشأة بصلاحيات مختارة */
class Role extends Model
{
    use HasPublicId;

    /** الصلاحيات المتاحة مجمّعة للعرض */
    public const PERMISSIONS = [
        'المبيعات' => [
            'sell' => 'البيع من نقطة البيع',
            'discount' => 'إعطاء خصم على الأصناف (ضمن حد الدور)',
            'approve' => 'الموافقة على خصم الكاشير فوق حده (برمز سري في نقطة البيع)',
            'price-override' => 'تعديل سعر البيع',
            'return' => 'عمل مرتجع (إشعار دائن)',
            'free-items' => 'إضافة مجانية من الخامات بعد إصدار الفاتورة (ظرف سكر، ثلج زيادة)',
            'request-invoice' => 'إرسال طلب فاتورة للصندوق',
            'quote' => 'عروض الأسعار وأوامر البيع',
            'deliver' => 'توصيل طلبات المتجر (مندوب: التسليم والتحصيل)',
            'collect' => 'تحصيل دفعات العملاء من التطبيق (النقد عهدة على المحصّل)',
            'kitchen' => 'شاشة المطبخ: تحضير الطلبات وتحديث حالتها',
            'intake' => 'استقبال أوامر الشغل من التطبيق: الاستلام والفحص والصور وتوقيع العميل (بلا أسعار)',
        ],
        'الصندوق' => [
            'open-registers' => 'فتح الصناديق وإغلاقها (الورديات)',
            'manage-cash' => 'حركات الصندوق والسندات',
        ],
        'المخزون والمشتريات' => [
            'purchase' => 'المشتريات',
            'request-purchase' => 'طلب شراء داخلي (احتياج الفرع)',
            'stock' => 'الأصناف والجرد وأوامر التعبئة والتحويل',
        ],
        'الإدارة' => [
            'reports' => 'التقارير والإحصائيات',
            'accounting' => 'المحاسبة: دليل الحسابات والقيود والقوائم المالية',
            'hr' => 'الموظفين والحضور والإجازات والرواتب',
            'settings' => 'إعدادات الفروع والصناديق والأجهزة',
            'users' => 'المستخدمين والأدوار',
        ],
    ];

    /**
     * صلاحيات فرعية داخل كل قسم: لا تعمل إلا مع صلاحية القسم نفسها، وتُمنح مع القسم افتراضيًا
     * إلا ما في RESTRICTED (يُختار صراحة).
     */
    public const CHILDREN = [
        'hr' => [
            'hr-employees-manage' => 'إضافة الموظفين وتعديلهم واستيرادهم',
            'hr-salaries' => 'رؤية الرواتب والبدلات',
            'hr-attendance' => 'الحضور والانصراف',
            'hr-leaves' => 'الإجازات واعتمادها',
            'hr-advances' => 'صرف السلف وسدادها',
            'advance-special' => 'السلف الاستثنائية: الأنواع الخاصة بالمدير، وتجاوز حدود النوع، والصرف بتاريخ سابق، وإدارة أنواع السلف',
            'hr-payroll' => 'مسيرات الرواتب واعتمادها',
            'hr-eos' => 'نهاية الخدمة والمخصص',
        ],
        'stock' => [
            'stock-cost' => 'رؤية التكلفة والهامش',
            'stock-count' => 'جرد المخزون وتعديل الرصيد',
            'stock-transfer' => 'تحويل المخزون بين المواقع',
            'stock-orders' => 'التعبئة والإنتاج والإتلاف',
        ],
        'reports' => [
            'reports-sales' => 'تقارير المبيعات',
            'reports-stock' => 'تقارير المخزون',
            'reports-purchases' => 'تقارير المشتريات',
            'reports-parties' => 'تقارير العملاء والموردين',
            'reports-finance' => 'التقارير المالية والضريبية',
        ],
        'settings' => [
            // الكود الخاص في المتجر الإلكتروني (CSS أو JavaScript) (TAS-3757): يُمنح صراحة لأن JavaScript يعمل في متصفح العميل
            'store-code' => 'الكود الخاص في المتجر الإلكتروني (CSS أو JavaScript)',
        ],
    ];

    /** صلاحيات فرعية لا تُمنح تلقائيًا مع القسم */
    public const RESTRICTED = ['advance-special', 'store-code'];

    /** أدوار جاهزة تنشأ مع كل منشأة */
    public const DEFAULTS = [
        'مدير فرع' => ['sell', 'discount', 'approve', 'price-override', 'return', 'free-items', 'request-invoice', 'quote', 'deliver', 'collect', 'open-registers', 'manage-cash', 'purchase', 'request-purchase', 'stock', 'reports', 'settings', 'hr', 'advance-special', 'kitchen'],
        'كاشير' => ['sell', 'discount', 'return', 'free-items', 'request-invoice', 'quote', 'open-registers', 'manage-cash', 'request-purchase'],
        'موظف صالة' => ['request-invoice', 'request-purchase'],
        'أمين مستودع' => ['request-invoice', 'purchase', 'request-purchase', 'stock'],
        'مندوب توصيل' => ['deliver', 'collect', 'request-invoice'],
    ];

    /** أدوار إضافية للمطعم والمقهى (تنشأ مع المنشأة التي تسجل مطعمًا) */
    public const RESTAURANT_DEFAULTS = [
        'المطبخ' => ['kitchen'],
    ];

    /** أدوار إضافة الورشة وأوامر الشغل (تنشأ عند تفعيلها، TAS-3286) */
    public const WORKSHOP_DEFAULTS = [
        'موظف استقبال' => ['intake'],
    ];

    /** حد الخصم الافتراضي للأدوار الجاهزة (%) — الباقي بدون حد */
    public const DEFAULT_DISCOUNT_LIMITS = ['كاشير' => 10];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'is_system' => 'boolean', 'max_discount_percent' => 'decimal:2'];
    }

    public static function keys(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::PERMISSIONS)), ...array_map('array_keys', array_values(self::CHILDREN)));
    }

    /** القسم الذي تتبعه الصلاحية الفرعية (null للصلاحية الرئيسية) */
    public static function parentOf(string $permission): ?string
    {
        foreach (self::CHILDREN as $parent => $children) {
            if (isset($children[$permission])) {
                return $parent;
            }
        }

        return null;
    }

    /** يضيف لكل قسم صلاحياته الفرعية الافتراضية (للأدوار الجاهزة والقديمة) */
    public static function expand(array $permissions): array
    {
        foreach (self::CHILDREN as $parent => $children) {
            if (in_array($parent, $permissions, true)) {
                $permissions = [...$permissions, ...array_diff(array_keys($children), self::RESTRICTED)];
            }
        }

        return array_values(array_unique($permissions));
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public static function seedDefaults(int $establishmentId, bool $restaurant = false): array
    {
        $out = [];
        foreach ($restaurant ? self::DEFAULTS + self::RESTAURANT_DEFAULTS : self::DEFAULTS as $name => $permissions) {
            $out[$name] = self::firstOrCreate(
                ['establishment_id' => $establishmentId, 'name' => $name],
                ['permissions' => self::expand($permissions), 'is_system' => true, 'max_discount_percent' => self::DEFAULT_DISCOUNT_LIMITS[$name] ?? null],
            );
        }

        return $out;
    }

    /** أدوار الورشة الجاهزة لمنشأة (لا تتكرر) */
    public static function seedWorkshop(int $establishmentId): void
    {
        foreach (self::WORKSHOP_DEFAULTS as $name => $permissions) {
            self::firstOrCreate(['establishment_id' => $establishmentId, 'name' => $name], ['permissions' => self::expand($permissions), 'is_system' => true]);
        }
    }
}
