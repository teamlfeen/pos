<?php

namespace App\Support;

use App\Http\Controllers\CustomerJoinController;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\PrintTemplate;
use Illuminate\Support\Collection;

/**
 * قوالب الطباعة لكل نوع (A4، حراري 80، حراري 58).
 * «القياسي» قالب النظام لكل نوع، وخياراته من إعدادات المنشأة (settings.invoice)، والعميل يصنع قوالبه (print_templates).
 * الترتيب عند الطباعة: القالب المطلوب (?tpl للمعاينة) ← قالب الجهاز إن كان لنوع طابعته ← افتراضي المنشأة للنوع ← القياسي.
 * المحتوى (الرسالة الختامية والتذييل والشروط) مشترك من InvoiceTerms، والقالب يحدد الشكل وما يظهر.
 */
class PrintTemplates
{
    public const STANDARD = 'standard';

    public const INVOICE = 'invoice';

    /** مجموعات المستندات في صفحة القوالب */
    public const GROUPS = ['sales' => 'المبيعات', 'purchases' => 'المشتريات والمخزون', 'finance' => 'السندات والمالية', 'hr' => 'الموارد البشرية', 'services' => 'الصيانة والإيجار'];

    /**
     * المستندات المطبوعة: [الاسم، المجموعة، أنواع الطباعة]. الفاتورة لها خيارات كاملة (FLAGS والخط والرسالة الختامية)،
     * وباقي المستندات: الشعار (مكانه وحجمه)، ورسالة التذييل ومكانها، وملاحظة خاصة بالمستند (note).
     */
    public const DOCUMENTS = [
        'invoice' => ['الفاتورة الضريبية', 'sales', ['a4', '80', '58']],
        'quotation' => ['عرض السعر وأمر البيع', 'sales', ['a4']],
        'release_slip' => ['إذن الاستلام', 'sales', ['a4', '80', '58']],
        'delivery_receipt' => ['سند استلام العميل', 'sales', ['a4', '80', '58']],
        'restaurant_bill' => ['فاتورة الطاولة قبل الدفع', 'sales', ['80', '58']],
        'price_list' => ['قائمة الأسعار', 'sales', ['a4']],
        'purchase_order' => ['أمر الشراء', 'purchases', ['a4']],
        'purchase_voucher' => ['سند الشراء', 'purchases', ['a4']],
        'transfer_request' => ['طلب التحويل', 'purchases', ['a4']],
        'stock_transfer' => ['سند تحويل المخزون', 'purchases', ['a4']],
        'stock_count' => ['ورقة الجرد وتقريره', 'purchases', ['a4']],
        'voucher' => ['سند القبض والصرف', 'finance', ['a4', '80', '58']],
        'deposit' => ['سند العربون', 'finance', ['a4']],
        'account_transfer' => ['سند التحويل بين الحسابات', 'finance', ['a4']],
        'statement' => ['كشف حساب العميل أو المورد', 'finance', ['a4']],
        'journal_entry' => ['قيد اليومية', 'finance', ['a4']],
        'z_report' => ['تقرير الوردية', 'finance', ['80', '58']],
        'advance' => ['سند السلفة', 'hr', ['a4']],
        'eos' => ['مخالصة نهاية الخدمة', 'hr', ['a4']],
        'payslip' => ['قسائم الرواتب', 'hr', ['a4']],
        'work_order' => ['أمر الشغل', 'services', ['a4']],
        'rental_contract' => ['عقد إيجار المعدات', 'services', ['a4']],
    ];

    public const FORMATS = InvoiceTerms::FORMATS;

    public const FONTS = ['sm' => 'صغير', 'md' => 'عادي', 'lg' => 'كبير'];

    /** معامل حجم الخط في الحراري */
    public const FONT_SCALE = ['sm' => 0.9, 'md' => 1.0, 'lg' => 1.15];

    /** خيارات القالب وما يخص كل نوع: show_sku في A4 فقط، وfont في الحراري فقط */
    public const FLAGS = ['show_terms' => 'الشروط والأحكام', 'show_sku' => 'رمز الصنف تحت اسمه', 'show_barcode' => 'باركود رقم الفاتورة'];

