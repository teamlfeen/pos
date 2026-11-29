<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** دور مخصص للمنشأة بصلاحيات مختارة */
class Role extends Model
{
    /** الصلاحيات المتاحة مجمّعة للعرض */
    public const PERMISSIONS = [
        'المبيعات' => [
            'sell' => 'البيع من نقطة البيع',
            'discount' => 'إعطاء خصم على الأصناف (ضمن حد الدور)',
            'approve' => 'الموافقة على خصم الكاشير فوق حده (برمز سري في نقطة البيع)',
            'price-override' => 'تعديل سعر البيع',
            'return' => 'عمل مرتجع (إشعار دائن)',
            'request-invoice' => 'إرسال طلب فاتورة للصندوق',
            'quote' => 'عروض الأسعار وأوامر البيع',
            'deliver' => 'توصيل طلبات المتجر (مندوب: التسليم والتحصيل)',
            'collect' => 'تحصيل دفعات العملاء من التطبيق (النقد عهدة على المحصّل)',
            'kitchen' => 'شاشة المطبخ: تحضير الطلبات وتحديث حالتها',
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
            'advance-special' => 'السلف الاستثنائية: الأنواع الخاصة بالمدير، وتجاوز حدود النوع، والصرف بتاريخ سابق، وإدارة أنواع السلف',
            'settings' => 'إعدادات الفروع والصناديق والأجهزة',
            'users' => 'المستخدمين والأدوار',
        ],
    ];

    /** أدوار جاهزة تنشأ مع كل منشأة */
    public const DEFAULTS = [
        'مدير فرع' => ['sell', 'discount', 'approve', 'price-override', 'return', 'request-invoice', 'quote', 'deliver', 'collect', 'open-registers', 'manage-cash', 'purchase', 'request-purchase', 'stock', 'reports', 'settings', 'hr', 'advance-special', 'kitchen'],
        'كاشير' => ['sell', 'discount', 'return', 'request-invoice', 'quote', 'open-registers', 'manage-cash', 'request-purchase'],
        'موظف صالة' => ['request-invoice', 'request-purchase'],
        'أمين مستودع' => ['request-invoice', 'purchase', 'request-purchase', 'stock'],
        'مندوب توصيل' => ['deliver', 'collect', 'request-invoice'],
    ];

    /** أدوار إضافية للمطعم والمقهى (تنشأ مع المنشأة التي تسجل مطعمًا) */
    public const RESTAURANT_DEFAULTS = [
        'المطبخ' => ['kitchen'],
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
        return array_merge(...array_map('array_keys', array_values(self::PERMISSIONS)));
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
                ['permissions' => $permissions, 'is_system' => true, 'max_discount_percent' => self::DEFAULT_DISCOUNT_LIMITS[$name] ?? null],
            );
        }

        return $out;
    }
}
