# API تطبيق الموظف — v1

الأساس: `https://<الدومين>/api/v1` · كل الطلبات والردود JSON · أرسل `Accept: application/json`.
الأخطاء: `401` بدون توكن أو بتوكن ملغى أو منتهٍ (جدّده بالرفرش)، `403` بدون صلاحية، `404` غير موجود، `422` تحقق (`{message, errors: {field: [..]}}`)، `429` تجاوز الحد.
الحدود: الدخول 10 محاولات بالدقيقة، والتجديد 30، والجلسات وتسجيل الخروج 60، والباقي 120 طلبًا بالدقيقة لكل مستخدم.
اللغة: رسائل الأخطاء والتحقق بلغة ترويسة `X-Locale` (`ar` أو `en`، أو `?lang=`)، ثم لغة المستخدم المحفوظة، والعربية إن غابتا. ولا تُعتمد `Accept-Language` لأن المتصفح يرسلها بلغة الجهاز. والرد يحمل `Content-Language`.

## الدخول والجلسات (TAS-3066)
`POST /auth/login` — `{email, password, device_name, device_id?, platform? (android|ios|web|windows|macos|linux)}` ←
`{access_token, token (نفسه، للنسخ القديمة), token_type: "Bearer", expires_in: 3600, expires_at, refresh_token, refresh_expires_at, session_id, user}`
- جلسة لكل جهاز. `device_id` معرّف ثابت يولّده التطبيق مرة لكل تثبيت، والدخول من الجهاز نفسه يغلق جلسته السابقة (بلا `device_id` يُقارن `device_name`).
- أرسل `Authorization: Bearer <access_token>` مع كل طلب. الأكسس توكن صالح 60 دقيقة (`API_ACCESS_MINUTES`).
- الرفرش توكن يُستخدم مرة واحدة. الجلسة 90 يومًا (`API_REFRESH_DAYS`) تبدأ من آخر تجديد (`refresh_expires_at`): كل تجديد يمدّها، فلا يخرج إلا من غاب عن التطبيق أكثر منها. يُحفظ في الخادم بصمته فقط.

**الدخول بالجوال والتحقق بخطوتين (TAS-3101):** يُقبل `phone` (‏05XXXXXXXX أو ‎+966…) بدل `email`. إن كان على الحساب تحقق بخطوتين (إجباري على المالك برمز على الجوال، وإلا البريد؛ واختياري لغيره) يُرسل الرمز ويكون الرد `422`:
`{message, code: "TWO_FACTOR_REQUIRED", two_factor: {challenge, expires_in: 900, method (sms|email|totp), destination (مخفية)، methods[], resend_in, can_resend, debug_code? (غير الإنتاج، وفي حساب التجربة دائمًا 111111 مع sandbox: true), notice}}` — النسخ القديمة تعرض `message` فقط. و`notice` نص يظهر حين تعذّر إرسال الرمز بالطريقة الحالية (مثل حد رسائل الرقم في الساعة) وللحساب طريقة أخرى أو رموز استرداد: يُعرض للمستخدم، ويختار بديلًا من `methods` عبر resend أو يكتب رمز استرداد. وفي غير ذلك `null`.
- `POST /auth/two-factor` — `{challenge, code}` (الرمز من 6 أرقام، أو رمز استرداد `xxxxx-xxxxx`) ← نفس رد الدخول (الجلسة بحقول الجهاز المرسلة في الدخول). الرمز الخاطئ `422` على `code` (خمس محاولات للرمز، وعشر للتحدي)، والتحدي المنتهي أو المستعمل `401` مع `code: "TWO_FACTOR_EXPIRED"` ← العودة إلى الدخول.
- `POST /auth/two-factor/resend` — `{challenge, method?}` ← `{message, two_factor}`: إعادة الإرسال بعد 60 ثانية (خمسة رموز للتحدي)، أو التحويل إلى طريقة أخرى من `methods`.
- **الجوال بلا كلمة مرور (TAS-3199):** `{phone, device_name, …}` دون `password` ← يُرسل رمز SMS إلى الجوال، والرد `422` نفسه (`TWO_FACTOR_REQUIRED`) مع `two_factor.passwordless: true` و`method: "sms"`، ثم `/auth/two-factor`. الرقم غير المسجّل أو الموقوف `422` على `phone`، ولكل رقم خمسة رموز كل 15 دقيقة. من اختار تطبيق المصادقة يأتيه بعد رمز الجوال `422` ثانٍ بتحدي `totp`. والجوال مع `password` يعمل كما كان، والبريد يحتاج `password` دائمًا.
- عشر محاولات كلمة مرور خاطئة لحساب واحد توقفه 15 دقيقة. كل دخول وفشل يُسجَّل في «سجل الدخول» بصفحة «حسابي».

`POST /auth/refresh` — `{refresh_token}` (بلا Authorization، الحد 30 بالدقيقة) ← نفس حقول الدخول بلا `user`: أكسس ورفرش جديدان، والقديمان لا يعملان.
- الرفض `401` مع `{message, code}`: `REFRESH_INVALID` (مجهول أو جلسة منتهية)، `REFRESH_EXPIRED` (انتهت مدة الجلسة)، `REFRESH_REUSED` (رفرش استُبدل من قبل فاستُخدم مرة ثانية، فتُلغى الجلسة كلها حماية من السرقة)، `USER_INACTIVE`. في كل الحالات يعود التطبيق إلى شاشة الدخول.
- على التطبيق أن يجدد بطلب واحد مشترك: إذا ردّت عدة طلبات متوازية بـ `401` فتنتظر كلها التجديد نفسه ثم تُعاد، لأن إرسال الرفرش نفسه مرتين يُعد إعادة استخدام.

`GET /me` ← `{user: {id, name, email, role, permissions[], establishment{id, name, name_en, brand (العلامة بلغة الطلب), vat_number, prices_include_vat, currency}, branches[{id, code, name}]}}`
`POST /auth/logout` — يغلق جلسة هذا الجهاز (الأكسس والرفرش).
`POST /auth/switch` — `{pin, cash_register_id?}` ← نفس رد الدخول: تبديل الموظف على جهاز مشترك (كاشير لوحي، TAS-3624) برمزه السريع، وهو «رمز الموافقة» في المستخدمين (4–6 أرقام، فريد في المنشأة). تُفتح جلسة لصاحب الرمز بحقول جهاز الجلسة الحالية، وتُغلق الجلسة الحالية إن كان موظفًا آخر. يلزمه صلاحية `sell`، ومع `cash_register_id` أن يكون الصندوق من صناديقه. الخطأ `422` على `pin`، وبعد خمس محاولات خاطئة للجهاز ينتظر دقيقة.

`POST /auth/pin` — `{pin, pin_confirmation, current_pin?}` ← `{message, user}`: يعيّن الموظف رمزه السريع بنفسه (BUG-4670). شاشة قفل التطبيق تطلبه حين يكون `user.has_pin` (في `/me` والدخول) `false`، ومن له رمز يرسل `current_pin`. الرمز المستخدم لموظف آخر يُرفض برسالة عامة، والرفض يُحسب من محاولات الجهاز الخمس مع `/auth/switch`.
`GET /auth/sessions` ← `{data: [{id, device_name, platform, ip, last_used_at, created_at, expires_at, current}]}` — الأجهزة المتصلة بحساب المستخدم.
`DELETE /auth/sessions/{id}` — ينهي جلسة جهاز من جلسات المستخدم نفسه. `DELETE /auth/sessions` ينهي كل الأجهزة إلا هذا (`{count}`).
- مسارات الجلسات تعمل ولو انتهى اشتراك المنشأة. وتُنهى جلسات المستخدم كلها عند تغيير كلمة مروره أو تعيينها من الرابط، وعند «الخروج من الأجهزة الأخرى» في «حسابي»، وعند إيقافه (وتوكن المستخدم الموقوف يُرفض دائمًا). وتظهر الأجهزة في «حسابي» على الويب مع زر إنهاء لكل جهاز.
- التوكنات الصادرة قبل الجلسات تبقى صالحة 14 يومًا من الترحيل ثم تنتهي.

