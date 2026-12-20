<?php

namespace App\Support;

use App\Models\AddonPrice;
use App\Models\AddonSubscription;
use App\Models\Establishment;
use App\Models\OnlineStore;
use Illuminate\Support\Once;
use Illuminate\Support\Str;

/**
 * الإضافات: مزايا اختيارية تفعّلها المنشأة من «الإعدادات ← الإضافات»، فتظهر شاشاتها في القائمة.
 * الأساس (البيع والفواتير والعملاء والمخزون والمشتريات والصندوق والتقارير) يعمل دائمًا.
 * establishments.addons = قائمة المفاتيح المفعّلة، وnull = الكل (المنشآت القائمة قبل هذا القسم).
 */
final class Addons
{
    /** key => [الاسم، الوصف، التصنيف، الأيقونة، بادئات أسماء المسارات] */
    public const ALL = [
        'online_store' => ['المتجر الإلكتروني', 'متجر إلكتروني لمنشأتك، وربط زد وسلة، وطلبات التوصيل والاستلام بحالاتها.', 'المبيعات',
            'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5', ['online-stores.', 'integrations.', 'online-orders.']],
        'restaurant' => ['المطعم والمقهى', 'الطاولات، وطلبات المحلي والسفري والتوصيل، وإرسال الطلب إلى المطبخ وطباعته، وشاشة المطبخ. تعمل في الفروع التي نشاطها «مطاعم».', 'المبيعات',
            'M7 3v8a2 2 0 002 2v8M5 3v5a2 2 0 002 2M9 3v5a2 2 0 01-2 2M17 21V3c-2 0-4 2-4 6v5h4', ['restaurant.', 'kitchen.']],
        'digital_menu' => ['المنيو الإلكتروني للتجزئة', 'منيو إلكتروني برمز QR لفروع البقالة والميني ماركت والسوبرماركت: صور ووصف ومسببات حساسية وأحجام وفيديو لكل صنف، والطلب استلامًا أو توصيلًا يصل طلبًا إلكترونيًا.', 'المبيعات',
            'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 18h2v2h-2zM14 18h2v2h-2zM18 14h2v2h-2z', []],
        'messages' => ['المراسلة مع العملاء', 'صندوق رسائل للمتجر: يراسلك العميل من المتجر الإلكتروني أو من صفحة طلبه، وترد عليه بمرفقات وردود جاهزة، مع إسناد المحادثة إلى موظف وإغلاقها، ويصله الرد برسالة نصية أو بريد.', 'المبيعات',
            'M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12zM8 10h8M8 14h5', ['inbox.']],
        'loyalty' => ['برنامج الولاء', 'نقاط على كل شراء يستبدلها العميل خصمًا في نقطة البيع.', 'المبيعات',
            'M12 3l2.7 5.5 6 .9-4.4 4.2 1 6L12 16.8 6.7 19.6l1-6L3.3 9.4l6-.9z', ['loyalty.']],
        'gift_cards' => ['بطاقات الهدايا والقسائم', 'بيع بطاقات هدايا برصيد، وقسائم خصم، والدفع بها في نقطة البيع.', 'المبيعات',
            'M3 8h18v4H3zM5 12v8h14v-8M12 8v12M12 8c-1.5-3-5-3.5-5-1s3.5 1 5 1c1.5 0 5 1.5 5-1s-3.5-2-5 1', ['gift-cards.']],
        'deposits' => ['العربون والدفعات المقدمة', 'استلام عربون من العميل وخصمه من فاتورته لاحقًا.', 'المبيعات',
            'M12 8c-2 0-3 .9-3 2s1 2 3 2 3 .9 3 2-1 2-3 2m0-8V6m0 10v2M3 6h18v12H3z', ['deposits.']],
        'promotions' => ['العروض الترويجية', 'اشترِ واحصل، وخصومات بالوقت واليوم والكمية، تُطبَّق تلقائيًا في نقطة البيع.', 'المبيعات',
            'M7 7h.01M3 11V4a1 1 0 011-1h7l10 10-8 8L3 11z', ['promotions.']],
        'influencers' => ['المؤثرون والتسويق بالعمولة', 'كود خصم ورابط تتبع لكل مؤثر، وحملات بتكلفة الإعلان، وتقرير الزيارات والطلبات والمبيعات بعد المرتجعات والعملاء الجدد والعائد على الإعلان مع حكم واضح، وتسوية العمولة.', 'المبيعات',
            'M11 5L6 9H3v6h3l5 4zM15.5 8.5a5 5 0 010 7M18.5 5.5a9 9 0 010 13', ['influencers.']],
        'price_lists' => ['قوائم الأسعار ومجموعات العملاء', 'أسعار الجملة وكبار العملاء، وقائمة سعر لكل مجموعة.', 'المبيعات',
            'M4 6h16M4 12h10M4 18h7M17 15l2 2 4-4', ['price-lists.']],
        'warranty' => ['الضمانات ومراكز الصيانة', 'ضمان لكل صنف مبيع، ومطالبات الضمان، والوكلاء ومراكز الصيانة.', 'المبيعات',
            'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7zM9 12l2 2 4-4', ['warranty.']],
        'workshop' => ['الورشة وأوامر الشغل', 'استلام الأجهزة والمركبات للصيانة، وأوامر التفصيل لمحلات الخياطة بمقاسات العميل المحفوظة: أمر شغل بالمطلوب وتقرير الفني وصوره، وحالاته حتى التسليم، ثم فاتورة بالقطع والأجور.', 'المبيعات',
            'M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z', ['work-orders.']],
        'vehicles' => ['معرض السيارات', 'السيارات الجديدة والمستعملة بمواصفات منظمة في مجموعات يرتبها التاجر، وصور مصنفة (خارجية وداخلية ومحرك وعجلات وعيوب و360°) تتبدل مع اللون والفئة، ومزايا من مكتبة جاهزة، وحاسبة تمويل، وعربون للحجز.', 'المبيعات',
            'M5 17h14M5 17a2 2 0 104 0M15 17a2 2 0 104 0M3 17v-5l2-5h14l2 5v5M3 12h18', ['vehicles.']],
        'gifting' => ['الهدايا والورد', 'باقات وتنسيقات يصممها التاجر بخيارات مصورة وإضافات، وبطاقة إهداء بقوالب للطباعة واسم المرسل أو «مجهول»، وموعد تسليم للمُهدى إليه بنوافذ زمنية وسعة لكل نافذة، وجدول التوصيل، وصورة التسليم للمرسل، ومناسبات تظهر في المتجر خلال فترتها.', 'المبيعات',
            'M3 8h18v4H3zM5 12v9h14v-9M12 8v13M12 8S10.5 3 8 4s0 4 4 4zm0 0s1.5-5 4-4 0 4-4 4z', ['gifting.']],
        'rental' => ['إيجار المعدات', 'تأجير معدات البناء ومستلزمات المناسبات وغيرها: أسعار بالساعة واليوم والأسبوع والشهر، وتأمين لكل قطعة، وعقد بالتسليم والتوصيل والعربون والتمديد، وتقويم توفر يمنع الحجز المتداخل، والإرجاع بفحص الحالة ورسوم التأخير والتلف، وتقارير الاستغلال والمتأخرات.', 'المبيعات',
            'M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6M3 10l9-7 9 7', ['rentals.']],
        'appointments' => ['حجز المواعيد', 'صفحة حجز للعملاء حضوريًا أو عن بعد برابط فيديو: خدمات بمدة وسعر وعربون، ومقدمو خدمة (أطباء، ومصففون، ومستشارون…) بتقويم لكل منهم بساعات العمل والإجازات والفاصل والسعة، والدفع المسبق، والإلغاء وإعادة الجدولة بسياسة، والتذكير برسالة، وحالات الموعد.', 'المبيعات',
            'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zM9 15l2 2 4-4', ['appointments.']],
        'lab' => ['المختبر ومركز الأشعة', 'دليل الفحوص بالرمز ونوع العينة ومدة النتيجة والسعر والباقات، وطلب الفحص من الطبيب أو مباشرة بباركود لكل عينة وحالاتها، والنتائج بالقيم المرجعية حسب الجنس والعمر مع إبراز غير الطبيعي واعتمادها، وتقارير الأشعة بقوالب ومرفقات أو رابط PACS، وتقرير PDF يصل المريض برابط آمن أو واتساب.', 'المبيعات',
            'M9 3h6M10 3v6L4.5 18.5A2 2 0 006.2 21h11.6a2 2 0 001.7-2.5L14 9V3M7 15h10', ['lab.']],
        'medical' => ['لفين الطبي', 'للمجمعات الطبية والمستشفيات والعيادات: ملف المريض بالهوية والحساسية والأمراض المزمنة والمرفقات، والعيادات والأطباء بالتخصص والجدول ورسوم الكشف والمتابعة، والزيارة من الاستقبال إلى التشخيص والفاتورة، والتأمين الطبي بفئات البطاقات ونسبة التحمل وحدها والاستثناءات والموافقة المسبقة، وفاتورة تفصل حصة المريض عن حصة الشركة، ومطالبات بحالاتها تُسوّى في الدفاتر.', 'المبيعات',
            'M12 21s-7-4.4-7-10a4 4 0 017-2.6A4 4 0 0119 11c0 5.6-7 10-7 10zM12 9v4M10 11h4', ['medical.']],
        'discount_cards' => ['بطاقات الخصم', 'شبكة شركاء (محلات، ومطاعم، وعيادات، وصيدليات…) بفئات وفروع على الخريطة ومزايا لكل شريك، ودليل عام بالبحث والفلترة و«الأقرب مني»، وخطط عضوية تُباع من نقطة البيع والمتجر، وبطاقة رقمية برمز QR تُضاف إلى Apple Wallet أو Google Wallet، والتحقق وتسجيل الاستخدام عند الشريك برابط خاص، وتقارير المبيعات والاستخدام والتوفير.', 'المبيعات',
            'M3 7a2 2 0 012-2h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2zM3 10h18M7 15h3M15 14l2 2 3-3', ['discount-cards.']],
        'gym' => ['النادي الرياضي', 'للأندية والاستوديوهات الرياضية: باقات اشتراك بفئات (رجال، ونساء، وذهبي…) ومدد وحد زيارات وأيام تجميد وفروع، تُباع من نقطة البيع وبوابة المشتركين، والتمديد يضيف المدة بعد نهاية العضوية، والتجميد وفكّه، وأيام التعويض، والدخول الإلكتروني برمز QR متجدد وشاشة استقبال، وسجل الزيارات.', 'المبيعات',
            'M6 8v8M18 8v8M3 10v4M21 10v4M6 12h12', ['gym.']],
        'courier' => ['شركة الشحن والتوصيل', 'لشركات الشحن والتوصيل: شبكة الفروع ومراكز الفرز ونقاط الاستلام والخزائن الذكية بخاناتها على الخريطة، وأنواع الشحن ولكل نوع إعداده (طرود، ومستندات، ومبرد، ومجمد، وحيوانات)، وقوائم الأسعار بالمدن والوزن وعقود خاصة للتجار.', 'المبيعات',
            'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4zM6 10h5', ['courier.']],
        'tourist' => ['وضع السائح (بلا ضريبة)', 'فاتورة للسائح بلا ضريبة القيمة المضافة على السلع التي يخرج بها، باسمه ورقم جوازه وجنسيته، مع تحديد الأصناف التي تبقى عليها الضريبة. للمنشأة المسجلة في الضريبة.', 'المبيعات',
            'M12 21a9 9 0 100-18 9 9 0 000 18zM3.6 9h16.8M3.6 15h16.8M12 3a14 14 0 010 18M12 3a14 14 0 000 18', ['tourist.']],
        'price_checker' => ['معاينة الأسعار للعملاء', 'أجهزة لوحية أو شاشات بقارئ باركود في المعرض أو السوبرماركت يربطها التاجر بالفرع: يمسح العميل المنتج فيرى صورته وسعره بعد الضريبة والعرض الساري وتوفره، مع شاشة ترحيب يخصصها التاجر.', 'المبيعات',
            'M4 7V5a1 1 0 011-1h2M17 4h2a1 1 0 011 1v2M20 17v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2M7 8v8M10 8v8M13 8v8M16 8v8', ['price-checkers.']],
        'signage' => ['شاشات العرض الإعلانية', 'شاشة تلفزيون داخل المحل أو على الواجهة تفتح برابط واحد بملء الشاشة: بنرات بالصور والفيديو، والعروض بسعرها قبل الخصم وبعده، وقوائم أسعار أو منيو من تصنيفاتك بأسعارها الحالية، ونصوص ترويجية بألوان متجرك. تتبدّل الشرائح وحدها، وتتحدث الأسعار خلال دقيقة، وتستمر في العرض إن انقطع الإنترنت.', 'المبيعات',
            'M3 5h18v11H3zM8 20h8M12 16v4M7 9h5M7 12h3', ['display-screens.']],
        'serials' => ['الأرقام التسلسلية', 'تتبّع كل قطعة برقمها التسلسلي من الشراء إلى البيع.', 'المخزون',
            'M8 3h8a1 1 0 011 1v16a1 1 0 01-1 1H8a1 1 0 01-1-1V4a1 1 0 011-1zm2 15h4M10 7h4m-4 3h4', ['serials.']],
        'batches' => ['الدفعات وتواريخ الصلاحية', 'تتبّع الدفعات وتنبيهات قرب انتهاء الصلاحية والإتلاف.', 'المخزون',
            'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zm7 9v3m0-3h.01', ['batches.']],
        'scale' => ['الميزان وباركود الوزن', 'الأصناف الموزونة برقم الميزان، وقراءة ملصقات الميزان (الوزن أو السعر) في نقطة البيع.', 'المخزون',
            'M12 3v18M7 21h10M5 7h14M5 7l-3 7a3 3 0 006 0zM19 7l-3 7a3 3 0 006 0z', []],
        'recalls' => ['استدعاء المنتجات', 'استدعاء دفعة أو صنف معيب والوصول لكل من اشتراه.', 'المخزون',
            'M12 9v4M12 17h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z', ['recalls.']],
        'production' => ['التعبئة والإنتاج والإتلاف', 'تجميع الأصناف المركبة، والتعبئة، وتسجيل التالف.', 'المخزون',
            'M4 7l8-4 8 4-8 4zM4 7v10l8 4 8-4V7M12 11v10', ['stock-orders.']],
        'smart_purchasing' => ['الطلبيات الذكية والموسمية', 'اقتراح الطلبيات حسب البيع والحد الأدنى، وتحليل موسمية المبيعات.', 'المشتريات',
            'M13 2L4 14h7l-1 8 9-12h-7z', ['smart-reorder.', 'seasonality.']],
        'cheques' => ['الشيكات', 'استلام الشيكات وإصدارها، وتحصيلها وارتدادها.', 'الصندوق',
            'M3 6h18v12H3zM7 10h6M7 14h3M15 14h3', ['cheques.']],
        'accounting' => ['المحاسبة المتقدمة', 'دفتر اليومية ودليل الحسابات والقوائم المالية (القيود تُسجَّل دائمًا، وهذه شاشاتها).', 'الإدارة',
            'M5 3h14v18H5zM8 7h8M8 11h2M12 11h2M8 15h2M12 15h2M16 11v6', ['accounting.']],
        'hr' => ['الموارد البشرية', 'الموظفون والحضور والإجازات والسلف ومسيرات الرواتب ونهاية الخدمة.', 'الإدارة',
            'M4 7h16v13H4zM9 7V4h6v3M12 13a2 2 0 100-4 2 2 0 000 4zM8 18a4 4 0 018 0', ['hr.']],
    ];