    /**
     * أقسام الفاتورة بترتيبها الافتراضي لكل مجموعة (a4 | thermal): [المفتاح => [الاسم، إلزامي]].
     * الإلزامي فيه بيانات تشترطها هيئة الزكاة في الفاتورة الضريبية (الرقم والتاريخ والبائع ورقمه الضريبي والأصناف والضريبة والرمز)،
     * فيُنقل ولا يُخفى. ظهور «الشروط والأحكام» هو show_terms.
     */
    public const BLOCKS = [
        'a4' => [
            'meta' => ['شريط البيانات (الرقم والتاريخ)', true],
            'parties' => ['البائع والمشتري', true],
            'items' => ['جدول الأصناف', true],
            'summary' => ['الدفع والإجماليات', true],
            'extras' => ['الضمان والملاحظات والقسائم', false],
            'closing' => ['الرسالة الختامية', false],
            'terms' => ['الشروط والأحكام', false],
            'legal' => ['التذييل النظامي', true],
        ],
        'thermal' => [
            'shop' => ['اسم المتجر ورقمه الضريبي', true],
            'title' => ['عنوان الفاتورة', true],
            'meta' => ['الرقم والتاريخ والعميل', true],
            'items' => ['الأصناف', true],
            'totals' => ['الإجماليات', true],
            'payments' => ['طرق الدفع ونقاط الولاء', false],
            'qr' => ['رمز الاستجابة السريعة', true],
            'closing' => ['الرسالة الختامية', false],
            'promo' => ['الرمز الترويجي', false],
            'terms' => ['الشروط والأحكام', false],
        ],
    ];

    /** أقسام إلزاميتها للفاتورة الضريبية فقط (رمز الهيئة والتذييل النظامي): يضيفها غير المسجل في الضريبة أو يزيلها */
    public const TAX_ONLY = ['a4' => ['legal'], 'thermal' => ['qr']];

    /** المنشأة غير مسجلة في ضريبة القيمة المضافة (بلا رقم ضريبي)، فلا فاتورة ضريبية ولا رمز هيئة (InvoiceView::taxFree) */
    public static function taxFree(?Establishment $est): bool
    {
        return ! filled($est?->vat_number);
    }

    /** اسم المستند في الواجهة: «الفاتورة» لغير المسجل في الضريبة بدل «الفاتورة الضريبية» */
    public static function docName(string $doc, ?Establishment $est): string
    {
        return $doc === self::INVOICE && self::taxFree($est) ? 'الفاتورة' : self::DOCUMENTS[$doc][0];
    }

    /**
     * أقسام المجموعة كما تظهر في نافذة القالب: [المفتاح => [الاسم، إلزامي]]. لغير المسجل في الضريبة يصير رمز الهيئة
     * والتذييل النظامي اختياريين، واسم المتجر بلا «رقمه الضريبي».
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function blocks(string $group, bool $taxFree): array
    {
        $blocks = self::BLOCKS[$group];
        if ($taxFree) {
            foreach (self::TAX_ONLY[$group] as $k) {
                $blocks[$k][1] = false;
            }
            if (isset($blocks['shop'])) {
                $blocks['shop'][0] = 'اسم المتجر';
            }
            if (isset($blocks['qr'])) {
                $blocks['qr'][0] = 'رمز عرض الفاتورة';
            }
        }

        return $blocks;
    }

    /** القسم ظاهر في الطباعة؟ المخفي في القالب يُتخطّى، إلا الإلزامي للفاتورة الضريبية فيُطبع دائمًا لها */
    public static function shows(array $tpl, string $block, string $format, bool $taxFree): bool
    {
        return ! in_array($block, $tpl['hide'] ?? [], true) || (! $taxFree && in_array($block, self::TAX_ONLY[self::group($format)], true));
    }

