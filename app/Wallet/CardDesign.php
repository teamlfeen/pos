<?php

namespace App\Wallet;

use App\Models\Establishment;
use App\Support\CustomTheme;
use App\Support\LogoBackground;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * تصميم بطاقة العميل (الولاء) في Apple Wallet وGoogle Wallet وصفحتها العامة /w/{serial} (TAS-2874):
 * قالب ألوان (من هوية المتجر أو جاهز أو مخصص)، وشعار خاص بالبطاقة، والشريط (نقش أو صورة أو بلا)،
 * والحقول الظاهرة، ونصا العنوان والتذييل. يُحفظ في establishment.settings.loyalty.card.
 * TAS-2966: الخلفية (لون أو تدرج أو صورة)، ومكان الشعار وحجمه، واسم العلامة، والخط، ومكان كل حقل وتسميته بالعربية والإنجليزية،
 * ونص الشريط، ونوع الرمز ونصه، وروابط التواصل على ظهر البطاقة.
 */
class CardDesign
{
    /** القوالب الجاهزة: الخلفية والنص والتسميات. brand = ألوان هوية المتجر، وcustom = ألوان يختارها التاجر */
    public const TEMPLATES = [
        'brand' => ['name' => 'هوية المتجر'],
        'midnight' => ['name' => 'أسود كلاسيكي', 'bg' => '#09090b', 'fg' => '#ffffff', 'label' => '#a1a1aa'],
        'gold' => ['name' => 'ذهبي', 'bg' => '#1c1917', 'fg' => '#fef3c7', 'label' => '#d4a017'],
        'emerald' => ['name' => 'زمردي', 'bg' => '#064e3b', 'fg' => '#ffffff', 'label' => '#6ee7b7'],
        'navy' => ['name' => 'أزرق ليلي', 'bg' => '#172554', 'fg' => '#ffffff', 'label' => '#93c5fd'],
        'plum' => ['name' => 'برقوقي', 'bg' => '#4a044e', 'fg' => '#ffffff', 'label' => '#f0abfc'],
        'sand' => ['name' => 'رملي فاتح', 'bg' => '#f5efe3', 'fg' => '#1c1917', 'label' => '#8a6a1f'],
        'pearl' => ['name' => 'أبيض لؤلؤي', 'bg' => '#ffffff', 'fg' => '#09090b', 'label' => '#71717a'],
        'custom' => ['name' => 'ألوان مخصصة'],
    ];

    /** الحقول الظاهرة على البطاقة، وتسميتها الافتراضية */
    public const FIELDS = [
        'points' => 'النقاط',
        'value' => 'قيمة النقاط',
        'tier' => 'المستوى',
        'balance' => 'الرصيد',
        'name' => 'اسم العميل',
        'code' => 'رقم العميل',
        // مركز خدمة العميل (TAS-3364)
        'order' => 'آخر طلب وحالته',
        'cards' => 'رصيد بطاقات الهدية والقسائم',
        // الكاش باك (TAS-3373): يظهر متى فعّله المتجر
        'cashback' => 'الكاش باك',
        // بطاقة الزيارات (TAS-3407): «3 من 10» لأول بطاقة زيارات فعّالة، ومكافآت الصنف المجاني المعلّقة
        'visits' => 'بطاقة الزيارات',
    ];

    /** التسمية الافتراضية لكل حقل على البطاقة نفسها */
    public const FIELD_LABELS = ['points' => 'النقاط', 'value' => 'قيمة النقاط', 'tier' => 'المستوى', 'balance' => 'رصيدك', 'name' => 'العميل', 'code' => 'رقم العميل', 'order' => 'طلبك', 'cards' => 'بطاقات الرصيد', 'cashback' => 'كاش باك', 'visits' => 'الزيارات'];

