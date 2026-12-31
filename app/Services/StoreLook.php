<?php

namespace App\Services;

use App\Models\OnlineStore;
use App\Support\CustomTheme;
use App\Support\StoreIcons;
use App\Support\StoreMotion;

/**
 * تحكم التاجر الكامل بشكل المتجر (TAS-2923):
 * - intro: الواجهة الرئيسية (Hero) بصورة وعنوان ووصف وزر، وموضع النص والتعتيم والألوان والارتفاع. لكل جهاز.
 * - perks: عبارات الخدمات تحت الواجهة (الاستلام والتوصيل والتجهيز والدفع وأقل طلب) تُخفى أو تُضاف إليها عبارات خاصة. لكل جهاز.
 * - header: خلفية الرأس ولون نصه (فاتح وداكن) وحجم الشعار وإظهار الاسم. لكل جهاز.
 * - style: خلفية المتجر (فاتح وداكن) والخط وحجم النص وحجم العناوين. مشترك.
 * وألوان بطاقة المنتج وحشوتها وملء صورتها في listing.card، وأعمدة البنرات في hero.cols.
 * كل الألوان تُحقن CSS من css() بقيم مطبّعة فقط (#rrggbb)، فلا يصل نص حر إلى الأنماط.
 */
class StoreLook
{
    public const INTRO_SHOW = ['auto' => 'حين لا توجد بنرات', 'always' => 'دائمًا فوق البنرات', 'off' => 'مخفية'];

    public const INTRO_ALIGN = ['start' => 'في البداية', 'center' => 'في الوسط', 'end' => 'في النهاية'];

    public const INTRO_VALIGN = ['top' => 'أعلى', 'center' => 'الوسط', 'bottom' => 'أسفل'];

    public const INTRO_HEIGHTS = ['auto' => 'بحسب المحتوى', 'sm' => 'منخفضة', 'md' => 'متوسطة', 'lg' => 'عالية'];

    /** ارتفاع الواجهة بالبكسل [الجوال، سطح المكتب] */
    public const INTRO_PX = ['sm' => [240, 320], 'md' => [320, 440], 'lg' => [420, 560]];

    public const INTRO_TITLE_SIZES = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير'];

    public const INTRO_OVERLAYS = [0, 10, 20, 30, 40, 50, 60, 70, 80];

    /** عبارات الخدمات التلقائية بالترتيب الذي تظهر به */
    public const PERKS = ['pickup' => 'استلام من الفرع', 'delivery' => 'التوصيل ورسومه', 'prep' => 'مدة التجهيز', 'pay' => 'الدفع عند الاستلام', 'min' => 'أقل طلب'];

    public const MAX_PERKS = 8;

    public const PERK_STYLES = ['pill' => 'شارات بإطار', 'plain' => 'نص بفواصل'];

    /** قسم «كيف نعمل؟» (TAS-3301) */
    public const MAX_STEPS = 8;

    /** شكل الخط الزمني (TAS-3301): مشترك بين قسم الرئيسية وقسم «خطوات مرقمة» في صفحات المتجر */
    public const STEP_LAYOUTS = ['auto' => 'عمودي في الجوال وأفقي في الشاشات الواسعة', 'vertical' => 'عمودي دائمًا', 'zigzag' => 'متناوب على جانبي الخط'];

    public const STEP_MARKERS = ['icon_number' => 'أيقونة ورقم', 'icon' => 'أيقونة فقط', 'number' => 'رقم فقط'];

    public const STEP_SHAPES = ['circle' => 'دائرة', 'rounded' => 'مربع بحواف مستديرة'];

    public const STEP_SIZES = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير'];

    public const STEP_LINES = ['dashed' => 'متقطع', 'solid' => 'متصل', 'dotted' => 'منقّط', 'none' => 'بلا خط'];

    public const STEP_COLORS = ['brand' => 'لون المتجر', 'accent' => 'اللون الثانوي', 'custom' => 'لون تختاره'];

