<?php

namespace App\Support;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\PrintTemplate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * قوالب ملصقات الباركود: تُحفظ في print_templates بالمستند label والنوع lbl، وخياراتها المقاس وترتيب العناصر وظهورها
 * واسم العلامة التجارية ونسخة الشعار. «القياسي» قالب النظام (شكل الملصق القديم).
 * الترتيب عند الطباعة: القالب المختار في الشاشة ← قالب الجهاز (cash_registers.label_template_id) ← افتراضي المنشأة (settings.labels.default) ← القياسي.
 */
class LabelTemplates
{
    public const DOCUMENT = 'label';

    public const FORMAT = 'lbl';

    public const STANDARD = 'standard';

    /** [الاسم، العرض مم، الارتفاع مم، أعمدة A4 أو null للرول] */
    public const SIZES = [
        '50x25' => ['رول 50×25 مم', 50, 25, null],
        '40x30' => ['رول 40×30 مم', 40, 30, null],
        '38x25' => ['رول 38×25 مم', 38, 25, null],
        '58x40' => ['رول 58×40 مم', 58, 40, null],
        'a4-24' => ['A4 — 24 ملصق (70×37)', 70, 37, 3],
        'a4-40' => ['A4 — 40 ملصق (52×29.7)', 52.5, 29.7, 4],
        'custom' => ['رول بمقاس مخصص', 50, 30, null],
    ];

    /** عناصر الملصق بترتيبها الافتراضي. الشعار والاسم المتجاوران يُطبعان في سطر واحد، وكذلك السعر والرمز */
    public const ELEMENTS = [
        'logo' => 'الشعار',
        'brand' => 'اسم العلامة التجارية',
        'name' => 'اسم الصنف',
        'variant' => 'المتغير',
        'barcode' => 'الباركود',
        'price' => 'السعر',
        'sku' => 'رمز الصنف',
        'batch' => 'الدفعة والصلاحية',
    ];

    /** العناصر التي يتجاور زوجها في سطر واحد */
    public const PAIRS = [['logo', 'brand'], ['price', 'sku']];

    public const LOGO_STYLES = ['mono' => 'أسود فقط (للطابعة الحرارية)', 'original' => 'بألوانه الأصلية'];

    public const FONTS = ['sm' => 'صغير', 'md' => 'عادي', 'lg' => 'كبير'];

    public const FONT_SCALE = ['sm' => 0.88, 'md' => 1.0, 'lg' => 1.15];

    public const ALIGNS = ['center' => 'في الوسط', 'start' => 'من البداية'];

    /** محاذاة كل عنصر وحده (TAS-3150)، بالاتجاه الفعلي على الملصق. العنصر بلا اختيار يتبع المحاذاة العامة كما كان */
    public const ELEMENT_ALIGNS = ['right' => 'يمين', 'center' => 'وسط', 'left' => 'يسار'];

    /** خيارات القالب القياسي: شكل الملصق قبل القوالب (الاسم والمتغير والباركود والسعر والدفعة) */
    public static function standard(): array
    {
        return self::normalize(['size' => '50x25', 'hide' => ['logo', 'brand', 'sku']]);
    }

    /** خيارات قالب جديد: من القياسي مع الشعار واسم العلامة التجارية */
    public static function fresh(): array
    {
        return self::normalize(['size' => '50x25', 'hide' => ['sku']]);
    }

    public static function normalize(array $o): array
    {
        $size = isset(self::SIZES[$o['size'] ?? null]) ? $o['size'] : '50x25';
        $keys = array_keys(self::ELEMENTS);
        $order = array_values(array_unique(array_intersect(self::list($o['order'] ?? []), $keys)));

        return [
            'size' => $size,
            'width' => $size === 'custom' ? self::clamp($o['width'] ?? 50, 20, 120) : self::SIZES[$size][1],
            'height' => $size === 'custom' ? self::clamp($o['height'] ?? 30, 15, 100) : self::SIZES[$size][2],
            'order' => array_merge($order, array_values(array_diff($keys, $order))),
            'hide' => array_values(array_intersect(self::list($o['hide'] ?? []), $keys)),
            'brand_text' => trim((string) ($o['brand_text'] ?? '')) ?: null,
            'logo_style' => isset(self::LOGO_STYLES[$o['logo_style'] ?? null]) ? $o['logo_style'] : 'mono',
            'logo_height' => self::clamp($o['logo_height'] ?? 5, 3, 15),
            'font' => isset(self::FONTS[$o['font'] ?? null]) ? $o['font'] : 'md',
            'align' => isset(self::ALIGNS[$o['align'] ?? null]) ? $o['align'] : 'center',
            'aligns' => array_filter(array_intersect_key((array) ($o['aligns'] ?? []), self::ELEMENTS), fn ($a) => is_string($a) && isset(self::ELEMENT_ALIGNS[$a])),
        ];
    }

    /** محاذاة العنصر على الملصق: اختياره، وإلا المحاذاة العامة (البداية = يمين العربية ويسار الإنجليزية) */
    public static function alignOf(array $o, string $el, bool $rtl = true): string
    {
        return $o['aligns'][$el] ?? ($o['align'] === 'start' ? ($rtl ? 'right' : 'left') : 'center');
    }

