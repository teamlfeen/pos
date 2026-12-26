<?php

namespace App\Mcp;

use App\Http\Controllers\ReportController;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OnlineStoreZone;
use App\Models\Party;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Role;
use App\Reports\ReportContext;
use App\Services\Alternatives;
use App\Services\BelowCost;
use App\Services\CategoryTree;
use App\Services\Loyalty;
use App\Services\Promotions;
use App\Services\Reservations;
use App\Support\Addons;
use App\Support\CustomTheme;
use App\Support\DateRange;
use App\Support\SalesPolicy;
use App\Wallet\CardDesign;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * أدوات الأقسام التي أكملت تحكم المساعد في المنشأة (TAS-2967): التقارير، والأسعار، والمخزون، والعروض والكوبونات،
 * والعملاء والولاء، والفروع والصناديق ونقطة البيع، والموظفون والأدوار، والإعدادات العامة، ومناطق التوصيل.
 * كل كتابة تمر بـ Changes (معاينة dry_run، وموافقة إن طلبها القسم، وتراجع)، وكل رد يُحجب منه المقفل في Tools::call.
 */
trait BusinessTools
{
    public static function businessDefinitions(): array
    {
        $id = fn ($d) => ['type' => 'string', 'description' => $d];
        $dry = ['type' => 'boolean', 'description' => 'true = يعيد النتيجة دون حفظ'];
        $summary = ['type' => 'string', 'description' => 'وصف قصير للتعديل يراه المالك'];

        return [
            // لوحة التحكم والتقارير
            'list_reports' => ['dashboard.read', true, 'قائمة التقارير المتاحة (key والعنوان والمجموعة والوصف والفلاتر). تقارير العملاء تظهر فقط حين يفتح المالك قفل «بيانات العملاء».', [], []],
            'run_report' => ['dashboard.read', true, 'يشغّل تقريرًا بمفتاحه من list_reports لفترة (from وto بصيغة YYYY-MM-DD، والافتراضي هذا الشهر) وفرع اختياري: الأعمدة والصفوف (حتى limit، الافتراضي 100 والحد 500) والإجماليات.',
                ['report' => $id('مفتاح التقرير'), 'from' => ['type' => 'string'], 'to' => ['type' => 'string'], 'branch' => $id('معرّف الفرع'), 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500]], ['report']],
            // الأسعار
            'update_prices' => ['catalog.write', false, 'يغيّر أسعار البيع: items [{product, price}] لأسعار محددة، أو category مع percent (موجب يرفع وسالب يخفض) وround (0.05|0.25|0.5|1|null) لكل منتجات التصنيف وفروعه. السعر يشمل الضريبة إن كانت أسعار المنشأة شاملة. dry_run=true يعرض القديم والجديد دون حفظ.',
                ['items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['product' => ['type' => 'string'], 'price' => ['type' => 'number', 'minimum' => 0]]]],
                    'category' => $id('معرّف التصنيف'), 'percent' => ['type' => 'number', 'minimum' => -90, 'maximum' => 500], 'round' => ['type' => ['number', 'null']], 'dry_run' => $dry, 'summary' => $summary], []],
            // المخزون
            'get_stock' => ['inventory.read', true, 'أرصدة المخزون لكل منتج في كل موقع (الكمية، والمحجوز للأوامر، والمتاح، وحد إعادة الطلب). product أو location للتصفية، وlow=true للنواقص فقط (الكمية عند حد إعادة الطلب أو أقل). 100 في الصفحة.',
                ['product' => $id('معرّف المنتج'), 'location' => $id('معرّف الموقع'), 'low' => ['type' => 'boolean'], 'page' => ['type' => 'integer', 'minimum' => 1]], []],
            'set_reorder_levels' => ['inventory.write', false, 'يضبط حد إعادة الطلب لمنتج في موقع: items [{product, location, reorder_level}] (null أو 0 يلغي التنبيه). الكميات نفسها تُضبط بالجرد (adjust_stock) وتتغير بالحركات. dry_run متاح.',
                ['items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['product' => ['type' => 'string'], 'location' => ['type' => 'string'], 'reorder_level' => ['type' => ['number', 'null'], 'minimum' => 0]]]], 'dry_run' => $dry, 'summary' => $summary], ['items']],
            // البدائل والصيدلية (TAS-2980)
            'get_alternatives' => ['inventory.read', true, 'بدائل منتج متوفرة: ما حدده التاجر (بديل ومشابه ويُشترى معه)، والبديل الجنيس (دواء بالمادة الفعالة والتركيز نفسيهما)، والمقترح من التصنيف نفسه بسعر قريب. المتوفر أولًا ثم الأرخص، ومعها بيانات الدواء وهل يُصرف بوصفة. أو ingredient للبحث بالمادة الفعالة في الصيدلية.',
                ['product' => $id('معرّف المنتج'), 'ingredient' => ['type' => 'string', 'description' => 'المادة الفعالة (حرفان على الأقل)'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20]], []],
            'set_alternatives' => ['catalog.write', false, 'يحدد بدائل منتج: items [{product, kind}] حيث kind = alternative (بديل) أو similar (مشابه) أو complement (يُشترى معه). يستبدل القائمة كلها، والبديل والمشابه يظهران في الاتجاهين. dry_run متاح.',
                ['product' => $id('معرّف المنتج'), 'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['product' => ['type' => 'string'], 'kind' => ['type' => 'string', 'enum' => ['alternative', 'similar', 'complement']]]]], 'dry_run' => $dry], ['product', 'items']],
            // العروض والكوبونات
            'list_promotions' => ['promotions.read', true, 'العروض الترويجية وأكواد الخصم: النوع والقيمة والنطاق والفروع والأيام والساعات والمدة، والحالة (active|scheduled|expired|exhausted|paused)، والكود وعدد الاستخدامات.',
                ['state' => ['type' => 'string', 'enum' => ['active', 'scheduled', 'expired', 'exhausted', 'paused']], 'coupons' => ['type' => 'boolean', 'description' => 'true = أكواد الخصم فقط']], []],
            'save_promotion' => ['promotions.write', false, 'ينشئ عرضًا أو كود خصم أو يعدّله (promotion للتعديل، والمرسل فقط يتغير). type: '.implode('|', array_keys(Promotion::TYPES)).' (percent نسبة، amount مبلغ من السطر، fixed_price سعر ثابت، bxgy اشترِ buy_qty واحصل على get_qty بخصم get_percent، qty_tiers خصم بالكمية بشرائح tiers [{min, percent}] أو بسعر إجمالي [{min, price}]). scope: '.implode('|', array_keys(Promotion::SCOPES)).' مع products أو categories. code يجعله كود خصم (حروف إنجليزية كبيرة وأرقام و_-)، وnull يجعله تلقائيًا. branches وweekdays (0 = الأحد) فارغة = الكل. starts_at وends_at بصيغة YYYY-MM-DD HH:MM. is_active=false يوقفه. dry_run متاح.',
                ['promotion' => $id('معرّف العرض للتعديل'), 'name' => ['type' => 'string'], 'type' => ['type' => 'string', 'enum' => array_keys(Promotion::TYPES)], 'value' => ['type' => 'number', 'minimum' => 0],
                    'buy_qty' => ['type' => 'integer'], 'get_qty' => ['type' => 'integer'], 'get_percent' => ['type' => 'number'], 'min_qty' => ['type' => 'number'],
                    'tiers' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['min' => ['type' => 'number'], 'percent' => ['type' => 'number'], 'price' => ['type' => 'number', 'description' => 'سعر إجمالي للشريحة بدل النسبة: {min: 2, price: 159} = حبتان بـ 159']]]],
                    'scope' => ['type' => 'string', 'enum' => array_keys(Promotion::SCOPES)], 'products' => ['type' => 'array', 'items' => ['type' => 'string']], 'categories' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'branches' => ['type' => 'array', 'items' => ['type' => 'string']], 'weekdays' => ['type' => 'array', 'items' => ['type' => 'integer']], 'time_from' => ['type' => ['string', 'null']], 'time_to' => ['type' => ['string', 'null']],
                    'code' => ['type' => ['string', 'null']], 'max_uses' => ['type' => ['integer', 'null']], 'starts_at' => ['type' => ['string', 'null']], 'ends_at' => ['type' => ['string', 'null']], 'is_active' => ['type' => 'boolean'],
                    'dry_run' => $dry, 'summary' => $summary], []],
            // العملاء والولاء
            'list_customers' => ['customers.read', true, 'العملاء (رمز العميل، ونقاطه، ورصيده، ومجموعته، وإجمالي مشترياته وآخرها)، 50 في الصفحة. الاسم والجوال والبريد يظهران فقط حين يفتح المالك قفل «بيانات العملاء»، وإلا فالبحث برمز العميل.',
                ['search' => ['type' => 'string'], 'page' => ['type' => 'integer', 'minimum' => 1]], []],
            'get_customer' => ['customers.read', true, 'بيانات عميل برمزه أو معرّفه: النقاط والرصيد والمجموعة وقائمة الأسعار وآخر 10 فواتير.', ['customer' => $id('رمز العميل أو معرّفه')], ['customer']],
            'get_loyalty_settings' => ['customers.read', true, 'إعدادات برنامج الولاء: enabled، وearn_rate (نقاط لكل ريال)، وpoint_value (قيمة النقطة بالريال)، وmin_redeem، وmax_redeem_pct، وexpiry_months، وbirthday_points، والفئات tiers.', [], []],
            'update_loyalty_settings' => ['customers.write', false, 'يعدّل إعدادات الولاء (المرسل فقط): enabled، وearn_rate 0–100، وpoint_value أكبر من 0 حتى 100، وmin_redeem، وmax_redeem_pct 1–100، وexpiry_months 0–120 (0 = لا تنتهي)، وbirthday_points. dry_run متاح.',
                ['enabled' => ['type' => 'boolean'], 'earn_rate' => ['type' => 'number'], 'point_value' => ['type' => 'number'], 'min_redeem' => ['type' => 'integer'], 'max_redeem_pct' => ['type' => 'number'],
                    'expiry_months' => ['type' => 'integer'], 'birthday_points' => ['type' => 'integer'], 'dry_run' => $dry, 'summary' => $summary], []],
            // بطاقات الخصم (TAS-2984)
            'get_discount_network' => ['promotions.read', true, 'شبكة بطاقات الخصم: إعداداتها ورابط الدليل العام، والفئات، وخطط العضوية (السعر والمدة وعدد البطاقات والسارية منها)، والشركاء بفئاتهم وفروعهم (المدينة والإحداثيات) ومزاياهم (type percent|amount|offer، وvalue، وscope all|category|item، والحد الأدنى والسقف وعدد المرات والمدة) وعدد استخداماتهم. category معرّف فئة للتصفية.',
                ['category' => $id('معرّف الفئة')], []],
            'check_discount_card' => ['promotions.read', true, 'حالة بطاقة خصم برقمها (16 خانة): state active|upcoming|expired|cancelled، والخطة، والمدة، ومرات الاستخدام، والتوفير، وآخر 10 استخدامات (الشريك والفاتورة والخصم). اسم الحامل وجواله محجوبان حتى يُفتح قفل «بيانات العملاء».',
                ['number' => ['type' => 'string']], ['number']],
            'get_discount_cards_report' => ['dashboard.read', true, 'تقرير بطاقات الخصم لفترة (from وto بصيغة YYYY-MM-DD، والافتراضي هذا الشهر): المباعة والإيراد، والسارية والتي تنتهي خلال 30 يومًا، ومرات الاستخدام وقيمة الفواتير والتوفير، وحسب الخطة والشريك والشهر.',
                ['from' => ['type' => 'string'], 'to' => ['type' => 'string']], []],
            'get_loyalty_card_design' => ['customers.read', true, 'تصميم بطاقة العميل في Apple Wallet وGoogle Wallet وصفحتها العامة (TAS-2966): design بكل مفاتيحه، وoptions بالقيم المسموحة، وcolors الألوان الفعلية، وsettings_url. fields الحقول الظاهرة بترتيبها، وplaces مكان كل حقل، وlabels تسمياته {ar, en}.', [], []],
            'update_loyalty_card_design' => ['customers.write', false, 'يعدّل تصميم بطاقة العميل (المرسل فقط يُدمج فوق الحالي) بالمفاتيح التي تعيدها get_loyalty_card_design: template، وbg وfg وlabel وtitle_color وbg2 بصيغة #rrggbb (الألوان المخصصة تعمل مع template=custom)، وbg_style، وstrip، وstrip_text، وlogo_place، وlogo_size، وbrand، وbrand_text، وfont، وfields (بالترتيب)، وplaces {field: place}، وlabels {field: {ar, en}}، وbarcode، وbarcode_text، وbarcode_custom، وcontacts {website, phone, whatsapp, email, instagram, x, tiktok, snapchat, address}، وtitle، وfooter، وstamp (شكل الختم، وimage لصورة التاجر)، وlogo_plate (false = الشعار بلا لوحة بيضاء). الصور (logo وstrip_image وbg_image وstamp_on وstamp_off) تُحذف فقط بـ null، والرفع من صفحة التصميم. يصل التعديل إلى البطاقات المضافة إلى المحافظ تلقائيًا. dry_run متاح.',
                ['design' => ['type' => 'object'], 'dry_run' => $dry, 'summary' => $summary], ['design']],
            // الفروع والصناديق ونقطة البيع
            'list_branches' => ['branches.read', true, 'الفروع (الرمز والاسم والهاتف والعنوان والنوع والحالة) ومواقعها وصناديقها (الرمز والاسم ونوع الشاشة والطابعة والطباعة التلقائية والحالة).', [], []],
            'update_branch' => ['branches.write', false, 'يعدّل فرعًا (المرسل فقط): name، وphone، وmap_url، وaddress {city, district, street, building_number, additional_number, postal_code, short_address}. dry_run متاح.',
                ['branch' => $id('معرّف الفرع'), 'name' => ['type' => 'string'], 'phone' => ['type' => ['string', 'null']], 'map_url' => ['type' => ['string', 'null']], 'address' => ['type' => 'object'], 'dry_run' => $dry, 'summary' => $summary], ['branch']],
            'update_register' => ['branches.write', false, 'يعدّل صندوقًا (المرسل فقط): name، وpos_mode (keys|touch)، وprinter_type (thermal58|thermal80|a4)، وauto_print. dry_run متاح.',
                ['register' => $id('معرّف الصندوق'), 'name' => ['type' => 'string'], 'pos_mode' => ['type' => 'string', 'enum' => ['keys', 'touch']], 'printer_type' => ['type' => 'string', 'enum' => ['thermal58', 'thermal80', 'a4']],
                    'auto_print' => ['type' => 'boolean'], 'dry_run' => $dry, 'summary' => $summary], ['register']],
            'get_pos_settings' => ['branches.read', true, 'إعدادات البيع ونقطة البيع: policies (discount_cap حد الخصم، وreturns المرتجع والاستبدال، وrounding، وpos البيع الآجل والتقسيط وتنبيه اختيار العميل)، وallow_negative_stock، وbelow_cost (allow يسمح، وwarn ينبّه الكاشير قبل الإصدار، وblock يمنع إلا بموافقة مدير؛ المقارنة بالسعر بعد الخصم بدون الضريبة، والمساوي للتكلفة مسموح)، ونصوص الفاتورة invoice {closing, footer, terms}.', [], []],
            'update_pos_settings' => ['branches.write', false, 'يعدّل إعدادات البيع (المرسل فقط يُدمج) بالشكل الذي تعيده get_pos_settings: discount_cap (0–100 أو null)، وreturns {enabled, days, exchange_days, conditions, print}، وrounding {fraction}، وpos {credit, bnpl, customer_prompt: '.implode('|', array_keys(SalesPolicy::CUSTOMER_PROMPTS)).', customer_prompt_min}، وallow_negative_stock، وbelow_cost (allow|warn|block)، وinvoice {closing, footer, terms[]}. dry_run متاح.',
                ['discount_cap' => ['type' => ['number', 'null']], 'returns' => ['type' => 'object'], 'rounding' => ['type' => 'object'], 'pos' => ['type' => 'object'], 'allow_negative_stock' => ['type' => 'boolean'],
                    'below_cost' => ['type' => 'string', 'enum' => array_keys(BelowCost::MODES)], 'block_below_cost' => ['type' => 'boolean', 'description' => 'قديم: true = below_cost block'], 'invoice' => ['type' => 'object'], 'dry_run' => $dry, 'summary' => $summary], []],
            // الموظفون والأدوار
            'list_staff' => ['staff.read', true, 'الموظفون: الرمز والاسم والمسمى والفرع والقسم والحالة ودوره في النظام إن كان له دخول. الهوية والراتب والآيبان لا تظهر.', ['search' => ['type' => 'string'], 'status' => ['type' => 'string']], []],
            'list_roles' => ['staff.read', true, 'الأدوار وصلاحياتها (المفاتيح وأسماؤها) وحد الخصم وعدد المستخدمين، وكل مفاتيح الصلاحيات المتاحة مجمعة.', [], []],
            'save_role' => ['staff.write', false, 'ينشئ دورًا أو يعدّله (role للتعديل): name، وpermissions القائمة الكاملة لمفاتيح الصلاحيات من list_roles، وmax_discount_percent 0–100. أدوار النظام لا تُعدَّل، وصلاحية الإعدادات لا يمنحها المساعد. dry_run متاح.',
                ['role' => $id('معرّف الدور للتعديل'), 'name' => ['type' => 'string'], 'permissions' => ['type' => 'array', 'items' => ['type' => 'string']], 'max_discount_percent' => ['type' => ['number', 'null']], 'dry_run' => $dry, 'summary' => $summary], []],
            // الإعدادات العامة
            'get_business_settings' => ['settings.read', true, 'بيانات المنشأة: الاسم بالعربية والإنجليزية، والاسم التجاري، والعنوان الوطني، والعملة والضريبة، والرقم الضريبي والرقم الموحد (محجوبان ما دام قفلهما مغلقًا)، والشعار.', [], []],
            'update_business_settings' => ['settings.write', false, 'يعدّل بيانات المنشأة (المرسل فقط): name، وname_en، وbrand_name، وbrand_name_en، وaddress {city, district, street, building_number, additional_number, postal_code, short_address}، وvat_number وcr_number (فقط إن فتح المالك قفل الأرقام الرسمية). dry_run متاح.',
                ['name' => ['type' => 'string'], 'name_en' => ['type' => ['string', 'null']], 'brand_name' => ['type' => ['string', 'null']], 'brand_name_en' => ['type' => ['string', 'null']], 'address' => ['type' => 'object'],
                    'vat_number' => ['type' => ['string', 'null']], 'cr_number' => ['type' => ['string', 'null']], 'dry_run' => $dry, 'summary' => $summary], []],
            // التوصيل في المتجر الإلكتروني
            'list_shipping_zones' => ['store.read', true, 'مناطق التوصيل في المتجر: الاسم والأحياء أو المدن، والرسوم، والحد الأدنى، والتوصيل المجاني فوق مبلغ، والمدة بالدقائق، والحالة.', ['store' => ['type' => 'string']], []],
            'save_shipping_zone' => ['store.manage', false, 'ينشئ منطقة توصيل أو يعدّلها (zone للتعديل): name، وareas (نص: الأحياء أو المدن)، وfee، وmin_order، وfree_over، وeta_minutes، وis_active، وremove=true لحذفها. dry_run متاح.',
                ['store' => ['type' => 'string'], 'zone' => $id('معرّف المنطقة للتعديل'), 'name' => ['type' => 'string'], 'areas' => ['type' => ['string', 'null']], 'fee' => ['type' => 'number', 'minimum' => 0],
                    'min_order' => ['type' => ['number', 'null']], 'free_over' => ['type' => ['number', 'null']], 'eta_minutes' => ['type' => ['integer', 'null']], 'is_active' => ['type' => 'boolean'], 'remove' => ['type' => 'boolean'], 'dry_run' => $dry, 'summary' => $summary], []],
        ];
    }

    // ───────────── التقارير ─────────────

    /** التقارير التي تكشف أسماء العملاء: تحتاج قفل «بيانات العملاء» مفتوحًا */
    private function personalReport(string $class): bool
    {
        return str_contains($class, '\\Parties\\') || in_array($class::key(), ['sales-by-customer', 'driver-deliveries', 'online-orders'], true);
    }

    private function reportClasses()
    {
        $user = $this->grant->user;

        return collect(ReportController::REPORTS)->filter(fn ($c) => $user->can(ReportController::permission($c)) && (! $c::addon() || Addons::on($user->establishment, $c::addon()))
            && (! $this->personalReport($c) || $this->grant->unlocked('customers')));
    }

    private function listReports(): array
    {
        return ['reports' => $this->reportClasses()->map(fn ($c) => ['key' => $c::key(), 'title' => $c::title(), 'group' => $c::group(), 'description' => $c::description(), 'filters' => (new $c)->filters()])->values()->all()];
    }

    private function runReport(array $a): array
    {
        $class = $this->reportClasses()->first(fn ($c) => $c::key() === ($a['report'] ?? null))
            ?? throw new RuntimeException(__('تقرير غير معروف أو غير متاح لهذا الربط. استعمل list_reports.'));
        $query = array_filter(['from' => $a['from'] ?? null, 'to' => $a['to'] ?? null, 'branch' => ($b = $this->branchByRef($a['branch'] ?? null)) ? $b->id : null]);
        $request = Request::create('/reports/'.$class::key(), 'GET', $query);
        $request->setUserResolver(fn () => $this->grant->user);
        $report = new $class;
        $ctx = new ReportContext($request, $this->grant->user, DateRange::fromRequest($request));
        $rows = $report->rows($ctx)->values();
        $limit = min(500, max(1, (int) ($a['limit'] ?? 100)));
        $columns = collect($report->columns($ctx))->map(fn ($c, $k) => ['key' => $k, 'label' => is_array($c) ? $c[0] : $c, 'type' => is_array($c) ? ($c[1] ?? 'text') : 'text'])->values();
        $plain = fn ($r) => collect((array) $r)->only($columns->pluck('key'))->map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i') : (is_scalar($v) || $v === null ? $v : (string) $v))->all();

        return ['report' => $class::key(), 'title' => $class::title(), 'from' => $ctx->range->from->format('Y-m-d'), 'to' => $ctx->range->to->format('Y-m-d'),
            'columns' => $columns->all(), 'rows' => $rows->take($limit)->map($plain)->all(), 'total_rows' => $rows->count(), 'truncated' => $rows->count() > $limit,
            'totals' => ($t = $report->totals($ctx, $rows)) ? $plain($t) : null];
    }

    // ───────────── الأسعار والمخزون ─────────────

    private function updatePrices(array $a): array
    {
        $est = $this->grant->establishment_id;
        $changes = [];
        if (! empty($a['items'])) {
            foreach ((array) $a['items'] as $row) {
                $p = $this->ownProduct((string) ($row['product'] ?? ''));
                is_numeric($row['price'] ?? null) && $row['price'] >= 0 || throw new RuntimeException(__('السعر غير صحيح للمنتج «:name».', ['name' => $p->name]));
                $changes[$p->id] = round((float) $row['price'], 2);
            }
        } elseif (! empty($a['category']) && isset($a['percent'])) {
            $cat = Category::where('establishment_id', $est)->where('public_id', $a['category'])->first() ?? throw new RuntimeException(__('التصنيف غير موجود.'));
            $ids = CategoryTree::subtree($cat->id)->pluck('descendant_id')->all();
            $round = (float) ($a['round'] ?? 0);
            foreach (Product::where('establishment_id', $est)->whereIn('category_id', $ids)->where('has_variants', false)->get(['id', 'price']) as $p) {
                $new = (float) $p->price * (1 + (float) $a['percent'] / 100);
                $changes[$p->id] = round($round > 0 ? round($new / $round) * $round : $new, 2);
            }
        } else {
            throw new RuntimeException(__('أرسل items، أو category مع percent.'));
        }
        $changes || throw new RuntimeException(__('لا توجد منتجات لتعديل أسعارها.'));
        count($changes) <= 1000 || throw new RuntimeException(__('الحد 1000 منتج في التعديل الواحد.'));
        $before = Product::whereIn('id', array_keys($changes))->pluck('price', 'id')->map(fn ($v) => round((float) $v, 2))->all();
        $names = Product::whereIn('id', array_keys($changes))->pluck('name', 'id');
        $preview = collect($changes)->map(fn ($v, $id) => ['product' => $names[$id], 'old' => $before[$id] ?? null, 'new' => $v])->values()->all();
        // الأسعار الجديدة التي تحت التكلفة (TAS-3045): تنبيه في النتيجة حين يكون إعداد المنشأة تنبيهًا أو منعًا
        $below = [];
        $estModel = $this->grant->establishment;
        if (BelowCost::mode($estModel) !== 'allow') {
            foreach (Product::whereIn('id', array_keys($changes))->get() as $p) {
                if ($row = BelowCost::product($p, $estModel, $changes[$p->id])) {
                    $below[] = BelowCost::message($row);
                }
            }
        }
        $below = $below ? ['below_cost' => ['mode' => BelowCost::mode($estModel), 'items' => array_slice($below, 0, 50)]] : [];
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'prices' => $preview] + $below;
        }
        $change = Changes::record($this->grant, 'update_prices', $a['summary'] ?? __('أسعار :n منتج', ['n' => count($changes)]), 'prices', null, $before, $changes);

