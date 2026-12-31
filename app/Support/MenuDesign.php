<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Services\StorePageBlocks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * تصميم المنيو الإلكتروني (TAS-2963): قالب جاهز يعدّله التاجر — الوضع والألوان لكل وضع، والخطان، وزوايا البطاقات وظلالها،
 * والغلاف (صورة أو فيديو قصير، والشعار في الوسط، والاسم والعبارة)، وشكل الأقسام والأصناف، وما يظهر على الصنف.
 * يُحفظ للمنشأة في establishments.settings.menu_design، ولكل فرع أن يخصص تصميمه (branches.menu_design، null = يتبع المنشأة).
 * يطبَّق على منيو الفرع /m/{token} ومنيو الطاولة /t/{token}.
 */
class MenuDesign
{
    public const TEMPLATES = [
        'classic' => 'كلاسيكي', 'modern' => 'عصري', 'luxe' => 'داكن فاخر', 'photo' => 'صور كبيرة', 'text' => 'قائمة نصية',
        'homemade' => 'حلويات منزلية', 'cafe' => 'مقهى دافئ', 'fastfood' => 'وجبات سريعة', 'heritage' => 'شعبي تراثي', 'grocery' => 'بقالة نظيفة', 'minimal' => 'بسيط جدًا', 'app' => 'تطبيق طلبات',
    ];

    public const TEMPLATE_HINTS = [
        'classic' => 'قائمة مرتبة بصورة صغيرة بجانب كل صنف، تناسب أغلب المطاعم.',
        'modern' => 'بطاقات بصور وأقسام بصور، وغلاف بالشعار في الوسط.',
        'luxe' => 'خلفية داكنة ولمسة ذهبية وخط النسخ للعناوين.',
        'photo' => 'صورة كبيرة لكل صنف، للمطاعم التي تعتمد على صور أطباقها.',
        'text' => 'أسماء وأسعار بلا صور مثل منيو المطاعم الراقية، والأقسام في قائمة جانبية.',
        'homemade' => 'اسم بخط زخرفي، وصور في أقواس، وشارة سعر بشكل وردة، وشريط مزايا ونقش مربعات.',
        'cafe' => 'ألوان البن وخط كوفي للعناوين، وصور مستديرة وسعر في دائرة.',
        'fastfood' => 'ألوان جريئة وخط عريض، وسعر على شريط فوق الصورة.',
        'heritage' => 'خط الرقعة وألوان ترابية، وصور دائرية ونجوم وأقواس.',
        'grocery' => 'شبكة نظيفة بأقسام مصورة، وشريط مزايا للتوصيل والطزاجة.',
        'minimal' => 'أبيض وأسود بلا زخارف، والأسماء والأسعار فقط بوضوح.',
        'app' => 'مثل تطبيقات الطلب: السلة وطريقة الطلب في الأعلى، وأقسام بصور، وتبويبات سفلية للطلبات والنقاط والحساب.',
    ];

    /** وضع العرض: زر يبدّل بين الفاتح والداكن، أو ثابت */
    public const MODES = ['toggle' => 'فاتح وداكن (زر للزبون)', 'light' => 'فاتح دائمًا', 'dark' => 'داكن دائمًا'];

    /** الألوان لكل وضع (null = ألوان النظام) */
    public const COLORS = ['bg' => 'الخلفية', 'card' => 'البطاقات', 'text' => 'النص', 'accent' => 'لون التمييز'];

    public const CATS = ['chips' => 'شرائح أعلى القائمة', 'grid' => 'شبكة بصور', 'side' => 'قائمة جانبية'];

    public const ITEMS = ['row' => 'صف بسعر وصورة صغيرة', 'card' => 'بطاقة بصورة', 'large' => 'صورة كبيرة', 'text' => 'نصية بلا صور',
        // TAS-3166: شبكة صور مربعة بعمودين، وقائمة مدمجة، وبطاقات أفقية بالتمرير لكل قسم، ومجلة بصورة كبيرة بالتناوب
        'tile' => 'شبكة صور بعمودين', 'compact' => 'قائمة مدمجة', 'carousel' => 'بطاقات أفقية بالتمرير', 'magazine' => 'مجلة بالتناوب'];

    public const RADII = ['none' => ['بلا', 0], 'sm' => ['خفيفة', 6], 'md' => ['متوسطة', 12], 'lg' => ['كبيرة', 18], 'xl' => ['دائرية', 28]];

    public const SHADOWS = ['none' => ['بلا', 'none'], 'soft' => ['خفيف', '0 1px 2px rgb(0 0 0 / .06), 0 4px 14px rgb(0 0 0 / .06)'], 'strong' => ['بارز', '0 2px 6px rgb(0 0 0 / .1), 0 14px 34px rgb(0 0 0 / .14)']];

    public const COVER_HEIGHTS = ['sm' => ['منخفض', 170], 'md' => ['متوسط', 250], 'lg' => ['مرتفع', 360]];

    /** ما يظهر على الصنف */
    public const SHOW = ['images' => 'صور الأصناف', 'desc' => 'الوصف والمكونات', 'cal' => 'السعرات', 'popular_row' => 'قسم «الأكثر طلبًا»', 'price_note' => 'سطر العملة والضريبة أسفل المنيو'];

    /** الشارات: popular تُحسب من المبيعات، والباقي من وسوم الصنف (other = بقية الوسوم مثل نباتي وتوصية الشيف) */
    public const BADGES = ['new' => 'جديد', 'popular' => 'الأكثر طلبًا', 'spicy' => 'حار', 'other' => 'بقية الوسوم (نباتي، توصية الشيف…)'];

    public const TEXT_MAX = 60;

    public const TAGLINE_MAX = 140;

    public const IMAGE_KB = 6144;

    /** خطوط العناوين الزخرفية (TAS-2973): ملفات محلية في public/fonts، والعربية تتبع الخط العربي المناسب */
    public const DISPLAY_FONTS = [
        'playfair' => ['Playfair Display (زخرفي لاتيني)', "'Playfair Display', 'Amiri', Georgia, serif"],
        'amiri' => ['أميري (نسخ)', "'Amiri', 'Noto Naskh Arabic', Georgia, serif"],
        'ruqaa' => ['الرقعة', "'Aref Ruqaa', 'Amiri', serif"],
        'kufi' => ['ريم كوفي', "'Reem Kufi', 'Cairo', sans-serif"],
        'lalezar' => ['Lalezar (عريض)', "'Lalezar', 'Cairo', sans-serif"],
    ];

    /** ملفات كل خط زخرفي: [العائلة، المجلد، الأوزان، فيه مائل لاتيني] */
    private const FONT_FILES = [
        'playfair' => ['Playfair Display', 'playfair-display', ['latin' => [400, 700]], true],
        'amiri' => ['Amiri', 'amiri', ['arabic' => [400, 700], 'latin' => [400, 700]], true],
        'ruqaa' => ['Aref Ruqaa', 'aref-ruqaa', ['arabic' => [400, 700], 'latin' => [400, 700]], false],
        'kufi' => ['Reem Kufi', 'reem-kufi', ['arabic' => [400, 700], 'latin' => [400, 700]], false],
        'lalezar' => ['Lalezar', 'lalezar', ['arabic' => [400], 'latin' => [400]], false],
    ];

    /** شكل الغلاف: شريط بلون أو صورة، أو الاسم على خلفية الصفحة */
    public const COVER_STYLES = ['banner' => 'شريط بصورة أو لون', 'plain' => 'على خلفية الصفحة'];

    /** الاسم على الغلاف: «تلقائي» يخفيه حين يظهر الشعار ولم يُكتب اسم للغلاف، لأن الشعار يحمل الاسم غالبًا (BUG-3560) */
    public const COVER_NAMES = ['auto' => 'تلقائي', 'show' => 'إظهار', 'hide' => 'إخفاء'];

    /** حجم الشعار على الغلاف: [الاسم، الارتفاع على الجوال، الارتفاع على الشاشة الكبيرة] بالبكسل */
    public const LOGO_SIZES = ['sm' => ['صغير', 56, 64], 'md' => ['متوسط', 80, 96], 'lg' => ['كبير', 112, 136]];

    /** إطار الشعار: بلا إطار يعرض الشعار بنسبته الأصلية بلا خلفية ولا قص */
    public const LOGO_FRAMES = ['none' => 'بلا إطار', 'card' => 'بطاقة بيضاء', 'circle' => 'دائرة'];

    /** محاذاة محتوى الغلاف */
    public const COVER_ALIGNS = ['center' => 'في الوسط', 'start' => 'في البداية'];

    /** صورة الغلاف: تملأ الشريط (قد يُقص طرفها) أو تظهر كاملة */
    public const COVER_FITS = ['cover' => 'تملأ الغلاف', 'contain' => 'تظهر كاملة'];

    /** إطار صورة الصنف */
    public const FRAMES = ['none' => 'عادي', 'arch' => 'قوس', 'circle' => 'دائرة', 'rounded' => 'زوايا مستديرة'];

    /** شارة السعر */
    public const PRICES = ['plain' => 'نص', 'flower' => 'وردة', 'circle' => 'دائرة', 'ribbon' => 'شريط'];

    public const PRICE_POS = ['start' => 'زاوية الصورة (البداية)', 'end' => 'زاوية الصورة (النهاية)', 'name' => 'بجانب الاسم', 'under' => 'تحت الاسم', 'row' => 'مقابل زر الإضافة'];

    /** حجم السعر وعملته (TAS-3638): auto = الرمز ⃁ للنص و«ريال» للأشكال كما كان */
    public const PRICE_SIZES = ['sm' => 'صغير', 'md' => 'عادي', 'lg' => 'كبير'];

    public const PRICE_CURRENCY = ['auto' => 'تلقائي', 'symbol' => 'رمز العملة ⃁', 'text' => 'كلمة «ريال»'];

    /** بطاقة الصنف: صندوق بلون البطاقات، أو مفتوحة على خلفية الصفحة */
    public const CARD_STYLES = ['box' => 'بطاقة', 'open' => 'مفتوحة بلا صندوق'];

    public const BACKGROUNDS = ['plain' => 'لون واحد', 'glow' => 'إضاءة ناعمة', 'gradient' => 'تدرج', 'gingham' => 'مربعات', 'dots' => 'نقاط', 'lines' => 'خطوط مائلة', 'image' => 'صورة'];