    /** خيارات النموذج: order و show (الظاهر)، والباقي كما هو */
    public static function fromForm(array $data): array
    {
        $order = self::list($data['order'] ?? []);

        return self::normalize([
            'size' => $data['size'] ?? null, 'width' => $data['width'] ?? null, 'height' => $data['height'] ?? null,
            'order' => $order,
            'hide' => array_values(array_diff(array_keys(self::ELEMENTS), self::list($data['show'] ?? []))),
            'brand_text' => $data['brand_text'] ?? null, 'logo_style' => $data['logo_style'] ?? null, 'logo_height' => $data['logo_height'] ?? null,
            'font' => $data['font'] ?? null, 'align' => $data['align'] ?? null, 'aligns' => $data['aligns'] ?? [],
        ]);
    }

    /** قوالب المنشأة والقياسي أولًا: [['key', 'name', 'options', 'model', 'registers'], …] */
    public static function catalog(Establishment $est): array
    {
        $custom = PrintTemplate::where(['establishment_id' => $est->id, 'document' => self::DOCUMENT])->orderBy('name')->get();
        $counts = CashRegister::whereIn('label_template_id', $custom->pluck('id'))->selectRaw('label_template_id, count(*) as n')->groupBy('label_template_id')->pluck('n', 'label_template_id');

        return collect([['key' => self::STANDARD, 'name' => __('القياسي'), 'options' => self::standard(), 'model' => null, 'registers' => 0]])
            ->merge($custom->map(fn (PrintTemplate $t) => ['key' => $t->public_id, 'name' => $t->name, 'options' => self::normalize($t->options ?? []), 'model' => $t, 'registers' => (int) ($counts[$t->id] ?? 0)]))
            ->all();
    }

    public static function defaultKey(?Establishment $est): string
    {
        return ($est?->settings['labels']['default'] ?? null) ?: self::STANDARD;
    }

    public static function find(?Establishment $est, ?string $key): ?PrintTemplate
    {
        return $key && $key !== self::STANDARD && $est
            ? PrintTemplate::where(['establishment_id' => $est->id, 'document' => self::DOCUMENT, 'public_id' => $key])->first() : null;
    }

    /** القالب الذي تُطبع به الملصقات: ['key', 'name', 'options'] */
    public static function resolve(?Establishment $est, ?CashRegister $register = null, ?string $key = null): array
    {
        $tpl = self::find($est, $key);
        if (! $tpl && $key !== self::STANDARD) {
            $tpl = ($register?->label_template_id ? $register->labelTemplate : null) ?? self::find($est, self::defaultKey($est));
        }

        return $tpl
            ? ['key' => $tpl->public_id, 'name' => $tpl->name, 'options' => self::normalize($tpl->options ?? [])]
            : ['key' => self::STANDARD, 'name' => __('القياسي'), 'options' => self::standard()];
    }

    /** خيارات مكافئة لطلب الشاشة القديم (template = المقاس، fields = الظاهر) */
    public static function legacy(string $size, array $fields): array
    {
        $map = ['store' => 'brand', 'name' => 'name', 'price' => 'price', 'sku' => 'sku', 'variant' => 'variant', 'batch' => 'batch'];
        $show = array_merge(['barcode'], array_values(array_intersect_key($map, array_flip($fields))));

        return self::normalize(['size' => $size, 'order' => ['logo', 'brand', 'name', 'variant', 'barcode', 'price', 'sku', 'batch'],
            'hide' => array_values(array_diff(array_keys(self::ELEMENTS), $show))]);
    }

    /** الاسم المطبوع: نص القالب ← العلامة التجارية ← اسم المنشأة */
    public static function brand(Establishment $est, array $o): string
    {
        return $o['brand_text'] ?? ($est->brand_name ?: $est->name);
    }

    /** رابط الشعار للملصق (الأحادي أسود على شفاف)، أو null إن لم يُرفع شعار */
    public static function logoUrl(Establishment $est, array $o): ?string
    {
        $url = $est->logoUrl();

        return $url && $o['logo_style'] === 'mono' ? $url.'&theme=mono' : $url;
    }

    /**
     * نسخة الشعار بلون واحد للطابعة الحرارية: كل بكسل ظاهر أغمق من المنتصف يصير أسود والباقي شفافًا،
     * فلا يطبع الرأس الحراري تدرجًا رماديًا مشوّشًا. تُبنى مرة لكل شعار وتُحفظ.
     */
    public static function monoLogo(string $path): ?string
    {
        if (! Storage::disk('local')->exists($path)) {
            return null;
        }
        $png = Cache::rememberForever('label-logo2:'.md5($path), fn () => base64_encode((string) LogoBackground::mono(LogoBackground::forPaper(Storage::disk('local')->get($path)))));

        return $png === '' ? null : base64_decode($png);
    }

    /** ملصقات العيّنة للمعاينة الحية (لا تُحفظ) */
    public static function samples(): array
    {
        $code = '6281000000017';
        $base = ['sku' => 'JU-1001', 'code' => $code, 'barcode' => Barcode::code128DataUri($code, 40)];

        return [
            $base + ['name' => __('عصير برتقال طبيعي 1 لتر'), 'variant' => __('الحجم: كبير'), 'price' => 7.5,
                'batch' => ['no' => 'B-2411', 'expires' => now(config('app.display_timezone'))->addMonths(6)->format('Y-m-d')]],
            $base + ['name' => __('قهوة عربية محمصة 250 جم'), 'variant' => null, 'price' => 32, 'batch' => null],
        ];
    }

    private static function list(mixed $v): array
    {
        return is_array($v) ? array_values(array_filter($v, 'is_string')) : array_values(array_filter(explode(',', (string) $v)));
    }

    private static function clamp(mixed $v, float $min, float $max): float
    {
        return round(max($min, min($max, (float) $v ?: $min)), 1);
    }
}