    /** أماكن الحقول (TAS-2966): الرأس بجانب الاسم، والرئيسي بخط كبير على الشريط، والحقول تحته، وخلف البطاقة */
    public const PLACES = ['header' => 'رأس البطاقة', 'primary' => 'الحقل الرئيسي', 'secondary' => 'الحقول الثانوية', 'back' => 'خلف البطاقة'];

    /** أقصى عدد في كل مكان (حدود Apple Wallet)، والزائد ينتقل إلى المكان التالي */
    public const PLACE_LIMITS = ['header' => 2, 'primary' => 1, 'secondary' => 4];

    public const STRIPS = ['pattern' => 'نقش من لون البطاقة', 'image' => 'صورة', 'none' => 'بلا شريط'];

    public const BACKGROUNDS = ['solid' => 'لون واحد', 'gradient' => 'تدرج', 'image' => 'صورة'];

    public const LOGO_PLACES = ['start' => 'في البداية', 'center' => 'في الوسط', 'end' => 'في النهاية'];

    public const LOGO_SIZES = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير'];

    // Code 39 لأجهزة المسح التي لا تقرأ غيره (TAS-3368): في Apple من iOS 27 وقبله Code 128 بديلًا
    public const BARCODES = ['qr' => 'رمز QR', 'code128' => 'باركود', 'code39' => 'باركود Code 39', 'none' => 'بلا رمز'];

    public const BARCODE_TEXTS = ['code' => 'رقم العميل', 'custom' => 'نص من اختيارك', 'none' => 'بلا نص'];

    /** روابط وأرقام التواصل على ظهر البطاقة: [التسمية، نوع الحقل] */
    public const CONTACTS = [
        'website' => ['الموقع الإلكتروني', 'url'], 'phone' => ['الهاتف', 'tel'], 'whatsapp' => ['واتساب', 'tel'], 'email' => ['البريد الإلكتروني', 'email'],
        'instagram' => ['إنستغرام', 'text'], 'x' => ['إكس (تويتر)', 'text'], 'tiktok' => ['تيك توك', 'text'], 'snapchat' => ['سناب شات', 'text'], 'address' => ['العنوان', 'text'],
    ];

    private const DEFAULT_FIELDS = ['points', 'order', 'value', 'tier', 'cards', 'cashback', 'visits', 'name', 'code'];

    /** إصدار قائمة الحقول: التصميم المحفوظ قبل TAS-3364 (بلا fields_v) تُضاف إليه حقول الطلب وبطاقات الرصيد مرة واحدة */
    public const FIELDS_VERSION = 4;

    /**
     * التصميم المحفوظ بعد التطبيع.
     *
     * @return array{template: string, bg: ?string, fg: ?string, label: ?string, logo: ?string, strip: string, strip_image: ?string,
     *     fields: list<string>, title: ?string, footer: ?string, bg_style: string, bg2: ?string, bg_image: ?string, title_color: ?string,
     *     logo_place: string, logo_size: string, brand: bool, brand_text: ?string, font: string, strip_text: ?string,
     *     places: array<string, string>, labels: array<string, array{ar: ?string, en: ?string}>, barcode: string, barcode_text: string,
     *     barcode_custom: ?string, contacts: array<string, ?string>}
     */
    public static function for(Establishment $est): array
    {
        $d = self::normalize($est->settings['loyalty']['card'] ?? []);
        // «بحسب النشاط»: رسم نشاط فرع هوية البطاقة أو المنشأة (كوب للمقهى، وسيارة للمغسلة…)
        // وختم التاجر المرفوع (TAS-3946): img:<المكتمل>|<غير المكتمل أو فارغ>
        $d['stamp_shape'] = match ($d['stamp']) {
            'auto' => 'art:'.StampArt::forEstablishment($est, $d['branch']),
            'image' => 'img:'.$d['stamp_on'].'|'.($d['stamp_off'] ?? ''),
            default => $d['stamp'],
        };

        return $d;
    }