    /** كتل الصفحة التي يرتبها التاجر (الغلاف أولًا والزخرفة السفلية أخيرًا دائمًا) */
    public const BLOCKS = ['ways' => 'طرق الطلب', 'search' => 'البحث', 'contact' => 'أيقونات التواصل', 'slides' => 'شرائح الصور', 'features' => 'شريط المزايا', 'popular' => 'الأكثر طلبًا', 'offers' => 'العروض المختارة', 'builder' => 'اصنع علبتك', 'cats' => 'شبكة الأقسام', 'note' => 'نص حر', 'menu' => 'الأصناف'];

    /** الكتل التي أُضيفت بعد حفظ تصاميم قائمة (TAS-3046): تُوضع في أول الصفحة إن غابت عن ترتيب محفوظ */
    private const LEAD_BLOCKS = ['ways', 'search', 'contact'];

    /** كتل TAS-3166: تُدرج قبل أول كتلة تليها في الترتيب الافتراضي */
    private const LATE_BLOCKS = ['slides', 'offers', 'builder'];

    /** «اصنع علبتك» في المنيو (TAS-4283): أصناف قسم واحد على سير أو فاترينة، يسحبها الزبون إلى وعاء بالشكل المختار ثم يضيفه إلى السلة */
    public const BUILDER_TEXT_MAX = 200;

    /** أسلوب عرض كتل الأصناف في الرئيسية (TAS-3166) */
    public const BLOCK_STYLES = ['row' => 'شريط أفقي بالتمرير', 'grid' => 'شبكة بطاقات', 'list' => 'قائمة صفوف'];

    /** الكتل التي لها أسلوب عرض */
    public const STYLED_BLOCKS = ['popular', 'offers'];

    /** شرائح الصور أعلى الرئيسية (TAS-3166) */
    public const SLIDES_MAX = 6;

    public const SLIDE_SHAPES = ['wide' => 'عريضة 16:7', 'banner' => 'شريط 3:1', 'square' => 'مربعة بالتمرير'];

    /** العروض المختارة: أصناف يختارها التاجر بعنوان يكتبه */
    public const OFFERS_MAX = 12;

    /** «الأكثر طلبًا» (TAS-3636): أصنافه تلقائيًا من مبيعات الفرع أو يختارها التاجر، وعددها، وعنوانها */
    public const POPULAR_SOURCES = ['auto' => 'تلقائيًا من مبيعات آخر 30 يومًا', 'manual' => 'أصناف أختارها بنفسي'];

    /** طريقة عرض «الأكثر طلبًا»: قسم أول بين الأقسام بشريحته وبطاقات الأصناف نفسها، أو كتلة مستقلة في ترتيب الصفحة */
    public const POPULAR_AS = ['cat' => 'أول قسم بين الأقسام', 'block' => 'كتلة مستقلة في الصفحة'];

    public const POPULAR_MAX = 12;

    /** عرض الأقسام (TAS-3046): كل الأقسام بالتمرير، أو القسم المختار وحده */
    public const CAT_MODES = ['scroll' => 'كل الأقسام بالتمرير', 'single' => 'القسم المختار وحده'];

    /** زر + على بطاقة الصنف (TAS-3156): يضيف مباشرة (وما فيه اختيار إجباري يُفتح)، أو يفتح التفاصيل كالضغط على البطاقة */
    /**
     * شكل الصفحة (TAS-3157، ووسّعته TAS-3166): منيو بصفحة واحدة، أو نمط تطبيقات الطلب بشريط علوي فيه السلة وتبويبات سفلية،
     * أو أنماط جاهزة تضبط شكل الأصناف والأقسام (LAYOUT_SETS) ويبقى للتاجر أن يغيّرها بعد ذلك.
     */
    public const LAYOUTS = ['page' => 'صفحة منيو', 'app' => 'نمط تطبيقات الطلب', 'grid' => 'شبكة صور كبيرة', 'compact' => 'قائمة مدمجة', 'cards' => 'بطاقات أفقية', 'magazine' => 'مجلة'];

    public const LAYOUT_HINTS = [
        'page' => 'كل الأقسام في صفحة واحدة بالشكل الذي تختاره للأصناف.',
        'app' => 'السلة وطريقة الطلب في الأعلى، وتبويبات سفلية للطلبات والنقاط والحساب.',
        'grid' => 'صورة مربعة كبيرة لكل صنف في عمودين، مثل متاجر الجوال.',
        'compact' => 'أسماء وأسعار متقاربة بصورة صغيرة، لقوائم فيها أصناف كثيرة.',
        'cards' => 'كل قسم شريط بطاقات يمرره الزبون أفقيًا.',
        'magazine' => 'صورة كبيرة بجانب الوصف، يمينًا ويسارًا بالتناوب.',
    ];

    /** ما يضبطه كل نمط عند اختياره (التاجر يغيّره بعدها). الأنماط الجديدة على هيكل الصفحة الواحدة، وapp وحده بالتبويبات */
    public const LAYOUT_SETS = [
        'page' => [],
        'app' => ['cats' => 'grid', 'items' => 'card'],
        'grid' => ['cats' => 'chips', 'items' => 'tile', 'art' => ['image' => 'auto', 'add_pos' => 'corner']],
        'compact' => ['cats' => 'chips', 'items' => 'compact', 'art' => ['image' => 'auto', 'add_pos' => 'row']],
        'cards' => ['cats' => 'chips', 'items' => 'carousel', 'art' => ['image' => 'auto', 'add_pos' => 'corner']],
        'magazine' => ['cats' => 'chips', 'items' => 'magazine', 'art' => ['image' => 'auto', 'add_pos' => 'below']],
    ];

    /** تبويبات نمط التطبيقات، والرئيسية دائمًا. account هو «المزيد» (TAS-3408): الحساب والعناوين والمحفظة واللغة والتواصل، وبقي مفتاحه لإعدادات التجار المحفوظة */
    public const TABS = ['home' => 'الرئيسية', 'orders' => 'طلباتي', 'points' => 'النقاط', 'account' => 'المزيد'];

    /** أيقونات التبويبات الافتراضية (من مكتبة الأيقونات، ويختار التاجر غيرها) */
    public const TAB_ICONS = ['home' => 't-home', 'orders' => 't-receipt', 'points' => 't-star', 'account' => 't-menu-2'];

    public const TABS_STYLES = ['both' => 'أيقونة واسم', 'icons' => 'أيقونات فقط', 'labels' => 'أسماء فقط'];

    /**
     * الشريط السفلي (TAS-3412): أشكاله ومؤشر النشط وظله وارتفاعه وحجم أيقوناته من خيارات شريط المتجر الإلكتروني نفسها (OnlineStore::NAV_*)،
     * ويُرسم بأنماطه (store.bnav-css). والزر الأوسط: بلا، أو السلة (حين الطلب مفعّل)، أو الشعار يعيد إلى الرئيسية.
     */
    public const NAV_CENTER = ['none' => 'بلا زر أوسط', 'cart' => 'السلة', 'logo' => 'الشعار'];

    /** حد أسماء التبويبات التي يكتبها التاجر */
    public const NAV_LABEL_MAX = 16;

    /** عبارة حقل البحث (TAS-3682): الافتراضية، أو ثابتة يكتبها التاجر، أو عبارات تتبدّل بحركة كتابة أو انزلاق */
    public const SEARCH_HINT_MODES = ['default' => 'الافتراضية', 'fixed' => 'عبارة ثابتة', 'rotate' => 'عبارات متحركة'];

    public const SEARCH_HINT_SOURCES = ['custom' => 'عبارات أكتبها', 'popular' => 'من الأصناف الأكثر طلبًا'];

    public const SEARCH_HINT_EFFECTS = ['type' => 'كتابة حرفًا حرفًا', 'slide' => 'انزلاق'];

    public const SEARCH_HINT_SPEEDS = ['slow' => 'بطيئة', 'normal' => 'متوسطة', 'fast' => 'سريعة'];

    /** مدة بقاء كل عبارة بالمللي ثانية لكل سرعة */
    public const SEARCH_HINT_MS = ['slow' => 4200, 'normal' => 3000, 'fast' => 2000];

    public const SEARCH_HINT_MAX = 40;

    public const SEARCH_HINT_COUNT = 6;

    /** أعلى عدم شفافية للشريط الزجاجي، والقيمة التي يأخذها حين يختاره التاجر من شكل معتم (TAS-3681) */
    public const GLASS_OPACITY_MAX = 85;

    public const GLASS_OPACITY = 72;

    /** ارتفاع الشريط بالـ rem لكل ارتفاع، ومنه المسافة السفلية للصفحة */
    public const NAV_HEIGHT_REM = ['compact' => 3.5, 'normal' => 4, 'tall' => 4.75];

    public const BOTTOMNAV = ['style' => 'docked', 'active' => 'color', 'bg' => null, 'accent' => null, 'fg' => null, 'opacity' => 96, 'radius' => 24, 'height' => 'normal',
        'icon_size' => 'md', 'shadow' => 'none', 'border' => true, 'inset' => 12, 'center' => 'none', 'raised' => false, 'names' => []];

    /** الشريط العلوي (TAS-3166): ما يظهر فيه بالترتيب، وشكله */
    public const HEADER_ITEMS = ['logo' => 'الشعار', 'name' => 'الاسم', 'ways' => 'طريقة الطلب', 'search' => 'البحث', 'cart' => 'السلة', 'points' => 'النقاط', 'account' => 'تسجيل الدخول والحساب', 'lang' => 'اللغة والوضع الداكن'];

    /** custom (TAS-3392): خلفية الشريط ونصه بلونين يختارهما التاجر */
    public const HEADER_STYLES = ['solid' => 'ثابت بلون الصفحة', 'transparent' => 'شفاف فوق الغلاف', 'accent' => 'بلون التمييز', 'custom' => 'لون تختاره'];

    /** شكل بطاقة الصنف (TAS-3166): الصورة وموضع زر الإضافة. auto = حسب شكل الأصناف */
    public const CARD_IMAGES = ['auto' => 'حسب شكل الأصناف', 'large' => 'صورة كبيرة', 'side' => 'صورة جانبية', 'none' => 'بلا صورة'];

    public const ADD_POS = ['row' => 'بجانب السعر', 'corner' => 'على زاوية الصورة', 'below' => 'زر عريض أسفل البطاقة', 'none' => 'بلا زر (الضغط يفتح الصنف)'];

    public const ADD_BUTTONS = ['add' => 'يضيف إلى السلة مباشرة', 'open' => 'يفتح تفاصيل الصنف'];