    /**
     * قوالب جاهزة تملأ القسم بنقرة ثم يعدّلها التاجر (TAS-3301): العنوان [ar, en]، والشكل، والخطوات [الأيقونة، الوسم، العنوان، الوصف] بالعربية والإنجليزية.
     * القسم ليس لـ«كيف نعمل؟» وحدها: رحلة الطلب، وقصة المتجر، والصيانة، والحجز، والاستيراد…
     */
    public const STEP_PRESETS = [
        'how' => ['label' => 'كيف نعمل؟', 'title' => ['كيف نعمل؟', 'How it works'], 'look' => ['layout' => 'auto', 'marker' => 'icon_number'], 'items' => [
            ['bag', null, ['اختر', 'Choose'], ['تصفّح المنتجات وأضف ما يناسبك إلى السلة.', 'Browse the products and add what suits you to the cart.']],
            ['card', null, ['اطلب وادفع', 'Order and pay'], ['أكمل طلبك وادفع بالطريقة التي تناسبك.', 'Complete your order and pay the way that suits you.']],
            ['box', null, ['نجهّز', 'We prepare'], ['نجهّز طلبك ونتابعه معك خطوة بخطوة.', 'We prepare your order and keep you updated.']],
            ['truck', null, ['استلم', 'Receive'], ['استلمه من الفرع أو يصلك إلى بابك.', 'Pick it up from the branch or get it delivered.']],
        ]],
        'import' => ['label' => 'الاستيراد والشحن', 'title' => ['كيف نعمل؟', 'How we work'], 'look' => ['layout' => 'vertical', 'marker' => 'icon_number', 'line' => 'dashed'], 'items' => [
            ['edit', null, ['اطلب', 'Order'], ['أرسل طلبك من المتجر أو واتساب.', 'Send your order from the store or WhatsApp.']],
            ['warehouse', null, ['نستلم ونفحص', 'We receive and inspect'], ['نستلم من المورد ونفحص ونصوّر.', 'We receive from the supplier, inspect and photograph.']],
            ['ship', null, ['نشحن', 'We ship'], ['بحرًا أو جوًا حسب اختيارك.', 'By sea or air, as you choose.']],
            ['document', null, ['نخلّص', 'We clear'], ['تخليص جمركي كامل للمستندات.', 'Full customs clearance.']],
            ['truck', null, ['نسلّم', 'We deliver'], ['توصيل حتى باب منشأتك.', 'Delivery to your door.']],
        ]],
        'story' => ['label' => 'قصتنا (سنوات)', 'title' => ['قصتنا', 'Our story'], 'look' => ['layout' => 'zigzag', 'marker' => 'icon', 'line' => 'solid'], 'items' => [
            ['sparkles', '2015', ['البداية', 'The beginning'], ['بدأنا بمتجر صغير وفكرة واضحة.', 'We started with a small shop and a clear idea.']],
            ['store', '2018', ['أول فرع', 'First branch'], ['افتتحنا فرعنا الأول لخدمة عملائنا عن قرب.', 'We opened our first branch to serve you closer.']],
            ['users', '2021', ['التوسع', 'Growth'], ['فريق أكبر وفروع في مدن أكثر.', 'A bigger team and branches in more cities.']],
            ['globe', '2024', ['المتجر الإلكتروني', 'Online store'], ['منتجاتنا بين يديك أينما كنت.', 'Our products in your hands, wherever you are.']],
        ]],
        'repair' => ['label' => 'الصيانة', 'title' => ['مراحل الصيانة', 'Repair steps'], 'look' => ['layout' => 'auto', 'marker' => 'icon_number'], 'items' => [
            ['box', null, ['استلام الجهاز', 'Drop-off'], ['نستلم جهازك ونسجّل حالته.', 'We receive your device and record its condition.']],
            ['search', null, ['الفحص', 'Diagnosis'], ['نفحص العطل ونحدّد السبب.', 'We diagnose the fault and its cause.']],
            ['chat', null, ['الموافقة', 'Approval'], ['نرسل لك التكلفة وننتظر موافقتك.', 'We send you the cost and wait for your approval.']],
            ['tools', null, ['الإصلاح', 'Repair'], ['نصلح الجهاز ونختبره.', 'We repair and test the device.']],
            ['check', null, ['التسليم', 'Pick-up'], ['جهازك جاهز مع ضمان الإصلاح.', 'Your device is ready, with a repair warranty.']],
        ]],
        'booking' => ['label' => 'الحجز والمواعيد', 'title' => ['احجز بسهولة', 'Book easily'], 'look' => ['layout' => 'auto', 'marker' => 'number', 'shape' => 'rounded'], 'items' => [
            ['list', null, ['اختر الخدمة', 'Choose a service'], ['تصفّح خدماتنا واختر ما يناسبك.', 'Browse our services and pick one.']],
            ['calendar', null, ['حدّد الموعد', 'Pick a time'], ['اختر اليوم والوقت المناسبين.', 'Choose a suitable day and time.']],
            ['check', null, ['أكّد الحجز', 'Confirm'], ['يصلك تأكيد الحجز فورًا.', 'You get your booking confirmation right away.']],
            ['heart', null, ['نستقبلك', 'We welcome you'], ['نستقبلك في موعدك بلا انتظار.', 'We welcome you on time, no waiting.']],
        ]],
    ];

    /** إطار قسم الرئيسية */
    public const STEP_CARDS = ['plain' => 'بطاقة بيضاء بإطار', 'soft' => 'خلفية رمادية هادئة', 'none' => 'بلا إطار ولا خلفية'];

    /** الخطوات حين لا يكتب التاجر خطواته: [الأيقونة، العنوان، الوصف] */
    public const DEFAULT_STEPS = [
        ['bag', 'اختر', 'تصفّح المنتجات وأضف ما يناسبك إلى السلة.'],
        ['card', 'اطلب وادفع', 'أكمل طلبك وادفع بالطريقة التي تناسبك.'],
        ['box', 'نجهّز', 'نجهّز طلبك ونتابعه معك خطوة بخطوة.'],
        ['truck', 'استلم', 'استلمه من الفرع أو يصلك إلى بابك.'],
    ];

    public const LOGO_SIZES = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير', 'xl' => 'كبير جدًا'];

    /** موضع الشعار في الرأس (TAS-2976): البداية (يمين الصفحة العربية)، أو الوسط بين القائمة والأيقونات، أو النهاية */
    public const LOGO_PLACES = ['start' => 'في البداية', 'center' => 'في الوسط', 'end' => 'في النهاية'];

    /** لون الشعار في الرأس (طلب حسن #19): تلقائي يعكس الشعار الخطّي فوق رأس بلون مقارب، أو الأصلي دائمًا، أو أبيض، أو أسود */
    public const LOGO_TONES = ['auto' => 'تلقائي', 'original' => 'الأصلي', 'light' => 'أبيض', 'dark' => 'أسود'];

    /** ارتفاع الشعار وأقصى عرضه بالبكسل، وارتفاع الرأس */
    public const LOGO_PX = ['sm' => [32, 96, 64], 'md' => [40, 112, 64], 'lg' => [48, 144, 72], 'xl' => [60, 180, 84]];

    public const TEXT_SCALES = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير', 'xl' => 'كبير جدًا'];

    /** وضع العرض (#76): زر يبدّل بين الفاتح والداكن، أو بلا زر حسب جهاز العميل، أو وضع ثابت */
    public const THEME_MODES = ['toggle' => 'زر للتبديل', 'auto' => 'حسب جهاز العميل', 'light' => 'فاتح دائمًا', 'dark' => 'داكن دائمًا'];

    /** حجم اسم العلامة بجوار الشعار (#75): [الشاشات الواسعة، الجوال] بالـ rem */
    public const NAME_SIZES = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير', 'xl' => 'كبير جدًا'];

    private const NAME_REM = ['sm' => [1, .875], 'lg' => [1.5, 1.125], 'xl' => [1.875, 1.25]];

    public const NAME_MAX = 40;

