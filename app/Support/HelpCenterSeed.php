<?php

namespace App\Support;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Illuminate\Support\Facades\DB;

/**
 * محتوى البداية لمركز المساعدة (TAS-3748): الأقسام وأول المقالات بالعربية والإنجليزية.
 * يُضاف مرة واحدة إن كانت الأقسام فارغة، وبعدها تديره المنصة من /admin/help.
 */
class HelpCenterSeed
{
    /** [المعرّف، الاسم، الاسم بالإنجليزية، الوصف، الوصف بالإنجليزية، الأيقونة] */
    public const CATEGORIES = [
        ['getting-started', 'البدء مع لفين', 'Getting started', 'من إنشاء الحساب حتى أول عملية بيع.', 'From creating your account to your first sale.', 'rocket'],
        ['pos', 'نقطة البيع', 'Point of sale', 'البيع على الصندوق، والدفع، والمرتجعات، والأجهزة.', 'Selling at the register, payments, returns and devices.', 'pos'],
        ['online-store', 'المتجر الإلكتروني', 'Online store', 'تصميم المتجر، والطلبات، والمنتجات.', 'Store design, orders and products.', 'store'],
        ['shipping', 'الشحن والتوصيل', 'Shipping & delivery', 'شركات الشحن، ومناطق التوصيل، والبوالص.', 'Carriers, delivery zones and waybills.', 'truck'],
        ['payments', 'المدفوعات والمحفظة', 'Payments & wallet', 'طرق الدفع، ومحفظة المتجر، والتسويات.', 'Payment methods, store wallet and settlements.', 'wallet'],
        ['inventory', 'المخزون والمشتريات', 'Inventory & purchasing', 'الأصناف، والجرد، والتحويل، والموردون.', 'Products, stock counts, transfers and suppliers.', 'box'],
        ['verification', 'توثيق النشاط والوثائق الرسمية', 'Business verification & documents', 'السجل التجاري، ووثيقة العمل الحر، وشارات التوثيق.', 'Commercial registration, freelance document and trust badges.', 'badge'],
        ['account', 'الحساب والاشتراك', 'Account & subscription', 'الاشتراك، والمستخدمون، والصلاحيات.', 'Subscription, users and permissions.', 'user'],
    ];

    public static function run(): void
    {
        if (DB::table('help_categories')->exists()) {
            return;
        }
        $ids = [];
        foreach (self::CATEGORIES as $i => [$slug, $name, $nameEn, $desc, $descEn, $icon]) {
            $ids[$slug] = HelpCategory::create(['slug' => $slug, 'name' => $name, 'name_en' => $nameEn, 'description' => $desc,
                'description_en' => $descEn, 'icon' => $icon, 'sort' => $i + 1])->id;
        }
        foreach ([...self::articles(), self::intlArticle(), self::codeArticle()] as $i => $a) {
            self::addArticle($a, $ids[$a['help_category_id']], $i + 1);
        }
    }

    public static function addArticle(array $a, int $categoryId, ?int $sort = null): void
    {
        HelpArticle::create(array_merge($a, ['help_category_id' => $categoryId, 'status' => HelpArticle::PUBLISHED,
            'published_at' => now(), 'sort' => $sort ?? ((int) DB::table('help_articles')->max('sort') + 1)]));
    }

    /** مقالة «جاهزية الشحن الدولي» (TAS-3759)، ورابط «اعرف أكثر» في صفحتها */
    public const INTL_SLUG = 'international-shipping-readiness';