    /** موضع البحث: ثابت في الشريط العلوي، أو كتلة في الصفحة بترتيبها، أو بلا بحث */
    public const SEARCH_POS = ['header' => 'في الشريط العلوي', 'page' => 'في الصفحة بترتيبها', 'off' => 'بلا بحث'];

    /** أزرار طريقة الطلب (طلب حسن 12/12): في الصفحة بترتيبها، أو بلا أزرار فيختارها الزبون عند إتمام الطلب */
    public const WAYS_POS = ['page' => 'في الصفحة قبل اختيار الأصناف', 'off' => 'تُختار عند إتمام الطلب'];

    /** أيقونة بطاقة الطريقة (TAS-3402): بجوار الاسم افتراضيًا، أو فوقه، أو بلا أيقونة */
    public const WAYS_ICON = ['side' => 'بجوار الاسم', 'top' => 'فوق الاسم', 'none' => 'بلا أيقونة'];

    /**
     * العبارة (TAS-3392): مكانها وشكلها. «تلقائي» يضعها في الغلاف إن كان فيه شعار أو اسم أو صورة، وإلا شريطًا أعلى الصفحة،
     * فلا تبقى سطرًا رماديًا معزولًا فوق الشريط العلوي. والشريط يأخذ لون العلامة أو لونًا خفيفًا منها أو إطارًا.
     */
    public const TAGLINE_POS = ['auto' => 'تلقائي', 'bar' => 'شريط أعلى الصفحة', 'header' => 'في الشريط العلوي تحت الاسم', 'cover' => 'في الغلاف', 'off' => 'مخفية'];

    public const TAGLINE_STYLES = ['brand' => 'بلون العلامة', 'soft' => 'لون خفيف من العلامة', 'outline' => 'بإطار', 'plain' => 'نص فقط'];

    public const TAGLINE_SHAPES = ['full' => 'بعرض الشاشة', 'inset' => 'كبسولة بهامش'];

    /**
     * الهوية والأزرار والحقول (TAS-3392)، كما في تصميم المتجر الإلكتروني: شكل الأزرار ونمطها، وشرائح الأقسام،
     * وزر اللغة، وحقول الإدخال (الجوال ورمز التحقق والاسم)، ولون الشريط العلوي المخصص.
     */
    public const BUTTON_SHAPES = ['pill' => 'كبسولة', 'rounded' => 'زوايا مستديرة', 'square' => 'زوايا حادة'];

    /** نصف قطر كل شكل بالبكسل */
    public const BUTTON_RADII = ['pill' => 999, 'rounded' => 12, 'square' => 4];

    public const BUTTON_STYLES = ['fill' => 'ممتلئ بلون العلامة', 'soft' => 'لون خفيف', 'outline' => 'بإطار'];

    public const CHIP_STYLES = ['outline' => 'بإطار', 'soft' => 'خلفية خفيفة', 'underline' => 'خط تحت المختار'];

    public const LANG_STYLES = ['pill' => 'كبسولة بأيقونة واسم اللغة', 'full' => 'أيقونة واسم اللغة بلا إطار', 'icon' => 'أيقونة فقط', 'text' => 'اسم اللغة فقط'];

    public const FIELD_STYLES = ['boxed' => 'صندوق بإطار واضح', 'filled' => 'خلفية بلا إطار', 'line' => 'خط سفلي'];

    public const UI = ['buttons' => 'pill', 'btn_style' => 'fill', 'chips' => 'outline', 'lang' => 'pill', 'fields' => 'boxed'];

    /** إطار شعار الشريط العلوي: بلا إطار يعرض الشعار بلا خلفية (طلب حسن 12/12) */
    public const HEADER_LOGO_FRAMES = ['none' => 'بلا إطار', 'card' => 'مربع أبيض', 'circle' => 'دائرة بيضاء'];

    /** موضع أيقونات التواصل */
    public const CONTACT_POS = ['page' => 'في الصفحة بترتيبها', 'footer' => 'أسفل المنيو', 'off' => 'مخفية'];

    /** شكل أيقونات التواصل (TAS-3059): شعار كل منصة بلونها الرسمي، أو بلون المنيو كما كانت */
    public const CONTACT_STYLES = ['brand' => 'بألوان المنصات', 'accent' => 'بلون المنيو'];

    /** وسائل التواصل: [الاسم، النوع] — tel رقم، url رابط، والباقي اسم مستخدم (أو رابط يُستخرج منه) */
    public const CONTACTS = [
        'whatsapp' => ['واتساب', 'tel'], 'phone' => ['الاتصال', 'tel'], 'instagram' => ['إنستغرام', 'handle'], 'snapchat' => ['سناب شات', 'handle'],
        'tiktok' => ['تيك توك', 'handle'], 'x' => ['إكس', 'handle'], 'website' => ['الموقع الإلكتروني', 'url'],
    ];

    /** شعار المنيو: شعار المنشأة، أو شعار خاص بالمنيو (هوية الفرع الخاصة تتقدم عليهما) */
    public const LOGO_SOURCES = ['brand' => 'شعار المنشأة', 'own' => 'شعار خاص بالمنيو'];

    public const FEATURES_MAX = 4;

    public const FEATURE_MAX = 40;

    /** تنسيق شريط المزايا (TAS-3123): الخلفية والشكل وحجم الأيقونة وعدد المزايا في الصف */
    /** شكل الشريط (TAS-3411): بطاقة بخلفية، أو إطار بلا خلفية، أو المزايا مباشرة على خلفية الصفحة */
    public const FEATURE_BG = ['tint' => 'بطاقة بلون خفيف', 'color' => 'بطاقة بلون تختاره', 'border' => 'إطار بلا خلفية', 'none' => 'بلا خلفية ولا إطار'];

    public const FEATURE_SHAPES = ['pill' => 'كبسولة', 'rounded' => 'زوايا مستديرة', 'square' => 'زوايا حادة'];

    /** المفتاح => [الاسم، كلاسات الأيقونة أو الصورة] */
    public const FEATURE_ICON_SIZES = ['sm' => ['صغير', 'size-5 sm:size-6'], 'md' => ['متوسط', 'size-7 sm:size-8'], 'lg' => ['كبير', 'size-10 sm:size-12']];

    public const FEATURE_ROWS = ['auto' => 'كلها في صف واحد', '2' => 'ميزتان في الصف', '3' => '3 مزايا في الصف', '4' => '4 مزايا في الصف'];

    /** بلا خلفية افتراضيًا (طلب حسن 20/12): الشريط على خلفية الصفحة بفواصله */
    public const FEATURE_STYLE = ['bg' => 'none', 'bg_color' => null, 'shape' => 'pill', 'dividers' => true, 'icon_color' => null, 'text_color' => null, 'icon_size' => 'md', 'per_row' => 'auto'];

    public const NOTE_MAX = 300;

    public const PRICE_NOTE_MAX = 120;

    /** نماذج مزايا تملأ الشريط الفارغ عند اختيار قالب فيه مزايا */
    private const FEATURE_SAMPLES = [
        'homemade' => [['home', 'محضّر منزليًا بكل حب', 'Homemade with love'], ['cookie', 'قوام طري ومقرمش', 'Soft and crunchy'], ['diamond', 'مكونات عالية الجودة', 'Premium ingredients']],
        'grocery' => [['truck', 'توصيل سريع', 'Fast delivery'], ['leaf', 'منتجات طازجة يوميًا', 'Fresh every day'], ['shield', 'دفع آمن', 'Secure payment']],
        'cafe' => [['coffee', 'محمصة بعناية', 'Carefully roasted'], ['croissant', 'مخبوزات طازجة', 'Fresh pastries'], ['heart', 'مكانك المفضل', 'Your favourite spot']],
    ];

    public const VIDEO_KB = 12288;

    public const BASE = [
        'template' => 'classic', 'mode' => 'toggle',
        'light' => ['bg' => null, 'card' => null, 'text' => null, 'accent' => null],
        'dark' => ['bg' => null, 'card' => null, 'text' => null, 'accent' => null],
        'font' => 'cairo', 'font_head' => 'cairo', 'radius' => 'lg', 'shadow' => 'none',
        'cover' => ['on' => false, 'image' => null, 'video' => null, 'logo' => true, 'title' => null, 'title_en' => null, 'tagline' => null, 'tagline_en' => null, 'height' => 'md', 'overlay' => 40, 'style' => 'banner', 'spaced' => false, 'name' => 'auto', 'logo_size' => 'md', 'logo_frame' => 'none', 'align' => 'center', 'fit' => 'cover'],
        'cats' => 'chips', 'items' => 'row',
        'show' => ['images' => true, 'desc' => true, 'cal' => true, 'popular_row' => true, 'price_note' => false],
        'badges' => ['new' => true, 'popular' => true, 'spicy' => true, 'other' => true],
        // المنيو الإبداعي (TAS-2973)
        'font_title' => null,
        'art' => ['frame' => 'none', 'card' => 'box', 'price' => 'plain', 'price_pos' => 'start', 'price_size' => 'md', 'price_cur' => 'auto', 'name2' => false, 'icons' => true, 'strokes' => false, 'image' => 'auto', 'add_pos' => 'row'],
        'decor' => ['top' => 'none', 'bottom' => 'none'],
        'bg' => ['kind' => 'plain', 'image' => null],
        'features' => ['on' => false, 'items' => [], 'style' => self::FEATURE_STYLE],
        'note' => ['text' => null, 'text_en' => null],
        // نص سطر العملة أسفل المنيو بالعربية والإنجليزية، والفارغ = النص التلقائي حسب الضريبة (TAS-3680)
        'price_note' => ['text' => null, 'text_en' => null],
        'order' => ['ways', 'search', 'contact', 'slides', 'features', 'popular', 'offers', 'builder', 'cats', 'note', 'menu'],
        // TAS-3046
        'cats_mode' => 'scroll', 'search' => 'header', 'add_button' => 'add', 'ways_pos' => 'page', 'ways_icon' => 'side',
        'layout' => 'page', 'tabs' => ['home', 'orders', 'points', 'account'],
        // TAS-3166
        'tab_icons' => self::TAB_ICONS, 'tabs_style' => 'both',
        // TAS-3412: المنيوهات القائمة على الشكل الملتصق نفسه
        'bottomnav' => self::BOTTOMNAV,
        'header' => ['items' => ['logo', 'name', 'ways', 'search', 'cart', 'points', 'account', 'lang'], 'style' => 'solid', 'logo_frame' => 'none', 'bg' => null, 'text' => null],
        // TAS-3392
        'tagline' => ['pos' => 'auto', 'style' => 'brand', 'shape' => 'full', 'icon' => true],
        'ui' => self::UI,
        'slides' => ['items' => [], 'shape' => 'wide'],
        'offers' => ['title' => null, 'title_en' => null, 'ids' => []],
        // بلا قسم لا تظهر الكتلة
        'builder' => ['category' => null, 'title' => null, 'title_en' => null, 'text' => null, 'text_en' => null, 'shape' => 'cookie', 'stage' => 'belt', 'slots' => 6, 'till' => 'register', 'fill' => 'full'],
        'popular' => ['as' => 'cat', 'source' => 'auto', 'ids' => [], 'limit' => 6, 'title' => null, 'title_en' => null],
        // TAS-3682
        'search_hint' => ['mode' => 'default', 'text' => null, 'text_en' => null, 'source' => 'custom', 'phrases' => [], 'phrases_en' => [], 'effect' => 'type', 'speed' => 'normal'],
        'block_style' => ['popular' => 'row', 'offers' => 'row'],
        'contact' => ['pos' => 'page', 'style' => 'brand', 'map' => true, 'whatsapp' => null, 'phone' => null, 'instagram' => null, 'snapchat' => null, 'tiktok' => null, 'x' => null, 'website' => null],
        'logo' => ['src' => 'brand', 'image' => null],
    ];