    /** زر حساب العميل بعد دخوله (#81): حرفه الأول في دائرة، أو أيقونة، أو أيقونة واسمه الأول */
    public const ACCOUNT_STYLES = ['avatar' => 'الحرف الأول', 'icon' => 'أيقونة', 'name' => 'أيقونة والاسم'];

    /** لون دائرة الحرف الأول */
    public const ACCOUNT_TONES = ['dark' => 'داكن', 'brand' => 'لون الهوية', 'outline' => 'إطار فقط'];

    /** حجم الخط الأساسي بالبكسل (كل أحجام الواجهة تتبعه) */
    public const TEXT_PX = ['sm' => 15, 'md' => 16, 'lg' => 17, 'xl' => 18];

    /** عناوين أقسام الرئيسية (TAS-2976): محاذاتها، ومكان رابط «عرض الكل» بجانب العنوان أو تحته أو زرًا بعد المنتجات */
    public const CARD_BTN_STYLES = ['solid' => 'مصمت', 'outline' => 'بإطار فقط'];

    public const CARD_BTN_SHAPES = ['auto' => 'مثل أزرار المتجر', 'pill' => 'دائري', 'rounded' => 'زوايا ناعمة', 'square' => 'زوايا حادة'];

    private const CARD_BTN_RADIUS = ['pill' => '9999px', 'rounded' => '.5rem', 'square' => '0'];

    public const HEAD_ALIGN = ['start' => 'في البداية', 'center' => 'في الوسط'];

    public const MORE_PLACES = ['side' => 'بجانب العنوان', 'under' => 'تحت العنوان', 'bottom' => 'زر بعد المنتجات'];

    public const HEADING_SIZES = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير', 'xl' => 'كبير جدًا'];

    /** حجم عناوين أقسام الرئيسية والصفحات بالـ rem */
    public const HEADING_REM = ['sm' => 1.125, 'md' => 1.25, 'lg' => 1.5, 'xl' => 1.875];

    public const CARD_PADS = ['sm' => 'ضيقة', 'md' => 'متوسطة', 'lg' => 'واسعة'];

    public const CARD_PAD_REM = ['sm' => .5, 'md' => .75, 'lg' => 1];

    public const CARD_FITS = ['contain' => 'الصورة كاملة بهامش', 'cover' => 'تملأ الإطار'];

    // ─── محرر الثيم (TAS-4277): خيارات عامة تُحقن CSS، و«auto» يترك تصميم المنصة كما هو ───

    public const HEAD_WEIGHTS = ['auto' => 'تلقائي', '500' => 'متوسط', '700' => 'عريض', '900' => 'عريض جدًا'];

    public const UI_RADIUS = ['auto' => 'كما في المنصة', 'none' => 'حادة', 'sm' => 'خفيفة', 'md' => 'متوسطة', 'lg' => 'كبيرة', 'pill' => 'دائرية'];

    /** استدارة الأزرار، والحقول (لا تصير الحقول كبسولة فيضيق نصها) */
    private const UI_RADIUS_PX = ['none' => ['0', '0'], 'sm' => ['.375rem', '.375rem'], 'md' => ['.625rem', '.625rem'], 'lg' => ['1rem', '.875rem'], 'pill' => ['9999px', '1.25rem']];

    public const UI_SHADOWS = ['auto' => 'كما في المنصة', 'none' => 'بلا ظل', 'soft' => 'ناعم', 'deep' => 'بارز'];

    private const UI_SHADOW_CSS = ['none' => 'none', 'soft' => '0 4px 14px -6px rgb(0 0 0 / .25)', 'deep' => '0 14px 30px -12px rgb(0 0 0 / .45)'];

    public const SPACES = ['compact' => 'متقاربة', 'normal' => 'متوسطة', 'airy' => 'واسعة'];

    private const SPACE_REM = ['compact' => 1.5, 'airy' => 4];

    public const GRADIENTS = ['off' => 'بلا تدرج', 'buttons' => 'على الأزرار الأساسية', 'page' => 'في أعلى الصفحة', 'both' => 'الأزرار وأعلى الصفحة'];

    public const MOTION_LEVELS = ['soft' => 'هادئة', 'normal' => 'متوسطة', 'strong' => 'قوية'];

    /** مسافة الصعود، والتكبير، ومدة الظهور لكل شدة (المتوسطة = القيم الافتراضية في store.motion) */
    private const MOTION_VARS = ['soft' => ['1rem', '.98', '.6s'], 'strong' => ['5rem', '.86', '1.25s']];

    public const BANNER_COLS = [1, 2, 3];

    public static function color($v): ?string
    {
        return is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : null;
    }

    private static function text(array $a, string $k, int $max): ?string
    {
        $v = trim((string) ($a[$k] ?? ''));

        return $v !== '' ? mb_substr($v, 0, $max) : null;
    }

    private static function pick(array $a, string $k, array $list, string $def): string
    {
        return isset($list[$a[$k] ?? '']) ? $a[$k] : $def;
    }

    /** الرابط: داخلي أو http(s) فقط */
    public static function link($v): ?string
    {
        $v = trim((string) $v);

        return $v !== '' && preg_match('#^(https?://|/(?!/)|\#)#i', $v) ? mb_substr($v, 0, 300) : null;
    }