`POST /device-info` (الحد 10 بالدقيقة) — `{manufacturer?, brand?, model?, device?, android?, app_version?, sunmi_service?, printer_packages[]?, print_services[]?, webview?, webview_package?, bluetooth_log[]?}` ← `{ok}`. ‏`bluetooth_log` آخر 40 سطرًا من سجل اتصال طابعة البلوتوث (كل سطر حتى 300 حرف)، ويُحفظ في سجل الخادم للدعم فقط (BUG-4551). يرسله التطبيق مرة لكل نسخة من التطبيق أو من محرك الويب. يُحفظ الطراز والأندرويد ونسخة التطبيق ونسخة محرك الويب (Android System WebView، مثل `97.0.4692.98`) في جلسة الجهاز (`api_sessions.device`)، فيظهر الجهاز في «حسابي»، ونسخة المحرك للدعم في سجل المتجر بلوحة المنصة (مع إشارة «محرك قديم: النسخة المتوافقة» إن كان أقدم من Chrome 111). التطبيق لا يطلب من المستخدم تحديث المحرك، والصفحات تتكيف معه (TAS-3482).

`GET /device-settings?model=` ← `{data: {model, printer?, printer_on?, auto_print?, sell_mode?, tables?}|null}` و`PUT /device-settings` — `{model, printer?: {kind: device|os|network|bluetooth, id?, name?, host?, port?, paper?, address?, mode?}, printer_on?, auto_print?, sell_mode?, tables?}`: إعدادات جهاز التطبيق على حساب المستخدم بطراز الجهاز (الشركة والطراز، بلا فرق في الحروف والمسافات)، لآخر عشرة أجهزة (BUG-4671). يحفظها التطبيق كلما تغيّرت، ويسترجعها بعد الدخول إن لم يكن في الجهاز إعداد (حذف التطبيق وتثبيته يمسحه ويغيّر `device_id`).

`GET /wallet-pass` ← `{data: {available: [{key, name}], channels: [menu|online|kitchen], waiting, apple_url, google_url}}` و`PUT /wallet-pass` — `{channels: [...]}`: بطاقة الموظف في المحفظة (TAS-3938). الرابط لمحفظة الجهاز وحدها (Apple على iPhone، وGoogle على أندرويد)، يفتحه التطبيق في المتصفح، فتصل إلى الموظف إشعارات الطلبات الجديدة على شاشة القفل. `available` فارغ إن لم تُضبط مفاتيح المحفظة أو لا قناة له.

`GET /order-alarm` ← `{data: {available, on, tone, tones: [{key, name}], poll, count, last: {menu?, online?, kitchen?}, lines[], url}}` و`PUT /order-alarm` — `{on?, tone?: pager|message|bell}`: منبّه الطلب الجديد (TAS-3945) بتفضيل الموظف نفسه في الموقع. يسأل التطبيق كل `poll` ثانية، و`last` أعلى رقم منتظر في كل قناة من قنوات بطاقة الموظف: يرن التطبيق ما دام فيه رقم أعلى مما أسكته الموظف، ويتوقف حين يُقبل الطلب أو يُفتح. `available` = false لمن لا قناة له (لا رنين).

الصلاحيات المهمة للتطبيق: `request-invoice` (إرسال طلب فاتورة)، `discount` (بدونها أي خصم يتصفّر).

## بيانات البيع
`GET /registers` ← الصناديق في فروع المستخدم: `{id, code, name, branch{id, code, name}, location{id, name}, is_open, restaurant, services[]}` — `restaurant` = وضع المطعم في فرع الصندوق (تبويب «الطاولات»)، و`services` أنواع الطلب المتاحة في الفرع كما في نقطة البيع بالويب (`dine_in`، `takeaway`، `pickup`، `delivery`؛ الفرع السحابي: `delivery`، و`pickup` إن فُعّل الاستلام في طرق الطلب). فارغة خارج وضع المطعم
- (TAS-3695) ومع كل صندوق `opened_at` (ISO، وقت فتح الوردية أو null) و`cat_layout` (`side` عمود تصنيفات جانبي، أو `top` صف أعلى الأصناف كما في نقطة البيع بالويب). و`GET /me` يرجّع في `establishment` أيضًا `logo` (رابط الشعار أو null) و`logo_mono`.
- (TAS-3700) ومع صندوق وضع المطعم `note_hint`: ‏`{kitchen, chips[]}` تلميح ملاحظة المطبخ واقتراحاتها حسب نشاط الفرع (`NoteHints`)، بلغة `X-Locale`. وnull لغير المطعم.
- (TAS-3925) و`prep_name`: اسم قسم التجهيز من نشاط الفرع بلغة `X-Locale` («المطبخ» للمطعم، و«ركن التحضير» للمقهى، و«المعمل» للحلويات والمخبوزات، و«قسم التجهيز» لغيرها)، ليُكتب به زر الإرسال وشاشته. وnull لغير المطعم. ورسائل الخادم التي فيها «المطبخ» تصل بهذا الاسم.
- (TAS-3700) و`favorites`: ‏`{pinned[], top[], ids[]}` أرقام أصناف شريط «الأكثر استخدامًا» (`PosFavorites`): المثبتة بترتيب التاجر، ثم الأكثر مبيعًا في فرع الصندوق آخر 30 يومًا، و`ids` الاثنان معًا حتى 12. تُجلب الأصناف بـ `GET /products?ids=`.
`GET /categories` ← `{id, public_id, name, name_en, parent_id, depth, path, image, icon, icon_svg}` مرتبة شجريًا (الأب ثم فروعه)، و`path` مثل «أغذية › ألبان»، و`image` رابط WebP أو null، و`icon` مفتاح أيقونة من المكتبة و`icon_svg` رسمها (خطي 24×24 بلون `currentColor`) أو null. العرض بالأولوية: الصورة ثم الأيقونة ثم الحرف الأول.
`PATCH /categories/{public_id}` (صلاحية المخزون) ← `{name?, name_en?, icon?}`، و`icon: null` يحذف الأيقونة، واختيار أيقونة يحذف صورة التصنيف. يُرجع التصنيف.
`GET /category-icons` ← `[{group, name, icons: [{key, name, svg}]}]` مكتبة الأيقونات بمجموعاتها.
`GET /products?register_id=&q=&category_id=&per_page=50&page=1` — `category_id` يشمل التصنيف وكل فروعه، والصنف يطابق بتصنيفه الأساسي أو بأي تصنيف إضافي له (TAS-3751). والصنف المخفي عن قناة «نقطة البيع» (قنوات العرض، TAS-3752) لا يظهر في القائمة ولا في البحث.
- الأسعار بسعر فرع الصندوق، والرصيد من معرض الصندوق (`stock` = null للخدمات).
- كل صنف: `{id, sku, name, name_en, category, category_id, category_ids, type, unit, price, vat_rate, stock, barcodes[], units[{id, name, factor, price, barcode}], warranty_months, weight, hs_code, origin_country, modifiers[]}` — `weight` بالكيلوجرام، و`hs_code` رمز التنسيق الجمركي، و`origin_country` بلد المنشأ ISO2، وnull إن لم تُحدد (TAS-3759)
- `modifiers` إضافات الصنف (وضع المطعم): `[{id, name, min, max, allow_qty, options[{id, name, price, default, max_qty, image}]}]` — `image` صورة الخيار (المرفوعة له أو صورة الصنف المرتبط، وnull بلا صورة)، و`min` 1 = إجباري، و`max` 1 = خيار واحد وnull = بلا حد، وسعر الخيار يزيد سعر الوحدة.
- `allow_qty` = true (TAS-3640): يتكرر الخيار بعدد (بكج 6 حبات: كلاسيك 2، ماربل 3…). يُرسل رقم الخيار في `modifiers[]` مكررًا بعدده، و`min`/`max` على مجموع الأعداد، و`max_qty` حد الخيار الواحد (null = بلا حد). السعر الإضافي والمكوّن المخزني يُضربان في العدد، وفي نسخة السطر (`modifiers` في الطلب والفاتورة) يحمل الخيار المكرر `qty` وسعره للعدد كله، والنص «ماربل ×3». وفي غير هذه المجموعات يُحسب الرقم المكرر مرة واحدة.
- `unit` = الوحدة الأساسية (المخزون بها)، و`units` = علبة/كرتون: `factor` كم وحدة أساسية فيها.
- المتغيرات (لون/مقاس) أصناف عادية: `parent_id` = الصنف الأب، و`variant` = `{"اللون": "أسود", "المقاس": "42"}` (null للصنف العادي). الصنف الأب نفسه ما يرجع (ما يُباع).
- `meta: {current_page, last_page, per_page, total}`