    /** إعدادات كل قالب (تُدمج فوق BASE، ومحتوى الغلاف من نصوص ووسائط يبقى كما هو عند تبديل القالب) */
    public const PRESETS = [
        'classic' => [],
        'modern' => [
            'light' => ['bg' => '#f1f4f6', 'card' => '#ffffff', 'text' => '#0f1720', 'accent' => '#0f766e'],
            'dark' => ['bg' => '#06110f', 'card' => '#0f1f1c', 'text' => '#eef6f4', 'accent' => '#5eead4'],
            'radius' => 'xl', 'shadow' => 'soft', 'cats' => 'grid', 'items' => 'card', 'cover' => ['on' => true, 'logo' => true, 'height' => 'md', 'overlay' => 45],
            'bottomnav' => ['style' => 'glass', 'active' => 'pill', 'opacity' => 60, 'shadow' => 'soft'],
        ],
        'luxe' => [
            'mode' => 'dark',
            'light' => ['bg' => '#f7f3ea', 'card' => '#fffdf8', 'text' => '#1c1917', 'accent' => '#8a6a1f'],
            'dark' => ['bg' => '#0b0b0c', 'card' => '#151517', 'text' => '#f3efe6', 'accent' => '#c9a24b'],
            'font_head' => 'naskh', 'radius' => 'sm', 'shadow' => 'none', 'cats' => 'chips', 'items' => 'row', 'cover' => ['on' => true, 'logo' => true, 'height' => 'lg', 'overlay' => 60],
            'bottomnav' => ['style' => 'island', 'active' => 'dot', 'shadow' => 'strong'],
        ],
        'photo' => [
            'light' => ['bg' => '#fafafa', 'card' => '#ffffff', 'text' => '#18181b', 'accent' => '#e11d48'],
            'dark' => ['bg' => '#0a0a0a', 'card' => '#18181b', 'text' => '#f4f4f5', 'accent' => '#fb7185'],
            'radius' => 'xl', 'shadow' => 'strong', 'cats' => 'chips', 'items' => 'large', 'cover' => ['on' => true, 'logo' => true, 'height' => 'sm', 'overlay' => 35],
        ],
        'text' => [
            'light' => ['bg' => '#fbf8f1', 'card' => '#fbf8f1', 'text' => '#1f1b16', 'accent' => '#7c4a2d'],
            'dark' => ['bg' => '#14110d', 'card' => '#14110d', 'text' => '#f1ebe0', 'accent' => '#dba97e'],
            'font' => 'naskh', 'font_head' => 'naskh', 'radius' => 'none', 'shadow' => 'none', 'cats' => 'side', 'items' => 'text',
            'show' => ['images' => false, 'popular_row' => false],
        ],
        // مثل صورة Cookie Me: اسم زخرفي وسطر بحروف متباعدة، وأقواس، وشارة وردة، وشريط مزايا، ومربعات بفيونكة
        'homemade' => [
            'light' => ['bg' => '#f2e4d8', 'card' => '#f8ede4', 'text' => '#4a2c21', 'accent' => '#9b5f4b'],
            'dark' => ['bg' => '#1d1411', 'card' => '#2a1d18', 'text' => '#f4e6dc', 'accent' => '#e6b3a0'],
            'font_head' => 'amiri', 'font_title' => 'playfair', 'radius' => 'xl', 'shadow' => 'none', 'cats' => 'chips', 'items' => 'card',
            'cover' => ['on' => true, 'logo' => false, 'style' => 'plain', 'spaced' => true, 'height' => 'sm'],
            'art' => ['frame' => 'arch', 'card' => 'open', 'price' => 'flower', 'price_pos' => 'start', 'name2' => true, 'icons' => true, 'strokes' => true],
            'decor' => ['top' => 'bow', 'bottom' => 'gingham_bow'], 'bg' => ['kind' => 'glow'], 'features' => ['on' => true],
            'show' => ['popular_row' => false], 'order' => ['popular', 'cats', 'note', 'menu', 'features'],
        ],
        'cafe' => [
            'light' => ['bg' => '#f4eee8', 'card' => '#fffaf5', 'text' => '#2b2118', 'accent' => '#7a5236'],
            'dark' => ['bg' => '#14100c', 'card' => '#1f1913', 'text' => '#f4eee8', 'accent' => '#d6a77a'],
            'font_head' => 'kufi', 'font_title' => 'kufi', 'radius' => 'lg', 'shadow' => 'soft', 'cats' => 'chips', 'items' => 'card',
            'cover' => ['on' => true, 'logo' => true, 'style' => 'plain', 'spaced' => true, 'height' => 'sm'],
            'art' => ['frame' => 'rounded', 'card' => 'box', 'price' => 'circle', 'price_pos' => 'end', 'name2' => true, 'icons' => true],
            'decor' => ['top' => 'leaves'], 'bg' => ['kind' => 'glow'], 'features' => ['on' => true],
            'bottomnav' => ['style' => 'floating', 'active' => 'expand', 'shadow' => 'soft', 'radius' => 20],
        ],
        'fastfood' => [
            'light' => ['bg' => '#fff7ed', 'card' => '#ffffff', 'text' => '#1c1917', 'accent' => '#dc2626'],
            'dark' => ['bg' => '#140b09', 'card' => '#221412', 'text' => '#fff7ed', 'accent' => '#f87171'],
            'font_head' => 'lalezar', 'font_title' => 'lalezar', 'radius' => 'lg', 'shadow' => 'strong', 'cats' => 'chips', 'items' => 'card',
            'cover' => ['on' => true, 'logo' => true, 'height' => 'sm', 'overlay' => 40],
            'art' => ['frame' => 'rounded', 'card' => 'box', 'price' => 'ribbon', 'price_pos' => 'end', 'icons' => true],
            'bg' => ['kind' => 'dots'],
            'bottomnav' => ['style' => 'notch', 'active' => 'color', 'center' => 'cart', 'raised' => true, 'shadow' => 'soft', 'radius' => 20],
        ],
        'heritage' => [
            'light' => ['bg' => '#f3e9d2', 'card' => '#faf3e2', 'text' => '#3b2a1a', 'accent' => '#9a3412'],
            'dark' => ['bg' => '#16100a', 'card' => '#221a10', 'text' => '#f3e9d2', 'accent' => '#fdba74'],
            'font' => 'naskh', 'font_head' => 'ruqaa', 'font_title' => 'ruqaa', 'radius' => 'md', 'shadow' => 'none', 'cats' => 'chips', 'items' => 'card',
            'cover' => ['on' => true, 'logo' => true, 'style' => 'plain', 'height' => 'sm'],
            'art' => ['frame' => 'circle', 'card' => 'open', 'price' => 'circle', 'price_pos' => 'end', 'name2' => true, 'icons' => true],
            'decor' => ['top' => 'stars', 'bottom' => 'scallop'], 'bg' => ['kind' => 'lines'],
        ],
        'grocery' => [
            'light' => ['bg' => '#f4f7f5', 'card' => '#ffffff', 'text' => '#0f172a', 'accent' => '#15803d'],
            'dark' => ['bg' => '#07110b', 'card' => '#0f1d15', 'text' => '#ecfdf3', 'accent' => '#4ade80'],
            'radius' => 'md', 'shadow' => 'soft', 'cats' => 'grid', 'items' => 'card',
            'art' => ['frame' => 'rounded', 'card' => 'box', 'price' => 'plain', 'icons' => false], 'features' => ['on' => true],
            'order' => ['features', 'cats', 'popular', 'note', 'menu'],
        ],
        'minimal' => [
            'light' => ['bg' => '#ffffff', 'card' => '#ffffff', 'text' => '#111111', 'accent' => '#111111'],
            'dark' => ['bg' => '#000000', 'card' => '#000000', 'text' => '#f5f5f5', 'accent' => '#f5f5f5'],
            'font' => 'system', 'font_head' => 'system', 'radius' => 'none', 'shadow' => 'none', 'cats' => 'chips', 'items' => 'row',
            'show' => ['popular_row' => false], 'badges' => ['other' => false], 'art' => ['icons' => false],
        ],
        // نمط تطبيقات الطلب (TAS-3157): ألوان الهوية، وأقسام بصور، وبطاقات أصناف
        'app' => [
            'layout' => 'app',
            'light' => ['bg' => '#f5f6f8', 'card' => '#ffffff', 'text' => '#111827', 'accent' => null],
            'dark' => ['bg' => '#0b0d10', 'card' => '#16191e', 'text' => '#f3f4f6', 'accent' => null],
            'radius' => 'lg', 'shadow' => 'soft', 'cats' => 'grid', 'items' => 'card', 'search' => 'header',
            'art' => ['frame' => 'rounded', 'card' => 'box', 'price' => 'plain', 'icons' => false],
            'show' => ['popular_row' => true], 'order' => ['ways', 'cats', 'popular', 'features', 'note', 'menu', 'search', 'contact'],
            'bottomnav' => ['style' => 'floating', 'active' => 'pill', 'shadow' => 'soft', 'center' => 'cart', 'raised' => true],
        ],
    ];