    public static function intlArticle(): array
    {
        return [
            'help_category_id' => 'shipping', 'slug' => self::INTL_SLUG, 'screens' => ['shipping.international'],
            'title' => 'جاهزية منتجاتك للشحن الدولي', 'title_en' => 'Getting your products ready for international shipping',
            'summary' => 'ما تحتاجه شركات الشحن والجمارك لكل منتج: رمز التنسيق الجمركي، والوزن، وبلد المنشأ، والوصف بالعربية والإنجليزية.',
            'summary_en' => 'What carriers and customs need for every product: the HS code, weight, country of origin, and an Arabic and English description.',
            'body' => <<<'MD'
الشحنة الدولية تمر بالجمارك في بلد الوصول، والجمارك تحتاج بيانات واضحة عن كل منتج فيها. وإذا نقصت هذه البيانات قد تتأخر الشحنة أو تُعاد إليك.

## البيانات المطلوبة لكل منتج

- **رمز التنسيق الجمركي (HS Code):** رقم دولي يصنّف نوع المنتج، ومنه تُحدَّد الرسوم والقيود. أول ستة أرقام موحدة في كل الدول، وقد تضيف الدولة أرقامًا بعدها حتى 12 رقمًا. مثال: العطور 330300، والتمور 080410، والهواتف الذكية 851713.
- **الوزن الفعلي:** وزن المنتج الواحد مع تغليفه. يُحسب منه وزن الشحنة وسعرها.
- **بلد المنشأ:** البلد الذي صُنع فيه المنتج أو أُنتج، لا البلد الذي اشتريته منه.
- **الوصف بالعربية والإنجليزية:** وصف مختصر يبيّن ما المنتج ومادته، فالجمارك في أغلب الدول تقرأ الإنجليزية.

## صفحة جاهزية الشحن الدولي

1. افتح **الشحن والتوصيل ← جاهزية الشحن الدولي**.
2. ترى منتجاتك المخزنية والأطقم، ونسبة جاهزية كل منتج: 20% لكل حقل من الحقول الخمسة.
3. ابحث عن رمز التنسيق باسم المنتج أو بالرقم، واختر من القائمة، أو اكتب رمزًا صحيحًا غير موجود فيها.
4. اكتب الوزن واختر الوحدة (جرام أو كيلوجرام)، واختر بلد المنشأ، ثم اضغط **حفظ** في السطر.
5. اضغط على شارة الوصف لتكتب الوصف بالعربية أو بالإنجليزية.

## التعبئة الجماعية والملفات

- حدد عدة منتجات، ثم املأ لها رمز التنسيق أو بلد المنشأ أو الوزن مرة واحدة.
- **التصدير** ينزّل ملف CSV بالبيانات الحالية. عدّله ثم ارفعه من **الاستيراد**، فتُحدَّث المنتجات برمز الصنف (SKU)، والخلية الفارغة لا تغيّر شيئًا.
- **سجل العمليات** يعرض كل تغيير: من غيّره، ومتى، والقيمة قبله وبعده، ومصدره (السطر، أو التعبئة الجماعية، أو الاستيراد).

> **نصيحة:** إن لم تعرف رمز منتجك، فابحث عنه في التعرفة الجمركية لهيئة الزكاة والضريبة والجمارك، أو اسأل شركة الشحن.
MD,
            'body_en' => <<<'MD'
An international shipment goes through customs in the destination country, and customs needs clear data on every product in it. Missing data can delay the shipment or send it back to you.

## What every product needs

- **HS code (Harmonized System):** an international number that classifies the product and drives duties and restrictions. The first six digits are the same everywhere; countries may add digits up to 12. Examples: perfumes 330300, dates 080410, smartphones 851713.
- **Actual weight:** the weight of one unit with its packaging. Shipment weight and price are calculated from it.
- **Country of origin:** where the product was made or produced, not where you bought it.
- **Arabic and English description:** a short description of what the product is and what it is made of. Customs in most countries reads English.

## The international shipping readiness page

1. Open **Shipping & delivery › International shipping readiness**.
2. You see your stock products and bundles, and each product's readiness: 20% for each of the five fields.
3. Search for the HS code by product name or number and pick it from the list, or type a valid code that is not listed.
4. Enter the weight and choose the unit (grams or kilograms), choose the country of origin, then press **Save** on the row.
5. Click a description chip to write the Arabic or English description.

## Bulk fill and files

- Select several products, then set the HS code, country of origin or weight for all of them at once.
- **Export** downloads a CSV with the current data. Edit it and upload it with **Import**: products are matched by SKU, and an empty cell changes nothing.
- **Activity log** lists every change: who made it, when, the value before and after, and its source (row, bulk fill or import).

> **Tip:** If you do not know your product's code, look it up in the ZATCA customs tariff, or ask your carrier.
MD,
            'faqs' => [
                ['q' => 'هل أحتاج هذه البيانات للشحن داخل المملكة؟', 'a' => 'لا، الشحن المحلي لا يحتاجها، لكن الوزن يحسّن دقة سعر الشحن في كل الأحوال.',
                    'q_en' => 'Do I need this data for shipping within Saudi Arabia?', 'a_en' => 'No, domestic shipping does not need it, but the weight makes shipping prices more accurate either way.'],
                ['q' => 'رمز منتجي غير موجود في القائمة، فماذا أفعل؟', 'a' => 'اكتبه كما هو: يُقبل أي رمز من 6 إلى 12 رقمًا.',
                    'q_en' => 'My product\'s code is not in the list. What should I do?', 'a_en' => 'Type it as it is: any code of 6 to 12 digits is accepted.'],
            ],
        ];
    }

    /** مقالة «الكود الخاص في المتجر» (TAS-3757)، ورابط «اطلع على الدليل» في المحرر المرئي */
    public const CODE_SLUG = 'store-custom-css-js';