        return $this->changeResult($change) + ['prices' => $preview] + $below;
    }

    private function getStock(array $a): array
    {
        $est = $this->grant->establishment_id;
        $q = DB::table('stock_levels as s')->join('products as p', 'p.id', '=', 's.product_id')->join('locations as l', 'l.id', '=', 's.location_id')->join('branches as b', 'b.id', '=', 'l.branch_id')
            ->where('p.establishment_id', $est)->whereNull('l.deleted_at')
            ->select('s.product_id', 's.location_id', 's.quantity', 's.reorder_level', 'p.public_id as product', 'p.name', 'p.sku', 'l.public_id as location', 'l.name as location_name', 'b.name as branch');
        if (! empty($a['product'])) {
            $q->where('p.public_id', $a['product']);
        }
        if (! empty($a['location'])) {
            $q->where('l.public_id', $a['location']);
        }
        if (! empty($a['low'])) {
            $q->where('s.reorder_level', '>', 0)->whereColumn('s.quantity', '<=', 's.reorder_level');
        }
        $page = max(1, (int) ($a['page'] ?? 1));
        $total = (clone $q)->count();
        $rows = $q->orderBy('p.name')->orderBy('l.name')->offset(($page - 1) * 100)->limit(100)->get();
        $reserved = [];
        foreach ($rows->groupBy('location_id') as $loc => $group) {
            $reserved[$loc] = Reservations::available((int) $loc, $group->pluck('product_id')->all());
        }

        return ['page' => $page, 'total' => $total, 'stock' => $rows->map(fn ($r) => ['product' => $r->product, 'name' => $r->name, 'sku' => $r->sku, 'location' => $r->location, 'location_name' => $r->location_name, 'branch' => $r->branch,
            'quantity' => (float) $r->quantity, 'available' => (float) ($reserved[$r->location_id][$r->product_id] ?? $r->quantity), 'reorder_level' => $r->reorder_level !== null ? (float) $r->reorder_level : null,
            'low' => $r->reorder_level > 0 && $r->quantity <= $r->reorder_level])->all(),
            'locations' => Location::whereHas('branch', fn ($b) => $b->where('establishment_id', $est))->get(['public_id', 'name', 'type'])->map(fn ($l) => ['id' => $l->public_id, 'name' => $l->name, 'type' => $l->type])->all()];
    }

    private function altOut(Product $p, ?string $kind = null, ?float $stock = null): array
    {
        return array_filter(['product' => $p->public_id, 'name' => $p->name, 'sku' => $p->sku, 'price' => (float) $p->price, 'kind' => $kind,
            'available' => $p->isStocked() ? $stock : null, 'drug' => $p->drugLabel(), 'maker' => $p->drug_maker, 'sfda_no' => $p->sfda_no, 'rx_required' => $p->rx_required ?: null], fn ($v) => $v !== null);
    }

    private function getAlternatives(array $a): array
    {
        $svc = app(Alternatives::class);
        $limit = min(20, max(1, (int) ($a['limit'] ?? 10)));
        if (! empty($a['product'])) {
            $p = $this->ownProduct($a['product']);

            return ['product' => $this->altOut($p), 'alternatives' => $svc->for($p, null, $limit, true)->map(fn ($r) => $this->altOut($r['product'], $r['kind'], $r['stock']))->all()];
        }
        if (mb_strlen(trim((string) ($a['ingredient'] ?? ''))) < 2) {
            throw new RuntimeException(__('حدد المنتج أو المادة الفعالة.'));
        }

        return ['products' => $svc->byIngredient($this->grant->establishment_id, $a['ingredient'], null, $limit)->map(fn ($r) => $this->altOut($r['product'], null, $r['stock']))->all()];
    }

    private function setAlternatives(array $a): array
    {
        $p = $this->ownProduct($a['product']);
        $rows = collect($a['items'] ?? [])->map(fn ($i) => ['related_id' => $this->ownProduct((string) ($i['product'] ?? ''))->id, 'kind' => $i['kind'] ?? 'alternative'])->all();
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'product' => $this->altOut($p), 'items' => collect($rows)->map(fn ($r) => $this->altOut(Product::find($r['related_id']), $r['kind']))->all()];
        }
        DB::transaction(fn () => app(Alternatives::class)->sync($p, $rows));

        return ['saved' => true, 'product' => $this->altOut($p), 'alternatives' => app(Alternatives::class)->for($p, null, 20, true, false)->map(fn ($r) => $this->altOut($r['product'], $r['kind'], $r['stock']))->all()];
    }

    private function setReorderLevels(array $a): array
    {
        $est = $this->grant->establishment_id;
        $after = [];
        $labels = [];
        foreach (array_slice((array) ($a['items'] ?? []), 0, 500) as $row) {
            $p = $this->ownProduct((string) ($row['product'] ?? ''));
            $loc = Location::where('public_id', $row['location'] ?? '')->whereHas('branch', fn ($b) => $b->where('establishment_id', $est))->first()
                ?? throw new RuntimeException(__('الموقع غير موجود.'));
            $level = $row['reorder_level'] ?? null;
            $after[$loc->id.':'.$p->id] = $level === null || (float) $level <= 0 ? null : round((float) $level, 3);
            $labels[] = ['product' => $p->name, 'location' => $loc->name, 'reorder_level' => $after[$loc->id.':'.$p->id]];
        }
        $after || throw new RuntimeException(__('أرسل items.'));
        $before = Changes::reorderLevels(array_keys($after));
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'levels' => $labels];
        }
        $change = Changes::record($this->grant, 'set_reorder_levels', $a['summary'] ?? __('حدود إعادة الطلب لـ :n صنف', ['n' => count($after)]), 'reorder_levels', null, $before, $after);

        return $this->changeResult($change) + ['levels' => $labels];
    }

    // ───────────── العروض والكوبونات ─────────────

    private function promotionOut(Promotion $p): array
    {
        $pub = fn ($model, $ids) => $ids ? $model::whereIn('id', $ids)->pluck('public_id')->all() : null;

        return ['id' => $p->public_id, 'name' => $p->name, 'type' => $p->type, 'value' => (float) $p->value, 'buy_qty' => $p->buy_qty, 'get_qty' => $p->get_qty, 'get_percent' => (float) $p->get_percent,
            'min_qty' => (float) $p->min_qty, 'tiers' => Promotion::cleanTiers($p->tiers) ?: null, 'scope' => $p->scope, 'products' => $pub(Product::class, $p->product_ids), 'categories' => $pub(Category::class, $p->category_ids), 'branches' => $pub(Branch::class, $p->branch_ids),
            'weekdays' => $p->weekdays, 'time_from' => $p->time_from ? substr($p->time_from, 0, 5) : null, 'time_to' => $p->time_to ? substr($p->time_to, 0, 5) : null,
            'starts_at' => $p->starts_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'), 'ends_at' => $p->ends_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
            'code' => $p->code, 'max_uses' => $p->max_uses, 'uses' => (int) $p->uses_count, 'is_active' => (bool) $p->is_active, 'state' => $p->state(), 'summary_text' => $p->summary()];
    }

    private function listPromotions(array $a): array
    {
        $rows = Promotion::where('establishment_id', $this->grant->establishment_id)->when(! empty($a['coupons']), fn ($q) => $q->whereNotNull('code'))->latest('id')->limit(200)->get()
            ->map(fn ($p) => $this->promotionOut($p))->when(! empty($a['state']), fn ($c) => $c->where('state', $a['state']));

        return ['promotions' => $rows->values()->all()];
    }

    private function savePromotion(array $a): array
    {
        $est = $this->grant->establishment_id;
        $promo = ! empty($a['promotion']) ? (Promotion::where('establishment_id', $est)->where('public_id', $a['promotion'])->first() ?? throw new RuntimeException(__('العرض غير موجود.'))) : null;
        $d = $this->validate($a, [
            'name' => [$promo ? 'sometimes' : 'required', 'string', 'max:120'], 'type' => [$promo ? 'sometimes' : 'required', Rule::in(array_keys(Promotion::TYPES))],
            'value' => ['sometimes', 'numeric', 'min:0', 'max:9999999'], 'buy_qty' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'get_qty' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'get_percent' => ['sometimes', 'numeric', 'min:1', 'max:100'], 'min_qty' => ['sometimes', 'numeric', 'min:0', 'max:100000'], 'tiers' => ['sometimes', 'array', 'max:10'], 'scope' => ['sometimes', Rule::in(array_keys(Promotion::SCOPES))],
            'products' => ['sometimes', 'array'], 'categories' => ['sometimes', 'array'], 'branches' => ['sometimes', 'array'], 'weekdays' => ['sometimes', 'array'], 'weekdays.*' => ['integer', 'between:0,6'],
            'time_from' => ['sometimes', 'nullable', 'date_format:H:i'], 'time_to' => ['sometimes', 'nullable', 'date_format:H:i'], 'code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'max_uses' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'], 'starts_at' => ['sometimes', 'nullable', 'date'], 'ends_at' => ['sometimes', 'nullable', 'date'], 'is_active' => ['sometimes', 'boolean'],
        ]);
        $tz = config('app.display_timezone');
        $ids = fn ($model, $list, $label) => collect($list)->map(fn ($pid) => $model::where('establishment_id', $est)->where('public_id', $pid)->value('id') ?? throw new RuntimeException(__(':label غير موجود: :id', ['label' => $label, 'id' => $pid])))->all();
        $after = collect($d)->only(['name', 'type', 'buy_qty', 'get_qty', 'min_qty', 'scope', 'max_uses', 'is_active'])->all();
        foreach (['value', 'get_percent'] as $k) {
            if (array_key_exists($k, $d)) {
                $after[$k] = round((float) $d[$k], 2);
            }
        }
        if (array_key_exists('tiers', $d)) {
            $after['tiers'] = Promotion::cleanTiers($d['tiers']) ?: null;
        }
        if (array_key_exists('products', $d)) {
            $after['product_ids'] = $ids(Product::class, $d['products'], __('المنتج')) ?: null;
        }
        if (array_key_exists('categories', $d)) {
            $after['category_ids'] = $ids(Category::class, $d['categories'], __('التصنيف')) ?: null;
        }
        if (array_key_exists('branches', $d)) {
            $after['branch_ids'] = $ids(Branch::class, $d['branches'], __('الفرع')) ?: null;
        }
        if (array_key_exists('weekdays', $d)) {
            $days = array_values(array_unique(array_map('intval', $d['weekdays'])));
            $after['weekdays'] = $days && count($days) < 7 ? $days : null;
        }
        foreach (['time_from', 'time_to'] as $k) {
            if (array_key_exists($k, $d)) {
                $after[$k] = $d[$k] ? $d[$k].':00' : null;
            }
        }
        foreach (['starts_at', 'ends_at'] as $k) {
            if (array_key_exists($k, $d)) {
                $after[$k] = $d[$k] ? CarbonImmutable::parse($d[$k], $tz)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s') : null;
            }
        }
        if (array_key_exists('code', $d)) {
            $code = Promotions::normalize($d['code']);
            if ($code !== null) {
                preg_match('/^[A-Z0-9_\-]+$/', $code) || throw new RuntimeException(__('الكود: حروف إنجليزية وأرقام و_ و- فقط.'));
                Promotion::where('establishment_id', $est)->where('code', $code)->when($promo, fn ($q) => $q->whereKeyNot($promo->id))->exists()
                    && throw new RuntimeException(__('الكود :code مستخدم في عرض آخر.', ['code' => $code]));
            }
            $after['code'] = $code;
        }
        $merged = array_merge($promo ? $promo->only(['type', 'value', 'scope', 'product_ids', 'category_ids', 'buy_qty', 'get_qty', 'tiers', 'time_from', 'time_to', 'starts_at', 'ends_at']) : ['scope' => 'all'], $after);
        $type = $merged['type'] ?? null;
        if ($type === 'qty_tiers') {
            empty($merged['tiers']) && throw new RuntimeException(__('عرض الكمية يحتاج tiers: شريحة واحدة على الأقل {min, percent} أو {min, price}.'));
            $after['value'] ??= 0;
            $merged['value'] = 0;
        }
        if ($type !== 'bxgy' && ! isset($merged['value'])) {
            throw new RuntimeException(__('اكتب value لهذا النوع من العروض.'));
        }
        if ($type === 'percent' && (float) $merged['value'] > 100) {
            throw new RuntimeException(__('النسبة لا تتجاوز 100.'));
        }
        if ($type === 'bxgy' && (empty($merged['buy_qty']) || empty($merged['get_qty']))) {
            throw new RuntimeException(__('عرض «اشترِ واحصل» يحتاج buy_qty وget_qty.'));
        }
        if (($merged['scope'] ?? 'all') === 'products' && empty($merged['product_ids']) || ($merged['scope'] ?? 'all') === 'categories' && empty($merged['category_ids'])) {
            throw new RuntimeException(__('اختر المنتجات أو التصنيفات التي يشملها العرض.'));
        }
        if (! empty($merged['starts_at']) && ! empty($merged['ends_at']) && (string) $merged['ends_at'] <= (string) $merged['starts_at']) {
            throw new RuntimeException(__('نهاية العرض بعد بدايته.'));
        }
        if (($merged['time_from'] ?? null) xor ($merged['time_to'] ?? null)) {
            throw new RuntimeException(__('ساعات العرض تحتاج time_from وtime_to معًا.'));
        }
        $preview = $this->promotionOut((new Promotion)->forceFill(array_merge($promo ? $promo->getAttributes() : ['is_active' => true, 'uses_count' => 0, 'get_percent' => 100, 'min_qty' => 0], $after))->setAttribute('public_id', $promo?->public_id));
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'promotion' => $preview];
        }
        $before = $promo ? array_intersect_key($promo->getAttributes(), $after) : null;
        $state = $promo ? $after : $after + ['establishment_id' => $est, 'is_active' => $after['is_active'] ?? true, 'created_by' => $this->grant->user_id];
        $change = Changes::record($this->grant, 'save_promotion', $a['summary'] ?? ($promo ? __('تعديل العرض «:name»', ['name' => $promo->name]) : __('عرض جديد «:name»', ['name' => $after['name']])), 'promotion', $promo?->id, $before, $state);

        return $this->changeResult($change) + ['promotion' => $change->status === 'applied' ? $this->promotionOut(Promotion::find($change->target_id)) : $preview];
    }

    // ───────────── العملاء والولاء ─────────────

    private function customerOut(Party $c, bool $full = false): array
    {
        $open = $this->grant->unlocked('customers');

        return ['id' => $c->public_id, 'code' => $c->code, 'kind' => $c->kind] + ($open ? ['name' => $c->name, 'phone' => $c->phone, 'email' => $c->email] : [])
            + ['points' => (int) $c->loyalty_points, 'balance' => round((float) $c->balance, 2), 'group' => $c->group?->name, 'price_list' => $c->priceList?->name,
                'purchases' => round((float) ($c->purchases_total ?? 0), 2), 'invoices' => (int) ($c->invoices_count ?? 0), 'last_purchase' => $c->last_purchase ? substr((string) $c->last_purchase, 0, 10) : null];
    }

    private function customersQuery()
    {
        return Party::where('establishment_id', $this->grant->establishment_id)->where('is_customer', true)->with('group:id,name', 'priceList:id,name')
            ->withCount(['invoices as invoices_count' => fn ($q) => $q->whereIn('kind', Invoice::SALES_KINDS)])
            ->withSum(['invoices as purchases_total' => fn ($q) => $q->whereIn('kind', Invoice::SALES_KINDS)], 'total')
            ->withMax(['invoices as last_purchase' => fn ($q) => $q->whereIn('kind', Invoice::SALES_KINDS)], 'issued_at');
    }

    private function listCustomers(array $a): array
    {
        $page = max(1, (int) ($a['page'] ?? 1));
        $term = trim((string) ($a['search'] ?? ''));
        $q = $this->customersQuery()->when($term !== '', function ($q) use ($term) {
            $this->grant->unlocked('customers')
                ? $q->where(fn ($w) => $w->where('code', 'like', "%$term%")->orWhere('name', 'like', "%$term%")->orWhere('phone', 'like', "%$term%"))
                : $q->where('code', 'like', "%$term%");
        });
        $total = (clone $q)->count();

        return ['page' => $page, 'total' => $total, 'personal_data' => $this->grant->unlocked('customers') ? 'shown' : 'locked',
            'customers' => $q->orderBy('name')->offset(($page - 1) * 50)->limit(50)->get()->map(fn ($c) => $this->customerOut($c))->all()];
    }

    private function getCustomer(array $a): array
    {
        $ref = (string) ($a['customer'] ?? '');
        $c = $this->customersQuery()->where(fn ($q) => $q->where('public_id', $ref)->orWhere('code', $ref))->first() ?? throw new RuntimeException(__('العميل غير موجود.'));
        $invoices = Invoice::where('party_id', $c->id)->whereIn('kind', Invoice::SALES_KINDS)->latest('issued_at')->limit(10)->get(['number', 'issued_at', 'total', 'kind']);

        return $this->customerOut($c, true) + ['recent_invoices' => $invoices->map(fn ($i) => ['number' => $i->number, 'date' => $i->issued_at?->format('Y-m-d'), 'total' => round((float) $i->total, 2), 'kind' => $i->kind])->all()];
    }

    private function getLoyaltySettings(): array
    {
        $s = Loyalty::settings($this->grant->establishment);

        return array_intersect_key($s, Loyalty::DEFAULTS) + ['tiers' => $s['tiers'] ?? []];
    }

    private function updateLoyaltySettings(array $a): array
    {
        $d = $this->validate($a, ['enabled' => ['sometimes', 'boolean'], 'earn_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'], 'point_value' => ['sometimes', 'numeric', 'gt:0', 'max:100'],
            'min_redeem' => ['sometimes', 'integer', 'min:0', 'max:1000000'], 'max_redeem_pct' => ['sometimes', 'numeric', 'min:1', 'max:100'], 'expiry_months' => ['sometimes', 'integer', 'min:0', 'max:120'],
            'birthday_points' => ['sometimes', 'integer', 'min:0', 'max:1000000']]);
        $d || throw new RuntimeException(__('لا يوجد ما يُعدَّل.'));
        $after = collect($d)->mapWithKeys(fn ($v, $k) => ['settings.loyalty.'.$k => is_bool($v) ? $v : (is_float($v + 0) ? round((float) $v, 4) : (int) $v)])->all();

        return $this->estChange('update_loyalty_settings', $after, $a, __('إعدادات برنامج الولاء'), fn () => $this->getLoyaltySettings());
    }

    // ───────────── بطاقات الخصم (TAS-2984) ─────────────

    private function discountsOn(): \App\Models\Establishment
    {
        $est = $this->grant->establishment;
        \App\Services\DiscountCards::on($est) || throw new RuntimeException(__('إضافة «بطاقات الخصم» غير مفعّلة لهذه المنشأة.'));

        return $est;
    }

    private function getDiscountNetwork(array $a): array
    {
        $est = $this->discountsOn();
        $s = \App\Services\DiscountCards::settings($est);
        $cats = \App\Models\DiscountCategory::where('establishment_id', $est->id)->orderBy('sort')->orderBy('name')->get();
        $cat = ! empty($a['category']) ? ($cats->firstWhere('public_id', $a['category']) ?? throw new RuntimeException(__('الفئة غير موجودة.'))) : null;
        $partners = \App\Models\DiscountPartner::with('category', 'branches', 'benefits')->withCount(['uses' => fn ($q) => $q->whereNull('voided_at')])
            ->where('establishment_id', $est->id)
            ->when($cat, fn ($q) => $q->whereIn('discount_category_id', $cats->filter(fn ($c) => $c->id === $cat->id || $c->parent_id === $cat->id)->pluck('id')))
            ->orderBy('sort')->orderBy('name')->get();

        return [
            'settings' => $s + ['directory_url' => $s['public'] ? route('discount.directory', $est->public_id) : null],
            'categories' => $cats->map(fn ($c) => ['id' => $c->public_id, 'name' => $c->name, 'name_en' => $c->name_en, 'icon' => $c->icon, 'parent' => $cats->firstWhere('id', $c->parent_id)?->public_id, 'active' => $c->is_active])->values(),
            'plans' => \App\Models\DiscountPlan::where('establishment_id', $est->id)->orderBy('sort')->get()->map(fn ($p) => ['id' => $p->public_id, 'name' => $p->name, 'months' => $p->months,
                'price' => (float) $p->price, 'members' => $p->members, 'active' => $p->is_active, 'active_cards' => $p->cards()->activeToday()->count()])->values(),
            'partners' => $partners->map(fn ($p) => [
                'id' => $p->public_id, 'name' => $p->name, 'category' => $p->category?->name, 'headline' => $p->headline, 'listed' => $p->listed(), 'uses' => $p->uses_count,
                'page_url' => $p->listed() && $s['public'] ? route('discount.partner', [$est->public_id, $p->slug]) : null, 'admin_url' => route('discount-cards.network.show', $p),
                'branches' => $p->branches->map(fn ($b) => ['name' => $b->name, 'city' => $b->city, 'lat' => $b->lat, 'lng' => $b->lng])->values(),
                'benefits' => $p->benefits->map(fn ($b) => array_filter(['title' => $b->title, 'type' => $b->type, 'value' => (float) $b->value, 'scope' => $b->scope, 'scope_text' => $b->scope_text,
                    'min_spend' => $b->min_spend !== null ? (float) $b->min_spend : null, 'max_discount' => $b->max_discount !== null ? (float) $b->max_discount : null,
                    'limit' => $b->limit_count ? $b->limit_count.'/'.$b->limit_period : null, 'running' => $b->running(), 'ends_on' => $b->ends_on?->toDateString()], fn ($v) => $v !== null))->values(),
            ])->values(),
        ];
    }

    private function checkDiscountCard(array $a): array
    {
        $est = $this->discountsOn();
        $number = preg_replace('/\D/', '', (string) ($a['number'] ?? ''));
        $card = \App\Models\DiscountCard::with('plan', 'party', 'uses.partner')->where('establishment_id', $est->id)->where('number', $number)->first()
            ?? throw new RuntimeException(__('البطاقة غير موجودة.'));

        return [
            'id' => $card->public_id, 'number' => $card->displayNumber(), 'state' => $card->state(), 'plan' => $card->plan->name,
            'starts_on' => $card->starts_on->toDateString(), 'ends_on' => $card->ends_on->toDateString(), 'source' => $card->source,
            'customer_name' => $card->holder_name ?: $card->party?->name, 'customer_phone' => $card->holder_phone ?: $card->party?->phone,
            'uses' => $card->uses_count, 'saved' => (float) $card->saved_total, 'url' => route('discount-cards.show', $card),
            'last_uses' => $card->uses->take(10)->map(fn ($u) => ['at' => $u->created_at->toIso8601String(), 'partner' => $u->partner?->name, 'bill' => (float) $u->bill_amount,
                'discount' => (float) $u->discount_amount, 'voided' => (bool) $u->voided_at])->values(),
        ];
    }

    private function getDiscountCardsReport(array $a): array
    {
        $est = $this->discountsOn();
        $tz = config('app.display_timezone');
        $date = fn ($k, $d) => ! empty($a[$k]) ? (rescue(fn () => CarbonImmutable::createFromFormat('Y-m-d', $a[$k], $tz)->toDateString(), null, false) ?? throw new RuntimeException(__('تاريخ غير صحيح: :d', ['d' => $a[$k]]))) : $d;
        $r = app(\App\Services\DiscountCards::class)->report($est, $date('from', now($tz)->startOfMonth()->toDateString()), $date('to', now($tz)->toDateString()));

        return array_diff_key($r, ['plans' => 1, 'partners' => 1]) + [
            'plans' => $r['plans']->map(fn ($x) => ['plan' => $x['plan']->name, 'sold' => $x['sold'], 'active' => $x['active']])->values(),
            'partners' => $r['partners']->map(fn ($x) => ['partner' => $x['partner']->name] + array_diff_key($x, ['partner' => 1]))->values(),
        ];
    }

    private function getLoyaltyCardDesign(): array
    {
        $est = $this->grant->establishment;
        $d = CardDesign::for($est);

        return [
            'design' => $d,
            'colors' => CardDesign::colors($est, $d),
            'options' => [
                'template' => array_keys(CardDesign::TEMPLATES), 'bg_style' => array_keys(CardDesign::BACKGROUNDS), 'strip' => array_keys(CardDesign::STRIPS),
                'logo_place' => array_keys(CardDesign::LOGO_PLACES), 'logo_size' => array_keys(CardDesign::LOGO_SIZES), 'font' => array_keys(CustomTheme::FONTS),
                'fields' => array_keys(CardDesign::FIELDS), 'places' => array_keys(CardDesign::PLACES), 'place_limits' => CardDesign::PLACE_LIMITS,
                'barcode' => array_keys(CardDesign::BARCODES), 'barcode_text' => array_keys(CardDesign::BARCODE_TEXTS), 'contacts' => array_keys(CardDesign::CONTACTS),
            ],
            'settings_url' => route('loyalty.card'),
        ];
    }

    private function updateLoyaltyCardDesign(array $a): array
    {
        $in = (array) ($a['design'] ?? []);
        $in || throw new RuntimeException(__('لا يوجد ما يُعدَّل.'));
        $hex = ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $keys = fn (array $list) => Rule::in(array_keys($list));
        $this->validate($in, [
            'template' => ['sometimes', $keys(CardDesign::TEMPLATES)], 'bg' => $hex, 'fg' => $hex, 'label' => $hex, 'title_color' => $hex, 'bg2' => $hex,
            'bg_style' => ['sometimes', $keys(CardDesign::BACKGROUNDS)], 'strip' => ['sometimes', $keys(CardDesign::STRIPS)], 'strip_text' => ['nullable', 'string', 'max:40'],
            'logo_place' => ['sometimes', $keys(CardDesign::LOGO_PLACES)], 'logo_size' => ['sometimes', $keys(CardDesign::LOGO_SIZES)], 'brand' => ['sometimes', 'boolean'],
            'brand_text' => ['nullable', 'string', 'max:40'], 'font' => ['sometimes', $keys(CustomTheme::FONTS)],
            'fields' => ['sometimes', 'array'], 'fields.*' => [$keys(CardDesign::FIELDS)], 'places' => ['sometimes', 'array'], 'places.*' => [$keys(CardDesign::PLACES)],
            'labels' => ['sometimes', 'array'], 'labels.*.ar' => ['nullable', 'string', 'max:24'], 'labels.*.en' => ['nullable', 'string', 'max:24'],
            'barcode' => ['sometimes', $keys(CardDesign::BARCODES)], 'barcode_text' => ['sometimes', $keys(CardDesign::BARCODE_TEXTS)], 'barcode_custom' => ['nullable', 'string', 'max:40'],
            'contacts' => ['sometimes', 'array'], 'contacts.email' => ['nullable', 'email'], 'title' => ['nullable', 'string', 'max:40'], 'footer' => ['nullable', 'string', 'max:160'],
            'stamp' => ['sometimes', $keys(\App\Wallet\Stamps::SHAPES)], 'logo_plate' => ['sometimes', 'boolean'],
        ]);
        foreach (['logo', 'strip_image', 'bg_image', 'stamp_on', 'stamp_off'] as $k) {
            if (($in[$k] ?? null) !== null) {
                throw new RuntimeException(__('الصور تُرفع من صفحة التصميم، ومن هنا تُحذف فقط بالقيمة null.'));
            }
        }
        $cur = CardDesign::for($this->grant->establishment);
        // المصفوفات الفرعية تُدمج مفتاحًا مفتاحًا، والقوائم (fields) تُستبدل
        foreach (['places', 'labels', 'contacts'] as $k) {
            if (isset($in[$k]) && is_array($in[$k])) {
                $in[$k] = array_replace($cur[$k], $in[$k]);
            }
        }
        $design = CardDesign::normalize(array_replace($cur, $in));
        if ($design['template'] === 'custom' && ! $design['bg']) {
            throw new RuntimeException(__('القالب المخصص يحتاج لون الخلفية bg.'));
        }

        return $this->estChange('update_loyalty_card_design', ['settings.loyalty.card' => $design], $a, __('تصميم بطاقة العميل'), fn () => $this->getLoyaltyCardDesign());
    }

    // ───────────── الفروع والصناديق ونقطة البيع ─────────────

    private function listBranches(): array
    {
        $branches = Branch::where('establishment_id', $this->grant->establishment_id)->with(['locations'])->orderBy('id')->get();

        return ['branches' => $branches->map(fn (Branch $b) => ['id' => $b->public_id, 'code' => $b->code, 'name' => $b->name, 'phone' => $b->phone, 'address' => $b->address, 'site_type' => $b->site_type, 'cloud' => $b->isCloud(),
            'map_url' => $b->map_url, 'is_active' => (bool) $b->is_active,
            'locations' => $b->locations->map(fn ($l) => ['id' => $l->public_id, 'name' => $l->name, 'type' => $l->type, 'is_active' => (bool) $l->is_active])->all(),
            'registers' => CashRegister::where('branch_id', $b->id)->orderBy('id')->get()->map(fn ($r) => ['id' => $r->public_id, 'code' => $r->code, 'name' => $r->name, 'pos_mode' => $r->pos_mode, 'printer_type' => $r->printer_type,
                'auto_print' => (bool) $r->auto_print, 'is_active' => (bool) $r->is_active, 'locked' => (bool) $r->is_locked])->all()])->all()];
    }

    private function updateBranch(array $a): array
    {
        $b = $this->branchByRef($a['branch'] ?? null) ?? throw new RuntimeException(__('الفرع غير موجود.'));
        $d = $this->validate($a, ['name' => ['sometimes', 'string', 'max:255'], 'phone' => ['sometimes', 'nullable', 'string', 'max:30'], 'map_url' => ['sometimes', 'nullable', 'url', 'max:500'], 'address' => ['sometimes', 'array'],
            'address.building_number' => ['nullable', 'digits:4'], 'address.additional_number' => ['nullable', 'digits:4'], 'address.postal_code' => ['nullable', 'digits:5']]);
        if ($b->isCloud() && (isset($a['address']) || isset($d['map_url']))) {
            throw new RuntimeException(__('الفرع السحابي بلا عنوان ولا موقع: فواتيره بعنوان المنشأة.'));
        }
        if (is_array($a['address'] ?? null)) {
            $d['address'] = array_merge((array) $b->address, array_intersect_key((array) $a['address'], array_flip(['city', 'district', 'street', 'building_number', 'additional_number', 'postal_code', 'short_address'])));
        }
        $d || throw new RuntimeException(__('لا يوجد ما يُعدَّل.'));

        return $this->modelChange('update_branch', 'branch', $b, $d, $a, __('تعديل الفرع «:name»', ['name' => $b->name]));
    }

    private function updateRegister(array $a): array
    {
        $r = CashRegister::where('public_id', $a['register'] ?? '')->whereHas('branch', fn ($q) => $q->where('establishment_id', $this->grant->establishment_id))->first()
            ?? throw new RuntimeException(__('الصندوق غير موجود.'));
        $d = $this->validate($a, ['name' => ['sometimes', 'string', 'max:255'], 'pos_mode' => ['sometimes', 'in:keys,touch'], 'printer_type' => ['sometimes', 'in:thermal58,thermal80,a4'], 'auto_print' => ['sometimes', 'boolean']]);
        $d || throw new RuntimeException(__('لا يوجد ما يُعدَّل.'));

        return $this->modelChange('update_register', 'register', $r, $d, $a, __('تعديل الصندوق «:name»', ['name' => $r->name]));
    }

    private function getPosSettings(): array
    {
        $est = $this->grant->establishment;
        $s = $est->settings ?? [];
        $p = SalesPolicy::for($est);

        return ['policies' => ['discount_cap' => $p['discount_cap'], 'returns' => $p['returns'], 'rounding' => $p['rounding'], 'pos' => $p['pos'] ?? null],
            'allow_negative_stock' => (bool) ($s['allow_negative_stock'] ?? false), 'below_cost' => BelowCost::mode($est),
            'invoice' => ['closing' => $s['invoice']['closing'] ?? null, 'footer' => $s['invoice']['footer'] ?? null, 'terms' => $s['invoice']['terms'] ?? []]];
    }

    private function updatePosSettings(array $a): array
    {
        $d = $this->validate($a, ['discount_cap' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'returns' => ['sometimes', 'array'], 'returns.enabled' => ['boolean'], 'returns.days' => ['nullable', 'integer', 'min:0', 'max:365'], 'returns.exchange_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'returns.conditions' => ['nullable', 'string', 'max:600'], 'returns.print' => ['boolean'], 'rounding' => ['sometimes', 'array'], 'rounding.fraction' => ['boolean'],
            'pos' => ['sometimes', 'array'], 'pos.credit' => ['boolean'], 'pos.bnpl' => ['boolean'], 'pos.customer_prompt' => [Rule::in(array_keys(SalesPolicy::CUSTOMER_PROMPTS))], 'pos.customer_prompt_min' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'allow_negative_stock' => ['sometimes', 'boolean'], 'below_cost' => ['sometimes', Rule::in(array_keys(BelowCost::MODES))], 'block_below_cost' => ['sometimes', 'boolean'],
            'invoice' => ['sometimes', 'array'], 'invoice.closing' => ['nullable', 'string', 'max:500'], 'invoice.footer' => ['nullable', 'string', 'max:500'], 'invoice.terms' => ['array', 'max:10'], 'invoice.terms.*' => ['string', 'max:300']]);
        $after = [];
        if (array_key_exists('discount_cap', $d)) {
            $after['settings.policies.discount_cap'] = $d['discount_cap'] === null ? null : round((float) $d['discount_cap'], 2);
        }
        foreach (['returns', 'rounding', 'pos'] as $k) {
            foreach ((array) ($d[$k] ?? []) as $key => $v) {
                $after["settings.policies.$k.$key"] = is_string($v) ? (trim($v) ?: null) : $v;
            }
        }
        if (($after['settings.policies.pos.customer_prompt'] ?? null) === 'above' && ! isset($after['settings.policies.pos.customer_prompt_min']) && ! ($this->grant->establishment->settings['policies']['pos']['customer_prompt_min'] ?? null)) {
            throw new RuntimeException(__('اكتب customer_prompt_min: المبلغ الذي يبدأ عنده التنبيه.'));
        }
        if (array_key_exists('allow_negative_stock', $d)) {
            $after['settings.allow_negative_stock'] = (bool) $d['allow_negative_stock'];
        }
        if (isset($d['below_cost']) || array_key_exists('block_below_cost', $d)) {
            foreach (BelowCost::settings($d['below_cost'] ?? ($d['block_below_cost'] ? 'block' : 'allow')) as $k => $v) {
                $after["settings.$k"] = $v;
            }
        }
        foreach ((array) ($d['invoice'] ?? []) as $key => $v) {
            $after["settings.invoice.$key"] = is_string($v) ? (trim($v) ?: null) : array_values(array_filter(array_map('trim', $v)));
        }
        $after || throw new RuntimeException(__('لا يوجد ما يُعدَّل.'));

        return $this->estChange('update_pos_settings', $after, $a, __('إعدادات البيع ونقطة البيع'), fn () => $this->getPosSettings());
    }

    // ───────────── الموظفون والأدوار ─────────────

    private function listStaff(array $a): array
    {
        $term = trim((string) ($a['search'] ?? ''));
        $rows = Employee::where('establishment_id', $this->grant->establishment_id)->with(['branch:id,name', 'department:id,name', 'user.roleModel:id,name'])
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%$term%")->orWhere('code', 'like', "%$term%")->orWhere('job_title', 'like', "%$term%")))
            ->when(! empty($a['status']), fn ($q) => $q->where('status', $a['status']))->orderBy('name')->limit(300)->get();

        return ['staff' => $rows->map(fn (Employee $e) => ['id' => $e->public_id, 'code' => $e->code, 'name' => $e->name, 'name_en' => $e->name_en, 'job_title' => $e->job_title, 'branch' => $e->branch?->name,
            'department' => $e->department?->name, 'status' => $e->status, 'hire_date' => $e->hire_date ? substr((string) $e->hire_date, 0, 10) : null, 'login' => $e->user ? ['role' => $e->user->roleName()] : null])->all()];
    }

    private function listRoles(): array
    {
        $roles = Role::where('establishment_id', $this->grant->establishment_id)->withCount('users')->orderBy('id')->get();
        $labels = collect(Role::PERMISSIONS)->flatMap(fn ($g) => $g)->merge(collect(Role::CHILDREN)->flatMap(fn ($g) => $g));

        return ['roles' => $roles->map(fn (Role $r) => ['id' => $r->public_id, 'name' => $r->name, 'system' => (bool) $r->is_system, 'users' => $r->users_count, 'max_discount_percent' => $r->max_discount_percent !== null ? (float) $r->max_discount_percent : null,
            'permissions' => collect($r->permissions ?? [])->map(fn ($k) => ['key' => $k, 'label' => __($labels[$k] ?? $k)])->values()->all()])->all(),
            'available_permissions' => collect(Role::PERMISSIONS)->map(fn ($g, $group) => ['group' => __($group), 'permissions' => collect($g)->map(fn ($l, $k) => ['key' => $k, 'label' => __($l), 'children' => collect(Role::CHILDREN[$k] ?? [])->map(fn ($cl, $ck) => ['key' => $ck, 'label' => __($cl)])->values()->all()])->values()->all()])->values()->all()];
    }

    private function saveRole(array $a): array
    {
        $est = $this->grant->establishment_id;
        $role = ! empty($a['role']) ? (Role::where('establishment_id', $est)->where('public_id', $a['role'])->first() ?? throw new RuntimeException(__('الدور غير موجود.'))) : null;
        if ($role?->is_system) {
            throw new RuntimeException(__('أدوار النظام لا يعدّلها المساعد. أنشئ دورًا جديدًا بدلًا منه.'));
        }
        $d = $this->validate($a, ['name' => [$role ? 'sometimes' : 'required', 'string', 'max:60'], 'permissions' => [$role ? 'sometimes' : 'required', 'array'], 'permissions.*' => ['string', Rule::in(Role::keys())],
            'max_discount_percent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100']]);
        if (isset($d['permissions'])) {
            $blocked = array_intersect($d['permissions'], ['settings', ...Role::RESTRICTED]);
            $blocked && throw new RuntimeException(__('المساعد لا يمنح هذه الصلاحيات: :list. يمنحها المالك من صفحة الأدوار.', ['list' => implode('، ', $blocked)]));
            $d['permissions'] = array_values(array_unique($d['permissions']));
        }
        if (array_key_exists('max_discount_percent', $d) && $d['max_discount_percent'] !== null) {
            $d['max_discount_percent'] = round((float) $d['max_discount_percent'], 2);
        }
        $d || throw new RuntimeException(__('لا يوجد ما يُعدَّل.'));
        if ($role) {
            return $this->modelChange('save_role', 'role', $role, $d, $a, __('تعديل الدور «:name»', ['name' => $role->name]));
        }
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'role' => $d];
        }
        $change = Changes::record($this->grant, 'save_role', $a['summary'] ?? __('دور جديد «:name»', ['name' => $d['name']]), 'role', null, null, $d + ['establishment_id' => $est, 'is_system' => false]);

        return $this->changeResult($change) + ['role' => $d];
    }

    // ───────────── الإعدادات العامة ─────────────

    private function getBusinessSettings(): array
    {
        $e = $this->grant->establishment;

        return ['name' => $e->name, 'name_en' => $e->name_en, 'brand_name' => $e->brand_name, 'brand_name_en' => $e->brand_name_en, 'address' => $e->address, 'currency' => $e->currency,
            'vat_rate' => (float) $e->vat_rate, 'prices_include_vat' => (bool) $e->prices_include_vat, 'vat_number' => $e->vat_number, 'cr_number' => $e->cr_number, 'business_mode' => $e->business_mode,
            // فئات النشاط المسموحة من المنصة (TAS-2972): لا يُقترح نشاط من فئة مقفلة
            'activity_access' => ['locked' => \App\Platform\ActivityAccess::locked($e), 'allowed_sectors' => array_map(fn ($k) => __(\App\Support\ActivityCatalog::SECTORS[$k]['label']), \App\Platform\ActivityAccess::sectors($e)),
                // TAS-3141: لا تغيّر النشاط مباشرة؛ التاجر يرسل طلبًا من «بيانات المنشأة ← النشاط»
                'change_by_request' => \App\Platform\ActivityAccess::frozen($e), 'pending_requests' => $e->sectorRequests()->where('status', 'pending')->get()->map->summary()->all()],
            'logo' => ($e->settings['invoice']['logo'] ?? null) ? Storage::disk('public')->url($e->settings['invoice']['logo']) : null];
    }

    private function updateBusinessSettings(array $a): array
    {
        $est = $this->grant->establishment;
        $d = $this->validate($a, ['name' => ['sometimes', 'string', 'max:255'], 'name_en' => ['sometimes', 'nullable', 'string', 'max:255'], 'brand_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'brand_name_en' => ['sometimes', 'nullable', 'string', 'max:255'], 'vat_number' => ['sometimes', 'nullable', 'digits:15'], 'cr_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address' => ['sometimes', 'array'], 'address.building_number' => ['nullable', 'digits:4'], 'address.additional_number' => ['nullable', 'digits:4'], 'address.postal_code' => ['nullable', 'digits:5']]);
        if (is_array($a['address'] ?? null)) {
            $d['address'] = array_merge((array) $est->address, array_intersect_key((array) $a['address'], array_flip(['city', 'district', 'street', 'building_number', 'additional_number', 'postal_code', 'short_address'])));
        }
        $d || throw new RuntimeException(__('لا يوجد ما يُعدَّل.'));

        return $this->estChange('update_business_settings', $d, $a, __('بيانات المنشأة'), fn () => $this->getBusinessSettings());
    }

    // ───────────── مناطق التوصيل ─────────────

    private function zoneOut(OnlineStoreZone $z): array
    {
        return ['id' => $z->public_id, 'name' => $z->name, 'areas' => $z->areas, 'fee' => (float) $z->fee, 'min_order' => $z->min_order !== null ? (float) $z->min_order : null,
            'free_over' => $z->free_over !== null ? (float) $z->free_over : null, 'eta_minutes' => $z->eta_minutes, 'is_active' => (bool) $z->is_active];
    }

    private function listShippingZones(array $a): array
    {
        $store = $this->store($a);

        return ['store' => $store->public_id, 'delivery' => (bool) $store->delivery, 'zones' => OnlineStoreZone::where('online_store_id', $store->id)->orderBy('sort')->get()->map(fn ($z) => $this->zoneOut($z))->all()];
    }

    private function saveShippingZone(array $a): array
    {
        $store = $this->store($a);
        $zone = ! empty($a['zone']) ? (OnlineStoreZone::where('online_store_id', $store->id)->where('public_id', $a['zone'])->first() ?? throw new RuntimeException(__('المنطقة غير موجودة.'))) : null;
        if ($zone && ! empty($a['remove'])) {
            if (! empty($a['dry_run'])) {
                return ['dry_run' => true, 'removed' => $this->zoneOut($zone)];
            }
            $change = Changes::record($this->grant, 'save_shipping_zone', $a['summary'] ?? __('حذف منطقة التوصيل «:name»', ['name' => $zone->name]), 'zone', $zone->id, $zone->getAttributes(), null);

            return $this->changeResult($change);
        }
        $d = $this->validate($a, ['name' => [$zone ? 'sometimes' : 'required', 'string', 'max:120'], 'areas' => ['sometimes', 'nullable', 'string', 'max:2000'], 'fee' => [$zone ? 'sometimes' : 'required', 'numeric', 'min:0', 'max:100000'],
            'min_order' => ['sometimes', 'nullable', 'numeric', 'min:0'], 'free_over' => ['sometimes', 'nullable', 'numeric', 'min:0'], 'eta_minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'], 'is_active' => ['sometimes', 'boolean']]);
        $d || throw new RuntimeException(__('لا يوجد ما يُعدَّل.'));
        if ($zone) {
            return $this->modelChange('save_shipping_zone', 'zone', $zone, $d, $a, __('تعديل منطقة التوصيل «:name»', ['name' => $zone->name]));
        }
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'zone' => $d];
        }
        $state = $d + ['online_store_id' => $store->id, 'is_active' => $d['is_active'] ?? true, 'sort' => (int) OnlineStoreZone::where('online_store_id', $store->id)->max('sort') + 1];
        $change = Changes::record($this->grant, 'save_shipping_zone', $a['summary'] ?? __('منطقة توصيل جديدة «:name»', ['name' => $d['name']]), 'zone', null, null, $state);

        return $this->changeResult($change) + ['zone' => $d];
    }

    // ───────────── مساعدات ─────────────

    private function branchByRef(?string $ref): ?Branch
    {
        return $ref ? Branch::where('establishment_id', $this->grant->establishment_id)->where('public_id', $ref)->first() : null;
    }

    private function ownProduct(string $ref): Product
    {
        return Product::where('establishment_id', $this->grant->establishment_id)->where('public_id', $ref)->first() ?? throw new RuntimeException(__('المنتج غير موجود: :id', ['id' => $ref]));
    }

    /** تعديل حقول سجل واحد بمعاينة وتراجع */
    private function modelChange(string $tool, string $type, $model, array $after, array $a, string $summary): array
    {
        $before = array_intersect_key($model->getAttributes(), $after);
        $before = collect($before)->map(fn ($v, $k) => $model->hasCast($k, ['array', 'json']) && is_string($v) ? json_decode($v, true) : $v)->all();
        if (! empty($a['dry_run'])) {
            return ['dry_run' => true, 'before' => $before, 'after' => $after];
        }
        $change = Changes::record($this->grant, $tool, $a['summary'] ?? $summary, $type, $model->id, $before, $after);

        return $this->changeResult($change) + ['after' => $after];
    }

    /** تعديل إعدادات المنشأة بمسارات (settings.x.y أو أعمدة المنشأة) بمعاينة وتراجع */
    private function estChange(string $tool, array $after, array $a, string $summary, callable $out): array
    {
        $est = $this->grant->establishment;
        $before = Changes::base($this->grant, 'establishment', $est->id, fn () => Changes::estPaths($est, array_keys($after)));
        $before = array_intersect_key((array) $before + Changes::estPaths($est, array_keys($after)), $after);
        if (! empty($a['dry_run'])) {
            $copy = $est->replicate();
            Changes::applyEstPaths($copy, $after);
            $real = $this->grant->getRelation('establishment');
            $this->grant->setRelation('establishment', $copy);
            try {
                return ['dry_run' => true, 'result' => $out()];
            } finally {
                $this->grant->setRelation('establishment', $real);
            }
        }
        $change = Changes::record($this->grant, $tool, $a['summary'] ?? $summary, 'establishment', $est->id, $before, $after);
        $this->grant->unsetRelation('establishment');

        return $this->changeResult($change) + ['result' => $out()];
    }
}