    /** القالب كاملًا (BASE + إعداداته) */
    public static function preset(string $template): array
    {
        $t = isset(self::TEMPLATES[$template]) ? $template : 'classic';

        $out = self::clean(array_replace_recursive(self::BASE, self::PRESETS[$t], ['template' => $t]));
        $out['features']['items'] = self::featureSamples($t);

        return $out;
    }

    /** تطبيق قالب على تصميم قائم: كل شيء من القالب، ونصوص الغلاف ووسائطه تبقى */
    public static function applyTemplate(array $design, string $template): array
    {
        $design = self::clean($design);
        $out = self::preset($template);
        foreach (['image', 'video', 'title', 'title_en', 'tagline', 'tagline_en', 'name', 'logo_size', 'logo_frame', 'align', 'fit'] as $k) {
            $out['cover'][$k] = $design['cover'][$k];
        }
        // هوية التاجر لا تتبع القالب: التواصل والشعار والتنقل
        foreach (['contact', 'logo', 'cats_mode', 'search', 'add_button', 'tabs', 'tab_icons', 'tabs_style', 'header', 'slides', 'offers', 'builder', 'popular', 'block_style', 'tagline', 'ui'] as $k) {
            $out[$k] = $design[$k];
        }
        // أسماء التبويبات التي كتبها التاجر تبقى، وشكل الشريط السفلي من القالب (TAS-3412)
        $out['bottomnav']['names'] = $design['bottomnav']['names'];
        // البحث في الشريط العلوي جزء من نمط التطبيقات
        if ($out['layout'] === 'app' && $out['search'] === 'off') {
            $out['search'] = 'header';
        }
        // ما كتبه التاجر يبقى: المزايا والنص الحر وصورة الخلفية، والمزايا الفارغة تُملأ بنماذج القالب
        $out['features']['items'] = $design['features']['items'] ?: self::featureSamples($out['template']);
        $out['features']['style'] = $design['features']['style'];
        $out['note'] = $design['note'];
        if ($design['bg']['image']) {
            $out['bg']['image'] = $design['bg']['image'];
        }

        return $out;
    }

    /** يطبّق نمط الصفحة (TAS-3166): يضبط شكل الأصناف والأقسام وبطاقة الصنف للنمط، ويبقى كل ما سواها */
    public static function applyLayout(array $design, string $layout): array
    {
        $design = self::clean($design);
        if (! isset(self::LAYOUTS[$layout])) {
            return $design;
        }
        $out = self::clean(array_replace_recursive($design, self::LAYOUT_SETS[$layout], ['layout' => $layout]));
        if ($layout === 'app' && $out['search'] === 'off') {
            $out['search'] = 'header';
        }

        return $out;
    }

    /** نماذج المزايا لقالب (بالعربية والإنجليزية) */
    public static function featureSamples(string $template): array
    {
        return array_map(fn ($f) => ['icon' => $f[0], 'text' => $f[1], 'text_en' => $f[2], 'image' => null], self::FEATURE_SAMPLES[$template] ?? []);
    }

    /** الخطوط المسموحة للعناوين: خطوط النظام والخطوط الزخرفية */
    public static function headFonts(): array
    {
        return CustomTheme::FONTS + self::DISPLAY_FONTS;
    }

    public static function defaults(?Establishment $est): array
    {
        return self::clean((array) ($est?->settings['menu_design'] ?? []));
    }

    public static function custom(Branch $branch): bool
    {
        return is_array($branch->menu_design);
    }

    /** التصميم الفعلي لمنيو الفرع: تخصيصه، وإلا تصميم المنشأة */
    public static function for(Branch $branch): array
    {
        return self::custom($branch) ? self::clean($branch->menu_design) : self::defaults($branch->establishment);
    }