    /**
     * متجر إضافات المتجر الإلكتروني: تُفعَّل لكل متجر من «إعدادات المتجر ← الإضافات» (online_stores.addons، وnull = STORE_DEFAULT).
     * key => [الاسم، الوصف، التصنيف، الأيقونة، متاحة الآن]. المدفوعة منها بسعر في /admin/addons واشتراك المنشأة كباقي الإضافات.
     */
    public const STORE = [
        'store_shipping' => ['شركات الشحن', 'ربط سمسا وأرامكس وسبل وغيرها: سعر الشحن عند إتمام الطلب، وإنشاء البوليصة ورقم التتبع وطباعتها، وتحديث حالة الشحنة في صفحة تتبع الطلب.', 'الشحن والتوصيل',
            'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z', true],
        'store_coupons' => ['كوبونات الخصم', 'خانة «كود الخصم» في السلة لعروض الكود من «العروض الترويجية»، بحد الاستخدام والمدة.', 'التسويق',
            'M7 7h.01M3 11V4a1 1 0 011-1h7l10 10-8 8L3 11z', true],
        'store_online_payment' => ['مدى والبطاقات، Apple Pay', 'مدى وفيزا وماستركارد، ومعها Apple Pay في الأجهزة التي تدعمه. بحساب المنصة (تسويات أسبوعية) أو بحسابك لدى بوابة الدفع.', 'الدفع',
            'M3 6h18v12H3zM3 10h18M7 15h3', true],
        'store_bnpl' => ['تابي وتمارا', 'تقسيط قيمة الطلب على دفعات للعميل، والمبلغ كاملًا للمتجر.', 'الدفع',
            'M4 6h16v12H4zM8 12h.01M12 12h.01M16 12h.01', true],
        'store_lfeen_pay' => ['LFEEN Pay', 'رابط دفع جاهز للطلب يرسله العميل أو المتجر لقريب أو صديق: يرى الطلب بصوره وإجماليه ويدفع دون حساب، بالطرق التي تحددها، مرة واحدة.', 'الدفع',
            'M10 14a5 5 0 007 0l3-3a5 5 0 00-7-7l-1 1M14 10a5 5 0 00-7 0l-3 3a5 5 0 007 7l1-1', true],
        'store_abandoned_cart' => ['السلة المتروكة', 'حفظ سلة العميل المسجّل، وشاشة بالسلال المتروكة وقيمتها، وتذكير برسالة نصية أو واتساب برابط يستعيد السلة وكود خصم اختياري، وتذكير تلقائي مرة أو مرتين.', 'التسويق',
            'M3 3h2l2.4 12h11l2-8H6M9 20h.01M18 20h.01', true],
    ];