    public static function codeArticle(): array
    {
        return [
            'help_category_id' => 'online-store', 'slug' => self::CODE_SLUG, 'screens' => ['online-stores.editor', 'online-stores.themes.index'],
            'title' => 'تخصيص متجرك بكود خاص (CSS أو JavaScript)', 'title_en' => 'Customizing your store with CSS and JavaScript',
            'summary' => 'متى تحتاج إلى الكود الخاص، وكيف تكتبه وتعاينه قبل النشر، وما الذي يُحذف منه للأمان، وكيف توقفه إن عطّل متجرك.',
            'summary_en' => 'When you need custom code, how to write and preview it before publishing, what is removed for safety, and how to switch it off if it breaks your store.',
            'body' => <<<'MD'
المحرر المرئي يكفي أغلب المتاجر: الألوان والخط وترتيب الأقسام وخيارات التصميم كلها بلا كود. والكود الخاص لما لا يغطيه المحرر، مثل تعديل دقيق في شكل عنصر، أو أداة من جهة أخرى تحتاج سكربتًا.

## من يستطيع تعديل الكود

- مالك الحساب دائمًا.
- أي مستخدم آخر يحتاج صلاحية **الكود الخاص في المتجر** من **المستخدمون والصلاحيات ← الأدوار**. لا تُمنح تلقائيًا مع صلاحية المتجر، لأن JavaScript يعمل في متصفح عميلك.

## كتابة CSS

1. افتح **المتجر الإلكتروني ← تصميم المتجر ← المحرر المرئي**، ثم اضغط أيقونة **تخصيص متقدم**.
2. اكتب الكود في خانة CSS، فيظهر أثره في المعاينة فورًا.
3. اضغط **حفظ التغييرات**، ثم **نشر** ليظهر لعملائك.

يعمل كود CSS في صفحات المتجر فقط، ولا يصل إلى لوحة التحكم ولا إلى المحرر نفسه. وحده الأقصى 50 كيلوبايت.

**ما يُحذف تلقائيًا للأمان:** الرمز `<` ووسم `</style>`، و`@import` من مصدر غير https، و`expression()`، والخاصيتان `behavior` و`-moz-binding`، وروابط `javascript:` و`data:text` داخل `url()`. وتظهر لك رسالة بما حُذف.

> **نصيحة:** استهدف العناصر بخصائص ثابتة مثل `[data-store-header]` و`.store-card`، فأسماء الكلاسات الأخرى قد تتغير مع تحديثات النظام.

## كتابة JavaScript

- فعّل **تشغيل كود JavaScript** ثم اكتب الكود. حده الأقصى 50 كيلوبايت.
- يعمل في صفحات التصفح فقط: الرئيسية والأقسام والمنتج والسلة والصفحات. ولا يعمل في صفحة إتمام الطلب ولا في صفحات الدفع ولا في حساب العميل، حمايةً لبيانات الدفع.
- أنت مسؤول عن الكود الذي تضيفه: سكربت من مصدر غير موثوق قد يسرق بيانات عملائك أو يبطئ متجرك أو يعطّله. لا تلصق كودًا لا تعرف مصدره.

## إن تعطّل المتجر بعد الكود

- أطفئ **تشغيل كود JavaScript** واحفظ وانشر، فيتوقف السكربت فورًا ويبقى محفوظًا لتصلحه.
- أو افتح المتجر بإضافة `?nocss=1` إلى رابطه، فيظهر في جلستك بلا الكود الخاص لتتأكد أن العطل منه.
- أو استعد نسخة سابقة من **الإصدارات** في المحرر.
MD,
            'body_en' => <<<'MD'
The visual editor covers most stores: colors, font, section order and design options need no code. Custom code is for what the editor does not cover, such as a precise tweak to an element, or a third-party tool that needs a script.

## Who can edit the code

- The account owner, always.
- Any other user needs the **Custom store CSS and JavaScript** permission from **Users & permissions › Roles**. It is not granted with the store permission, because JavaScript runs in your customer's browser.

## Writing CSS

1. Open **Online store › Store design › Visual editor**, then click the **Advanced** icon.
2. Type your code in the CSS box; the preview updates immediately.
3. Press **Save changes**, then **Publish** so your customers see it.

CSS runs on store pages only. It never reaches the dashboard or the editor itself. The limit is 50 KB.

**Removed automatically for safety:** the `<` character and the `</style>` tag, `@import` from a non-https source, `expression()`, the `behavior` and `-moz-binding` properties, and `javascript:` and `data:text` addresses inside `url()`. You see a message listing what was removed.

> **Tip:** Target elements by stable attributes such as `[data-store-header]` and `.store-card`; other class names may change with system updates.

## Writing JavaScript

- Turn on **Run JavaScript code**, then write your code. The limit is 50 KB.
- It runs on browsing pages only: home, categories, product, cart and pages. It never runs on checkout, payment pages or the customer account, to protect payment data.
- You are responsible for the code you add: a script from an untrusted source can steal your customers' data, slow down your store or break it. Never paste code you do not know.

## If your store breaks after adding code

- Turn off **Run JavaScript code**, save and publish. The script stops immediately and stays saved so you can fix it.
- Or open your store with `?nocss=1` added to its address: your session shows it without custom code, so you can confirm the code is the cause.
- Or restore an earlier version from **Versions** in the editor.
MD,
            'faqs' => [
                ['q' => 'هل يظهر الكود لعملائي قبل النشر؟', 'a' => 'لا. الحفظ يبقيه في مسودة الثيم، ويظهر لك وحدك في المعاينة حتى تضغط «نشر».',
                    'q_en' => 'Do my customers see the code before I publish?', 'a_en' => 'No. Saving keeps it in the theme draft, visible only to you in the preview until you press Publish.'],
                ['q' => 'هل لكل ثيم كوده الخاص؟', 'a' => 'نعم. الكود جزء من الثيم، فينتقل معه عند النسخ ويُستعاد مع نسخه السابقة.',
                    'q_en' => 'Does each theme have its own code?', 'a_en' => 'Yes. The code is part of the theme, so it is copied with it and restored with its earlier versions.'],
            ],
        ];
    }