`GET /products/barcode/{code}?register_id=` ← `{data: <صنف>, unit_id}` — باركود الكرتون يرجّع `unit_id` للكرتون، و`404` لو الباركود غير معروف.
`GET /customers?q=` ← أول 30 عميل بالاسم أو الجوال أو الرقم الضريبي، ومع كل عميل `price_list` (قائمته أو قائمة مجموعته، أو null) و`balance` (موجب = عليه).
`POST /customers` `{name, phone?, kind?: individual|company}` ← 201 `{party: {id, name, phone, code, vat_number, kind, label}}`: الإضافة السريعة نفسها في الموقع (TAS-3695). الجوال المسجل لعميل آخر ← 422 ومعه `existing` (العميل صاحب الجوال) ليُختار بدل التكرار.
`GET /customers/{id}/addresses` ← `{addresses: [{id, label, line, contact, phone, default, pin}]}` (الافتراضي أولًا)، و`POST /customers/{id}/addresses` بحقول عنوان ملف العميل (`label` إجباري، و`city`، و`district`، و`street`، و`building`، و`details`، و`phone`، و`contact_name`، و`lat`/`lng` من الخريطة، و`is_default`) ← 201 `{address}`. أول عنوان يصير الافتراضي.
`GET /pos/map-pick?register=&lat?&lng?` (صفحة ويب تُفتح برابط `POST /merchant/web-session`) ← خريطة موقع التوصيل بمناطق توصيل الفرع والبحث. «تأكيد الموقع» يرسل `{lat, lng, address, zone}` إلى قناة JavaScript `LfeenMap`، و«موقعي» يرسل `{me: true}` فيرد التطبيق بـ `window.mapGo(lat, lng)`.

### حساب العميل (صلاحية `sell` أو `quote` أو `manage-cash`)
`GET /customers/{id}/account` ← `{id, code, name, phone, vat_number, balance, credit_limit, available_credit, payment_terms_days, overdue, buckets[{key, label, amount}], open_documents[{id, number, date, due, open, days}], movements[30 الأحدث أولاً: {date, document, description, debit, credit, balance, url}], statement_url, reminder_url}`
- `days` > 0 = متأخر بالأيام، 0 = يستحق اليوم، سالب = باقي. `url` في الحركة = رابط الفاتورة العام. `reminder_url` = واتساب جاهز بالمتأخرات (null لو ما فيه متأخر أو جوال).
`POST /customers/{id}/statement-link` (`renew`: true يبدّل الرابط ويبطل القديم) ← `{statement_url, whatsapp_url}` — رابط الكشف العام `/st/{token}` (بدون دخول، طباعة وPDF).

### تحصيل دفعة من العميل (صلاحية `collect`)
- `collect` في `GET /customers/{id}/account` = `{terminals[{id, name, terminal_id, branch_id, fields, attachments}], accounts[{id, name, type, fields, attachments}], cash, cheque}` لمن عنده الصلاحية، وإلا null.
`POST /customers/{id}/payments` `{method: cash|card|transfer|cheque, amount, payment_terminal_id (للشبكة), financial_account_id + reference (للتحويل), cheque_number + cheque_bank + due_date (للشيك — يدخل «تحت التحصيل» مو العهدة), allocations?: {<open_documents.id>: amount} (فواتير محددة، الباقي على الأقدم), note?, register_id?}` ← 201 `{id, amount, method, method_label, in_custody, balance, voucher_number (RV-…), voucher_url (رابط السند العام A4/حراري/PDF), receipt_whatsapp_url}`
- طرق الدفع (TAS-2696): كل جهاز وحساب في `collect` معه `fields[{key, label, input: text|date|phone|last4|id|card_scheme, required, options?}]` (‏`card_scheme` «نوع البطاقة» لأجهزة الشبكة غير المربوطة، اختياري افتراضيًا، ومعه `options[{value: mada|visa|mastercard|applepay|amex|other, label}]`؛ يُرسل الرمز، ويقبل الخادم «مدى» أو Visa نصًا، والجهاز المربوط لا يُطلب منه لأنه يرجع النوع بنفسه، TAS-4134) و`attachments[{key, label, required}]`، ومعهما `collect.cash` و`collect.cheque` لهذين النوعين. أرسل القيم في `details: {<key>: value}` (المرجع `reference` في حقله كما هو)، والمرفقات أرقامًا في `attachments: {<key>: id}` بعد رفعها. الناقص أو غير الصحيح ← 422 على `reference` أو `details.<key>` أو `attachments.<key>`.

### طرق الدفع والمرفقات
`GET /payment-methods` ← `{data: [{type: cash|card|bank|wallet|bnpl|cheque, label, methods: [{method: cash|card|transfer|cheque, id (الجهاز أو الحساب، null للنقد والشيك), name, provider?, terminal_id?, integrated?, fields[…], attachments[…]}]}]}` — النوع ثم طرقه (البنوك تحت التحويل، والأجهزة تحت الشبكة، وتابي وتمارا تحت الدفع الآجل)، والأنواع بلا طرق لا تظهر.
`POST /payment-attachments` (multipart: `kind` = transfer_receipt | card_slip | order_confirmation | cheque_image | payer_id_copy | other، و`file` صورة أو PDF حتى 5 ميجابايت) ← 201 `{data: {id, kind, label, name, size}}`. المرفق لمن رفعه فقط ويُستخدم مرة واحدة.

- النقد يدخل عهدة المحصّل (`in_custody` = true، خارج وردية الدرج) ويظهر في «عهدة المندوبين» على الويب ليتسلّمه الكاشير بسند تحويل. الشبكة على حساب الجهاز (صندوق فرع الجهاز)، والتحويل على الحساب المختار. رصيد العميل ينقص فوراً.
- `custody.amount` في `GET /deliveries` يشمل التحصيلات النقدية اللي ما تسلّمت.

`GET /suppliers?q=` (purchase | request-purchase | manage-cash) ← الموردين بالرصيد (سالب = مستحق للمورد، الأكبر أول). `GET /suppliers/{id}/account` = نفس شكل حساب العميل مع `side`/`is_supplier`، والأعمار وفواتير المشتريات المفتوحة؛ `collect`/`statement_url`/`reminder_url` = null للمورد.

`GET /collections/mine?days=1..31` (صلاحية collect) ← `{today: {count, total, by_method[{method, label, amount}]}, custody: {amount, count, oldest_at, balance, limit}, cheques_held: {count, amount} (أوراق شيكات مع المحصّل ما تسلّمت للمكتب — تظهر في items مهما كان تاريخها), days, items[{id, amount, method, method_label, reference, at, party{id,name}, via, status: custody|settled|direct|cheque_held|cheque_<pending|collected|bounced|cancelled>, status_label, settlement{number,date}|null}]}`
- `custody.amount` = التحصيلات الميدانية في العهدة، و`balance` = رصيد العهدة كامل (مع نقد التوصيل)، و`limit` = حد العهدة (null = بدون حد). `GET customers/{id}/account` يرجّع `collect.custody {balance, limit, available}`؛ التحصيل النقدي فوق الحد ← 422 على `amount` (الشبكة والتحويل ما يتأثرون).
- القائمة = تحصيلاتك الميدانية في آخر `days` يوم + أي نقد لسه في عهدتك مهما كان قديم. يتسلّم من «عهدة المندوبين» على الويب فيصير `settled` برقم سند التسليم. تقرير الويب: «تحصيلات المحصّلين» (`/reports/collector-collections`).

أحجام الصنف (TAS-3404): `GET /products/{parent}/variants` يرجّع في `parent` الحقل `sizes` = true حين تكون المتغيرات بخيار واحد (الحجم: عادي، وسط، كبير)، وكل متغير فيه `variant_en` (اسم الحجم بالإنجليزية أو null) و`modifiers` (إضافاته، وهي إضافات الصنف الأب نفسها). يُطلب الحجم برقم المتغير نفسه في `product_id`، والسعر من الخادم.

قوائم الأسعار: أضف `party_id=` لـ `/products` و`/products/barcode/{code}` و`/products/{parent}/variants` فيرجع `price` حسب قائمة العميل (لكمية 1) و`base_price` = سعر التجزئة. شرائح الكمية تنحسب عند الإصدار، و`estimated_total` في الطلب يطبّق القائمة.

