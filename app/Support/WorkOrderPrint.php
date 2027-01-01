<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\URL;

/**
 * أوراق أمر الشغل (TAS-3145): إيصال الاستلام، وورقة الموافقة، وتقرير التسليم، والملصق.
 * الرأس بهوية المنشأة (أو هوية الفرع الخاصة): الشعار ولون الهوية والاسم، والتاجر يختار في est.settings.work_orders.print
 * الأقسام الظاهرة ونص الرأس والتذييل بالعربية والإنجليزية وحجم الورق واللون ولغة الورقة، والشروط في work_orders.terms وterms_en.
 * المالك يعاين التعديلات قبل الحفظ بـ ?preview[...] (المعاينة الحية في صفحة الإعدادات).
 */
class WorkOrderPrint
{
    /** الأقسام التي يُظهرها التاجر أو يخفيها (كلها ظاهرة افتراضيًا) */
    public const SECTIONS = [
        'intake' => 'بيانات المركبة أو الجهاز أو القطعة',
        'items' => 'البنود والقطع والخدمات',
        'diagram' => 'مخطط حالة المركبة أو الجهاز',
        'photos' => 'الصور (في تقرير التسليم)',
        'terms' => 'الشروط',
        'signatures' => 'التوقيعات',
        'qr' => 'رمز QR لتتبع الأمر',
    ];

    public const PAPERS = ['a4' => 'A4', 'a5' => 'A5', '80' => 'حراري 80 مم'];

    public const LANGS = ['ar' => 'العربية', 'en' => 'الإنجليزية'];

    /** الأوراق التي تُعاين في صفحة الإعدادات: [اسم المسار، الاسم] */
    public const SHEETS = ['print' => 'إيصال الاستلام', 'approval' => 'ورقة الموافقة', 'report' => 'تقرير التسليم', 'label' => 'الملصق'];

    public const TEXT_MAX = 300;

    /** الإعدادات المحفوظة بشكل ثابت، ومعها معاينة المالك إن طُلبت */
    public static function settings(?Establishment $est, bool $preview = true): array
    {
        $wo = (array) ($est?->settings['work_orders'] ?? []);
        $s = self::normalize((array) ($wo['print'] ?? []) + ['terms' => $wo['terms'] ?? [], 'terms_en' => $wo['terms_en'] ?? []]);
        $request = request();
        $p = $request->query('preview');
        if ($preview && is_array($p) && $est && $request->user()?->can('settings') && $request->user()->establishment_id === $est->id) {
            $p['sections'] = array_fill_keys(array_keys(array_filter((array) ($p['sections'] ?? []))), true) + array_fill_keys(array_keys(self::SECTIONS), false);
            $p['terms'] = self::lines((string) ($p['terms'] ?? ''));
            $p['terms_en'] = self::lines((string) ($p['terms_en'] ?? ''));
            $s = self::normalize($p + $s);
        }

        return $s;
    }

