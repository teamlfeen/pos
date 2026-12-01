<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * الحالة الفارغة في جداول لوحة التحكم (TAS-2844): أيقونة وسطر إرشاد حسب نوع الصفحة (من بادئة اسم المسار)،
 * وكشف أن الفراغ نتيجة بحث أو فلاتر، ورابط «مسح الفلاتر» الذي يُبقي معاملات تحديد الصفحة نفسها (التبويب والنوع).
 */
class EmptyState
{
    /** معاملات لا تُعد فلاتر: الترقيم والترتيب والتبويب ونوع الصفحة */
    public const KEEP = ['tab', 'type', 'register', 'view', 'mode'];

    public const NEUTRAL = ['page', 'per_page', 'sort', 'dir', 'order', 'export', 'preview', 'new', 'open', 'edit'];

    /** بادئة اسم المسار => [الأيقونة، الإرشاد] */
    public const KINDS = [
        'pos' => ['receipt', 'امسح الباركود أو ابحث عن صنف لبدء الفاتورة.'],
        'invoices' => ['receipt', 'تظهر هنا فواتير البيع والمرتجعات فور إصدارها من نقطة البيع.'],
        'invoice-requests' => ['receipt', 'تظهر هنا طلبات الفواتير التي يرسلها العملاء.'],
        'sessions' => ['clock', 'تظهر هنا ورديات الصناديق عند فتحها وإغلاقها.'],
        'registers' => ['receipt', 'أضف صندوقًا لكل جهاز بيع في الفرع.'],
        'quotations' => ['doc', 'أنشئ عرض سعر أو أمر بيع وأرسله إلى العميل.'],
        'products' => ['box', 'أضف أصنافك أو استوردها من ملف Excel لتبدأ البيع.'],
        'categories' => ['box', 'رتّب أصنافك في تصنيفات لتسهل الوصول إليها.'],
        'batches' => ['box', 'تظهر هنا التشغيلات وتواريخ الصلاحية عند الاستلام.'],
        'serials' => ['hash', 'تظهر هنا الأرقام التسلسلية للأصناف المتتبعة.'],
        'labels' => ['tag', 'اختر الأصناف التي تريد طباعة ملصقاتها.'],
        'price-lists' => ['tag', 'أنشئ قائمة أسعار لفئة من العملاء أو لفترة محددة.'],
        'promotions' => ['percent', 'أنشئ عرضًا يطبَّق تلقائيًا في نقطة البيع والمتجر.'],
        'loyalty' => ['star', 'تظهر هنا حركات نقاط الولاء عند البيع والاستبدال.'],
        'gift-cards' => ['gift', 'أصدر بطاقة هدية من هنا أو من نقطة البيع.'],
        'stock-counts' => ['box', 'ابدأ جردًا لمطابقة الكميات الفعلية مع النظام.'],
        'stock-orders' => ['box', 'تظهر هنا طلبات المخزون بين الفروع والمخازن.'],
        'stock-planning' => ['chart', 'تظهر هنا اقتراحات الطلب حسب حركة المبيعات.'],
        'smart-reorder' => ['chart', 'تظهر هنا اقتراحات إعادة الطلب حسب حركة المبيعات.'],
        'recalls' => ['alert', 'تظهر هنا عمليات سحب الأصناف من السوق.'],
        'storage' => ['box', 'أضف مواقع التخزين داخل الفروع.'],
        'warranty' => ['shield', 'تظهر هنا مطالبات الضمان المسجلة.'],
        'transfers' => ['arrows', 'انقل المخزون بين الفروع والمخازن من هنا.'],
        'transfer-requests' => ['arrows', 'تظهر هنا طلبات التحويل بين الفروع.'],
        'customers' => ['users', 'أضف عملاءك أو استوردهم، أو سجّلهم أثناء البيع.'],
        'customer-groups' => ['users', 'جمّع العملاء في فئات لتخصيص الأسعار والعروض.'],
        'parties' => ['users', 'أضف عملاءك ومورديك أو استوردهم من ملف Excel.'],
        'suppliers' => ['truck', 'أضف مورديك لتسجيل المشتريات وأوامر الشراء.'],
        'purchases' => ['cart', 'سجّل فاتورة شراء لاستلام البضاعة وتحديث المخزون.'],
        'purchase-orders' => ['cart', 'أنشئ أمر شراء وأرسله إلى المورد.'],
        'purchase-requests' => ['cart', 'تظهر هنا طلبات الشراء التي ترفعها الفروع والأقسام.'],
        'online-orders' => ['bag', 'تظهر هنا طلبات المتجر الإلكتروني فور وصولها.'],
        'online-stores' => ['bag', 'أنشئ متجرك الإلكتروني وانشر أصنافك عليه.'],
        'store' => ['bag', 'تظهر هنا بيانات المتجر الإلكتروني.'],
        'digital' => ['doc', 'تظهر هنا المنتجات الرقمية ومشترياتها.'],
        'cash' => ['wallet', 'تظهر هنا حركات النقد في الصناديق.'],
        'deposits' => ['bank', 'سجّل إيداعات النقد في البنك من هنا.'],
        'cheques' => ['bank', 'تظهر هنا الشيكات الواردة والصادرة.'],
        'vouchers' => ['wallet', 'سجّل سند قبض أو صرف من هنا.'],
        'account-transfers' => ['arrows', 'سجّل تحويلًا بين حساباتك المالية.'],
        'payments' => ['wallet', 'تظهر هنا المدفوعات الإلكترونية.'],
        'payment-methods' => ['wallet', 'أضف طرق الدفع التي تقبلها.'],
        'wallet' => ['wallet', 'تظهر هنا حركات المحفظة.'],
        'accounts' => ['bank', 'أضف حساباتك المالية: الصناديق والبنوك والمحافظ.'],
        'accounting' => ['book', 'تظهر هنا القيود المحاسبية فور تسجيل العمليات.'],
        'book' => ['book', 'تظهر هنا القيود المحاسبية فور تسجيل العمليات.'],
        'reports' => ['chart', 'غيّر الفترة أو الفرع لعرض بيانات التقرير.'],
        'sales-targets' => ['trend', 'حدّد أهداف البيع للفروع والموظفين.'],
        'seasonality' => ['calendar', 'تظهر هنا مواسم البيع وأثرها على الطلب.'],
        'dashboard' => ['chart', 'تظهر هنا البيانات فور بدء البيع.'],
        'hr' => ['id', 'أضف الموظفين لإدارة الحضور والرواتب.'],
        'users' => ['users', 'ادعُ فريقك وحدّد صلاحية كل مستخدم.'],
        'roles' => ['shield', 'أنشئ أدوارًا بصلاحيات مناسبة لفريقك.'],
        'rentals' => ['calendar', 'تظهر هنا عقود التأجير وحجوزاتها.'],
        'work-orders' => ['wrench', 'أنشئ أمر عمل للصيانة أو التجهيز.'],
        'restaurant' => ['receipt', 'تظهر هنا طلبات المطعم.'],
        'kitchen' => ['receipt', 'تظهر هنا تذاكر المطبخ فور إرسالها.'],
        'org-documents' => ['doc', 'ارفع وثائق المنشأة لمتابعة تواريخ انتهائها.'],
        'imports' => ['doc', 'استورد بياناتك من ملف Excel أو CSV.'],
        'branches' => ['bank', 'أضف فروعك ومواقعها.'],
        'mail' => ['mail', 'تظهر هنا الرسائل المرسلة.'],
        'admin' => ['inbox', 'ستظهر السجلات هنا فور إضافتها.'],
    ];