    /** يكمل التصميم ويطبّعه: القيمة غير الصالحة تعود إلى الافتراضي */
    public static function clean(array $d): array
    {
        $b = self::BASE;
        $pick = fn ($v, array $allowed, $def) => is_string($v) && array_key_exists($v, $allowed) ? $v : $def;
        $color = fn ($v) => is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : null;
        $text = fn ($v, int $max) => is_string($v) && trim($v) !== '' ? mb_substr(trim(preg_replace('/\s+/u', ' ', $v)), 0, $max) : null;
        $media = fn ($v, string $ext) => is_string($v) && preg_match('#^menu-media/\d+-[a-z0-9]{16}\.('.$ext.')$#', $v) ? $v : null;
        $c = (array) ($d['cover'] ?? []);
        $out = [
            'template' => $pick($d['template'] ?? null, self::TEMPLATES, $b['template']),
            'mode' => $pick($d['mode'] ?? null, self::MODES, $b['mode']),
        ];
        foreach (['light', 'dark'] as $m) {
            foreach (self::COLORS as $k => $_) {
                $out[$m][$k] = $color($d[$m][$k] ?? null);
            }
        }
        $out += [
            'font' => $pick($d['font'] ?? null, CustomTheme::FONTS, $b['font']),
            'font_head' => $pick($d['font_head'] ?? null, self::headFonts(), $b['font_head']),
            'font_title' => $pick($d['font_title'] ?? null, self::headFonts(), null),
            'radius' => $pick($d['radius'] ?? null, self::RADII, $b['radius']),
            'shadow' => $pick($d['shadow'] ?? null, self::SHADOWS, $b['shadow']),
            'cover' => [
                'on' => (bool) ($c['on'] ?? false),
                'image' => $media($c['image'] ?? null, 'webp'),
                'video' => $media($c['video'] ?? null, 'mp4|webm'),
                'logo' => (bool) ($c['logo'] ?? true),
                'title' => $text($c['title'] ?? null, self::TEXT_MAX), 'title_en' => $text($c['title_en'] ?? null, self::TEXT_MAX),
                'tagline' => $text($c['tagline'] ?? null, self::TAGLINE_MAX), 'tagline_en' => $text($c['tagline_en'] ?? null, self::TAGLINE_MAX),
                'height' => $pick($c['height'] ?? null, self::COVER_HEIGHTS, $b['cover']['height']),
                'overlay' => max(0, min(80, (int) round(((int) ($c['overlay'] ?? $b['cover']['overlay'])) / 10) * 10)),
                'style' => $pick($c['style'] ?? null, self::COVER_STYLES, $b['cover']['style']),
                'spaced' => (bool) ($c['spaced'] ?? false),
                'name' => $pick($c['name'] ?? null, self::COVER_NAMES, $b['cover']['name']),
                'logo_size' => $pick($c['logo_size'] ?? null, self::LOGO_SIZES, $b['cover']['logo_size']),
                'logo_frame' => $pick($c['logo_frame'] ?? null, self::LOGO_FRAMES, $b['cover']['logo_frame']),
                'align' => $pick($c['align'] ?? null, self::COVER_ALIGNS, $b['cover']['align']),
                'fit' => $pick($c['fit'] ?? null, self::COVER_FITS, $b['cover']['fit']),
            ],
            'cats' => $pick($d['cats'] ?? null, self::CATS, $b['cats']),
            'items' => $pick($d['items'] ?? null, self::ITEMS, $b['items']),
        ];
        foreach (['show' => self::SHOW, 'badges' => self::BADGES] as $group => $keys) {
            foreach ($keys as $k => $_) {
                $out[$group][$k] = (bool) ($d[$group][$k] ?? $b[$group][$k]);
            }
        }
        $a = (array) ($d['art'] ?? []);
        $out['art'] = [
            'frame' => $pick($a['frame'] ?? null, self::FRAMES, $b['art']['frame']),
            'card' => $pick($a['card'] ?? null, self::CARD_STYLES, $b['art']['card']),
            'price' => $pick($a['price'] ?? null, self::PRICES, $b['art']['price']),
            'price_pos' => $pick($a['price_pos'] ?? null, self::PRICE_POS, $b['art']['price_pos']),
            'price_size' => $pick($a['price_size'] ?? null, self::PRICE_SIZES, 'md'), 'price_cur' => $pick($a['price_cur'] ?? null, self::PRICE_CURRENCY, 'auto'),
            'name2' => (bool) ($a['name2'] ?? $b['art']['name2']),
            'icons' => (bool) ($a['icons'] ?? $b['art']['icons']),
            'strokes' => (bool) ($a['strokes'] ?? $b['art']['strokes']),
            'image' => $pick($a['image'] ?? null, self::CARD_IMAGES, $b['art']['image']),
            'add_pos' => $pick($a['add_pos'] ?? null, self::ADD_POS, $b['art']['add_pos']),
        ];
        $out['decor'] = [
            'top' => $pick($d['decor']['top'] ?? null, MenuArt::TOP, 'none'),
            'bottom' => $pick($d['decor']['bottom'] ?? null, MenuArt::BOTTOM, 'none'),
        ];
        $out['bg'] = [
            'kind' => $pick($d['bg']['kind'] ?? null, self::BACKGROUNDS, 'plain'),
            'image' => $media($d['bg']['image'] ?? null, 'webp'),
        ];
        $items = [];
        foreach (array_values(array_filter((array) ($d['features']['items'] ?? []), 'is_array')) as $f) {
            $t = $text($f['text'] ?? null, self::FEATURE_MAX);
            if ($t !== null && count($items) < self::FEATURES_MAX) {
                $items[] = ['icon' => IconLibrary::has($f['icon'] ?? null) ? $f['icon'] : $pick($f['icon'] ?? null, MenuArt::ICONS, 'star'), 'text' => $t, 'text_en' => $text($f['text_en'] ?? null, self::FEATURE_MAX), 'image' => $media($f['image'] ?? null, 'webp')];
            }
        }
        $fs = (array) ($d['features']['style'] ?? []);
        $out['features'] = ['on' => (bool) ($d['features']['on'] ?? false), 'items' => $items, 'style' => [
            'bg' => $pick($fs['bg'] ?? null, self::FEATURE_BG, self::FEATURE_STYLE['bg']),
            'bg_color' => $color($fs['bg_color'] ?? null),
            'shape' => $pick($fs['shape'] ?? null, self::FEATURE_SHAPES, 'pill'),
            'dividers' => (bool) ($fs['dividers'] ?? true),
            'icon_color' => $color($fs['icon_color'] ?? null),
            'text_color' => $color($fs['text_color'] ?? null),
            'icon_size' => $pick($fs['icon_size'] ?? null, self::FEATURE_ICON_SIZES, 'md'),
            'per_row' => $pick(isset($fs['per_row']) ? (string) $fs['per_row'] : null, self::FEATURE_ROWS, 'auto'),
        ]];
        $out['note'] = ['text' => $text($d['note']['text'] ?? null, self::NOTE_MAX), 'text_en' => $text($d['note']['text_en'] ?? null, self::NOTE_MAX)];
        $out['price_note'] = ['text' => $text($d['price_note']['text'] ?? null, self::PRICE_NOTE_MAX), 'text_en' => $text($d['price_note']['text_en'] ?? null, self::PRICE_NOTE_MAX)];
        // الترتيب: الكتل المعروفة بترتيب التاجر، والناقص يُكمل بالترتيب الافتراضي: كتل TAS-3046 في الأول،
        // وما أُضيف بعدها (الشرائح والعروض، TAS-3166) قبل أول كتلة تليها في الترتيب الافتراضي
        $order = array_values(array_unique(array_filter((array) ($d['order'] ?? []), fn ($k) => is_string($k) && isset(self::BLOCKS[$k]))));
        $missing = array_values(array_diff($b['order'], $order));
        $lead = array_values(array_intersect($missing, self::LEAD_BLOCKS));
        $late = array_values(array_intersect($missing, self::LATE_BLOCKS));
        $order = [...$lead, ...$order, ...array_values(array_diff($missing, $lead, $late))];
        foreach ($late as $k) {
            $next = array_slice($b['order'], array_search($k, $b['order'], true) + 1);
            $at = collect($next)->map(fn ($n) => array_search($n, $order, true))->first(fn ($i) => $i !== false);
            array_splice($order, $at === null ? count($order) : $at, 0, [$k]);
        }
        $out['order'] = $order;
        $out['cats_mode'] = $pick($d['cats_mode'] ?? null, self::CAT_MODES, $b['cats_mode']);
        $out['search'] = $pick($d['search'] ?? null, self::SEARCH_POS, $b['search']);
        $out['ways_pos'] = $pick($d['ways_pos'] ?? null, self::WAYS_POS, $b['ways_pos']);
        $out['ways_icon'] = $pick($d['ways_icon'] ?? null, self::WAYS_ICON, $b['ways_icon']);
        $out['add_button'] = $pick($d['add_button'] ?? null, self::ADD_BUTTONS, $b['add_button']);
        $out['layout'] = $pick($d['layout'] ?? null, self::LAYOUTS, $b['layout']);
        $tabs = isset($d['tabs']) && is_array($d['tabs']) ? $d['tabs'] : $b['tabs'];
        // التبويبات بترتيب التاجر (TAS-3166)، والرئيسية دائمًا (في الأول إن غابت)
        $tabs = array_values(array_unique(array_filter($tabs, fn ($t) => is_string($t) && isset(self::TABS[$t]))));
        $out['tabs'] = in_array('home', $tabs, true) ? $tabs : ['home', ...$tabs];
        foreach (self::TABS as $k => $_) {
            $ic = $d['tab_icons'][$k] ?? null;
            // أيقونة «حسابي» الافتراضية القديمة تصير أيقونة «المزيد» (TAS-3408)
            if ($k === 'account' && $ic === 't-user') {
                $ic = self::TAB_ICONS['account'];
            }
            $out['tab_icons'][$k] = is_string($ic) && (IconLibrary::has($ic) || isset(MenuArt::ICONS[$ic])) ? $ic : self::TAB_ICONS[$k];
        }
        $out['tabs_style'] = $pick($d['tabs_style'] ?? null, self::TABS_STYLES, $b['tabs_style']);
        $out['bottomnav'] = self::cleanNav((array) ($d['bottomnav'] ?? []), $pick, $color);
        $h = (array) ($d['header'] ?? []);
        $out['header'] = [
            'items' => isset($h['items']) && is_array($h['items']) ? array_values(array_unique(array_filter($h['items'], fn ($k) => is_string($k) && isset(self::HEADER_ITEMS[$k])))) : $b['header']['items'],
            'style' => $pick($h['style'] ?? null, self::HEADER_STYLES, $b['header']['style']),
            'logo_frame' => $pick($h['logo_frame'] ?? null, self::HEADER_LOGO_FRAMES, $b['header']['logo_frame']),
            'bg' => $color($h['bg'] ?? null), 'text' => $color($h['text'] ?? null),
        ];
        // اللون المخصص بلا خلفية يعود إلى الثابت
        if ($out['header']['style'] === 'custom' && ! $out['header']['bg']) {
            $out['header']['style'] = 'solid';
        }
        $tg = (array) ($d['tagline'] ?? []);
        $out['tagline'] = [
            'pos' => $pick($tg['pos'] ?? null, self::TAGLINE_POS, 'auto'),
            'style' => $pick($tg['style'] ?? null, self::TAGLINE_STYLES, 'brand'),
            'shape' => $pick($tg['shape'] ?? null, self::TAGLINE_SHAPES, 'full'),
            'icon' => (bool) ($tg['icon'] ?? true),
        ];
        $ui = (array) ($d['ui'] ?? []);
        $out['ui'] = [
            'buttons' => $pick($ui['buttons'] ?? null, self::BUTTON_SHAPES, 'pill'),
            'btn_style' => $pick($ui['btn_style'] ?? null, self::BUTTON_STYLES, 'fill'),
            'chips' => $pick($ui['chips'] ?? null, self::CHIP_STYLES, 'outline'),
            'lang' => $pick($ui['lang'] ?? null, self::LANG_STYLES, 'pill'),
            'fields' => $pick($ui['fields'] ?? null, self::FIELD_STYLES, 'boxed'),
        ];
        $sl = (array) ($d['slides'] ?? []);
        $out['slides'] = [
            'items' => array_slice(array_values(array_filter(array_map(fn ($x) => ($img = $media(is_array($x) ? ($x['image'] ?? null) : null, 'webp')) ? ['image' => $img] : null, (array) ($sl['items'] ?? [])))), 0, self::SLIDES_MAX),
            'shape' => $pick($sl['shape'] ?? null, self::SLIDE_SHAPES, $b['slides']['shape']),
        ];
        $of = (array) ($d['offers'] ?? []);
        $out['offers'] = [
            'title' => $text($of['title'] ?? null, self::TEXT_MAX), 'title_en' => $text($of['title_en'] ?? null, self::TEXT_MAX),
            'ids' => array_slice(array_values(array_unique(array_map('intval', array_filter((array) ($of['ids'] ?? []), fn ($v) => is_numeric($v) && (int) $v > 0)))), 0, self::OFFERS_MAX),
        ];
        $bd = (array) ($d['builder'] ?? []);
        $out['builder'] = [
            'category' => is_numeric($bd['category'] ?? null) && (int) $bd['category'] > 0 ? (int) $bd['category'] : null,
            'title' => $text($bd['title'] ?? null, self::TEXT_MAX), 'title_en' => $text($bd['title_en'] ?? null, self::TEXT_MAX),
            'text' => $text($bd['text'] ?? null, self::BUILDER_TEXT_MAX), 'text_en' => $text($bd['text_en'] ?? null, self::BUILDER_TEXT_MAX),
            'shape' => $pick($bd['shape'] ?? null, StorePageBlocks::BUILDER_SHAPES, 'cookie'),
            'stage' => $pick($bd['stage'] ?? null, StorePageBlocks::BUILDER_STAGES, 'belt'),
            'slots' => in_array($slots = (int) ($bd['slots'] ?? 6), StorePageBlocks::BUILDER_SLOTS, true) ? $slots : 6,
            'till' => $pick($bd['till'] ?? null, StorePageBlocks::BUILDER_TILLS, 'register'),
            'fill' => $pick($bd['fill'] ?? null, StorePageBlocks::BUILDER_FILLS, 'full'),
        ];
        $pp = (array) ($d['popular'] ?? []);
        $out['popular'] = [
            'as' => $pick($pp['as'] ?? null, self::POPULAR_AS, 'cat'),
            'source' => $pick($pp['source'] ?? null, self::POPULAR_SOURCES, 'auto'),
            'ids' => array_slice(array_values(array_unique(array_map('intval', array_filter((array) ($pp['ids'] ?? []), fn ($v) => is_numeric($v) && (int) $v > 0)))), 0, self::POPULAR_MAX),
            'limit' => max(1, min(self::POPULAR_MAX, (int) ($pp['limit'] ?? 6))),
            'title' => $text($pp['title'] ?? null, self::TEXT_MAX), 'title_en' => $text($pp['title_en'] ?? null, self::TEXT_MAX),
        ];
        $sh = (array) ($d['search_hint'] ?? []);
        $phrases = fn ($list) => array_values(array_slice(array_filter(array_map(fn ($v) => $text($v, self::SEARCH_HINT_MAX), (array) $list)), 0, self::SEARCH_HINT_COUNT));
        $out['search_hint'] = [
            'mode' => $pick($sh['mode'] ?? null, self::SEARCH_HINT_MODES, 'default'),
            'text' => $text($sh['text'] ?? null, self::SEARCH_HINT_MAX), 'text_en' => $text($sh['text_en'] ?? null, self::SEARCH_HINT_MAX),
            'source' => $pick($sh['source'] ?? null, self::SEARCH_HINT_SOURCES, 'custom'),
            'phrases' => $phrases($sh['phrases'] ?? []), 'phrases_en' => $phrases($sh['phrases_en'] ?? []),
            'effect' => $pick($sh['effect'] ?? null, self::SEARCH_HINT_EFFECTS, 'type'),
            'speed' => $pick($sh['speed'] ?? null, self::SEARCH_HINT_SPEEDS, 'normal'),
        ];
        foreach (self::STYLED_BLOCKS as $k) {
            $out['block_style'][$k] = $pick($d['block_style'][$k] ?? null, self::BLOCK_STYLES, $b['block_style'][$k]);
        }
        $ct = (array) ($d['contact'] ?? []);
        $out['contact'] = ['pos' => $pick($ct['pos'] ?? null, self::CONTACT_POS, $b['contact']['pos']), 'style' => $pick($ct['style'] ?? null, self::CONTACT_STYLES, 'brand'), 'map' => (bool) ($ct['map'] ?? true)];
        foreach (self::CONTACTS as $k => [, $type]) {
            $out['contact'][$k] = self::contactValue($type, $ct[$k] ?? null);
        }
        $lg = (array) ($d['logo'] ?? []);
        $out['logo'] = ['src' => $pick($lg['src'] ?? null, self::LOGO_SOURCES, 'brand'), 'image' => $media($lg['image'] ?? null, 'webp')];

        return $out;
    }