    /** تطبيع أي مدخل: قالب معروف، وألوان سداسية، وحقول من القائمة فقط بترتيبها، ونصوص مقصوصة، والصورة غير الموجودة تُهمل */
    public static function normalize(array $d): array
    {
        $hex = fn ($v) => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : null;
        $text = fn ($v, int $max) => is_string($v) && trim($v) !== '' ? Str::limit(trim(preg_replace('/\s+/u', ' ', $v)), $max, '') : null;
        $file = fn ($v) => is_string($v) && $v !== '' && Storage::disk('local')->exists($v) ? $v : null;
        $pick = fn (array $list, $v, string $def) => is_string($v) && isset($list[$v]) ? $v : $def;
        $template = isset(self::TEMPLATES[$d['template'] ?? null]) ? $d['template'] : 'brand';
        // الحقول بترتيب التاجر، بلا تكرار ولا مفاتيح غريبة
        $fields = array_key_exists('fields', $d) && is_array($d['fields'])
            ? array_values(array_unique(array_filter($d['fields'], fn ($f) => is_string($f) && isset(self::FIELDS[$f])))) : self::DEFAULT_FIELDS;
        if (array_key_exists('fields', $d) && (int) ($d['fields_v'] ?? 1) < self::FIELDS_VERSION) {
            if ((int) ($d['fields_v'] ?? 1) < 2) {
                $fields = array_values(array_unique([...array_slice(array_diff($fields, ['order']), 0, 1), 'order', ...array_slice(array_values(array_diff($fields, ['order'])), 1), 'cards']));
            }
            if ((int) ($d['fields_v'] ?? 1) < 3) {
                $fields = array_values(array_unique([...$fields, 'cashback'])); // الإصدار 3: الكاش باك (TAS-3373)
            }
            $fields = array_values(array_unique([...$fields, 'visits'])); // الإصدار 4: بطاقة الزيارات (TAS-3407)
        }
        $stripImage = $file($d['strip_image'] ?? null);
        $strip = $pick(self::STRIPS, $d['strip'] ?? null, 'pattern');
        $bgImage = $file($d['bg_image'] ?? null);
        $bgStyle = $pick(self::BACKGROUNDS, $d['bg_style'] ?? null, 'solid');
        // المكان الافتراضي كما كان قبل TAS-2966: النقاط رئيسية، أو رقم العميل إن لم تظهر النقاط، والباقي تحتها
        $places = [];
        foreach (array_keys(self::FIELDS) as $f) {
            $places[$f] = $pick(self::PLACES, $d['places'][$f] ?? null,
                $f === 'points' || ($f === 'code' && ! in_array('points', $fields, true)) ? 'primary' : ($f === 'order' ? 'header' : 'secondary'));
        }
        $labels = [];
        foreach (array_keys(self::FIELDS) as $f) {
            $l = ['ar' => $text($d['labels'][$f]['ar'] ?? null, 24), 'en' => $text($d['labels'][$f]['en'] ?? null, 24)];
            if ($l['ar'] || $l['en']) {
                $labels[$f] = $l;
            }
        }
        $contacts = [];
        foreach (self::CONTACTS as $k => [, $type]) {
            $v = $text($d['contacts'][$k] ?? null, $k === 'address' ? 160 : 120);
            $contacts[$k] = match (true) {
                $v === null => null,
                $type === 'url' => preg_match('~^https?://~i', $v) ? $v : 'https://'.ltrim($v, '/'),
                $type === 'tel' => preg_replace('/[^\d+]/', '', $v) ?: null,
                $type === 'email' => filter_var($v, FILTER_VALIDATE_EMAIL) ? $v : null,
                $k === 'address' => $v,
                default => ltrim(preg_replace('~^https?://[^/]+/~i', '', $v), '@/') ?: null,
            };
        }

        return [
            'template' => $template,
            'bg' => $hex($d['bg'] ?? null), 'fg' => $hex($d['fg'] ?? null), 'label' => $hex($d['label'] ?? null),
            'logo' => $file($d['logo'] ?? null),
            // الصورة المحذوفة تُرجع النقش
            'strip' => $strip === 'image' && ! $stripImage ? 'pattern' : $strip,
            'strip_image' => $stripImage,
            'fields' => $fields,
            'fields_v' => self::FIELDS_VERSION,
            // روابط الخدمة خلف البطاقة (تتبّع الطلب، وطلباتي، والفاتورة، وبطاقات الرصيد) وإشعار شاشة القفل عند تغيّر الطلب (TAS-3364)
            'links' => (bool) ($d['links'] ?? true),
            'notify' => (bool) ($d['notify'] ?? true),
            // عرض «أضف بطاقتك إلى المحفظة» للعميل في حسابه بالمتجر والفاتورة وصفحة الدفع
            'offer' => (bool) ($d['offer'] ?? true),
            'title' => $text($d['title'] ?? null, 40),
            'footer' => $text($d['footer'] ?? null, 160),
            'bg_style' => $bgStyle === 'image' && ! $bgImage ? 'solid' : $bgStyle,
            'bg2' => $hex($d['bg2'] ?? null),
            'bg_image' => $bgImage,
            'title_color' => $hex($d['title_color'] ?? null),
            'logo_place' => $pick(self::LOGO_PLACES, $d['logo_place'] ?? null, 'end'),
            'logo_size' => $pick(self::LOGO_SIZES, $d['logo_size'] ?? null, 'md'),
            'brand' => (bool) ($d['brand'] ?? true),
            'brand_text' => $text($d['brand_text'] ?? null, 40),
            // هوية فرع للبطاقة (TAS-2971): اسمه وشعاره بدل المنشأة، وnull = المنشأة
            'branch' => isset($d['branch']) && (int) $d['branch'] > 0 ? (int) $d['branch'] : null,
            'font' => $pick(CustomTheme::FONTS, $d['font'] ?? null, 'cairo'),
            'strip_text' => $text($d['strip_text'] ?? null, 40),
            // شكل الختم في بطاقة الأختام (TAS-3805)، والافتراضي رسم النشاط (TAS-3944)
            'stamp' => ($stamp = $pick(Stamps::SHAPES, $d['stamp'] ?? null, 'auto')) === 'image' && ! $file($d['stamp_on'] ?? null) ? 'auto' : $stamp,
            // صورتا الختم من التاجر (TAS-3946): المكتمل، وغير المكتمل (بلاها يظهر المكتمل باهتًا)
            'stamp_on' => $file($d['stamp_on'] ?? null),
            'stamp_off' => $file($d['stamp_off'] ?? null),
            // لوحة بيضاء خلف الشعار الملوّن على البطاقة الداكنة (TAS-3946): true = عند الحاجة، وfalse = الشعار كما هو بلا خلفية
            'logo_plate' => (bool) ($d['logo_plate'] ?? true),
            'places' => $places,
            'labels' => $labels,
            'barcode' => $pick(self::BARCODES, $d['barcode'] ?? null, 'qr'),
            'barcode_text' => $pick(self::BARCODE_TEXTS, $d['barcode_text'] ?? null, 'code'),
            'barcode_custom' => $text($d['barcode_custom'] ?? null, 40),
            'contacts' => $contacts,
        ];
    }

