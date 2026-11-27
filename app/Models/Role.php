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
            'discount' => 'إعطاء خصم على الأصناف',
            'price-override' => 'تعديل سعر البيع',
            'return' => 'عمل مرتجع (إشعار دائن)',
            'request-invoice' => 'إرسال طلب فاتورة للصندوق',
            'quote' => 'عروض الأسعار وأوامر البيع',
            'deliver' => 'توصيل طلبات المتجر (مندوب: التسليم والتحصيل)',
            'collect' => 'تحصيل دفعات العملاء من التطبيق (النقد عهدة على المحصّل)',
        ],
        'الصندوق' => [
            'manage-cash' => 'فتح وإغلاق الوردية وتسجيل الحركات والسندات',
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

    /** أدوار جاهزة تنشأ مع كل منشأة */
    public const DEFAULTS = [
        'مدير فرع' => ['sell', 'discount', 'price-override', 'return', 'request-invoice', 'quote', 'deliver', 'collect', 'manage-cash', 'purchase', 'request-purchase', 'stock', 'reports', 'settings', 'hr'],
        'كاشير' => ['sell', 'discount', 'return', 'request-invoice', 'quote', 'manage-cash', 'request-purchase'],
        'موظف صالة' => ['request-invoice', 'request-purchase'],
        'أمين مستودع' => ['request-invoice', 'purchase', 'request-purchase', 'stock'],
        'مندوب توصيل' => ['deliver', 'collect', 'request-invoice'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'is_system' => 'boolean'];
    }

    public static function keys(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::PERMISSIONS)));
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public static function seedDefaults(int $establishmentId): array
    {
        $out = [];
        foreach (self::DEFAULTS as $name => $permissions) {
            $out[$name] = self::firstOrCreate(
                ['establishment_id' => $establishmentId, 'name' => $name],
                ['permissions' => $permissions, 'is_system' => true],
            );
        }

        return $out;
    }
}