    /**
     * الحقول الاختيارية داخل الأقسام: [المفتاح => [الاسم، القسم]]. show_sku وshow_barcode خياران قديمان يُحفظان كما هما،
     * وباقي الحقول المخفية في options.hide.
     */
    public const FIELDS = [
        'a4' => [
            'supply_date' => ['تاريخ التوريد', 'meta'],
            'cashier' => ['مُصدِر الفاتورة', 'meta'],
            'currency' => ['العملة', 'meta'],
            'seller_cr' => ['السجل التجاري', 'parties'],
            'seller_address' => ['عنوان البائع', 'parties'],
            'seller_branch' => ['الفرع والصندوق', 'parties'],
            'buyer_phone' => ['جوال المشتري', 'parties'],
            'buyer_address' => ['عنوان المشتري', 'parties'],
            'row_number' => ['رقم السطر', 'items'],
            'name_en' => ['اسم الصنف بالإنجليزية', 'items'],
            'show_sku' => ['رمز الصنف تحت اسمه', 'items'],
            'col_discount' => ['عمود الخصم', 'items'],
            'payment' => ['بطاقة الدفع', 'summary'],
            'savings' => ['سطر التوفير', 'summary'],
            'words' => ['المبلغ كتابةً', 'summary'],
            'legal_text' => ['نص المادة 53 من اللائحة', 'legal'],
            'show_barcode' => ['باركود رقم الفاتورة', 'legal'],
            'link_qr' => ['رمز النسخة الإلكترونية', 'legal'],
        ],
        'thermal' => [
            'branch' => ['اسم الفرع', 'shop'],
            'address' => ['العنوان', 'shop'],
            'show_barcode' => ['باركود رقم الفاتورة', 'title'],
            'cashier' => ['الكاشير', 'meta'],
            'customer' => ['اسم العميل', 'meta'],
            'item_notes' => ['وصف الصنف والعرض', 'items'],
            'loyalty' => ['نقاط الولاء', 'payments'],
        ],
    ];

    /** ترتيب أعمدة رأس A4 من اليمين: العنوان والشعار ورمز الهيئة */
    public const HEADERS = [
        'title,logo,qr' => 'العنوان يمينًا، والشعار وسطًا، والرمز يسارًا',
        'qr,logo,title' => 'الرمز يمينًا، والشعار وسطًا، والعنوان يسارًا',
        'logo,title,qr' => 'الشعار يمينًا، والعنوان وسطًا، والرمز يسارًا',
        'qr,title,logo' => 'الرمز يمينًا، والعنوان وسطًا، والشعار يسارًا',
        'title,qr,logo' => 'العنوان يمينًا، والرمز وسطًا، والشعار يسارًا',
        'logo,qr,title' => 'الشعار يمينًا، والرمز وسطًا، والعنوان يسارًا',
    ];

    /**
     * لافتة الإيصال الحراري (TAS-3226): رسالة بارزة فوق الشعار (تهنئة، حملة، عرض…) بعنوان كبير ونص وسطر بارز وصندوق مؤطّر.
     * النصوص في banner_* بحدودها، والفارغة لا تُطبع، واللافتة كلها لا تُطبع بلا نص.
     */
    public const BANNER_TEXTS = ['banner_title' => 120, 'banner_text' => 600, 'banner_tagline' => 160, 'banner_box_title' => 120, 'banner_box_text' => 400];

    /** حجم عنوان اللافتة: معامل حجم الخط */
    public const BANNER_SIZES = ['md' => 'عادي', 'lg' => 'كبير', 'xl' => 'كبير جدًا'];

    public const BANNER_SCALE = ['md' => 1.5, 'lg' => 2.1, 'xl' => 2.8];

    /** الإطار حول اللافتة والشعار معها حين يجاورها */
    /** حجم رمز QR في الإيصال الحراري (TAS-3354)، والافتراضي «كبير» ليُقرأ بسهولة */
    public const QR_SIZES = ['md' => 'عادي', 'lg' => 'كبير', 'xl' => 'كبير جدًا'];

    /** عرض الرمز بالملم لكل حجم: «كبير جدًا» يملأ عرض الكتابة (58: ‏48−6، و80: ‏72−6 بلا حواف) */
    public const QR_MM = ['58' => ['md' => 28, 'lg' => 36, 'xl' => 42], '80' => ['md' => 32, 'lg' => 44, 'xl' => 56]];