    /**
     * تصميم بطاقة الموظف (TAS-3946) في establishment.settings.loyalty.staff_card: يتبع تصميم بطاقة العميل (follow)،
     * أو قالب وألوان وشعار مستقلة لها. والشعار الخاص بلا رفع = شعار بطاقة العميل أو المنشأة.
     *
     * @return array{follow: bool, template: string, bg: ?string, fg: ?string, label: ?string, logo: ?string, logo_plate: bool}
     */
    public static function staff(Establishment $est): array
    {
        return self::normalizeStaff($est->settings['loyalty']['staff_card'] ?? []);
    }

    public static function normalizeStaff(array $d): array
    {
        $hex = fn ($v) => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : null;
        $logo = is_string($d['logo'] ?? null) && $d['logo'] !== '' && Storage::disk('local')->exists($d['logo']) ? $d['logo'] : null;

        return [
            'follow' => (bool) ($d['follow'] ?? true),
            'template' => isset(self::TEMPLATES[$d['template'] ?? null]) ? $d['template'] : 'brand',
            'bg' => $hex($d['bg'] ?? null), 'fg' => $hex($d['fg'] ?? null), 'label' => $hex($d['label'] ?? null),
            'logo' => $logo,
            'logo_plate' => (bool) ($d['logo_plate'] ?? true),
        ];
    }