    /** قيمة وسيلة تواصل نظيفة: الرقم بأرقامه، والرابط بـ https، واسم المستخدم بلا @ ولا رابط */
    private static function contactValue(string $type, mixed $v): ?string
    {
        $v = is_string($v) ? trim($v) : '';
        if ($v === '' || mb_strlen($v) > 200) {
            return null;
        }

        return match ($type) {
            'tel' => ($n = preg_replace('/[^\d+]/', '', $v)) && strlen(ltrim($n, '+')) >= 5 ? $n : null,
            'url' => filter_var($u = preg_match('~^https?://~i', $v) ? $v : 'https://'.ltrim($v, '/'), FILTER_VALIDATE_URL) ? $u : null,
            default => ($h = trim(preg_replace('~^(https?://)?(www\.)?[a-z0-9.-]+\.[a-z]{2,}/(add/)?~i', '', $v), '@/ ')) !== '' && preg_match('/^[\w.\-]{1,60}$/u', $h) ? $h : null,
        };
    }

    /**
     * أيقونات التواصل الجاهزة للعرض (TAS-3046): واتساب والاتصال والحسابات والموقع الإلكتروني، ثم موقع الفرع على الخريطة.
     * الاتصال بلا رقم يأخذ رقم الفرع.
     *
     * @return list<array{key: string, label: string, url: string}>
     */
    /** الشريط السفلي (TAS-3412) بقيم مقبولة فقط، وما لم يُحفظ من BOTTOMNAV */
    private static function cleanNav(array $n, \Closure $pick, \Closure $color): array
    {
        $b = self::BOTTOMNAV;
        $int = fn ($v, int $min, int $max, int $def) => is_numeric($v) ? max($min, min($max, (int) $v)) : $def;
        $out = [
            'style' => $pick($n['style'] ?? null, OnlineStore::NAV_STYLES, $b['style']),
            'active' => $pick($n['active'] ?? null, OnlineStore::NAV_ACTIVE, $b['active']),
            'bg' => $color($n['bg'] ?? null), 'accent' => $color($n['accent'] ?? null), 'fg' => $color($n['fg'] ?? null),
            'opacity' => $int($n['opacity'] ?? null, 30, 100, $b['opacity']),
            'radius' => $int($n['radius'] ?? null, 0, 32, $b['radius']),
            'height' => $pick($n['height'] ?? null, OnlineStore::NAV_HEIGHTS, $b['height']),
            'icon_size' => $pick($n['icon_size'] ?? null, OnlineStore::NAV_ICON_SIZES, $b['icon_size']),
            'shadow' => $pick($n['shadow'] ?? null, OnlineStore::NAV_SHADOWS, $b['shadow']),
            'border' => (bool) ($n['border'] ?? $b['border']),
            'inset' => $int($n['inset'] ?? null, 0, 32, $b['inset']),
            'center' => $pick($n['center'] ?? null, self::NAV_CENTER, $b['center']),
            'raised' => (bool) ($n['raised'] ?? $b['raised']),
            'names' => [],
        ];
        // الزجاجي لا يكون زجاجيًا بخلفية شبه معتمة: عدم الشفافية فيه حتى GLASS_OPACITY_MAX (TAS-3681)
        if ($out['style'] === 'glass') {
            $out['opacity'] = min($out['opacity'], self::GLASS_OPACITY_MAX);
        }
        // المنحني قائم على زر بارز في الوسط
        if ($out['style'] === 'notch') {
            $out['raised'] = true;
            $out['center'] = $out['center'] === 'none' ? 'logo' : $out['center'];
        }
        foreach (array_keys(self::TABS) as $k) {
            foreach (['ar', 'en'] as $l) {
                $v = $n['names'][$k][$l] ?? null;
                if (is_string($v) && ($v = trim(strip_tags($v))) !== '') {
                    $out['names'][$k][$l] = Str::limit($v, self::NAV_LABEL_MAX, '');
                }
            }
        }

        return $out;
    }

    /** اسم التبويب بلغة الزائر: ما كتبه التاجر، وإلا الاسم الافتراضي مترجمًا */
    public static function tabLabel(array $d, string $tab): string
    {
        $en = app()->getLocale() === 'en';

        return $d['bottomnav']['names'][$tab][$en ? 'en' : 'ar'] ?? __(self::TABS[$tab]);
    }

    public static function contactLinks(array $d, ?string $branchPhone = null, ?string $mapUrl = null): array
    {
        $c = self::clean($d)['contact'];
        $c['phone'] ??= self::contactValue('tel', $branchPhone);
        $out = [];
        foreach (self::CONTACTS as $k => [$label]) {
            if ($v = $c[$k]) {
                $url = match ($k) {
                    'whatsapp' => 'https://wa.me/'.ltrim(str_starts_with($v, '05') ? '966'.substr($v, 1) : $v, '+'), 'phone' => 'tel:'.$v, 'website' => $v,
                    'instagram' => 'https://instagram.com/'.$v, 'snapchat' => 'https://www.snapchat.com/add/'.$v, 'tiktok' => 'https://www.tiktok.com/@'.$v, 'x' => 'https://x.com/'.$v,
                };
                $out[] = ['key' => $k, 'label' => __($label), 'url' => $url];
            }
        }
        if ($c['map'] && $mapUrl) {
            $out[] = ['key' => 'map', 'label' => __('موقعنا على الخريطة'), 'url' => $mapUrl];
        }

        return $out;
    }

    /** مسار شعار المنيو: هوية الفرع الخاصة (TAS-2971)، ثم الشعار الخاص بالمنيو إن اختاره التاجر، ثم شعار المنشأة */
    public static function logoPath(Branch $branch, ?array $design = null): ?string
    {
        $d = self::clean($design ?? self::for($branch));
        $branchLogo = BranchBrand::active($branch) && ($l = BranchBrand::get($branch)['logo']) && Storage::disk('local')->exists($l);
        if (! $branchLogo && $d['logo']['src'] === 'own' && $d['logo']['image'] && Storage::disk('local')->exists($d['logo']['image'])) {
            return $d['logo']['image'];
        }

        return BranchBrand::logoPath($branch);
    }

    /** يحفظ التصميم للمنشأة ($branch = null) أو لفرع. $follow = يعود الفرع إلى تصميم المنشأة */
    public static function save(Establishment $est, ?Branch $branch, array $design, bool $follow = false): void
    {
        $design = self::clean($design);
        $old = $branch ? ($branch->menu_design ?? []) : ($est->settings['menu_design'] ?? []);
        if ($branch) {
            $branch->forceFill(['menu_design' => $follow ? null : $design])->save();
        } else {
            $s = (array) $est->settings;
            $s['menu_design'] = $design;
            $est->forceFill(['settings' => $s])->save();
        }
        $keep = $follow ? [] : self::files($design);
        foreach (self::files(self::clean((array) $old)) as $path) {
            if (is_string($path) && ! in_array($path, $keep, true)) {
                self::forget($est, $path);
            }
        }
    }

    /** ملفات التصميم المرفوعة: الغلاف والخلفية والشعار وصور المزايا */
    private static function files(array $d): array
    {
        return array_values(array_filter([$d['cover']['image'], $d['cover']['video'], $d['bg']['image'], $d['logo']['image'], ...array_column($d['features']['items'], 'image'), ...array_column($d['slides']['items'], 'image')]));
    }

    /** يحذف ملف غلاف لم يعد يستخدمه تصميم المنشأة ولا أي فرع */
    private static function forget(Establishment $est, string $path): void
    {
        $used = [self::defaults($est->refresh()), ...Branch::query()->where('establishment_id', $est->id)->whereNotNull('menu_design')->pluck('menu_design')->map(fn ($d) => self::clean((array) $d))->all()];
        foreach ($used as $d) {
            if (in_array($path, self::files($d), true)) {
                return;
            }
        }
        if (str_starts_with($path, 'menu-media/'.$est->id.'-')) {
            Storage::disk('local')->delete($path);
        }
    }

    /** يحفظ صورة الغلاف (WebP حتى 1800 بكسل) أو الفيديو كما هو، ويعيد المسار */
    public static function storeMedia(Establishment $est, UploadedFile $file, string $kind): string
    {
        $name = 'menu-media/'.$est->id.'-'.Str::lower(Str::random(16));
        if ($kind === 'video') {
            $path = $name.'.'.($file->getMimeType() === 'video/webm' ? 'webm' : 'mp4');
            Storage::disk('local')->put($path, (string) file_get_contents($file->getRealPath()));

            return $path;
        }
        // الشعار وصور المزايا تحتفظ بالشفافية
        Storage::disk('local')->put($name.'.webp', ProductImage::encode($file, ['logo' => 800, 'icon' => 256][$kind] ?? 1800, in_array($kind, ['logo', 'icon'], true)));

        return $name.'.webp';
    }

    public static function mediaUrl(?string $path): ?string
    {
        return $path && Storage::disk('local')->exists($path) ? route('menu.media', basename($path)) : null;
    }