    public static function intro(array $i): array
    {
        $overlay = (int) ($i['overlay'] ?? 40);

        return [
            'show' => self::pick($i, 'show', self::INTRO_SHOW, 'auto'),
            'image' => is_string($i['image'] ?? null) && $i['image'] !== '' ? $i['image'] : null,
            'title' => self::text($i, 'title', 80), 'title_en' => self::text($i, 'title_en', 80),
            'text' => self::text($i, 'text', 200), 'text_en' => self::text($i, 'text_en', 200),
            'cta_on' => (bool) ($i['cta_on'] ?? true),
            'cta' => self::text($i, 'cta', 30), 'cta_en' => self::text($i, 'cta_en', 30),
            'link' => self::link($i['link'] ?? null), // بلا رابط = صفحة المنتجات
            'align' => self::pick($i, 'align', self::INTRO_ALIGN, 'start'),
            'valign' => self::pick($i, 'valign', self::INTRO_VALIGN, 'center'),
            'height' => self::pick($i, 'height', self::INTRO_HEIGHTS, 'auto'),
            'title_size' => self::pick($i, 'title_size', self::INTRO_TITLE_SIZES, 'md'),
            // العنوان المتحرك (TAS-4256)، والكلمات المتبدلة بعده لكل لغة
            'anim' => StoreMotion::anim($i['anim'] ?? null),
            'words' => self::text($i, 'words', 200), 'words_en' => self::text($i, 'words_en', 200),
            'overlay' => in_array($overlay, self::INTRO_OVERLAYS, true) ? $overlay : 40,
            'bg' => self::color($i['bg'] ?? null), 'fg' => self::color($i['fg'] ?? null), // بلا لون = داكن في الفاتح وفاتح في الداكن
        ];
    }

    /** صفحات الترحيب (TAS-3838): مقاس الشعار، ومدة كل صفحة بالثواني (0 = حتى يغلقها الزائر)، ومتى تتكرر، وعرض الصورة */
    public const SPLASH_SIZES = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير'];

    public const SPLASH_PX = ['sm' => 96, 'md' => 150, 'lg' => 220];

    public const SPLASH_SECONDS = [0, 2, 3, 4, 5, 7, 10];

    public const SPLASH_EVERY = ['visit' => 'في كل زيارة', 'day' => 'مرة في اليوم', 'once' => 'مرة واحدة فقط'];

    public const SPLASH_FITS = ['cover' => 'تملأ الشاشة', 'contain' => 'كاملة بلا قص'];

    public const SPLASH_MAX = 4;

    /**
     * صفحات الترحيب (TAS-3838، طلب حسن): صفحة أو أكثر يصممها التاجر تغطي المتجر عند فتحه — ترحيب بالهوية، أو إعلان عن منتج، أو غير ذلك.
     * لكل صفحة صورة (وصورة للجوال) وعنوان ونص وزر يفتح رابطًا أو منتجًا، والشعار اختياري. مشتركة بين الأجهزة.
     * بلا لون = لون المتجر. الإعداد القديم (صورة وعبارة) يصير الصفحة الأولى
     */
    public static function splash(array $s): array
    {
        $sec = (int) ($s['seconds'] ?? 3);
        $slides = $s['slides'] ?? (isset($s['image']) || isset($s['text']) ? [['logo_image' => $s['image'] ?? null, 'text' => $s['text'] ?? null, 'text_en' => $s['text_en'] ?? null, 'logo' => true]] : []);
        $slides = array_values(array_filter(array_map(fn ($x) => is_array($x) ? self::splashSlide($x) : null, array_slice((array) $slides, 0, self::SPLASH_MAX))));

        return [
            'on' => (bool) ($s['on'] ?? false),
            'slides' => $slides ?: [self::splashSlide(['logo' => true])], // بلا صفحات: صفحة الهوية (اللون والشعار)
            'bg' => self::color($s['bg'] ?? null),
            'size' => self::pick($s, 'size', self::SPLASH_SIZES, 'md'),
            'seconds' => in_array($sec, self::SPLASH_SECONDS, true) ? $sec : 3,
            'every' => self::pick($s, 'every', self::SPLASH_EVERY, 'visit'),
            'skip' => (bool) ($s['skip'] ?? true),
        ];
    }

    private static function splashSlide(array $x): array
    {
        $path = fn ($k) => is_string($x[$k] ?? null) && $x[$k] !== '' ? $x[$k] : null;

        return [
            'image' => $path('image'), 'mobile_image' => $path('mobile_image'), 'logo_image' => $path('logo_image'), // logo_image: شعار خاص بدل شعار المتجر
            'fit' => self::pick($x, 'fit', self::SPLASH_FITS, 'cover'),
            'overlay' => (bool) ($x['overlay'] ?? true), // تعتيم الصورة ليظهر النص فوقها
            'logo' => (bool) ($x['logo'] ?? ! $path('image')),
            'title' => self::text($x, 'title', 80), 'title_en' => self::text($x, 'title_en', 80),
            'text' => self::text($x, 'text', 200), 'text_en' => self::text($x, 'text_en', 200),
            'cta' => self::text($x, 'cta', 30), 'cta_en' => self::text($x, 'cta_en', 30),
            'product' => is_string($x['product'] ?? null) && preg_match('/^[a-z0-9]{6,40}$/i', $x['product']) ? $x['product'] : null, // رمز المنتج العام
            'link' => self::link($x['link'] ?? null),
        ];
    }

    /** خلفية الشاشة الافتتاحية: لونها المخصص، وإلا لون الهوية من محرر المتجر، وإلا لون المتجر الأساسي */
    public static function splashColor(array $design, ?\App\Models\Establishment $est): string
    {
        return $design['splash']['bg'] ?? self::color($design['brand']['primary'] ?? null)
            ?? self::color(CustomTheme::settingsFor($est, 'store')['light']['primary'] ?? null) ?? CustomTheme::DEFAULTS['light']['primary'];
    }

    public static function perks(array $p): array
    {
        $auto = (array) ($p['auto'] ?? []);
        $items = [];
        foreach (array_slice((array) ($p['items'] ?? []), 0, self::MAX_PERKS) as $it) {
            $it = is_array($it) ? $it : ['text' => $it];
            if ($t = self::text($it, 'text', 60)) {
                $items[] = ['text' => $t, 'text_en' => self::text($it, 'text_en', 60)];
            }
        }

        return [
            'on' => (bool) ($p['on'] ?? true),
            'auto' => collect(self::PERKS)->map(fn ($_, $k) => (bool) ($auto[$k] ?? true))->all(),
            'items' => $items, // عبارات التاجر تظهر قبل التلقائية
            'style' => self::pick($p, 'style', self::PERK_STYLES, 'pill'),
            'align' => self::pick($p, 'align', self::INTRO_ALIGN, 'start'),
        ];
    }