    /** ألوان بطاقة الموظف: ألوان بطاقة العميل إن كانت تتبعها، وإلا قالبها المستقل بقواعد colors() نفسها */
    public static function staffColors(Establishment $est, ?array $staff = null): array
    {
        $s = $staff ?? self::staff($est);

        return $s['follow'] ? self::colors($est) : self::colors($est, ['template' => $s['template'], 'bg' => $s['bg'], 'fg' => $s['fg'], 'label' => $s['label']]);
    }

    /** تسمية الحقل بلغة العرض:تسمية التاجر بهذه اللغة، ثم العربية في الواجهة العربية، ثم الافتراضية */
    public static function label(array $d, string $field, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $own = $d['labels'][$field] ?? [];

        return ($locale === 'en' ? $own['en'] ?? null : $own['ar'] ?? null) ?? __(self::FIELD_LABELS[$field]);
    }

    /**
     * حقول البطاقة بقيمها في أماكنها، للمنصات الثلاث (Apple وGoogle والصفحة): الظاهر فقط بترتيب التاجر،
     * والقيمة الفارغة تُهمل، والزائد عن حد المكان ينتقل إلى التالي (الرأس والرئيسي إلى الحقول، والحقول إلى الخلف).
     *
     * @param  array  $v  القيم: points, value, tier, balance, name, code, order, cards (null = لا تظهر)
     * @return array<string, list<array{field: string, label: string, value: int|float|string, type: string}>>
     */
    public static function entries(array $d, array $v): array
    {
        $out = ['header' => [], 'primary' => [], 'secondary' => [], 'back' => []];
        $types = ['points' => 'int', 'value' => 'money', 'balance' => 'money', 'tier' => 'text', 'name' => 'text', 'code' => 'text', 'order' => 'text', 'cards' => 'money', 'cashback' => 'money', 'visits' => 'text'];
        foreach ($d['fields'] as $f) {
            if (($v[$f] ?? null) === null || $v[$f] === '') {
                continue;
            }
            $place = $d['places'][$f] ?? 'secondary';
            while (isset(self::PLACE_LIMITS[$place]) && count($out[$place]) >= self::PLACE_LIMITS[$place]) {
                $place = $place === 'secondary' ? 'back' : 'secondary';
            }
            $out[$place][] = ['field' => $f, 'label' => self::label($d, $f), 'value' => $v[$f], 'type' => $types[$f]];
        }

        return $out;
    }

    /**
     * روابط التواصل الجاهزة للعرض: [key, label, value (النص الظاهر), url (null للعنوان)]
     *
     * @return list<array{key: string, label: string, value: string, url: ?string}>
     */
    public static function contactLinks(array $d): array
    {
        $out = [];
        foreach (self::CONTACTS as $k => [$label]) {
            $v = $d['contacts'][$k] ?? null;
            if (! $v) {
                continue;
            }
            $url = match ($k) {
                'website' => $v, 'phone' => 'tel:'.$v, 'whatsapp' => 'https://wa.me/'.ltrim($v, '+'), 'email' => 'mailto:'.$v,
                'instagram' => 'https://instagram.com/'.$v, 'x' => 'https://x.com/'.$v, 'tiktok' => 'https://www.tiktok.com/@'.$v,
                'snapchat' => 'https://www.snapchat.com/add/'.$v, default => null,
            };
            $shown = match ($k) {
                'website' => preg_replace('~^https?://(www\.)?~i', '', rtrim($v, '/')), 'instagram', 'x', 'tiktok', 'snapchat' => '@'.$v, default => $v,
            };
            $out[] = ['key' => $k, 'label' => __($label), 'value' => $shown, 'url' => $url];
        }

        return $out;
    }