    /** ما يبدأ به المتجر قبل أن يختار من إضافاته */
    public const STORE_DEFAULT = ['store_coupons']; // تقييمات المنتجات ليست إضافة: أساسية في كل متجر ولا تُوقف (TAS-3031)

    /** كل الإضافات (للأسماء والأسعار والاشتراك) */
    public static function catalog(): array
    {
        return self::ALL + self::STORE;
    }

    /** اسم الإضافة للعرض */
    public static function name(string $key): string
    {
        return self::catalog()[$key][0] ?? $key;
    }

    /** إضافات المتجر المفعّلة: المتاحة الآن، والمدفوعة منها باشتراك فعّال @return list<string> */
    public static function storeEnabled(OnlineStore $store): array
    {
        $est = $store->establishment;

        return array_values(array_filter($store->addons ?? self::STORE_DEFAULT,
            fn ($k) => (self::STORE[$k][4] ?? false) && (! self::isPaid($k) || self::subscribed($est, $k)) && AddonPolicy::usable($est, $k)));
    }

    public static function storeOn(OnlineStore $store, string $key): bool
    {
        return in_array($key, self::storeEnabled($store), true);
    }

    /** ما تبدأ به المنشأة الجديدة، وتضيف الباقي من قسم الإضافات */
    public const STARTER = ['promotions'];