    /** أنماط المنيو: ألوان كل وضع على متغيرات الواجهة، والخطان، والزوايا والظلال، والخلفية */
    public static function css(array $d): string
    {
        $d = self::clean($d);
        $theme = ['font' => $d['font'], 'css' => ''];
        foreach (['light', 'dark'] as $m) {
            $theme[$m] = array_filter(['primary' => $d[$m]['accent'], 'background' => $d[$m]['bg'], 'surface' => $d[$m]['card'], 'text' => $d[$m]['text']]);
        }
        $out = CustomTheme::tokensCss($theme);
        foreach (['light' => 'html:not(.dark)', 'dark' => 'html.dark'] as $m => $root) {
            if ($d[$m]['bg']) {
                $out[] = "$root body.md{background:{$d[$m]['bg']}}";
            }
            $accent = $d[$m]['accent'] ?? ($m === 'light' ? '#09090b' : '#fafafa');
            $out[] = "$root .md{--md-accent:$accent}";
        }
        $out[] = '.md{--md-r:'.self::RADII[$d['radius']][1].'px;--md-sh:'.self::SHADOWS[$d['shadow']][1].'}';
        $heads = self::headFonts();
        $out[] = '.md-h{font-family:'.$heads[$d['font_head']][1].'}';
        $out[] = '.md-t{font-family:'.$heads[$d['font_title'] ?? $d['font_head']][1].'}';
        // الخطوط الزخرفية المستخدمة فقط تُعرَّف (ولا يُنزَّل الملف إلا إن ظهر حرف من نطاقه)
        foreach (array_unique(array_filter([$d['font_head'], $d['font_title']], fn ($k) => isset(self::FONT_FILES[$k]))) as $k) {
            $out[] = self::fontFaces($k);
        }
        // الخلفية: لون الصفحة متغير لطبقة الصورة، والنقوش بلون التمييز الشفاف
        foreach (['light' => 'html:not(.dark)', 'dark' => 'html.dark'] as $m => $root) {
            $out[] = "$root .md{--md-bgc:".($d[$m]['bg'] ?? ($m === 'light' ? '#f1f5f9' : '#020617')).'}';
        }
        $tint = fn (int $pct) => "color-mix(in srgb,var(--md-accent) {$pct}%,transparent)";
        $out[] = match ($d['bg']['kind']) {
            'glow' => "body.md{background-image:radial-gradient(ellipse 70% 45% at 85% 0,rgb(255 255 255/.55),transparent 70%),radial-gradient(ellipse 80% 50% at 0 100%,{$tint(14)},transparent 70%);background-attachment:fixed}html.dark body.md{background-image:radial-gradient(ellipse 70% 45% at 85% 0,rgb(255 255 255/.07),transparent 70%),radial-gradient(ellipse 80% 50% at 0 100%,{$tint(16)},transparent 70%)}",
            'gradient' => "body.md{background-image:linear-gradient(180deg,{$tint(16)},transparent 65%);background-attachment:fixed}",
            'gingham' => "body.md{background-image:linear-gradient(90deg,{$tint(7)} 50%,transparent 50%),linear-gradient({$tint(7)} 50%,transparent 50%);background-size:32px 32px}",
            'dots' => "body.md{background-image:radial-gradient({$tint(22)} 1.3px,transparent 1.7px);background-size:18px 18px}",
            'lines' => "body.md{background-image:repeating-linear-gradient(45deg,{$tint(9)} 0 1px,transparent 1px 14px)}",
            'image' => ($url = self::mediaUrl($d['bg']['image']))
                ? "body.md{background:url('$url') center/cover fixed}body.md::before{content:'';position:fixed;inset:0;z-index:-1;background:var(--md-bgc);opacity:.82}"
                : '',
            default => '',
        };
        if ($d['radius'] === 'none') {
            $out[] = '.md-chip{border-radius:0}';
        }
        $out[] = self::uiCss($d);

        return implode("\n", $out);
    }

    /** الهوية والأزرار والحقول (TAS-3392): متغيرات على .md وقواعد حسب اختيار التاجر */
    private static function uiCss(array $d): string
    {
        $ui = $d['ui'];
        $mix = fn (int $pct, string $to = 'transparent') => "color-mix(in srgb,var(--md-accent) {$pct}%,$to)";
        $out = ['.md{--md-btn-r:'.self::BUTTON_RADII[$ui['buttons']].'px}'];
        // الأزرار: الشكل لكل زر، والنمط للأزرار الأساسية وزر الإضافة (زر السلة العائم يبقى ممتلئًا ليبقى واضحًا)
        $out[] = '.md :is(.btn,[data-add],[data-step],[data-lang-btn],[data-hdr-acct],#mCartBtn,[data-hdr-cart]){border-radius:var(--md-btn-r)}';
        $btn = '.md :is(.btn-primary,[data-add],[data-step])';
        $out[] = match ($ui['btn_style']) {
            'soft' => "$btn{background:{$mix(14)}!important;color:var(--md-accent)!important;border-color:transparent!important;box-shadow:none}",
            'outline' => "$btn{background:transparent!important;color:var(--md-accent)!important;border-color:transparent!important;box-shadow:inset 0 0 0 2px var(--md-accent)}",
            default => '',
        };
        // شرائح الأقسام في الشريط العلوي
        $out[] = match ($ui['chips']) {
            'soft' => '.md .md-chip{border-color:transparent;background:color-mix(in srgb,currentColor 9%,transparent)}',
            'underline' => '.md .md-chip{border-width:0 0 2px;border-color:transparent;border-radius:0!important;padding-inline:.4rem}.md .md-chip[aria-current=true]{background:transparent!important;color:inherit!important;border-color:currentColor!important}',
            default => '',
        };
        // الحقول: كبيرة واضحة (16px تمنع تكبير iOS)، وحد بلون العلامة عند الكتابة. البحث له شكله
        $f = '.md .input:not(#mQ)';
        $out[] = "$f{min-height:3rem;font-size:1rem;padding-inline:.9rem}$f:focus{border-color:var(--md-accent)!important;box-shadow:0 0 0 3px {$mix(18)}!important}";
        // أزرار النماذج العريضة (الدخول والتحقق والإرسال) بارتفاع الحقل نفسه (TAS-3401)
        $out[] = '.md .btn.w-full{min-height:3rem;font-size:1rem;font-weight:700}';
        $out[] = match ($ui['fields']) {
            'filled' => "$f{border-color:transparent;background:color-mix(in srgb,currentColor 6%,transparent)}$f:focus{background:transparent}",
            'line' => "$f{border-width:0 0 2px;border-radius:0;background:transparent;padding-inline:.25rem}$f:focus{box-shadow:none!important}",
            default => "$f{border-width:1.5px;border-radius:calc(var(--md-r) * .5 + 8px)}",
        };
        // حقل الجوال: أيقونة ورمز الدولة قبل الرقم
        $out[] = '.md-tel{position:relative}.md-tel>.input{padding-left:4.25rem!important;padding-right:.9rem!important;direction:ltr;text-align:left;letter-spacing:.04em;font-weight:600}.md-tel-cc{position:absolute;inset-block:0;left:.85rem;display:flex;align-items:center;gap:.35rem;font-size:.85rem;font-weight:700;opacity:.75;pointer-events:none;padding-right:.6rem;border-right:1px solid color-mix(in srgb,currentColor 25%,transparent);margin-block:.7rem}.md-tel-flag{font-size:1.05rem;line-height:1}';
        // الشريط العلوي بلون مخصص
        if ($d['header']['style'] === 'custom') {
            $tx = $d['header']['text'] ?? (self::light($d['header']['bg']) ? '#111111' : '#ffffff');
            $out[] = ".md-hdr-custom{background:{$d['header']['bg']};color:$tx}.md-hdr-custom .input{border-color:transparent}";
        }
        // العبارة شريطًا (TAS-3392)
        $out[] = '.md-tag{display:flex;align-items:center;justify-content:center;gap:.5rem;padding:.55rem 1rem;text-align:center;font-size:.875rem;font-weight:600;line-height:1.5}';
        $out[] = '.md-tag-brand{background:var(--md-accent);color:var(--md-bgc)}.md-tag-soft{background:'.$mix(13, 'var(--md-bgc)').';color:var(--md-accent)}.md-tag-outline{color:var(--md-accent);box-shadow:inset 0 0 0 1px '.$mix(40).'}.md-tag-plain{opacity:.85}';
        $out[] = '.md-tag-inset{margin:.6rem auto 0;width:fit-content;max-width:calc(100% - 2rem);border-radius:var(--md-btn-r);padding-inline:1.1rem}';

        return implode("\n", $out);
    }

    /** لون فاتح؟ (لاختيار نص داكن أو فاتح فوقه) */
    private static function light(string $hex): bool
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160;
    }

    private static function fontFaces(string $key): string
    {
        [$family, $dir, $sets, $italic] = self::FONT_FILES[$key];
        $ranges = ['arabic' => 'U+0600-06FF,U+0750-077F,U+0870-08FF,U+200C-200E,U+FB50-FDFF,U+FE70-FEFC', 'latin' => 'U+0000-00FF,U+0131,U+0152-0153,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2212'];
        $out = '';
        foreach ($sets as $set => $weights) {
            foreach ($weights as $w) {
                foreach ($italic && $set === 'latin' ? ['normal', 'italic'] : ['normal'] as $st) {
                    $out .= "@font-face{font-family:'$family';src:url('/fonts/$dir/$dir-$set-$w-$st.woff2') format('woff2');font-weight:$w;font-style:$st;font-display:swap;unicode-range:{$ranges[$set]}}";
                }
            }
        }

        return $out;
    }

    /**
     * عبارة حقل البحث بلغة الصفحة (TAS-3682): العبارة الأولى للـ placeholder، والقائمة للتبديل حين تكون أكثر من واحدة.
     * الثابتة والمتحركة بلا نص بلغة الصفحة تعود إلى الافتراضية، و«من الأكثر طلبًا» = «جرّب <اسم الصنف>».
     *
     * @param  iterable<string>  $popularNames
     * @return array{first: string, list: list<string>, effect: string, ms: int}
     */
    public static function searchHint(array $d, bool $en, iterable $popularNames, string $default): array
    {
        $h = $d['search_hint'] ?? self::BASE['search_hint'];
        $list = match ($h['mode']) {
            'fixed' => array_filter([$en ? $h['text_en'] : $h['text']]),
            'rotate' => $h['source'] === 'popular'
                ? collect($popularNames)->filter()->take(self::SEARCH_HINT_COUNT)->map(fn ($n) => __('جرّب :name', ['name' => $n]))->values()->all()
                : ($en ? $h['phrases_en'] : $h['phrases']),
            default => [],
        };
        $list = array_values($list) ?: [$default];

        return ['first' => $list[0], 'list' => $h['mode'] === 'rotate' && count($list) > 1 ? $list : [], 'effect' => $h['effect'], 'ms' => self::SEARCH_HINT_MS[$h['speed']]];
    }

    /** سطر العملة أسفل المنيو: نص التاجر بلغة الصفحة، وإلا النص التلقائي حسب تسجيل المنشأة في الضريبة (TAS-3680) */
    public static function priceNote(array $d, Establishment $est, bool $en): string
    {
        $custom = $en ? ($d['price_note']['text_en'] ?? null) : ($d['price_note']['text'] ?? null);

        return $custom ?: self::autoPriceNote($est);
    }

    public static function autoPriceNote(Establishment $est, ?string $locale = null): string
    {
        return __(! $est->vat_number ? 'الأسعار بالريال السعودي.' : ($est->prices_include_vat ? 'الأسعار بالريال السعودي شاملة ضريبة القيمة المضافة.' : 'الأسعار بالريال السعودي ولا تشمل ضريبة القيمة المضافة.'), [], $locale);
    }

    /** وصف قصير للتصميم (للمساعد الذكي ولبطاقة الإعدادات) */
    public static function summary(array $d): string
    {
        $d = self::clean($d);

        return __(self::TEMPLATES[$d['template']]).' · '.__(self::CATS[$d['cats']]).' · '.__(self::ITEMS[$d['items']]);
    }
}
