# ربط المساعدات الذكية عبر MCP (TAS-2839)

خادم [Model Context Protocol](https://modelcontextprotocol.io) يتيح لـ Claude وChatGPT وأي عميل MCP أن يقرأ متجر المنشأة ومنتجاتها ويعدّلها بالصلاحيات التي يختارها التاجر.

## الرابط والنقل

- الرابط: `https://<النطاق>/mcp` — نقل Streamable HTTP بلا جلسات: `POST /mcp` برسالة JSON-RPC 2.0 أو دفعة منها، والرد JSON مباشرة (بلا SSE). `GET /mcp` يعيد 405.
- الإصدارات: `2025-06-18` و`2025-03-26` و`2024-11-05` (يُعاد إصدار العميل إن كان مدعومًا).
- الطرق: `initialize`، `ping`، `tools/list`، `tools/call`، و`resources/list` و`prompts/list` (فارغتان). الإشعارات تُرد بـ 202 بلا جسم.
- بلا رمز أو برمز غير صالح: 401 مع `WWW-Authenticate: Bearer resource_metadata="…/.well-known/oauth-protected-resource"`.

## المصادقة (OAuth 2.1)

| المسار | الوظيفة |
|---|---|
| `GET /.well-known/oauth-protected-resource` (و`/mcp`) | بيانات المورد (RFC 9728) |
| `GET /.well-known/oauth-authorization-server` (و`openid-configuration`) | بيانات الخادم (RFC 8414) |
| `POST /oauth/register` | تسجيل العميل التلقائي (RFC 7591): `{client_name, redirect_uris}` — https فقط (أو http://localhost) |
| `GET /oauth/authorize` | صفحة الموافقة (تحتاج دخولًا بصلاحية `settings`): يختار التاجر الصلاحيات و«أراجع التعديلات قبل نشرها» |
| `POST /oauth/token` | `authorization_code` مع `code_verifier` (PKCE S256 إلزامي)، و`refresh_token` (يدوَّر مع كل تجديد) |
| `POST /oauth/revoke` | إلغاء رمز |

- العملاء عامّون بلا سر (`token_endpoint_auth_method=none`). رابط الرجوع يطابق المسجَّل حرفيًا، والخطأ قبل التحقق منه صفحة لا تحويل.
- رمز الدخول ساعة، ورمز التجديد 60 يومًا، ويُحفظ بصمته فقط (`mcp_tokens.token_hash`). الرمز مرة واحدة ويعيش 10 دقائق (Cache).
- ربط واحد لكل (عميل، مستخدم): الموافقة الجديدة تحدّث صلاحياته. يتوقف الربط إن فقد المستخدم صلاحية الإعدادات أو انتقل لمنشأة أخرى.

## الصلاحيات القديمة (`App\Mcp\Scopes`)

تبقى للروابط القديمة ولـ OAuth (`scope`)، والجديد بالأقسام (القسم التالي).

| الصلاحية | ما تتيحه |
|---|---|
| `store.read` | قراءة المتجر وتصميمه وصفحاته وألوانه |
| `store.design` | تعديل التصميم والصفحات وألوان الهوية |
| `products.read` | قراءة المنتجات والتصنيفات |
| `products.write` | إضافة المنتجات والتصنيفات وتعديلها |
| `products.order` | ترتيب التصنيفات والأصناف المميزة |
| `dashboard.read` | ملخص المبيعات والطلبات والأكثر مبيعًا |
| `store.manage` | إنشاء متجر إلكتروني وتعديل إعداداته وتفعيله (TAS-2905) |
| `store.media` | رفع الشعار والبنرات وصور المنتجات |
| `digital.write` | رفع ملفات المنتجات الرقمية ورموزها وإعداد تسليمها |
| `orders.read` | قراءة طلبات المتجر وتفاصيلها، وفيها بيانات العميل (TAS-2907) |
| `orders.fulfil` | تنفيذ الطلبات بلا بيانات العملاء (TAS-2928): المنتجات الرقمية فقط (إنشاء وتعديل وضبط ورفع)، وقراءة الطلبات مُقنَّعة، و`update_order_status` و`deliver_order_file` و`complete_order` |
| `orders.files` | روابط مؤقتة (30 دقيقة) لمرفقات العميل في نموذج الطلب |

### الطلبات بلا بيانات العملاء (TAS-2928)
- الإخفاء في الخادم: الربط الذي لا يملك صلاحية من `Scopes::PERSONAL` (اليوم `orders.read`) يأخذ من `list_online_orders` و`get_online_order` الحقل `customer_code` (رمز العميل في المنشأة `C-0001`، أو `G-` وبصمة ثابتة للزائر) بدل الاسم والجوال والعنوان، ولا يبحث بالجوال، ولا يرى الطلبات التي لم يكتمل دفعها. والنص الحر (الملاحظات، وقيم نموذج الطلب، وسبب الإلغاء) يُحذف منه الجوال والبريد واسم العميل وعنوانه (`[***]`). ومرفقات العميل تظهر عددًا فقط، إلا مع `orders.files`.
- `update_order_status` (accepted|ready)، و`deliver_order_file` (ملف بالطرق نفسها لـ `upload_digital_product`، أو `link` https؛ حتى 30 لكل طلب، الجدول `order_deliverables`، والعميل يحمّله من صفحة طلبه `/o/file/{token}`، والتاجر يراه في صفحة الطلب)، و`complete_order` (للمدفوع بالكامل في المتجر فقط: فاتورة من أول صندوق مفتوح في فرع الطلب بـ `OnlineOrderService::invoice`؛ والخدمة التي تسليمها `digital` في نموذج الطلب تحتاج تسليمًا قبلها).
- هذه الخطوات تُنفَّذ مباشرة (حتى مع «أراجع التعديلات») وتُسجَّل في السجل بنوع `order`، وتغيير التاجر للصلاحيات أو إلغاؤه الربط بنوع `access`. الأنواع في `Changes::LOG_ONLY` لا يُتراجع عنها.

`tools/list` يعرض المسموح فقط، واستدعاء غيره يعيد `isError`. يغيّر التاجر الصلاحيات أو يلغي الربط من **الإعدادات ← المساعدات الذكية** (`/settings/ai-assistants`)، ويسري ذلك فورًا. والمساعد يحفظ قائمة الأدوات وقت الربط (الخادم بلا جلسات، فلا يرسل `notifications/tools/list_changed`)، فبعد تعديل الصلاحيات أو إضافة أدوات جديدة يُحدّث التاجر الموصل: في ChatGPT من الإعدادات ← التطبيقات والموصلات ← «تحديث»، وفي Claude بإعادة الاتصال. وتعرض صفحة الإعدادات عدد الأدوات المتاحة لكل ربط.

## الأدوات (`App\Mcp\Tools`)

القراءة: `list_stores`، `get_store_design` (device: general|desktop|mobile)، `list_pages`، `list_categories`، `list_products` (search، category، page)، `get_product`، `dashboard_summary` (today|week|month)، `daily_brief` (ملخص اليوم: المبيعات مقارنةً بالأمس والأسبوع الماضي حتى الساعة نفسها، والطلبات النشطة، والنواقص، والعروض القريبة من الانتهاء، والتعديلات المنتظرة، وpriorities مرتبة لكل بند فيها الأداة التي تنفّذه؛ كل قسم بحسب صلاحية الربط وبلا بيانات العملاء، TAS-3627)، `list_reminders` (open|done|all)، `explain` (لكل ربط: شرح شاشة أو مصطلح من نصوص ثابتة في `App\Mcp\Explain` مع رابط الشاشة والأدوات المتاحة منه)، `list_changes`، `get_store_settings`، `get_store_preview` (قائمة جاهزية: الشعار والمنتجات وصورها والبنرات والاستلام والجوال والدفع والتفعيل، ولكل بند ما يصلحه)، `list_media` (الشعار والبنرات وصور المنتجات، وwithout_image)، `get_payment_settings` (الدفع عند الاستلام والبطاقات وتابي وتمارا: التفعيل والحساب والجاهزية وما ينقص، بلا مفاتيح)، `list_online_orders` و`get_online_order` (بصلاحية `orders.read`، أو مُقنَّعة بـ `orders.fulfil`).

الكتابة:
- `update_store_design` — مفاتيح `Tools::DESIGN_KEYS` فقط (الأقسام، الإعلانات، الشريط العلوي، القوائم، صفحة المنتج، الأيقونات، الشريط السفلي، التذييل، إتمام الطلب). البنرات والصور والنوافذ تُرفع من لوحة التحكم. مفاتيح الجهاز تُحفظ في `design.devices[device]`. الروابط داخلية أو http(s)/tel/mailto فقط. يُجرَّب التصميم بـ `OnlineStore::designed()` قبل الحفظ، و`dry_run` يعيد النتيجة دون حفظ.
- `set_brand_colors` — الأساسي والثانوي (#RRGGBB) للوضع الفاتح أو الداكن أو كليهما، ويعيد تحذيرات التباين.
- `save_page` — صفحة بأقسام `StorePageBlocks` (المطبّعة بـ `normalize`).
- `save_category`، `save_product` (مخزني أو خدمة، أو رقمي مع `digital_kind`؛ الرمز يُولَّد إن لم يُرسل)، `reorder_categories`، `set_featured_products`.
- `create_store` — متجر جديد (يحتاج إضافة `online_store` مفعّلة): الاسم، والرابط (يُولَّد من الاسم)، والفرع وموقع التجهيز (الأول افتراضيًا)، والاستلام والتوصيل ورسومه. يُنشأ موقوفًا ما لم يُرسل `is_active=true`.
- `update_store_settings` — `Tools::SETTINGS_KEYS` (الاسم والرابط والعبارة والتنبيه والجوال والاستلام والتوصيل ورسومه والحد الأدنى ووقت التجهيز وطلب الدخول والتفعيل). الاستلام أو التوصيل واحد على الأقل.
- `upload_store_media` — kind: `logo` (شعار المنشأة PNG)، `banner` (بنر جديد مع المكان والوجهة)، `hero` (صورة الواجهة الرئيسية)، `product_image`، `product_gallery`. صور JPG/PNG/WebP حتى 8 ميغابايت.
- `configure_digital_delivery` — يجعل المنتج رقميًا (codes|file|license) ويضبط مرات التحميل ومدة الرابط والتعليمات وقالب الترخيص وحد التنبيه، وطريقة التوصيل send (email من بريد المتجر المربوط، أو whatsapp، أو both، أو page، أو default لإعداد المتجر). لا يتغير شكل منتج بيع من قبل.
- `upload_digital_product` — ملف لمنتج file (حتى 50 ميغابايت)، أو رموز لمنتج codes (سطر لكل رمز). الرموز سرية: تُستورد مباشرة (`DigitalGoods::import`) ولا تُحفظ في السجل، فتُرفض مع ربط يحتاج موافقة، ولا يُتراجع عنها.
- ملفات المحادثة (TAS-2913): `Tools::FILE_PARAMS` يضع `_meta["openai/fileParams"]` على `upload_store_media` (‏`file`) و`upload_digital_product` (‏`file`) و`upload_product_images` (‏`files`)، فيمرّر ChatGPT الملف الذي أرفقه المستخدم كائنًا `{download_url, file_id}` ويُحمَّل مثل `url` (‏https فقط، وحتى 3 تحويلات يُفحص كل منها، والاسم من `Content-Disposition`). هذا هو الطريق الأول، ولا يحتاج التاجر إلى أي خطوة.
- رابط الرفع (بديل لمن لا يمرّر ملفات المحادثة، مثل Claude): يستدعي المساعد `create_upload_link` (‏purpose: `logo`، `banner`، `product_images` بصلاحية `store.media`، أو `digital_files` بصلاحية `digital.write`؛ و`note` و`max_files` حتى 10) ويرسل الرابط `/u/{token}` للمستخدم، فيرفع من جهازه (بلا دخول، ساعة واحدة، 30 طلبًا في الدقيقة). ثم `get_upload_status` (‏waiting|received|expired وقائمة الملفات)، ثم يمرّر `upload` (المعرّف) و`upload_file` (الرقم من 1 أو الاسم) إلى `upload_store_media` أو `upload_product_images` أو `upload_digital_product`. الجدول `mcp_uploads`، والملفات في القرص المحلي `mcp-uploads/<المنشأة>/<المعرّف>`، تُستعمل يومًا ثم يحذفها `mcp:prune-uploads` (يوميًا 04:10). المعرّف لا يعمل إلا لمنشأة الربط.
- الملف الذي لا يصل: إذا وصل `url` أو `file.download_url` بغير https (مثل `sandbox:/mnt/data/…` من ChatGPT بقائمة أدوات قديمة)، أو `content_base64` غير صالح، أو لا ملف أصلًا، فلا تعود الأداة بخطأ بل بـ `status: needs_upload` و`upload_url`. الرابط يحفظ الأداة ومعاملاتها (`mcp_uploads.apply`)، وما يرفعه المستخدم فيه يُطبَّق تلقائيًا (`McpUpload::applyNow`: الشعار، البنر، صور المنتج حتى 10، الملف الرقمي)، والناتج في `applied` يظهر في `get_upload_status`. غير https لا يُحمَّل أبدًا.
- الملفات: `upload` أو `content_base64` أو `url` (https فقط، بلا مستخدم وكلمة مرور، وبلا عناوين داخلية أو محجوزة، وبلا تحويل، والاتصال مثبت على العنوان المفحوص). الامتداد من `filename` أو من بداية الملف.
- `upload_category_image` (TAS-2922) — صورة مستقلة لتصنيف في المتجر (مربعة 480، وتبقى شفافة إن أُزيلت خلفيتها) تُحفظ في `catrow.items` للتصميم المشترك ولكل جهاز له نسخته، و`remove=true` يحذفها فيعود الشعار. هدفها `store_design` فيعمل التراجع والموافقة، وفي `create_upload_link` غرضها `category_image`.
- `update_store_design` بمفتاح `catrow` (بطاقات التصنيفات): يُدمج مع الحالي (`shape` و`size` و`fit`: cover|contain و`layout` و`tone`…)، و`items` [{cat, on}] للترتيب والإظهار بتصنيفات المنشأة فقط، والصور تبقى (لا يكتب المساعد مسار ملف).
- `update_store_design` بمفتاحي `pdp` و`listing` (TAS-2925): يُدمجان مع الحالي (وكذلك `listing.card` و`listing.filters`). `pdp.open` طريقة فتح المنتج لكل جهاز: `page`|`right`|`left`|`modal` (اللوحة الجانبية والنافذة تعرضان صفحة المنتج نفسها بـ `?embed=1`، والرابط المباشر صفحة كاملة)، و`pdp.order` ترتيب أقسام الصفحة بعد العنوان (`options`، `of_info`، `of_fields`، `of_addons`، `desc`؛ الناقص يُكمل بالافتراضي)، و`listing.card.actions` مكان زري المفضلة والعرض السريع: `image`|`name`|`off`.
- `update_store_design` و`listing` (TAS-2935): `cols` البطاقات في الصف على الشاشات الواسعة (1–6) و`cols_mobile` على الجوال (1–3) لكل جهاز، وللبطاقة الواحدة في الصف `one_width` (`sm`|`md`|`lg`|`full`) و`one_layout` (`stack`|`side`)، و`listing.card.frame` إطار البطاقة (`line`|`none`|`shadow`). يسري على صفحة المنتجات والأقسام والبحث والمفضلة وأقسام الرئيسية.
- الواجهة الرئيسية والشكل (TAS-2923): `intro` (Hero: show auto|always|off، والعنوان والوصف والزر بالعربية والإنجليزية، والرابط، والمحاذاة والموضع والارتفاع والتعتيم والألوان)، و`perks` (عبارات الخدمات: إظهار التلقائية أو إخفاؤها وعبارات التاجر حتى 8)، و`header` (ألوان الرأس للوضعين وحجم الشعار والاسم)، و`style` (مشترك للجهازين: خلفية المتجر والخط وحجم النص والعناوين)، و`hero` كلها تُدمج مع الحالي (`Tools::MERGE_KEYS`). صورة الواجهة لا يكتبها المساعد: تُرفع بـ `upload_store_media` kind=`hero` (غرض الرفع `banner`)، و`intro.image=null` يحذفها. والتطبيع والأنماط في `App\Services\StoreLook`.
- `upload_product_images` — حتى 10 صور لمنتج: الأولى رئيسية إن لم تكن له صورة أو `set_main=true`، والباقي إضافية. لكل صورة نتيجتها (خطأ صورة لا يوقف الباقي).
- `delete_media` — `banner`، `product_image`، `product_gallery` (file)، `logo`. الملفات تبقى على القرص فيعمل التراجع.
- `update_payment_settings` — تشغيل card وtabby وtamara وmispay وneo أو إيقافها فقط (هدف `payments` في السجل بلا مفاتيح). مفاتيح الحساب الخاص وطلب اعتماد المنصة من لوحة التحكم.
- المنتجات الرقمية تقبل: PDF، وWord (doc وdocx)، وPowerPoint (ppt وpptx)، وExcel، وZIP وRAR و7z، وEPUB، والصوت والفيديو والصور.
- نموذج الطلب لكل منتج (TAS-2924): `get_order_form` (قراءة)، و`save_order_field` (حقل جديد أو تعديل بمفتاحه: text|textarea|select|multi|datetime|date|number|file، وخيارات بأسعار، وmin/max، وshow_if)، و`save_order_addon` (fixed|unit|percent)، و`remove_order_form_item`، و`reorder_order_form`، و`update_order_settings` (مدة التنفيذ والتعديلات المجانية ونوع التسليم والمستعجل والمنتجات المرتبطة ونص الزر). كلها على المنتج الأب، وتمر بـ `OrderForms::normalize`، وهدفها `order_form` (لقطة النموذج كله) فيعمل التراجع والموافقة. و`get_online_order` يعيد تفاصيل النموذج لكل سطر (أسماء المرفقات بلا روابط).
- `undo_change`.
- معرض السيارات (TAS-2931، تعمل حين تكون إضافة `vehicles` مفعّلة): `get_vehicle_template` (المجموعات والحقول بأنواعها وأعلامها، ومكتبة المزايا، وتصنيفات الصور، والتمويل والعربون)، و`update_vehicle_template` (صلاحية store.manage: groups كاملة بمفاتيحها، وfeatures المخصصة، وfinance وdeposit يُدمجان، وtest_drive، وreset؛ هدفه `vehicle_settings` = `settings.vehicles` كاملة)، و`get_vehicle` (الحالة والقيم والمزايا والصور بتصنيفاتها والفئات)، و`save_vehicle` (صلاحية products.write: condition، وvalues تُدمج وnull يمسح، وfeatures، وphotos {file: category}، وtrims [{trim, values (حقول «حسب الفئة»), features|null}]، وremove؛ هدفه `vehicle` = لقطة القالب ومتغيراته معًا). القيم تمر بـ `Vehicles::cleanValues`، والمفتاح المجهول أو القيمة غير الصالحة خطأ مقروء للمساعد.
- مقارنة المنتجات (TAS-2936): `get_store_compare` (store.read: on وcats الأقسام بمعرّفاتها العامة وfields وdiff وrecent وrecent_count، مع قائمة الأقسام بمساراتها ورابطي صفحة المقارنة والإعداد)، و`update_store_compare` (store.design: يُدمج المرسل، والقسم المجهول أو الصف المجهول خطأ، والتفعيل يحتاج قسمًا، وdry_run؛ هدفه `store_compare` = عمود `online_stores.compare_settings`). مواصفات السيارات في المقارنة هي حقول القالب ذات العلم `compare`. والخيارات على البطاقة في `listing.card`: `sw_shape` (dot|thumb) و`sw_size` (sm|md|lg) و`sw_place` (below|image) و`sw_max` (3|4|5|6|8) و`sw_switch` (click|hover)، لكل جهاز.
- منيو الفروع (TAS-2947): `get_branch_menu` (products.read: بلا branch = المنيو الافتراضي `establishments.settings.menu_layout` وقائمة الفروع، ومع branch = إعداد الفرع الفعلي ومنيوه كما يراه الزبون) و`update_branch_menu` (products.order: hidden_categories وhidden_products وorder بالمعرّفات العامة، وhours {on, from, to, days}، وfollow_default، وdry_run؛ هدفاه `branch_menu` = `branches.menu_layout` و`menu_default`، بتراجع). المنطق في `App\Services\BranchMenu`، ويطبقه `TableRequests::menu/lines` ويرفض المخفي وخارج الساعات.
- تصميم المنيو (TAS-2963): `get_menu_design` (products.read: التصميم وخياراته وإعدادات القوالب) و`update_menu_design` (products.order: template يطبّق قالبًا ثم design يُدمج: mode، وlight/dark {bg, card, text, accent}، وfont وfont_head، وradius وshadow، وcover {on, logo, title, tagline بالعربية والإنجليزية، height، overlay، وimage/video = null للحذف فقط}، وcats وitems وshow وbadges؛ وfollow_default وdry_run؛ هدفاه `menu_design` = `establishments.settings.menu_design` و`branch_menu_design` = `branches.menu_design`، بتراجع). المنطق في `App\Support\MenuDesign`، ويطبّقه `TableMenuController::render` على /m و/t.
- هوية الفروع (TAS-2971): `get_branch_brand` (store.read: enabled، ولكل فرع brand {on, name, name_en, color, logo_url, logo_dark_url} والاسم الظاهر بكل لغة) و`update_branch_brand` (store.design: on وname وname_en وcolor، وlogo/logo_dark = null للإزالة فقط والرفع من صفحة الفروع؛ dry_run؛ هدفه `branch_brand` = `branches.brand` بتراجع). تعمل فقط حين تمنح المنصة المنشأة الميزة (`establishments.branch_brands.on`). المنطق في `App\Support\BranchBrand`.
- رابط المنيو ونطاقه (TAS-3044): `get_menu_link` (products.read: لكل فرع slug وmenu_url وtoken_url وامتداد مقترح، وdomain حالة نطاق المنيو الخاص {domain, state, dns_ok, ssl_ok, redirect, steps, records}) و`update_menu_link` (products.order: slug من 3 إلى 30 حرفًا `[a-z0-9-]` فريد وغير محجوز (`MenuSlug::RESERVED`)، وnull يعيد الرابط بالرمز؛ تعديل `branch` ‏{menu_slug} قابل للتراجع، وdry_run). الرابط القديم ‎/m/{token} يُحوَّل 301 إلى الامتداد، وعلى نطاق المنيو الخاص يفتح ‎/{slug} قائمة الفرع.
- شارات الذيل والعلامات التجارية (TAS-2962): `get_store_marks` (store.read: badges وbrands وsection) و`update_store_marks` (store.design: action = add_badge|update_badge|delete_badge|move_badge|update_brand|move_brand|section، والصورة upload/url/content_base64 أو remove_image؛ dry_run؛ هدفه `store_marks` = لقطة `store_badges` وحقول `brands` (name_en، logo، in_store، sort) و`design.footer.brands` بتراجع). شارات التوثيق المعتمدة منفصلة. المنطق في `App\Support\StoreMarks`.
- فئات النشاط المسموحة (TAS-2972): `get_business_settings` يُرجع `activity_access` {locked, allowed_sectors}. لا توجد أداة تغيّر النشاط، والتحقق في الخادم (`App\Platform\ActivityAccess::assertKind/allowsMode`) على كل مسار يضيف نشاطًا أو يغيّر نوعه أو يفعّل فئة أو يربط فرعًا بنشاط، فأي أداة لاحقة تمر به.
- الهدايا والورد (TAS-2934، إضافة `gifting`): `get_gifting_settings` (store.read: windows وlead_hours وdays_ahead وclosed_days وcapacity وrequired وcards وanonymous وphoto وoccasions بالقسم `category` بمعرّفه العام، مع قائمة الأقسام)، و`update_gifting_settings` (store.manage: يُدمج المرسل، وoccasions قائمة كاملة، ونافذة واحدة وقالب واحد على الأقل، وdry_run؛ هدفه `gifting_settings` = `establishments.settings.gifting` بتراجع)، و`list_gift_deliveries` (orders.read: طلبات يوم `date` بنوافذها والمستلم والمرسل أو «مجهول» والقالب والمناسبة ورابط طباعة البطاقة). موعد الطلب في `online_orders.deliver_on` و`deliver_window`، وخيارات الباقة المصورة مجموعات إضافات (`modifier_options.image`).
- الفحص والمخزون والطلبات (TAS-2931 ب): `save_vehicle` يقبل `inspection` يُدمج {on, date, by, note, items {بند: {s: ok|note|fault, n} أو null}, body {جزء: {s: original|scratch|dent|respray|paint|replaced, n, p: ملف صورة من صور السيارة} أو null}}، و`get_vehicle` يعيد `inspection` بنسبته (`score`) و`inspection_keys` (البنود والأجزاء). `get_vehicle_stock` (products.read): السيارات برقم الهيكل وحالتها وفرعها، وجدول التوفر لكل متغير في كل فرع. `list_vehicle_leads` و`update_vehicle_lead` (صلاحية orders.read لأن فيها اسم العميل وجواله): الحالة وملاحظة الموظف وموعد التجربة، ويُسجل كل تحديث في سجل المساعد للاطلاع (`vehicle_lead`، لا يُتراجع عنه).
- ورقة السعر (TAS-2942): `get_vehicle_price_sheet` (products.read) يعيد رابط ورقة A4 للسيارة (variant وlang وoff اختيارية) مع السعر قبل الضريبة وبعدها وحالتها على الورقة (reserved|sold) ورابط المتجر.

## الأقسام والأقفال (TAS-2967، `App\Mcp\Access`)

الصلاحيات الجديدة بالأقسام لا بالقوائم الدقيقة. لكل ربط في `mcp_grants`:
- `access` ‏{قسم: وضع}: `off` مخفي (أدواته لا تظهر في `tools/list`)، و`read` قراءة فقط، و`write` قراءة وتعديل، و`approve` تعديل يحفظ `pending` حتى يعتمده المالك (لكل قسم وحده: `McpGrant::needsApproval($tool)`).
- `unlocks`: الأقفال التي فتحها المالك صراحة (المالك وحده يفتحها من الصفحة). `template`: اسم القالب إن طابقته الأوضاع. `paused_at`: إيقاف هذا الربط مؤقتًا.
- `access = null` = ربط قديم يبقى على `scopes` بالضبط (لا تتوسع صلاحياته)، وتعرضه الصفحة بأقرب أوضاع (`Access::fromScopes`) حتى يحفظه المالك. و`setAccess()` يكتب `scopes` مرادفة (`Access::toScopes`) لأن `allows()` ما زالت تستخدمها داخل الأدوات.

| القسم | ما يشمله | الأدوات الجديدة |
|---|---|---|
| `dashboard` | ملخص المبيعات والتقارير وملخص اليوم والتذكيرات | `list_reports`، `run_report` (أي تقرير من `ReportController::REPORTS` بصلاحيات من ربط، حتى 500 صف)، `daily_brief`، `list_reminders`، `save_reminder` (بالتعديل: إنشاء وتعديل وdone وdelete عبر سجل التعديلات بتراجع وموافقة، جدول `merchant_reminders`؛ المتأخر أول الأولويات في `daily_brief`، والتاريخ بلا وقت تذكير طوال اليوم `all_day`). قالب «مدير المتجر» صار `dashboard=write` للروابط الجديدة فقط، والروابط القديمة لا تظهر فيها `save_reminder` حتى يرفع المالك صلاحية «اللوحة» إلى التعديل |
| `catalog` | المنتجات والتصنيفات والأسعار ونماذج الطلب والرقمي والسيارات | `update_prices` (أسعار محددة، أو نسبة لتصنيف وفروعه مع تقريب؛ هدف `prices`) |
| `inventory` | الأرصدة والنواقص | `get_stock` (الكمية والمتاح بعد الحجز وحد إعادة الطلب)، `set_reorder_levels` (هدف `reorder_levels`)، `get_alternatives` (بدائل منتج متوفرة: المحددة والجنيسة والمقترحة، أو البحث بالمادة الفعالة)، و`set_alternatives` (صلاحية catalog.write، TAS-2980). الكميات لا تُعدَّل من المساعد |
| `menu` | منيو الفروع وتصميمه | الأدوات القائمة (`get/update_branch_menu`، `get/update_menu_design`) |
| `store` | المتجر الإلكتروني كاملًا | `list_shipping_zones`، `save_shipping_zone` (هدف `zone`، وremove للحذف) |
| `promotions` | العروض وأكواد الخصم | `list_promotions`، `save_promotion` (هدف `promotion`؛ الكود فريد لكل منشأة) |
| `orders` | الطلبات وتنفيذها | الأدوات القائمة |
| `customers` | العملاء والولاء | `list_customers`، `get_customer` (رمز العميل ونقاطه ومشترياته؛ الاسم والجوال مع قفل `customers` مفتوحًا فقط، والبحث بالرمز وحده ما دام مقفلًا)، `get/update_loyalty_settings` |
| `branches` | الفروع والصناديق ونقطة البيع | `list_branches`، `update_branch` (لا عنوان للفرع السحابي)، `update_register`، `get/update_pos_settings` (سياسات البيع، والمخزون السالب، ونصوص الفاتورة) |
| `staff` | الموظفون والأدوار | `list_staff` (بلا هوية ولا راتب ولا آيبان)، `list_roles`، `save_role` (لا يعدّل أدوار النظام ولا يمنح `settings` ولا `RESTRICTED`) |
| `settings` | بيانات المنشأة | `get/update_business_settings` |
| `accounting` | المحاسبة والفواتير (TAS-3628، `App\Mcp\FinanceTools`) | القراءة (بصلاحية `accounting` لمن ربط): `list_ledger_accounts` (الرمز `code` هو معرّف الحساب، والرصيد حتى اليوم)، `get_financial_statement` (trial_balance\|income_statement\|balance_sheet من `Accounting\Statements`)، `get_account_statement` (حتى 500 حركة، وparty داخل حساب الذمم)، `list_journal_entries`، `get_journal_entry`، `get_vat_summary` (`VatFiling::summary` ومقارنة الدفاتر)، `get_receivables` (`Services\Aging` للعملاء أو الموردين)، `list_invoices`، `get_invoice`، `list_quotations`. والكتابة عمليات (`App\Mcp\Actions`): `save_journal_entry` (`Journal::create`، والتراجع يعكسه)، `reverse_journal_entry` (`Journal::reverse`، بلا تراجع)، `save_voucher` (`PartyVoucherService::create` على صندوق من فروع من ربط، بصلاحية `manage-cash`، والتراجع يلغي السند) |
| `purchases` | المشتريات والموردون | `list_suppliers`، `list_purchase_orders`، `get_purchase_order`، `list_purchases` (بصلاحية `purchase`)، و`save_purchase_order` (مسودة بـ `PurchaseOrderService::save`، وdry_run يحسبها داخل معاملة تُلغى، والتراجع يلغي الأمر) |
| `mail` | البريد الإلكتروني | `list_mail` (العناوين بمفتاح `customer_email` فتُحجب، إلا المورد)، `send_email` (مستند بقالبه ومرفقه عبر `MailService::sendDocument`: invoice\|quotation\|purchase_order\|statement، أو رسالة حرة لطرف أو لعناوين `to`). عنوان الطرف لا يُحفظ في السجل ولا يعود للمساعد (`to = null` يُقرأ من بطاقته وقت الإرسال)، والبريد لا يُتراجع عنه، وفي وضع «بموافقتي» لا يُرسل قبل الاعتماد |

التعديلات على إعدادات المنشأة هدفها `establishment` بلقطة مسارات (`settings.loyalty.earn_rate` أو عمود مثل `name`)، فالتراجع يعيد المسارات المعدّلة وحدها. وكل أداة تعديل تقبل `dry_run` و`summary`.

**القوالب** (`Access::TEMPLATES`، تُختار في صفحة الموافقة وفي الإعدادات): قراءة فقط، ومصمم، ومدير متجر (والمشتريات بالتعديل والبريد بموافقتي)، ومحاسب (المحاسبة والبريد بموافقتي، والمشتريات قراءة)، وكل الأقسام. والروابط المحفوظة قبل TAS-3628 تبقى أقسامها الجديدة «مخفي» حتى يفتحها المالك. و«أراجع التعديلات» في صفحة الموافقة يجعل كل قسم `write` في القالب `approve`.

**الأقفال** (`Access::LOCKS`): `customers` (بيانات العملاء)، و`customer_files` (مرفقاتهم)، و`business_ids` (الرقم الموحد والسجل والرقم الضريبي)، و`bank` (الآيبان وحساب التسوية)، و`identity` (الهويات)، و`secrets` (كلمات المرور ومفاتيح الربط، مقفل دائمًا: `Access::FIXED`). كل قفل قائمة مفاتيح:
- في الردود: `Access::mask` يستبدل قيمة أي مفتاح مقفل بـ `[محجوب]` على كل المستويات، بعد كل أداة (`Tools::call`).
- في المدخلات: أداة تعديل تحمل مفتاحًا مقفلًا تُرفض كلها (`locked`) قبل التنفيذ.
- أدوات بياناتها كلها شخصية (`Access::TOOL_LOCKS`: طلبات السيارات وجدول توصيل الهدايا) تختفي حتى يُفتح قفلها، وتقارير العملاء كذلك.

**الإيقاف**: «إيقاف كل المساعدات فورًا» (`establishments.settings.mcp.paused`) أو إيقاف ربط واحد (`paused_at`): كل أداة تعيد خطأ `paused` والروابط باقية.

**سجل النشاط** (`mcp_calls`، `App\Models\McpCall`): كل استدعاء بأداته وقسمه ونوعه (قراءة/تعديل) ونتيجته (`ok`، `error`، `denied`، `locked`، `paused`) ومدته ومدخلاته بعد الحجب والاختصار (4KB). يُحذف بعد 180 يومًا (`model:prune`). أخطاء قاعدة البيانات لا تصل إلى المساعد. والصفحة فيها تبويب «سجل النشاط» بفلاتر المساعد والقسم والنتيجة.

**التنبيهات** (`Alerts`): `mcp_pending` (تعديلات بانتظار الموافقة)، و`mcp_refused` (محاولات على ما أقفله المالك خلال 24 ساعة)، و`mcp_writes` (تعديلات اليوم).

## سجل التعديلات والموافقة (`App\Mcp\Changes`)

- العمليات (TAS-3628، `Actions::TYPES`: `journal_entry`، `journal_reversal`، `voucher`، `purchase_order`، `email`) بلا «قبل»: «بعد» مدخلات العملية، تُنفَّذ بخدمة النظام نفسها عند النشر أو الاعتماد ويُحفظ ما أنشأته في `target_id`، والتراجع عملية عكسية. `Changes::record` ينشئ السجل وينفّذ في معاملة واحدة، فالعملية المرفوضة (قيد غير متوازن، فترة مقفلة، صندوق مغلق) لا تترك سجلًا. والمساعد لا يتجاوز صلاحيات من ربطه في اللوحة (`needCan`).
- كل كتابة سجل في `mcp_changes`: الهدف (`store_design`، `theme`، `page`، `product`، `category`، `categories_order`، `store`، `banner`، `logo`، `payments`؛ و`digital_codes` سجل فقط) ولقطتا «قبل» و«بعد».
- الربط بلا موافقة: يُنشر فورًا (`applied`). وبموافقة: `pending` مع `preview_url` موقّع لساعتين (`store.mcp-preview`: الرئيسية بالتصميم المعلّق، أو الصفحة قبل إنشائها). التعديل التالي على الهدف نفسه يبني على المعلّق.
- التاجر يعتمد أو يرفض من صفحة الإعدادات. التراجع (من الصفحة أو `undo_change`) يعيد «قبل» بشرط ألا يكون الهدف تغيّر بعده. المنتج الجديد الذي بيع لا يُحذف عند التراجع بل يُوقف، والمتجر الجديد الذي فيه طلبات لا يُحذف.

## التجربة محليًا

```bash
# تسجيل عميل ثم فتح رابط الموافقة في المتصفح (بعد الدخول)
curl -s -XPOST localhost:8090/oauth/register -H 'content-type: application/json' \
  -d '{"client_name":"test","redirect_uris":["http://localhost:9999/cb"]}'
# بعد تبادل الرمز:
curl -s -XPOST localhost:8090/mcp -H "authorization: Bearer $TOKEN" -H 'content-type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

الاختبارات: `tests/Feature/McpServerTest.php`.