    /** ما يضاف لنشاط تأجير المعدات عند التسجيل */
    public const STARTER_RENTAL = ['rental', 'deposits'];

    /** ما تبدأ به شركة الشحن والتوصيل عند التسجيل (TAS-3370) */
    public const STARTER_COURIER = ['courier'];

    /** ما يبدأ به المطعم أو المقهى عند التسجيل */
    public const STARTER_RESTAURANT = ['restaurant', 'promotions'];

    /** محل الخياطة: أوامر التفصيل بالمقاسات (الورشة) والعربون */
    public const STARTER_TAILORING = ['workshop', 'deposits'];

    /** معرض السيارات: قسم السيارات، والعربون، والأرقام التسلسلية (رقم الهيكل) */
    public const STARTER_VEHICLES = ['vehicles', 'deposits', 'serials', 'promotions'];

    /** محل الهدايا والورد: الإضافة والعروض */
    public const STARTER_GIFTS = ['gifting', 'promotions'];

    /** @return list<string> */
    public static function enabled(?Establishment $est): array
    {
        $on = $est?->addons;

        return $on === null ? array_keys(self::ALL) : array_values(array_intersect(array_keys(self::ALL), $on));
    }

    /** اختارها التاجر صراحة (لا تُحسب «الكل» للمنشآت القديمة null) — مثل الورشة تفتح «مركز صيانة» لأي نشاط */
    public static function chosen(?Establishment $est, string $key): bool
    {
        return is_array($est?->addons) && in_array($key, $est->addons, true);
    }

