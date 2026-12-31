<?php

namespace App\Mcp;

use App\Http\Controllers\GiftingController;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\DigitalDelivery;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\McpCall;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\McpUpload;
use App\Models\MerchantReminder;
use App\Models\ModifierGroup;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\OrderDeliverable;
use App\Models\OrderUpload;
use App\Models\Product;
use App\Models\ProductLibraryItem;
use App\Models\Promotion;
use App\Models\StoreBadge;
use App\Models\StoreBanner;
use App\Models\StorePage;
use App\Models\VehicleLead;
use App\Rules\ItemName;
use App\Services\BelowCost;
use App\Services\BranchMenu;
use App\Services\CategoryTree;
use App\Services\DigitalGoods;
use App\Services\MenuOrdering;
use App\Services\MenuSlug;
use App\Services\OnlineOrderService;
use App\Services\OrderDeliverables;
use App\Services\OrderForms;
use App\Services\ProductLibrary;
use App\Services\StoreApproval;
use App\Services\StoreBanners;
use App\Services\StoreCompare;
use App\Services\StoreLanding;
use App\Services\StoreLook;
use App\Services\StorePageBlocks;
use App\Services\StorePayments;
use App\Services\TableRequests;
use App\Support\Addons;
use App\Support\BranchBrand;
use App\Support\CategoryIcons;
use App\Support\CustomTheme;
use App\Support\Gifting;
use App\Support\MenuArt;
use App\Support\MenuDesign;
use App\Support\ProductImage;
use App\Support\StoreDomain;
use App\Support\StoreMarks;
use App\Support\StoreMotion;
use App\Support\StorePageVars;
use App\Support\Vehicles;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * أدوات MCP (TAS-2839): لكل أداة صلاحيتها ووصفها ومخطط مدخلاتها. القراءة مباشرة، وكل كتابة تمر بـ Changes
 * (سجل، وتراجع، وموافقة التاجر إن طلبها). المعرّفات العامة public_id، ولا يرى المساعد إلا منشأة الربط.
 */
class Tools
{
    use BusinessTools;
    use FinanceTools;
    use RecordTools;

    /** مفاتيح التصميم التي يعدّلها المساعد (بلا الصور والبنرات والنوافذ: تُرفع من لوحة التحكم) */
    public const DESIGN_KEYS = ['sections', 'announcements', 'announce_mode', 'announce_shape', 'announce_close', 'hero', 'strip', 'toplinks',
        'catrow', 'listing', 'buybar', 'pdp', 'icons', 'bottomnav', 'footer', 'cart', 'checkout', 'intro', 'perks', 'header', 'style'];

    /** مفاتيح تُدمج مع الحالية بدل أن تستبدلها (TAS-2923): يرسل المساعد ما يغيّره فقط */
    public const MERGE_KEYS = ['intro', 'perks', 'header', 'style', 'hero', 'pdp', 'listing'];

    /** إعدادات المتجر التي يعدّلها المساعد (TAS-2905) */
    public const SETTINGS_KEYS = ['name', 'slug', 'tagline', 'notice', 'phone', 'pickup', 'delivery', 'delivery_fee', 'free_delivery_over', 'min_order', 'prep_minutes', 'require_login', 'is_active'];

    /**
     * ملفات المحادثة (TAS-2913): ChatGPT يمرّر الملف الذي أرفقه المستخدم إلى هذه الحقول كائنًا فيه download_url مؤقت
     * (openai/fileParams في _meta الأداة)، فلا يحتاج التاجر إلى رابط ولا رفع آخر
     */
    /** تحليل اسم النطاق إلى عناوين (يُستبدل في الاختبارات) */
    public static ?\Closure $resolve = null;

    public const FILE_PARAMS = ['upload_store_media' => ['file'], 'upload_category_image' => ['file'], 'upload_digital_product' => ['file'], 'upload_product_images' => ['files'], 'deliver_order_file' => ['file']];

    /** أدوات بلا قسم متاحة لكل ربط (والباقي بلا قسم لمن يعدّل) */
    public const FOR_ALL = ['list_changes', 'explain'];

    public const WRITE_SCOPES = ['store.design', 'products.write', 'products.order', 'store.manage', 'store.media', 'digital.write', 'orders.fulfil'];

    public const MAX_IMAGE_KB = 8192;

    public const MAX_FILE_KB = 51200;

    public function __construct(private McpGrant $grant) {}