    /** عرض رمز QR بالملم لنوع الإيصال وحجمه */
    public static function qrMm(string $format, ?string $size): int
    {
        $sizes = self::QR_MM[$format] ?? self::QR_MM['80'];

        return $sizes[$size] ?? $sizes['lg'];
    }

    public const BANNER_FRAMES = ['none' => 'بلا إطار', 'solid' => 'خط متصل', 'dashed' => 'خط متقطع', 'double' => 'خط مزدوج'];

    /** مكان اللافتة: أعلى الإيصال فوق الشعار، أو آخره */
    public const BANNER_PLACES = ['top' => 'أعلى الإيصال', 'bottom' => 'آخر الإيصال'];

    /** أقسام A4 ذات الجهتين التي يعكسها القالب: البائع والمشتري، والدفع والإجماليات */
    public const SWAPPABLE = ['parties', 'summary'];

    /** الخياران القديمان المحفوظان قيمًا منطقية */
    private const LEGACY_FIELDS = ['show_sku', 'show_barcode'];

    public static function group(string $format): string
    {
        return $format === 'a4' ? 'a4' : 'thermal';
    }

    /** ترتيب الأقسام بعد التحقق: المعروف بترتيبه المحفوظ، والناقص في مكانه الافتراضي */
    public static function order(mixed $order, string $format): array
    {
        $all = array_keys(self::BLOCKS[self::group($format)]);
        $given = array_values(array_unique(array_intersect(is_string($order) ? explode(',', $order) : (array) $order, $all)));
        foreach ($all as $i => $k) {
            if (! in_array($k, $given, true)) {
                array_splice($given, min($i, count($given)), 0, [$k]);
            }
        }

        return $given;
    }

    /**
     * المخفي بعد التحقق: الأقسام غير الإلزامية (عدا الشروط) والحقول الجديدة فقط. ويُحفظ إخفاء أقسام الفاتورة الضريبية
     * (TAX_ONLY) لغير المسجل، ولا يُطبَّق على فاتورة فيها ضريبة (shows).
     */
    public static function hidden(mixed $hide, string $format): array
    {
        $g = self::group($format);
        $allowed = array_merge(
            array_keys(array_filter(self::BLOCKS[$g], fn ($b, $k) => ! $b[1] && $k !== 'terms', ARRAY_FILTER_USE_BOTH)),
            self::TAX_ONLY[$g],
            array_diff(array_keys(self::FIELDS[$g]), self::LEGACY_FIELDS),
        );

        return array_values(array_intersect($allowed, is_string($hide) ? explode(',', $hide) : (array) $hide));
    }

    /**
     * من نموذج القالب (show[] = الظاهر من الأقسام والحقول، وorder[] = ترتيب الأقسام): خيارات التخطيط.
     * بلا علامة layout (طلب قديم) لا يتغيّر شيء.
     */
    public static function fromForm(array $data, string $format): array
    {
        $data = Letterhead::fromForm($data);
        if (empty($data['layout'])) {
            return $data;
        }
        $g = self::group($format);
        $show = (array) ($data['show'] ?? []);
        $all = array_merge(array_keys(self::BLOCKS[$g]), array_keys(self::FIELDS[$g]));
        $data['hide'] = array_values(array_diff($all, $show));
        $data['show_terms'] = in_array('terms', $show, true);
        foreach (self::LEGACY_FIELDS as $k) {
            if (isset(self::FIELDS[$g][$k])) {
                $data[$k] = in_array($k, $show, true);
            }
        }

        return $data;
    }

    public static function isThermal(string $format): bool
    {
        return $format !== 'a4';
    }

    /** أنواع الطباعة المتاحة لمستند: [format => الاسم] */
    public static function formatsOf(string $doc): array
    {
        return array_intersect_key(self::FORMATS, array_flip(self::DOCUMENTS[$doc][2] ?? ['a4']));
    }