    /** مفعّلة للمنشأة، والمدفوعة منها تحتاج اشتراكًا فعّالًا فيها */
    public static function on(?Establishment $est, string $key): bool
    {
        if (! isset(self::ALL[$key])) {
            return true;
        }

        // سياسة المنصة (TAS-3074): الموقوفة أو غير المتاحة للمنشآت الجديدة لا تعمل
        return in_array($key, self::enabled($est), true) && (! self::isPaid($key) || self::subscribed($est, $key)) && AddonPolicy::usable($est, $key);
    }

    /** أسعار الإضافات المدفوعة: key => AddonPrice (ما ليس له سعر فهو ضمن الاشتراك) */
    public static function prices(): array
    {
        return once(fn () => AddonPrice::query()->get()->keyBy('addon_key')->all());
    }

    public static function price(string $key, string $cycle): float
    {
        return (self::prices()[$key] ?? null)?->price($cycle) ?? 0.0;
    }

    /** المدد المتاحة للإضافة المدفوعة: once للشراء مرة واحدة، أو monthly/yearly للاشتراك @return list<string> */
    public static function cycles(string $key): array
    {
        return array_values(array_filter(['once', 'monthly', 'yearly'], fn ($c) => self::price($key, $c) > 0));
    }

    /** تُظهر شاشات الإضافة للمنشأة (أو تفعّلها في متاجرها إن كانت إضافة متجر) بعد الدفع أو بدء التجربة */
    public static function enableFor(Establishment $est, string $key): void
    {
        if (isset(self::STORE[$key])) {
            OnlineStore::query()->where('establishment_id', $est->id)->get()->each(fn ($s) => $s->update(['addons' => array_values(array_unique([...($s->addons ?? self::STORE_DEFAULT), $key]))]));
        } elseif (! in_array($key, $list = self::enabled($est), true)) {
            $est->update(['addons' => [...$list, $key]]);
        }
        Once::flush(); // Addons::subscription محفوظة لهذا الطلب
    }