## طلب إصدار فاتورة للصندوق
`POST /invoice-requests`
```json
{
  "cash_register_id": 3,
  "party_id": null,
  "notes": "العميل عند الكاشير",
  "items": [
    {"product_id": 12, "unit_id": 5, "quantity": 1},
    {"product_id": 12, "quantity": 2, "discount": 0}
  ]
}
```
← `201 {data: <طلب>}` — يظهر فوراً في شاشة نقطة البيع على الصندوق، والكاشير يحصّل ويصدر الفاتورة.

`GET /invoice-requests?status=pending|accepted|rejected|cancelled` ← طلبات المستخدم (20 بالصفحة).
`GET /invoice-requests/{id}` · `POST /invoice-requests/{id}/cancel` (المعلّق فقط، ولصاحبه).

بعد إصدار الطلب تعرض `items` أسطر الفاتورة كما صدرت (السعر شامل الضريبة حين أسعار المنشأة شاملة)، و`invoice.key` لطباعتها على طابعة الجهاز.

## جهاز الكاشير: البيع من الجهاز والطباعة (صلاحية `sell` — TAS-3284)
- `POST /pos/total` `{cash_register_id, party_id?, promo_code?, items}` ← `{data: {total, vat, terminals: [{id, name}]}}`: الإجمالي كما ستصدر الفاتورة (قائمة أسعار العميل والعروض) بلا حفظ، وأجهزة الشبكة غير المربوطة آليًا في فرع الصندوق.
- (TAS-3695) ويرجّع أيضًا `accounts: [{id, name, type: bank|wallet|bnpl|delivery, bank_name, req: {fields[{key,label,input,required}], attachments[…]}}]`، وهي طرق التحويل كما في نافذة الدفع بالموقع. البيع بها `{method: transfer, amount, financial_account_id, reference, details?}`.
- كود الخصم (TAS-3702): `POST /pos/total` مع `promo_code` يرجّع `promo: {code, name, summary, invoice, discount, lines[]}` (‏`invoice=true` لكود خصم الفاتورة يتوزع على الأصناف المشمولة، و`lines` خصم كل سطر بترتيب `items`)، أو `422` على `promo_code` بسبب واضح (غير صحيح، منتهٍ، أقل من الحد الأدنى للفاتورة، لا يشمل السلة). ويُرسل الكود نفسه مع `POST /pos/sales`. و`GET /registers` يرجّع `discounts: {line, invoice, codes}` أزرار الخصم الظاهرة من سياسات البيع، ويرفض الخادم المخفي (`422`).
- `POST /pos/sales` بحقول البيع في نقطة البيع نفسها (`cash_register_id`، `client_uuid`، `party_id`، `items`، `payments[{method: cash|card|credit…, amount, payment_terminal_id?, reference?}]`) ← `201` بيانات الفاتورة (`id`، `key`، `number`، `total`، `change_due`…) و`print`. يحتاج وردية مفتوحة، و`client_uuid` نفسه يعيد الفاتورة نفسها (`duplicate: true`). وفي وضع المطعم يُرسل معها `restaurant {service, table_id?, guests?, order_id?, revision?, items[{product_id, quantity, note?, modifiers[]}]}` فيُغلق الطلب بالفاتورة نفسها (أو يُنشأ ويُغلق للسفري المباشر)، والرد فيه `restaurant {order_id, number, service, table?}` (رقم الطلب اليومي للنداء) و`kitchen_keys` مفاتيح تذاكر المطبخ لطباعتها بـ `GET /print/kitchen/{key}` حين `kitchen_print` = `device` (TAS-3624).
- رابط الدفع (TAS-3306): `POST /pos/total` يرجّع أيضًا `pay_link` (‏`methods[{key,label,brands?}]`، و`later` لتابي وتمارا، و`minutes`، و`minutesOptions[{m,label}]`، و`send[{key,label,auto}]`) أو `null` بلا دفع إلكتروني مفعّل. البيع به: `payments: [{method: link, amount: <الإجمالي>}]` و`pay_link: {methods, phone?, via?: whatsapp|sms|qr|copy, minutes?}` (‏`phone` إجباري إلا مع `qr` و`copy`، وبلا جوال لا يُنشأ ملف عميل، TAS-3361) ← `201` بلا فاتورة: `{pending: true, pay_request_id, reference, total, pay_link{url, text, state, whatsapp, sms, qr?, expires_ts, now_ts, paying, direct, failed}, sent}`، و`failed` ‏`{id, key, reason, at, ts, retrying, left}` آخر محاولة رفضها البنك والرابط ما زال صالحًا (TAS-3361) أو null: ‏`retrying=true` رفض لم يُنهِ الدفعة والعميل يجرّب بطاقة أخرى في صفحة الدفع نفسها و`left` المحاولات الباقية (TAS-3425)، و`key` يتغير مع كل رفض (للتنبيه مرة لكل رفض). الفاتورة تصدر عند نجاح الدفع فقط.
- الدفع بالبطاقة على جوال الموظف (نير باي Terminal SDK، TAS-4030): جهاز الشبكة بالمزوّد `nearpay` يظهر في `POST /pos/total` ‏`terminals[]` بـ `softpos: "nearpay"` و`tid`، ولا يظهر في نقطة البيع على الموقع. الخطوات:
  1. `POST /softpos/terminals/{id}` `{cash_register_id, amount}` ← `{data: {uuid, status: pending, minor, reference, nearpay: {environment: sandbox|production, country, tid, login: jwt|otp, jwt?, google_cloud_project_number, huawei_safety_detect_key, timeout, reverse_seconds}}}`. ‏`jwt` يوقّعه الخادم من إعداد الجهاز (‏`terminal.jwtLogin`)، ومع `login=otp` يدخل الموظف بجواله في التطبيق. ‏`422` إن كان الإعداد ناقصًا.
  2. التطبيق يشتري بـ `terminal.purchase(amount=minor, intentUUID=uuid, customerReferenceNumber=reference)` ثم `POST /softpos/{uuid}/result` بالحقول الموحدة لأجهزة الشبكة (`status` ‏approved|declined|cancelled|timeout|failed، و`rrn` إجباري مع الموافقة، و`auth_code`، و`card_scheme` مثل mada|visa|mastercard، و`masked_pan`، و`response_code`، و`message`، و`amount`، و`raw`) ← `{data: {uuid, status, approved, rrn, card_label, masked_pan, message}}`. المكررة بعد انقطاع لا تكرر الحركة.
  3. `POST /pos/sales` بالدفعة `{method: card, amount, payment_terminal_id, terminal_transaction: <uuid>}`. الدفعة تحفظ `reference` = RRN و`meta: {card_scheme, masked_pan, auth_code, terminal_transaction, provider}`.
  4. إن لم تصدر الفاتورة: `terminal.reverseTransaction(intentId=uuid)` خلال 60 ثانية ثم `POST /softpos/{uuid}/reverse` `{message?, raw?}` ← `status: reversed` بحركة معاكسة على حساب الجهاز. العملية التي صدرت بها فاتورة لا تُعكس (`422`).
  - الاسترداد (صلاحية `approve`): `POST /softpos/{uuid}/refund` `{amount?}` ← عملية جديدة `{uuid, type: refund, minor, reference, refund_of, nearpay}` لا تتجاوز المتبقي، ثم `terminal.refund(intentUUID=refund_of, refundUUID=uuid)` و`POST /softpos/{refund uuid}/result`، فتُسجَّل حركة خارجة بتصنيف مرتجع مبيعات.