    /** يطبّع القيم: الأقسام منطقية، والنصوص مقصوصة، والورق واللغة من القوائم، واللون hex أو null */
    public static function normalize(array $s): array
    {
        $sec = (array) ($s['sections'] ?? []);
        $text = fn ($v) => ($v = trim(mb_substr((string) $v, 0, self::TEXT_MAX))) === '' ? null : $v;
        $color = is_string($s['color'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $s['color']) ? strtolower($s['color']) : null;

        return [
            'sections' => collect(self::SECTIONS)->map(fn ($l, $k) => filter_var($sec[$k] ?? true, FILTER_VALIDATE_BOOL))->all(),
            'header' => $text($s['header'] ?? null), 'header_en' => $text($s['header_en'] ?? null),
            'footer' => $text($s['footer'] ?? null), 'footer_en' => $text($s['footer_en'] ?? null),
            'paper' => isset(self::PAPERS[$s['paper'] ?? '']) ? (string) $s['paper'] : 'a4',
            'lang' => isset(self::LANGS[$s['lang'] ?? '']) ? $s['lang'] : 'ar',
            'color' => $color,
            'terms' => array_values(array_filter(array_map('strval', (array) ($s['terms'] ?? [])))),
            'terms_en' => array_values(array_filter(array_map('strval', (array) ($s['terms_en'] ?? [])))),
        ];
    }

    /** نص متعدد الأسطر إلى بنود (يُحذف الترقيم والنقاط في أول السطر) */
    public static function lines(string $text): array
    {
        return collect(preg_split('/\R/u', $text))->map(fn ($l) => trim(ltrim(trim($l), '-•·0123456789.) ')))->filter()->take(30)->values()->all();
    }

    /** يحفظ الإعدادات من النموذج (الشروط في مفتاحيها القديمين لتبقى ورقة الموافقة كما هي) */
    public static function save(Establishment $est, array $data): void
    {
        $s = self::normalize([
            'sections' => array_fill_keys(array_keys(array_filter((array) ($data['sections'] ?? []))), true) + array_fill_keys(array_keys(self::SECTIONS), false),
            'terms' => self::lines((string) ($data['terms'] ?? '')), 'terms_en' => self::lines((string) ($data['terms_en'] ?? '')),
        ] + $data);
        $wo = (array) ($est->settings['work_orders'] ?? []);
        $wo['terms'] = $s['terms'] ?: null;
        $wo['terms_en'] = $s['terms_en'] ?: null;
        unset($s['terms'], $s['terms_en']);
        $wo['print'] = $s;
        $est->update(['settings' => array_merge($est->settings ?? [], ['work_orders' => $wo])]);
    }

    /** لون الهوية: لون الورقة المختار، ثم لون هوية الفرع الخاصة، ثم اللون الأساسي لمظهر المنشأة */
    public static function color(array $s, ?Branch $branch, ?Establishment $est): string
    {
        $c = $s['color'] ?? (BranchBrand::active($branch) ? BranchBrand::get($branch)['color'] : null) ?? CustomTheme::settings($est)['light']['primary'];

        return preg_match('/^#[0-9a-f]{6}$/i', (string) $c) ? strtolower($c) : '#09090b';
    }

    /** بيانات رأس الورقة: الشعار (data URI)، والاسم، واللون ولون النص عليه، والنصوص بلغة الورقة، ورابط التتبع */
    public static function head(WorkOrder $order, Establishment $est, array $s): array
    {
        $branch = $order->branch;
        $branch?->setRelation('establishment', $est);
        $en = $s['lang'] === 'en';
        $color = self::color($s, $branch, $est);

        return [
            'logo' => InvoiceTerms::printLogoUri(BranchBrand::logoPath($branch, false, $est)),
            'name' => BranchBrand::name($branch, $est, $s['lang']),
            'legal' => $est->name,
            'color' => $color,
            'on' => CustomTheme::onColor($color),
            'header' => $en ? ($s['header_en'] ?? $s['header']) : ($s['header'] ?? $s['header_en']),
            'footer' => $en ? ($s['footer_en'] ?? $s['footer']) : ($s['footer'] ?? $s['footer_en']),
            'terms' => $en ? ($s['terms_en'] ?: array_map(fn ($t) => __($t), WorkOrder::terms($est))) : WorkOrder::terms($est),
            'track' => $s['sections']['qr'] ? self::trackUrl($order) : null,
        ];
    }

    /** تسمية ما استُلم حسب نوع الأمر بلغة الورقة («الجهاز» في الترجمة العامة = جهاز الدفع) */
    public static function itemLabel(WorkOrder $order): string
    {
        $en = app()->getLocale() === 'en';

        return match ($order->kind) {
            'vehicle' => $en ? 'Vehicle' : 'المركبة', 'device' => $en ? 'Device' : 'الجهاز', 'tailoring' => $en ? 'Garment' : 'القطعة', default => $en ? 'Item' : 'الجهاز / المركبة',
        };
    }

    /** رابط صفحة التتبع العامة (موقّع بلا انتهاء، فيُطبع في الإيصال) */
    public static function trackUrl(WorkOrder $order): string
    {
        return URL::signedRoute('work-orders.track', ['order' => $order->public_id]);
    }
}