    /** نموذج التسعير (TAS-2882): free | once | recurring — والمدفوع بلا سعر يُعامل مجانيًا */
    public static function model(string $key): string
    {
        return self::isPaid($key) ? (self::prices()[$key]->model ?? 'free') : 'free';
    }

    /** أيام التجربة المجانية للإضافة المدفوعة (0 = بلا تجربة) */
    public static function trialDays(string $key): int
    {
        return self::isPaid($key) ? (int) (self::prices()[$key]->trial_days ?? 0) : 0;
    }

    /** للمنشأة أن تجرّبها: إضافة مدفوعة لها تجربة، ولم تجربها المنشأة ولم تدفع لها من قبل */
    public static function canTrial(?Establishment $est, string $key): bool
    {
        $sub = self::subscription($est, $key);

        return $est && self::trialDays($key) > 0 && AddonPolicy::of($key)['trial'] && AddonPolicy::offered($est, $key)
            && (! $sub || ($sub->trial_ends_at === null && $sub->cycle === 'free'));
    }

    public static function isPaid(string $key): bool
    {
        return self::cycles($key) !== [];
    }

    /** اشتراك المنشأة في الإضافة المدفوعة (فعّال أو منتهٍ) */
    public static function subscription(?Establishment $est, string $key): ?AddonSubscription
    {
        if (! $est) {
            return null;
        }
        $id = $est->id;
        $all = once(fn () => AddonSubscription::query()->where('establishment_id', $id)->get()->keyBy('addon_key')->all());

        return $all[$key] ?? null;
    }