- `GET /pos/pay-links/{id}` (يُستطلع حتى يُدفع) و`POST /pos/pay-links/{id}/send {via, phone?}` (‏`phone` لرابط صدر بلا جوال ثم يُرسل برسالة أو واتساب) و`/cancel` و`/expiry {minutes}` ← الشكل نفسه، و`invoice` بعد الصدور ومعه `key` و`print` لطابعة الجهاز.
- `GET /pos/invoices?register=<id>&scope=shift|today|register&q=&page=` ← `{last, items[{key, number, kind, total, reprints…}], more}`.
- `GET /pos/store-orders?tab=active|completed|cancelled&q=&page=` ← `{tabs[{key,label,count}], items[{key, number, status, status_label, fulfilment, customer, phone, items, total, date, time, invoice{key,number}|null, awb, carrier, url}], more}` — طلبات المتجر الإلكتروني في فروع الموظف (صلاحية sell، بلا ما لم يكتمل دفعه). الطباعة على الجهاز من `GET /print/pick-list|waybill/<key>` و`/print/invoice/<invoice.key>`، وصفحة الطلب `url` عبر `POST /merchant/web-session` (TAS-3840).
- `GET /pos/store-orders/<key>` ← `{data: {key, number, status, status_label, fulfilment, branch, created_at, customer{name,phone}, address, map, notes, items[{name, unit, quantity, price, total, options[], note}], subtotal, delivery_fee, total, due, invoice|null, shipping{carrier, service, awb, status, cost, tracking_url, events[{at,text,city}]}|null, actions[{key, label, style: primary|secondary|danger, input?: awb|reason|payment, confirm?}], registers[{id,name}], terminals[{id,name}], url}}` — الطلب شاشةً أصلية في وضع البيع. و`POST /pos/store-orders/<key>/<accept|ready|ship|track|cancel-shipment|cancel|collect>` (‏ship: ‏`awb` للشركة اليدوية، وcancel: ‏`reason`، وcollect: ‏`cash_register_id` و`method` cash|card و`payment_terminal_id` للشبكة، ويُحصَّل الباقي `due`) ← `{message, data, print: invoice|waybill|null}`، وما لا يتاح لحالة الطلب ← 422. وطلب شركة الشحن (BUG-4955) لا يأتي فيه `collect` ولا `registers` قبل تسليم الشحنة: المدفوع في المتجر تصدر فاتورته آليًا عند وصولها، والمستحق عند الاستلام يُحصَّل بعدها. وورقة `pick-list` له «بيان الشحنة» (ليست فاتورة ضريبية) تُطبع مع الشحنة.
- `GET /print/{invoice|gift-card|kitchen|session|test|pick-list|waybill}/{key}[?copy=reprint][&size=58|80|a4]` ← `{data: print}` (test بمفتاح الصندوق `key` من `/registers`). ‏pick-list (ورقة التجهيز) وwaybill (البوليصة، بعد إنشائها) بمفتاح طلب المتجر (TAS-3779)، بصلاحية `sell` في فرع الطلب. و`print.pdf` = true حين البوليصة ملف PDF من شركة الشحن: يُنزَّل الرابط ملفًا وتُرسم صفحاته بعرض الورق بدل رسم صفحة HTML. صفحة الطلب داخل التطبيق ترسل `{kind, key, copy}` إلى قناة `LfeenPrint` بدل نافذة الطباعة. `size` (‏TAS-3385): ‏58 افتراضيًا، و80 لطابعة إيصالات على الشبكة (‏576 نقطة، 72 ملم)، وa4 لـ AirPrint وطباعة النظام (الفاتورة وبطاقة الهدية وورقة التجهيز؛ والباقي يرجع 80).
- `GET /printers` ← `{data: [{id, name, host, port, paper: thermal80|thermal58|a4|label, branch}]}`: طابعات الشبكة الفعّالة في فروع المستخدم (‏TAS-3385). يطبع عليها التطبيق مباشرة بأوامر ESC/POS على `host:port`.
- `print` = `{url, dots: 384, mm: 48, size: "58", expires_at}` (وبمقاس 80: ‏`dots: 576, mm: 72`، وa4: ‏`dots: 0, mm: 210`): رابط موقّع لعشر دقائق لصفحة الإيصال نفسها في الموقع بعرض 58 ملم (بلا شريط الأدوات). يفتحه التطبيق بلا توكن، ويرسمه بعرض 384 نقطة ويطبعه على الطابعة المدمجة (Sunmi). `copy=reprint` يطبع «نسخة — إعادة طباعة» ويسجلها في الفاتورة.
- الوردية (صلاحية `open-registers`): `GET /registers/{id}/session` ← `{register, session: {key, opened_at, opened_by, opening_cash, summary, terminals: [{id, name, tid, expected}]}|null, can_open, denominations: [500…0.25], count_denominations}`، و`POST /registers/{id}/session {opening_cash}` ← `201`، و`POST /sessions/{key}/close {counted_cash?, denominations?: {قيمة: عدد}, terminals?: {id: إجمالي تقرير الجهاز}, notes?}` ← `{…, number, counted_cash, expected_cash, difference, print}` (تقرير الإغلاق Z برقم `Z-<رمز الصندوق>-<تسلسل>` وباركود).
  - `summary.payments` (TAS-3705): طرق الدفع المستخدمة فعلًا `[{key, method, label, sales, refunds, net, count}]` (النقد والشبكة طريقة واحدة، والتحويل باسم حسابه: بنك، تابي، تمارا، محفظة)، و`summary.movements`: حركات الصندوق غير البيع `[{category, label, in, out, count}]` (مشتريات، مصروف بنوعه «مصروف — مستلزمات تشغيل»، سند صرف لمورد، سلفة، إيداع، سحب…).
  - `summary.card_schemes` (TAS-4134): الشبكة حسب نوع البطاقة `[{scheme: mada|visa|mastercard|applepay|amex|other|"", label, count, net}]` من الجهاز المربوط أو مما اختاره الكاشير (`""` = غير محدد)، وفارغة إن لم يُعرف نوع أي عملية. و`summary.online_cards` الدفع الإلكتروني بنوع البطاقة («Apple Pay (مدى)»).
  - `count_denominations = true` (إعداد التاجر «عدّ النقد بالفئات عند إغلاق الوردية» في سياسات البيع): الإغلاق بالمجموع وحده يُرفض `422` على `denominations`.
- الأجهزة والربط (TAS-3715): `GET /pos/diagnostics?register=<id>` ← `{data: {register, shift, terminal, kitchen, screen, printers, server_time}}`. كل عنصر `{state: ok|warn|error|off, title, problem, fix}` بنص الواجهة بلغة المستخدم، ومعه: `shift.open/opened_by/hours` (‏`warn` بعد 16 ساعة)، و`terminal.terminals[{id, name, tid, integrated, register, last_seen}]` (أجهزة الفرع العامة وأجهزة هذا الصندوق؛ المربوطة آليًا لا تُستعمل في التطبيق)، و`kitchen.flow`، و`kitchen.print_at: always|device|none`، و`kitchen.stations[{name, receive, printer, problem}]`، و`kitchen.stuck` (تذاكر في طابور طابعة القسم أقدم من دقيقتين)، و`screen.screens[{key, device, online, last_seen}]` (‏online = قرأت حالتها خلال 3 دقائق). و`url` لصفحة الإعداد في الموقع لمن يملك صلاحية `settings`، وإلا `null`. الطابعة والمزامنة والشاشة الثانية يفحصها الجهاز نفسه.
- شاشة العميل من التطبيق (TAS-3715، المسارات نفسها في نقطة البيع بالموقع): `GET /pos/screens?register=` ← `{screens[{key, device, paired_at, last_seen_at}]}`، و`POST /pos/screens/claim {register, code}` (الكود الظاهر على الشاشة في `/cs`)، و`DELETE /pos/screens/{key}`، و`POST /pos/screens-push {register, state}` (‏`state.type = cart` بالأسطر `{name, unit, qty, price, total}` ومعها `net, vat, total, paid, rest, party`، أو `done` بـ `number, total, change`) ← `{screens: 0|1}`.

## عروض الأسعار (صلاحية `quote`)
`POST /quotations`
```json
{ "cash_register_id": 1, "party_id": 12, "buyer_name": null, "buyer_phone": null, "valid_days": 15, "notes": "…", "send": true,
  "items": [{ "product_id": 5, "unit_id": null, "quantity": 2, "discount": 0 }] }
```
عميل غير مسجل: `buyer_name` (+ `buyer_phone` لرابط واتساب). الأسعار بنفس قواعد الصندوق (سعر الفرع، الوحدات، العروض الترويجية) وتتثبت في العرض.
← `201 {data: {id, number, status, total, public_url, pdf_url, whatsapp_url, items[], …}}` — `send=true` (الافتراضي) يجعله «مرسل للعميل» فيقدر العميل يقبل أو يرفض من `public_url`.

`GET /quotations?status=&all=1` (عروضي، أو كل عروض فروعي مع all) · `GET /quotations/{id}` · `POST /quotations/{id}/send`.
التأكيد كأمر بيع وحجز الكمية والفوترة من شاشة الويب.