    /**
     * قسم «كيف نعمل؟» (TAS-3301): خطوات مرقّمة بأيقونات في خط زمني، وسطر بارز اختياري (رقم التواصل مثلًا).
     * مشترك بين الأجهزة، وظهوره وترتيبه من أقسام الرئيسية لكل جهاز. بلا خطوات = خطوات الطلب الافتراضية.
     */
    public static function steps(array $s): array
    {
        $items = [];
        foreach (array_slice((array) ($s['items'] ?? []), 0, self::MAX_STEPS) as $it) {
            if (is_array($it) && ($t = self::text($it, 'title', 40))) {
                $items[] = ['icon' => StoreIcons::has($it['icon'] ?? null) ? $it['icon'] : 'check', 'title' => $t, 'title_en' => self::text($it, 'title_en', 40),
                    'text' => self::text($it, 'text', 140), 'text_en' => self::text($it, 'text_en', 140),
                    // وسم قصير فوق العنوان (سنة، أو مدة، أو «اليوم الأول»)، ورابط اختياري للخطوة
                    'tag' => self::text($it, 'tag', 30), 'tag_en' => self::text($it, 'tag_en', 30), 'link' => self::link($it['link'] ?? null)];
            }
        }

        return [
            'items' => $items,
            'note' => self::text($s, 'note', 80), 'note_en' => self::text($s, 'note_en', 80),
            'card' => self::pick($s, 'card', self::STEP_CARDS, 'plain'),
            'head_align' => self::pick($s, 'head_align', self::INTRO_ALIGN, 'center'),
        ] + self::timelineLook($s);
    }

    /** خيارات شكل الخط الزمني. المحفوظ قبلها بـ numbers=false يصير «أيقونة فقط» */
    public static function timelineLook(array $s, string $marker = 'icon_number'): array
    {
        if (! isset($s['marker']) && array_key_exists('numbers', $s) && ! $s['numbers']) {
            $s['marker'] = 'icon';
        }
        $tone = self::pick($s, 'tone', self::STEP_COLORS, 'brand');

        return [
            'layout' => self::pick($s, 'layout', self::STEP_LAYOUTS, 'auto'),
            'marker' => self::pick($s, 'marker', self::STEP_MARKERS, $marker),
            'shape' => self::pick($s, 'shape', self::STEP_SHAPES, 'circle'),
            'size' => self::pick($s, 'size', self::STEP_SIZES, 'md'),
            'line' => self::pick($s, 'line', self::STEP_LINES, 'dashed'),
            'tone' => $tone === 'custom' && ! self::color($s['tone_hex'] ?? null) ? 'brand' : $tone,
            'tone_hex' => $tone === 'custom' ? self::color($s['tone_hex'] ?? null) : null,
        ];
    }