    /** لها حق مدفوع فعّال: شراء أو اشتراك أو تجربة (تفعيلها أيام كانت مجانية لا يكفي إن صارت مدفوعة) */
    public static function subscribed(?Establishment $est, string $key): bool
    {
        if ($est?->is_demo) {
            return true; // المنشأة التجريبية (TAS-3043): الإضافات المدفوعة متاحة لها بلا اشتراك
        }
        $sub = self::subscription($est, $key);

        return $sub !== null && $sub->cycle !== 'free' && $sub->isActive();
    }

    /** الإضافة التي يتبع لها المسار (بالبادئة)، أو null لشاشات الأساس */
    public static function forRoute(?string $name): ?string
    {
        if (! $name || self::isPaymentRoute($name) || in_array($name, self::OPEN_ROUTES, true)) {
            return null;
        }
        foreach (self::ALL as $key => $a) {
            foreach ($a[4] as $prefix) {
                if (str_starts_with($name, $prefix) || $name === rtrim($prefix, '.')) {
                    return $key;
                }
            }
        }

        return null;
    }

    /**
     * الدفع الإلكتروني ومحفظته للمنشأة كلها (TAS-3233): يُدار من «الإعدادات ← الدفع الإلكتروني» دون إضافة المتجر الإلكتروني،
     * فمساراته (وأسماؤها القديمة تحت online-stores.) لا تتبع تلك الإضافة. تفعيل الإضافات يُقصر على إضافات الدفع في الكونترولر.
     */
    public const PAYMENT_ROUTES = ['online-payments.', 'online-stores.payments', 'online-stores.lfeen-pay.', 'online-stores.pos-link.', 'online-stores.wallet', 'online-stores.payouts'];

    public static function isPaymentRoute(string $name): bool
    {
        return Str::startsWith($name, self::PAYMENT_ROUTES);
    }

    /** مسارات تفتح دائمًا: سند عربون الطلب المسبق يُقبض دون إضافة «العربون» (TAS-3661) */
    public const OPEN_ROUTES = ['deposits.voucher'];

    /** شاشات تشترك فيها إضافتان: تفتح بأي منهما (إضافات الأصناف للمطعم ولمحل الهدايا، TAS-2934) */
    public const SHARED_ROUTES = ['restaurant.modifiers.' => ['restaurant', 'gifting']];

    /** true/false لشاشة مشتركة، وnull لغيرها */
    public static function sharedOn(?Establishment $est, ?string $route): ?bool
    {
        foreach (self::SHARED_ROUTES as $prefix => $keys) {
            if ($route && str_starts_with($route, $prefix)) {
                return collect($keys)->contains(fn ($k) => self::on($est, $k));
            }
        }

        return null;
    }

    public static function routeOn(?Establishment $est, ?string $route): bool
    {
        if (($shared = self::sharedOn($est, $route)) !== null) {
            return $shared;
        }
        $key = self::forRoute($route);

        return $key === null || self::on($est, $key);
    }
}