    private static function articles(): array
    {
        return [
            [
                'help_category_id' => 'verification', 'slug' => 'commercial-registration', 'is_featured' => true, 'countries' => ['SA'],
                'screens' => ['structure', 'online-stores.design'],
                'title' => 'إصدار سجل تجاري إلكتروني', 'title_en' => 'Issuing an electronic commercial registration',
                'summary' => 'خطوات إصدار السجل التجاري من المركز السعودي للأعمال، ثم توثيقه في لفين لتظهر شارة التوثيق في متجرك.',
                'summary_en' => 'How to issue a commercial registration from the Saudi Business Center, then verify it on LFEEN so the trust badge appears on your store.',
                'video_url' => null,
                'body' => <<<'MD'
السجل التجاري هو الوثيقة التي تتيح لك ممارسة النشاط التجاري باسم منشأتك، ويُطلب لفتح الحساب البنكي التجاري وتفعيل الدفع الإلكتروني وشركات الشحن. يصدر إلكترونيًا بالكامل دون زيارة أي فرع.

## قبل أن تبدأ

- حساب في **النفاذ الوطني الموحد** (نفاذ) وتطبيقه على جوالك.
- العنوان الوطني لك أو لمقر المنشأة.
- اسم تجاري تختاره، وثلاثة أسماء بديلة احتياطًا.
- النشاط الذي ستمارسه (مثلًا: البيع بالتجزئة عبر الإنترنت).

## خطوات الإصدار

1. ادخل إلى **المركز السعودي للأعمال** (business.sa)، ثم «الخدمات الإلكترونية»، واختر **إصدار سجل تجاري**.
2. اضغط **بدء الخدمة**، وسجّل الدخول عبر نفاذ.
3. وافق على الشروط، ثم اضغط **التقديم على الخدمة**.
4. راجع بيانات المؤسسة، ثم اختر نوع الاسم التجاري: اسم محجوز، أو اسم قائم، أو اسم شخصي.
5. حدّد النشاط في المستويات الثلاثة. يُختار نشاط واحد في المستويين الأول والثاني، ويمكن اختيار أكثر من نشاط في المستوى الثالث.
6. أدخل مدينة السجل ورأس المال والسنة المالية.
7. أدخل بيانات الاتصال والعنوان الوطني، وفعّل خيار **أعمل في التجارة الإلكترونية** إن كنت ستبيع عبر متجر إلكتروني.
8. عيّن مدير المؤسسة، ثم راجع الملخص وأقرّ بصحة البيانات، واضغط **تقديم الطلب**.
9. تصلك فاتورة سداد في رسالة نصية. ادفعها من أي قناة سداد.
10. بعد السداد يصدر السجل، ويمكنك طباعته من المركز نفسه.

> **تنويه:** الرسوم تظهر في فاتورة السداد قبل الدفع، وتختلف حسب نوع المنشأة. والمرجع دائمًا ما يعرضه المركز السعودي للأعمال عند التقديم.

## توثيق السجل في لفين

1. من القائمة افتح **بيانات المنشأة**، ثم **تعديل المنشأة ← التوثيق**.
2. اكتب **الرقم الموحد** للسجل، ورابط التوثيق في منصة الأعمال إن وُجد، واحفظ.
3. تراجع إدارة المنصة البيانات. ويظهر في «تصميم المتجر ← التذييل» أنها **بانتظار الاعتماد**.
4. بعد الاعتماد اختر من «شارات التوثيق» ما يظهر في تذييل متجرك، فيراه العملاء ويطمئنون للشراء منك.

> **نصيحة:** إن كنت تعمل وحدك دون كيان تجاري، فقد تكفيك وثيقة العمل الحر بدل السجل التجاري. اقرأ مقالة «وثيقة العمل الحر».
MD,
                'body_en' => <<<'MD'
A commercial registration (CR) lets you run a business under your establishment's name. Banks, online payments and shipping carriers ask for it. It is issued fully online, with no branch visit.

## Before you start

- A **National Single Sign-On** (Nafath) account and its app on your phone.
- Your national address or the establishment's address.
- A trade name, plus three alternatives just in case.
- The activity you will practise (for example: online retail).

## Steps

1. Go to the **Saudi Business Center** (business.sa), open «E-services» and choose **Issue a commercial registration**.
2. Press **Start service** and sign in with Nafath.
3. Accept the terms, then press **Apply for the service**.
4. Review the establishment details, then choose the trade name type: reserved, existing or personal name.
5. Pick the activity on all three levels. One activity is allowed on levels one and two; several are allowed on level three.
6. Enter the registration city, the capital and the financial year.
7. Enter the contact details and national address, and tick **I work in e-commerce** if you will sell online.
8. Appoint the establishment manager, review the summary, confirm the data and press **Submit**.
9. A SADAD invoice reaches you by SMS. Pay it through any payment channel.
10. Once paid, the CR is issued and you can print it from the center.

> **Note:** The fee is shown on the SADAD invoice before you pay and depends on the establishment type. The Saudi Business Center is always the reference.

## Verifying your CR on LFEEN

1. From the menu open **Establishment details**, then **Edit establishment › Verification**.
2. Enter the CR **unified number** and, if you have one, the Business Platform verification link, then save.
3. The platform team reviews it. «Store design › Footer» shows it as **awaiting approval**.
4. After approval, choose under «Trust badges» what shows in your store footer, so customers buy with confidence.

> **Tip:** If you work alone without a company, a freelance document may be enough instead of a CR. Read «The freelance document».
MD,
                'faqs' => [
                    ['q' => 'هل يمكنني فتح متجر إلكتروني دون سجل تجاري؟', 'a' => 'نعم إن كانت لديك وثيقة عمل حر سارية، فهي تتيح للأفراد ممارسة العمل الحر. أما إن كان للنشاط كيان (متجر أو مركز) فيلزمه سجل تجاري.',
                        'q_en' => 'Can I open an online store without a CR?', 'a_en' => 'Yes, with a valid freelance document, which lets individuals work as freelancers. A business with an entity (a shop or a center) needs a CR.'],
                    ['q' => 'كم يستغرق ظهور شارة التوثيق في متجري؟', 'a' => 'تظهر بعد أن تعتمد إدارة المنصة البيانات، وترى حالتها في «تصميم المتجر ← التذييل».',
                        'q_en' => 'How long until the trust badge shows on my store?', 'a_en' => 'It shows once the platform team approves the data. You can follow its status in «Store design › Footer».'],
                    ['q' => 'هل أحتاج سجلًا تجاريًا لاستخدام نقطة البيع فقط؟', 'a' => 'نقطة البيع تعمل دون توثيق. لكن الفاتورة الضريبية والدفع الإلكتروني وشركات الشحن تحتاج بيانات منشأة موثقة.',
                        'q_en' => 'Do I need a CR just to use the POS?', 'a_en' => 'The POS works without verification. Tax invoices, online payments and shipping carriers need verified establishment details.'],
                ],
            ],
            [
                'help_category_id' => 'verification', 'slug' => 'freelance-document', 'countries' => ['SA'], 'screens' => ['structure'],
                'title' => 'وثيقة العمل الحر', 'title_en' => 'The freelance document',
                'summary' => 'متى تكفيك وثيقة العمل الحر بدل السجل التجاري، وكيف تصدرها، وكيف توثقها في لفين.',
                'summary_en' => 'When a freelance document is enough instead of a CR, how to issue it and how to verify it on LFEEN.',
                'body' => <<<'MD'
وثيقة العمل الحر تتيح للأفراد ممارسة نشاط مهني أو تجاري بأنفسهم دون كيان تجاري، مثل البيع عبر متجر إلكتروني صغير أو تقديم خدمة.

## لمن تصلح؟

- للأفراد الذين يعملون بأنفسهم في نشاط من الأنشطة المتاحة في منصة العمل الحر.
- إذا صار للنشاط كيان (محل أو مركز أو موظفون)، فيلزمه سجل تجاري.

## خطوات الإصدار

1. ادخل إلى **منصة العمل الحر** (freelance.sa)، وسجّل الدخول عبر نفاذ.
2. اختر المجال والنشاط الذي ستعمل فيه.
3. أكمل بياناتك، وادفع الرسوم إن وُجدت.
4. تصدر الوثيقة إلكترونيًا برقم يمكنك استخدامه مباشرة.

## توثيقها في لفين

1. افتح **بيانات المنشأة ← تعديل المنشأة ← التوثيق**، واختر نوع المنشأة «عمل حر».
2. اكتب **رقم الوثيقة** واحفظ.
3. بعد اعتماد إدارة المنصة تظهر شارة «وثيقة العمل الحر» في تذييل متجرك إن اخترتها.

> **تنبيه:** للوثيقة تاريخ انتهاء. أضفها في «الوثائق» ليصلك تنبيه قبل انتهائها.
MD,
                'body_en' => <<<'MD'
A freelance document lets individuals practise a professional or commercial activity on their own, without a company, such as selling through a small online store or offering a service.

## Who is it for?

- Individuals working on their own in one of the activities offered on the freelance platform.
- Once the business has an entity (a shop, a center or employees), it needs a commercial registration.

## Steps

1. Go to the **Freelance platform** (freelance.sa) and sign in with Nafath.
2. Choose the field and activity you will work in.
3. Complete your details and pay the fee if any.
4. The document is issued online with a number you can use right away.

## Verifying it on LFEEN

1. Open **Establishment details › Edit establishment › Verification** and choose the «Freelance» type.
2. Enter the **document number** and save.
3. After the platform team approves it, the «Freelance document» badge shows in your store footer if you choose it.

> **Warning:** The document has an expiry date. Add it under «Documents» to be reminded before it expires.
MD,
                'faqs' => [
                    ['q' => 'هل تحل الوثيقة محل السجل التجاري؟', 'a' => 'للفرد الذي يعمل بنفسه نعم. أما النشاط الذي له كيان فيحتاج سجلًا تجاريًا.',
                        'q_en' => 'Does the document replace a CR?', 'a_en' => 'For an individual working alone, yes. A business with an entity needs a CR.'],
                ],
            ],
            [
                'help_category_id' => 'getting-started', 'slug' => 'start-in-5-minutes', 'is_featured' => true, 'screens' => ['onboarding', 'dashboard'],
                'title' => 'ابدأ في 5 دقائق', 'title_en' => 'Start in 5 minutes',
                'summary' => 'معالج «ابدأ هنا» يرتب لك الإعداد في سبع خطوات: الهوية، والفروع، والأصناف، والدفع، وغيرها.',
                'summary_en' => 'The «Start here» wizard sets you up in seven steps: identity, branches, products, payments and more.',
                'body' => <<<'MD'
بعد التسجيل يفتح لك النظام معالج **ابدأ هنا**، وفيه سبع خطوات تجهز منشأتك للبيع. وترى تقدمك في لوحة التحكم حتى تكتمل.

## الخطوات

1. **هوية المنشأة**: الاسم، والشعار، وبيانات التواصل.
2. **الفروع**: فرعك الأول وموقعه وأوقات عمله.
3. **الأصناف**: أضف أصنافك يدويًا، أو استوردها من ملف، أو من مكتبة جاهزة.
4. **طرق الدفع**: النقد، والشبكة، والتحويل، والتقسيط.
5. **الصندوق والأجهزة**: الطابعة والقارئ ودرج النقود.
6. **الفريق**: أضف موظفيك بأدوارهم وصلاحياتهم.
7. **المتجر الإلكتروني** إن كنت ستبيع عبر الإنترنت.

> **نصيحة:** تستطيع تخطي أي خطوة والعودة إليها لاحقًا من «ابدأ هنا» في لوحة التحكم.
MD,
                'body_en' => <<<'MD'
After signing up, the system opens the **Start here** wizard: seven steps that get your business ready to sell. Your progress shows on the dashboard until you finish.

## Steps

1. **Identity**: name, logo and contact details.
2. **Branches**: your first branch, its location and opening hours.
3. **Products**: add them by hand, import a file or pick a ready library.
4. **Payment methods**: cash, card, bank transfer and instalments.
5. **Register and devices**: printer, scanner and cash drawer.
6. **Team**: add your staff with their roles and permissions.
7. **Online store**, if you sell online.

> **Tip:** You can skip any step and come back to it later from «Start here» on the dashboard.
MD,
                'faqs' => [],
            ],
            [
                'help_category_id' => 'shipping', 'slug' => 'enable-carriers', 'is_featured' => true, 'screens' => ['shipping.index'],
                'title' => 'تفعيل شركات الشحن وتحديد أسعارك', 'title_en' => 'Enabling carriers and setting your prices',
                'summary' => 'فعّل الشركات التي تتعامل معها من «شركات الشحن»، وحدد السعر الذي يدفعه عميلك، وتابع ربحك في كل شحنة.',
                'summary_en' => 'Enable the carriers you work with from «Carriers», set what your customer pays, and see your profit on every shipment.',
                'body' => <<<'MD'
قسم **الشحن والتوصيل** مستقل في القائمة، لأن الشحن قد يكون من متجرك الإلكتروني أو من محلك.

## كيف يعمل؟

- المنصة تتيح شركات الشحن الفعلية بأسعار متفق عليها، وتُخصم تكلفة كل شحنة من محفظة متجرك.
- أنت تفعّل الشركات التي تريدها فقط، وتحدد السعر الذي يدفعه عميلك، فيظهر لك ربحك في كل شحنة.
- الشركات مجمّعة حسب نوع الخدمة: سريع، واعتيادي، واقتصادي، ومبرّد، ودولي.

## الخطوات

1. افتح **الشحن والتوصيل ← شركات الشحن**.
2. اختر نوع الخدمة، ثم اضغط على الشركة لتفتح لوحتها.
3. راجع **التكلفة عليك**: الوزن الأساسي، والكيلوجرام الإضافي، ومدة التوصيل.
4. اكتب **سعرك للعميل**، وراجع ملخص التسعير، ثم فعّل الشركة.
5. من **مناطق التوصيل** اختر الشركات التي توصل لكل منطقة.

> **تنويه:** لكي تُصدر البوليصة يجب أن يكون في محفظة المتجر رصيد يغطي تكلفة الشحنة.
MD,
                'body_en' => <<<'MD'
**Shipping & delivery** is its own section in the menu, because you may ship from your online store or from your shop.

## How it works

- The platform offers real carriers at negotiated prices, and each shipment's cost is charged to your store wallet.
- You enable only the carriers you want and set what your customer pays, so you see your profit on every shipment.
- Carriers are grouped by service: express, standard, economy, cold chain and international.

## Steps

1. Open **Shipping & delivery › Carriers**.
2. Choose a service, then click a carrier to open its panel.
3. Review **your cost**: base weight, extra kilogram and delivery time.
4. Enter **your price to the customer**, check the pricing summary, then enable the carrier.
5. Under **Delivery zones**, choose the carriers that deliver to each zone.

> **Note:** To issue a waybill, your store wallet needs enough balance to cover the shipment.
MD,
                'faqs' => [
                    ['q' => 'لماذا لا أرى كل الشركات؟', 'a' => 'ترى الشركات التي أتاحتها المنصة فقط. وإن احتجت شركة غير موجودة فاطلبها من «دعم المنصة».',
                        'q_en' => 'Why don\'t I see every carrier?', 'a_en' => 'You only see the carriers the platform offers. If you need another one, ask through «Platform support».'],
                    ['q' => 'هل أستطيع استخدام حسابي الخاص لدى شركة الشحن؟', 'a' => 'نعم، اربطه من «إدارة عمليات الشحن» في صفحة شركات الشحن، فتُحاسبك الشركة مباشرة.',
                        'q_en' => 'Can I use my own carrier account?', 'a_en' => 'Yes, link it from «Shipping operations» on the carriers page, and the carrier bills you directly.'],
                ],
            ],
            [
                'help_category_id' => 'shipping', 'slug' => 'delivery-zones', 'screens' => ['shipping.zones'],
                'title' => 'مناطق التوصيل: من يوصل لكل منطقة؟', 'title_en' => 'Delivery zones: who delivers where?',
                'summary' => 'حدد لكل منطقة شركات الشحن التي توصل إليها، أو مندوب متجرك برسومه.',
                'summary_en' => 'Choose, for each zone, the carriers that deliver there, or your own driver with a fee.',
                'body' => <<<'MD'
المنطقة مجموعة مدن توصل إليها بطريقة واحدة. والعميل في مدن المنطقة لا يرى إلا طرق التوصيل التي حددتها لها.

## إضافة منطقة

1. افتح **الشحن والتوصيل ← مناطق التوصيل**، واضغط **+ منطقة**.
2. اكتب اسم المنطقة واختر مدنها. العميل الذي عنوانه في إحدى هذه المدن تُختار له المنطقة تلقائيًا.
3. في «من يوصل لهذه المنطقة؟» اختر:
   - **شركات الشحن**: كلها، أو شركات محددة. وكل شركة بسعرها، فلا رسوم للمنطقة.
   - **مندوب المتجر**: برسوم التوصيل ومدته.
4. احفظ.

> **تنبيه:** المنطقة التي ليس فيها شركات ولا مندوب لا تُحفظ، لأن العميل فيها لن يجد طريقة توصيل.
MD,
                'body_en' => <<<'MD'
A zone is a group of cities you deliver to the same way. Customers in those cities only see the delivery options you set for the zone.

## Adding a zone

1. Open **Shipping & delivery › Delivery zones** and press **+ Zone**.
2. Name the zone and choose its cities.
3. Under «Who delivers to this zone?» choose:
   - **Carriers**: all of them or specific ones. Each carrier has its own price, so the zone has no fee.
   - **Store driver**: with a delivery fee and time.
4. Save.

> **Warning:** A zone with no carriers and no driver cannot be saved, because customers there would have no way to get their order.
MD,
                'faqs' => [],
            ],
            [
                'help_category_id' => 'pos', 'slug' => 'first-sale', 'is_featured' => true, 'screens' => ['pos'],
                'title' => 'أول عملية بيع في نقطة البيع', 'title_en' => 'Your first sale at the POS',
                'summary' => 'أضف الأصناف، وطبّق الخصم، واختر طريقة الدفع، واطبع الفاتورة.',
                'summary_en' => 'Add items, apply a discount, choose the payment method and print the invoice.',
                'body' => <<<'MD'
## الخطوات

1. افتح **نقطة البيع** واختر الصندوق.
2. أضف الصنف بالبحث باسمه، أو بمسح الباركود.
3. غيّر الكمية أو الوحدة من السطر، وأضف خصمًا على السطر (نسبة أو مبلغ) إن أردت.
4. اختر العميل إن كان البيع آجلًا أو ليكسب نقاط الولاء.
5. اضغط **الدفع**، واختر النقد أو الشبكة أو التحويل أو المحفظة أو التقسيط. ويمكنك تقسيم المبلغ على أكثر من طريقة.
6. تصدر الفاتورة الضريبية برقمها المتسلسل، وتُطبع أو تُرسل للعميل.

> **نصيحة:** اضغط «?» في أي شاشة لتفتح لوحة المساعدة وشرح الشاشة.
MD,
                'body_en' => <<<'MD'
## Steps

1. Open **Point of sale** and choose the register.
2. Add an item by searching its name or scanning its barcode.
3. Change the quantity or unit on the line, and add a line discount (percentage or amount) if needed.
4. Choose the customer for a credit sale or to earn loyalty points.
5. Press **Pay** and choose cash, card, transfer, wallet or instalments. You can split the amount across methods.
6. The tax invoice is issued with its sequential number, then printed or sent to the customer.

> **Tip:** Press «?» on any screen to open the help panel and that screen's guide.
MD,
                'faqs' => [
                    ['q' => 'كيف أعمل مرتجعًا؟', 'a' => 'من «الفواتير والمرتجعات» افتح الفاتورة الأصلية واختر الأصناف وكمياتها، فتعود الكمية إلى المخزون ويُسجَّل إشعار دائن.',
                        'q_en' => 'How do I make a return?', 'a_en' => 'From «Invoices & returns», open the original invoice and choose the items and quantities. Stock goes back and a credit note is recorded.'],
                ],
            ],
            [
                'help_category_id' => 'payments', 'slug' => 'payments-wallet', 'screens' => ['online-stores.wallet'],
                'title' => 'محفظة المدفوعات: المعلّق والمتاح والتسويات', 'title_en' => 'Payments wallet: pending, available and settlements',
                'summary' => 'أين تذهب مدفوعات عملاء متجرك الإلكتروني، ومتى تصبح متاحة، ومتى تُحوَّل إلى بنكك.',
                'summary_en' => 'Where your online customers\' payments go, when they become available and when they reach your bank.',
                'body' => <<<'MD'
**محفظة المدفوعات** تجمع مدفوعات عملاء متجرك الإلكتروني بالبطاقات أو بالتقسيط عبر حساب المنصة.

## مراحل المبلغ

1. **معلّق**: يبقى المبلغ معلّقًا حتى يكتمل الطلب، وتمضي مدة الحجز، ويصل من مزود الدفع.
2. **متاح**: بعدها يصبح المبلغ متاحًا للتحويل.
3. **في تسوية** ثم **حُوّل إلى بنكك**: يُحوَّل المتاح إلى حسابك البنكي في دورة التسوية التي تختارها.

## أين أجدها؟

افتح **المتجر الإلكتروني ← محفظة المدفوعات**. ترى الرصيد المعلّق والمتاح، وكل حركة بتاريخها، وسجل التسويات.

> **تنويه:** تكلفة الشحن عبر المنصة تُخصم من المحفظة عند إنشاء البوليصة، وتُرد إذا أُلغيت.
MD,
                'body_en' => <<<'MD'
The **payments wallet** collects your online customers' card and instalment payments made through the platform account.

## Stages of an amount

1. **Pending**: the amount stays pending until the order is completed, the holding period passes and the payment provider pays it.
2. **Available**: it then becomes available for transfer.
3. **In settlement**, then **sent to your bank**: the available amount goes to your bank account in the settlement cycle you choose.

## Where is it?

Open **Online store › Payments wallet**. You see the pending and available balance, every movement with its date, and the settlements.

> **Note:** Platform shipping costs are charged to the wallet when the waybill is created, and refunded if it is cancelled.
MD,
                'faqs' => [],
            ],
            [
                'help_category_id' => 'account', 'slug' => 'subscription', 'screens' => ['subscription.show'],
                'title' => 'الاشتراك والفواتير', 'title_en' => 'Subscription and invoices',
                'summary' => 'تابع باقتك وتاريخ التجديد، وادفع، وحمّل فواتير الاشتراك.',
                'summary_en' => 'Follow your plan and renewal date, pay, and download subscription invoices.',
                'body' => <<<'MD'
## من صفحة الاشتراك

1. افتح **الإعدادات ← الاشتراك** (تظهر لمالك المنشأة).
2. ترى باقتك وإضافاتها وتاريخ التجديد.
3. من **التجديد أو تغيير الباقة** ادفع بالبطاقة، واختر «احفظ البطاقة للتجديد التلقائي» ليُجدَّد اشتراكك بلا انقطاع.
4. حمّل فاتورة أي دفعة من سجل الدفعات.

> **نصيحة:** يبدأ ضمان الاسترداد من أول دفعة ويستمر شهرًا: إن لم يعجبك النظام خلاله، ألغِ اشتراكك واسترد كامل ما دفعته.
MD,
                'body_en' => <<<'MD'
## From the subscription page

1. Open **Settings › Subscription** (visible to the establishment owner).
2. See your plan, its add-ons and the renewal date.
3. Under **Renew or change plan**, pay by card and tick «Save the card for auto-renewal» so your subscription renews without interruption.
4. Download the invoice for any payment from the payments list.

> **Tip:** The money-back guarantee starts with your first payment and lasts a month: if the system is not for you, cancel and get a full refund.
MD,
                'faqs' => [],
            ],
        ];
    }
}