    /** هل يُكتب الرقم بباركود Code 39: حروف لاتينية كبيرة وأرقام و- . $ / + % والمسافة */
    public static function code39Ok(string $code): bool
    {
        return (bool) preg_match('~^[0-9A-Z .$/+%-]{1,40}$~', $code);
    }

    /** نص تحت الرمز: رقم العميل، أو نص التاجر، أو لا شيء */
    public static function barcodeText(array $d, string $code): ?string
    {
        return match ($d['barcode_text']) {
            'none' => null, 'custom' => $d['barcode_custom'] ?? $code, default => $code,
        };
    }

    /** اللون الثاني للتدرج: المختار، أو لون البطاقة أغمق */
    public static function gradientEnd(array $d, array $colors): string
    {
        return $d['bg2'] ?? CustomTheme::mix($colors['bg'], '#000000', 0.35);
    }

    /**
     * ألوان البطاقة: القالب الجاهز كما هو، والمخصص بنص يُختار تلقائيًا (أبيض أو أسود الأعلى تباينًا) إن لم يُقرأ،
     * وتسميات تبقى مقروءة (3:1)، وهوية المتجر كما في TAS-2864.
     *
     * @return array{bg: string, fg: string, label: string}
     */
    public static function colors(Establishment $est, ?array $design = null): array
    {
        $d = $design ?? self::for($est);
        if ($d['template'] === 'brand') {
            return self::brandColors($est);
        }
        if ($d['template'] !== 'custom') {
            return array_intersect_key(self::TEMPLATES[$d['template']], array_flip(['bg', 'fg', 'label']));
        }
        $bg = $d['bg'] ?? '#09090b';
        $fg = $d['fg'] && CustomTheme::contrast($d['fg'], $bg) >= 4.5 ? $d['fg'] : self::onBest($bg);
        $label = $d['label'] && CustomTheme::contrast($d['label'], $bg) >= 3 ? $d['label'] : CustomTheme::mix($fg, $bg, 0.35);

        return ['bg' => $bg, 'fg' => $fg, 'label' => $label];
    }

    /** ألوان هوية المتجر: الأساسي إن كان داكنًا يُقرأ عليه الأبيض وإلا الأسود، والتسميات بالثانوي إن كان مقروءًا */
    public static function brandColors(Establishment $est): array
    {
        $r = CustomTheme::resolve(CustomTheme::settingsFor($est, 'store')['light'], 'light');
        $bg = CustomTheme::contrast($r['primary'], '#ffffff') >= 4.5 ? $r['primary'] : '#09090b';
        // بلا هوية ألوان للمتجر: لون الشعار الغالب إن كان داكنًا يُقرأ عليه الأبيض (TAS-3805)، وإلا الأسود
        if ($r['primary'] === CustomTheme::DEFAULTS['light']['primary'] && ($logo = $est->settings['invoice']['logo'] ?? null) && Storage::disk('local')->exists($logo)) {
            $bg = Cache::rememberForever('card-logo-bg:'.md5($logo), fn () => collect(LogoBackground::palette(Storage::disk('local')->get($logo)))
                ->first(fn ($c) => CustomTheme::contrast($c, '#ffffff') >= 4.5)) ?? $bg;
        }
        // بلا هوية مخصصة تبقى التسميات رمادية كما كانت
        $label = $r['secondary'] !== CustomTheme::DEFAULTS['light']['secondary'] && CustomTheme::contrast($r['secondary'], $bg) >= 3 ? $r['secondary'] : ($bg === '#09090b' ? '#a1a1aa' : CustomTheme::mix($bg, '#ffffff', 0.62));

        return ['bg' => $bg, 'fg' => '#ffffff', 'label' => $label];
    }

