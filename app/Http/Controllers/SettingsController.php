<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Services\Loyalty;
use App\Support\Addons;
use App\Support\CustomTheme;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /** الصفحة الرئيسية للإعدادات: بطاقة لكل قسم (أيقونة + وصف + أرقام سريعة) حسب صلاحية المستخدم */
    public function __invoke(Request $request): View
    {
        $u = $request->user();
        $est = $u->establishment_id;
        $branchIds = DB::table('branches')->where('establishment_id', $est)->pluck('id');
        $count = fn (string $table, array $where = []) => DB::table($table)->where($where)->when(
            in_array($table, ['cash_registers', 'payment_terminals', 'locations', 'zatca_egs_units'], true),
            fn ($q) => $q->whereIn('branch_id', $branchIds),
            fn ($q) => $q->where('establishment_id', $est),
        )->count();

        // الصناديق وتطبيق سطح المكتب لمن يبيع من المحل، لا لمتجر إلكتروني وحده (TAS-3558)
        $pos = in_array('pos', \App\Platform\PosControls::scopes($u->establishment), true);
        $sections = [
            'المنشأة' => [
                // معالج الإعداد (TAS-2976): يبقى هنا للمالك بعد إخفائه من لوحة التحكم
                ['onboarding', 'ابدأ هنا', 'خطوات إعداد منشأتك: النشاط، والشعار، والفرع، وأول الأصناف، وطرق الدفع، والمتجر أو المنيو، وأول عملية بيع.', 'M5 3v18M5 4h11l-2 4 2 4H5', $u->isOwner(),
                    $u->isOwner() ? [[($p = \App\Platform\Onboarding::for($u->establishment)->progress())['done'], 'مكتملة'], [$p['total'], 'خطوات']] : []],
                ['addons.index', 'الإضافات', 'فعّل ما تحتاجه من المزايا (المتجر الإلكتروني، والموارد البشرية، والضمانات، والولاء…) لتظهر في القائمة، وأوقف ما لا تستخدمه.', 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM16.5 13v7M13 16.5h7', $u->can('settings'),
                    [[count(Addons::enabled($u->establishment)), 'مفعّلة'], [count(\App\Support\AddonFit::split($u->establishment)['fit']), 'متاحة']]],
                ['structure', 'بيانات المنشأة', 'بيانات المنشأة والعنوان الوطني، وفئة النشاط وأنشطتها، ووثائقها وتواريخ انتهائها.', 'M4 21V5a2 2 0 012-2h8l6 6v12M9 21v-6h6v6', $u->can('settings'),
                    [[Activity::query()->where(['establishment_id' => $u->establishment_id, 'is_active' => true])->count(), 'نشاط']]],
                ['domains.index', 'النطاقات', 'نطاق خاص للنظام وللمتجر الإلكتروني وللمنيو الإلكتروني، مع حالة DNS وشهادة الأمان، وتحويل روابط المنصة إليه.', 'M4 5h16v6H4zM4 13h16v6H4zM8 8h.01M8 16h.01', $u->can('settings'),
                    [[$count('establishment_domains'), 'نطاق مربوط']]],
                ['domain-ownership.index', 'إثبات ملكية النطاق', 'وسم HTML أو ملف في جذر الموقع أو سجل TXT، لتوثيق متجرك في فيسبوك وجوجل وتيك توك وتوثيق المتاجر الإلكترونية وغيرها.', 'M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6zM9 12l2 2 4-4', $u->can('settings'),
                    [[$count('domain_verifications'), 'تحقق']]],
                ['sales-policies.index', 'البيع والسياسات', 'قواعد البيع، والحد الأعلى للخصم، ومدة المرتجع والاستبدال، والتقريب، والضمان، وشروط الفاتورة، وسياسات المتجر.', 'M9 12l2 2 4-4M7 3h10l2 2v16H5V5z', $u->can('settings'), []],
                ['branches.index', 'الفروع', $pos ? 'الفروع وأقسامها ووثائقها وصناديقها ومواقعها وموظفوها، في معاينة واحدة لكل فرع.' : 'الفروع وأقسامها ووثائقها ومواقعها وموظفوها، في معاينة واحدة لكل فرع.', 'M3 21h18M5 21V10l7-5 7 5v11M9 21v-5h6v5M9 12h.01M15 12h.01', $u->can('settings'),
                    [[$branchIds->count(), 'فرع'], [$count('locations'), 'موقع مخزون']]],
                ['print-templates.index', 'الطباعة والقوالب', 'شكل الفاتورة المطبوعة لكل نوع (A4 والحراري): الشعار والتذييل والشروط، وقوالبك الخاصة، والقالب الافتراضي لكل جهاز، مع معاينة حية.', 'M6 9V3h12v6M6 18H4a1 1 0 01-1-1v-6a2 2 0 012-2h14a2 2 0 012 2v6a1 1 0 01-1 1h-2M6 14h12v7H6z', $u->can('settings'),
                    [[$count('print_templates') + 3, 'قالب']]],
                ['appearance.index', 'تخصيص المظهر', $pos ? 'ألوان النظام وخطه في الوضعين الفاتح والداكن، وكود CSS متقدم اختياري، في لوحة التحكم ونقطة البيع لمنشأتك.' : 'ألوان النظام وخطه في الوضعين الفاتح والداكن، وكود CSS متقدم اختياري، في لوحة التحكم لمنشأتك.', 'M12 3a9 9 0 000 18c1 0 1.5-.7 1.5-1.5 0-.4-.2-.8-.4-1.1-.3-.3-.4-.6-.4-1 0-.8.7-1.4 1.5-1.4H16a5 5 0 005-5c0-4.4-4-8-9-8zM7.5 12h.01M9.5 8h.01M14.5 8h.01', $u->can('settings'),
                    [[CustomTheme::changes($u->establishment), 'إعداد مخصّص']]],
                ['ai-assistants.index', 'المساعدات الذكية', 'اربط Claude أو ChatGPT ليصمم متجرك ويسجل منتجاتك ويرتبها بالصلاحيات التي تختارها، وراجع كل تعديل قبل نشره أو تراجع عنه.', 'M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z', $u->can('settings'),
                    [[\App\Models\McpGrant::where('establishment_id', $est)->whereNull('revoked_at')->count(), 'مساعد مربوط'], [\App\Models\McpChange::where('establishment_id', $est)->where('status', 'pending')->count(), 'بانتظار الموافقة']]],
                ['mail-accounts.index', 'البريد الإلكتروني', 'اربط بريد المنشأة أو الفرع (Gmail، أو Microsoft 365، أو أي مزود آخر) لترسل منه الفواتير وعروض الأسعار وأوامر الشراء وكشوف الحساب، وتستقبل الردود.', 'M3 6h18v12H3zM3 7l9 6 9-6', $u->can('settings'),
                    [[$count('mail_accounts', ['is_active' => true]), 'بريد مربوط'], [DB::table('mail_messages')->where(['establishment_id' => $est, 'direction' => 'out', 'status' => 'sent'])->count(), 'رسالة مرسلة']]],
                ['registers', 'الصناديق وأجهزة الشبكة', 'الصناديق في كل فرع، وأجهزة الشبكة برقمها والحساب الذي تُسجَّل عليه عملياتها، والربط المباشر.', 'M3 7h18v10H3zM7 11h4M15 15h2', $pos && $u->can('settings'),
                    [[$count('cash_registers'), 'صندوق'], [$count('payment_terminals'), 'جهاز شبكة']]],
                ['price-checkers.index', 'معاينة الأسعار للعملاء', 'أجهزة في المعرض أو السوبرماركت يمسح عليها العميل الباركود فيرى السعر والعرض والتوفر.', 'M4 7V5a1 1 0 011-1h2M17 4h2a1 1 0 011 1v2M20 17v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2M7 8v8M10 8v8M13 8v8M16 8v8', $u->can('settings') && \App\Support\Addons::on($u->establishment, 'price_checker'),
                    [[$count('price_checkers'), 'جهاز']]],
                ['display-screens.index', 'شاشات العرض الإعلانية', 'شاشات في المحل أو على الواجهة برابط بملء الشاشة: بنرات وعروض وأسعار تتبدّل وحدها.', 'M3 5h18v11H3zM8 20h8M12 16v4M7 9h5M7 12h3', $u->can('settings') && \App\Support\Addons::on($u->establishment, 'signage'),
                    [[$count('display_screens'), 'شاشة']]],
                ['desktop.index', 'تطبيق سطح المكتب', 'نقطة البيع على ويندوز وماك في نافذة مستقلة، بطباعة مباشرة للإيصالات وتذاكر المطبخ، والأجهزة المرتبطة وإبطالها.', 'M3 4h18v12H3zM8 20h8M12 16v4', $pos && $u->can('settings'),
                    [[\App\Models\DesktopDevice::where('establishment_id', $est)->whereNull('revoked_at')->count(), 'جهاز مرتبط']]],
                ['accounts', 'طرق الدفع', 'النقد والشبكة والتحويل البنكي والمحفظة و«اشترِ الآن وادفع لاحقًا» والشيك: طرق كل نوع وحساباتها، والحقول والمرفقات المطلوبة عند الدفع.', 'M3 6h18v12H3zM3 10h18M7 15h3', $u->can('settings'),
                    [[$count('financial_accounts') + $count('payment_terminals'), 'طريقة']]],
            ],
            'الضريبة والفوترة' => [
                ['taxes.index', 'الضرائب', 'أنواع الضريبة (أساسية، صفرية، معفاة، خارج النطاق) وأسباب الإعفاء، وهل الأسعار شاملة الضريبة.', 'M19 5L5 19M7.5 8a1.5 1.5 0 100-3 1.5 1.5 0 000 3zm9 11a1.5 1.5 0 100-3 1.5 1.5 0 000 3z', $u->can('settings') && filled($u->establishment->vat_number),
                    [[$count('tax_rates', ['is_active' => true]), 'نوع مفعّل']]],
                ['zatca.index', 'الفوترة الإلكترونية (فاتورة)', 'ربط كل فرع ببوابة الهيئة (المرحلة الثانية): التسجيل، الفحوصات، التفعيل، وحالة إرسال الفواتير.', 'M7 3h10l2 2v16l-3-2-2 2-2-2-2 2-2-2-3 2V5zM9 9h6M9 13h6', $u->can('settings') && filled($u->establishment->vat_number),
                    [[$count('zatca_egs_units', ['status' => 'active']), 'فرع مفعّل'], [DB::table('invoices')->where('establishment_id', $est)->whereIn('zatca_status', ['pending_report', 'pending_clearance', 'retry', 'rejected'])->count(), 'فاتورة تحتاج متابعة']]],
            ],
            'المبيعات' => [
                ['loyalty.index', 'برنامج الولاء', $pos ? 'نقاط للعميل على كل فاتورة تُستبدل في نقطة البيع: نسبة الكسب، قيمة النقطة، حد الاستبدال، والصلاحية.' : 'نقاط للعميل على كل طلب تُستبدل عند الدفع: نسبة الكسب، قيمة النقطة، حد الاستبدال، والصلاحية.', 'M12 3l2.7 5.5 6 .9-4.4 4.2 1 6L12 16.8 6.7 19.6l1-6L3.3 9.4l6-.9z', $u->can('settings'),
                    [[(int) DB::table('parties')->where('establishment_id', $est)->sum('loyalty_points'), Loyalty::enabled($u->establishment) ? 'نقطة قائمة' : 'نقطة (البرنامج موقوف)'], [DB::table('parties')->where('establishment_id', $est)->where('loyalty_points', '>', 0)->count(), 'عميل برصيد']]],
            ],
            'المتجر الإلكتروني' => [
                ['online-stores.overview', 'المتجر الإلكتروني', 'الحالة وما ينقص لإطلاقه، والتصميم والصفحات، والدفع والشحن، والعملاء والرسائل والسياسات وإضافات المتجر.', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5',
                    $u->can('settings') && Addons::on($u->establishment, 'online_store'),
                    [[$count('online_stores'), 'متجر'], [$count('online_stores', ['is_active' => true, 'maintenance' => false]), 'يستقبل طلبات']]],
            ],
            'الوصول' => [
                ['users.index', 'المستخدمين', 'الموظفين وفروعهم وأدوارهم، والإيقاف والتفعيل.', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1', $u->can('users'),
                    [[DB::table('users')->where('establishment_id', $est)->count(), 'مستخدم']]],
                ['roles.index', 'الأدوار والصلاحيات', 'أدوار جاهزة وأدوار خاصة: كل صلاحية بمفردها (بيع، خصم، مخزون، تقارير…).', 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z', $u->can('users'),
                    [[DB::table('roles')->where('establishment_id', $est)->count(), 'دور']]],
            ],
        ];

        return view('settings-home', ['sections' => array_filter(array_map(fn ($items) => array_values(array_filter($items, fn ($i) => $i[4] && Route::has($i[0]))), $sections))]);
    }
}