شكل الطلب:
```json
{
  "id": 7, "number": "REQ-MAIN-000007", "status": "accepted", "status_label": "تم إصدار الفاتورة",
  "cash_register": {"id": 3, "name": "صندوق 1", "branch": {"id": 1, "code": "MAIN", "name": "..."}},
  "party": null, "notes": "...", "reject_reason": null,
  "items": [{"product_id": 12, "name": "كيبل USB-C", "unit_id": 5, "unit": "علبة", "quantity": 1, "price": 270, "discount": 0, "line_total": 270}],
  "estimated_total": 328,
  "created_at": "2026-11-27T04:40:00+00:00", "processed_at": "...",
  "invoice": {"id": 91, "number": "INV-MAIN-000091", "total": 328, "vat": 42.78, "public_url": ".../i/<token>", "pdf_url": ".../i/<token>/pdf"}
}
```
- `estimated_total` تقدير بأسعار الفرع الحالية؛ الإجمالي النهائي في `invoice.total` بعد الإصدار.
- `below_cost_mode` إعداد المنشأة للبيع بأقل من التكلفة (`allow` | `warn` | `block`)، و`items[].below_cost` رسالة السطر الذي صافي سعره بعد الخصم أقل من تكلفته (وإلا `null`): يعلّمه التطبيق، ويتصرف الصندوق حسب الإعداد عند التحصيل (TAS-3219).
- `public_url` رابط الفاتورة للعميل (فيه QR الهيئة)، و`pdf_url` نسخة PDF.

## موظف الاستقبال: استلام السيارة أو الجهاز وفحصه (إضافة `workshop`، صلاحية `sell` أو `request-invoice` أو `intake` — TAS-3285 وTAS-3286)
`GET /work-orders/meta` ← الفروع ومراكز الصيانة، و`kinds`، و`fuel` (0–8)، و`check_states` (`ok` سليم | `attention` يحتاج متابعة | `damaged` تالف)، و`technicians`، و`max_photos`، و:
- `by_kind.vehicle` و`by_kind.device`: لكل نوع `item_label` و`identifier_label` (رقم اللوحة، أو الرقم التسلسلي / IMEI)، و`checks` (بنود فحص النوع بترتيبها)، و`views` (مناظر رسمته: `key` و`label` و`view_box` و`svg`)، و`accessories`، وأعلام الحقول `odometer` و`fuel` (السيارة) و`passcode` (رمز قفل الجهاز).
- مناظر الجهاز: `screen` (الأمام والشاشة)، و`rear` (الخلف)، و`edges` (الأطراف والمنافذ)، و`laptop`. وبنود فحصه: `screen`، `battery`، `charging`، `cameras`، `audio`، `buttons`، `frame`، `back_cover`، `network`، `biometrics`، `liquid`، `power`.
- `checks` و`views` في الجذر هي قائمة السيارة كما كانت (توافق التطبيق 1.2).

الدور الجاهز «موظف استقبال» (صلاحية `intake` وحدها، ويُنشأ مع تفعيل إضافة الورشة): يفتح الأوامر ويعدّل الاستلام والفحص، ويصوّر، ويأخذ التوقيع، ويرسل تقرير الفحص. لا يرى الأسعار (لا `estimate` ولا `lines` ولا `total` ولا `registers` في الرد، و`next` فارغة)، وتُهمل `estimate` و`technician_id` و`promised_on` في الإنشاء، ويُرفض بـ `403` تعديل `items` أو `estimate` أو `report` أو `technician_id` أو `promised_on`، وتغيير الحالة، وطلب الفاتورة. والرد الكامل فيه `can: {prices, status, invoice}`.

`POST /work-orders`
```json
{ "branch_id": 1, "location_id": null, "kind": "vehicle", "party_id": null, "customer_name": "سالم", "customer_phone": "0551112233",
  "item": "تويوتا كامري 2020", "identifier": "أ ب ج 1234", "problem": "صوت في الفرامل",
  "intake": { "odometer": 85230, "fuel": 3, "accessories": ["الإطار الاحتياطي"], "condition": "…",
    "damage": [{ "v": "side", "x": 40, "y": 55, "note": "خدش الباب" }],
    "checks": { "tires": { "s": "attention", "note": "الإطار الأمامي ممسوح" }, "lights": { "s": "ok" } } } }
```
- `damage[].x` و`y` نسبة مئوية (0–100) من `view_box` للمنظر `v`، ويُقبل فقط منظر من رسمة نوع الأمر. البنود غير المعروفة لنوع الأمر في `checks` تُهمل، وترتيبها يؤخذ من `meta.by_kind.<kind>.checks` لا من الرد. وللجهاز `intake.passcode` (رمز القفل، لا يُطبع في الإيصال).
- ← `201 {data: {id, key, number, status, next[], customer, item, identifier, intake, photos[], approved, signed, lines[], total, report_url, registers[], …}}`. المسارات التالية بـ `key`.

`GET /work-orders?status=open|new|in_progress|ready|delivered|cancelled&q=&mine=1` · `GET /work-orders/{key}` · `PATCH /work-orders/{key}` (`intake` كاملة تستبدل السابقة، و`report` و`estimate` و`items[]` كالموقع) · `POST /work-orders/{key}/status {status}` (حسب `next`).

- الصور: `POST /work-orders/{key}/photos` (multipart: `photo`، و`caption` مثل «الأمام»، و`stage` الافتراضي `intake`) ← `{id, key, stage, caption, url}`، والعرض `GET` على `url` بالتوكن، والحذف `DELETE /work-orders/{key}/photos/{photoKey}`. الحد 12 صورة، وتُصغَّر إلى 1280 بكسل WebP.
- التوقيع: `POST /work-orders/{key}/sign {name, signature}` (`signature` صورة PNG بصيغة data URL)، و`{undo: true}` للتراجع.
- تقرير الفحص للعميل: `POST /work-orders/{key}/share` ← `{url, pdf_url, text, whatsapp_url}`. الرابط `/wo/i/<token>` ثابت للأمر، ويعرض بلا دخول السيارة أو الجهاز (والعداد والوقود للسيارة) وقائمة الفحص والأضرار على الرسمة وصور الاستلام والتوقيع، بلا أسعار.
- الفاتورة: `POST /work-orders/{key}/invoice {cash_register_id}` يرسل طلب فاتورة بالقطع والأجور إلى صندوق الفرع، فيُحصَّل من نقطة البيع أو من جهاز الكاشير.