    /** [الأيقونة، الإرشاد] لاسم مسار، وأطول بادئة مطابقة تفوز (online-orders قبل online) */
    public static function kind(?string $route): array
    {
        $route = (string) $route;
        $best = null;
        foreach (self::KINDS as $prefix => $kind) {
            if (($route === $prefix || str_starts_with($route, $prefix.'.') || str_starts_with($route, $prefix.'-'))
                && ($best === null || strlen($prefix) > strlen($best))) {
                $best = $prefix;
            }
        }

        return $best ? self::KINDS[$best] : ['inbox', 'ستظهر السجلات هنا فور إضافتها.'];
    }

    /** الفراغ نتيجة بحث أو فلاتر: أي معامل في الرابط غير الترقيم والترتيب وتحديد الصفحة */
    public static function filtered(Request $request): bool
    {
        return collect($request->query())
            ->except([...self::KEEP, ...self::NEUTRAL])
            ->filter(fn ($v) => $v !== null && $v !== '' && $v !== [])
            ->isNotEmpty();
    }

    /** الصفحة نفسها بلا فلاتر (تُبقى معاملات تحديد الصفحة) */
    public static function clearUrl(Request $request): string
    {
        $keep = array_filter($request->only(self::KEEP), fn ($v) => $v !== null && $v !== '');

        return $request->url().($keep ? '?'.http_build_query($keep) : '');
    }
}