    /** لون الكتابة فوق لون مخصص: أبيض على الداكن وأسود على الفاتح */
    public static function onColor(string $hex): string
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '#0f172a' : '#ffffff';
    }

    /** الخطوات كما تظهر بلغة الصفحة: خطوات التاجر، وإلا الافتراضية */
    public static function stepItems(array $steps): array
    {
        $en = app()->isLocale('en');
        $items = $steps['items'] ?: array_map(fn ($d) => ['icon' => $d[0], 'title' => __($d[1]), 'title_en' => null, 'text' => __($d[2]), 'text_en' => null], self::DEFAULT_STEPS);

        return array_map(fn ($i) => ['icon' => $i['icon'], 'title' => $en && $i['title_en'] ? $i['title_en'] : $i['title'],
            'text' => $en && $i['text_en'] ? $i['text_en'] : $i['text'], 'tag' => $en && ($i['tag_en'] ?? null) ? $i['tag_en'] : ($i['tag'] ?? null), 'link' => $i['link'] ?? null], $items);
    }

    public static function header(array $h): array
    {
        return [
            'bg' => self::color($h['bg'] ?? null), 'fg' => self::color($h['fg'] ?? null),
            'bg_dark' => self::color($h['bg_dark'] ?? null), 'fg_dark' => self::color($h['fg_dark'] ?? null),
            'logo' => self::pick($h, 'logo', self::LOGO_SIZES, 'md'),
            'logo_at' => self::pick($h, 'logo_at', self::LOGO_PLACES, 'start'),
            'logo_tone' => self::pick($h, 'logo_tone', self::LOGO_TONES, 'auto'),
            'name' => (bool) ($h['name'] ?? true), // اسم العلامة بجوار الشعار على هذا الجهاز (الجوال أيضًا منذ #75)
            // نص مختصر لكل لغة بدل الاسم الكامل حين يطول، وبلا نص: اسم العلامة بلغة الصفحة
            'name_text' => self::text($h, 'name_text', self::NAME_MAX), 'name_text_en' => self::text($h, 'name_text_en', self::NAME_MAX),
            'name_size' => self::pick($h, 'name_size', self::NAME_SIZES, 'md'),
            'search' => (bool) ($h['search'] ?? true), // زر البحث في الرأس (في الشريط السفلي زر آخر)
            'account' => self::pick($h, 'account', self::ACCOUNT_STYLES, 'avatar'),
            'account_tone' => self::pick($h, 'account_tone', self::ACCOUNT_TONES, 'dark'),
        ];
    }

    public static function style(array $s): array
    {
        return [
            'bg' => self::color($s['bg'] ?? null), 'bg_dark' => self::color($s['bg_dark'] ?? null), // بلا لون = خلفية «الألوان والخط»
            // null = خط «الألوان والخط»، وcustom = خط رفعه التاجر (TAS-3771) ولا يُقبل بلا ملفه
            'font' => isset(CustomTheme::FONTS[$s['font'] ?? '']) || (($s['font'] ?? null) === 'custom' && self::fontFile($s['font_file'] ?? null)) ? $s['font'] : null,
            'scale' => self::pick($s, 'scale', self::TEXT_SCALES, 'md'),
            'heading' => self::pick($s, 'heading', self::HEADING_SIZES, 'md'),
            'mode' => self::pick($s, 'mode', self::THEME_MODES, 'toggle'),
            'head_align' => self::pick($s, 'head_align', self::HEAD_ALIGN, 'start'),
            'more_at' => self::pick($s, 'more_at', self::MORE_PLACES, 'side'),
            // حركة الواجهة (TAS-4256): ظهور الأقسام مع التمرير، والمؤشر المخصص وعدّاد الأقسام لسطح المكتب (المتاجر القائمة بلا حركة)
            'reveal' => self::pick($s, 'reveal', StoreMotion::REVEALS, 'off'),
            'cursor' => self::pick($s, 'cursor', StoreMotion::CURSORS, 'off'),
            'counter' => self::pick($s, 'counter', StoreMotion::COUNTERS, 'off'),
            // محرر الثيم (TAS-4277): خط العناوين ووزنها، والاستدارة والظل والمسافات والتدرج وشدة الحركة
            'font_head' => isset(CustomTheme::FONTS[$s['font_head'] ?? '']) || (($s['font_head'] ?? null) === 'custom' && self::fontFile($s['font_file'] ?? null)) ? $s['font_head'] : null,
            'weight' => self::pick($s, 'weight', self::HEAD_WEIGHTS, 'auto'),
            'radius' => self::pick($s, 'radius', self::UI_RADIUS, 'auto'),
            'shadow' => self::pick($s, 'shadow', self::UI_SHADOWS, 'auto'),
            'space' => self::pick($s, 'space', self::SPACES, 'normal'),
            'gradient' => self::pick($s, 'gradient', self::GRADIENTS, 'off'),
            'motion' => self::pick($s, 'motion', self::MOTION_LEVELS, 'normal'),
            'font_file' => self::fontFile($s['font_file'] ?? null),
            'font_name' => self::text($s, 'font_name', 40),
        ];
    }

    /** صيغ الخط الخاص المسموحة، وتوقيع أول الملف لكل صيغة، ونوعه في @font-face وفي الاستجابة */
    public const FONT_TYPES = [
        'woff2' => ['wOF2', 'woff2', 'font/woff2'], 'woff' => ['wOFF', 'woff', 'font/woff'],
        'ttf' => ["\x00\x01\x00\x00", 'truetype', 'font/ttf'], 'otf' => ['OTTO', 'opentype', 'font/otf'],
    ];

    public const FONT_MAX_KB = 3072;

    /** مسار ملف الخط الخاص إن كان بصيغة المنصة (store-fonts/<منشأة>/<16 حرفًا>.<صيغة>) */
    public static function fontFile(mixed $path): ?string
    {
        return is_string($path) && preg_match('#^store-fonts/\d+/[a-z0-9]{16}\.('.implode('|', array_keys(self::FONT_TYPES)).')$#', $path) ? $path : null;
    }

    /** هل محتوى الملف خط فعلًا بصيغة امتداده (ttf قد يبدأ بـ true أيضًا) */
    public static function isFont(string $head, string $ext): bool
    {
        $sig = self::FONT_TYPES[$ext][0] ?? null;

        return $sig !== null && (str_starts_with($head, $sig) || ($ext === 'ttf' && str_starts_with($head, 'true')));
    }

    /** اسم العلامة الظاهر بجوار الشعار بلغة الصفحة */
    public static function brandName(array $h, string $fallback): string
    {
        return (app()->isLocale('en') ? ($h['name_text_en'] ?? $h['name_text'] ?? null) : ($h['name_text'] ?? null)) ?? $fallback;
    }

    /** ألوان البطاقة وأبعادها فوق cardDesign */
    public static function card(array $c): array
    {
        return [
            'bg' => self::color($c['bg'] ?? null), 'bg_dark' => self::color($c['bg_dark'] ?? null),
            'fg' => self::color($c['fg'] ?? null), 'border' => self::color($c['border'] ?? null),
            'pad' => self::pick($c, 'pad', self::CARD_PADS, 'md'),
            'fit' => self::pick($c, 'fit', self::CARD_FITS, 'contain'),
            // زر «أضف للسلة» (TAS-2976): لونه لكل وضع (بلا لون = لون الهوية)، ومصمت أو بإطار، وشكل زواياه (auto = شكل أزرار المتجر)
            'btn_bg' => self::color($c['btn_bg'] ?? null), 'btn_bg_dark' => self::color($c['btn_bg_dark'] ?? null),
            'btn' => self::pick($c, 'btn', self::CARD_BTN_STYLES, 'solid'),
            'btn_shape' => self::pick($c, 'btn_shape', self::CARD_BTN_SHAPES, 'auto'),
        ];
    }

    /** عبارات الخدمات الظاهرة الآن بلغة الزائر */
    public static function perkTexts(OnlineStore $store, array $perks, $zones, string $cur): array
    {
        if (! $perks['on']) {
            return [];
        }
        $en = app()->isLocale('en');
        $f = fn ($v) => number_format((float) $v, 2);
        $out = array_map(fn ($i) => $en && $i['text_en'] ? $i['text_en'] : $i['text'], $perks['items']);
        $a = $perks['auto'];
        if ($a['pickup'] && $store->pickup) {
            $out[] = __('استلام من الفرع');
        }
        if ($a['delivery'] && $store->delivery) {
            if ($zones->isNotEmpty()) {
                $min = $zones->min(fn ($z) => (float) $z->fee);
                $from = $min > 0 ? ($zones->max(fn ($z) => (float) $z->fee) > $min ? __('من :amount', ['amount' => $f($min).' '.$cur]) : $f($min).' '.$cur) : __('مجاني لبعض المناطق');
                $n = $zones->count();
                $out[] = ($en ? 'Delivery to '.$n.' '.($n === 1 ? 'area' : 'areas') : 'توصيل لـ '.$n.' '.($n > 2 ? 'مناطق' : 'منطقة')).' · '.$from;
            } else {
                $out[] = ((float) $store->delivery_fee ? __('توصيل :amount', ['amount' => $f($store->delivery_fee).' '.$cur]) : __('توصيل مجاني'))
                    .($store->free_delivery_over !== null && (float) $store->delivery_fee ? ' · '.__('مجاني فوق :amount', ['amount' => $f($store->free_delivery_over)]) : '');
            }
        }
        if ($a['prep'] && $store->prep_minutes !== null) {
            $out[] = __('التجهيز خلال :minutes دقيقة تقريبًا', ['minutes' => $store->prep_minutes]);
        }
        if ($a['pay']) {
            $out[] = __('الدفع عند الاستلام');
        }
        if ($a['min'] && (float) $store->min_order) {
            $out[] = __('أقل طلب :amount', ['amount' => $f($store->min_order).' '.$cur]);
        }

        return $out;
    }

    /** نص الواجهة بلغة الزائر مع القيم الافتراضية */
    public static function introText(OnlineStore $store, array $i): array
    {
        $loc = fn ($k) => OnlineStore::localText($i, $k);

        return [
            'title' => $loc('title') ?? ($store->tagline ?: __('اطلب الآن واستلم بسهولة')),
            'text' => $loc('text') ?? $store->notice,
            'cta' => $i['cta_on'] ? ($loc('cta') ?? __('تسوّق الآن')) : null,
        ];
    }

    /**
     * لون الشعار في الرأس (طلب حسن #19): الصريح يُفرض في الوضعين. والتلقائي يعكس الشعار حسب حبره (كلاس logo-ink-dark/light
     * من Establishment::logoInk، وlogo-mono للأحادي) ولون خلفية الرأس لكل وضع: الداكن أبيض فوق الرأس الداكن، والفاتح أسود فوق الفاتح.
     */
    /** خيارات محرر الثيم العامة (TAS-4277): كلها من قوائم ثابتة، فلا يصل نص حر إلى الأنماط */
    public static function themeCss(array $s): string
    {
        $out = [];
        $b = 'body[data-store-body] ';
        $heads = $b.':is(.store-h,main h1,main h2,[data-store-title])';
        if ($f = $s['font_head'] ?? null) {
            // الحروف التي لا يغطيها خط العناوين (اللاتينية في خط النسخ) تأخذ خط النص لا خطًا مذيّلًا
            $named = $f === 'custom' ? "'StoreFont'" : implode(', ', array_filter(array_map('trim', explode(',', CustomTheme::FONTS[$f][1])), fn ($n) => ! in_array($n, ["'Times New Roman'", 'serif', 'sans-serif', 'system-ui'], true)));
            $out[] = $heads.'{font-family:'.$named.', var(--font-sans)}';
        }
        if (($s['weight'] ?? 'auto') !== 'auto') {
            $out[] = $heads.'{font-weight:'.$s['weight'].'!important}';
        }
        if ($r = self::UI_RADIUS_PX[$s['radius'] ?? ''] ?? null) {
            $out[] = $b.'.btn{border-radius:'.$r[0].'!important}'.$b.'.input{border-radius:'.$r[1].'!important}'.$b.'textarea.input{border-radius:'.($s['radius'] === 'pill' ? '.875rem' : $r[1]).'!important}';
        }
        if ($sh = self::UI_SHADOW_CSS[$s['shadow'] ?? ''] ?? null) {
            $out[] = $b.'.btn-primary{box-shadow:'.$sh.'!important}';
            $out[] = $b.'[data-store-header]{box-shadow:'.($s['shadow'] === 'none' ? 'none' : self::UI_SHADOW_CSS['soft']).'}';
        }
        if ($sp = self::SPACE_REM[$s['space'] ?? ''] ?? null) {
            $out[] = '.store-stack>:not(:last-child){margin-block-end:'.$sp.'rem!important}';
        }
        $g = $s['gradient'] ?? 'off';
        if (in_array($g, ['buttons', 'both'], true)) {
            $out[] = $b.'.btn-primary:not(:disabled){background-image:linear-gradient(135deg,var(--color-brand-600),color-mix(in srgb,var(--color-brand-600) 45%,var(--color-accent-600)));border-color:transparent}';
        }
        if (in_array($g, ['page', 'both'], true)) {
            $out[] = 'html:not(.dark) body[data-store-body]{background-image:linear-gradient(180deg,color-mix(in srgb,var(--color-brand-600) 12%,transparent),transparent 36rem)}';
            $out[] = '.dark body[data-store-body]{background-image:linear-gradient(180deg,color-mix(in srgb,var(--color-brand-600) 18%,transparent),transparent 36rem)}';
        }
        if ($m = self::MOTION_VARS[$s['motion'] ?? ''] ?? null) {
            $out[] = ':root{--mo-y:'.$m[0].';--mo-s:'.$m[1].';--mo-t:'.$m[2].'}';
        }

        return implode("\n", $out);
    }

    public static function logoToneCss(array $h): string
    {
        $img = '[data-store-header] .logo-img';
        $white = 'filter:brightness(0) invert(1)!important';
        $black = 'filter:brightness(0)!important';
        if (($h['logo_tone'] ?? 'auto') !== 'auto') {
            return $img.'{'.match ($h['logo_tone']) {
                'light' => $white, 'dark' => $black, default => 'filter:none!important'
            }.'}';
        }
        $out = '';
        foreach (['html:not(.dark) ' => $h['bg'] ?? null, '.dark ' => $h['bg_dark'] ?? null] as $pre => $bg) {
            if (! $bg) {
                continue; // رأس النظام: الفاتح أبيض، والداكن في app.css
            }
            $out .= CustomTheme::luminance($bg) < 0.4
                ? "$pre$img.logo-ink-dark,$pre$img.logo-mono{".$white."}$pre$img.logo-ink-light{filter:none!important}"
                : "$pre$img.logo-ink-light{".$black."}$pre$img.logo-mono{filter:none!important}";
        }

        return $out;
    }

    /** أنماط المتجر من الإعدادات: الخلفية والخط والأحجام والرأس والبطاقات */
    public static function css(array $design, ?OnlineStore $store = null): string
    {
        $s = $design['style'];
        $h = $design['header'];
        $c = $design['listing']['card'];
        $out = [];
        if ($s['scale'] !== 'md') {
            $out[] = 'html{font-size:'.self::TEXT_PX[$s['scale']].'px}';
        }
        // الخط الخاص (TAS-3771) أولًا، وخط Cairo بعده لأي حرف لا يغطيه الملف
        $stack = fn (string $f) => $f === 'custom' ? "'StoreFont', ".CustomTheme::FONTS['cairo'][1] : CustomTheme::FONTS[$f][1];
        if ($store && in_array('custom', [$s['font'], $s['font_head'] ?? null], true)) {
            $ext = pathinfo($s['font_file'], PATHINFO_EXTENSION);
            $out[] = "@font-face{font-family:'StoreFont';src:url('".$store->fontUrl($s['font_file'])."') format('".self::FONT_TYPES[$ext][1]."');font-display:swap}";
        }
        if ($s['font']) {
            $out[] = ":root{--font-sans:'SaudiRiyal', ".$stack($s['font']).'}';
        }
        if ($s['heading'] !== 'md') {
            $out[] = '.store-h{font-size:'.self::HEADING_REM[$s['heading']].'rem!important;line-height:1.3!important}';
        }
        if ($theme = self::themeCss($s)) {
            $out[] = $theme;
        }
        if ($s['bg']) {
            $out[] = 'html:not(.dark) body[data-store-body]{background-color:'.$s['bg'].'!important}';
        }
        if ($s['bg_dark']) {
            $out[] = '.dark body[data-store-body]{background-color:'.$s['bg_dark'].'!important}';
        }
        // لون الوضع الفاتح لا يظهر في الداكن (والعكس): بلا لون للوضع يتبع «الألوان والخط»
        foreach (['html:not(.dark) ' => [$h['bg'], $h['fg']], '.dark ' => [$h['bg_dark'], $h['fg_dark']]] as $pre => [$bg, $fg]) {
            if ($bg || $fg) {
                $fg ??= CustomTheme::onColor($bg);
                $out[] = $pre.'[data-store-header]{'.($bg ? 'background-color:'.$bg.'!important;border-color:color-mix(in srgb,'.$fg.' 14%,transparent)!important;' : '').'color:'.$fg.'!important;--tw-backdrop-blur: }';
                // روابط الأقسام في الرأس تتبع لون نصه، فلا يبقى الرمادي الثابت باهتًا فوق رأس داكن (TAS-4277)
                $out[] = $pre.'[data-store-header] :is(.store-cats-top,.store-bar-item){color:inherit!important}'.$pre.'[data-store-header] :is(.store-cats-top,.store-bar-item):is(:hover,.bg-slate-100){background-color:color-mix(in srgb,'.$fg.' 14%,transparent)!important}';
            }
        }
        $out[] = self::logoToneCss($h);
        if ($h['logo'] !== 'md') {
            [$px, $maxw, $row] = self::LOGO_PX[$h['logo']];
            $out[] = '[data-store-header] .logo-img{height:'.$px.'px!important;max-width:'.$maxw.'px!important}[data-store-header]>div{height:'.$row.'px!important}';
            $out[] = '@media (max-width:639px){[data-store-header] .logo-img{height:'.min($px, 44).'px!important}[data-store-header]>div{height:'.min($row, 64).'px!important}}';
        }
        if (isset(self::NAME_REM[$h['name_size']])) {
            [$wide, $phone] = self::NAME_REM[$h['name_size']];
            $out[] = '[data-store-header] [data-store-title]{font-size:'.$phone.'rem!important;line-height:1.3!important}@media (min-width:640px){[data-store-header] [data-store-title]{font-size:'.$wide.'rem!important}}';
        }
        foreach (['html:not(.dark) ' => $c['bg'], '.dark ' => $c['bg_dark']] as $pre => $bg) {
            if ($bg) {
                $out[] = $pre.'.store-card{background-color:'.$bg.'!important;color:'.($pre === '.dark ' ? CustomTheme::onColor($bg) : ($c['fg'] ?? CustomTheme::onColor($bg))).'}';
            }
        }
        if ($c['fg'] && ! $c['bg']) {
            $out[] = 'html:not(.dark) .store-card{color:'.$c['fg'].'}';
        }
        if ($c['border']) {
            $out[] = '.store-card{border-color:'.$c['border'].'!important}';
        }
        if ($c['pad'] !== 'md') {
            $out[] = '.store-card-body{padding:'.self::CARD_PAD_REM[$c['pad']].'rem!important}';
        }
        // زر «أضف للسلة» على البطاقة (لا يشمل «اختر الخيارات»)
        $btn = '.store-card [data-add]:not([data-add=""])';
        foreach (['html:not(.dark) ' => $c['btn_bg'], '.dark ' => $c['btn_bg_dark'] ?? $c['btn_bg']] as $pre => $color) {
            if ($color) {
                $out[] = $pre.$btn.($c['btn'] === 'outline'
                    ? '{background-color:transparent!important;border:1.5px solid '.$color.'!important;color:'.$color.'!important}'
                    : '{background-color:'.$color.'!important;border-color:'.$color.'!important;color:'.CustomTheme::onColor($color).'!important}');
            }
        }
        if ($c['btn'] === 'outline' && ! $c['btn_bg']) {
            $out[] = $btn.'{background-color:transparent!important;border:1.5px solid currentColor!important;color:inherit!important}';
        }
        if ($c['btn_shape'] !== 'auto') {
            $out[] = $btn.'{border-radius:'.self::CARD_BTN_RADIUS[$c['btn_shape']].'!important}';
        }
        if ($c['fit'] === 'cover') {
            $out[] = '.store-card-img,.store-card-img2{object-fit:cover!important;padding:0!important}';
        }

        return implode("\n", $out);
    }
}