    /** ألوان كل القوالب للمعاينة الحية @return array<string, array{bg: string, fg: string, label: string}> */
    public static function palettes(Establishment $est): array
    {
        return collect(self::TEMPLATES)->except('custom')->map(fn ($t, $k) => $k === 'brand' ? self::brandColors($est) : array_intersect_key($t, array_flip(['bg', 'fg', 'label'])))->all();
    }

    /** تنبيهات قراءة الألوان المخصصة قبل الحفظ */
    public static function warnings(array $d): array
    {
        if ($d['template'] !== 'custom' || ! $d['bg']) {
            return [];
        }
        $w = [];
        if ($d['fg'] && CustomTheme::contrast($d['fg'], $d['bg']) < 4.5) {
            $w[] = __('لون النص غير مقروء على الخلفية، فاستُخدم بدله لون تلقائي.');
        }
        if ($d['label'] && CustomTheme::contrast($d['label'], $d['bg']) < 3) {
            $w[] = __('لون التسميات غير مقروء على الخلفية، فاستُخدم بدله لون تلقائي.');
        }

        return $w;
    }

    public static function onBest(string $bg): string
    {
        return CustomTheme::contrast('#ffffff', $bg) >= CustomTheme::contrast('#09090b', $bg) ? '#ffffff' : '#09090b';
    }

    /** الشعار أحادي اللون (يظهر أبيض بلا مربع على الخلفية الداكنة) */
    public static function logoIsMono(string $path): bool
    {
        return Cache::rememberForever('logo-mono:'.md5($path), fn () => LogoBackground::isMonochrome(Storage::disk('local')->get($path)));
    }

    /** يحفظ صورة مرفوعة بصيغة PNG بعد تصغيرها: الشعار داخل 660 بكسل والختم داخل 300، والشريط مقصوص إلى 1125×432 (نسبة شريط Apple)، والخلفية إلى 1012×638 (نسبة البطاقة) */
    public static function storeImage(Establishment $est, UploadedFile $file, string $kind): ?string
    {
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $src) {
            return null;
        }
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        if ($kind === 'strip' || $kind === 'bg') {
            [$w, $h] = $kind === 'strip' ? [1125, 432] : [1012, 638];
            $scale = max($w / $sw, $h / $sh);
            [$cw, $ch] = [(int) round($w / $scale), (int) round($h / $scale)];
            $out = imagecreatetruecolor($w, $h);
            imagecopyresampled($out, $src, 0, 0, intdiv($sw - $cw, 2), intdiv($sh - $ch, 2), $w, $h, $cw, $ch);
        } else {
            // صورة الختم (TAS-3946) داخل 300 بكسل تكفي خانة الختم
            $scale = min(1, ($kind === 'stamp' ? 300 : 660) / max($sw, $sh));
            [$w, $h] = [max(1, (int) round($sw * $scale)), max(1, (int) round($sh * $scale))];
            $out = imagecreatetruecolor($w, $h);
            imagesavealpha($out, true);
            imagealphablending($out, false);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
            imagecopyresampled($out, $src, 0, 0, 0, 0, $w, $h, $sw, $sh);
        }
        ob_start();
        imagepng($out, null, 9);
        $path = "wallet-cards/{$est->id}/{$kind}-".Str::random(12).'.png';
        Storage::disk('local')->put($path, (string) ob_get_clean());

        return $path;
    }

    /** صورة مصغرة بصيغة data URI لمعاينة الصفحة */
    public static function dataUri(?string $path): ?string
    {
        return $path && Storage::disk('local')->exists($path) ? 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($path)) : null;
    }
}