    /** خيارات القالب القياسي للنوع من إعدادات المنشأة */
    public static function standard(?Establishment $est, string $format, string $doc = self::INVOICE): array
    {
        $terms = InvoiceTerms::for($est);
        if ($doc !== self::INVOICE) {
            // باقي المستندات: الشعار كما في الفاتورة، وبلا رسالة تذييل حتى يختارها العميل
            return self::normalize(($est?->settings['invoice']['docs'][$doc][$format] ?? []) + [
                'logo_place' => $terms['logo_place'][$format], 'logo_size' => $terms['logo_size'][$format], 'footer_place' => 'none',
            ], $format);
        }
        $saved = $est?->settings['invoice']['standard'][$format] ?? [];

        return self::normalize([
            'logo_place' => $terms['logo_place'][$format],
            'logo_size' => $terms['logo_size'][$format],
            'footer_place' => $terms['footer_place'][$format],
            'show_terms' => $saved['show_terms'] ?? (self::isThermal($format) ? $terms['thermal'] : true),
        ] + $saved, $format);
    }

    /** الخيارات بعد التحقق والقيم الافتراضية (القيم غير المعروفة ترجع للافتراضي) */
    public static function normalize(array $o, string $format): array
    {
        $places = InvoiceTerms::LOGO_PLACES[self::group($format)];
        [$def, $min, $max] = InvoiceTerms::LOGO_SIZES[$format];
        $bool = fn ($k) => filter_var($o[$k] ?? true, FILTER_VALIDATE_BOOL);

        return [
            'logo_place' => isset($places[$o['logo_place'] ?? '']) ? $o['logo_place'] : array_key_first($places),
            'logo_size' => max($min, min($max, (int) ($o['logo_size'] ?? $def))),
            'footer_place' => isset(InvoiceTerms::FOOTER_PLACES[$o['footer_place'] ?? '']) ? $o['footer_place'] : array_key_first(InvoiceTerms::FOOTER_PLACES),
            'show_terms' => $bool('show_terms'),
            'show_sku' => $bool('show_sku'),
            // باركود رقم الفاتورة: يختاره التاجر، ومخفي افتراضيًا في الإيصال الحراري (TAS-3701)
            'show_barcode' => filter_var($o['show_barcode'] ?? ! self::isThermal($format), FILTER_VALIDATE_BOOL),
            'font' => isset(self::FONTS[$o['font'] ?? '']) ? $o['font'] : 'md',
            'qr_size' => isset(self::QR_SIZES[$o['qr_size'] ?? '']) ? $o['qr_size'] : 'lg',
            'closing' => mb_substr(trim((string) ($o['closing'] ?? '')), 0, 300) ?: null,
            'note' => mb_substr(trim((string) ($o['note'] ?? '')), 0, 500) ?: null,
            'order' => self::order($o['order'] ?? [], $format),
            // رمز عرض الفاتورة مخفي افتراضيًا لغير المسجل في الضريبة (يضيفه من القالب)، ورمز الهيئة يُطبع للضريبية دائمًا (shows)
            'hide' => self::hidden($o['hide'] ?? ['qr'], $format),
            'header' => isset(self::HEADERS[$o['header'] ?? '']) ? $o['header'] : array_key_first(self::HEADERS),
            'swap' => $format === 'a4' ? array_values(array_intersect(self::SWAPPABLE, is_string($o['swap'] ?? null) ? explode(',', $o['swap']) : (array) ($o['swap'] ?? []))) : [],
        ] + self::banner($o, $format) + ($format === 'a4' ? Letterhead::options($o) : []);
    }