## التجربة السريعة
```bash
TOKEN=$(curl -s -X POST $BASE/api/v1/auth/login -H 'Accept: application/json' \
  -d email=employee@lfeen.test -d password=Employee@123 -d device_name=test | jq -r .token)
curl -s $BASE/api/v1/products?q=كيبل -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

## توصيلات المندوب (صلاحية `deliver`)

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `/deliveries` | `data` الطلبات المعيّنة لي مرتبة: اللي معي في الطريق أول (حسب ترتيب المنطقة ثم الأقدم خروجاً) ثم الجاهزة ثم قيد التجهيز، مع `late` (تعدّى مدة المنطقة) و`can_arrive`، `done` اللي سلّمتها اليوم + النقد اللي لسه في عهدتي، `custody {amount, count, balance}`، `terminals` أجهزة الشبكة (غير المربوطة) في فروعي |
| GET | `/deliveries/{id}` | تفاصيل الطلب: العميل والجوال والمنطقة والعنوان و`map_url` (بالإحداثيات لو `pinned`، و`lat`/`lng`) والأصناف و`total` (المطلوب تحصيله) و`eta_at` |
| POST | `/deliveries/{id}/pickup` | استلمت الطلب من الفرع وطلعت (accepted/ready → out_for_delivery) |
| POST | `/deliveries/{id}/arrived` | وصلت عند العميل (out_for_delivery فقط، مرة وحدة): يسجّل `arrived_at` (يظهر للعميل في صفحة التتبع) ويرجّع `whatsapp_url` برسالة جاهزة فيها رقم الطلب والمبلغ |
| POST | `/deliveries/{id}/deliver` | `method` = `cash` أو `card` (+ `payment_terminal_id`). تصدر الفاتورة فوراً من صندوق المتجر (أو أي صندوق مفتوح في الفرع)؛ النقد يدخل حساب عهدة المندوب، والشبكة على الجهاز |
| POST | `/deliveries/{id}/receipt` | توقيع العميل على سند الاستلام بعد التسليم (TAS-2757، حين يكون للفاتورة سند): `recipient_name`، و`recipient_id_number` و`recipient_phone` اختياريان، و`signature` صورة PNG بصيغة `data:image/png;base64,…` أو `photo` ملف (صورة أو PDF حتى 8 ميغابايت) للسند الورقي الموقّع. الطلب في كل الردود فيه `receipt {number, signed, signed_at, recipient_name}` أو null. بلا سند أو موقّع من قبل = 422 |

- الطلب لمندوب ثاني = 404. بدون صلاحية `deliver` = 403.
- تسليم العهدة للصندوق من الويب: الطلبات ← «عهدة المندوبين» (سند تحويل من حساب العهدة لنقدية الصندوق، يدخل في الوردية المفتوحة).
- إشعار `kind=delivery` (`ref_type=online_order`) يوصل للمندوب عند تعيينه.

## شركة الشحن والتوصيل (إضافة `courier`، صلاحية `stock` أو `deliver`)

تظهر «الشحنات» في التطبيق حين `establishment.courier` في `/me` صحيح (الإضافة مختارة صراحة). المنطق نفسه في لوحة التحكم (`App\Courier\Operations`). المعرّفات `key` هي `public_id`، ورقم البوليصة 12 رقمًا وباركود القطعة `الرقم-01`.

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `/courier` | `data {points[{key, name, type}], run, manifests[]}`. ‏`run` جولتي المفتوحة أو الخارجة (لمن عنده `deliver`) أو null: `{key, number, status (open/out), status_label, point, cod_expected, cod_collected, shipments[]}`، وكل شحنة `{key, number, status, status_label, receiver {name, phone, city, district, national_address, address}, type, pieces, contents, cod_amount, cod_method, note (سبب التعذّر), needs {signature, photo, id_check}}`. ‏`manifests` الكشوف قيد التحميل أو في الطريق `{key, number, status, from, to, count, received}` |
| POST | `/courier/scan` | استلام قطعة أو شحنة في محطة: `code`، `point` (key المحطة) ← `{number, status, receiver, city, method, pieces, scanned, total, changed, compartment}`. المسح في خزانة ذكية إيداع: تُختار أصغر خانة فارغة تتسع للشحنة، و`compartment` رقمها (يفتحها جهاز الخزانة)، ويصل المستلمَ رمز الفتح |
| POST | `/courier/lookup` | نقطة الاستلام تبحث عن شحنة لتسليمها لمستلمها (صلاحية `deliver`): `code` ← الشحنة مع `deliverable` (جاهزة للاستلام) و`point` نقطة التسليم، ثم التسليم بـ `/courier/shipments/{key}/deliver` مع رمز التسليم |
| POST | `/courier/manifests/{key}/load` | تحميل بالمسح في كشف قيد التحميل: `code` ← `count` |
| POST | `/courier/manifests/{key}/receive` | استلام بالمسح في الوجهة لكشف في الطريق: `code` ← `scanned`، `total`، `received`، `count` |
| POST | `/courier/runs/{key}/start` | المندوب يبدأ جولته (تصل المستلمين رسالة برمز التسليم) ← الجولة |
| POST | `/courier/shipments/{key}/deliver` | multipart: `recipient_name`، `relation` (self/family/colleague/other)، `code` رمز التسليم (إلزامي في الاستلام من نقطة)، `id_number`، `cod_method` (cash/card إن كان عليها تحصيل)، `signature` (`data:image/png;base64,…`)، `photo` صورة، `lat`/`lng`. التوقيع والصورة والهوية إلزامية حسب نوع الشحن (`needs`) ← الشحنة |
| POST | `/courier/ping` | التتبع الحي (صلاحية `deliver`، حتى 30 في الدقيقة): `lat`، `lng` ← `tracking` (false = لا جولة خارجة، فيتوقف التطبيق عن الإرسال). يُحفظ آخر موقع فقط، ويظهر للمستلم في صفحة التتبع ما دامت شحنته خرجت للتوصيل ووصل الموقع خلال 15 دقيقة |
| POST | `/courier/shipments/{key}/fail` | تعذّر التسليم: `note` إلزامي ← الشحنة (تعود إلى المحطة عند إغلاق الجولة) |

- بلا الإضافة = 404، وبلا الصلاحيتين = 403. جولة مندوب آخر أو شحنة فيها = 404. فتح الجولات وإسنادها وإغلاقها بالمبلغ المسلَّم من لوحة التحكم.


## جهاز الخزانة الذكية (`/api/locker`، بلا مستخدم — TAS-3370)

يصادق الجهاز بتوكنه: `Authorization: Bearer lk_…` (يُنشأ من صفحة الخزانة في اللوحة «توكن جهاز الخزانة»، ويُعرض مرة واحدة، وإنشاء توكن جديد يُبطل السابق). التوكن الخطأ أو لخزانة معطلة ← 401.

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `/locker/status` | `data {locker {key, name, code}, compartments[{code, size, cold, status}], open[]}`. ‏`open` رموز الخانات المطلوب فتحها (إيداع، أو سحب، أو فتح يدوي من اللوحة). يُستدعى دوريًا |
| POST | `/locker/opened` | تأكيد الفتح: `codes[]` ← `acknowledged` |
| POST | `/locker/pickup` | استلام المستلم: `pin` رمز الفتح (6 أرقام) أو نص QR من صفحة التتبع (`token.code`) ← `compartment` الخانة التي يفتحها الجهاز، وتصير الشحنة «سُلِّمت». الرمز الخطأ ← 422، وبعد 5 محاولات خطأ ← 429 لمدة 15 دقيقة |

## الحضور والانصراف (حساب مربوط بملف موظف)

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `/attendance` | `employee` (و`shifts` فترات الدوام `[{start, end}]`، فترة أو فترتان)، و`today` (`periods` فترات اليوم `[{in, out}]` و`out=null` للمفتوحة، و`check_in` أول حضور، و`check_out` آخر انصراف أو null ما دام حاضرًا، والتأخير والعمل والإضافي بالدقائق، و`can_check_in`/`can_check_out`)، و`month`، و`leave_balance` (null إذا أوقفت المنشأة متابعة رصيد الإجازات) |
| POST | `/attendance/check-in` | حضور فترة جديدة (يتكرر في اليوم حتى 6 فترات، بعد كل انصراف) |
| POST | `/attendance/check-out` | انصراف الفترة المفتوحة (ولو بدأت أمس في الدوام الليلي) |

- الحساب غير المربوط بملف موظف = 404، وتكرار الحضور قبل الانصراف أو الانصراف بلا حضور = 422.

## وضع النادل (المطعم، صلاحية `sell`)

الطلب نفسه الذي تفتحه نقطة البيع من «الطاولات»، والدفع وإصدار الفاتورة على الصندوق. النادل لا يحدد السعر ولا الخصم (يُتجاهلان)، و`total` تقديري بسعر الفرع.

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `/restaurant?register_id=` | `data {enabled, tables[{id, name, area, seats, min_seats, kind, shape, floor_id, floor, section_id, section, section_kind, order_id}], orders[], sold_out[], requests[]}` — `enabled` false = فرع الصندوق ليس بوضع المطعم (القوائم فارغة). الطاولات مرتبة بالطابق ثم القسم، و`area` اسم القسم، و`kind` نوع الطاولة الفعلي (`families`، `individuals`، `mixed`). الفرع السحابي بلا صالة: `tables` فارغة. `sold_out` أرقام الأصناف النافدة في الفرع حتى نهاية اليوم: إرسال صنف منها من جديد = 422 |
| POST | `/restaurant/orders` | طلب جديد ويُرسل للمطبخ: `cash_register_id`، `service` (`dine_in`/`takeaway`/`delivery`)، `table_id`، `guests`، `party_id`، `notes`، `items[{product_id, unit_id?, quantity, note?, modifiers[] (أرقام الخيارات)}]` ← `201 {order, ticket_urls, ticket_keys, kitchen_print}` (`ticket_keys` لطباعة التذاكر على الجهاز) |
| GET | `/restaurant/orders/{id}` | `order` بآخر نسخة |
| POST | `/restaurant/orders/{id}` | تعديل بالجسم نفسه + `revision`: يصل المطبخ الفرق فقط (المضاف، والمحذوف «ملغى»). نسخة قديمة (عدّله جهاز آخر) أو طلب مغلق = 422 |
| POST | `/restaurant/orders/{id}/cancel` | `revision`. إذا وصل شيء إلى المطبخ يلزم صلاحية `approve` (403) |
| POST | `/restaurant/requests/{id}/accept` | `register` (رقم الصندوق). طلبات الضيوف من رمز QR الطاولة في `requests[{id, kind: order\|waiter\|bill, kind_label, table_id, table, items[{product_id, name, quantity, total, modifiers?, mods?, note?}], total, guests, notes, minutes}]`. تأكيد `order` يضيف أصنافه إلى طلب الطاولة المفتوح (أو يفتحه) ويرسلها للمطبخ: `{order, ticket_urls}`، والاستدعاء وطلب الحساب يُعلَّمان «تم» (`order` = null). المعالَج من جهاز آخر = 422 |
| POST | `/restaurant/requests/{id}/reject` | `register`. رفض طلب الضيف (يظهر له أن المطعم اعتذر) |

- `order`: `{id, number, service, service_label, place, table_id, guests, party, notes, items[{key, product_id, name, unit, quantity, sent, note, modifiers[]}], total, revision, user, minutes}`.
- الطاولة المشغولة بطلب آخر، أو الإضافة الإجبارية الناقصة = 422 برسالة واضحة.


## رابط الدفع العام (بلا دخول، بشكل باك إقامتك — TAS-2822)
كل دفعة إلكترونية لطلب المتجر لها رابط موحّد `/pay/{token}` (الرمز 43 حرفًا base64url، صلاحيته 30 دقيقة، والطريقة مقفلة عليه). رابط واحد مفتوح لكل طلب: الجديد يُنهي الأقدم، ويُرفض ما دامت دفعة سابقة قيد التأكيد. الرمز لا يُسجَّل، بل بصمته (أول 8 من SHA-256).

| الطلب | الوصف |
|---|---|
| `GET /api/payments/link/{token}` | للقراءة فقط ولا يفتح جلسة. يرد `orderNumber, storeName, amount, currencyCode, method (mada\|card\|applepay\|tabby\|tamara\|mispay\|neo), methodLabel, provider (HyperPay\|Tabby\|Tamara\|MISpay\|NEO), hyperPayBrands, status, canPay, expiresAtUtc, requiredPayerFields ([]), applePay, unavailableReasonCode, unavailableReason`. الرابط المنتهي أو المعالج يرد 200 مع `canPay=false`، والمجهول 404 `LINK_NOT_FOUND`. |
| `POST /api/payments/checkout/{token}` | يفتح جلسة المزود، والاستدعاء المكرر يعيد الجلسة نفسها. يرد `checkoutId, checkoutWidgetUrl, integrity, hyperPayBrands, shopperResultUrl` للبطاقات (ضع `hyperPayBrands` في `data-brands` لنموذج COPYandPAY)، و`checkoutUrl` لتابي وتمارا، مع `amount, currencyCode, orderNumber, provider`. |
| `GET /api/payments/verify/{token}` | قابل للتكرار: النتيجة النهائية من القاعدة، و«قيد التأكيد» لا يغيّر شيئًا. يرد `isSuccessful, paymentStatus, method, amount, currencyCode, orderNumber, orderConfirmed, errorMessage, requiresReconciliation, orderUrl`. |

- `status` و`paymentStatus`: `Pending` (لم تُفتح جلسة)، `CheckoutCreated`، `Expired`، `Processing` (قيد التأكيد لدى المزود)، `Paid`، `Failed`.
- رموز الرفض (`errorCode`): `TOKEN_EXPIRED` (410)، و`ALREADY_PROCESSED`، و`ORDER_INVALID`، و`METHOD_DISABLED`، و`APPLE_PAY_NOT_AVAILABLE`، و`AMOUNT_CHANGED` (409، والرابط يُنهى)، و`GATEWAY_ERROR` (502، والدفعة تُغلق مرفوضة).
- الحد: 60 طلبًا في الدقيقة، و10 لفتح الجلسة. نتائج البطاقات تُطابق أيضًا كل دقيقتين (`store-payments:reconcile`) للدفعات بين 10 دقائق و48 ساعة، احتياطًا مع الـ webhook.
- طرق الدفع للعميل شجرة (`StorePayments::methodTree`): «البطاقة البنكية» ← مدى / فيزا وماستركارد / Apple Pay، و«ادفع لاحقًا» ← تابي / تمارا؛ الأب المعطّل يخفي أبناءه. فيزا وماستركارد تستخدم `HYPERPAY_ENTITY_DEFAULT` إن لم يكن لها Entity خاص.

## ترخيص تطبيق سطح المكتب (بلا جلسة، برمز الجهاز — TAS-3110)

`POST /api/v1/desktop/check` برأس `Authorization: Bearer <رمز الجهاز>` وجسم `{"device": "<uuid>", "version": "1.0.0"}` (30 طلبًا في الدقيقة).
- `200` ‏`{status: "active", store, device, check_minutes, offline_hours, server_time}`.
- `402` ‏`{status: "locked", state: "expired"|"suspended", message}`: الاشتراك منتهٍ أو موقوف، والترخيص باقٍ.
- `410` ‏`{status: "revoked", reason: "subscription_cancelled"|"merchant"|"platform"|"replaced"|null, message}`: تمسح النسخة بياناتها.

التفاصيل في docs/DESKTOP.md.

## تطبيق «لفين — التاجر» (`/api/v1/merchant`، TAS-3384)
الدخول نفسه (`/auth/login` والتحقق بخطوتين والتجديد). كل نقطة تحترم صلاحيات الدور وفروعه كما في الويب، و`branch_id` خارج فروع المستخدم ← 403.

| الطريقة | المسار | الوصف |
|---|---|---|
| GET | `/merchant/home` | المنشأة (الاسم والشعار)، والفروع، والفترات (`today`، `yesterday`، `week`، `7d`، `30d`، `month`)، والتبويبات المتاحة `tabs.{dashboard,sell,sales,stock}` (اللوحة للمالك ولمن له التقارير، والبيع لمن له البيع أو طلب الفاتورة)، وعدد الإشعارات غير المقروءة |
| GET | `/merchant/dashboard?range&from&to&branch_id` | `current` و`previous` (net، sales، returns، count، avg، vat، net_ex_vat، gross، margin، expenses، income، net_profit) و`previous_range`، و`target`، و`stock`، و`methods` (‏`[{method: cash|card|transfer|online, label, in, count, prev_in}]`، و`online` = الدفع الإلكتروني من المتجر والمنيو وروابط الدفع، منفصلًا عن التحويل، BUG-5123)، و`top_products`، و`by_branch`، و`open_sessions`، و`pending_requests`، و`receivables`/`payables`. الأرقام من `App\Services\DashboardFigures` التي تبني لوحة الويب نفسها |
| GET | `/merchant/sales?range&from&to&branch_id&q&kind` | فواتير البيع والمرتجع في الفترة (30 في الصفحة) و`summary` بأرقام اللوحة، وكل فاتورة برابط صفحتها في الويب `url` |
| GET | `/merchant/stock?branch_id&q&filter=all\|low\|out` | الأصناف المخزنية بكمياتها في مواقع الفروع (40 في الصفحة)، و`status` ‏ok/low/out، و`summary` (العدد، والنافد، والمنخفض، وقيمة المخزون) |
| GET | `/merchant/menu` | أقسام قائمة الويب وعناصرها كما يراها المستخدم (`main`، و`settings` لمن له دخول الإعدادات)، وكل عنصر `{label, icon, url}` أو `{heading}`. المصدر `App\Support\Navigation` المشترك مع القائمة الجانبية |
| POST | `/merchant/web-session` `{url}` | رابط لمرة واحدة (دقيقة) `/app/enter/{token}` يفتح صفحة الويب داخل التطبيق بجلسة المستخدم، والصفحة بلا قائمة جانبية ولا رأس (`html.in-frame.in-app`). الروابط الخارجية ← 422، ويُسجَّل الدخول في سجل الدخول بقناة `app` |

الإشعارات من `/notifications` المعروضة أعلاه.