    /** تعريف الأدوات: [الاسم => [الصلاحية، قراءة فقط، الوصف، الخصائص، المطلوب]] */
    public static function definitions(): array
    {
        $store = ['type' => 'string', 'description' => 'معرّف المتجر (id من list_stores). يُترك إذا كان للمنشأة متجر واحد.'];
        // شكل كائن الملف كما يشترطه ChatGPT حرفيًا (الحقول الأربعة، والإجباري download_url وfile_id فقط)، وإلا تجاهل fileParams وأرسل اسم الملف وحده
        $chatFile = ['type' => 'object', 'description' => 'الملف الذي أرفقه المستخدم في المحادثة (يملؤه ChatGPT تلقائيًا)، وهو الطريق الأول',
            'properties' => ['download_url' => ['type' => 'string'], 'file_id' => ['type' => 'string'], 'mime_type' => ['type' => 'string'], 'file_name' => ['type' => 'string']],
            'required' => ['download_url', 'file_id'], 'additionalProperties' => false];
        $id = fn ($d) => ['type' => 'string', 'description' => $d];

        return [
            'list_stores' => ['store.read', true, 'المتاجر الإلكترونية للمنشأة: الاسم والرابط والحالة وطرق الاستلام.', [], []],
            'get_store_design' => ['store.read', true, 'تصميم المتجر بعد التطبيع لجهاز (general مشترك، desktop، mobile) مع ألوان الهوية وقائمة الأقسام وصفحات المتجر. ابدأ بها قبل أي تعديل.',
                ['store' => $store, 'device' => ['type' => 'string', 'enum' => ['general', 'desktop', 'mobile']]], []],
            'list_pages' => ['store.read', true, 'صفحات المتجر (من نحن، الولاء…) بأقسامها.', ['store' => $store, 'page' => $id('رقم الصفحة لعرض أقسامها كاملة')], []],
            'list_categories' => ['products.read', true, 'التصنيفات بترتيبها وعدد منتجاتها.', [], []],
            'list_products' => [['products.read', 'orders.fulfil'], true, 'المنتجات (بحث بالاسم أو الرمز، وتصفية بالتصنيف)، 50 في الصفحة.',
                ['search' => ['type' => 'string'], 'category' => $id('معرّف التصنيف'), 'page' => ['type' => 'integer', 'minimum' => 1]], []],
            'get_product' => [['products.read', 'orders.fulfil'], true, 'تفاصيل منتج.', ['product' => $id('معرّف المنتج')], ['product']],
            'dashboard_summary' => ['dashboard.read', true, 'ملخص المبيعات (الصافي وعدد الفواتير ومتوسطها) وطلبات المتجر الجديدة والأكثر مبيعًا لفترة.',
                ['period' => ['type' => 'string', 'enum' => ['today', 'week', 'month']]], []],
            'daily_brief' => ['dashboard.read', true, 'ملخص يوم التاجر وأولوياته: المبيعات حتى الآن مقارنةً بالأمس وبنفس اليوم من الأسبوع الماضي حتى الساعة نفسها، والطلبات النشطة وأقدم طلب جديد، والنواقص، والعروض القريبة من الانتهاء، والتعديلات المنتظرة لموافقته. ومعها priorities مرتبة «ماذا أفعل اليوم» [{urgency high|medium|low, title, why, tool}]، وtool الأداة التي تنفّذ البند أو تفصّله (null إن لم تكن متاحة لهذا الربط). ابدأ بها حين يسأل التاجر عن يومه.', [], []],
            'list_reminders' => ['dashboard.read', true, 'تذكيرات التاجر: العنوان والملاحظات والموعد (بتوقيت المنشأة) والأولوية، وoverdue للمتأخر، وall_day للتذكير بتاريخ بلا وقت. status: open (الافتراضي، المفتوحة بالموعد الأقرب) أو done أو all.',
                ['status' => ['type' => 'string', 'enum' => ['open', 'done', 'all']]], []],
            'save_reminder' => ['dashboard.write', false, 'ينشئ تذكيرًا للتاجر أو يعدّله (reminder للتعديل، والمرسل فقط يتغير): title، وnotes، وdue_at (تاريخ أو تاريخ ووقت بتوقيت المنشأة، null بلا موعد)، وpriority (high|medium|low). done=true يعلّمه منجزًا وfalse يعيد فتحه، وdelete=true يحذفه. يظهر المتأخر وتذكيرات اليوم في daily_brief. dry_run متاح.',
                ['reminder' => ['type' => 'string', 'description' => 'معرّف التذكير من list_reminders'], 'title' => ['type' => 'string', 'maxLength' => 160], 'notes' => ['type' => ['string', 'null']],
                    'due_at' => ['type' => ['string', 'null'], 'description' => 'YYYY-MM-DD (طوال اليوم، لا يتأخر إلا بعد انقضائه) أو YYYY-MM-DD HH:MM'], 'priority' => ['type' => 'string', 'enum' => array_keys(MerchantReminder::PRIORITIES)],
                    'done' => ['type' => 'boolean'], 'delete' => ['type' => 'boolean'], 'dry_run' => ['type' => 'boolean'], 'summary' => ['type' => 'string']], []],
            'explain' => [null, true, 'يشرح شاشة أو مصطلحًا في النظام من نص ثابت معتمد: العنوان والشرح ورابط الشاشة والأدوات المتاحة منه. بلا topic يعيد قائمة المواضيع. اشرح للتاجر منه ولا تخمّن.',
                ['topic' => ['type' => 'string', 'enum' => array_keys(Explain::TOPICS)]], []],
            'list_changes' => [null, true, 'سجل تعديلات المساعد: المنشورة والمعلّقة بانتظار موافقة التاجر والمتراجع عنها.', ['status' => ['type' => 'string', 'enum' => array_keys(McpChange::STATUSES)]], []],
            'update_store_design' => ['store.design', false, 'يعدّل مفاتيح من تصميم المتجر (دمج على المفتاح كله، بالشكل نفسه الذي تعيده get_store_design). المفاتيح: '.implode('، ', self::DESIGN_KEYS).'. sections [{key, on, title, title_en, subtitle, subtitle_en}] بالترتيب (العنوان الفرعي حتى 120 حرفًا تحت عنوان القسم). intro (الواجهة الرئيسية Hero) يُدمج مع الحالي: show ('.implode('|', array_keys(StoreLook::INTRO_SHOW)).'؛ auto حين لا توجد بنرات)، وtitle وtitle_en وtext وtext_en، وcta_on وcta وcta_en وlink (بلا رابط = صفحة المنتجات)، وalign ('.implode('|', array_keys(StoreLook::INTRO_ALIGN)).') وvalign ('.implode('|', array_keys(StoreLook::INTRO_VALIGN)).') وheight ('.implode('|', array_keys(StoreLook::INTRO_HEIGHTS)).') وtitle_size ('.implode('|', array_keys(StoreLook::INTRO_TITLE_SIZES)).') وoverlay (0–80 بخطوة 10) وbg وfg (#rrggbb أو null)؛ وصورتها تُرفع بـ upload_store_media kind=hero، وimage=null يحذفها. perks (عبارات الخدمات تحت الواجهة) يُدمج: on، وauto {'.implode(', ', array_keys(StoreLook::PERKS)).'} لإظهار التلقائية أو إخفائها، وitems [{text, text_en}] حتى '.StoreLook::MAX_PERKS.' عبارات تظهر أولًا، وstyle (pill|plain) وalign. header (الرأس) يُدمج: bg وfg وbg_dark وfg_dark، وlogo ('.implode('|', array_keys(StoreLook::LOGO_SIZES)).')، وlogo_at (موضع الشعار على هذا الجهاز: '.implode('|', array_keys(StoreLook::LOGO_PLACES)).'؛ center بين زر القائمة والأيقونات)، وname (اسم العلامة بجوار الشعار على هذا الجهاز، والجوال أيضًا)، وname_text وname_text_en (نص مختصر لكل لغة حتى '.StoreLook::NAME_MAX.' حرفًا بدل الاسم الطويل، وnull = اسم العلامة بلغة الصفحة)، وname_size ('.implode('|', array_keys(StoreLook::NAME_SIZES)).')، وsearch (زر البحث في الرأس)، وaccount (زر العميل بعد الدخول: '.implode('|', array_keys(StoreLook::ACCOUNT_STYLES)).') وaccount_tone ('.implode('|', array_keys(StoreLook::ACCOUNT_TONES)).'). style (مشترك للجهازين، بلا device) يُدمج: bg وbg_dark (خلفية المتجر)، وfont ('.implode('|', array_keys(CustomTheme::FONTS)).' أو null)، وscale وheading ('.implode('|', array_keys(StoreLook::TEXT_SCALES)).')، وhead_align (محاذاة عناوين أقسام الرئيسية: '.implode('|', array_keys(StoreLook::HEAD_ALIGN)).') وmore_at (رابط «عرض الكل»: '.implode('|', array_keys(StoreLook::MORE_PLACES)).')، وmode (وضع العرض: '.implode('|', array_keys(StoreLook::THEME_MODES)).'؛ toggle يُظهر زر الفاتح والداكن، وauto يتبع جهاز العميل بلا زر، وlight أو dark ثابت بلا زر)، وreveal (ظهور الأقسام مع التمرير: '.implode('|', array_keys(StoreMotion::REVEALS)).') وcursor ('.implode('|', array_keys(StoreMotion::CURSORS)).') وcounter (عدّاد الأقسام: '.implode('|', array_keys(StoreMotion::COUNTERS)).'). hero يُدمج أيضًا، وفيه cols (1|2|3 بنرات ظاهرة معًا). listing يُدمج مع الحالي: cols (البطاقات في الصف على الشاشات الواسعة '.implode('|', OnlineStore::LIST_COLS).') وcols_mobile (على الجوال '.implode('|', OnlineStore::LIST_COLS_MOBILE).')، وللبطاقة الواحدة في الصف one_width ('.implode('|', array_keys(OnlineStore::ONE_WIDTHS)).') وone_layout ('.implode('|', array_keys(OnlineStore::ONE_LAYOUTS)).'؛ side = الصورة بجانب النص)، وlisting.card فيه frame (إطار البطاقة: '.implode('|', array_keys(OnlineStore::CARD_FRAMES)).') وbg وbg_dark وfg وborder وbtn_bg وbtn_bg_dark (لون زر «أضف للسلة»، null = لون الهوية) وbtn ('.implode('|', array_keys(StoreLook::CARD_BTN_STYLES)).') وbtn_shape ('.implode('|', array_keys(StoreLook::CARD_BTN_SHAPES)).') وpad ('.implode('|', array_keys(StoreLook::CARD_PADS)).') وfit (contain|cover) وactions (مكان زري المفضلة والعرض السريع: '.implode('|', array_keys(OnlineStore::CARD_ACTIONS)).')، والخيارات على البطاقة (TAS-2936، لكل جهاز): swatches (إظهارها) وsw_shape ('.implode('|', array_keys(OnlineStore::SW_SHAPES)).'؛ thumb صورة المتغير المصغرة) وsw_size ('.implode('|', array_keys(OnlineStore::SW_SIZES)).') وsw_place ('.implode('|', array_keys(OnlineStore::SW_PLACES)).'؛ image على الصورة) وsw_max ('.implode('|', OnlineStore::SW_MAX).' ثم +N) وsw_switch ('.implode('|', array_keys(OnlineStore::SW_SWITCH)).'). pdp (صفحة المنتج، لكل جهاز) يُدمج: trust (شريط الثقة تحت زر الشراء: on، وitems [{icon ('.implode('|', OnlineStore::TRUST_ICONS).'), text, text_en}] حتى '.OnlineStore::TRUST_MAX.'، وبلا items: تسوّق آمن وتوصيل سريع وخدمة العملاء)، open (طريقة فتح المنتج عند الضغط عليه: '.implode('|', array_keys(OnlineStore::PDP_OPEN)).'؛ right وleft لوحة جانبية (drawer تعني right)، وmodal نافذة في الوسط (وورقة من الأسفل على الجوال)، والرابط المباشر صفحة كاملة دائمًا)، وorder (ترتيب أقسام الصفحة بعد العنوان: '.implode('|', array_keys(OnlineStore::PDP_SECTIONS)).'؛ الناقص يُكمل بالترتيب الافتراضي). cart (صفحة السلة، مشتركة للجهازين، تُستبدل كلها): layout ('.implode('|', array_keys(OnlineStore::CART_LAYOUTS)).'؛ below = الملخص تحت المنتجات)، وcoupon (مربع كود الخصم) وcontinue (رابط «متابعة التسوق») وfree_bar (شريط التقدم نحو التوصيل المجاني) وsuggest («قد يعجبك أيضًا» من الأكثر مبيعًا)، وnotice وnotice_en وtone ('.implode('|', array_keys(OnlineStore::CO_TONES)).'). catrow (بطاقات التصنيفات) يُدمج مع الحالي: shape ('.implode('|', array_keys(OnlineStore::CAT_SHAPES)).')، وsize ('.implode('|', array_keys(OnlineStore::CAT_SIZES)).')، وfit (cover تملأ الصورة الشكل كله، contain كاملة بهامش)، وlayout ('.implode('|', array_keys(OnlineStore::CAT_LAYOUTS)).')، وalign ('.implode('|', array_keys(OnlineStore::CAT_ALIGN)).'؛ center يوسّط العنوان والبطاقات)، وtone وcolor وcount وsubs وmenu، وitems [{cat, on}] للترتيب والإظهار (الصور تبقى، وتُرفع بـ upload_category_image). dry_run=true يعيد النتيجة دون حفظ.',
                ['store' => $store, 'device' => ['type' => 'string', 'enum' => ['general', 'desktop', 'mobile'], 'description' => 'general = المشترك (الافتراضي)'],
                    'design' => ['type' => 'object', 'description' => 'المفاتيح الجديدة وقيمها'], 'summary' => ['type' => 'string', 'description' => 'وصف قصير للتعديل يراه التاجر'], 'dry_run' => ['type' => 'boolean']], ['design']],
            'set_brand_colors' => ['store.design', false, 'لونا الهوية (الأساسي والثانوي) بصيغة #RRGGBB، للوضع الفاتح أو الداكن أو كليهما. الثانوي اختياري (يُشتق تلقائيًا).',
                ['primary' => ['type' => 'string'], 'secondary' => ['type' => 'string'], 'mode' => ['type' => 'string', 'enum' => ['light', 'dark', 'both']]], ['primary']],
            'save_page' => ['store.design', false, 'ينشئ صفحة في المتجر أو يعدّلها بأقسام: '.implode('، ', array_keys(StorePageBlocks::TYPES)).'. كل قسم {type, ...حقوله، style}. وفي النصوص متغيرات تُملأ من الإعداد الفعلي، فاستعملها بدل كتابة طرق الدفع والشحن نصًا: '.implode('، ', array_map(fn ($v) => '{'.$v[0].'}', StorePageVars::VARS)).'.',
                ['store' => $store, 'page' => $id('رقم الصفحة للتعديل (يُترك للجديدة)'), 'title' => ['type' => 'string'], 'title_en' => ['type' => 'string'],
                    'blocks' => ['type' => 'array', 'items' => ['type' => 'object']], 'show_in' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(StorePageBlocks::SHOW_IN)]],
                    'is_active' => ['type' => 'boolean'], 'hide_chrome' => ['type' => 'boolean', 'description' => 'صفحة هبوط بلا رأس المتجر وتذييله']], ['title', 'blocks']],
            'library_search' => ['products.read', true, 'البحث في مكتبة المنتجات الجاهزة المفعّلة للمنشأة (أصناف بأسمائها وتصنيفاتها وأحجامها وأسعار مقترحة من السوق، ليست في أصناف التاجر بعد). بالاسم أو الباركود كاملًا. وبلا مكتبة مفعّلة تعيد المكتبات المتاحة ليفعّلها التاجر من صفحة الأصناف.',
                ['search' => ['type' => 'string']], ['search']],
            'library_add' => ['products.write', false, 'يضيف صنفًا من مكتبة المنتجات إلى أصناف التاجر بسعره المقترح أو بالسعر المعطى (بطريقة تسعير المنشأة)، مع تصنيفه (إن وُجد عند التاجر) وحجمه، والباركود والصورة حين يُنشر فورًا. يمر بموافقة التاجر مثل save_product.',
                ['item' => $id('معرّف صنف المكتبة من library_search'), 'price' => ['type' => 'number', 'minimum' => 0]], ['item']],
            'list_category_icons' => ['products.read', true, 'مكتبة أيقونات التصنيفات: المفتاح والاسم والمجموعة (طعام، مشروبات، أزياء، إلكترونيات، المنزل…). يُمرَّر المفتاح في save_category.', [], []],
            'save_category' => ['products.write', false, 'ينشئ تصنيفًا أو يعدّل اسمه وأبه وأيقونته. icon مفتاح من list_category_icons، وفارغ يحذف الأيقونة. الأيقونة تحل محل صورة التصنيف في العرض (الصورة ثم الأيقونة ثم الحرف الأول).',
                ['category' => $id('للتعديل'), 'name' => ['type' => 'string'], 'name_en' => ['type' => 'string'], 'parent' => $id('التصنيف الأب'), 'icon' => ['type' => 'string', 'description' => 'مفتاح أيقونة، أو فارغ للحذف']], ['name']],
            'list_modifier_groups' => ['products.read', true, 'مجموعات إضافات الأصناف (الحجم، الإضافات، النكهات…): لكل مجموعة kind (single خيار واحد | multiple متعدد)، وrequired، وmin وmax، وallow_qty (يتكرر الخيار بعدد، والحدّان على مجموع الأعداد مثل بكج 6 حبات)، وactive، وخياراتها {id, name, name_en, price الزيادة على سعر الصنف, default, max_qty حد الخيار مع التكرار, item صنف المتجر الذي يمثله الخيار, part المكوّن المخزني وpart_qty كميته}، والأصناف المربوطة.', [], []],
            'save_modifier_group' => ['products.write', false, 'ينشئ مجموعة إضافات أو يعدّلها (group للتعديل) أو يحذفها (delete=true). kind: single خيار واحد، أو multiple متعدد بحدين min وmax (بلا max = بلا حد). required=true إجبارية (min على الأقل 1). allow_qty (للمتعدد فقط) يجعل العميل يختار عددًا من كل خيار بأزرار + و−، والحدّان على مجموع الأعداد (مثلًا 6 حبات بالضبط: min=6 وmax=6)، وmax_qty لكل خيار حد اختياري. options تستبدل الخيارات كاملة بترتيبها (بلا options تبقى كما هي): {id للإبقاء على خيار موجود, item معرّف صنف من أصناف المتجر يكون هو الخيار (يأخذ اسميه وصورته ويتزامن معه ويُخفى عند إيقافه، فلا يلزم name)، name, name_en, price الزيادة (0 داخل البكج), default, max_qty, part معرّف صنف مخزني يُخصم, part_qty كميته لكل وحدة مبيعة}. products تستبدل الأصناف المربوطة (المعرّفات العامة، والصنف ذو الأحجام بأبيه). السعر الإضافي يُضرب في العدد، والمكوّن يُخصم بالعدد. dry_run=true يعيد النتيجة دون حفظ.',
                ['group' => $id('معرّف المجموعة للتعديل'), 'name' => ['type' => 'string'], 'name_en' => ['type' => 'string'], 'kind' => ['type' => 'string', 'enum' => ['single', 'multiple']],
                    'required' => ['type' => 'boolean'], 'min' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100], 'max' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 100], 'allow_qty' => ['type' => 'boolean'], 'active' => ['type' => 'boolean'],
                    'options' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'name_en' => ['type' => 'string'], 'price' => ['type' => 'number', 'minimum' => 0],
                        'default' => ['type' => 'boolean'], 'max_qty' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 100], 'item' => ['type' => 'string'], 'part' => ['type' => 'string'], 'part_qty' => ['type' => 'number', 'exclusiveMinimum' => 0]]]],
                    'products' => ['type' => 'array', 'items' => ['type' => 'string']], 'delete' => ['type' => 'boolean'], 'dry_run' => ['type' => 'boolean'], 'summary' => ['type' => 'string']], []],
            'save_product' => [['products.write', 'orders.fulfil'], false, 'ينشئ منتجًا (مخزني أو خدمة، أو رقمي مع digital_kind) أو يعدّل اسمه ووصفه وسعره وتصنيفه وحالته. الأسعار بالريال شاملة حسب إعداد المنشأة. ربط «تنفيذ الطلبات» وحده ينشئ المنتجات الرقمية ويعدّلها فقط.',
                ['product' => $id('للتعديل'), 'name' => ['type' => 'string'], 'name_en' => ['type' => 'string'], 'description' => ['type' => 'string'], 'description_en' => ['type' => 'string'],
                    'price' => ['type' => 'number', 'minimum' => 0], 'cost' => ['type' => 'number', 'minimum' => 0], 'category' => $id('معرّف التصنيف'), 'type' => ['type' => 'string', 'enum' => ['stock', 'service']],
                    'sku' => ['type' => 'string'], 'is_active' => ['type' => 'boolean'], 'is_sellable' => ['type' => 'boolean'],
                    // البقالة (TAS-2970): تظهر في المنيو الإلكتروني وصفحة المنتج
                    'allergens' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(Product::ALLERGENS)], 'description' => 'مسببات الحساسية ([] يمسحها)'],
                    'net_amount' => ['type' => 'number', 'minimum' => 0, 'description' => 'الحجم أو الوزن الصافي للعبوة (0 يمسحه)'], 'net_unit' => ['type' => 'string', 'enum' => array_keys(Product::NET_UNITS)],
                    'pack_count' => ['type' => 'integer', 'minimum' => 0, 'description' => 'عدد الحبات في العبوة (كرتون 12)'],
                    'order_step' => ['type' => 'number', 'minimum' => 0, 'description' => 'خطوة كمية الطلب (الموزون بالكيلو، مثل 0.25)'], 'order_min' => ['type' => 'number', 'minimum' => 0], 'order_max' => ['type' => 'number', 'minimum' => 0],
                    'nutrition' => ['type' => 'object', 'description' => 'القيمة الغذائية (لكل 100 غ أو مل في البقالة، ولكل حصة في المطعم) بمفاتيح: '.collect(Product::NUTRIENTS)->map(fn ($n, $k) => $k.' ('.$n[1].')')->join(', ').' ({} يمسحها). تظهر «الحقائق الغذائية» في نافذة الصنف بالمنيو'],
                    'calories' => ['type' => 'integer', 'description' => 'السعرات الحرارية للحصة (0 يمسحها)'],
                    // المنيو الإبداعي (TAS-2973)
                    'menu_icon' => ['type' => 'string', 'enum' => [...MenuArt::iconKeys(), 'none'], 'description' => 'أيقونة الصنف بجانب اسمه في المنيو الإلكتروني (none يمسحها)'],
                    // خيارات الشراء (TAS-3046): متغيرات الصنف تظهر في المنيو بطاقة واحدة يختار الزبون منها
                    'variant_desc' => ['type' => 'string', 'description' => 'لمتغير فقط (product = معرّف المتغير): وصف خيار الشراء تحت اسمه في المنيو، حتى 160 حرفًا (نص فارغ يمسحه)'],
                    'variant_desc_en' => ['type' => 'string', 'description' => 'وصف خيار الشراء بالإنجليزية'],
                    'digital_kind' => ['type' => 'string', 'enum' => array_keys(DigitalGoods::KINDS), 'description' => 'لمنتج رقمي جديد: codes رموز، file ملف، license ترخيص. اضبط التفاصيل بعدها بـ configure_digital_delivery']], []],
            'reorder_categories' => ['products.order', false, 'ترتيب التصنيفات: قائمة معرّفاتها بالترتيب المطلوب (غير المذكورة بعدها).', ['order' => ['type' => 'array', 'items' => ['type' => 'string']]], ['order']],
            'set_featured_products' => ['products.order', false, 'الأصناف المميزة في رئيسية المتجر بالترتيب (قسم featured).', ['store' => $store, 'products' => ['type' => 'array', 'items' => ['type' => 'string']]], ['products']],
            'create_store' => ['store.manage', false, 'ينشئ متجرًا إلكترونيًا للمنشأة (يحتاج إضافة «المتجر الإلكتروني» مفعّلة). الفرع وموقع التجهيز اختياريان (الأول افتراضيًا). يُنشأ موقوفًا ما لم تمرّر is_active=true.',
                ['name' => ['type' => 'string'], 'slug' => ['type' => 'string', 'description' => 'رابط المتجر: حروف إنجليزية صغيرة وأرقام وشرطة (يُولَّد من الاسم إن تُرك)'],
                    'branch' => $id('رقم الفرع'), 'location' => $id('رقم موقع التجهيز'), 'tagline' => ['type' => 'string'], 'phone' => ['type' => 'string'],
                    'pickup' => ['type' => 'boolean'], 'delivery' => ['type' => 'boolean'], 'delivery_fee' => ['type' => 'number', 'minimum' => 0], 'min_order' => ['type' => 'number', 'minimum' => 0],
                    'is_active' => ['type' => 'boolean']], ['name']],
            'update_store_settings' => ['store.manage', false, 'يعدّل إعدادات المتجر: '.implode('، ', self::SETTINGS_KEYS).'. is_active=true يفتح المتجر للعملاء.',
                ['store' => $store, 'name' => ['type' => 'string'], 'slug' => ['type' => 'string'], 'tagline' => ['type' => 'string'], 'notice' => ['type' => 'string'], 'phone' => ['type' => 'string'],
                    'pickup' => ['type' => 'boolean'], 'delivery' => ['type' => 'boolean'], 'delivery_fee' => ['type' => 'number', 'minimum' => 0], 'free_delivery_over' => ['type' => 'number', 'minimum' => 0],
                    'min_order' => ['type' => 'number', 'minimum' => 0], 'prep_minutes' => ['type' => 'integer', 'minimum' => 0], 'require_login' => ['type' => 'boolean'], 'is_active' => ['type' => 'boolean']], []],
            'upload_store_media' => ['store.media', false, 'يرفع صورة (JPG أو PNG أو WebP حتى 8 ميغابايت) من file (الصورة التي أرفقها المستخدم في المحادثة)، أو upload (من create_upload_link حين لا يمرّر المساعد ملفات المحادثة)، أو content_base64، أو رابط https عام: kind=logo شعار المنشأة، أو banner بنر جديد في المتجر، أو hero صورة خلفية الواجهة الرئيسية (intro) لكل الأجهزة، أو product_image الصورة الرئيسية لمنتج، أو product_gallery صورة إضافية له.',
                ['kind' => ['type' => 'string', 'enum' => ['logo', 'banner', 'hero', 'product_image', 'product_gallery']], 'file' => $chatFile, 'upload' => ['type' => 'string', 'description' => 'معرّف رفع من create_upload_link (بدل content_base64 وurl)'], 'upload_file' => ['type' => 'string', 'description' => 'رقم الملف في الرفع (يبدأ من 1) أو اسمه، والافتراضي الأول'], 'content_base64' => ['type' => 'string'], 'url' => ['type' => 'string'], 'filename' => ['type' => 'string'],
                    'store' => $store, 'product' => $id('للصورة: معرّف المنتج'), 'title' => ['type' => 'string', 'description' => 'للبنر'], 'placement' => ['type' => 'string', 'enum' => array_keys(StoreBanner::PLACEMENTS)],
                    'link_product' => $id('للبنر: منتج يفتحه'), 'link_category' => $id('للبنر: تصنيف يفتحه')], ['kind']],
            'upload_category_image' => ['store.media', false, 'صورة مستقلة لتصنيف في المتجر (JPG أو PNG أو WebP حتى 8 ميغابايت، تُقص مربعة 480×480): من file (المرفقة في المحادثة)، أو upload من create_upload_link، أو content_base64، أو رابط https. تظهر في بطاقات التصنيفات وقوائمها بدل الشعار. remove=true يحذف صورة التصنيف فيعود الشعار.',
                ['category' => $id('معرّف التصنيف (من list_categories)'), 'store' => $store, 'file' => $chatFile, 'upload' => ['type' => 'string', 'description' => 'معرّف رفع من create_upload_link (بدل content_base64 وurl)'], 'upload_file' => ['type' => 'string', 'description' => 'رقم الملف في الرفع (يبدأ من 1) أو اسمه، والافتراضي الأول'],
                    'content_base64' => ['type' => 'string'], 'url' => ['type' => 'string'], 'filename' => ['type' => 'string'], 'remove' => ['type' => 'boolean']], ['category']],
            'upload_digital_product' => [['digital.write', 'orders.fulfil'], false, 'محتوى منتج رقمي: ملف للتحميل (file المرفق في المحادثة، أو upload من create_upload_link، أو content_base64 أو رابط https، حتى 50 ميغابايت) لمنتج شكله file، أو رموز (codes: سطر لكل رمز) لمنتج شكله codes. اضبط الشكل أولًا بـ configure_digital_delivery.',
                ['product' => $id('معرّف المنتج'), 'file' => $chatFile, 'upload' => ['type' => 'string', 'description' => 'معرّف رفع من create_upload_link (بدل content_base64 وurl)'], 'upload_file' => ['type' => 'string', 'description' => 'رقم الملف في الرفع (يبدأ من 1) أو اسمه، والافتراضي الأول'], 'content_base64' => ['type' => 'string'], 'url' => ['type' => 'string'], 'filename' => ['type' => 'string'], 'codes' => ['type' => 'string'], 'cost' => ['type' => 'number', 'minimum' => 0]], ['product']],
            'configure_digital_delivery' => [['digital.write', 'orders.fulfil'], false, 'يجعل المنتج رقميًا ويضبط تسليمه بعد الدفع: kind (codes رموز، file ملف، license ترخيص يُولَّد)، وعدد مرات التحميل ومدة الرابط بالأيام وتعليمات الاستخدام وقالب الترخيص وحد تنبيه الرموز.',
                ['product' => $id('معرّف المنتج'), 'kind' => ['type' => 'string', 'enum' => array_keys(DigitalGoods::KINDS)], 'max_downloads' => ['type' => 'integer', 'minimum' => 1], 'link_days' => ['type' => 'integer', 'minimum' => 1],
                    'instructions' => ['type' => 'string'], 'pattern' => ['type' => 'string', 'description' => 'قالب الترخيص مثل XXXX-XXXX'], 'low_at' => ['type' => 'integer', 'minimum' => 0],
                    'prep' => ['type' => 'string', 'enum' => array_keys(DigitalGoods::PREPS), 'description' => 'ready جاهز يُسلَّم ويكتمل فور الدفع (يحتاج الملف مرفوعًا)، prepare يُجهَّز بعد الطلب ويسلّمه المتجر. وملاحظة العميل أو ما يرفقه في الطلب تجعله يُجهَّز دائمًا'],
                    'send' => ['type' => 'string', 'enum' => ['default', ...array_keys(DigitalGoods::SENDS)], 'description' => 'طريقة التوصيل مع صفحة الطلب: email البريد (من بريد المتجر المربوط)، whatsapp يرسله الموظف، both، page صفحة الطلب فقط، default إعداد المتجر']], ['product', 'kind']],
            // TAS-2907: قراءة الإعدادات والوسائط والمعاينة والدفع والطلبات
            'get_store_settings' => ['store.read', true, 'إعدادات المتجر كاملة: الاسم والرابط والتواصل والاستلام والتوصيل ورسومه والحد الأدنى ومدة التجهيز والحالة والفرع وموقع التجهيز.', ['store' => $store], []],
            'get_store_preview' => ['store.read', true, 'جاهزية المتجر قبل فتحه للعملاء: الرابط، والحالة، وقائمة تحقق (الشعار، والبنرات، والمنتجات المعروضة وصورها، وطرق الاستلام، والدفع) مع ما ينقص.', ['store' => $store], []],
            'list_media' => ['store.read', true, 'مكتبة الوسائط: الشعار، وبنرات المتجر، وصور المنتجات (الرئيسية والإضافية) مع روابطها، 50 منتجًا في الصفحة.',
                ['store' => $store, 'page' => ['type' => 'integer', 'minimum' => 1], 'without_image' => ['type' => 'boolean', 'description' => 'المنتجات التي بلا صورة فقط']], []],
            'upload_product_images' => ['store.media', false, 'يرفع عدة صور لمنتج دفعة واحدة (حتى 10، JPG أو PNG أو WebP حتى 8 ميغابايت لكل صورة، الصور المرفقة في المحادثة في files، أو images بكل صورة upload+upload_file من create_upload_link أو content_base64 أو url): الأولى رئيسية إن لم تكن له صورة أو set_main=true، والباقي في صوره الإضافية.',
                ['product' => $id('معرّف المنتج'), 'images' => ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'object', 'properties' => ['upload' => ['type' => 'string', 'description' => 'معرّف رفع من create_upload_link (بدل content_base64 وurl)'], 'upload_file' => ['type' => 'string', 'description' => 'رقم الملف في الرفع (يبدأ من 1) أو اسمه، والافتراضي الأول'], 'content_base64' => ['type' => 'string'], 'url' => ['type' => 'string'], 'filename' => ['type' => 'string']]]],
                    'files' => ['type' => 'array', 'maxItems' => 10, 'items' => $chatFile, 'description' => 'الصور التي أرفقها المستخدم في المحادثة (يملؤها ChatGPT تلقائيًا)'],
                    'set_main' => ['type' => 'boolean']], ['product']],
            'delete_media' => ['store.media', false, 'يحذف وسيطًا (يمكن التراجع عنه بـ undo_change): kind=banner (banner)، أو product_image (الصورة الرئيسية لـ product)، أو product_gallery (file من صور product الإضافية)، أو logo.',
                ['kind' => ['type' => 'string', 'enum' => ['banner', 'product_image', 'product_gallery', 'logo']], 'store' => $store, 'banner' => $id('رقم البنر من list_media'), 'product' => $id('معرّف المنتج'), 'file' => ['type' => 'string', 'description' => 'اسم الصورة الإضافية من list_media']], ['kind']],
            'get_payment_settings' => ['store.read', true, 'طرق الدفع في المتجر: الدفع عند الاستلام، والبطاقات (مدى وفيزا وماستركارد وApple Pay)، وتابي، وتمارا. لكل طريقة: التفعيل، والحساب (المنصة أو حساب المتجر)، وجاهزيتها، وما ينقصها. بلا أي مفاتيح سرية.', ['store' => $store], []],
            'update_payment_settings' => ['store.manage', false, 'يشغّل طرق الدفع في المتجر أو يوقفها (cod للدفع عند الاستلام، وcard وtabby وtamara وmispay وneo: true أو false). الدفع عند الاستلام الموقوف يبقى ظاهرًا ما دام المتجر بلا دفع إلكتروني. الدفع بحساب المنصة يعمل فور اكتمال بيانات المنشأة، ومفاتيح الحسابات الخاصة وطلب إعادة التشغيل بعد إيقاف المنصة من لوحة التحكم فقط.',
                ['store' => $store, 'cod' => ['type' => 'boolean'], 'card' => ['type' => 'boolean'], 'tabby' => ['type' => 'boolean'], 'tamara' => ['type' => 'boolean'], 'mispay' => ['type' => 'boolean'], 'neo' => ['type' => 'boolean']], []],
            'list_online_orders' => [['orders.read', 'orders.fulfil'], true, 'طلبات المتجر الإلكتروني (الأحدث أولًا، 30 في الصفحة) مع تصفية بالحالة أو رقم الطلب أو جوال العميل. ربط «تنفيذ الطلبات» يرى رمز العميل (customer_code) فقط ويبحث برقم الطلب.',
                ['store' => ['type' => 'string', 'description' => 'معرّف المتجر (اختياري: كل المتاجر)'], 'status' => ['type' => 'string', 'enum' => array_keys(OnlineOrder::STATUSES)], 'search' => ['type' => 'string'], 'page' => ['type' => 'integer', 'minimum' => 1]], []],
            'get_online_order' => [['orders.read', 'orders.fulfil'], true, 'تفاصيل طلب إلكتروني: العميل، والاستلام أو التوصيل وعنوانه، والأصناف ونموذج الطلب، والمبالغ، والدفع، والحالة وتواريخها، والفاتورة، والملفات المسلَّمة. ربط «تنفيذ الطلبات» يرى رمز العميل فقط بلا اسمه وجواله وبريده وعنوانه، والمرفقات بصلاحية «مرفقات العملاء».', ['order' => $id('رقم الطلب (number) من list_online_orders')], ['order']],
            // TAS-2928: تنفيذ الطلبات بلا بيانات العميل
            'update_order_status' => ['orders.fulfil', false, 'ينقل الطلب إلى accepted (قبول وحجز الكمية) أو ready (جاهز). الإكمال بـ complete_order.',
                ['order' => $id('رقم الطلب'), 'status' => ['type' => 'string', 'enum' => ['accepted', 'ready']]], ['order', 'status']],
            'deliver_order_file' => ['orders.fulfil', false, 'يسلّم العميل ملفًا (file المرفق في المحادثة، أو upload من create_upload_link بغرض digital_files، أو content_base64 أو رابط https للتحميل، حتى 50 ميغابايت) أو رابطًا (link: https يفتحه العميل كما هو، مثل مجلد مشترك أو جلسة). يظهر في صفحة طلب العميل وفي صفحة الطلب عند التاجر. item رقم البند (يبدأ من 1) اختياري، وnote ملاحظة قصيرة للعميل.',
                ['order' => $id('رقم الطلب'), 'item' => ['type' => 'integer', 'minimum' => 1], 'file' => $chatFile, 'upload' => ['type' => 'string'], 'upload_file' => ['type' => 'string'], 'content_base64' => ['type' => 'string'], 'url' => ['type' => 'string', 'description' => 'رابط https لتحميل الملف منه'], 'filename' => ['type' => 'string'],
                    'link' => ['type' => 'string', 'description' => 'رابط https يُسلَّم كما هو (بدل الملف)'], 'name' => ['type' => 'string', 'description' => 'اسم يظهر للعميل'], 'note' => ['type' => 'string']], ['order']],
            'complete_order' => ['orders.fulfil', false, 'يُكمل طلبًا مدفوعًا بالكامل في المتجر: تصدر فاتورته من صندوق مفتوح في فرعه، وتُسلَّم المنتجات الرقمية، ويصير «مكتمل». الطلب الذي فيه خدمة تسليمها رقمي يحتاج ملفًا أو رابطًا مسلَّمًا أولًا. غير المدفوع يُكمله التاجر من لوحة التحكم.',
                ['order' => $id('رقم الطلب')], ['order']],
            // TAS-2913: ملفات المحادثة لا تصل إلى الأدوات، فالمستخدم يرفعها برابط مؤقت ثم تُستعمل بـ upload
            'create_upload_link' => [['store.media', 'digital.write', 'orders.fulfil'], false, 'بديل حين لا تصل ملفات المحادثة إلى أدوات الرفع (مثل Claude): ينشئ رابط رفع مؤقتًا (ساعة) أرسله للمستخدم ليرفع منه الصور أو الملفات من جهازه. بعد أن يرفعها تحقق بـ get_upload_status، ثم مرّر upload (وupload_file) إلى upload_store_media أو upload_category_image أو upload_product_images أو upload_digital_product. الملفات تبقى صالحة يومًا.',
                ['purpose' => ['type' => 'string', 'enum' => array_keys(McpUpload::PURPOSES), 'description' => 'logo شعار، banner بنرات، product_images صور منتجات، category_image صورة تصنيف (JPG أو PNG أو WebP حتى 8 ميغابايت)، digital_files ملفات رقمية (PDF وWord وPowerPoint وExcel وZIP… حتى 50 ميغابايت)'],
                    'note' => ['type' => 'string', 'description' => 'ما يرفعه المستخدم، يظهر في الصفحة (مثل: الشعار بخلفية شفافة)'], 'max_files' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10]], ['purpose']],
            'get_upload_status' => [['store.media', 'digital.write', 'orders.fulfil'], true, 'حالة رابط رفع: waiting (لم يرفع بعد)، أو received مع قائمة الملفات (الرقم والاسم والحجم والنوع)، أو expired.', ['upload' => ['type' => 'string']], ['upload']],
            // TAS-2924: نموذج الطلب لكل منتج (الحقول والخدمات الإضافية وإعدادات التنفيذ)، وكل تعديل لقطة واحدة يمكن التراجع عنها
            'get_order_form' => [['products.read', 'orders.fulfil'], true, 'نموذج الطلب لمنتج: الحقول (key وtype وlabel وrequired وoptions بأسعارها وshow_if)، والخدمات الإضافية (key وpricing وprice)، وإعدادات التنفيذ. المفاتيح (key) هي ما تمرّره لأدوات التعديل والترتيب.',
                ['product' => $id('معرّف المنتج')], ['product']],
            'save_order_field' => ['products.write', false, 'يضيف حقلًا إلى نموذج طلب المنتج أو يعدّله (مع field = مفتاحه؛ تُدمج الخصائص المرسلة فقط). type: '.implode('|', array_keys(OrderForms::TYPES)).'. لقائمة الاختيار والاختيار المتعدد options [{label, label_en, price}] (price زيادة على السعر، 0 = مجانًا؛ مرّر key للخيار الموجود ليبقى). min وmax للرقم، وmax لعدد الملفات (حتى '.OrderForms::MAX_FILES.'). show_if {field: مفتاح حقل اختيار قبله، values: [مفاتيح خياراته]} يُظهر الحقل حسب اختيار العميل، وnull يلغيه. position (يبدأ من 1) لمكان الحقل الجديد.',
                ['product' => $id('معرّف المنتج'), 'field' => $id('مفتاح الحقل للتعديل (يُترك للجديد)'), 'type' => ['type' => 'string', 'enum' => array_keys(OrderForms::TYPES)],
                    'label' => ['type' => 'string'], 'label_en' => ['type' => 'string'], 'required' => ['type' => 'boolean'], 'placeholder' => ['type' => 'string'], 'placeholder_en' => ['type' => 'string'],
                    'help' => ['type' => 'string'], 'help_en' => ['type' => 'string'], 'min' => ['type' => 'number'], 'max' => ['type' => 'number'],
                    'options' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['key' => ['type' => 'string'], 'label' => ['type' => 'string'], 'label_en' => ['type' => 'string'], 'price' => ['type' => 'number', 'minimum' => 0]]]],
                    'show_if' => ['type' => ['object', 'null'], 'properties' => ['field' => ['type' => 'string'], 'values' => ['type' => 'array', 'items' => ['type' => 'string']]]],
                    'position' => ['type' => 'integer', 'minimum' => 1]], ['product']],
            'save_order_addon' => ['products.write', false, 'يضيف خدمة إضافية مسعّرة لمنتج أو يعدّلها (مع addon = مفتاحها). pricing: fixed سعر ثابت، أو unit سعر لكل وحدة بكمية يختارها العميل حتى max_qty (وunit اسم الوحدة)، أو percent نسبة من سعر المنتج (price = النسبة، مثل 30). تُضاف إلى السعر حتى لو كان المنتج مجانيًا.',
                ['product' => $id('معرّف المنتج'), 'addon' => $id('مفتاح الخدمة للتعديل (يُترك للجديدة)'), 'name' => ['type' => 'string'], 'name_en' => ['type' => 'string'], 'description' => ['type' => 'string'], 'description_en' => ['type' => 'string'],
                    'pricing' => ['type' => 'string', 'enum' => array_keys(OrderForms::PRICING)], 'price' => ['type' => 'number', 'minimum' => 0], 'max_qty' => ['type' => 'integer', 'minimum' => 1], 'unit' => ['type' => 'string'], 'unit_en' => ['type' => 'string'],
                    'position' => ['type' => 'integer', 'minimum' => 1]], ['product']],
            'remove_order_form_item' => ['products.write', false, 'يحذف حقلًا (kind=field) أو خدمة إضافية (kind=addon) من نموذج طلب المنتج بمفتاحه. شروط الإظهار المبنية على الحقل المحذوف تُلغى.',
                ['product' => $id('معرّف المنتج'), 'kind' => ['type' => 'string', 'enum' => ['field', 'addon']], 'key' => ['type' => 'string']], ['product', 'kind', 'key']],
            'reorder_order_form' => ['products.write', false, 'ترتيب حقول نموذج الطلب (fields) أو خدماته الإضافية (addons): قائمة المفاتيح بالترتيب المطلوب، وغير المذكورة بعدها. حقل له شرط إظهار يبقى بعد حقله المصدر.',
                ['product' => $id('معرّف المنتج'), 'fields' => ['type' => 'array', 'items' => ['type' => 'string']], 'addons' => ['type' => 'array', 'items' => ['type' => 'string']]], ['product']],
            'update_order_settings' => ['products.write', false, 'إعدادات تنفيذ المنتج (تُدمج المرسلة فقط، وnull يمسح): lead_days مدة التنفيذ بالأيام، وfree_revisions عدد التعديلات المجانية، وdelivery نوع التسليم ('.implode('|', array_keys(OrderForms::DELIVERY)).')، وrush_on وrush_percent (زيادة الطلب المستعجل ٪ من السعر) وrush_days، وrelated معرّفات المنتجات المرتبطة (حتى '.OrderForms::MAX_RELATED.')، وbutton وbutton_en نص زر الإضافة.',
                ['product' => $id('معرّف المنتج'), 'lead_days' => ['type' => ['integer', 'null'], 'minimum' => 0], 'free_revisions' => ['type' => ['integer', 'null'], 'minimum' => 0], 'delivery' => ['type' => ['string', 'null'], 'enum' => [...array_keys(OrderForms::DELIVERY), null]],
                    'rush_on' => ['type' => 'boolean'], 'rush_percent' => ['type' => 'number', 'minimum' => 0], 'rush_days' => ['type' => ['integer', 'null'], 'minimum' => 0],
                    'related' => ['type' => 'array', 'items' => ['type' => 'string']], 'button' => ['type' => ['string', 'null']], 'button_en' => ['type' => ['string', 'null']]], ['product']],
            // TAS-2936: مقارنة المنتجات و«شوهدت مؤخرًا»
            'get_store_compare' => ['store.read', true, 'إعداد مقارنة المنتجات في المتجر: on، وcats الأقسام التي تُقارن منتجاتها (معرّفات الأقسام العامة؛ القسم يشمل فروعه، ومنتجات القسم تُقارن معًا فقط، حتى '.StoreCompare::MAX.' منتجات)، وfields صفوف المقارنة ('.implode('، ', array_map(fn ($k, $l) => $k.' = '.$l, array_keys(StoreCompare::FIELDS), StoreCompare::FIELDS)).')، وdiff (تُفتح على «الفروق فقط»)، وrecent وrecent_count («شوهدت مؤخرًا»)، مع قائمة الأقسام بمساراتها وروابط صفحة المقارنة. مواصفات السيارات تُقارن بعلامة compare في update_vehicle_template.',
                ['store' => $store], []],
            'update_store_compare' => ['store.design', false, 'يعدّل إعداد المقارنة (المرسل فقط يُدمج): on، وcats القائمة الكاملة لمعرّفات الأقسام (من get_store_compare)، وfields {مفتاح: true|false}، وdiff، وrecent، وrecent_count ('.implode('|', StoreCompare::RECENT_COUNTS).'). التفعيل يحتاج قسمًا واحدًا على الأقل. dry_run=true يعيد النتيجة دون حفظ.',
                ['store' => $store, 'on' => ['type' => 'boolean'], 'cats' => ['type' => 'array', 'items' => ['type' => 'string']], 'fields' => ['type' => 'object'], 'diff' => ['type' => 'boolean'],
                    'recent' => ['type' => 'boolean'], 'recent_count' => ['type' => 'integer', 'enum' => StoreCompare::RECENT_COUNTS], 'dry_run' => ['type' => 'boolean'], 'summary' => ['type' => 'string']], []],
            // TAS-2934: محل الهدايا والورد (مواعيد التسليم، وبطاقة الإهداء، والمناسبات، وجدول التوصيل)
            'get_branch_menu' => ['products.read', true, 'المنيو الإلكتروني لكل فرع (TAS-2947): بلا branch يعيد المنيو الافتراضي (يتبعه كل فرع بلا منيو خاص) وقائمة الفروع (id، name، custom، menu_url)؛ ومع branch (معرّف الفرع أو default) يعيد إعداده الفعلي: hidden_categories وhidden_products (معرّفات عامة)، وorder ترتيب الأقسام، وhours {on, from, to بصيغة HH:MM، days 0 = الأحد … 6 = السبت}، وopen_now، وأقسام المنيو كما يراها الزبون بأسماء منتجاتها وأسعارها. سعر الفرع الخاص يُضبط من سعر الفرع للصنف.', [], []],
            'update_branch_menu' => ['products.order', false, 'يعدّل منيو فرع أو المنيو الافتراضي (branch = معرّف الفرع أو default). المرسل فقط يُدمج: hidden_categories وhidden_products وorder (قوائم كاملة بالمعرّفات العامة)، وhours {on, days, periods [{from, to}] حتى '.BranchMenu::MAX_PERIODS.' فترات غير متداخلة تُستبدل كاملة، أو from وto لفترة واحدة}. follow_default=true يعيد الفرع إلى المنيو الافتراضي، وأي تعديل على فرع يتبع الافتراضي يبدأ من الافتراضي ويجعله منيوًا خاصًا. وcustomer لفرع فقط (TAS-3157): بيانات العميل عند الطلب ('.implode('|', array_keys(MenuOrdering::CUSTOMER_MODES)).': guest الاسم والجوال، وlogin دخول برمز تحقق على الجوال تُحفظ به طلباته ونقاطه، وboth يختار العميل). وschedule لفرع فقط (TAS-3639): مواعيد الطلب المجدول {mode: slots نوافذ متتالية | fixed مواعيد محددة، وtimes [{time HH:MM، name، name_en، cutoff HH:MM آخر وقت للطلب عليه، cutoff_day 0 يوم الموعد أو 1 اليوم السابق، days [0–6] فارغ = كل الأيام، methods [dine_in|pickup|curbside|delivery] فارغ = الكل، capacity 0 = العامة}] حتى '.MenuOrdering::MAX_TIMES.' تُستبدل كاملة، وslot وahead وunit وlead وcapacity}؛ الطلب بعد الإقفال يذهب إلى أقرب موعد متاح ولو في الغد. dry_run=true يعيد النتيجة دون حفظ.', [], []],
            'get_menu_design' => ['products.read', true, 'تصميم المنيو الإلكتروني (TAS-2963) للمنيو العام (branch فارغ أو default، ويتبعه كل فرع بلا تصميم خاص ورموز طاولاته) أو لفرع (معرّفه من get_branch_menu): design بكل مفاتيحه، وcustom، وروابط صورة الغلاف وفيديوه، وoptions بالقيم المسموحة لكل مفتاح، وpresets إعدادات كل قالب، وsettings_url.',
                ['branch' => ['type' => 'string', 'description' => 'معرّف الفرع أو default']], []],
            'update_menu_design' => ['products.order', false, 'يعدّل تصميم المنيو العام أو تصميم فرع. template (اختياري) يطبّق قالبًا أولًا ('.implode('|', array_keys(MenuDesign::TEMPLATES)).') ويبقي نصوص الغلاف ووسائطه، ثم design يُدمج فوقه بالمفاتيح نفسها التي يعيدها get_menu_design: mode ('.implode('|', array_keys(MenuDesign::MODES)).')، وlight وdark {bg, card, text, accent} بصيغة #rrggbb أو null = ألوان النظام، وfont وfont_head ('.implode('|', array_keys(CustomTheme::FONTS)).')، وradius ('.implode('|', array_keys(MenuDesign::RADII)).')، وshadow ('.implode('|', array_keys(MenuDesign::SHADOWS)).')، وcover {on, logo, title, title_en, tagline, tagline_en, height ('.implode('|', array_keys(MenuDesign::COVER_HEIGHTS)).'), overlay 0–80، وimage/video = null لحذفهما فقط (الرفع من صفحة التصميم)}، وcats ('.implode('|', array_keys(MenuDesign::CATS)).')، وitems ('.implode('|', array_keys(MenuDesign::ITEMS)).')، وshow {'.implode(', ', array_keys(MenuDesign::SHOW)).'}، وbadges {'.implode(', ', array_keys(MenuDesign::BADGES)).'}. والمنيو الإبداعي (TAS-2973): font_title خط اسم المنيو (font_head وfont_title يقبلان أيضًا '.implode('|', array_keys(MenuDesign::DISPLAY_FONTS)).')، وcover.style ('.implode('|', array_keys(MenuDesign::COVER_STYLES)).') وcover.spaced (العبارة بحروف متباعدة)، وart {frame ('.implode('|', array_keys(MenuDesign::FRAMES)).')، card ('.implode('|', array_keys(MenuDesign::CARD_STYLES)).')، price ('.implode('|', array_keys(MenuDesign::PRICES)).')، price_pos مكان السعر ('.implode('|', array_keys(MenuDesign::PRICE_POS)).': زاوية الصورة للأشكال فقط، وتحت الاسم، ومقابل زر الإضافة في سطره)، price_size ('.implode('|', array_keys(MenuDesign::PRICE_SIZES)).')، price_cur ('.implode('|', array_keys(MenuDesign::PRICE_CURRENCY)).')، name2 الاسم باللغة الأخرى تحت الاسم، icons أيقونة الصنف (تُختار لكل صنف بـ save_product.menu_icon)، strokes لمسات حول الصور}، وdecor {top ('.implode('|', array_keys(MenuArt::TOP)).')، bottom ('.implode('|', array_keys(MenuArt::BOTTOM)).')}، وbg {kind ('.implode('|', array_keys(MenuDesign::BACKGROUNDS)).')، image = null لحذفها}، وfeatures {on، items حتى '.MenuDesign::FEATURES_MAX.' [{icon, text, text_en}] تُستبدل كاملة، وstyle {bg شكل الشريط ('.implode('|', array_keys(MenuDesign::FEATURE_BG)).': بطاقة بلون خفيف، أو بلون bg_color، أو إطار بلا خلفية، أو المزايا مباشرة على خلفية الصفحة)، bg_color، shape ('.implode('|', array_keys(MenuDesign::FEATURE_SHAPES)).')، dividers فواصل بين المزايا، icon_color وtext_color بصيغة #rrggbb أو null = ألوان المنيو، icon_size ('.implode('|', array_keys(MenuDesign::FEATURE_ICON_SIZES)).')، per_row ('.implode('|', array_keys(MenuDesign::FEATURE_ROWS)).')}}، وnote {text, text_en} نص حر، وorder ترتيب الكتل ('.implode('|', array_keys(MenuDesign::BLOCKS)).'). والتنقل والتواصل والشعار (TAS-3046): cats_mode ('.implode('|', array_keys(MenuDesign::CAT_MODES)).': كل الأقسام بالتمرير أو القسم المختار وحده)، وsearch ('.implode('|', array_keys(MenuDesign::SEARCH_POS)).')، وadd_button زر + على بطاقة الصنف ('.implode('|', array_keys(MenuDesign::ADD_BUTTONS)).': add يضيف مباشرة وما فيه اختيار إجباري يفتح نافذته، وopen يفتح التفاصيل؛ والضغط على البطاقة يفتح التفاصيل دائمًا)، وlayout شكل الصفحة ('.implode('|', array_keys(MenuDesign::LAYOUTS)).': app نمط تطبيقات الطلب بالسلة وطريقة الطلب في الأعلى وتبويبات سفلية، والقالب app يختاره مع ألوانه) وtabs تبويبات نمط التطبيقات ('.implode('|', array_keys(MenuDesign::TABS)).'، والرئيسية دائمًا؛ ودخول العميل للطلب في update_branch_menu.customer)، وcontact {pos ('.implode('|', array_keys(MenuDesign::CONTACT_POS)).')، style ('.implode('|', array_keys(MenuDesign::CONTACT_STYLES)).': ألوان المنصات أو لون المنيو)، map أيقونة موقع الفرع، و'.implode(', ', array_keys(MenuDesign::CONTACTS)).' رقم أو اسم حساب أو رابط (null يمسحه)}، وlogo {src ('.implode('|', array_keys(MenuDesign::LOGO_SOURCES)).')، image = null لحذف الشعار الخاص (الرفع من صفحة التصميم)}. ومثل متجر الجوال (TAS-3166): layout (اختياري، بعد template) نمط الصفحة ('.implode('|', array_keys(MenuDesign::LAYOUTS)).') يضبط items وcats وart حسب options.layout_sets، وheader {items ما يظهر في الشريط العلوي بالترتيب ('.implode('|', array_keys(MenuDesign::HEADER_ITEMS)).')، style ('.implode('|', array_keys(MenuDesign::HEADER_STYLES)).')}، وtabs بالترتيب، وtab_icons {مفتاح التبويب: أيقونة من مكتبة الأيقونات}، وtabs_style ('.implode('|', array_keys(MenuDesign::TABS_STYLES)).')، وart.image صورة البطاقة ('.implode('|', array_keys(MenuDesign::CARD_IMAGES)).') وart.add_pos زر الإضافة ('.implode('|', array_keys(MenuDesign::ADD_POS)).')، وblock_style {popular, offers: '.implode('|', array_keys(MenuDesign::BLOCK_STYLES)).'}، وoffers {title, title_en, ids معرّفات أصناف حتى '.MenuDesign::OFFERS_MAX.'} كتلة العروض المختارة، وpopular {as ('.implode('|', array_keys(MenuDesign::POPULAR_AS)).': cat أول قسم بين الأقسام وشريحته الأولى ببطاقات الأصناف نفسها، وblock كتلة مستقلة في order)، source ('.implode('|', array_keys(MenuDesign::POPULAR_SOURCES)).': auto من مبيعات الفرع آخر 30 يومًا وmanual بالأصناف في ids بترتيبها)، ids حتى '.MenuDesign::POPULAR_MAX.'، limit عدد الأصناف 1–'.MenuDesign::POPULAR_MAX.'، title، title_en} كتلة «الأكثر طلبًا» (مكانها في order، وإظهارها show.popular_row، وعلامتها badges.popular)، وslides {shape ('.implode('|', array_keys(MenuDesign::SLIDE_SHAPES)).')، items ترتيب الصور المرفوعة أو حذفها فقط}، والكتل الجديدة slides وoffers في order. القوائم (order وtabs وheader.items وoffers.ids وslides.items) تُستبدل كاملة. وخيارات الشراء تأتي من متغيرات الصنف ووصف كل خيار بـ save_product.variant_desc. تعديل فرع يتبع العام يبدأ من التصميم العام ويجعله خاصًا، وfollow_default=true يعيده إلى العام. والشريط السفلي لنمط التطبيقات (TAS-3412): bottomnav {style ('.implode('|', array_keys(OnlineStore::NAV_STYLES)).')، active ('.implode('|', array_keys(OnlineStore::NAV_ACTIVE)).')، center ('.implode('|', array_keys(MenuDesign::NAV_CENTER)).')، raised، height، icon_size، shadow، border، opacity 30–100، radius وinset 0–32، bg وaccent وfg بصيغة #rrggbb أو null، names {مفتاح التبويب: {ar, en}}}. dry_run=true يعيد النتيجة دون حفظ.',
                ['branch' => ['type' => 'string'], 'template' => ['type' => 'string', 'enum' => array_keys(MenuDesign::TEMPLATES)], 'layout' => ['type' => 'string', 'enum' => array_keys(MenuDesign::LAYOUTS)], 'design' => ['type' => 'object'], 'follow_default' => ['type' => 'boolean'], 'dry_run' => ['type' => 'boolean'], 'summary' => ['type' => 'string']], []],
            'get_branch_brand' => ['store.read', true, 'هوية الفرع (TAS-2971): enabled (هل منحت المنصة المنشأة ميزة هوية الفروع)، ولكل فرع (أو للفرع branch فقط) id والاسم وbrand {on, name, name_en, color, logo_url, logo_dark_url} والاسم الظاهر لعملائه بكل لغة. on=false = يتبع هوية المنشأة.',
                ['branch' => ['type' => 'string', 'description' => 'معرّف الفرع (اختياري)']], []],
            'update_branch_brand' => ['store.design', false, 'يعدّل هوية فرع حين تكون الميزة ممنوحة للمنشأة: on (هوية خاصة أو اتباع المنشأة)، وname وname_en (حتى '.BranchBrand::NAME_MAX.' حرفًا)، وcolor (#rrggbb أو null = ألوان المنشأة)، وlogo=null أو logo_dark=null لإزالة الشعار. رفع الشعار من صفحة الفروع (تبويب «هوية الفرع»). المرسل فقط يتغير. dry_run=true يعيد النتيجة دون حفظ.',
                ['branch' => ['type' => 'string'], 'on' => ['type' => 'boolean'], 'name' => ['type' => ['string', 'null']], 'name_en' => ['type' => ['string', 'null']], 'color' => ['type' => ['string', 'null']], 'logo' => ['type' => 'null'], 'logo_dark' => ['type' => 'null'], 'dry_run' => ['type' => 'boolean'], 'summary' => ['type' => 'string']], ['branch']],
            // TAS-3044: امتداد رابط المنيو ونطاقه الخاص
            'get_menu_link' => ['products.read', true, 'رابط المنيو الإلكتروني لكل فرع (أو للفرع branch فقط): menu_url الرابط الحالي، وslug الامتداد (null = الرابط بالرمز العشوائي)، وtoken_url رابط الرمز القديم (يُحوَّل إلى الامتداد)، وsuggested امتداد متاح مقترح، وdomain حالة النطاق الخاص للمنيو {domain, state, dns_ok, ssl_ok, redirect, steps, records سجلات DNS المطلوبة} أو null إن لم يُربط، وrules شروط الامتداد. ربط النطاق نفسه من صفحة النطاقات (settings_url).',
                ['branch' => ['type' => 'string', 'description' => 'معرّف الفرع (اختياري)']], []],
            'update_menu_link' => ['products.order', false, 'يغيّر امتداد رابط منيو فرع فيصير menu.lfeen.com/{slug} (أو على النطاق الخاص للمنيو إن رُبط). slug من '.MenuSlug::MIN.' إلى '.MenuSlug::MAX.' حرفًا: أحرف إنجليزية صغيرة وأرقام وشرطة بينها، فريد، وليس اسمًا محجوزًا؛ وslug=null يعيد الرابط بالرمز. الرابط القديم ورموز QR المطبوعة تُحوَّل 301 إلى الجديد. dry_run=true يتحقق ويعيد الرابط الناتج دون حفظ.',
                ['branch' => ['type' => 'string', 'description' => 'معرّف الفرع (من get_menu_link)'], 'slug' => ['type' => ['string', 'null']], 'dry_run' => ['type' => 'boolean'], 'summary' => ['type' => 'string']], ['branch', 'slug']],
            'get_store_marks' => ['store.read', true, 'شارات ذيل المتجر التي يضيفها التاجر والعلامات التجارية التي يبيعها (TAS-2962): badges [{id, title, title_en, subtitle, subtitle_en, link, visible, image_url}] بالترتيب، وbrands [{id, name, name_en, logo_url, in_store, has_products}] (العلامة تظهر في المتجر حين in_store وفي أصنافه الظاهرة)، وsection إعداد قسم العلامات {on, title, title_en, layout ('.implode('|', array_keys(StoreMarks::LAYOUTS)).'), place ('.implode('|', array_keys(StoreMarks::PLACES)).')}. شارات التوثيق المعتمدة من المنصة منفصلة ولا تُعدَّل.',
                ['store' => $store], []],
            'update_store_marks' => ['store.design', false, 'يعدّل شارات الذيل أو العلامات التجارية بإجراء واحد: action = add_badge (title إجباري حتى 60، وtitle_en وsubtitle وsubtitle_en حتى 80، وlink يبدأ بـ https://، وvisible)، أو update_badge (badge + الحقول المرسلة فقط)، أو delete_badge، أو move_badge (badge + direction up|down)، أو update_brand (brand + name_en وin_store)، أو move_brand (brand + direction)، أو section (on وtitle وtitle_en وlayout وplace). صورة الشارة أو شعار العلامة مع add_badge/update_badge/update_brand: upload (من create_upload_link) أو url أو content_base64، وremove_image=true يزيلها. حتى '.StoreBadge::MAX.' شارة. dry_run=true يعيد النتيجة دون حفظ، والتعديل يُتراجع عنه.',
                ['store' => $store, 'action' => ['type' => 'string', 'enum' => ['add_badge', 'update_badge', 'delete_badge', 'move_badge', 'update_brand', 'move_brand', 'section']], 'badge' => ['type' => 'integer'], 'brand' => ['type' => 'integer'],
                    'title' => ['type' => 'string'], 'title_en' => ['type' => ['string', 'null']], 'subtitle' => ['type' => ['string', 'null']], 'subtitle_en' => ['type' => ['string', 'null']], 'link' => ['type' => ['string', 'null']], 'visible' => ['type' => 'boolean'],
                    'name_en' => ['type' => ['string', 'null']], 'in_store' => ['type' => 'boolean'], 'direction' => ['type' => 'string', 'enum' => ['up', 'down']], 'section' => ['type' => 'object'],
                    'upload' => ['type' => 'string'], 'upload_file' => ['type' => 'string'], 'url' => ['type' => 'string'], 'content_base64' => ['type' => 'string'], 'filename' => ['type' => 'string'], 'remove_image' => ['type' => 'boolean'],
                    'dry_run' => ['type' => 'boolean'], 'summary' => ['type' => 'string']], ['action']],
            'get_gifting_settings' => ['store.read', true, 'إعدادات الهدايا والورد (تعمل حين تكون إضافة «الهدايا والورد» مفعّلة): windows نوافذ التسليم [{from, to} بصيغة HH:MM]، وlead_hours مدة التجهيز، وdays_ahead أيام الحجز المسبق، وclosed_days أيام الأسبوع المغلقة (0 = الأحد … 6 = السبت)، وcapacity أقصى طلبات للنافذة (null = بلا حد)، وrequired موعد التسليم إجباري لطلب الهدية، وcards قوالب بطاقة الإهداء المتاحة ('.implode('|', array_keys(Gifting::CARDS)).')، وanonymous، وphoto (صورة التسليم للمرسل)، وoccasions [{key, name, name_en, from MM-DD, to MM-DD, category (معرّف القسم العام), card, hidden}]، مع قائمة الأقسام. خيارات الباقة (اللون والحجم والتغليف والإضافات) مجموعات إضافات تُربط بالمنتج.', [], []],
            'update_gifting_settings' => ['store.manage', false, 'يعدّل إعدادات الهدايا والورد (المرسل فقط يُدمج) بالشكل الذي تعيده get_gifting_settings. occasions القائمة الكاملة (احتفظ بمفاتيح key القائمة). dry_run=true يعيد النتيجة دون حفظ.',
                ['windows' => ['type' => 'array', 'items' => ['type' => 'object']], 'lead_hours' => ['type' => 'integer'], 'days_ahead' => ['type' => 'integer'], 'closed_days' => ['type' => 'array', 'items' => ['type' => 'integer']],
                    'capacity' => ['type' => ['integer', 'null']], 'required' => ['type' => 'boolean'], 'cards' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(Gifting::CARDS)]],
                    'anonymous' => ['type' => 'boolean'], 'photo' => ['type' => 'boolean'], 'occasions' => ['type' => 'array', 'items' => ['type' => 'object']], 'dry_run' => ['type' => 'boolean'], 'summary' => ['type' => 'string']], []],
            'list_gift_deliveries' => ['orders.read', true, 'جدول التوصيل ليوم (date بصيغة YYYY-MM-DD، والافتراضي اليوم): الطلبات بموعد تسليمها مرتبة بالنافذة، ولكل طلب رقمه وحالته ونافذته، والمستلم وجواله، والمرسل أو «مجهول»، والقالب والمناسبة، ووجود صورة التسليم، ورابط طباعة البطاقة.',
                ['date' => ['type' => 'string']], []],
            // TAS-2931: معرض السيارات (القالب والسيارة وفئاتها)، وكل تعديل لقطة يمكن التراجع عنها
            'get_vehicle_template' => ['products.read', true, 'قالب مواصفات السيارات للمنشأة (يعمل حين تكون إضافة «معرض السيارات» مفعّلة): المجموعات (key وlabel وlabel_en وfor: '.implode('|', array_keys(Vehicles::FOR)).' وhidden) وحقولها (key وlabel وlabel_en وtype: '.implode('|', array_keys(Vehicles::TYPES)).' وunit وunit_en وicon وoptions [{v, en}] وأعلام top أهم المواصفات وtrim حسب الفئة وfilter وcompare وhidden)، ومكتبة المزايا بمفاتيحها، وتصنيفات الصور، والتمويل والعربون وتجربة القيادة، والأيقونات المتاحة.', [], []],
            'update_vehicle_template' => ['store.manage', false, 'يعدّل قالب السيارات (المرسل فقط): groups القائمة الكاملة بالشكل الذي تعيده get_vehicle_template (احتفظ بمفاتيح key القائمة حتى لا تضيع القيم، والجديد بلا key)، وfeatures المزايا المخصصة كاملة [{key?, group: '.implode('|', array_keys(Vehicles::FEATURES)).', label, label_en}]، وfinance يُدمج {on, down, terms [أشهر], providers [{name, name_en, rate نسبة سنوية ثابتة, min_down, max_term, perks [مزايا العرض حتى 5], perks_en}], dbr نسبة الاستقطاع, balloon أقصى دفعة أخيرة %}، وdeposit يُدمج {on, type: amount|percent, value, hold_days, refund: '.implode('|', array_keys(Vehicles::REFUND)).', policy}، وtest_drive، وreset=true يعيد المجموعات الافتراضية.',
                ['groups' => ['type' => 'array', 'items' => ['type' => 'object']], 'features' => ['type' => 'array', 'items' => ['type' => 'object']], 'finance' => ['type' => 'object'], 'deposit' => ['type' => 'object'],
                    'test_drive' => ['type' => 'boolean'], 'reset' => ['type' => 'boolean'], 'summary' => ['type' => 'string']], []],
            'get_vehicle' => ['products.read', true, 'بيانات سيارة (منتج متغيراته اللون والفئة): الحالة new|used، والقيم بمفاتيح حقول القالب، والمزايا، والصور بتصنيفاتها ولونها (file)، والفئات (trim = قيم الخيارات غير اللون) بقيمها ومزاياها وألوانها وسعرها، ورابطها في المتجر.',
                ['product' => $id('معرّف المنتج')], ['product']],
            'save_vehicle' => ['products.write', false, 'يحفظ بيانات سيارة (يجعل المنتج سيارة إن لم يكن): condition (new|used)، وvalues تُدمج بمفاتيح الحقول (null يمسح؛ الرقم رقم، والقائمة من options.v، وyes/no منطقي، والنص يقبل «عربي | English»)، وfeatures قائمة مفاتيح المكتبة كاملة، وphotos {file: '.implode('|', array_keys(Vehicles::PHOTO_CATS)).'} تُدمج، وtrims [{trim: اسم الفئة من get_vehicle, values تُدمج (حقول «حسب الفئة» فقط), features قائمة أو null = مزايا السيارة العامة}]، وinspection للمستعملة يُدمج {on يظهر في المتجر, date YYYY-MM-DD, by جهة الفحص, note, items {مفتاح البند: {s: '.implode('|', array_keys(Vehicles::ITEM_STATES)).', n} أو null يمسح}, body {جزء الهيكل: {s: '.implode('|', array_keys(Vehicles::PANEL_STATES)).', n, p: file صورة العيب} أو null}} (البنود والأجزاء في get_vehicle.inspection_keys). remove=true يُخرج المنتج من قسم السيارات.',
                ['product' => $id('معرّف المنتج'), 'condition' => ['type' => 'string', 'enum' => array_keys(Vehicles::CONDITIONS)], 'values' => ['type' => 'object'], 'features' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'photos' => ['type' => 'object'], 'trims' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['trim' => ['type' => 'string'], 'values' => ['type' => 'object'], 'features' => ['type' => ['array', 'null'], 'items' => ['type' => 'string']]], 'required' => ['trim']]],
                    'inspection' => ['type' => 'object'], 'remove' => ['type' => 'boolean'], 'summary' => ['type' => 'string']], ['product']],
            'get_vehicle_stock' => ['products.read', true, 'مخزون سيارة برقم الهيكل: كل سيارة (serial) بفئتها ولونها وفرعها وحالتها (available متاحة، reserved محجوزة بعربون حتى until مع رقم الطلب، transit في الطريق) وأيامها في المخزون، وجدول التوفر لكل متغير في كل فرع (available وtransit).',
                ['product' => $id('معرّف السيارة')], ['product']],
            'get_vehicle_price_sheet' => ['products.read', true, 'رابط ورقة سعر السيارة للمعرض (A4 للطباعة أو PDF، TAS-2942) مع بياناتها: السعر قبل الضريبة وبعدها، وحالتها على الورقة (reserved|sold أو null)، ورابط صفحتها في المتجر. variant معرّف المتغير (اللون والفئة) والافتراضي الأرخص، وlang ar|en، وoff يظهر المزايا غير المتاحة أو يخفيها (والافتراضي إعداد التاجر). والرابط يفتح من لوحة التحكم بحساب له صلاحية المخزون.',
                ['product' => $id('معرّف السيارة'), 'variant' => ['type' => 'string'], 'lang' => ['type' => 'string', 'enum' => ['ar', 'en']], 'off' => ['type' => 'boolean']], ['product']],
            'list_vehicle_leads' => ['orders.read', true, 'طلبات العملاء من صفحات السيارات (الأحدث أولًا، 30 في الصفحة): kind '.implode('|', array_keys(VehicleLead::KINDS)).'، وstatus '.implode('|', array_keys(VehicleLead::STATUSES)).' (open = المفتوحة)، مع الاسم والجوال والسيارة والفرع والموعد المفضل وتفاصيل التمويل.',
                ['kind' => ['type' => 'string', 'enum' => array_keys(VehicleLead::KINDS)], 'status' => ['type' => 'string', 'enum' => ['open', 'all', ...array_keys(VehicleLead::STATUSES)]], 'page' => ['type' => 'integer', 'minimum' => 1]], []],
            'update_vehicle_lead' => ['orders.read', false, 'يحدّث طلب سيارة: status، وstaff_note ملاحظة الموظف (null يمسح)، وpreferred_on موعد تجربة القيادة YYYY-MM-DD.',
                ['lead' => $id('معرّف الطلب من list_vehicle_leads'), 'status' => ['type' => 'string', 'enum' => array_keys(VehicleLead::STATUSES)], 'staff_note' => ['type' => ['string', 'null']], 'preferred_on' => ['type' => ['string', 'null']]], ['lead']],
            ...self::businessDefinitions(),
            ...self::financeDefinitions(),
            ...self::recordDefinitions(),
            'undo_change' => [null, false, 'يتراجع عن تعديل منشور أجراه المساعد (من list_changes).', ['change' => $id('معرّف التعديل')], ['change']],
        ];
    }

    /**
     * الأدوات المتاحة للربط (FOR_ALL دائمًا، وundo_change لمن يعدّل). الربط القديم بصلاحياته الدقيقة،
     * والجديد (TAS-2967) بوضع قسم الأداة: القراءة لأي وضع غير مخفي، والتعديل لـ write أو approve، والأداة المقفلة تختفي حتى يُفتح قفلها.
     */
    public function available(): array
    {
        if ($this->grant->access === null) {
            $writer = (bool) array_intersect($this->grant->scopes ?? [], self::WRITE_SCOPES);

            return array_filter(self::definitions(), fn ($d, $name) => $d[0] ? collect((array) $d[0])->contains(fn ($scope) => $this->grant->allows($scope)) : (in_array($name, self::FOR_ALL, true) || $writer), ARRAY_FILTER_USE_BOTH);
        }
        $writer = collect($this->grant->modes())->contains(fn ($m) => Access::satisfies($m, 'write'));

        return array_filter(self::definitions(), function ($d, $name) use ($writer) {
            if (! $d[0]) {
                return in_array($name, self::FOR_ALL, true) || $writer;
            }
            if (isset(Access::TOOL_LOCKS[$name]) && ! $this->grant->unlocked(Access::TOOL_LOCKS[$name])) {
                return false;
            }
            $level = $d[1] ? 'read' : 'write';

            return collect(Access::sectionsOf($name, $d[0]))->contains(fn ($section) => Access::satisfies($this->grant->mode($section), $level));
        }, ARRAY_FILTER_USE_BOTH);
    }

    public function listing(): array
    {
        return array_values(array_map(fn ($d, $name) => [
            'name' => $name, 'description' => $d[2],
            'inputSchema' => ['type' => 'object', 'properties' => (object) $d[3], 'required' => $d[4], 'additionalProperties' => $name === 'update_store_design' || $name === 'save_page'],
            'annotations' => ['readOnlyHint' => $d[1], 'destructiveHint' => false, 'openWorldHint' => false],
        ] + (isset(self::FILE_PARAMS[$name]) ? ['_meta' => ['openai/fileParams' => self::FILE_PARAMS[$name]]] : []), $this->available(), array_keys($this->available())));
    }

    /**
     * ينفذ أداة ويعيد [النتيجة، خطأ؟] — أخطاء المدخلات والقواعد تعود رسالة للمساعد لا استثناء.
     * قبل التنفيذ: الإيقاف المؤقت، والصلاحية، والحقول المقفلة في المدخلات؛ وبعده حجب الحقول المقفلة في الرد، وكل استدعاء يُسجَّل (TAS-2967).
     */
    public function call(string $name, array $args): array
    {
        $started = microtime(true);
        $def = self::definitions()[$name] ?? null;
        $locked = Access::lockedKeys($this->grant);
        $finish = function (array $result, bool $error, string $outcome, ?string $message = null) use ($name, $def, $args, $locked, $started) {
            McpCall::create(['establishment_id' => $this->grant->establishment_id, 'mcp_grant_id' => $this->grant->id, 'tool' => mb_substr($name, 0, 60),
                'section' => $def ? Access::sectionOf($name) : null, 'writes' => $def ? ! $def[1] : false, 'outcome' => $outcome,
                'message' => $message ? mb_substr($message, 0, 255) : null, 'args' => McpCall::clip(Access::mask($args, $locked)), 'ms' => (int) ((microtime(true) - $started) * 1000), 'created_at' => now()]);

            return [$error ? $result : Access::mask($result, $locked), $error];
        };
        if ($this->grant->paused()) {
            return $finish(['error' => __('أوقف المالك المساعد الذكي مؤقتًا. لا يمكن تنفيذ أي أداة حتى يعيد تشغيله من الإعدادات ← المساعدات الذكية.')], true, 'paused');
        }
        if (! isset($this->available()[$name])) {
            $lock = Access::TOOL_LOCKS[$name] ?? null;
            $message = ! $def ? __('أداة غير معروفة.') : ($lock && ! $this->grant->unlocked($lock)
                ? __('هذه الأداة تعرض «:lock»، وهي مقفلة. يفتحها المالك صراحة من الإعدادات ← المساعدات الذكية.', ['lock' => __(Access::LOCKS[$lock][0])])
                : __('هذا الربط لا يملك صلاحية هذه الأداة. يغيّرها التاجر من الإعدادات ← المساعدات الذكية.'));

            return $finish(['error' => $message], true, $def ? 'denied' : 'error', $message);
        }
        if (! $def[1] && ($key = Access::lockedInput($args, $locked))) {
            $message = __('الحقل «:key» من «:lock»، وهي مقفلة: لا يقرؤها المساعد ولا يعدّلها إلا بإذن صريح من المالك.', ['key' => $key, 'lock' => __(Access::LOCKS[Access::lockOf($key)][0] ?? '')]);

            return $finish(['error' => $message], true, 'locked', $message);
        }
        try {
            $result = $this->{Str::camel($name)}($args);

            return $finish($result, false, 'ok', ! $def[1] && isset($result['summary']) && is_string($result['summary']) ? $result['summary'] : null);
        } catch (NeedsUpload $e) {
            return $finish($this->offerUpload($name, $args, $e->getMessage()), false, 'ok', $e->getMessage());
        } catch (ValidationException $e) {
            return $finish(['error' => __('مدخلات غير صحيحة.'), 'fields' => $e->errors()], true, 'error', __('مدخلات غير صحيحة.'));
        } catch (QueryException $e) {
            report($e); // لا تصل تفاصيل قاعدة البيانات إلى المساعد

            return $finish(['error' => __('تعذّر تنفيذ الأداة الآن. حاول مرة أخرى، وإن تكرر فأبلغ المالك.')], true, 'error', mb_substr($e->getMessage(), 0, 200));
        } catch (RuntimeException $e) {
            return $finish(['error' => $e->getMessage()], true, 'error', $e->getMessage());
        }
    }

    // ───────────── القراءة ─────────────

    private function listStores(): array
    {
        return OnlineStore::with('branch:id,name')->where('establishment_id', $this->grant->establishment_id)->orderBy('id')->get()
            ->map(fn (OnlineStore $s) => ['id' => $s->public_id, 'name' => $s->title(), 'url' => $s->url(), 'active' => (bool) $s->is_active,
                'branch' => $s->branch?->name, 'pickup' => (bool) $s->pickup, 'delivery' => (bool) $s->delivery])->all();
    }

    private function getStoreDesign(array $a): array
    {
        $store = $this->store($a);
        $device = $this->device($a);

        return [
            'store' => ['id' => $store->public_id, 'name' => $store->title(), 'url' => $store->url()],
            'device' => $device ?? 'general', 'has_own_design' => $device ? $store->hasDeviceDesign($device) : null,
            'design' => array_intersect_key($store->designed($device), array_flip([...self::DESIGN_KEYS, 'featured'])),
            'editable_keys' => self::DESIGN_KEYS,
            'home_sections' => collect(OnlineStore::SECTIONS)->map(fn ($l) => __($l))->all(),
            'brand_colors' => array_map(fn ($m) => ['primary' => $m['primary'], 'secondary' => $m['secondary']], array_intersect_key(CustomTheme::settings($this->grant->establishment), array_flip(['light', 'dark']))),
            'pages' => $store->pages()->orderBy('sort')->get()->map(fn (StorePage $p) => ['id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'active' => $p->is_active])->all(),
        ];
    }

    private function listPages(array $a): array
    {
        $store = $this->store($a);
        if (filled($a['page'] ?? null)) {
            $p = $store->pages()->whereKey((int) $a['page'])->first() ?? throw new RuntimeException(__('الصفحة غير موجودة.'));

            return ['id' => $p->id, 'title' => $p->title, 'title_en' => $p->title_en, 'slug' => $p->slug, 'active' => $p->is_active, 'show_in' => $p->show_in ?? [], 'blocks' => $p->sections()];
        }

        return ['block_types' => collect(StorePageBlocks::TYPES)->map(fn ($t) => __($t[0]))->all(),
            'pages' => $store->pages()->orderBy('sort')->get()->map(fn (StorePage $p) => ['id' => $p->id, 'title' => $p->title, 'slug' => $p->slug, 'active' => $p->is_active,
                'show_in' => $p->show_in ?? [], 'blocks' => array_column($p->sections(), 'type')])->all()];
    }

    private function listCategories(): array
    {
        $counts = Product::where('establishment_id', $this->grant->establishment_id)->whereNotNull('category_id')->reorder()->groupBy('category_id')->selectRaw('category_id, count(*) as n')->pluck('n', 'category_id');
        $cats = Category::where('establishment_id', $this->grant->establishment_id)->orderBy('sort')->orderBy('name')->get();
        $pub = $cats->pluck('public_id', 'id');

        return $cats->map(fn (Category $c) => ['id' => $c->public_id, 'name' => $c->name, 'name_en' => $c->name_en, 'parent' => $c->parent_id ? $pub[$c->parent_id] ?? null : null,
            'sort' => (int) $c->sort, 'icon' => $c->icon, 'has_image' => (bool) $c->image_path, 'products' => (int) ($counts[$c->id] ?? 0)])->all();
    }

    private function listCategoryIcons(): array
    {
        $all = CategoryIcons::all();

        return collect(CategoryIcons::GROUPS)->flatMap(fn ($g) => collect($g[1])->map(fn ($k) => ['key' => $k, 'name' => __($all[$k][0]), 'group' => __($g[0])]))->values()->all();
    }

    private function listProducts(array $a): array
    {
        $q = Product::with('category:id,public_id,name')->where('establishment_id', $this->grant->establishment_id)->whereNull('parent_id')
            ->when(filled($a['search'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$a['search'].'%')->orWhere('name_en', 'like', '%'.$a['search'].'%')->orWhere('sku', $a['search'])))
            ->when(filled($a['category'] ?? null), fn ($q) => $q->where('category_id', $this->category($a['category'])->id))
            ->orderBy('name');
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();

        return ['total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 50),
            'products' => $q->forPage($page, 50)->get()->map(fn (Product $p) => $this->productRow($p))->all()];
    }

    private function getProduct(array $a): array
    {
        $p = $this->product($a['product'] ?? null);

        return $this->productRow($p) + ['description' => $p->description, 'description_en' => $p->description_en, 'cost' => (float) $p->cost, 'unit' => $p->unit,
            'has_variants' => (bool) $p->has_variants, 'image' => $p->image_path ? true : false];
    }

    private function dashboardSummary(array $a): array
    {
        $from = match ($a['period'] ?? 'today') {
            'week' => now()->subDays(6)->startOfDay(), 'month' => now()->startOfMonth(), default => now()->startOfDay()
        };
        $est = $this->grant->establishment_id;
        $inv = Invoice::where('establishment_id', $est)->where('status', 'issued')->where('issued_at', '>=', $from);
        $sales = (clone $inv)->where('kind', 'sale');
        $net = (float) (clone $sales)->sum('total') - (float) (clone $inv)->where('kind', 'credit_note')->sum('total');
        $count = (clone $sales)->count();
        $top = DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.establishment_id', $est)->where('invoices.status', 'issued')->where('invoices.kind', 'sale')->where('invoices.issued_at', '>=', $from)
            ->groupBy('invoice_items.product_id')->selectRaw('invoice_items.product_id, sum(invoice_items.quantity) as qty, sum(invoice_items.line_total) as amount')
            ->orderByDesc('amount')->limit(5)->get();
        $names = Product::withTemplates()->whereIn('id', $top->pluck('product_id'))->pluck('name', 'id');

        return ['period' => $a['period'] ?? 'today', 'from' => $from->toDateString(), 'net_sales' => round($net, 2), 'invoices' => $count,
            'average' => $count ? round((float) (clone $sales)->sum('total') / $count, 2) : 0,
            'new_online_orders' => OnlineOrder::whereIn('online_store_id', OnlineStore::where('establishment_id', $est)->select('id'))->where('status', 'new')->count(),
            'top_products' => $top->map(fn ($r) => ['name' => $names[$r->product_id] ?? '—', 'quantity' => (float) $r->qty, 'amount' => round((float) $r->amount, 2)])->all(),
            'currency' => 'SAR'];
    }

    /** ملخص اليوم وأولوياته (TAS-3627): كل قسم يظهر بحسب صلاحية الربط، ولا يحمل بيانات العملاء */
    private function dailyBrief(array $a): array
    {
        $est = $this->grant->establishment_id;
        $tz = config('app.display_timezone');
        $now = now($tz);
        $start = $now->copy()->startOfDay();
        $net = function ($from, $to) use ($est) {
            $inv = Invoice::where('establishment_id', $est)->where('status', 'issued')
                ->whereBetween('issued_at', [$from->copy()->setTimezone(config('app.timezone')), $to->copy()->setTimezone(config('app.timezone'))]);

            return round((float) (clone $inv)->where('kind', 'sale')->sum('total') - (float) (clone $inv)->where('kind', 'credit_note')->sum('total'), 2);
        };
        $can = fn (string $section) => Access::satisfies($this->grant->mode($section), 'read');
        $tools = $this->available();
        $tool = fn (string $name) => isset($tools[$name]) ? $name : null;
        $items = [];
        $add = function (int $rank, string $urgency, string $title, string $why, ?string $tool) use (&$items) {
            $items[] = [$rank, ['urgency' => $urgency, 'title' => $title, 'why' => $why, 'tool' => $tool]];
        };

        $sales = ['today' => $net($start, $now), 'yesterday_same_time' => $net($start->copy()->subDay(), $now->copy()->subDay()),
            'last_week_same_time' => $net($start->copy()->subWeek(), $now->copy()->subWeek()),
            'invoices_today' => Invoice::where('establishment_id', $est)->where('status', 'issued')->where('kind', 'sale')->where('issued_at', '>=', $start->copy()->setTimezone(config('app.timezone')))->count()];
        $sales['change_vs_yesterday_percent'] = $sales['yesterday_same_time'] > 0 ? round(($sales['today'] - $sales['yesterday_same_time']) / $sales['yesterday_same_time'] * 100, 1) : null;
        $out = ['date' => $start->toDateString(), 'time' => $now->format('H:i'), 'currency' => 'SAR', 'sales' => $sales];

        if ($can('orders')) {
            $active = ['new', 'accepted', 'ready', 'out_for_delivery', 'preorder'];
            $counts = OnlineOrder::where('establishment_id', $est)->whereIn('status', $active)->reorder()->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status');
            $new = OnlineOrder::where('establishment_id', $est)->where('status', 'new')->oldest('created_at')->limit(5)->get(['number', 'total', 'created_at']);
            $waited = fn ($o) => (int) $o->created_at->diffInMinutes(now(), true);
            $out['orders'] = ['by_status' => collect($active)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
                'oldest_new_waiting_minutes' => $new->isNotEmpty() ? $waited($new->first()) : null,
                'new' => $new->map(fn ($o) => ['number' => $o->number, 'total' => round((float) $o->total, 2), 'waiting_minutes' => $waited($o)])->all()];
            $late = $new->filter(fn ($o) => $waited($o) > 15);
            if ($late->isNotEmpty()) {
                $add(2, 'high', __('طلبات جديدة تنتظر القبول'), __(':n طلب جديد ينتظر منذ أكثر من 15 دقيقة، أقدمها :number منذ :m دقيقة.', ['n' => $late->count(), 'number' => $late->first()->number, 'm' => $waited($late->first())]), $tool('update_order_status'));
            }
        }

        if ($can('inventory')) {
            $low = DB::table('stock_levels as s')->join('products as p', 'p.id', '=', 's.product_id')->join('locations as l', 'l.id', '=', 's.location_id')
                ->where('p.establishment_id', $est)->whereNull('l.deleted_at')->whereNull('p.deleted_at')->where('p.type', 'stock')->where('p.is_active', true)->where('s.reorder_level', '>', 0)->whereColumn('s.quantity', '<=', 's.reorder_level');
            $outCount = (clone $low)->where('s.quantity', '<=', 0)->count();
            $lowCount = (clone $low)->count();
            $out['stock'] = ['low' => $lowCount, 'out' => $outCount,
                'items' => $low->orderBy('s.quantity')->orderBy('p.name')->limit(10)->get(['p.public_id as product', 'p.name', 'l.name as location', 's.quantity', 's.reorder_level'])
                    ->map(fn ($r) => ['product' => $r->product, 'name' => $r->name, 'location' => $r->location, 'quantity' => (float) $r->quantity, 'reorder_level' => (float) $r->reorder_level])->all()];
            if ($outCount) {
                $add(3, 'high', __('أصناف نفدت'), __(':n صنف نفد من المخزون وله حد إعادة طلب.', ['n' => $outCount]), $tool('get_stock'));
            }
            if ($lowCount > $outCount) {
                $add(5, 'medium', __('نواقص تحتاج إعادة طلب'), __(':n صنف وصل إلى حد إعادة الطلب أو أقل.', ['n' => $lowCount - $outCount]), $tool('get_stock'));
            }
        }

        if ($can('promotions')) {
            $promos = Promotion::where('establishment_id', $est)->where('is_active', true)->get()->filter(fn ($p) => $p->state() === 'active');
            $ending = $promos->filter(fn ($p) => $p->ends_at && $p->ends_at->lte(now()->addDays(3)))->sortBy('ends_at');
            $usedUp = $promos->filter(fn ($p) => $p->max_uses && $p->uses_count >= 0.9 * $p->max_uses);
            $out['promotions'] = [
                'ending_soon' => $ending->map(fn ($p) => ['id' => $p->public_id, 'name' => $p->name, 'code' => $p->code, 'ends_at' => $p->ends_at->copy()->setTimezone($tz)->format('Y-m-d H:i')])->values()->all(),
                'almost_used_up' => $usedUp->map(fn ($p) => ['id' => $p->public_id, 'name' => $p->name, 'code' => $p->code, 'remaining_uses' => $p->remainingUses()])->values()->all()];
            if ($ending->isNotEmpty() || $usedUp->isNotEmpty()) {
                $add(6, 'low', __('عروض تقترب من نهايتها'), __(':n عرض ينتهي خلال 3 أيام أو استُهلك 90% من استخداماته: مدّده أو جهّز بديلًا.', ['n' => $ending->merge($usedUp)->unique('id')->count()]), $tool('save_promotion'));
            }
        }

        $open = MerchantReminder::where('establishment_id', $est)->whereNull('done_at')->whereNotNull('due_at')->where('due_at', '<', $start->copy()->addDay()->setTimezone(config('app.timezone')))->orderBy('due_at')->get();
        [$late, $due] = $open->partition(fn (MerchantReminder $r) => $r->overdue());
        $out['reminders'] = ['overdue' => $late->map(fn ($r) => $this->reminderOut($r))->values()->all(), 'today' => $due->map(fn ($r) => $this->reminderOut($r))->values()->all()];
        // أول ثلاثة متأخرة بنود مستقلة، والباقي بند واحد حتى لا تُغرق الأولويات
        foreach ($late->take(3) as $r) {
            $add(1, 'high', $r->title, __('تذكير متأخر منذ :at.', ['at' => $r->due_at->copy()->setTimezone($tz)->format($r->allDay() ? 'Y-m-d' : 'Y-m-d H:i')]), $tool('save_reminder'));
        }
        if ($late->count() > 3) {
            $add(1, 'high', __('تذكيرات متأخرة أخرى'), __('و:n تذكيرات متأخرة أخرى.', ['n' => $late->count() - 3]), $tool('list_reminders'));
        }
        foreach ($due as $r) {
            $add(7, $r->priority === 'high' ? 'medium' : 'low', $r->title, $r->allDay() ? __('تذكير اليوم.') : __('تذكير اليوم الساعة :time.', ['time' => $r->due_at->copy()->setTimezone($tz)->format('H:i')]), $tool('save_reminder'));
        }

        $pending = McpChange::where('establishment_id', $est)->where('status', 'pending')->count();
        $out['approvals'] = ['pending' => $pending];
        if ($pending) {
            $add(4, 'medium', __('تعديلات تنتظر موافقتك'), __(':n تعديل من المساعد لن يظهر للعملاء حتى توافق عليه من الإعدادات ← المساعدات الذكية.', ['n' => $pending]), $tool('list_changes'));
        }

        if ($sales['yesterday_same_time'] > 0 && $sales['today'] < 0.7 * $sales['yesterday_same_time']) {
            $add(8, 'low', __('المبيعات أقل من الأمس'), __('صافي اليوم :today مقابل :yesterday أمس حتى الساعة نفسها.', ['today' => number_format($sales['today'], 2), 'yesterday' => number_format($sales['yesterday_same_time'], 2)]), $tool('dashboard_summary'));
        }
        usort($items, fn ($x, $y) => $x[0] <=> $y[0]);
        $out['priorities'] = array_column($items, 1);

        return $out;
    }

    private function reminderOut(MerchantReminder $r): array
    {
        return ['id' => $r->public_id, 'title' => $r->title, 'notes' => $r->notes, 'due_at' => $r->due_at?->copy()->setTimezone(config('app.display_timezone'))->format($r->allDay() ? 'Y-m-d' : 'Y-m-d H:i'), 'all_day' => $r->allDay(),
            'priority' => $r->priority, 'done' => (bool) $r->done_at, 'overdue' => $r->overdue()];
    }

    private function listReminders(array $a): array
    {
        $status = $a['status'] ?? 'open';
        $rows = MerchantReminder::where('establishment_id', $this->grant->establishment_id)
            ->when($status === 'open', fn ($q) => $q->whereNull('done_at')->orderByRaw('due_at is null')->orderBy('due_at'))
            ->when($status === 'done', fn ($q) => $q->whereNotNull('done_at')->latest('done_at'))
            ->when($status === 'all', fn ($q) => $q->latest('id'))->limit(100)->get();

        return ['reminders' => $rows->map(fn ($r) => $this->reminderOut($r))->all()];
    }

    /** تذكير عبر سجل التعديلات: إنشاء وتعديل وإنجاز وحذف، بتراجع وموافقة التاجر */
    private function saveReminder(array $a): array
    {
        $est = $this->grant->establishment_id;
        $rem = ! empty($a['reminder']) ? (MerchantReminder::where('establishment_id', $est)->where('public_id', $a['reminder'])->first() ?? throw new RuntimeException(__('التذكير غير موجود.'))) : null;
        if (! empty($a['delete'])) {
            $rem || throw new RuntimeException(__('حدد التذكير المطلوب حذفه.'));
            if (! empty($a['dry_run'])) {
                return ['dry_run' => true, 'delete' => $this->reminderOut($rem)];
            }
            $before = Changes::raw($rem, ['public_id', 'establishment_id', 'mcp_grant_id', 'title', 'notes', 'due_at', 'priority', 'done_at', 'created_at']);

            return $this->changeResult(Changes::record($this->grant, 'save_reminder', $a['summary'] ?? __('حذف التذكير «:title»', ['title' => $rem->title]), 'reminder', $rem->id, $before, null));
        }
        $d = $this->validate($a, ['title' => [$rem ? 'sometimes' : 'required', 'string', 'max:160'], 'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'due_at' => ['sometimes', 'nullable', 'date'], 'priority' => ['sometimes', Rule::in(array_keys(MerchantReminder::PRIORITIES))], 'done' => ['sometimes', 'boolean']]);
        $stamp = fn ($t) => $t->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
        if (array_key_exists('due_at', $d)) {
            $at = $d['due_at'] === null ? null : Carbon::parse($d['due_at'], config('app.display_timezone'));
            // التاريخ بلا وقت يُحفظ نهاية اليوم، فـ«ذكّرني غدًا» لا يظهر متأخرًا من أول دقيقة فيه
            $d['due_at'] = $at ? $stamp(preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $a['due_at'])) ? $at->endOfDay() : $at) : null;
        }
        if (array_key_exists('done', $d)) {
            $d['done_at'] = $d['done'] ? ($rem?->done_at ? $rem->getRawOriginal('done_at') : $stamp(now())) : null;
            unset($d['done']);
        }
        $d || throw new RuntimeException(__('لا يوجد ما يُعدَّل.'));
        if ($rem) {
            $label = array_key_exists('done_at', $d) && count($d) === 1 ? ($d['done_at'] ? 'إنجاز التذكير «:title»' : 'إعادة فتح التذكير «:title»') : 'تعديل التذكير «:title»';

            return $this->modelChange('save_reminder', 'reminder', $rem, $d, $a, __($label, ['title' => $rem->title]));
        }
        $d += ['priority' => 'medium'];
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'reminder' => $d];
        }
        $change = Changes::record($this->grant, 'save_reminder', $a['summary'] ?? __('تذكير جديد «:title»', ['title' => $d['title']]), 'reminder', null, null,
            $d + ['establishment_id' => $est, 'mcp_grant_id' => $this->grant->id]);
        $made = $change->status === 'applied' ? MerchantReminder::find($change->fresh()->target_id) : null;

        return $this->changeResult($change) + ($made ? ['reminder' => $this->reminderOut($made)] : ['reminder' => $d]);
    }

    private function explain(array $a): array
    {
        $topic = $a['topic'] ?? null;
        if ($topic && ! isset(Explain::topics($this->grant->establishment)[$topic])) {
            throw new RuntimeException(__('موضوع غير معروف. استدعِ explain بلا topic لترى المواضيع.'));
        }

        return Explain::topic($topic, $this->available(), $this->grant->establishment);
    }

    private function listChanges(array $a): array
    {
        return McpChange::where('establishment_id', $this->grant->establishment_id)->when(filled($a['status'] ?? null), fn ($q) => $q->where('status', $a['status']))
            ->latest('id')->limit(30)->get()->map(fn (McpChange $c) => ['id' => $c->public_id, 'tool' => $c->tool, 'summary' => $c->summary,
                'status' => $c->status, 'at' => $c->created_at->toIso8601String(), 'preview_url' => Changes::previewUrl($c)])->all();
    }

    // ───────────── الكتابة ─────────────

    private function updateStoreDesign(array $a): array
    {
        $store = $this->store($a);
        $device = $this->device($a);
        $patch = (array) ($a['design'] ?? []);
        $bad = array_diff(array_keys($patch), self::DESIGN_KEYS);
        if ($bad || ! $patch) {
            throw new RuntimeException(__('مفاتيح غير مسموحة: :keys. المسموح: :allowed.', ['keys' => implode(', ', $bad) ?: '—', 'allowed' => implode(', ', self::DESIGN_KEYS)]));
        }
        // الروابط في أي مستوى: داخلية أو http(s) أو هاتف أو بريد فقط (لا javascript: ولا data:)
        array_walk_recursive($patch, function ($v, $k) {
            if (in_array($k, ['link', 'href', 'url', 'target'], true) && is_string($v) && $v !== '' && ! preg_match('~^(/(?!/)|#|https?://|tel:|mailto:)~i', $v) && preg_match('~^[a-z][a-z0-9+.-]*:~i', $v)) {
                throw new RuntimeException(__('رابط غير مسموح: :v', ['v' => mb_substr($v, 0, 60)]));
            }
        });
        if (strlen(json_encode($patch)) > 60000) {
            throw new RuntimeException(__('التعديل أكبر من المسموح.'));
        }
        // الدمج على آخر تعديل معلّق للمتجر (إن وُجد) لا على المنشور، حتى لا يمحو هذا التعديل ما قبله عند الاعتماد (BUG-4318)
        $before = Changes::base($this->grant, 'store_design', $store->id, fn () => $store->design);
        $view = (clone $store)->setAttribute('design', $before);
        if (isset($patch['catrow'])) {
            $patch['catrow'] = $this->mergeCatRow($view, $device, (array) $patch['catrow']);
        }
        if (isset($patch['pdp']['open'])) { // قيمة غير معروفة تُرفض بدل أن تصير «صفحة كاملة» بصمت
            $patch['pdp']['open'] = OnlineStore::pdpOpen($patch['pdp']['open'])
                ?? throw new RuntimeException(__('طريقة فتح المنتج غير معروفة. المسموح: :allowed.', ['allowed' => implode('، ', array_keys(OnlineStore::PDP_OPEN))]));
        }
        $current = $view->designed($device);
        foreach (array_intersect(self::MERGE_KEYS, array_keys($patch)) as $key) {
            $value = (array) $patch[$key];
            if ($key === 'intro') { // لا يكتب المساعد مسار صورة: تبقى، وnull يحذفها
                $value['image'] = array_key_exists('image', $value) && $value['image'] === null ? null : $current['intro']['image'];
            }
            if ($key === 'listing') { // البطاقة والفلاتر تُدمج أيضًا (TAS-2925)
                foreach (['card', 'filters'] as $sub) {
                    if (isset($value[$sub])) {
                        $value[$sub] = array_replace($current['listing'][$sub], (array) $value[$sub]);
                    }
                }
            }
            if ($key === 'perks' && isset($value['auto'])) {
                $value['auto'] = array_replace($current['perks']['auto'], (array) $value['auto']);
            }
            $patch[$key] = array_replace($current[$key], $value);
        }
        $after = (array) ($before ?? []);
        foreach ($patch as $key => $value) {
            // مفاتيح الجهاز تُحفظ في devices[device]، والمشتركة (التذييل وإتمام الطلب) دائمًا في الجذر
            if ($device && in_array($key, OnlineStore::DEVICE_KEYS, true)) {
                $after['devices'][$device][$key] = $value;
            } else {
                $after[$key] = $value;
            }
        }
        $probe = (clone $store)->forceFill(['design' => $after]);
        try {
            $result = array_intersect_key($probe->designed($device), $patch); // التطبيع نفسه الذي يعرضه المتجر
        } catch (Throwable) {
            throw new RuntimeException(__('بنية التصميم غير صالحة: استعمل الشكل الذي تعيده get_store_design.'));
        }
        if ($a['dry_run'] ?? false) {
            return ['dry_run' => true, 'result' => $result];
        }
        $change = Changes::record($this->grant, 'update_store_design', $a['summary'] ?? __('تعديل تصميم «:store»: :keys', ['store' => $store->title(), 'keys' => implode('، ', array_keys($patch))]), 'store_design', $store->id, $before, $after);

        return $this->changeResult($change) + ['result' => $result];
    }

    /**
     * بطاقات التصنيفات من المساعد (TAS-2922): الإعدادات المرسلة فوق الحالية، والترتيب والإظهار من items بتصنيفات المنشأة فقط،
     * وصورة كل تصنيف تبقى كما هي (لا يكتب المساعد مسار ملف؛ الصور من upload_category_image)
     */
    private function mergeCatRow(OnlineStore $store, ?string $device, array $patch): array
    {
        $cur = $store->designed($device)['catrow'];
        $out = array_replace($cur, array_intersect_key($patch, array_flip(['shape', 'size', 'fit', 'count', 'arrows', 'layout', 'align', 'tone', 'color', 'subs', 'nav', 'nav_top', 'menu'])));
        if (isset($patch['items']) && is_array($patch['items'])) {
            $old = collect($cur['items'])->keyBy('cat');
            $valid = Category::where('establishment_id', $store->establishment_id)->pluck('public_id')->flip();
            $items = [];
            foreach ($patch['items'] as $i) {
                $cat = (string) (is_array($i) ? ($i['cat'] ?? '') : $i);
                if (isset($valid[$cat]) && ! isset($items[$cat])) {
                    $items[$cat] = ['cat' => $cat, 'image' => $old[$cat]['image'] ?? null, 'on' => (bool) (is_array($i) ? ($i['on'] ?? true) : true)];
                }
            }
            $out['items'] = array_values($items + $old->except(array_keys($items))->all());
        }

        return $out;
    }

    /** صورة تصنيف في صف التصنيفات: تُحفظ في catrow.items للتصميم المشترك ولكل جهاز له نسخته (TAS-2922) */
    private function uploadCategoryImage(array $a): array
    {
        $store = $this->store($a);
        $cat = $this->category($a['category'] ?? null);
        $remove = (bool) ($a['remove'] ?? false);
        $path = null;
        if (! $remove) {
            $file = $this->incomingFile($a, McpUpload::IMAGE_EXT, self::MAX_IMAGE_KB);
            try {
                $path = ProductImage::storeCategoryImage($store->establishment_id, $file);
            } finally {
                @unlink($file->getRealPath());
            }
        }
        $before = Changes::base($this->grant, 'store_design', $store->id, fn () => $store->design);
        $after = (array) ($before ?? []);
        $set = function (?string $device) use ($store, &$after, $cat, $path) {
            $row = (clone $store)->forceFill(['design' => $after])->designed($device)['catrow'];
            $items = collect($row['items'])->keyBy('cat');
            $items[$cat->public_id] = ['cat' => $cat->public_id, 'image' => $path, 'on' => $items[$cat->public_id]['on'] ?? true];
            $row['items'] = $items->values()->all();

            return $row;
        };
        $after['catrow'] = $set(null);
        foreach (array_keys(OnlineStore::DESIGN_DEVICES) as $device) {
            if (isset($after['devices'][$device]['catrow'])) {
                $after['devices'][$device]['catrow'] = $set($device);
            }
        }
        $summary = $remove ? __('حذف صورة التصنيف «:name»', ['name' => $cat->name]) : __('صورة التصنيف «:name»', ['name' => $cat->name]);
        $change = Changes::record($this->grant, 'upload_category_image', $summary, 'store_design', $store->id, $before, $after);

        return $this->changeResult($change) + ['image_url' => $path && $change->status === 'applied' ? $store->catImageUrl($path) : null];
    }

    /** صورة خلفية الواجهة الرئيسية (TAS-2923): في intro المشترك ولكل جهاز له نسخته */
    private function uploadHeroImage(OnlineStore $store, $file): array
    {
        $path = ProductImage::storeBanner($store->establishment_id, $file);
        $before = Changes::base($this->grant, 'store_design', $store->id, fn () => $store->design);
        $after = (array) ($before ?? []);
        $after['intro'] = ['image' => $path] + (array) ($after['intro'] ?? []);
        foreach (array_keys(OnlineStore::DESIGN_DEVICES) as $device) {
            if (isset($after['devices'][$device]['intro'])) {
                $after['devices'][$device]['intro'] = ['image' => $path] + (array) $after['devices'][$device]['intro'];
            }
        }
        $change = Changes::record($this->grant, 'upload_store_media', __('صورة الواجهة الرئيسية في «:store»', ['store' => $store->title()]), 'store_design', $store->id, $before, $after);

        return $this->changeResult($change) + ['image_url' => $change->status === 'applied' ? $store->bannerUrl($path) : null];
    }

    private function setBrandColors(array $a): array
    {
        $d = $this->validate($a, ['primary' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'secondary' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'mode' => ['nullable', 'in:light,dark,both']]);
        $est = $this->grant->establishment;
        $before = Changes::base($this->grant, 'theme', $est->id, fn () => $est->settings['theme'] ?? null);
        $theme = CustomTheme::clean((array) ($before ?? []));
        foreach (($d['mode'] ?? 'light') === 'both' ? ['light', 'dark'] : [$d['mode'] ?? 'light'] as $m) {
            $theme[$m]['primary'] = strtolower($d['primary']);
            $theme[$m]['secondary'] = isset($d['secondary']) ? strtolower($d['secondary']) : null;
        }
        $change = Changes::record($this->grant, 'set_brand_colors', __('ألوان الهوية: :p', ['p' => $d['primary'].(isset($d['secondary']) ? ' / '.$d['secondary'] : '')]), 'theme', $est->id, $before, $theme);

        return $this->changeResult($change) + ['warnings' => CustomTheme::warnings($theme)];
    }

    private function savePage(array $a): array
    {
        $store = $this->store($a);
        $d = $this->validate($a, ['title' => ['required', 'string', 'max:120'], 'title_en' => ['nullable', 'string', 'max:120'], 'blocks' => ['required', 'array', 'max:40'],
            'show_in' => ['nullable', 'array'], 'show_in.*' => [Rule::in(array_keys(StorePageBlocks::SHOW_IN))], 'is_active' => ['nullable', 'boolean'], 'hide_chrome' => ['nullable', 'boolean']]);
        $page = filled($a['page'] ?? null) ? ($store->pages()->whereKey((int) $a['page'])->first() ?? throw new RuntimeException(__('الصفحة غير موجودة.'))) : null;
        $blocks = StorePageBlocks::normalize($d['blocks']);
        if (! $blocks) {
            throw new RuntimeException(__('لا يوجد قسم صالح في الصفحة. الأنواع: :types.', ['types' => implode(', ', array_keys(StorePageBlocks::TYPES))]));
        }
        $after = ['title' => $d['title'], 'title_en' => $d['title_en'] ?? null, 'blocks' => $blocks, 'show_in' => array_values(array_unique($d['show_in'] ?? [])) ?: null,
            'is_active' => (bool) ($d['is_active'] ?? $page?->is_active ?? true), 'hide_chrome' => (bool) ($d['hide_chrome'] ?? $page?->hide_chrome ?? false), 'online_store_id' => $store->id];
        if (! $page) {
            $base = Str::limit(Str::slug($d['title_en'] ?? '') ?: Str::slug($d['title'], '-', 'ar') ?: 'page', 50, '');
            for ($slug = $base, $n = 2; $store->pages()->where('slug', $slug)->exists(); $n++) {
                $slug = $base.'-'.$n;
            }
            $after += ['slug' => $slug, 'sort' => $store->pages()->count() + 1, 'template' => 'blank', 'code' => StoreLanding::newCode($store)];
        }
        $before = $page ? array_intersect_key($page->attributesToArray(), $after) : null;
        $change = Changes::record($this->grant, 'save_page', ($page ? __('تعديل صفحة') : __('صفحة جديدة')).' «'.$d['title'].'»', 'page', $page?->id, $before, $after);

        return $this->changeResult($change) + ['page_id' => $change->target_id, 'url' => $change->status === 'applied' ? route('store.page', [$store->slug, $after['slug'] ?? $page->slug]) : null];
    }

    private function saveCategory(array $a): array
    {
        $est = $this->grant->establishment_id;
        $d = $this->validate($a, ['name' => ['required', 'string', 'max:255'], 'name_en' => ['nullable', 'string', 'max:255'], 'icon' => ['nullable', 'string', CategoryIcons::rule()]]);
        $cat = filled($a['category'] ?? null) ? $this->category($a['category']) : null;
        $parent = filled($a['parent'] ?? null) ? $this->category($a['parent']) : null;
        if ($cat && $parent && $parent->id === $cat->id) {
            throw new RuntimeException(__('لا يكون التصنيف أبًا لنفسه.'));
        }
        $after = ['name' => $d['name'], 'name_en' => $d['name_en'] ?? null, 'parent_id' => $parent?->id] + ($cat ? [] : ['establishment_id' => $est, 'sort' => (int) Category::where('establishment_id', $est)->max('sort') + 1]);
        // الأيقونة (TAS-2914): تُغيَّر فقط حين تُرسل، واختيارها يُخفي الصورة (يبقى ملفها فيعيدها التراجع)
        if (array_key_exists('icon', $a)) {
            $after['icon'] = filled($d['icon'] ?? null) ? $d['icon'] : null;
            if ($after['icon'] && $cat?->image_path) {
                $after['image_path'] = null;
            }
        }
        $before = $cat ? array_intersect_key($cat->attributesToArray(), $after) : null;
        $change = Changes::record($this->grant, 'save_category', ($cat ? __('تعديل تصنيف') : __('تصنيف جديد')).' «'.$d['name'].'»', 'category', $cat?->id, $before, $after);

        return $this->changeResult($change) + ['category_id' => $change->target_id ? Category::find($change->target_id)?->public_id : null];
    }

    private function saveProduct(array $a): array
    {
        $est = $this->grant->establishment_id;
        $p = filled($a['product'] ?? null) ? $this->product($a['product']) : null;
        // ربط «تنفيذ الطلبات» بلا تسجيل المنتجات (TAS-2928): المنتجات الرقمية فقط
        $digitalOnly = ! $this->grant->allows('products.write');
        if ($digitalOnly && ($p ? ! $p->isDigital() : blank($a['digital_kind'] ?? null))) {
            throw new RuntimeException($p ? __('هذا الربط يعدّل المنتجات الرقمية فقط.') : __('هذا الربط ينشئ المنتجات الرقمية فقط: مرّر digital_kind.'));
        }
        $d = $this->validate($a, [
            'digital_kind' => ['nullable', Rule::in(array_keys(DigitalGoods::KINDS))],
            'name' => [$p ? 'sometimes' : 'required', 'string', 'max:255', new ItemName], 'name_en' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'], 'description_en' => ['nullable', 'string', 'max:5000'],
            'price' => [$p ? 'sometimes' : 'required', 'numeric', 'min:0', 'max:9999999'], 'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'type' => ['nullable', 'in:stock,service'], 'is_active' => ['nullable', 'boolean'], 'is_sellable' => ['nullable', 'boolean'],
            'sku' => ['nullable', 'alpha_dash', 'max:50', Rule::unique('products', 'sku')->where('establishment_id', $est)->ignore($p?->id)],
            'allergens' => ['nullable', 'array'], 'allergens.*' => [Rule::in(array_keys(Product::ALLERGENS))],
            'net_amount' => ['nullable', 'numeric', 'min:0', 'max:999999'], 'net_unit' => ['nullable', Rule::in(array_keys(Product::NET_UNITS))], 'pack_count' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'order_step' => ['nullable', 'numeric', 'min:0', 'max:10000'], 'order_min' => ['nullable', 'numeric', 'min:0', 'max:10000'], 'order_max' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'nutrition' => ['nullable', 'array'], 'nutrition.*' => ['numeric', 'min:0', 'max:99999'], 'calories' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'menu_icon' => ['nullable', Rule::in([...MenuArt::iconKeys(), 'none'])],
            'variant_desc' => ['nullable', 'string', 'max:160'], 'variant_desc_en' => ['nullable', 'string', 'max:160'],
        ]);
        if ((array_key_exists('variant_desc', $a) || array_key_exists('variant_desc_en', $a)) && ! $p?->parent_id) {
            throw new RuntimeException(__('وصف خيار الشراء لمتغير فقط: مرّر معرّف المتغير في product.'));
        }
        $after = collect($d)->only(['name', 'name_en', 'description', 'description_en', 'price', 'cost', 'is_active', 'is_sellable', 'sku'])->all();
        foreach (['variant_desc', 'variant_desc_en'] as $k) {
            if (array_key_exists($k, $a)) {
                $after[$k] = filled($d[$k] ?? null) ? trim($d[$k]) : null;
            }
        }
        // البقالة: الصفر والقائمة الفارغة يمسحان القيمة
        if (array_key_exists('menu_icon', $a)) {
            $after['menu_icon'] = ($d['menu_icon'] ?? 'none') === 'none' ? null : $d['menu_icon'];
        }
        if (array_key_exists('allergens', $d)) {
            $after['allergens'] = array_values(array_unique((array) $d['allergens'])) ?: null;
        }
        if (array_key_exists('nutrition', $d)) {
            $after['nutrition'] = array_intersect_key(array_map('floatval', (array) $d['nutrition']), Product::NUTRIENTS) ?: null;
        }
        if (array_key_exists('calories', $d)) {
            $after['calories'] = ((int) $d['calories']) ?: null;
        }
        foreach (['net_amount', 'pack_count', 'order_step', 'order_min', 'order_max'] as $k) {
            if (array_key_exists($k, $d)) {
                $after[$k] = $d[$k] > 0 ? $d[$k] : null;
            }
        }
        if (array_key_exists('net_amount', $after)) {
            $after['net_unit'] = $after['net_amount'] ? ($d['net_unit'] ?? $p?->net_unit ?? 'g') : null;
        }
        if (array_key_exists('category', $a)) {
            $after['category_id'] = filled($a['category']) ? $this->category($a['category'])->id : null;
        }
        if (! $p) {
            $after += ['establishment_id' => $est, 'type' => $d['type'] ?? 'stock', 'unit' => 'pcs', 'cost' => 0, 'is_active' => true, 'is_sellable' => true, 'is_purchasable' => true,
                'sku' => $after['sku'] ?? $this->nextSku()];
            if (filled($d['digital_kind'] ?? null)) {
                $after = array_replace($after, ['type' => 'digital', 'digital_kind' => $d['digital_kind'], 'is_purchasable' => false, 'digital' => array_intersect_key(DigitalGoods::DEFAULTS, array_flip(['max_downloads', 'link_days', 'low_at']))]);
            }
        }
        if (! $after) {
            throw new RuntimeException(__('لا يوجد ما يُعدَّل.'));
        }
        $before = $p ? array_intersect_key($p->attributesToArray(), $after) : null;
        $change = Changes::record($this->grant, 'save_product', ($p ? __('تعديل منتج') : __('منتج جديد')).' «'.($after['name'] ?? $p->name).'»', 'product', $p?->id, $before, $after);
        // سعر تحت التكلفة (TAS-3045): تنبيه في النتيجة حين يكون إعداد المنشأة تنبيهًا أو منعًا
        $est = $this->grant->establishment;
        $probe = ($p ? $p->replicate() : new Product)->forceFill(array_intersect_key($after, array_flip(['name', 'price', 'cost', 'tax_rate_id', 'establishment_id'])));
        $below = BelowCost::mode($est) !== 'allow' && ($row = BelowCost::product($probe, $est)) ? ['below_cost' => ['mode' => BelowCost::mode($est), 'message' => BelowCost::message($row)]] : [];

        return $this->changeResult($change) + ['product_id' => $change->target_id ? Product::withTemplates()->find($change->target_id)?->public_id : null] + $below;
    }

    /** مكتبة المنتجات الجاهزة (TAS-2978) */
    private function librarySearch(array $a): array
    {
        $est = Establishment::findOrFail($this->grant->establishment_id);
        $lib = app(ProductLibrary::class);
        if (! $lib->enabledIds($est) && ! preg_match('/^\d{6,}$/', trim((string) ($a['search'] ?? '')))) {
            return ['enabled' => false, 'note' => __('لا توجد مكتبة منتجات مفعّلة. يفعّلها التاجر من صفحة الأصناف أو من «ابدأ هنا».'),
                'libraries' => $lib->available($est)->map(fn ($l) => ['name' => $l->label(), 'items' => $l->items_count, 'for_this_business' => $l->suggested])->values()->all()];
        }

        return ['enabled' => (bool) $lib->enabledIds($est), 'items' => $lib->search($est, (string) ($a['search'] ?? ''), 20)->map(fn ($i) => ['item' => $i->id, 'name' => $i->name, 'name_en' => $i->name_en,
            'barcode' => $i->barcode, 'brand' => $i->brandLabel(), 'category' => $i->category, 'size' => $i->sizeLabel(), 'suggested_price' => $lib->needsPrice($i) ? null : $lib->priceFor($est, $i)])->values()->all()];
    }

    private function libraryAdd(array $a): array
    {
        $est = Establishment::findOrFail($this->grant->establishment_id);
        $lib = app(ProductLibrary::class);
        $item = ProductLibraryItem::query()->find((int) ($a['item'] ?? 0));
        if (! $item || ! $lib->reachable($est, $item)) {
            throw new RuntimeException(__('صنف المكتبة غير موجود أو مكتبته غير مفعّلة. ابحث أولًا بـ library_search.'));
        }
        if (! isset($a['price']) && $lib->needsPrice($item)) {
            throw new RuntimeException(__('هذا الصنف بلا سعر مقترح. اسأل التاجر عن سعر البيع ومرّره في price.'));
        }
        if ($lib->search($est, $item->barcode ?: $item->name, 20)->doesntContain('id', $item->id)) {
            throw new RuntimeException(__('«:name» موجود في أصناف التاجر من قبل.', ['name' => $item->name]));
        }
        $after = ['establishment_id' => $est->id, 'name' => $item->name, 'name_en' => $item->name_en, 'price' => isset($a['price']) ? round((float) $a['price'], 2) : $lib->priceFor($est, $item),
            'category_id' => $item->category ? Category::where('establishment_id', $est->id)->where('name', $item->category)->value('id') : null,
            'net_amount' => $item->net_amount, 'net_unit' => $item->net_amount ? $item->net_unit : null, 'type' => 'stock', 'unit' => $item->unit ?: 'pcs', 'cost' => 0,
            'is_active' => true, 'is_sellable' => true, 'is_purchasable' => true, 'sku' => $this->nextSku()];
        $change = Changes::record($this->grant, 'save_product', __('منتج جديد من المكتبة').' «'.$item->name.'»', 'product', null, null, $after);
        if ($change->status === 'applied' && ($product = Product::find($change->target_id))) {
            if ($item->barcode && ! DB::table('product_barcodes')->where('establishment_id', $est->id)->where('barcode', $item->barcode)->exists()) {
                $product->barcodes()->create(['establishment_id' => $est->id, 'barcode' => $item->barcode, 'quantity' => 1]);
            }
            if ($lib->ensureImage($item)) {
                ProductImage::copyFrom($product, $item->image_path);
            }
            ProductLibraryItem::query()->whereKey($item->id)->increment('adopted');
        }

        return $this->changeResult($change) + ['product_id' => $change->target_id ? Product::find($change->target_id)?->public_id : null];
    }

    private function reorderCategories(array $a): array
    {
        $cats = Category::where('establishment_id', $this->grant->establishment_id)->orderBy('sort')->orderBy('name')->get();
        $byPub = $cats->keyBy('public_id');
        $ids = collect((array) ($a['order'] ?? []))->map(fn ($p) => $byPub[$p]->id ?? throw new RuntimeException(__('تصنيف غير موجود: :id', ['id' => $p])))->unique();
        $order = $ids->merge($cats->pluck('id')->diff($ids))->values();
        $after = $order->mapWithKeys(fn ($id, $i) => [$id => $i + 1])->all();
        $before = $cats->pluck('sort', 'id')->map(fn ($s) => (int) $s)->all();
        $change = Changes::record($this->grant, 'reorder_categories', __('ترتيب التصنيفات'), 'categories_order', null, array_intersect_key($before, $after), $after);

        return $this->changeResult($change);
    }

    private function setFeaturedProducts(array $a): array
    {
        $store = $this->store($a);
        $ids = collect((array) ($a['products'] ?? []))->map(fn ($p) => $this->product($p)->id)->unique()->values()->all();
        $before = Changes::base($this->grant, 'store_design', $store->id, fn () => $store->design);
        $after = array_replace((array) ($before ?? []), ['featured' => $ids]);
        $change = Changes::record($this->grant, 'set_featured_products', __('الأصناف المميزة في «:store» (:n)', ['store' => $store->title(), 'n' => count($ids)]), 'store_design', $store->id, $before, $after);

        return $this->changeResult($change);
    }

    // ───────────── نموذج الطلب لكل منتج (TAS-2924) ─────────────

    private function getOrderForm(array $a): array
    {
        $p = $this->formProduct($a);

        return ['product' => ['id' => $p->public_id, 'name' => $p->name, 'price' => (float) $p->price], 'form' => $this->formOut(OrderForms::shape($p->order_form)),
            'types' => collect(OrderForms::TYPES)->map(fn ($l) => __($l))->all(), 'pricing' => collect(OrderForms::PRICING)->map(fn ($l) => __($l))->all(),
            'delivery' => collect(OrderForms::DELIVERY)->map(fn ($l) => __($l))->all()];
    }

    private function saveOrderField(array $a): array
    {
        $p = $this->formProduct($a);
        $form = $this->formBase($p);
        $props = array_intersect_key($a, array_flip(['type', 'label', 'label_en', 'required', 'placeholder', 'placeholder_en', 'help', 'help_en', 'min', 'max', 'options', 'show_if']));
        if (filled($a['field'] ?? null)) {
            $i = collect($form['fields'])->search(fn ($f) => $f['key'] === $a['field']);
            if ($i === false) {
                throw new RuntimeException(__('لا يوجد حقل بالمفتاح :key.', ['key' => $a['field']]));
            }
            $form['fields'][$i] = array_replace($form['fields'][$i], $props);
            $summary = __('تعديل الحقل «:field» في نموذج «:name»', ['field' => $form['fields'][$i]['label'], 'name' => $p->name]);
        } else {
            if (blank($props['label'] ?? null)) {
                throw new RuntimeException(__('اكتب اسم الحقل (label).'));
            }
            $props += ['type' => 'text', 'required' => false];
            array_splice($form['fields'], isset($a['position']) ? max(0, (int) $a['position'] - 1) : count($form['fields']), 0, [$props]);
            $summary = __('حقل جديد «:field» في نموذج «:name»', ['field' => $props['label'], 'name' => $p->name]);
        }

        return $this->saveForm($p, $form, 'save_order_field', $summary);
    }

    private function listModifierGroups(): array
    {
        return ModifierGroup::with(['options.product:id,public_id,name', 'products' => fn ($q) => $q->whereNull('products.parent_id')->select('products.id', 'products.public_id', 'products.name')])
            ->where('establishment_id', $this->grant->establishment_id)->orderBy('sort')->orderBy('id')->get()->map(fn (ModifierGroup $g) => $this->modifierGroupOut($g))->all();
    }

    private function modifierGroupOut(ModifierGroup $g): array
    {
        return ['id' => $g->public_id, 'name' => $g->name, 'name_en' => $g->name_en, 'kind' => $g->kind(), 'required' => $g->min_select > 0, 'min' => (int) $g->min_select, 'max' => $g->max_select,
            'allow_qty' => (bool) $g->allow_qty, 'rule' => $g->ruleLabel(), 'active' => (bool) $g->is_active,
            'options' => $g->options->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'name_en' => $o->name_en, 'price' => (float) $o->price, 'default' => (bool) $o->is_default, 'max_qty' => $o->max_qty]
                + ($o->item ? ['item' => $o->item->public_id, 'out' => $o->isOut()] : [])
                + ($o->product ? ['part' => $o->product->public_id, 'part_name' => $o->product->name, 'part_qty' => (float) $o->quantity] : []))->all(),
            'products' => $g->products->map(fn ($p) => ['id' => $p->public_id, 'name' => $p->name])->all()];
    }

    /** مجموعة إضافات (TAS-3640): القواعد من ModifierGroup::rules كما في صفحة الإعداد، وتُسجَّل لقطة كاملة يمكن التراجع عنها */
    private function saveModifierGroup(array $a): array
    {
        $est = $this->grant->establishment_id;
        $g = filled($a['group'] ?? null) ? (ModifierGroup::with('options')->where('establishment_id', $est)->where('public_id', (string) $a['group'])->first() ?? throw new RuntimeException(__('المجموعة غير موجودة: :id', ['id' => $a['group']]))) : null;
        $before = $g ? Changes::modifierGroup($g) : null;
        if (! empty($a['delete'])) {
            if (! $g) {
                throw new RuntimeException(__('حدّد المجموعة (group) لحذفها.'));
            }
            if (! empty($a['dry_run'])) {
                return ['dry_run' => true, 'delete' => $this->modifierGroupOut($g)];
            }

            return $this->changeResult(Changes::record($this->grant, 'save_modifier_group', $a['summary'] ?? __('حذف مجموعة الإضافات «:name»', ['name' => $g->name]), 'modifier_group', $g->id, $before, null));
        }
        $d = $this->validate($a, ['name' => [$g ? 'sometimes' : 'required', 'string', 'max:80'], 'name_en' => ['nullable', 'string', 'max:80'], 'kind' => ['nullable', 'in:single,multiple'],
            'min' => ['nullable', 'integer', 'min:1', 'max:100'], 'max' => ['nullable', 'integer', 'min:1', 'max:100'], 'options' => [$g ? 'sometimes' : 'required', 'array', 'min:1', 'max:50'],
            'options.*.name' => ['required_without:options.*.item', 'nullable', 'string', 'max:80'], 'options.*.item' => ['nullable', 'string'], 'options.*.name_en' => ['nullable', 'string', 'max:80'], 'options.*.price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'options.*.max_qty' => ['nullable', 'integer', 'min:1', 'max:100'], 'options.*.part_qty' => ['nullable', 'numeric', 'gt:0', 'max:100000'], 'products' => ['nullable', 'array']]);
        // الخيارات: المرسلة تستبدل الحالية بترتيبها، وid يبقي خيارًا من هذه المجموعة، والمكوّن صنف مخزني من المنشأة
        $options = $before['options'] ?? [];
        if (isset($d['options'])) {
            $known = collect($options)->keyBy('id');
            $options = [];
            foreach ($a['options'] as $o) {
                // خيار من أصناف المتجر (TAS-3647): اسماه منه، والصنف المخزني بلا مكوّن يُخصم هو نفسه
                $item = filled($o['item'] ?? null) ? $this->product($o['item']) : null;
                if ($item) {
                    $o['name'] = mb_substr((string) $item->name, 0, 80);
                    $o['name_en'] = $item->name_en ? mb_substr($item->name_en, 0, 80) : null;
                    if ($item->type === 'stock' && blank($o['part'] ?? null)) {
                        $o['part'] = $item->public_id;
                    }
                }
                $part = filled($o['part'] ?? null) ? $this->product($o['part']) : null;
                if ($part && $part->type !== 'stock') {
                    throw new RuntimeException(__('مكوّن «:name» يجب أن يكون صنفًا مخزنيًا.', ['name' => $o['name']]));
                }
                $options[] = ['id' => isset($o['id']) && $known->has((int) $o['id']) ? (int) $o['id'] : null, 'item_id' => $item?->id, 'name' => trim($o['name']), 'name_en' => trim((string) ($o['name_en'] ?? '')) ?: null,
                    'price' => round((float) ($o['price'] ?? 0), 2), 'is_default' => ! empty($o['default']), 'max_qty' => isset($o['max_qty']) ? (int) $o['max_qty'] : null,
                    'product_id' => $part?->id, 'quantity' => $part ? round((float) ($o['part_qty'] ?? 1), 4) : null];
            }
            $names = array_map(fn ($o) => mb_strtolower($o['name']), $options);
            if (count($names) !== count(array_unique($names))) {
                throw new RuntimeException(__('اسم الخيار مكرر في المجموعة.'));
            }
        }
        $old = $before['group'] ?? [];
        $rules = ModifierGroup::rules([
            'kind' => $d['kind'] ?? ($g?->kind() ?? 'single'),
            'required' => $a['required'] ?? (($old['min_select'] ?? 0) > 0),
            'min_select' => $d['min'] ?? (($old['min_select'] ?? 0) ?: null),
            'max_select' => array_key_exists('max', $a) ? $a['max'] : ($old['max_select'] ?? null),
            'allow_qty' => $a['allow_qty'] ?? ($old['allow_qty'] ?? false),
        ], count($options));
        if ($rules['max_select'] === 1 && count(array_filter($options, fn ($o) => $o['is_default'])) > 1) {
            throw new RuntimeException(__('المجموعة بخيار واحد: اجعل خيارًا واحدًا فقط افتراضيًا.'));
        }
        $options = array_map(fn ($o) => $rules['allow_qty'] ? $o : ['max_qty' => null] + $o, $options);
        $products = $before['products'] ?? [];
        if (isset($a['products'])) {
            $products = collect($a['products'])->map(fn ($id) => $this->product($id))
                ->each(fn ($p) => $p->parent_id ? throw new RuntimeException(__('اربط الصنف ذا الأحجام بأبيه: :name', ['name' => $p->name])) : null)->pluck('id')->sort()->values()->all();
        }
        $after = ['group' => ['name' => trim($d['name'] ?? $old['name']), 'name_en' => array_key_exists('name_en', $a) ? (trim((string) $a['name_en']) ?: null) : ($old['name_en'] ?? null)] + $rules
            + ['is_active' => (bool) ($a['active'] ?? ($old['is_active'] ?? true))], 'options' => array_values($options), 'products' => $products];
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'before' => $before, 'after' => $after];
        }
        $change = Changes::record($this->grant, 'save_modifier_group', $a['summary'] ?? (($g ? __('تعديل مجموعة الإضافات') : __('مجموعة إضافات جديدة')).' «'.$after['group']['name'].'»'), 'modifier_group', $g?->id, $before, $after);
        $saved = $change->target_id ? ModifierGroup::with(['options.product', 'products'])->find($change->target_id) : null;

        return $this->changeResult($change) + ($saved && $change->status === 'applied' ? ['group' => $this->modifierGroupOut($saved)] : []);
    }

    private function saveOrderAddon(array $a): array
    {
        $p = $this->formProduct($a);
        $form = $this->formBase($p);
        $props = array_intersect_key($a, array_flip(['name', 'name_en', 'description', 'description_en', 'pricing', 'price', 'max_qty', 'unit', 'unit_en']));
        if (filled($a['addon'] ?? null)) {
            $i = collect($form['addons'])->search(fn ($x) => $x['key'] === $a['addon']);
            if ($i === false) {
                throw new RuntimeException(__('لا توجد خدمة بالمفتاح :key.', ['key' => $a['addon']]));
            }
            $form['addons'][$i] = array_replace($form['addons'][$i], $props);
            $summary = __('تعديل الخدمة «:addon» في «:name»', ['addon' => $form['addons'][$i]['name'], 'name' => $p->name]);
        } else {
            if (blank($props['name'] ?? null)) {
                throw new RuntimeException(__('اكتب اسم الخدمة (name).'));
            }
            $props += ['pricing' => 'fixed', 'price' => 0];
            array_splice($form['addons'], isset($a['position']) ? max(0, (int) $a['position'] - 1) : count($form['addons']), 0, [$props]);
            $summary = __('خدمة إضافية «:addon» في «:name»', ['addon' => $props['name'], 'name' => $p->name]);
        }

        return $this->saveForm($p, $form, 'save_order_addon', $summary);
    }

    private function removeOrderFormItem(array $a): array
    {
        $p = $this->formProduct($a);
        $form = $this->formBase($p);
        $list = ($a['kind'] ?? '') === 'addon' ? 'addons' : 'fields';
        $i = collect($form[$list])->search(fn ($x) => $x['key'] === ($a['key'] ?? null));
        if ($i === false) {
            throw new RuntimeException(__('العنصر غير موجود: :key', ['key' => $a['key'] ?? '']));
        }
        $name = $form[$list][$i]['label'] ?? $form[$list][$i]['name'];
        array_splice($form[$list], $i, 1);

        return $this->saveForm($p, $form, 'remove_order_form_item', __('حذف «:item» من نموذج «:name»', ['item' => $name, 'name' => $p->name]));
    }

    private function reorderOrderForm(array $a): array
    {
        $p = $this->formProduct($a);
        $form = $this->formBase($p);
        foreach (['fields', 'addons'] as $list) {
            if (! isset($a[$list])) {
                continue;
            }
            $order = array_values((array) $a[$list]);
            $form[$list] = collect($form[$list])->sortBy(fn ($x) => ($n = array_search($x['key'], $order, true)) === false ? 1000 + array_search($x, $form[$list], true) : $n)->values()->all();
        }
        // الحقل المشروط لا يسبق مصدره
        $placed = [];
        $fields = [];
        $wait = [];
        foreach ($form['fields'] as $f) {
            if (! empty($f['show_if']['field']) && ! in_array($f['show_if']['field'], $placed, true) && collect($form['fields'])->contains('key', $f['show_if']['field'])) {
                $wait[$f['show_if']['field']][] = $f;

                continue;
            }
            $fields[] = $f;
            $placed[] = $f['key'];
            foreach ($wait[$f['key']] ?? [] as $w) {
                $fields[] = $w;
                $placed[] = $w['key'];
            }
            unset($wait[$f['key']]);
        }
        $form['fields'] = array_merge($fields, ...array_values($wait));

        return $this->saveForm($p, $form, 'reorder_order_form', __('ترتيب نموذج «:name»', ['name' => $p->name]));
    }

    private function updateOrderSettings(array $a): array
    {
        $p = $this->formProduct($a);
        $form = $this->formBase($p);
        $s = &$form['settings'];
        foreach (['lead_days', 'free_revisions', 'delivery', 'button', 'button_en'] as $k) {
            if (array_key_exists($k, $a)) {
                $s[$k] = $a[$k];
            }
        }
        foreach (['rush_on' => 'on', 'rush_percent' => 'percent', 'rush_days' => 'days'] as $in => $k) {
            if (array_key_exists($in, $a)) {
                $s['rush'][$k] = $a[$in];
            }
        }
        if (array_key_exists('related', $a)) {
            $s['related'] = collect((array) $a['related'])->map(fn ($id) => $this->product($id)->id)->all();
        }
        unset($s);

        return $this->saveForm($p, $form, 'update_order_settings', __('إعدادات تنفيذ «:name»', ['name' => $p->name]));
    }

    /** المنتج الذي يحمل النموذج: الأب للمتغير */
    private function formProduct(array $a): Product
    {
        $p = $this->product($a['product'] ?? null);

        return $p->parent_id ? Product::withTemplates()->findOrFail($p->parent_id) : $p;
    }

    /** النموذج الذي يبني عليه التعديل: آخر تعديل معلّق للمنتج نفسه، وإلا الحالي */
    private function formBase(Product $p): array
    {
        return OrderForms::shape(Changes::base($this->grant, 'order_form', $p->id, fn () => ['order_form' => $p->order_form])['order_form'] ?? null);
    }

    private function saveForm(Product $p, array $form, string $tool, string $summary): array
    {
        $after = ['order_form' => OrderForms::normalize($form, $p->establishment_id, $p->id)];
        $change = Changes::record($this->grant, $tool, $summary, 'order_form', $p->id, ['order_form' => $p->order_form], $after);

        return $this->changeResult($change) + ['form' => $this->formOut(OrderForms::shape($after['order_form']))];
    }

    /** النموذج للمساعد: المنتجات المرتبطة بمعرّفاتها العامة */
    private function formOut(array $form): array
    {
        $pub = Product::withTemplates()->whereIn('id', $form['settings']['related'])->pluck('public_id', 'id');
        $form['settings']['related'] = collect($form['settings']['related'])->map(fn ($id) => $pub[$id] ?? null)->filter()->values()->all();

        return $form;
    }

    // ───────────── المتجر والصور والمنتجات الرقمية (TAS-2905) ─────────────

    private function createStore(array $a): array
    {
        $est = $this->grant->establishment;
        if (! Addons::on($est, 'online_store')) {
            throw new RuntimeException(__('إضافة «المتجر الإلكتروني» غير مفعّلة لهذه المنشأة. يفعّلها التاجر من الإعدادات ← الإضافات، ثم أعد المحاولة.'));
        }
        $d = $this->validate($a, array_merge($this->storeRules(null), ['name' => ['required', 'string', 'max:120']]));
        $branch = filled($a['branch'] ?? null) ? $est->branches()->whereKey((int) $a['branch'])->first() : $est->branches()->orderBy('id')->first();
        $branch ?? throw new RuntimeException(__('الفرع غير موجود.'));
        $location = Location::where('branch_id', $branch->id)->where('type', '!=', 'service_center')->when(filled($a['location'] ?? null), fn ($q) => $q->whereKey((int) $a['location']))->orderBy('id')->first()
            ?? throw new RuntimeException(__('لا يوجد موقع تجهيز في الفرع.'));
        $slug = $d['slug'] ?? null;
        if (! $slug) {
            $base = Str::limit(Str::slug($d['name']) ?: 'store-'.$est->id, 36, '');
            for ($slug = strlen($base) >= 3 ? $base : 'store-'.$est->id, $n = 2; OnlineStore::where('slug', $slug)->exists(); $n++) {
                $slug = $base.'-'.$n;
            }
        }
        $after = $this->storeAttributes($d) + ['establishment_id' => $est->id, 'branch_id' => $branch->id, 'location_id' => $location->id, 'slug' => $slug,
            'name' => $d['name'], 'stock_source' => 'location', 'is_active' => (bool) ($d['is_active'] ?? false), 'pickup' => (bool) ($d['pickup'] ?? true), 'delivery' => (bool) ($d['delivery'] ?? false)];
        if (! $after['pickup'] && ! $after['delivery']) {
            throw new RuntimeException(__('فعّل الاستلام أو التوصيل على الأقل.'));
        }
        $change = Changes::record($this->grant, 'create_store', __('متجر جديد «:name»', ['name' => $d['name']]), 'store', null, null, $after);
        $store = $change->target_id ? OnlineStore::find($change->target_id) : null;

        return $this->changeResult($change) + ['store_id' => $store?->public_id, 'url' => $store?->url(), 'slug' => $slug];
    }

    private function updateStoreSettings(array $a): array
    {
        $store = $this->store($a);
        $d = $this->validate($a, $this->storeRules($store));
        $after = $this->storeAttributes($d);
        foreach (['name', 'slug', 'pickup', 'delivery', 'is_active', 'require_login'] as $k) {
            if (array_key_exists($k, $d)) {
                $after[$k] = in_array($k, ['name', 'slug'], true) ? $d[$k] : (bool) $d[$k];
            }
        }
        if (! $after) {
            throw new RuntimeException(__('لا يوجد ما يُعدَّل. الحقول: :keys.', ['keys' => implode(', ', self::SETTINGS_KEYS)]));
        }
        if (($after['is_active'] ?? null) === true && $store->maintenance) {
            $after['maintenance'] = false; // الفتح يُنهي الصيانة أيضًا (TAS-2920)
        }
        if (! ($after['pickup'] ?? $store->pickup) && ! ($after['delivery'] ?? $store->delivery)) {
            throw new RuntimeException(__('فعّل الاستلام أو التوصيل على الأقل.'));
        }
        $before = array_intersect_key($store->attributesToArray(), $after);
        $change = Changes::record($this->grant, 'update_store_settings', __('إعدادات «:store»: :keys', ['store' => $store->title(), 'keys' => implode('، ', array_keys($after))]), 'store', $store->id, $before, $after);

        return $this->changeResult($change) + ['url' => $store->fresh()->url()];
    }

    private function storeRules(?OnlineStore $store): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:120'],
            'slug' => ['sometimes', 'nullable', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('online_stores', 'slug')->ignore($store?->id)],
            'tagline' => ['nullable', 'string', 'max:255'], 'notice' => ['nullable', 'string', 'max:500'], 'phone' => ['nullable', 'string', 'max:20'],
            'pickup' => ['nullable', 'boolean'], 'delivery' => ['nullable', 'boolean'], 'require_login' => ['nullable', 'boolean'], 'is_active' => ['nullable', 'boolean'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:1000'], 'free_delivery_over' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'min_order' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'prep_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
        ];
    }

    /** الحقول النصية والرقمية المرسلة فقط (الجوال بالصيغة الموحّدة) */
    private function storeAttributes(array $d): array
    {
        $out = [];
        foreach (['tagline', 'notice', 'phone'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = filled($d[$k]) ? trim($d[$k]) : null;
            }
        }
        if (filled($out['phone'] ?? null)) {
            $out['phone'] = OnlineOrderService::phone($out['phone']) ?? $out['phone'];
        }
        foreach (['delivery_fee', 'free_delivery_over', 'min_order'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $d[$k] === null ? ($k === 'free_delivery_over' ? null : 0) : round((float) $d[$k], 2);
            }
        }
        if (array_key_exists('prep_minutes', $d)) {
            $out['prep_minutes'] = isset($d['prep_minutes']) ? (int) $d['prep_minutes'] : null;
        }

        return $out;
    }

    private function uploadStoreMedia(array $a): array
    {
        $kind = (string) ($a['kind'] ?? '');
        $est = $this->grant->establishment;
        $file = $this->incomingFile($a, McpUpload::IMAGE_EXT, self::MAX_IMAGE_KB);
        try {
            switch ($kind) {
                case 'logo':
                    $path = 'logos/est-'.$est->id.'-'.time().'-'.Str::lower(Str::random(6)).'.png';
                    $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath())) ?: throw new RuntimeException(__('الملف ليس صورة صالحة (JPG أو PNG أو WebP).'));
                    imagesavealpha($src, true);
                    ob_start();
                    imagepng($src);
                    Storage::disk('local')->put($path, (string) ob_get_clean());
                    imagedestroy($src);
                    $before = ['logo' => $est->settings['invoice']['logo'] ?? null];
                    $change = Changes::record($this->grant, 'upload_store_media', __('شعار المنشأة'), 'logo', $est->id, $before, ['logo' => $path]);

                    return $this->changeResult($change) + ['logo_url' => $change->status === 'applied' ? $est->fresh()->logoUrl() : null];
                case 'banner':
                    $store = $this->store($a);
                    if (StoreBanner::where('online_store_id', $store->id)->count() >= StoreBanner::MAX_PER_STORE) {
                        throw new RuntimeException(__('وصل المتجر إلى الحد الأقصى من البنرات (:n).', ['n' => StoreBanner::MAX_PER_STORE]));
                    }
                    [$type, $target] = filled($a['link_product'] ?? null) ? ['product', $this->product($a['link_product'])->id] : (filled($a['link_category'] ?? null) ? ['category', $this->category($a['link_category'])->id] : ['none', null]);
                    if ($type !== 'none' && ! StoreBanners::validTarget($store, $type, $target)) {
                        throw new RuntimeException(__('وجهة البنر غير متاحة في هذا المتجر.'));
                    }
                    $placement = isset(StoreBanner::PLACEMENTS[$a['placement'] ?? '']) ? $a['placement'] : 'home';
                    $title = filled($a['title'] ?? null) ? mb_substr(trim($a['title']), 0, 120) : null;
                    $after = ['online_store_id' => $store->id, 'name' => $title ?? __('بنر من المساعد الذكي'), 'image' => ProductImage::storeBanner($est->id, $file), 'placement' => $placement, 'kind' => 'free',
                        'title' => $title, 'target_type' => $type, 'target_id' => $target, 'is_active' => true,
                        'sort' => (int) StoreBanner::where('online_store_id', $store->id)->max('sort') + 1];
                    $change = Changes::record($this->grant, 'upload_store_media', __('بنر جديد في «:store»', ['store' => $store->title()]), 'banner', null, null, $after);

                    return $this->changeResult($change) + ['banner_id' => $change->target_id];
                case 'hero':
                    return $this->uploadHeroImage($this->store($a), $file);
                case 'product_image':
                case 'product_gallery':
                    $p = $this->product($a['product'] ?? null);
                    $path = 'product-images/'.$p->establishment_id.'/'.$p->id.'-'.Str::lower(Str::random(10)).'.webp';
                    Storage::disk('local')->put($path, ProductImage::encode($file, ProductImage::MAX));
                    if ($kind === 'product_gallery') {
                        $gallery = (array) ($p->gallery ?? []);
                        if (count($gallery) >= ProductImage::MAX_GALLERY) {
                            throw new RuntimeException(__('الحد :n صور إضافية للصنف.', ['n' => ProductImage::MAX_GALLERY]));
                        }
                        $after = ['gallery' => [...$gallery, $path]];
                    } else {
                        $after = ['image_path' => $path];
                    }
                    $change = Changes::record($this->grant, 'upload_store_media', __('صورة المنتج «:name»', ['name' => $p->name]), 'product', $p->id, array_intersect_key($p->attributesToArray(), $after), $after);

                    return $this->changeResult($change) + ['image_url' => $change->status === 'applied' ? route('products.image', basename($path)) : null];
            }
            throw new RuntimeException(__('نوع غير معروف: logo أو banner أو product_image أو product_gallery.'));
        } finally {
            @unlink($file->getRealPath());
        }
    }

    private function configureDigitalDelivery(array $a): array
    {
        $p = $this->product($a['product'] ?? null);
        if (! $this->grant->allows('digital.write') && ! $p->isDigital()) {
            throw new RuntimeException(__('ربط «تنفيذ الطلبات» يعدّل المنتجات الرقمية فقط، ولا يحوّل منتجًا قائمًا إلى رقمي. أنشئ منتجًا رقميًا بـ save_product مع digital_kind.'));
        }
        $d = $this->validate($a, ['kind' => ['required', Rule::in(array_keys(DigitalGoods::KINDS))], 'max_downloads' => ['nullable', 'integer', 'min:1', 'max:100'],
            'link_days' => ['nullable', 'integer', 'min:1', 'max:365'], 'instructions' => ['nullable', 'string', 'max:2000'], 'pattern' => ['nullable', 'string', 'max:60', 'regex:/^[X0-9A-Z-]+$/'],
            'low_at' => ['nullable', 'integer', 'min:0', 'max:100000'], 'send' => ['nullable', Rule::in(['default', ...array_keys(DigitalGoods::SENDS)])], 'prep' => ['nullable', Rule::in(array_keys(DigitalGoods::PREPS))]]);
        if ($p->isDigital() && $p->digital_kind !== $d['kind'] && DigitalDelivery::where('product_id', $p->id)->exists()) {
            throw new RuntimeException(__('بيع هذا المنتج من قبل، فلا يتغير شكله — أنشئ صنفًا جديدًا.'));
        }
        $keep = array_intersect_key($p->digital ?? [], array_flip(['file', 'file_name', 'file_size']));
        $after = ['type' => 'digital', 'digital_kind' => $d['kind'], 'digital' => $keep + array_filter([
            'max_downloads' => $d['max_downloads'] ?? $p->digital['max_downloads'] ?? null, 'link_days' => $d['link_days'] ?? $p->digital['link_days'] ?? null,
            'low_at' => $d['low_at'] ?? $p->digital['low_at'] ?? null, 'pattern' => $d['pattern'] ?? $p->digital['pattern'] ?? null,
            'instructions' => filled($d['instructions'] ?? null) ? trim($d['instructions']) : ($p->digital['instructions'] ?? null),
            'send' => ($d['send'] ?? null) === 'default' ? null : ($d['send'] ?? $p->digital['send'] ?? null),
            'prep' => (isset($d['prep']) ? $d['prep'] : ($p->digital['prep'] ?? null)) === 'prepare' ? 'prepare' : null,
        ], fn ($v) => $v !== null)];
        $change = Changes::record($this->grant, 'configure_digital_delivery', __('تسليم رقمي للمنتج «:name»: :kind', ['name' => $p->name, 'kind' => __(DigitalGoods::KINDS[$d['kind']])]), 'product', $p->id,
            array_intersect_key($p->attributesToArray(), $after), $after);

        $p->digital = $after['digital'];

        return $this->changeResult($change) + ['next' => match ($d['kind']) {
            'file' => __('ارفع الملف بـ upload_digital_product.'), 'codes' => __('أضف الرموز بـ upload_digital_product (codes).'), default => __('يُولَّد الترخيص تلقائيًا عند البيع.'),
        }] + (DigitalGoods::mailMissing($p) ? ['warning' => __('التوصيل بالبريد يحتاج بريدًا مربوطًا بالمنشأة: اربطه من الإعدادات ← البريد الإلكتروني، وإلا يصل المنتج في صفحة الطلب فقط.')] : []);
    }

    private function uploadDigitalProduct(array $a): array
    {
        $p = $this->product($a['product'] ?? null);
        if (! $p->isDigital()) {
            throw new RuntimeException(__('المنتج ليس رقميًا بعد: اضبطه أولًا بـ configure_digital_delivery.'));
        }
        if ($p->digital_kind === 'codes') {
            // الرموز سرية: تُستورد مباشرة ولا تُحفظ في سجل التعديلات، فلا تمر بالموافقة ولا يُتراجع عنها
            if ($this->grant->needsApproval('upload_digital_product')) {
                throw new RuntimeException(__('هذا الربط يحتاج موافقة التاجر على كل تعديل، والرموز السرية لا تُحفظ بانتظار الموافقة. يستوردها التاجر من صفحة المنتج.'));
            }
            $codes = trim((string) ($a['codes'] ?? '')) ?: throw new RuntimeException(__('اكتب الرموز في codes: سطر لكل رمز.'));
            $r = app(DigitalGoods::class)->import($p, $codes, isset($a['cost']) ? (float) $a['cost'] : null, null, $this->grant->user);
            Changes::log($this->grant, 'upload_digital_product', __('رموز للمنتج «:name»: :n', ['name' => $p->name, 'n' => $r['added']]), $p->id);

            return $r + ['available' => DigitalGoods::stockOf($p->fresh())];
        }
        if ($p->digital_kind !== 'file') {
            throw new RuntimeException(__('منتج الترخيص لا يحتاج ملفًا: يُولَّد المفتاح عند البيع.'));
        }
        $file = $this->incomingFile($a, McpUpload::FILE_EXT, self::MAX_FILE_KB);
        try {
            $path = 'digital/'.$p->establishment_id.'/'.$p->id.'-'.Str::lower(Str::random(16)).'.'.($file->getClientOriginalExtension() ?: 'bin');
            Storage::disk(DigitalGoods::DISK)->put($path, (string) file_get_contents($file->getRealPath()));
            $after = ['digital' => array_replace($p->digital ?? [], ['file' => $path, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 120), 'file_size' => $file->getSize()])];
            $change = Changes::record($this->grant, 'upload_digital_product', __('ملف المنتج «:name»: :file', ['name' => $p->name, 'file' => $after['digital']['file_name']]), 'product', $p->id,
                array_intersect_key($p->attributesToArray(), $after), $after);

            return $this->changeResult($change) + ['file_name' => $after['digital']['file_name'], 'file_size' => DigitalGoods::size($after['digital']['file_size'])];
        } finally {
            @unlink($file->getRealPath());
        }
    }

    /**
     * تحميل من رابط https عام: بلا مستخدم وكلمة مرور، وبلا عناوين داخلية أو محجوزة، والاتصال مثبت على العنوان المفحوص حتى لا يتغير
     * بين الفحص والتحميل، وحتى 3 تحويلات يُفحص كل منها (روابط ملفات ChatGPT المؤقتة قد تحوّل إلى التخزين). يعيد [المحتوى، اسم الملف].
     */
    private function fetchHttps(string $url, int $maxKb, int $hops = 3): array
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user'])) {
            throw new RuntimeException(__('الرابط يجب أن يبدأ بـ https://'));
        }
        $ips = (self::$resolve ? (self::$resolve)($parts['host']) : gethostbynamel($parts['host'])) ?: [];
        $ip = $ips[0] ?? null;
        if (! $ip || collect($ips)->contains(fn ($i) => ! filter_var($i, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))) {
            throw new RuntimeException(__('لا يمكن التحميل من هذا الرابط.'));
        }
        $port = $parts['port'] ?? 443;
        try {
            $res = Http::timeout(60)->withOptions(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => [$parts['host'].':'.$port.':'.$ip]]])->get($url);
        } catch (Throwable) {
            throw new RuntimeException(__('تعذّر تحميل الملف من الرابط.'));
        }
        if ($res->redirect() && $res->header('Location')) {
            $hops > 0 || throw new RuntimeException(__('تعذّر تحميل الملف من الرابط (:code).', ['code' => $res->status()]));
            $next = (string) $res->header('Location');
            if (str_starts_with($next, '/')) {
                $next = 'https://'.$parts['host'].($port !== 443 ? ':'.$port : '').$next;
            }

            return $this->fetchHttps($next, $maxKb, $hops - 1);
        }
        if (! $res->successful()) {
            throw new RuntimeException(__('تعذّر تحميل الملف من الرابط (:code).', ['code' => $res->status()]));
        }
        preg_match('~filename\*?=(?:UTF-8\'\')?"?([^";]+)~i', (string) $res->header('Content-Disposition'), $m);
        $name = isset($m[1]) ? basename(rawurldecode($m[1])) : basename((string) ($parts['path'] ?? ''));

        return [$res->body(), $name];
    }

    /**
     * الملف الوارد من المساعد: content_base64، أو رابط https عام (بلا عناوين داخلية ولا تحويل، والاتصال مثبت على العنوان
     * الذي فُحص حتى لا يتغير بين الفحص والتحميل). يعيد ملفًا مؤقتًا بالامتداد المسموح والحجم المسموح.
     */
    private function incomingFile(array $a, array $extensions, int $maxKb): UploadedFile
    {
        $name = basename(str_replace('\\', '/', (string) ($a['filename'] ?? '')));
        if (filled($a['upload'] ?? null)) {
            $up = $this->upload((string) $a['upload']);
            $f = $up->file($a['upload_file'] ?? null) ?? throw new RuntimeException(__('الملف غير موجود في هذا الرفع. اعرض الملفات بـ get_upload_status.'));
            $bytes = $up->bytes($f);
            $name = $name ?: $f['name'];
        } elseif (filled($a['content_base64'] ?? null)) {
            $b64 = preg_replace('~^data:[^,]*,~', '', (string) $a['content_base64']);
            if (strlen($b64) > $maxKb * 1024 * 4 / 3 + 16) {
                throw new RuntimeException(__('الملف أكبر من المسموح (:n ميغابايت).', ['n' => round($maxKb / 1024)]));
            }
            $bytes = base64_decode($b64, true);
            $bytes === false && throw new NeedsUpload(__('content_base64 غير صالح أو مقطوع.'));
        } elseif (is_array($a['file'] ?? null) && filled($a['file']['download_url'] ?? null)) {
            self::isHttps($a['file']['download_url']) || throw new NeedsUpload(__('رابط الملف ليس https، فلا يصل إلى الخادم.'));
            [$bytes, $fetched] = $this->fetchHttps((string) $a['file']['download_url'], $maxKb);
            $name = $name ?: basename(str_replace('\\', '/', (string) ($a['file']['name'] ?? $a['file']['file_name'] ?? ''))) ?: $fetched;
        } elseif (filled($a['url'] ?? null)) {
            // مسار من بيئة المساعد (sandbox:/mnt/data/… أو اسم ملف) لا يصل إلى الخادم
            self::isHttps($a['url']) || throw new NeedsUpload(__('الرابط ليس https، فلا يصل إلى الخادم.'));
            [$bytes, $fetched] = $this->fetchHttps((string) $a['url'], $maxKb);
            $name = $name ?: $fetched;
        } else {
            throw new NeedsUpload(__('لم يصل ملف.'));
        }
        if (strlen($bytes) > $maxKb * 1024) {
            throw new RuntimeException(__('الملف أكبر من المسموح (:n ميغابايت).', ['n' => round($maxKb / 1024)]));
        }
        if ($bytes === '') {
            throw new RuntimeException(__('الملف فارغ.'));
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (! $ext) {
            $ext = match (true) {
                str_starts_with($bytes, "\x89PNG") => 'png', str_starts_with($bytes, "\xFF\xD8") => 'jpg', str_starts_with($bytes, 'RIFF') => 'webp', str_starts_with($bytes, '%PDF') => 'pdf', str_starts_with($bytes, "PK\x03\x04") => 'zip', default => ''
            };
            $name = ($name ?: 'file').'.'.$ext;
        }
        if (! in_array($ext, $extensions, true)) {
            throw new RuntimeException(__('نوع الملف غير مسموح. المسموح: :list.', ['list' => implode(', ', $extensions)]));
        }
        $tmp = tempnam(sys_get_temp_dir(), 'mcp');
        file_put_contents($tmp, $bytes);

        return new UploadedFile($tmp, mb_substr($name, 0, 120), null, null, true);
    }

    // ───────────── TAS-2907 ─────────────

    // ───────────── رابط الرفع (TAS-2913) ─────────────

    private function createUploadLink(array $a): array
    {
        $purpose = (string) ($a['purpose'] ?? '');
        isset(McpUpload::PURPOSES[$purpose]) || throw new RuntimeException(__('الغرض غير معروف. المتاح: :list.', ['list' => implode(', ', array_keys(McpUpload::PURPOSES))]));
        $scopes = $purpose === 'digital_files' ? ['digital.write', 'orders.fulfil'] : ['store.media'];
        collect($scopes)->contains(fn ($s) => $this->grant->allows($s)) || throw new RuntimeException(__('هذا الربط لا يملك صلاحية هذه الأداة. يغيّرها التاجر من الإعدادات ← المساعدات الذكية.'));
        $up = McpUpload::open($this->grant, $purpose, $a['note'] ?? null, (int) ($a['max_files'] ?? ($purpose === 'logo' ? 1 : 10)));

        return ['upload' => $up->ref, 'url' => $up->url(), 'expires_at' => $up->expires_at->toIso8601String(), 'max_files' => $up->max_files,
            'allowed' => $up->extensions(), 'max_mb' => intdiv($up->maxKb(), 1024),
            'next' => __('أرسل الرابط للمستخدم ليفتحه ويرفع الملفات، ثم استدعِ get_upload_status، ثم مرّر upload=:ref إلى أداة الرفع.', ['ref' => $up->ref])];
    }

    private static function isHttps(mixed $url): bool
    {
        return is_string($url) && str_starts_with(strtolower(trim($url)), 'https://');
    }

    /**
     * بديل الملف الذي لم يصل: رابط رفع يحمل الأداة ومعاملاتها، فيرفع المستخدم الملف فيه ويُطبَّق تلقائيًا (McpUpload::applyNow)
     * دون أن يحتاج المساعد إلى تحديث قائمة أدواته.
     */
    private function offerUpload(string $tool, array $args, string $reason): array
    {
        $kind = $args['kind'] ?? null;
        $purpose = match ($tool) {
            'upload_digital_product', 'deliver_order_file' => 'digital_files',
            'upload_category_image' => 'category_image',
            'upload_store_media' => in_array($kind, ['logo', 'banner'], true) ? $kind : ($kind === 'hero' ? 'banner' : 'product_images'),
            default => 'product_images',
        };
        $keep = array_diff_key($args, array_flip(['file', 'files', 'images', 'upload', 'upload_file', 'content_base64', 'url']));
        $up = McpUpload::open($this->grant, $purpose, null, $tool === 'upload_product_images' ? 10 : 1);
        $up->update(['apply' => ['tool' => $tool, 'args' => $keep]]);
        $what = __(McpUpload::PURPOSES[$purpose][0]);

        return [
            'status' => 'needs_upload', 'upload' => $up->ref, 'upload_url' => $up->url(), 'expires_at' => $up->expires_at->toIso8601String(), 'auto_apply' => true, 'reason' => $reason,
            'message' => __('لم يصل الملف إلى الخادم (:reason). مسارات بيئة المساعد مثل sandbox:/mnt/data لا تصل إلى الأدوات، وبيئة تشغيل الكود لا تتصل بالإنترنت، فلا تحاول فتح الرابط أو الرفع إليه منها. الطريق الأول: مرّر الملف الذي أرفقه المستخدم في الحقل file نفسه. وإن لم يكن ذلك متاحًا فاعرض upload_url للمستخدم رابطًا يفتحه في متصفحه ويرفع :what من جهازه، فيُطبَّق تلقائيًا في المتجر دون خطوة أخرى، ثم تحقق بـ get_upload_status (upload=:ref).', ['reason' => $reason, 'what' => $what, 'ref' => $up->ref]),
        ];
    }

    private function getUploadStatus(array $a): array
    {
        $up = $this->upload((string) ($a['upload'] ?? ''), false);

        return ['upload' => $up->ref, 'status' => $up->status(), 'purpose' => $up->purpose, 'url' => $up->canUpload() ? $up->url() : null,
            'files' => collect($up->files ?? [])->values()->map(fn ($f, $i) => ['upload_file' => $i + 1, 'name' => $f['name'], 'size' => DigitalGoods::size($f['size']), 'type' => $f['ext'], 'uploaded_at' => $f['at']])->all()]
            + ($up->apply ? ['auto_apply' => $up->apply['tool'], 'applied' => $up->applied ?? []] : []);
    }

    /** رفع من المنشأة نفسها، وملفاته ما زالت صالحة */
    private function upload(string $ref, bool $usable = true): McpUpload
    {
        $up = McpUpload::where('establishment_id', $this->grant->establishment_id)->where('ref', strtolower(trim($ref)))->first()
            ?? throw new RuntimeException(__('معرّف الرفع غير موجود. أنشئ رابطًا بـ create_upload_link.'));
        if ($usable && ! $up->usable()) {
            throw new RuntimeException(__('انتهت صلاحية ملفات هذا الرفع. أنشئ رابطًا جديدًا بـ create_upload_link.'));
        }

        return $up;
    }

    private function getStoreSettings(array $a): array
    {
        $s = $this->store($a);

        return ['id' => $s->public_id, 'url' => $s->url(), 'name' => $s->name, 'slug' => $s->slug, 'tagline' => $s->tagline, 'notice' => $s->notice, 'phone' => $s->phone,
            'is_active' => (bool) $s->is_active, 'require_login' => (bool) $s->require_login, 'pickup' => (bool) $s->pickup, 'delivery' => (bool) $s->delivery,
            'delivery_fee' => (float) $s->delivery_fee, 'free_delivery_over' => $s->free_delivery_over !== null ? (float) $s->free_delivery_over : null, 'min_order' => (float) $s->min_order,
            'prep_minutes' => $s->prep_minutes !== null ? (int) $s->prep_minutes : null, 'branch' => $s->branch?->name, 'location' => $s->location?->name,
            'payments_approval' => $s->payments_status ? __(StoreApproval::STATUSES[$s->payments_status][0] ?? $s->payments_status) : __('يعمل تلقائيًا حين تكتمل البيانات'),
            'editable_keys' => self::SETTINGS_KEYS];
    }

    private function getStorePreview(array $a): array
    {
        $s = $this->store($a);
        $est = $this->grant->establishment;
        $visible = Product::where('establishment_id', $est->id)->whereNull('parent_id')->where('is_active', true)->where('is_sellable', true);
        $count = (clone $visible)->count();
        $noImage = (clone $visible)->whereNull('image_path')->count();
        $banners = StoreBanner::where('online_store_id', $s->id)->where('is_active', true)->count();
        $payments = app(StorePayments::class)->methods($s);
        $checks = [
            ['key' => 'logo', 'ok' => (bool) $est->logoUrl(), 'fix' => __('ارفع الشعار بـ upload_store_media (kind=logo).')],
            ['key' => 'products', 'ok' => $count > 0, 'detail' => $count, 'fix' => __('أضف منتجات بـ save_product.')],
            ['key' => 'product_images', 'ok' => $count > 0 && $noImage === 0, 'detail' => __(':n منتج بلا صورة', ['n' => $noImage]), 'fix' => __('ارفع الصور بـ upload_product_images، واعرض الناقصة بـ list_media (without_image=true).')],
            ['key' => 'banners', 'ok' => $banners > 0, 'detail' => $banners, 'fix' => __('أضف بنرًا بـ upload_store_media (kind=banner).')],
            ['key' => 'fulfilment', 'ok' => $s->pickup || $s->delivery, 'fix' => __('فعّل الاستلام أو التوصيل بـ update_store_settings.')],
            ['key' => 'contact', 'ok' => filled($s->phone), 'fix' => __('أضف جوال المتجر بـ update_store_settings (phone).')],
            ['key' => 'online_payments', 'ok' => (bool) $payments, 'detail' => $payments, 'fix' => __('طرق الدفع، ومنها الدفع عند الاستلام، في get_payment_settings.')],
            ['key' => 'active', 'ok' => (bool) $s->is_active, 'fix' => __('افتح المتجر بـ update_store_settings (is_active=true) بعد إكمال ما سبق.')],
        ];

        return ['url' => $s->url(), 'active' => (bool) $s->is_active,
            'note' => $s->is_active ? __('المتجر مفتوح للعملاء على الرابط.') : __('المتجر موقوف: لا يراه العملاء حتى يُفتح.'),
            'ready' => collect($checks)->where('key', '!=', 'online_payments')->every('ok'), 'checks' => $checks];
    }

    private function listMedia(array $a): array
    {
        $est = $this->grant->establishment;
        $store = OnlineStore::where('establishment_id', $est->id)->count() ? rescue(fn () => $this->store($a), null, false) : null;
        $q = Product::where('establishment_id', $est->id)->whereNull('parent_id')->when(! empty($a['without_image']), fn ($q) => $q->whereNull('image_path'))->orderBy('name');
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();

        return [
            'logo' => $est->logoUrl(),
            'banners' => $store ? StoreBanner::where('online_store_id', $store->id)->orderBy('sort')->get()->map(fn (StoreBanner $b) => ['id' => $b->id, 'name' => $b->name, 'placement' => $b->placement,
                'active' => (bool) $b->is_active, 'url' => $b->imageUrl($store)])->all() : [],
            'products' => ['total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 50), 'items' => $q->forPage($page, 50)->get()->map(fn (Product $p) => [
                'id' => $p->public_id, 'name' => $p->name, 'image' => $p->image_path ? $p->imageUrl() : null, 'gallery' => $p->galleryItems()])->all()],
        ];
    }

    private function uploadProductImages(array $a): array
    {
        $p = $this->product($a['product'] ?? null);
        $images = array_values(array_filter([...array_map(fn ($f) => ['file' => $f], (array) ($a['files'] ?? [])), ...(array) ($a['images'] ?? [])], 'is_array'));
        if (! $images || count($images) > 10) {
            throw new RuntimeException(__('أرسل من صورة إلى 10 صور في files أو images.'));
        }
        $readable = fn ($img) => filled($img['upload'] ?? null) || filled($img['content_base64'] ?? null) || self::isHttps($img['url'] ?? null) || self::isHttps($img['file']['download_url'] ?? null);
        if (! array_filter($images, $readable)) {
            throw new NeedsUpload(__('لم تصل صورة يمكن قراءتها.'));
        }
        $main = ! empty($a['set_main']) || ! $p->image_path;
        $results = [];
        foreach ($images as $i => $img) {
            $kind = $i === 0 && $main ? 'product_image' : 'product_gallery';
            [$r, $error] = rescue(fn () => [$this->uploadStoreMedia(['kind' => $kind, 'product' => $p->public_id] + array_intersect_key($img, array_flip(['file', 'upload', 'upload_file', 'content_base64', 'url', 'filename']))), null],
                fn (Throwable $e) => [null, $e instanceof RuntimeException ? $e->getMessage() : __('تعذّر رفع الصورة.')], false);
            $results[] = ['index' => $i, 'as' => $kind === 'product_image' ? 'main' : 'gallery'] + ($error ? ['error' => $error] : ['change_id' => $r['change_id'], 'status' => $r['status'], 'image_url' => $r['image_url']]);
            $p->refresh();
        }

        return ['product' => $p->public_id, 'uploaded' => count(array_filter($results, fn ($r) => ! isset($r['error']))), 'results' => $results];
    }

    private function deleteMedia(array $a): array
    {
        $est = $this->grant->establishment;
        switch ($a['kind'] ?? null) {
            case 'banner':
                $store = $this->store($a);
                $b = StoreBanner::where('online_store_id', $store->id)->whereKey((int) ($a['banner'] ?? 0))->first() ?? throw new RuntimeException(__('البنر غير موجود.'));
                $change = Changes::record($this->grant, 'delete_media', __('حذف البنر «:name»', ['name' => $b->name]), 'banner', $b->id, $b->getAttributes(), null);

                return $this->changeResult($change);
            case 'product_image':
            case 'product_gallery':
                $p = $this->product($a['product'] ?? null);
                if ($a['kind'] === 'product_image') {
                    $p->image_path ?? throw new RuntimeException(__('ليس للمنتج صورة رئيسية.'));
                    $after = ['image_path' => null];
                } else {
                    $gallery = array_values((array) ($p->gallery ?? []));
                    $keep = array_values(array_filter($gallery, fn ($g) => basename($g) !== basename((string) ($a['file'] ?? ''))));
                    count($keep) === count($gallery) && throw new RuntimeException(__('الصورة غير موجودة في صور المنتج الإضافية.'));
                    $after = ['gallery' => $keep ?: null];
                }
                $change = Changes::record($this->grant, 'delete_media', __('حذف صورة من المنتج «:name»', ['name' => $p->name]), 'product', $p->id, array_intersect_key($p->attributesToArray(), $after), $after);

                return $this->changeResult($change);
            case 'logo':
                $logo = $est->settings['invoice']['logo'] ?? null;
                $logo ?? throw new RuntimeException(__('لا يوجد شعار.'));
                $change = Changes::record($this->grant, 'delete_media', __('حذف شعار المنشأة'), 'logo', $est->id, ['logo' => $logo], ['logo' => null]);

                return $this->changeResult($change);
        }
        throw new RuntimeException(__('نوع غير معروف: banner أو product_image أو product_gallery أو logo.'));
    }

    private function getPaymentSettings(array $a): array
    {
        $s = $this->store($a);
        $pay = app(StorePayments::class);
        // المنشأة التجريبية تدفع بالمحاكي دائمًا (StorePayments::demo)، فلا تنقصها موافقة ولا آيبان
        $demo = StorePayments::demo($s);
        $approved = $demo || (StoreApproval::platformMethods($s) !== [] && StoreApproval::approved($s));
        $gaps = $approved ? [] : collect([...StoreApproval::missing($s), ...StoreApproval::lfeenSteps($s)])->pluck(0)->all();
        $methods = collect(StorePayments::METHODS)->filter(fn ($m, $key) => StorePayments::listed($s, $key))->map(function ($m, $key) use ($s, $pay, $approved, $gaps) {
            $set = StorePayments::setting($s, $key);
            $addon = Addons::storeOn($s, $m[1]);
            $ready = $pay->ready($s, $key);
            $own = ($set['mode'] ?? 'platform') === 'own';
            $missing = array_values(array_filter([
                $addon ? null : __('إضافة «:a» غير مفعّلة للمتجر', ['a' => $m[1]]),
                ($set['on'] ?? true) ? null : __('موقوفة'),
                $own || $approved ? null : ($gaps ? __('ينقص المنشأة: :items', ['items' => implode(__('، '), $gaps)]) : __('أوقفته المنصة: :reason', ['reason' => (string) $s->payments_reason])),
                $ready ? null : ($own ? __('بيانات الحساب الخاص ناقصة') : __('حساب المنصة غير مفعّل بعد')),
            ]));

            return ['method' => $key, 'name' => __($m[0]), 'on' => (bool) ($set['on'] ?? true), 'account' => $own ? 'own' : 'platform', 'available_now' => ! $missing, 'missing' => $missing,
                'brands' => $key === 'card' && $ready ? $pay->cardBrands($s) : null];
        })->values()->all();

        return ['cash_on_delivery' => ['name' => __('الدفع عند الاستلام'), 'on' => ! StorePayments::codSwitchedOff($s), 'available_now' => $pay->cod($s)], 'online' => $methods,
            'platform_approval' => $demo ? __('حساب تجربة: الدفع بالمحاكي، ولا تُحصَّل مبالغ حقيقية') : ($s->payments_status ? __(StoreApproval::STATUSES[$s->payments_status][0] ?? $s->payments_status) : __('يعمل تلقائيًا حين تكتمل البيانات')),
            'test_mode' => $demo];
    }

    private function updatePaymentSettings(array $a): array
    {
        $s = $this->store($a);
        $d = $this->validate($a, ['cod' => ['nullable', 'boolean'], 'card' => ['nullable', 'boolean'], 'tabby' => ['nullable', 'boolean'], 'tamara' => ['nullable', 'boolean'], 'mispay' => ['nullable', 'boolean'], 'neo' => ['nullable', 'boolean']]);
        $after = array_map(fn ($v) => (bool) $v, array_filter($d, fn ($v) => $v !== null));
        if (! $after) {
            throw new RuntimeException(__('حدّد طريقة واحدة على الأقل: cod أو card أو tabby أو tamara أو mispay أو neo (true أو false).'));
        }
        $before = collect($after)->map(fn ($v, $m) => (bool) (StorePayments::setting($s, $m)['on'] ?? true))->all();
        $change = Changes::record($this->grant, 'update_payment_settings', __('طرق الدفع في «:store»: :list', ['store' => $s->title(),
            'list' => collect($after)->map(fn ($on, $m) => __($m === 'cod' ? 'الدفع عند الاستلام' : StorePayments::METHODS[$m][0]).' '.($on ? __('تعمل') : __('موقوفة')))->join('، ')]), 'payments', $s->id, $before, $after);

        return $this->changeResult($change) + ['now' => $change->status === 'applied' ? $this->getPaymentSettings(['store' => $s->public_id])['online'] : null];
    }

    private function listOnlineOrders(array $a): array
    {
        $q = OnlineOrder::with('store:id,public_id,name,slug')->where('establishment_id', $this->grant->establishment_id)
            ->when(filled($a['store'] ?? null), fn ($q) => $q->where('online_store_id', $this->store($a)->id))
            ->when(filled($a['status'] ?? null), fn ($q) => $q->where('status', $a['status']))
            ->when(filled($a['search'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', '%'.$a['search'].'%')
                ->when(! $this->masked() && filled($digits = preg_replace('/\D/', '', (string) $a['search'])), fn ($w) => $w->orWhere('customer_phone', 'like', '%'.$digits.'%'))))
            ->whereNotIn('status', $this->masked() ? OnlineOrder::UNPAID : [])
            ->latest('id');
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();

        return ['total' => $total, 'page' => $page, 'pages' => (int) ceil($total / 30), 'orders' => $q->forPage($page, 30)->get()->map(fn (OnlineOrder $o) => [
            'number' => $o->number, 'store' => $o->store?->name, 'status' => $o->status, 'status_label' => __(OnlineOrder::STATUSES[$o->status] ?? $o->status),
            ...($this->masked() ? ['customer_code' => $this->customerCode($o)] : ['customer' => $o->customer_name, 'phone' => $o->customer_phone]), 'fulfilment' => $o->fulfilment, 'total' => (float) $o->total, 'paid_online' => (bool) $o->paid_online,
            'created_at' => $o->created_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i')])->all()];
    }

    private function getOnlineOrder(array $a): array
    {
        $o = $this->order($a, ['items', 'store:id,public_id,name,slug', 'invoice:id,number', 'deliverables.item']);
        $tz = config('app.display_timezone');
        $at = fn ($t) => $t?->timezone($tz)->format('Y-m-d H:i');
        $masked = $this->masked();
        $text = fn (?string $t) => $masked ? $this->redact($t, $o) : $t;
        // مرفقات العميل: أسماؤها للربط الكامل، وروابطها (30 دقيقة) بصلاحية «مرفقات العملاء» فقط؛ والمُقنَّع يرى عددها فقط
        $uploads = $this->grant->allows('orders.files') ? OrderUpload::where('online_order_id', $o->id)->get()->keyBy('token') : collect();
        $files = function (array $rows) use ($masked, $uploads) {
            if ($uploads->isNotEmpty()) {
                return array_map(fn ($f) => ['name' => $f['name'] ?? '', 'url' => $uploads->get($f['token'] ?? '')?->url()], $rows);
            }

            return $masked ? trans_choice('{1} ملف مرفق (مخفي)|[2,*] :count ملفات مرفقة (مخفية)', count($rows)) : implode(__('، '), array_column($rows, 'name'));
        };

        return ['number' => $o->number, 'store' => $o->store?->name, 'status' => $o->status, 'status_label' => __(OnlineOrder::STATUSES[$o->status] ?? $o->status),
            ...($masked ? ['customer_code' => $this->customerCode($o)] : ['customer' => ['name' => $o->customer_name, 'phone' => $o->customer_phone], 'address' => $o->address]),
            'fulfilment' => $o->fulfilment, 'fulfilment_label' => __(OnlineOrder::FULFILMENTS[$o->fulfilment] ?? $o->fulfilment),
            'notes' => $text($o->notes),
            'items' => $o->items->values()->map(fn ($i, $n) => ['item' => $n + 1, 'name' => $i->name, 'unit' => $i->unit_name, 'quantity' => (float) $i->quantity, 'price' => (float) $i->price, 'discount' => (float) $i->discount, 'total' => (float) $i->line_total]
                + ($i->modifiers ? ['options' => $i->modifiersText()] : [])
                + ($i->form ? ['order_form' => array_map(fn ($r) => ['label' => $r['label']] + ($r['files'] ? ['files' => $files($r['files'])] : ['value' => $text($r['value'])]), OrderForms::rows($i->form))] : []))->all(),
            'subtotal' => (float) $o->subtotal, 'delivery_fee' => (float) $o->delivery_fee, 'total' => (float) $o->total, 'paid_online' => (bool) $o->paid_online, 'due_on_delivery' => $o->dueOnDelivery(),
            'cancel_reason' => $text($o->cancel_reason), 'invoice' => $o->invoice?->number,
            'delivered_files' => $o->deliverables->map(fn ($d) => ['kind' => $d->kind, 'name' => $d->name, 'item' => $d->item?->name, 'note' => $d->note, 'downloads' => $d->downloads, 'at' => $at($d->created_at)])->all(),
            'times' => array_filter(['created' => $at($o->created_at), 'accepted' => $at($o->accepted_at), 'ready' => $at($o->ready_at), 'out' => $at($o->out_at), 'completed' => $at($o->completed_at), 'cancelled' => $at($o->cancelled_at)])];
    }

    // ───────────── تنفيذ الطلبات (TAS-2928) ─────────────

    private function updateOrderStatus(array $a): array
    {
        $o = $this->order($a);
        $status = (string) ($a['status'] ?? '');
        $service = app(OnlineOrderService::class);
        try {
            $o = match ($status) {
                'accepted' => $service->accept($o, $this->grant->user),
                'ready' => $service->ready($o, $this->grant->user),
                default => throw new RuntimeException(__('الحالة accepted أو ready، والإكمال بـ complete_order.')),
            };
        } catch (ValidationException $e) {
            throw new RuntimeException(collect($e->errors())->flatten()->first());
        }
        Changes::log($this->grant, 'update_order_status', __('الطلب :number: :status', ['number' => $o->number, 'status' => __(OnlineOrder::STATUSES[$o->status])]), $o->id, 'order');

        return ['order' => $o->number, 'status' => $o->status, 'status_label' => __(OnlineOrder::STATUSES[$o->status])];
    }

    private function deliverOrderFile(array $a): array
    {
        $o = $this->order($a, ['items']);
        if (in_array($o->status, ['cancelled', ...OnlineOrder::UNPAID], true)) {
            throw new RuntimeException(__('الطلب :status، فلا يُسلَّم له شيء.', ['status' => __(OnlineOrder::STATUSES[$o->status])]));
        }
        $d = $this->validate($a, ['item' => ['nullable', 'integer', 'min:1', 'max:'.max(1, $o->items->count())], 'link' => ['nullable', 'string', 'max:500'], 'name' => ['nullable', 'string', 'max:150'], 'note' => ['nullable', 'string', 'max:500']]);
        $item = isset($d['item']) ? $o->items->values()[$d['item'] - 1] : null;
        if (OrderDeliverable::where('online_order_id', $o->id)->count() >= 30) {
            throw new RuntimeException(__('سُلِّم لهذا الطلب 30 ملفًا ورابطًا، وهو الحد.'));
        }
        $row = ['establishment_id' => $o->establishment_id, 'online_order_id' => $o->id, 'online_order_item_id' => $item?->id, 'note' => filled($d['note'] ?? null) ? trim($d['note']) : null,
            'mcp_grant_id' => $this->grant->id, 'user_id' => $this->grant->user_id];
        if (filled($d['link'] ?? null)) {
            self::isHttps($d['link']) || throw new RuntimeException(__('الرابط يجب أن يبدأ بـ https://.'));
            $del = OrderDeliverable::create($row + ['kind' => 'link', 'url' => $d['link'], 'name' => filled($d['name'] ?? null) ? trim($d['name']) : (parse_url($d['link'], PHP_URL_HOST) ?: $d['link'])]);
        } else {
            $file = $this->incomingFile($a, McpUpload::FILE_EXT, self::MAX_FILE_KB);
            try {
                $path = 'deliverables/'.$o->establishment_id.'/'.$o->id.'-'.Str::lower(Str::random(16)).'.'.($file->getClientOriginalExtension() ?: 'bin');
                Storage::disk('local')->put($path, (string) file_get_contents($file->getRealPath()));
                $del = OrderDeliverable::create($row + ['kind' => 'file', 'path' => $path, 'size' => (int) $file->getSize(),
                    'name' => mb_substr(filled($d['name'] ?? null) ? trim($d['name']) : $file->getClientOriginalName(), 0, 190)]);
            } finally {
                @unlink($file->getRealPath());
            }
        }
        Changes::log($this->grant, 'deliver_order_file', __('تسليم «:name» للطلب :number', ['name' => $del->name, 'number' => $o->number]), $o->id, 'order');
        OrderDeliverables::notify($o);

        return ['order' => $o->number, 'delivered' => ['kind' => $del->kind, 'name' => $del->name, 'size' => $del->kind === 'file' ? DigitalGoods::size($del->size) : null],
            'message' => __('يظهر للعميل في صفحة طلبه. أكمل الطلب بـ complete_order حين ينتهي.')];
    }

    private function completeOrder(array $a): array
    {
        $o = $this->order($a, ['items.product']);
        if (! in_array($o->status, ['new', ...OnlineOrder::HOLDING], true) || $o->invoice_id) {
            throw new RuntimeException(__('الطلب :status — لا يمكن إكماله.', ['status' => __(OnlineOrder::STATUSES[$o->status])]));
        }
        // خدمة تسليمها ملفات (نموذج الطلب) تحتاج ما يُسلَّم قبل الإكمال
        $needsFiles = $o->items->contains(fn ($i) => ($i->form['delivery'] ?? null) === 'digital' && ! $i->product?->isDigital());
        if ($needsFiles && ! OrderDeliverable::where('online_order_id', $o->id)->exists()) {
            throw new RuntimeException(__('في الطلب خدمة تسليمها رقمي: سلّم الملف أو الرابط أولًا بـ deliver_order_file.'));
        }
        if (! $o->settledUpfront()) {
            throw new RuntimeException(__('الطلب غير مدفوع بالكامل في المتجر، فيُكمله التاجر من لوحة التحكم بعد التحصيل.'));
        }
        $register = CashRegister::forOrders($o->branch) ?? CashRegister::where('branch_id', $o->branch_id)->where('is_active', true)->whereHas('openSession')->orderBy('id')->first()
            ?? throw new RuntimeException(__('لا يوجد صندوق مفتوح في فرع الطلب لإصدار الفاتورة. يفتح التاجر وردية، أو يُكمل الطلب من لوحة التحكم.'));
        try {
            $invoice = app(OnlineOrderService::class)->invoice($o, $register, [], $this->grant->user);
        } catch (ValidationException $e) {
            throw new RuntimeException(collect($e->errors())->flatten()->first());
        }
        Changes::log($this->grant, 'complete_order', __('إكمال الطلب :number (فاتورة :invoice)', ['number' => $o->number, 'invoice' => $invoice->number]), $o->id, 'order');

        return ['order' => $o->number, 'status' => 'completed', 'status_label' => __(OnlineOrder::STATUSES['completed']), 'invoice' => $invoice->number];
    }

    /** طلب المنشأة برقمه */
    private function order(array $a, array $with = []): OnlineOrder
    {
        return OnlineOrder::with($with)->where('establishment_id', $this->grant->establishment_id)->where('number', (string) ($a['order'] ?? ''))
            ->when($this->masked(), fn ($q) => $q->whereNotIn('status', OnlineOrder::UNPAID))->first() ?? throw new RuntimeException(__('الطلب غير موجود.'));
    }

    /** ربط بلا صلاحية تكشف بيانات العميل: يرى رمزه فقط */
    private function masked(): bool
    {
        return $this->grant->access === null ? ! collect(Scopes::PERSONAL)->contains(fn ($s) => $this->grant->allows($s)) : ! $this->grant->unlocked('customers');
    }

    /** رمز العميل في المنشأة (C-0001)، أو رمز ثابت للزائر بلا حساب لا يكشف جواله */
    private function customerCode(OnlineOrder $o): string
    {
        return $o->party?->code ?? 'G-'.strtoupper(substr(hash('sha256', $o->establishment_id.'|'.$o->customer_phone), 0, 8));
    }

    /** يحذف من النص الحر ما قد يكشف العميل: الجوال والبريد واسمه وعنوانه */
    private function redact(?string $t, OnlineOrder $o): ?string
    {
        if (blank($t)) {
            return $t;
        }
        $t = preg_replace(['/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', '/(?:\+|00)?[\d٠-٩][\d٠-٩\s-]{6,}[\d٠-٩]/u'], ['[***]', '[***]'], $t);
        foreach (array_filter([$o->customer_name, $o->address, $o->party?->email]) as $secret) {
            $t = str_ireplace($secret, '[***]', $t);
        }

        return $t;
    }

    private function undoChange(array $a): array
    {
        $c = McpChange::where('establishment_id', $this->grant->establishment_id)->where('public_id', (string) ($a['change'] ?? ''))->first() ?? throw new RuntimeException(__('التعديل غير موجود.'));
        Changes::undo($c, $this->grant->user);

        return ['undone' => $c->public_id, 'summary' => $c->summary];
    }

    // ───────────── معرض السيارات (TAS-2931) ─────────────

    private function vehiclesOn(): void
    {
        if (! Vehicles::on($this->grant->establishment)) {
            throw new RuntimeException(__('قسم السيارات غير مفعّل. يفعّله التاجر من الإعدادات ← الإضافات ← معرض السيارات.'));
        }
    }

    private function getStoreCompare(array $a): array
    {
        $store = $this->store($a);

        return StoreCompare::settings($store) + [
            'max' => StoreCompare::MAX,
            'categories' => CategoryTree::flat($store->establishment_id)->map(fn ($c) => ['id' => $c->public_id, 'path' => $c->path_label])->values()->all(),
            'compare_url' => StoreDomain::route('store.compare', $store->slug),
            'settings_url' => route('online-stores.compare', $store),
        ];
    }

    private function updateStoreCompare(array $a): array
    {
        $store = $this->store($a);
        if (isset($a['cats'])) {
            $bad = array_diff(array_map('strval', (array) $a['cats']), Category::where('establishment_id', $store->establishment_id)->whereIn('public_id', array_map('strval', (array) $a['cats']))->pluck('public_id')->all());
            if ($bad) {
                throw new RuntimeException(__('أقسام غير موجودة: :ids. خذ المعرّفات من get_store_compare.', ['ids' => implode(', ', $bad)]));
            }
        }
        $badFields = array_diff(array_keys((array) ($a['fields'] ?? [])), array_keys(StoreCompare::FIELDS));
        if ($badFields) {
            throw new RuntimeException(__('صفوف غير معروفة: :keys. المسموح: :allowed.', ['keys' => implode(', ', $badFields), 'allowed' => implode(', ', array_keys(StoreCompare::FIELDS))]));
        }
        $before = Changes::base($this->grant, 'store_compare', $store->id, fn () => $store->compare_settings);
        $after = StoreCompare::clean((clone $store)->forceFill(['compare_settings' => $before]), array_intersect_key($a, array_flip(['on', 'cats', 'fields', 'diff', 'recent', 'recent_count'])));
        if ($after['on'] && ! $after['cats']) {
            throw new RuntimeException(__('اختر قسمًا واحدًا على الأقل لتفعيل المقارنة.'));
        }
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'compare' => $after];
        }
        $change = Changes::record($this->grant, 'update_store_compare', $a['summary'] ?? __('تعديل إعداد مقارنة المنتجات'), 'store_compare', $store->id, $before, $after);

        return $this->changeResult($change) + ['compare' => $after];
    }

    private function giftingOn(): void
    {
        if (! Gifting::on($this->grant->establishment)) {
            throw new RuntimeException(__('إضافة «الهدايا والورد» غير مفعّلة. يفعّلها التاجر من الإعدادات ← الإضافات.'));
        }
    }

    /** الإعداد بصيغة الأداة: القسم بمعرّفه العام */
    private function giftingOut(array $s): array
    {
        $ids = Category::where('establishment_id', $this->grant->establishment_id)->pluck('public_id', 'id');
        $s['occasions'] = array_map(function ($o) use ($ids) {
            $o['category'] = $o['category_id'] ? ($ids[$o['category_id']] ?? null) : null;
            unset($o['category_id']);

            return $o;
        }, $s['occasions']);

        return $s;
    }

    /** الفرع من معرّفه العام، أو null للمنيو الافتراضي */
    private function menuBranch(?string $id): ?Branch
    {
        if ($id === null || $id === '' || $id === 'default') {
            return null;
        }

        return Branch::where(['establishment_id' => $this->grant->establishment_id, 'public_id' => $id])->first()
            ?? throw new RuntimeException(__('فرع غير موجود: :id. خذ المعرّفات من get_branch_menu.', ['id' => $id]));
    }

    private function branchMenuOut(array $l): array
    {
        $cats = Category::where('establishment_id', $this->grant->establishment_id)->pluck('public_id', 'id');
        $prods = Product::withTemplates()->where('establishment_id', $this->grant->establishment_id)->whereIn('id', $l['hidden_products'])->pluck('public_id', 'id');

        return [
            'hidden_categories' => array_values(array_filter(array_map(fn ($id) => $cats[$id] ?? null, $l['hidden_categories']))),
            'hidden_products' => array_values(array_filter(array_map(fn ($id) => $prods[$id] ?? null, $l['hidden_products']))),
            'order' => array_values(array_filter(array_map(fn ($id) => $cats[$id] ?? null, $l['order']))),
            'hours' => $l['hours'],
        ];
    }

    private function getBranchMenu(array $a): array
    {
        $est = $this->grant->establishment;
        $branch = $this->menuBranch($a['branch'] ?? null);
        $out = ['branch' => $branch ? ['id' => $branch->public_id, 'name' => $branch->name, 'custom' => BranchMenu::custom($branch), 'menu_url' => $branch->menuUrl(), 'open_now' => BranchMenu::openNow($branch)] : 'default',
            'layout' => $this->branchMenuOut($branch ? BranchMenu::for($branch) : BranchMenu::defaults($est))];
        if ($branch) {
            $catIds = Category::where('establishment_id', $est->id)->pluck('public_id', 'id');
            $prodIds = Product::where('establishment_id', $est->id)->pluck('public_id', 'id');
            $out['menu'] = array_map(fn ($c) => ['category' => $c['id'] ? ($catIds[$c['id']] ?? null) : null, 'name' => $c['name'],
                'items' => array_map(fn ($p) => ['id' => $prodIds[$p['id']] ?? null, 'name' => $p['name'], 'price' => $p['price'], 'sold_out' => $p['out']]
                    // خيارات الشراء (TAS-3046): المتغيرات تحت بطاقة واحدة
                    + (isset($p['opts']) ? ['options' => array_map(fn ($o) => ['id' => $prodIds[$o['id']] ?? null, 'name' => $o['name'], 'description' => $o['desc'], 'price' => $o['price'], 'sold_out' => $o['out']], $p['opts'])] : []), $c['items'])], app(TableRequests::class)->menu($branch));
        } else {
            $out['branches'] = Branch::with('activity:id,mode')->where(['establishment_id' => $est->id, 'is_active' => true])->orderBy('name')->get()
                ->filter(fn ($b) => $b->activity?->mode === 'restaurant')
                ->map(fn ($b) => ['id' => $b->public_id, 'name' => $b->name, 'custom' => BranchMenu::custom($b), 'menu_url' => $b->menuUrl()])->values()->all();
            $out['categories'] = CategoryTree::flat($est->id)->map(fn ($c) => ['id' => $c->public_id, 'path' => $c->path_label])->values()->all();
        }

        if ($branch) {
            $out['customer'] = MenuOrdering::customerMode($branch, false);
            // الطلب المجدول (TAS-3639): النوافذ أو المواعيد المحددة بإقفالها
            $out['schedule'] = MenuOrdering::schedule($branch);
        }

        return $out + ['settings_url' => route('menu-settings.layout', ['branch' => $branch?->id ?? 'default'])];
    }

    private function updateBranchMenu(array $a): array
    {
        $est = $this->grant->establishment;
        $branch = $this->menuBranch($a['branch'] ?? null);
        // بيانات العميل عند الطلب (TAS-3157): إعداد طلب في الفرع نفسه، لا في ترتيب المنيو
        $customer = null;
        if (isset($a['customer'])) {
            $customer = (string) $a['customer'];
            if (! $branch || ! isset(MenuOrdering::CUSTOMER_MODES[$customer])) {
                throw new RuntimeException(__('customer لفرع محدد فقط، وقيمته guest أو login أو both.'));
            }
            if (empty($a['dry_run'])) {
                $branch->forceFill(['menu_ordering' => ['customer' => $customer] + (array) ($branch->menu_ordering ?? [])])->save();
            }
            if (! array_intersect(array_keys($a), ['hidden_categories', 'hidden_products', 'order', 'hours', 'follow_default'])) {
                return ['ok' => true, 'dry_run' => ! empty($a['dry_run']), 'customer' => $customer];
            }
        }
        // مواعيد الطلب المجدول (TAS-3639): mode وtimes تُستبدل كاملة، وslot وahead وunit وlead وcapacity تُدمج
        if (isset($a['schedule'])) {
            if (! $branch || ! is_array($a['schedule'])) {
                throw new RuntimeException(__('schedule لفرع محدد فقط.'));
            }
            $raw = (array) (($branch->menu_ordering ?? [])['schedule'] ?? []);
            $in = $a['schedule'];
            $sch = array_merge($raw, array_intersect_key($in, array_flip(['slot', 'ahead', 'unit', 'lead', 'capacity', 'hours'])));
            if (array_key_exists('times', $in)) {
                $sch['times'] = MenuOrdering::cleanTimes((array) $in['times']);
            }
            if (isset($in['mode'])) {
                $sch['mode'] = $in['mode'] === 'fixed' ? 'fixed' : 'slots';
            }
            if (($sch['mode'] ?? 'slots') === 'fixed' && empty($sch['times'])) {
                throw new RuntimeException(__('المواعيد المحددة تحتاج موعدًا واحدًا على الأقل في times.'));
            }
            $preview = (clone $branch)->forceFill(['menu_ordering' => ['schedule' => $sch] + (array) ($branch->menu_ordering ?? [])]);
            if (empty($a['dry_run'])) {
                $branch->forceFill(['menu_ordering' => $preview->menu_ordering])->save();
            }
            if (! array_intersect(array_keys($a), ['hidden_categories', 'hidden_products', 'order', 'hours', 'follow_default'])) {
                return ['ok' => true, 'dry_run' => ! empty($a['dry_run']), 'schedule' => MenuOrdering::schedule($preview),
                    'next_slots' => array_slice(MenuOrdering::slots($preview, 'delivery'), 0, 2)];
            }
        }
        [$type, $id] = $branch ? ['branch_menu', $branch->id] : ['menu_default', $est->id];
        $before = Changes::base($this->grant, $type, $id, fn () => $branch ? ['layout' => $branch->menu_layout] : (array) ($est->settings['menu_layout'] ?? []));
        if ($branch && ! empty($a['follow_default'])) {
            $after = ['layout' => null];
        } else {
            $cur = $branch ? (is_array($before['layout'] ?? null) ? BranchMenu::clean($before['layout']) : BranchMenu::defaults($est)) : BranchMenu::clean((array) $before);
            $cats = Category::where('establishment_id', $est->id)->pluck('id', 'public_id');
            $mapCats = fn ($list) => array_map(fn ($pid) => $cats[$pid] ?? throw new RuntimeException(__('قسم غير موجود: :id. خذ المعرّفات من get_branch_menu.', ['id' => $pid])), (array) $list);
            foreach (['hidden_categories', 'order'] as $k) {
                if (array_key_exists($k, $a)) {
                    $cur[$k] = $mapCats($a[$k]);
                }
            }
            if (array_key_exists('hidden_products', $a)) {
                $cur['hidden_products'] = array_map(fn ($pid) => $this->product($pid)->id, (array) $a['hidden_products']);
            }
            if (isset($a['hours'])) {
                $in = array_intersect_key((array) $a['hours'], array_flip(['on', 'from', 'to', 'days', 'periods']));
                if ((isset($in['from']) || isset($in['to'])) && ! isset($in['periods'])) {
                    // من وإلى وحدهما = فترة واحدة تحل محل الفترات
                    $in['periods'] = [['from' => $in['from'] ?? $cur['hours']['from'], 'to' => $in['to'] ?? $cur['hours']['to']]];
                }
                $cur['hours'] = array_merge($cur['hours'], $in);
                $hm = '/^([01]\d|2[0-3]):[0-5]\d$/';
                $periods = array_map(fn ($p) => (array) $p, (array) $cur['hours']['periods']);
                if ($cur['hours']['on'] && (! $periods || count($periods) > BranchMenu::MAX_PERIODS || ! $cur['hours']['days'] || collect($periods)->contains(fn ($p) => ! preg_match($hm, (string) ($p['from'] ?? '')) || ! preg_match($hm, (string) ($p['to'] ?? '')) || $p['from'] === $p['to']))) {
                    throw new RuntimeException(__('ساعات الطلب تحتاج فترة واحدة على الأقل (حتى :n) كل منها from وto مختلفان بصيغة HH:MM، ويومًا واحدًا على الأقل.', ['n' => BranchMenu::MAX_PERIODS]));
                }
                if ($cur['hours']['on'] && $error = BranchMenu::periodsError($periods)) {
                    throw new RuntimeException($error);
                }
            }
            $layout = BranchMenu::clean($cur);
            $after = $branch ? ['layout' => $layout] : $layout;
        }
        $result = $branch ? ($after['layout'] ?? BranchMenu::defaults($est)) : $after;
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'layout' => $this->branchMenuOut($result)];
        }
        $change = Changes::record($this->grant, 'update_branch_menu', $a['summary'] ?? __('تعديل المنيو الإلكتروني'), $type, $id, $before, $after);

        return $this->changeResult($change) + ['layout' => $this->branchMenuOut($result), 'follows_default' => $branch && $after['layout'] === null] + ($customer ? ['customer' => $customer] : []);
    }

    private function menuDesignOut(array $d): array
    {
        return $d + ['cover_urls' => ['image' => MenuDesign::mediaUrl($d['cover']['image']), 'video' => MenuDesign::mediaUrl($d['cover']['video'])], 'bg_url' => MenuDesign::mediaUrl($d['bg']['image']), 'logo_url' => MenuDesign::mediaUrl($d['logo']['image'])];
    }

    private function getMenuDesign(array $a): array
    {
        $est = $this->grant->establishment;
        $branch = $this->menuBranch($a['branch'] ?? null);

        return [
            'branch' => $branch ? ['id' => $branch->public_id, 'name' => $branch->name, 'custom' => MenuDesign::custom($branch), 'menu_url' => $branch->menuUrl()] : 'default',
            'design' => $this->menuDesignOut($branch ? MenuDesign::for($branch) : MenuDesign::defaults($est)),
            'options' => [
                'template' => array_keys(MenuDesign::TEMPLATES), 'mode' => array_keys(MenuDesign::MODES), 'font' => array_keys(CustomTheme::FONTS), 'radius' => array_keys(MenuDesign::RADII),
                'shadow' => array_keys(MenuDesign::SHADOWS), 'cover.height' => array_keys(MenuDesign::COVER_HEIGHTS), 'cats' => array_keys(MenuDesign::CATS), 'items' => array_keys(MenuDesign::ITEMS),
                'show' => array_keys(MenuDesign::SHOW), 'badges' => array_keys(MenuDesign::BADGES),
                'font_head' => array_keys(MenuDesign::headFonts()), 'font_title' => array_keys(MenuDesign::headFonts()), 'cover.style' => array_keys(MenuDesign::COVER_STYLES),
                'art.frame' => array_keys(MenuDesign::FRAMES), 'art.card' => array_keys(MenuDesign::CARD_STYLES), 'art.price' => array_keys(MenuDesign::PRICES), 'art.price_pos' => array_keys(MenuDesign::PRICE_POS), 'art.price_size' => array_keys(MenuDesign::PRICE_SIZES), 'art.price_cur' => array_keys(MenuDesign::PRICE_CURRENCY),
                'decor.top' => array_keys(MenuArt::TOP), 'decor.bottom' => array_keys(MenuArt::BOTTOM), 'bg.kind' => array_keys(MenuDesign::BACKGROUNDS),
                'icons' => MenuArt::iconKeys(), 'order' => array_keys(MenuDesign::BLOCKS),
                'cats_mode' => array_keys(MenuDesign::CAT_MODES), 'search' => array_keys(MenuDesign::SEARCH_POS), 'add_button' => array_keys(MenuDesign::ADD_BUTTONS), 'ways_pos' => array_keys(MenuDesign::WAYS_POS), 'ways_icon' => array_keys(MenuDesign::WAYS_ICON), 'layout' => array_keys(MenuDesign::LAYOUTS), 'tabs' => array_keys(MenuDesign::TABS), 'contact.pos' => array_keys(MenuDesign::CONTACT_POS), 'contact.style' => array_keys(MenuDesign::CONTACT_STYLES),
                'contact' => array_keys(MenuDesign::CONTACTS), 'logo.src' => array_keys(MenuDesign::LOGO_SOURCES),
                // TAS-3166
                'layout_sets' => MenuDesign::LAYOUT_SETS, 'header.items' => array_keys(MenuDesign::HEADER_ITEMS), 'header.style' => array_keys(MenuDesign::HEADER_STYLES), 'header.logo_frame' => array_keys(MenuDesign::HEADER_LOGO_FRAMES), 'tagline.pos' => array_keys(MenuDesign::TAGLINE_POS), 'tagline.style' => array_keys(MenuDesign::TAGLINE_STYLES), 'tagline.shape' => array_keys(MenuDesign::TAGLINE_SHAPES), 'ui.buttons' => array_keys(MenuDesign::BUTTON_SHAPES), 'ui.btn_style' => array_keys(MenuDesign::BUTTON_STYLES), 'ui.chips' => array_keys(MenuDesign::CHIP_STYLES), 'ui.lang' => array_keys(MenuDesign::LANG_STYLES), 'ui.fields' => array_keys(MenuDesign::FIELD_STYLES),
                'tabs_style' => array_keys(MenuDesign::TABS_STYLES), 'art.image' => array_keys(MenuDesign::CARD_IMAGES), 'art.add_pos' => array_keys(MenuDesign::ADD_POS),
                'block_style' => array_fill_keys(MenuDesign::STYLED_BLOCKS, array_keys(MenuDesign::BLOCK_STYLES)), 'slides.shape' => array_keys(MenuDesign::SLIDE_SHAPES), 'popular.as' => array_keys(MenuDesign::POPULAR_AS), 'popular.source' => array_keys(MenuDesign::POPULAR_SOURCES),
            ],
            'presets' => collect(MenuDesign::TEMPLATES)->map(fn ($n, $k) => ['name' => $n] + MenuDesign::preset($k))->all(),
            'settings_url' => route('menu-settings.design', ['branch' => $branch?->id ?? 'default']),
        ];
    }

    private function updateMenuDesign(array $a): array
    {
        $est = $this->grant->establishment;
        $branch = $this->menuBranch($a['branch'] ?? null);
        [$type, $id] = $branch ? ['branch_menu_design', $branch->id] : ['menu_design', $est->id];
        $before = Changes::base($this->grant, $type, $id, fn () => $branch ? ['design' => $branch->menu_design] : (array) ($est->settings['menu_design'] ?? []));
        if ($branch && ! empty($a['follow_default'])) {
            $after = ['design' => null];
        } else {
            $cur = $branch ? (is_array($before['design'] ?? null) ? MenuDesign::clean($before['design']) : MenuDesign::defaults($est)) : MenuDesign::clean((array) $before);
            if (isset($a['template'])) {
                isset(MenuDesign::TEMPLATES[$a['template']]) || throw new RuntimeException(__('قالب غير معروف: :t.', ['t' => $a['template']]));
                $cur = MenuDesign::applyTemplate($cur, $a['template']);
            }
            // نمط الصفحة (TAS-3166) بعد القالب: يضبط شكل الأصناف والأقسام وبطاقة الصنف، وما في design يتقدم عليه
            if (isset($a['layout'])) {
                isset(MenuDesign::LAYOUTS[$a['layout']]) || throw new RuntimeException(__('نمط غير معروف: :t.', ['t' => $a['layout']]));
                $cur = MenuDesign::applyLayout($cur, $a['layout']);
            }
            $in = array_intersect_key((array) ($a['design'] ?? []), MenuDesign::BASE);
            foreach (['image', 'video'] as $k) {
                // الوسائط تُحذف فقط من هنا، والرفع من صفحة التصميم
                if (array_key_exists($k, (array) ($in['cover'] ?? []))) {
                    $in['cover'][$k] = $in['cover'][$k] === null ? null : $cur['cover'][$k];
                }
            }
            if (array_key_exists('image', (array) ($in['bg'] ?? []))) {
                $in['bg']['image'] = $in['bg']['image'] === null ? null : $cur['bg']['image'];
            }
            if (array_key_exists('image', (array) ($in['logo'] ?? []))) {
                $in['logo']['image'] = $in['logo']['image'] === null ? null : $cur['logo']['image'];
            }
            // وسيلة تواصل لم تُفهم تُرفض بدل أن تُحذف بصمت (TAS-3046)
            foreach (array_intersect_key((array) ($in['contact'] ?? []), MenuDesign::CONTACTS) as $k => $v) {
                if (filled($v) && MenuDesign::clean(['contact' => [$k => $v]])['contact'][$k] === null) {
                    throw new RuntimeException(__('«:f» غير صحيح. اكتب الرقم أو اسم الحساب أو الرابط.', ['f' => __(MenuDesign::CONTACTS[$k][0])]));
                }
            }
            $merged = array_replace_recursive($cur, $in);
            // القوائم تُستبدل كاملة (لا دمج بالموضع)
            if (isset($in['features']['items'])) {
                // صورة الميزة المرفوعة تبقى مع نصها، ولا يُقبل مسار من خارج المنشأة (TAS-3123)
                $imgs = array_column($cur['features']['items'], 'image', 'text');
                $merged['features']['items'] = array_map(fn ($f) => is_array($f) ? ['image' => $imgs[$f['text'] ?? ''] ?? null] + array_diff_key($f, ['image' => 1]) : $f, (array) $in['features']['items']);
            }
            if (isset($in['order'])) {
                $merged['order'] = (array) $in['order'];
            }
            // القوائم الأخرى تُستبدل كاملة كذلك (TAS-3166): التبويبات، وعناصر الشريط العلوي، والعروض (أصناف المنشأة فقط)،
            // والشرائح (ترتيب الصور المرفوعة أو حذفها فقط، والرفع من صفحة التصميم)
            if (isset($in['tabs'])) {
                $merged['tabs'] = (array) $in['tabs'];
            }
            if (isset($in['header']['items'])) {
                $merged['header']['items'] = (array) $in['header']['items'];
            }
            foreach (['offers', 'popular'] as $blk) {
                if (isset($in[$blk]['ids'])) {
                    $merged[$blk]['ids'] = Product::where('establishment_id', $est->id)->whereIn('id', array_filter((array) $in[$blk]['ids'], 'is_numeric'))->pluck('id')
                        ->sortBy(fn ($id) => array_search($id, array_map('intval', (array) $in[$blk]['ids']), true))->values()->all();
                }
            }
            if (isset($in['slides']['items'])) {
                $have = array_column($cur['slides']['items'], 'image');
                $merged['slides']['items'] = array_values(array_filter(array_map(fn ($x) => in_array($img = is_array($x) ? ($x['image'] ?? null) : $x, $have, true) ? ['image' => $img] : null, (array) $in['slides']['items'])));
            }
            foreach (['light', 'dark'] as $m) {
                foreach ((array) ($in[$m] ?? []) as $k => $v) {
                    if ($v !== null && ! (is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v))) {
                        throw new RuntimeException(__('اللون :k يحتاج صيغة #rrggbb أو null.', ['k' => "$m.$k"]));
                    }
                }
            }
            $design = MenuDesign::clean($merged);
            $after = $branch ? ['design' => $design] : $design;
        }
        $result = $branch ? ($after['design'] ?? MenuDesign::defaults($est)) : $after;
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'design' => $this->menuDesignOut($result)];
        }
        $change = Changes::record($this->grant, 'update_menu_design', $a['summary'] ?? __('تعديل تصميم المنيو'), $type, $id, $before, $after);

        return $this->changeResult($change) + ['design' => $this->menuDesignOut($result), 'follows_default' => $branch && $after['design'] === null, 'menu_url' => ($branch ?? Branch::where('establishment_id', $est->id)->first())?->menuUrl()];
    }

    private function getBranchBrand(array $a): array
    {
        $est = $this->grant->establishment;
        $branches = isset($a['branch']) && $a['branch'] !== '' ? collect([$this->menuBranch($a['branch'])]) : Branch::where('establishment_id', $est->id)->orderBy('id')->get();

        return [
            'enabled' => BranchBrand::enabled($est),
            'branches' => $branches->map(fn (Branch $b) => $this->branchBrandOut($b->setRelation('establishment', $est)))->values()->all(),
            'settings_url' => route('branches.index'),
        ];
    }

    private function updateBranchBrand(array $a): array
    {
        $est = $this->grant->establishment;
        BranchBrand::enabled($est) || throw new RuntimeException(__('هوية الفروع غير مفعّلة لهذه المنشأة. تمنحها منصة لفين من لوحتها.'));
        $branch = $this->menuBranch((string) ($a['branch'] ?? '')) ?? throw new RuntimeException(__('حدد الفرع.'));
        $before = Changes::base($this->grant, 'branch_brand', $branch->id, fn () => ['brand' => $branch->brand]);
        $cur = BranchBrand::shape((array) ($before['brand'] ?? []));
        if (array_key_exists('color', $a) && $a['color'] !== null && ! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $a['color'])) {
            throw new RuntimeException(__('اللون يحتاج صيغة #rrggbb أو null.'));
        }
        foreach (['name', 'name_en'] as $k) {
            if (array_key_exists($k, $a) && mb_strlen((string) $a[$k]) > BranchBrand::NAME_MAX) {
                throw new RuntimeException(__(':k أطول من :n حرفًا.', ['k' => $k, 'n' => BranchBrand::NAME_MAX]));
            }
        }
        $next = array_merge($cur, array_intersect_key($a, array_flip(['on', 'name', 'name_en', 'color'])));
        foreach (['logo', 'logo_dark'] as $k) {
            // الإزالة فقط (والملف يبقى ليصلح التراجع)، والرفع من صفحة الفروع
            if (array_key_exists($k, $a) && $a[$k] === null) {
                $next[$k] = null;
            }
        }
        $after = ['brand' => BranchBrand::shape($next)];
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true] + $this->branchBrandOut((clone $branch)->forceFill(['brand' => $after['brand']])->setRelation('establishment', $est));
        }
        $change = Changes::record($this->grant, 'update_branch_brand', $a['summary'] ?? __('تعديل هوية الفرع'), 'branch_brand', $branch->id, $before, $after);

        return $this->changeResult($change) + $this->branchBrandOut($branch->fresh()->setRelation('establishment', $est));
    }

    private function branchBrandOut(Branch $b): array
    {
        $v = BranchBrand::get($b);

        return [
            'id' => $b->public_id, 'branch' => $b->name,
            'brand' => ['on' => $v['on'], 'name' => $v['name'], 'name_en' => $v['name_en'], 'color' => $v['color'],
                'logo_url' => $v['logo'] ? BranchBrand::logoUrl($b) : null, 'logo_dark_url' => $v['logo_dark'] ? BranchBrand::logoUrl($b, true) : null],
            'shown_as' => ['ar' => BranchBrand::name($b, null, 'ar'), 'en' => BranchBrand::name($b, null, 'en')],
            'menu_url' => $b->menuUrl(),
        ];
    }

    // ───────────── رابط المنيو ونطاقه (TAS-3044) ─────────────

    private function getMenuLink(array $a): array
    {
        $est = $this->grant->establishment;
        $branch = $this->menuBranch($a['branch'] ?? null);
        $branches = $branch ? collect([$branch]) : Branch::where(['establishment_id' => $est->id, 'is_active' => true])->orderBy('name')->get()
            ->filter(fn ($b) => BranchMenu::enabled($b->setRelation('establishment', $est)))->values();
        $d = $est->domains()->where('purpose', 'menu')->first();

        return [
            'branches' => $branches->map(fn (Branch $b) => $this->menuLinkOut($b->setRelation('establishment', $est)))->values()->all(),
            'domain' => $d ? ['domain' => $d->domain, 'state' => $d->state()[0], 'dns_ok' => (bool) $d->verified_at, 'ssl_ok' => (bool) $d->ssl_ok_at, 'redirect' => (bool) $d->redirect,
                'error' => $d->error ?: $d->ssl_error, 'checked_at' => $d->checked_at?->toIso8601String(),
                'steps' => array_map(fn ($s) => ['step' => $s['label'], 'done' => $s['done']], $d->steps()),
                'records' => array_values(array_filter([StoreDomain::targetCname() ? ['type' => 'CNAME', 'name' => $d->domain, 'value' => StoreDomain::targetCname()] : null]))] : null,
            'rules' => __('من :min إلى :max حرفًا: أحرف إنجليزية صغيرة وأرقام وشرطة بينها، فريد، وليس اسمًا محجوزًا.', ['min' => MenuSlug::MIN, 'max' => MenuSlug::MAX]),
            'settings_url' => route('menu-settings.index', $branch ? ['branch' => $branch->id] : []), 'domain_settings_url' => route('domains.index').'#domain-menu',
        ];
    }

    private function updateMenuLink(array $a): array
    {
        $est = $this->grant->establishment;
        $branch = $this->menuBranch((string) ($a['branch'] ?? '')) ?? throw new RuntimeException(__('حدد الفرع.'));
        $slug = ($a['slug'] ?? null) === null ? '' : MenuSlug::normalize((string) $a['slug']);
        if ($slug !== '' && ($error = MenuSlug::invalidReason($slug, $branch))) {
            throw new RuntimeException($error);
        }
        $before = Changes::base($this->grant, 'branch', $branch->id, fn () => ['menu_slug' => $branch->menu_slug]);
        $after = ['menu_slug' => $slug ?: null];
        $preview = (clone $branch)->forceFill($after)->setRelation('establishment', $est);
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true] + $this->menuLinkOut($preview);
        }
        $change = Changes::record($this->grant, 'update_menu_link', $a['summary'] ?? __('تغيير رابط المنيو'), 'branch', $branch->id, $before, $after);

        return $this->changeResult($change) + $this->menuLinkOut($change->status === 'applied' ? $branch->fresh()->setRelation('establishment', $est) : $preview);
    }

    private function menuLinkOut(Branch $b): array
    {
        return [
            'id' => $b->public_id, 'branch' => $b->name, 'slug' => $b->menu_slug, 'menu_url' => $b->menuUrl(),
            'token_url' => $b->menu_slug ? StoreDomain::route('branch.menu', $b->menu_token) : null,
            'suggested' => $b->menu_slug ? null : MenuSlug::suggest($b),
        ];
    }

    // ───────────── شارات الذيل والعلامات التجارية (TAS-2962) ─────────────

    private function getStoreMarks(array $a): array
    {
        return $this->storeMarksOut($this->store($a));
    }

    private function updateStoreMarks(array $a): array
    {
        $store = $this->store($a);
        $before = Changes::base($this->grant, 'store_marks', $store->id, fn () => StoreMarks::snapshot($store));
        $state = $before;
        $badges = collect($state['badges']);
        $find = fn (string $list, $id) => collect($state[$list])->keys()->first(fn ($k) => $list === 'brands' ? (int) $k === (int) $id : (int) $state[$list][$k]['id'] === (int) $id)
            ?? throw new RuntimeException($list === 'brands' ? __('العلامة غير موجودة. اعرضها بـ get_store_marks.') : __('الشارة غير موجودة. اعرضها بـ get_store_marks.'));
        $text = function (array $row) use ($a): array {
            foreach (['title' => 60, 'title_en' => 60, 'subtitle' => 80, 'subtitle_en' => 80] as $k => $max) {
                if (array_key_exists($k, $a)) {
                    $v = filled($a[$k]) ? trim((string) $a[$k]) : null;
                    $v !== null && mb_strlen($v) > $max && throw new RuntimeException(__(':k أطول من :n حرفًا.', ['k' => $k, 'n' => $max]));
                    $row[$k] = $v;
                }
            }
            if (array_key_exists('link', $a)) {
                $a['link'] !== null && $a['link'] !== '' && ! preg_match('#^https?://#i', (string) $a['link']) && throw new RuntimeException(__('الرابط يبدأ بـ https://'));
                $row['link'] = filled($a['link']) ? mb_substr(trim($a['link']), 0, 300) : null;
            }
            array_key_exists('visible', $a) && $row['is_visible'] = (bool) $a['visible'];

            return $row;
        };
        $image = function (?string $current) use ($a, $store): ?string {
            if (filled($a['upload'] ?? null) || filled($a['url'] ?? null) || filled($a['content_base64'] ?? null)) {
                $file = $this->incomingFile($a, McpUpload::IMAGE_EXT, self::MAX_IMAGE_KB);
                try {
                    return empty($a['dry_run']) ? StoreMarks::store($store->establishment_id, $file) : '(dry-run)';
                } finally {
                    @unlink($file->getRealPath());
                }
            }

            return ! empty($a['remove_image']) ? null : $current; // الملف القديم يبقى ليصلح التراجع
        };
        $reorder = function (string $list, $key, string $dir) use (&$state) {
            $rows = collect($state[$list])->sortBy('sort')->keys()->values();
            $i = $rows->search($key);
            $j = $i + ($dir === 'up' ? -1 : 1);
            if ($j >= 0 && $j < $rows->count()) {
                [$rows[$i], $rows[$j]] = [$rows[$j], $rows[$i]];
            }
            $rows->each(function ($k, $n) use (&$state, $list) {
                $state[$list][$k]['sort'] = $n;
            });
        };

        switch ($a['action']) {
            case 'add_badge':
                $badges->count() >= StoreBadge::MAX && throw new RuntimeException(__('الحد :n شارة لكل متجر.', ['n' => StoreBadge::MAX]));
                filled($a['title'] ?? null) || throw new RuntimeException(__('اكتب نص الشارة (title).'));
                $row = $text(['id' => max((int) StoreBadge::max('id'), (int) $badges->max('id')) + 1, 'image' => null, 'icon' => null, 'title' => '', 'title_en' => null, 'subtitle' => null, 'subtitle_en' => null, 'link' => null,
                    'sort' => (int) $badges->max('sort') + 1, 'is_visible' => true]);
                $row['image'] = $image(null);
                $state['badges'][] = $row;
                break;
            case 'update_badge':
                $k = $find('badges', $a['badge'] ?? 0);
                $state['badges'][$k] = $text($state['badges'][$k]);
                $state['badges'][$k]['image'] = $image($state['badges'][$k]['image']);
                filled($state['badges'][$k]['title']) || throw new RuntimeException(__('اكتب نص الشارة (title).'));
                break;
            case 'delete_badge':
                $k = $find('badges', $a['badge'] ?? 0);
                unset($state['badges'][$k]);
                $state['badges'] = array_values($state['badges']);
                break;
            case 'move_badge':
                $reorder('badges', $find('badges', $a['badge'] ?? 0), $a['direction'] ?? 'up');
                break;
            case 'update_brand':
                $k = $find('brands', $a['brand'] ?? 0);
                if (array_key_exists('name_en', $a)) {
                    $state['brands'][$k]['name_en'] = filled($a['name_en']) ? mb_substr(trim($a['name_en']), 0, 100) : null;
                }
                array_key_exists('in_store', $a) && $state['brands'][$k]['in_store'] = (bool) $a['in_store'];
                $state['brands'][$k]['logo'] = $image($state['brands'][$k]['logo']);
                break;
            case 'move_brand':
                $reorder('brands', $find('brands', $a['brand'] ?? 0), $a['direction'] ?? 'up');
                break;
            case 'section':
                $sec = (array) ($a['section'] ?? []);
                isset($sec['layout']) && ! isset(StoreMarks::LAYOUTS[$sec['layout']]) && throw new RuntimeException(__('layout غير معروف.'));
                isset($sec['place']) && ! isset(StoreMarks::PLACES[$sec['place']]) && throw new RuntimeException(__('place غير معروف.'));
                $cur = $store->designed()['footer']['brands'];
                $state['section'] = array_merge($cur, array_intersect_key($sec, array_flip(['on', 'title', 'title_en', 'layout', 'place'])));
                break;
        }
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'state' => $state];
        }
        $change = Changes::record($this->grant, 'update_store_marks', $a['summary'] ?? __('تعديل شارات الذيل والعلامات التجارية'), 'store_marks', $store->id, $before, $state);

        return $this->changeResult($change) + $this->storeMarksOut($store->fresh());
    }

    private function storeMarksOut(OnlineStore $store): array
    {
        return [
            'badges' => StoreMarks::badges($store, true)->map(fn (StoreBadge $b) => ['id' => $b->id, 'title' => $b->title, 'title_en' => $b->title_en, 'subtitle' => $b->subtitle, 'subtitle_en' => $b->subtitle_en,
                'link' => $b->link, 'visible' => $b->is_visible, 'image_url' => StoreMarks::url($store, $b->image)])->values()->all(),
            'brands' => StoreMarks::brands($store, true)->map(fn ($br) => ['id' => $br->id, 'name' => $br->name, 'name_en' => $br->name_en, 'logo_url' => StoreMarks::url($store, $br->logo),
                'in_store' => $br->in_store, 'has_products' => (bool) $br->has_products])->values()->all(),
            'section' => $store->designed()['footer']['brands'],
            'settings_url' => route('online-stores.design', [$store, 'tab' => 'footer']).'#store-marks',
        ];
    }

    private function getGiftingSettings(): array
    {
        $this->giftingOn();
        $est = $this->grant->establishment;

        return $this->giftingOut(Gifting::settings($est)) + [
            'card_labels' => collect(Gifting::CARDS)->map(fn ($c) => ['ar' => $c[0], 'en' => $c[1]])->all(),
            'categories' => CategoryTree::flat($est->id)->map(fn ($c) => ['id' => $c->public_id, 'path' => $c->path_label])->values()->all(),
            'settings_url' => route('gifting.settings'), 'schedule_url' => route('gifting.index'),
        ];
    }

    private function updateGiftingSettings(array $a): array
    {
        $this->giftingOn();
        $est = $this->grant->establishment;
        $before = (array) Changes::base($this->grant, 'gifting_settings', $est->id, fn () => (array) ($est->settings['gifting'] ?? []));
        $cur = Gifting::settings((clone $est)->forceFill(['settings' => array_merge($est->settings ?? [], ['gifting' => $before])]));
        $in = array_intersect_key($a, array_flip(['windows', 'lead_hours', 'days_ahead', 'closed_days', 'capacity', 'required', 'cards', 'anonymous', 'photo']));
        if (isset($a['occasions'])) {
            $cats = Category::where('establishment_id', $est->id)->pluck('id', 'public_id');
            $in['occasions'] = array_map(function ($o) use ($cats) {
                $o = (array) $o;
                if (filled($o['category'] ?? null) && ! isset($cats[$o['category']])) {
                    throw new RuntimeException(__('قسم غير موجود: :id. خذ المعرّفات من get_gifting_settings.', ['id' => $o['category']]));
                }
                $o['category_id'] = filled($o['category'] ?? null) ? $cats[$o['category']] : null;

                return $o;
            }, (array) $a['occasions']);
        }
        $merged = array_merge($cur, $in);
        $windows = Gifting::cleanWindows((array) $merged['windows']);
        if (! $windows) {
            throw new RuntimeException(__('أضف نافذة تسليم واحدة على الأقل (البداية قبل النهاية).'));
        }
        $merged['cards'] = array_values(array_intersect(array_keys(Gifting::CARDS), (array) $merged['cards'])) ?: throw new RuntimeException(__('اختر قالبًا واحدًا على الأقل لبطاقة الإهداء.'));
        $merged['lead_hours'] = max(0, min(72, (int) $merged['lead_hours']));
        $merged['days_ahead'] = max(1, min(90, (int) $merged['days_ahead']));
        $merged['capacity'] = $merged['capacity'] ? max(1, min(500, (int) $merged['capacity'])) : null;
        $merged['closed_days'] = array_values(array_filter(array_map('intval', (array) $merged['closed_days']), fn ($d) => $d >= 0 && $d <= 6));
        $after = GiftingController::store($merged, $windows);
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'gifting' => $this->giftingOut($after)];
        }
        $change = Changes::record($this->grant, 'update_gifting_settings', $a['summary'] ?? __('تعديل إعدادات الهدايا والتوصيل'), 'gifting_settings', $est->id, $before, $after);

        return $this->changeResult($change) + ['gifting' => $this->giftingOut($after)];
    }

    private function listGiftDeliveries(array $a): array
    {
        $this->giftingOn();
        $est = $this->grant->establishment;
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($a['date'] ?? '')) ? $a['date'] : now()->toDateString();
        $orders = OnlineOrder::where('establishment_id', $est->id)->whereDate('deliver_on', $date)
            ->whereNotIn('status', [...OnlineOrder::UNPAID, 'cancelled'])->orderBy('deliver_window')->orderBy('id')->get();

        return ['date' => $date, 'count' => $orders->count(), 'orders' => $orders->map(fn ($o) => [
            'number' => $o->number, 'id' => $o->public_id, 'status' => $o->status, 'window' => $o->deliver_window, 'fulfilment' => $o->fulfilment,
            'recipient' => $o->gift['name'] ?? $o->customer_name, 'recipient_phone' => $o->gift['phone'] ?? null,
            'from' => ! empty($o->gift['anonymous']) ? __('مجهول') : ($o->gift['from'] ?? null), 'gift' => (bool) $o->gift,
            'card' => $o->gift['card'] ?? null, 'occasion' => $o->gift['occasion'] ?? null, 'message' => $o->gift['message'] ?? null,
            'delivery_photo' => ! empty($o->gift['photo']), 'card_url' => $o->gift ? route('gifting.card', $o) : null,
        ])->all()];
    }

    private function getVehicleTemplate(): array
    {
        $this->vehiclesOn();
        $est = $this->grant->establishment;

        return Vehicles::settings($est) + [
            'library' => collect(Vehicles::featureLibrary($est))->map(fn ($g) => ['label' => $g['label'], 'label_en' => $g['label_en'], 'items' => collect($g['items'])->map(fn ($l) => ['label' => $l[0], 'label_en' => $l[1]])->all()])->all(),
            'photo_categories' => Vehicles::PHOTO_CATS, 'icons' => array_keys(Vehicles::ICONS), 'conditions' => Vehicles::CONDITIONS,
        ];
    }

    private function updateVehicleTemplate(array $a): array
    {
        $this->vehiclesOn();
        $est = $this->grant->establishment;
        $before = (array) Changes::base($this->grant, 'vehicle_settings', $est->id, fn () => (array) ($est->settings['vehicles'] ?? []));
        $after = $before;
        if (! empty($a['reset'])) {
            unset($after['groups']);
        } elseif (isset($a['groups'])) {
            $groups = Vehicles::cleanGroups((array) $a['groups']);
            if (! $groups) {
                throw new RuntimeException(__('أضف مجموعة واحدة على الأقل فيها حقل.'));
            }
            $after['groups'] = $groups;
        }
        if (isset($a['features'])) {
            $taken = collect(Vehicles::FEATURES)->flatMap(fn ($g) => array_keys($g[3]))->all();
            $after['features'] = collect((array) $a['features'])->filter(fn ($f) => is_array($f) && isset(Vehicles::FEATURES[$f['group'] ?? '']) && trim((string) ($f['label'] ?? '')) !== '')
                ->take(Vehicles::LIMITS['features'])->map(function ($f) use (&$taken) {
                    $key = preg_match('/^x[a-z0-9]{2,29}$/', (string) ($f['key'] ?? '')) && ! in_array($f['key'], $taken, true) ? $f['key'] : Vehicles::slug(trim($f['label']), 'x', $taken);
                    $taken[] = $key;

                    return ['key' => $key, 'group' => $f['group'], 'label' => mb_substr(trim($f['label']), 0, 60), 'label_en' => mb_substr(trim((string) ($f['label_en'] ?? '')), 0, 60)];
                })->values()->all();
        }
        if (isset($a['finance'])) {
            $f = array_merge(Vehicles::settings($est)['finance'], array_intersect_key((array) $a['finance'], array_flip(['on', 'down', 'terms', 'providers', 'dbr', 'balloon'])));
            Validator::make($f, ['on' => ['boolean'], 'down' => ['numeric', 'min:0', 'max:90'], 'terms' => ['array', 'max:10'], 'terms.*' => ['integer', 'min:6', 'max:120'],
                'providers' => ['array', 'max:10'], 'providers.*.name' => ['required', 'string', 'max:60'], 'providers.*.rate' => ['numeric', 'min:0', 'max:30'], 'providers.*.min_down' => ['nullable', 'numeric', 'min:0', 'max:90'], 'providers.*.max_term' => ['nullable', 'integer', 'min:6', 'max:120'],
                'providers.*.name_en' => ['nullable', 'string', 'max:60'], 'providers.*.perks' => ['nullable', 'array', 'max:5'], 'providers.*.perks.*' => ['string', 'max:80'], 'providers.*.perks_en' => ['nullable', 'array', 'max:5'], 'providers.*.perks_en.*' => ['string', 'max:80'],
                'dbr' => ['numeric', 'min:10', 'max:70'], 'balloon' => ['numeric', 'min:0', 'max:50']])->validate();
            $after['finance'] = ['on' => (bool) $f['on'], 'down' => (float) $f['down'], 'terms' => collect($f['terms'])->map(fn ($t) => (int) $t)->unique()->sort()->values()->all(),
                'providers' => collect($f['providers'])->map(fn ($p) => Vehicles::provider($p))->values()->all(), 'dbr' => (float) $f['dbr'], 'balloon' => (float) $f['balloon']];
        }
        if (isset($a['deposit'])) {
            $d = array_merge(Vehicles::settings($est)['deposit'], array_intersect_key((array) $a['deposit'], array_flip(['on', 'type', 'value', 'hold_days', 'refund', 'policy'])));
            Validator::make($d, ['on' => ['boolean'], 'type' => ['in:amount,percent'], 'value' => ['numeric', 'min:0', $d['type'] === 'percent' ? 'max:100' : 'max:1000000'], 'hold_days' => ['integer', 'min:1', 'max:60'],
                'refund' => ['in:'.implode(',', array_keys(Vehicles::REFUND))], 'policy' => ['nullable', 'string', 'max:500']])->validate();
            $after['deposit'] = ['on' => (bool) $d['on'], 'type' => $d['type'], 'value' => (float) $d['value'], 'hold_days' => (int) $d['hold_days'], 'refund' => $d['refund'], 'policy' => trim((string) $d['policy'])];
        }
        if (array_key_exists('test_drive', $a)) {
            $after['test_drive'] = (bool) $a['test_drive'];
        }
        $change = Changes::record($this->grant, 'update_vehicle_template', $a['summary'] ?? __('تعديل قالب السيارات والتمويل'), 'vehicle_settings', $est->id, $before, $after);

        return $this->changeResult($change);
    }

    private function vehicleCar(array $a): Product
    {
        $this->vehiclesOn();
        $p = $this->product($a['product'] ?? null);
        if ($p->parent_id) {
            throw new RuntimeException(__('أرسل معرّف السيارة نفسها (القالب) لا أحد متغيراتها.'));
        }

        return $p;
    }

    private function getVehicle(array $a): array
    {
        $car = $this->vehicleCar($a);
        $car->load('variants');
        $d = Vehicles::data($car);
        $store = OnlineStore::where('establishment_id', $car->establishment_id)->orderBy('id')->first();

        return ['id' => $car->public_id, 'name' => $car->name, 'is_vehicle' => Vehicles::isVehicle($car), 'condition' => $d['condition'], 'values' => $d['values'], 'features' => $d['features'],
            'photos' => Vehicles::photos($car),
            'trims' => Vehicles::trims($car)->map(fn ($t) => ['trim' => $t['label'], 'colors' => $t['colors'], 'price' => $t['price'], 'values' => $t['values'], 'features' => $t['features']])->values()->all(),
            'inspection' => ($ins = Vehicles::inspection($car)) + ['score' => Vehicles::inspectionScore($ins)],
            'inspection_keys' => ['items' => collect(Vehicles::INSPECTION)->map(fn ($s) => ['label' => $s[0], 'items' => array_map(fn ($i) => $i[0], $s[2])])->all(),
                'panels' => array_map(fn ($p) => $p[0], Vehicles::PANELS)],
            'url' => $store ? StoreDomain::route('store.product', [$store->slug, $car->public_id]) : null];
    }

    private function saveVehicle(array $a): array
    {
        $car = $this->vehicleCar($a);
        $car->load('variants');
        $est = $this->grant->establishment;
        $live = fn () => ['head' => $car->vehicle, 'variants' => $car->variants->mapWithKeys(fn ($v) => [$v->id => $v->vehicle])->all()];
        $before = (array) Changes::base($this->grant, 'vehicle', $car->id, $live);
        if (! empty($a['remove'])) {
            $after = ['head' => null, 'variants' => array_map(fn () => null, (array) ($before['variants'] ?? []))];
        } else {
            $head = (array) ($before['head'] ?? []);
            if (isset($a['condition'])) {
                $head['condition'] = in_array($a['condition'], ['new', 'used'], true) ? $a['condition'] : throw new RuntimeException(__('الحالة new أو used.'));
            }
            $head['condition'] ??= 'new';
            if (isset($a['values'])) {
                $head['values'] = $this->mergeVehicleValues($est, (array) ($head['values'] ?? []), (array) $a['values'], false);
            }
            $lib = collect(Vehicles::featureLibrary($est))->flatMap(fn ($g) => array_keys($g['items']))->all();
            if (isset($a['features'])) {
                $unknown = array_diff((array) $a['features'], $lib);
                if ($unknown) {
                    throw new RuntimeException(__('مزايا غير موجودة في المكتبة: :keys', ['keys' => implode('، ', $unknown)]));
                }
                $head['features'] = array_values(array_unique((array) $a['features']));
            }
            if (isset($a['photos'])) {
                $files = array_column(Vehicles::photos($car), 'file');
                $photos = (array) ($head['photos'] ?? []);
                foreach ((array) $a['photos'] as $file => $cat) {
                    if (! in_array($file, $files, true) || ! isset(Vehicles::PHOTO_CATS[$cat])) {
                        throw new RuntimeException(__('صورة أو تصنيف غير صحيح: :f', ['f' => $file.' → '.$cat]));
                    }
                    if ($cat === 'ext') {
                        unset($photos[$file]);
                    } else {
                        $photos[$file] = $cat;
                    }
                }
                $head['photos'] = $photos;
            }
            if (isset($a['inspection'])) {
                $head['inspection'] = $this->mergeInspection($car, (array) ($head['inspection'] ?? []), (array) $a['inspection']);
            }
            $variants = (array) ($before['variants'] ?? []);
            $trims = Vehicles::trims($car);
            foreach ((array) ($a['trims'] ?? []) as $t) {
                $trim = $trims->first(fn ($x) => $x['label'] === ($t['trim'] ?? null)) ?? throw new RuntimeException(__('فئة غير موجودة: :t. الفئات: :all', ['t' => $t['trim'] ?? '', 'all' => $trims->pluck('label')->join('، ')]));
                foreach ($trim['ids'] as $vid) {
                    $v = (array) ($variants[$vid] ?? []);
                    if (isset($t['values'])) {
                        $v['values'] = $this->mergeVehicleValues($est, (array) ($v['values'] ?? []), (array) $t['values'], true);
                    }
                    if (array_key_exists('features', $t)) {
                        if ($t['features'] === null) {
                            unset($v['features']);
                        } else {
                            $unknown = array_diff((array) $t['features'], $lib);
                            if ($unknown) {
                                throw new RuntimeException(__('مزايا غير موجودة في المكتبة: :keys', ['keys' => implode('، ', $unknown)]));
                            }
                            $v['features'] = array_values(array_unique((array) $t['features']));
                        }
                    }
                    $variants[$vid] = $v ?: null;
                }
            }
            $after = ['head' => $head, 'variants' => $variants];
        }
        $change = Changes::record($this->grant, 'save_vehicle', $a['summary'] ?? __('بيانات السيارة «:name»', ['name' => $car->name]), 'vehicle', $car->id, $before, $after);

        return $this->changeResult($change) + (! empty($a['remove']) || $change->status === 'pending' ? [] : ['vehicle' => $this->getVehicle(['product' => $car->public_id])]);
    }

    /** دمج الفحص: البنود والأجزاء المرسلة فقط (null يمسح)، والمفتاح أو الحالة المجهولة خطأ يعود للمساعد */
    private function mergeInspection(Product $car, array $cur, array $in): array
    {
        $cur = Vehicles::cleanInspection($cur, array_column(Vehicles::photos($car), 'file'));
        $items = collect(Vehicles::INSPECTION)->flatMap(fn ($s) => array_keys($s[2]))->all();
        foreach (['items' => [$items, Vehicles::ITEM_STATES], 'body' => [array_keys(Vehicles::PANELS), Vehicles::PANEL_STATES]] as $part => [$keys, $states]) {
            foreach ((array) ($in[$part] ?? []) as $k => $row) {
                if (! in_array($k, $keys, true)) {
                    throw new RuntimeException(__('مفتاح فحص غير معروف: :k', ['k' => $k]));
                }
                if ($row === null) {
                    unset($cur[$part][$k]);

                    continue;
                }
                $row = is_array($row) ? $row : ['s' => $row];
                if (! isset($states[$row['s'] ?? null])) {
                    throw new RuntimeException(__('حالة غير صحيحة لـ :k: المتاح :all', ['k' => $k, 'all' => implode('|', array_keys($states))]));
                }
                if ($part === 'body' && filled($row['p'] ?? null) && ! in_array($row['p'], array_column(Vehicles::photos($car), 'file'), true)) {
                    throw new RuntimeException(__('صورة غير موجودة في صور السيارة: :f', ['f' => $row['p']]));
                }
                $cur[$part][$k] = $row;
            }
        }
        foreach (['on', 'date', 'by', 'note'] as $k) {
            if (array_key_exists($k, $in)) {
                $cur[$k] = $in[$k];
            }
        }
        if (filled($cur['date'] ?? null) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $cur['date'])) {
            throw new RuntimeException(__('تاريخ الفحص بصيغة YYYY-MM-DD.'));
        }

        return Vehicles::cleanInspection($cur, array_column(Vehicles::photos($car), 'file'));
    }

    private function getVehiclePriceSheet(array $a): array
    {
        $car = $this->vehicleCar($a);
        $car->load(['brand:id,name', 'variants' => fn ($q) => $q->orderBy('id')]);
        $variant = ! empty($a['variant']) ? ($car->variants->firstWhere('public_id', (string) $a['variant']) ?? throw new RuntimeException(__('المتغير غير موجود في هذه السيارة.'))) : null;
        $lang = in_array($a['lang'] ?? null, ['ar', 'en'], true) ? $a['lang'] : app()->getLocale();
        $was = app()->getLocale();
        app()->setLocale($lang);
        try {
            $s = Vehicles::priceSheet($this->grant->establishment, $car, $variant, isset($a['off']) ? (bool) $a['off'] : null);
        } finally {
            app()->setLocale($was);
        }

        return ['url' => route('vehicles.price-sheet', array_filter(['product' => $car->public_id, 'v' => $variant?->public_id, 'lang' => $lang, 'off' => isset($a['off']) ? (int) (bool) $a['off'] : null], fn ($x) => $x !== null)),
            'name' => $s['name'], 'variant' => $s['variant'], 'price' => $s['net'], 'price_with_vat' => $s['total'], 'vat_rate' => $s['vat_rate'],
            'status' => $s['status'], 'store_url' => $s['url']];
    }

    private function getVehicleStock(array $a): array
    {
        $car = $this->vehicleCar($a);
        $car->load('variants');
        $labels = $car->variants->mapWithKeys(fn ($v) => [$v->id => $v->label()])->all() + [$car->id => $car->label()];
        $branches = Vehicles::branches($this->grant->establishment)->pluck('name', 'id')->all();
        $orders = OnlineOrder::whereIn('id', array_filter(array_column($units = Vehicles::units($car), 'order')))->pluck('number', 'id')->all();

        return [
            'tracked' => (bool) $car->track_serials,
            'units' => array_map(fn ($u) => ['serial' => $u['serial'], 'variant' => $labels[$u['variant']] ?? null, 'branch' => $branches[$u['branch']] ?? null, 'state' => $u['state'],
                'until' => $u['until'], 'order' => $u['order'] ? ($orders[$u['order']] ?? null) : null, 'days' => $u['days']], $units),
            'availability' => collect(Vehicles::availability($car))->map(fn ($per, $vid) => ['variant' => $labels[$vid] ?? null,
                'branches' => collect($per)->map(fn ($x, $bid) => ['branch' => $branches[$bid] ?? null, 'available' => (int) ($x['a'] ?? 0), 'transit' => (int) ($x['t'] ?? 0)])->values()->all()])->values()->all(),
        ];
    }

    private function listVehicleLeads(array $a): array
    {
        $this->vehiclesOn();
        $status = $a['status'] ?? 'open';
        $page = VehicleLead::with(['product:id,public_id,name', 'variant', 'branch:id,name'])->where('establishment_id', $this->grant->establishment_id)
            ->when(isset($a['kind']), fn ($q) => $q->where('kind', $a['kind']))
            ->when($status === 'open', fn ($q) => $q->whereIn('status', VehicleLead::OPEN))
            ->when(isset(VehicleLead::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(30, ['*'], 'page', max(1, (int) ($a['page'] ?? 1)));

        return ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'leads' => $page->getCollection()->map(fn (VehicleLead $l) => [
            'id' => $l->public_id, 'kind' => $l->kind, 'status' => $l->status, 'name' => $l->name, 'phone' => $l->phone,
            'car' => $l->product?->name, 'variant' => $l->variant?->label(), 'branch' => $l->branch?->name,
            'preferred_on' => $l->preferred_on?->toDateString(), 'preferred_time' => $l->preferred_time, 'details' => $l->details, 'note' => $l->note, 'staff_note' => $l->staff_note,
            'created_at' => $l->created_at?->toIso8601String(),
        ])->all()];
    }

    private function updateVehicleLead(array $a): array
    {
        $this->vehiclesOn();
        $lead = VehicleLead::where('establishment_id', $this->grant->establishment_id)->where('public_id', (string) ($a['lead'] ?? ''))->first()
            ?? throw new RuntimeException(__('طلب غير موجود.'));
        $data = [];
        if (isset($a['status'])) {
            $data['status'] = isset(VehicleLead::STATUSES[$a['status']]) ? $a['status'] : throw new RuntimeException(__('حالة غير صحيحة.'));
        }
        if (array_key_exists('staff_note', $a)) {
            $data['staff_note'] = filled($a['staff_note']) ? mb_substr(trim((string) $a['staff_note']), 0, 500) : null;
        }
        if (filled($a['preferred_on'] ?? null)) {
            $data['preferred_on'] = $lead->kind === 'test_drive' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $a['preferred_on']) ? $a['preferred_on'] : throw new RuntimeException(__('موعد التجربة بصيغة YYYY-MM-DD ولطلبات تجربة القيادة فقط.'));
        }
        $lead->update($data);
        Changes::log($this->grant, 'update_vehicle_lead', __(':kind من :name: :status', ['kind' => $lead->kindLabel(), 'name' => $lead->name, 'status' => $lead->statusLabel()]), $lead->id, 'vehicle_lead');

        return ['id' => $lead->public_id, 'status' => $lead->status, 'staff_note' => $lead->staff_note, 'preferred_on' => $lead->preferred_on?->toDateString()];
    }

    /** دمج القيم: null يمسح، والباقي يُنظَّف بنوع الحقل، والمفتاح المجهول أو القيمة غير الصالحة خطأ يعود للمساعد */
    private function mergeVehicleValues($est, array $current, array $in, bool $trimOnly): array
    {
        $fields = Vehicles::fields($est);
        foreach ($in as $k => $v) {
            if (! isset($fields[$k]) || ($trimOnly && ! $fields[$k]['trim'])) {
                throw new RuntimeException($trimOnly ? __('الحقل «:k» ليس «حسب الفئة»، فيُكتب في values العامة.', ['k' => $k]) : __('حقل غير موجود في القالب: :k', ['k' => $k]));
            }
            if ($v === null) {
                unset($current[$k]);

                continue;
            }
            $clean = Vehicles::cleanValues($est, [$k => $v], $trimOnly);
            if (! array_key_exists($k, $clean)) {
                throw new RuntimeException(__('قيمة غير صالحة للحقل «:k»: :v', ['k' => $k, 'v' => is_scalar($v) ? (string) $v : json_encode($v)]));
            }
            $current[$k] = $clean[$k];
        }

        return $current;
    }

    // ───────────── مساعدات ─────────────

    private function changeResult(McpChange $c): array
    {
        return ['change_id' => $c->public_id, 'status' => $c->status,
            'message' => $c->status === 'pending' ? __('حُفظ التعديل بانتظار موافقة التاجر من الإعدادات ← المساعدات الذكية، ولن يظهر للعملاء قبلها.') : __('نُشر التعديل، ويمكن التراجع عنه بـ undo_change.'),
            'preview_url' => Changes::previewUrl($c)];
    }

    private function store(array $a): OnlineStore
    {
        $q = OnlineStore::with('establishment', 'branch')->where('establishment_id', $this->grant->establishment_id);
        if (filled($a['store'] ?? null)) {
            return (clone $q)->where(fn ($w) => $w->where('public_id', $a['store'])->orWhere('slug', $a['store']))->first() ?? throw new RuntimeException(__('المتجر غير موجود.'));
        }
        $all = $q->limit(2)->get();

        return $all->count() === 1 ? $all->first() : throw new RuntimeException($all->isEmpty() ? __('لا يوجد متجر إلكتروني لهذه المنشأة.') : __('للمنشأة أكثر من متجر: حدّد store من list_stores.'));
    }

    private function device(array $a): ?string
    {
        $d = $a['device'] ?? 'general';

        return isset(OnlineStore::DESIGN_DEVICES[$d]) ? $d : null;
    }

    private function category(mixed $id): Category
    {
        return Category::where('establishment_id', $this->grant->establishment_id)->where('public_id', (string) $id)->first() ?? throw new RuntimeException(__('التصنيف غير موجود: :id', ['id' => $id]));
    }

    private function product(mixed $id): Product
    {
        return Product::withTemplates()->where('establishment_id', $this->grant->establishment_id)->where('public_id', (string) $id)->first() ?? throw new RuntimeException(__('المنتج غير موجود: :id', ['id' => $id]));
    }

    private function productRow(Product $p): array
    {
        return ['id' => $p->public_id, 'sku' => $p->sku, 'name' => $p->name, 'name_en' => $p->name_en, 'type' => $p->type, 'price' => (float) $p->price,
            'category' => $p->category ? ['id' => $p->category->public_id, 'name' => $p->category->name] : null, 'active' => (bool) $p->is_active, 'sellable' => (bool) $p->is_sellable];
    }

    private function validate(array $a, array $rules): array
    {
        return Validator::make($a, $rules)->validate();
    }

    private function nextSku(): string
    {
        // المحذوف (SoftDeletes) يحتفظ برمزه، والقيد الفريد يشمله
        $all = fn () => Product::withTemplates()->withTrashed()->where('establishment_id', $this->grant->establishment_id);
        $n = $all()->count() + 1;
        do {
            $sku = 'P'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT);
        } while ($all()->where('sku', $sku)->exists());

        return $sku;
    }
}