    /** خيارات لافتة الإيصال بعد التحقق (الحراري فقط، وفي A4 فارغة) */
    public static function banner(array $o, string $format): array
    {
        $thermal = self::isThermal($format);
        $out = [];
        foreach (self::BANNER_TEXTS as $k => $max) {
            $out[$k] = $thermal ? (mb_substr(trim(str_replace("\r\n", "\n", (string) ($o[$k] ?? ''))), 0, $max) ?: null) : null;
        }
        $pick = fn (array $opts, string $k) => isset($opts[$o[$k] ?? '']) ? $o[$k] : array_key_first($opts);

        return $out + [
            'banner_size' => $pick(self::BANNER_SIZES, 'banner_size'),
            'banner_frame' => $pick(self::BANNER_FRAMES, 'banner_frame'),
            'banner_place' => $pick(self::BANNER_PLACES, 'banner_place'),
            // الرمز الترويجي (TAS-3701): الرابط الحر http/https فقط
            'promo_target' => $thermal ? $pick(self::PROMO_TARGETS, 'promo_target') : 'none',
            'promo_url' => $thermal && preg_match('#^https?://[^\s]+$#i', $url = trim((string) ($o['promo_url'] ?? ''))) ? mb_substr($url, 0, 300) : null,
            'promo_text' => $thermal ? (mb_substr(trim((string) ($o['promo_text'] ?? '')), 0, 120) ?: null) : null,
        ];
    }

    /**
     * الرمز الترويجي في الإيصال الحراري (TAS-3701): رمز QR يختاره التاجر مع نص قصير، منفصل عن رمز هيئة الزكاة.
     * loyalty = صفحة تسجيل العميل وبطاقة الولاء لصندوق الفاتورة، وstore = المتجر الإلكتروني، وmenu = منيو فرع الفاتورة، وurl = رابط يكتبه التاجر.
     */
    public const PROMO_TARGETS = ['none' => 'بلا رمز', 'loyalty' => 'الانضمام لبطاقة الولاء', 'store' => 'المتجر الإلكتروني', 'menu' => 'المنيو الإلكتروني', 'url' => 'رابط آخر'];

    /** النص الافتراضي تحت الرمز لكل وجهة حين يتركه التاجر فارغًا */
    public const PROMO_HINTS = ['loyalty' => 'امسح الرمز وانضم لبطاقة الولاء', 'store' => 'امسح الرمز وتسوّق من متجرنا الإلكتروني', 'menu' => 'امسح الرمز لتصفح المنيو', 'url' => 'امسح الرمز'];

    /** رابط الرمز الترويجي للفاتورة، وnull = لا يُطبع (بلا وجهة، أو وجهة غير متاحة للمنشأة) */
    public static function promoUrl(array $tpl, ?Invoice $invoice): ?string
    {
        if (! $invoice) {
            return null;
        }
        $est = $invoice->establishment;

        return match ($tpl['promo_target'] ?? 'none') {
            'loyalty' => ($reg = $invoice->cashRegister ?? CashRegister::whereIn('branch_id', Branch::where('establishment_id', $est?->id)->select('id'))->where('is_active', true)->orderBy('id')->first())
                ? CustomerJoinController::shortUrl($reg) : null,
            'store' => ($store = OnlineStore::where('establishment_id', $est?->id)->where('is_active', true)->orderBy('id')->first()) ? $store->url() : null,
            'menu' => ($branch = $invoice->branch?->exists ? $invoice->branch : Branch::where('establishment_id', $est?->id)->where('is_active', true)->orderBy('id')->first()) ? $branch->menuUrl() : null,
            'url' => $tpl['promo_url'] ?? null,
            default => null,
        };
    }

    /** في اللافتة نص يُطبع */
    public static function hasBanner(array $o): bool
    {
        return collect(self::BANNER_TEXTS)->keys()->contains(fn ($k) => filled($o[$k] ?? null));
    }

    /** قوالب المنشأة مع القياسي أولًا لكل نوع: [format => [['key', 'name', 'options', 'model'], …]] */
    public static function catalog(Establishment $est, string $doc = self::INVOICE): array
    {
        $custom = PrintTemplate::where(['establishment_id' => $est->id, 'document' => $doc])->withCount('registers')->orderBy('name')->get()->groupBy('format');

        return collect(self::formatsOf($doc))->map(fn ($label, $f) => collect([[
            'key' => self::STANDARD, 'name' => __('القياسي'), 'options' => self::standard($est, (string) $f, $doc), 'model' => null,
        ]])->merge(($custom[$f] ?? collect())->map(fn (PrintTemplate $t) => [
            'key' => $t->public_id, 'name' => $t->name, 'options' => self::normalize($t->options ?? [], (string) $f), 'model' => $t,
        ]))->all())->all();
    }

    /** القالب الافتراضي للمنشأة لنوع (مفتاحه، أو القياسي) */
    public static function defaultKey(?Establishment $est, string $format, string $doc = self::INVOICE): string
    {
        $s = $est?->settings['invoice'] ?? [];

        return ($doc === self::INVOICE ? $s['defaults'][$format] ?? null : $s['doc_defaults'][$doc][$format] ?? null) ?? self::STANDARD;
    }

    /** القالب الذي تُطبع به فاتورة بنوع معيّن: ['key', 'name', 'options'] */
    public static function resolve(?Establishment $est, string $format, ?CashRegister $register = null, ?string $key = null, string $doc = self::INVOICE): array
    {
        $find = fn (?string $k) => $k && $k !== self::STANDARD && $est
            ? PrintTemplate::where(['establishment_id' => $est->id, 'document' => $doc, 'format' => $format, 'public_id' => $k])->first() : null;

        $tpl = $find($key);
        if (! $tpl && $key !== self::STANDARD) {
            $own = $doc === self::INVOICE && $register?->print_template_id ? $register->printTemplate : null;
            $tpl = $own && $own->format === $format ? $own : $find(self::defaultKey($est, $format, $doc));
        }

        return $tpl
            ? ['key' => $tpl->public_id, 'name' => $tpl->name, 'options' => self::normalize($tpl->options ?? [], $format)]
            : ['key' => self::STANDARD, 'name' => __('القياسي'), 'options' => self::standard($est, $format, $doc)];
    }

    /**
     * ما يطبعه partials/print-brand في مستند غير الفاتورة: خيارات قالبه (?tpl، و?preview للمالك في المعاينة الحية)،
     * والشعار ورسالة التذييل من إعدادات المنشأة. يُحسب مرة لكل طلب.
     *
     * @return array{options: array, logo: ?string, footer: ?string}
     */
    public static function forDocument(?Establishment $est, string $doc, string $format): array
    {
        $request = request();
        $memo = 'print-doc.'.$doc.'.'.$format;
        if ($request->attributes->has($memo)) {
            return $request->attributes->get($memo);
        }
        $key = is_string($request->query('tpl')) ? $request->query('tpl') : null;
        $options = self::resolve($est, $format, null, $key, $doc)['options'];
        $preview = $request->query('preview');
        if (is_array($preview) && $request->user()?->isOwner() && $request->user()->establishment_id === $est?->id) {
            $options = self::normalize($preview + $options, $format);
        }
        $terms = InvoiceTerms::for($est);
        $out = ['options' => $options, 'logo' => $terms['logo'], 'footer' => $terms['footer']];
        $request->attributes->set($memo, $out);

        return $out;
    }

    /**
     * يطبّق خيارات القالب على بيانات الطباعة (InvoiceView::data): الشعار والتذييل والرسالة الختامية والشروط،
     * و$tpl للقوالب (show_sku وshow_barcode وfont).
     */
    public static function apply(array $data, string $format, array $options): array
    {
        $t = $data['terms'];
        $t['logo_place'][$format] = $options['logo_place'];
        $t['logo_size'][$format] = $options['logo_size'];
        $t['footer_place'][$format] = $options['footer_place'];
        if ($options['closing']) {
            $t['closing'] = $options['closing'];
        }
        if (self::isThermal($format)) {
            $t['thermal'] = $options['show_terms'];
        } elseif (! $options['show_terms']) {
            $t['terms'] = [];
        }

        return ['terms' => $t, 'tpl' => $options + ['scale' => self::FONT_SCALE[$options['font']]]] + $data;
    }

    /** أنواع الطباعة مع أسماء القوالب لقائمة اختيار (للأجهزة) */
    public static function choices(array $catalog, string $format): Collection
    {
        return collect($catalog[$format] ?? [])->mapWithKeys(fn ($t) => [$t['key'] => $t['name']]);
    }
}
