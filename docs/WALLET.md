# بطاقات المحفظة (Apple Wallet وGoogle Wallet)

بطاقتان تُضافان إلى محفظة الجوال:
- **بطاقة الهدية** (هدية، قسيمة ترويجية، رصيد استرجاع): الرصيد ورقم البطاقة ورمز QR، من صفحتها العامة `/g/{token}`.
- **بطاقة العميل**: رقم العميل (C-0001) ونقاط الولاء وقيمتها، من صفحتها العامة `/w/{serial}`. تُفتح أو تُرسل عبر واتساب من ملف العميل («بطاقة العميل» و«إرسال البطاقة»)، وتظهر للعميل الجديد بعد تسجيله من رمز شاشة العميل.

تتحدث البطاقة تلقائيًا بعد كل حركة نقاط أو رصيد، أو إلغاء البطاقة أو تمديدها (المهمة `RefreshWalletPass` في الطابور: إشعار APNs لأجهزة Apple، وPATCH لكائن Google).
لا يظهر زر منصة إلا بعد ضبط مفاتيحها.

## Apple Wallet
1. في حساب Apple Developer: Certificates, Identifiers & Profiles ← Identifiers ← **Pass Type IDs** ← أنشئ معرّفًا مثل `pass.com.roydigi.pos`.
2. أنشئ له شهادة (Create Certificate) بطلب CSR، ونزّل `pass.cer`، ثم صدّرها مع مفتاحها من Keychain بصيغة `.p12`.
3. حوّلها إلى PEM (OpenSSL 3 لا يقرأ ‎.p12 القديم دون `-legacy`):
   `openssl pkcs12 -legacy -in pass.p12 -out pass.pem -nodes` (أو أبقِ ‎.p12 مع كلمة مروره إن قرأها الخادم).
4. نزّل شهادة **Apple WWDR G4** وحوّلها: `openssl x509 -inform DER -in AppleWWDRCAG4.cer -out wwdr.pem`.
5. في `.env`:
   ```
   WALLET_APPLE_PASS_TYPE_ID=pass.com.roydigi.pos
   WALLET_APPLE_TEAM_ID=XXXXXXXXXX
   WALLET_APPLE_CERTIFICATE=/var/www/secrets/pass.pem
   WALLET_APPLE_CERTIFICATE_PASSWORD=
   WALLET_APPLE_WWDR=/var/www/secrets/wwdr.pem
   ```
- خدمة التحديث: `https://<النطاق>/api/wallet/apple/v1/...` (يجب أن يكون الموقع HTTPS). الإشعارات عبر `api.push.apple.com` بالشهادة نفسها (HTTP/2).

## Google Wallet
1. في [Google Pay & Wallet Console](https://pay.google.com/business/console): فعّل **Google Wallet API** وسجّل رقم المُصدِر (Issuer ID).
2. في Google Cloud: فعّل Google Wallet API، وأنشئ **Service Account** ونزّل مفتاحه JSON.
3. في Wallet Console ← Users: أضف بريد حساب الخدمة بصلاحية Developer.
4. في `.env`:
   ```
   WALLET_GOOGLE_ISSUER_ID=3388000000012345678
   WALLET_GOOGLE_SERVICE_ACCOUNT=/var/www/secrets/google-wallet.json
   ```
- الفئات تُنشأ تلقائيًا مع أول بطاقة لكل منشأة (`<issuer>.est<id>-gift|member`)، وتبقى «قيد المراجعة» حتى يطلب المُصدِر الوصول العام (Publishing access) من Console؛ قبلها تعمل للحسابات المضافة للاختبار فقط.

## تصميم بطاقة العميل
- من الإعدادات ← برنامج الولاء ← «تصميم البطاقة» (`/settings/loyalty/card`، صلاحية settings). يُحفظ في `establishments.settings.loyalty.card` ويُطبَّع في `App\Wallet\CardDesign`.
- القالب: هوية المتجر (الأساسي والثانوي كما في TAS-2864)، أو سبعة قوالب جاهزة، أو ألوان مخصصة (النص والتسميات غير المقروءة يُستبدل بها لون تلقائي، مع تنبيه).
- شعار خاص بالبطاقة (وإلا شعار المنشأة)، والشريط: نقش من لون البطاقة أو صورة (تُقص إلى 1125×432) أو بلا شريط. الصورتان في `storage/app/private/wallet-cards/{est}`.
- الحقول الظاهرة: النقاط، وقيمتها، والمستوى، والرصيد (المستحق للعميل فقط)، والاسم، ورقم العميل. وفي Apple تظهر النقاط رئيسية ثم أربعة حقول على الأكثر. والعنوان (رأس البطاقة وprogramName في Google) والتذييل (خلف البطاقة، وtextModulesData في Google، وأسفل الصفحة العامة).
- الهوية الكاملة (TAS-2966): القالب بداية، وتعديل أي لون يحوّله إلى «ألوان مخصصة»، ولون خاص للعنوان (الصفحة العامة). الخلفية `bg_style` لون أو تدرج (`bg2`، ويُرسم في الشريط لأن المحفظة تقبل لونًا واحدًا) أو صورة (`bg_image` 1012×638، للصفحة العامة فقط، `/w/{serial}/bg.png`). مكان الشعار وحجمه والخط للصفحة العامة (الشعار الشفاف `/w/{serial}/mark.png`)، واسم العلامة (`brand`، `brand_text`) في رأس Apple وissuerName في Google.
- الحقول: `fields` بترتيب التاجر، و`places` (header ≤2، primary ≤1، secondary ≤4، back؛ والزائد ينتقل إلى التالي)، و`labels` {ar, en} حسب لغة العرض. `CardDesign::entries` يبني الحقول بأماكنها للمنصات الثلاث. `strip_text` تسمية الحقل الرئيسي على الشريط (أو وحده). الرمز `barcode` (qr|code128|none) ونصه `barcode_text` (code|custom|none). `contacts` خلف بطاقة Apple، وlinksModuleData في Google، وأسفل الصفحة.
- روابط الصور (الشعار والشريط والخلفية) تحمل `?v=` من `WalletPass::designVersion()` فيجلبها Google من جديد بعد أي تعديل. أدوات المساعد: `get_loyalty_card_design` و`update_loyalty_card_design` (والتراجع يحدّث البطاقات أيضًا).
- Google: الشريط `heroImage` من `/w/{serial}/strip.png`. بعد الحفظ تعمل `RefreshLoyaltyCards`: تغيّر وقت كل البطاقات، وPATCH لفئة loyalty، ثم `RefreshWalletPass` للبطاقات المضافة إلى المحافظ.

## بيانات المتجر في ظهر البطاقة (TAS-3218)
- كل الأنواع (الهدية والعميل والخصم) من `App\Wallet\StoreInfo::for($est, $design)`: الفروع من `BranchesPage::locations` (المفعّلة غير السحابية، وبإخفاء صفحة الفروع إن كانت مفعّلة)، أول 10 مفصّلة و`total` للعدد، ورابط صفحة الفروع، والمتجر الإلكتروني، والتواصل.
- التواصل بالترتيب: واتساب، الهاتف، الموقع، البريد، ثم الحسابات. المصدر: تصميم بطاقة العميل، ثم إعداد صفحة الفروع (website وemail وsocial)، ثم ذيل المتجر الإلكتروني (contact وsocial).
- Apple: الخلف بترتيب ثابت (البطاقة، وطريقة الاستخدام، والمتجر، والفروع وعددها ورابطها، وحقل لكل فرع، والمتجر الإلكتروني، والتواصل، ورابط التفاصيل). الروابط `attributedValue` بنص قصير، و`value` الخام بديل. و`locations` (حتى 10 فروع لها إحداثيات) بنص `relevantText` لشاشة القفل.
- Google: وحدة نصية `branches` (فرع في كل فقرة)، وروابط: صفحة الفروع، واتجاهات أول 5 فروع، والمتجر الإلكتروني، والتواصل. و`merchantLocations` في الفئة.
- تعديل فرع (`Branch::WALLET_FIELDS`) أو حذفه، أو حفظ إعداد صفحة الفروع، يشغّل `RefreshLoyaltyCards($est, null)` لكل أنواع البطاقات.

## بطاقة العميل مركز خدمة (TAS-3364)
- `App\Wallet\CustomerHub`: آخر طلب للعميل (`lastOrder`: المتجر الإلكتروني بلا pending_payment/unpaid، وأوامر العمل؛ المفتوح دائمًا، والمغلق 14 يومًا)، و`orderText` («جاهز · #1024»، و«سُلّم» للمكتمل الموصَّل)، و`cards` (بطاقات الهدية والقسائم ورصيد الاسترجاع السارية للعميل)، و`links` (تتبّع الطلب، والتواصل بشأنه، وطلباتي، وآخر فاتورة، وبطاقات الرصيد حتى 3).
- حقلان في التصميم: `order` (مكانه الافتراضي الرأس، وفي Google ‏secondaryLoyaltyPoints) و`cards` (مبلغ). التصميم المحفوظ قبلها (بلا `fields_v`) يُضافان إليه مرة واحدة، وبعد الحفظ (`fields_v`=2) يبقى اختيار التاجر.
- إعدادات «خدمة العميل في البطاقة»: `links` (روابط الخلف، وفي Google وحدة الروابط، وفي الصفحة العامة قائمة)، و`notify` (رسالة شاشة القفل)، و`offer` (زر «أضف بطاقتك إلى المحفظة»).
- التحديث: `OnlineOrder`/`WorkOrder` عند الإنشاء أو تغيّر الحالة، و`GiftCard` للعميل وحركاتها، و`Party.balance`، وفاتورة بيع جديدة ← `WalletPass::refreshFor($party, $notice)`. الرسالة في Apple من `changeMessage` للحقل المتغيّر («طلبك %@»)، وفي Google رسالة `TEXT_AND_NOTIFY` مع PATCH (Google تحدّها بثلاث في اليوم).
- بطاقة الرصيد المستنفدة: Apple ‏`voided` مع `expirationDate` وقت النفاد (فينقلها iOS إلى البطاقات المنتهية)، وGoogle ‏`COMPLETED` (والملغاة INACTIVE، والمنتهية EXPIRED). لا تسمح المنصتان بحذف البطاقة من جهاز العميل عن بُعد.
- الإضافة: `WalletPass::offerUrl($party)` في قائمة حساب العميل بالمتجر (`x-store.account`)، والفاتورة العامة (ورمز الإيصال يفتحها)، وصفحة رابط الدفع بعد السداد.

## Apple Wallet في iOS 27 (TAS-3368)
- **Semantic Boarding Pass** (iOS 26) خاصة ببطاقات صعود الطائرة (boardingPass مع وسوم الرحلة)، فلا تنطبق على بطاقاتنا.
- **Poster Generic**: مفتاح `posterGeneric` بجوار `storeCard` في pass.json نفسه. يفضّله Wallet في iOS 27، والأجهزة الأقدم تعرض storeCard دون تغيير. الحقول من storeCard (`ApplePass::poster`): الرأس الأول، وحتى 4 رئيسية (النقاط والحقول الثانوية، ورصيد بطاقة الهدية حقل `p_balance` لأن الشريط لا يظهر فيه)، والتذييل حقلان (الطلب، أو الحالة ورقم البطاقة والصلاحية للهدية والخصم)، والخلف نفسه. البطاقات المضافة تتحدث عبر webServiceURL، فلا يعيد العميل إضافتها.
- **صور Poster** (TAS-3805): لا يرسم Poster ملفي `logo` و`strip`، فبدون صوره تظهر البطاقة سوداء بلا شعار. `Images::primaryLogo` يضيف `primaryLogo.png` (ارتفاع 30 نقطة، وعرض 30 إلى 126، وأعلى يمين البطاقة: الفاتح والأحادي أبيض، والملوّن على لوحة بيضاء)، و`Poster::apple` يضيف `artwork.png` (358×448 نقطة، و@2x و@3x) بخلفية التصميم، وفي نصفه العلوي (`Poster::ART_AREA`، بعيدًا عن الرمز في الوسط والشريط المعتم في الربع الأخير وقص 5% من الجانبين) الأختام، وإلا الشعار كبيرًا. ورأس Poster بلا تسمية، لأن Wallet يباعد حروف التسميات فتنفصل العربية.
- **الأختام** (TAS-3805): `CustomerGoals::stampCard` (أول بطاقة أختام فعّالة: have وof) في محتوى البطاقة `stamps`، و`Stamps::draw` يرسمها في artwork وفي الشريط (storeCard وصورة Google العريضة وصفحة البطاقة)، من اليمين، وخانة الهدية أخيرًا، وبعدد الصفوف الذي يعطي أكبر ختم. شكل الختم من التصميم `stamp` (`Stamps::SHAPES`: صح، كوب، نجمة، قلب، شعار المتجر ظلًّا بلون الختم). مع الأختام لا حقل رئيسي فوق الشريط، وحقل `visits` أول حقل في Poster. بطاقات الأختام وأهداف الشراء تعمل بإضافة الولاء ولو كان برنامج النقاط موقوفًا (إلا الهدف الذي مكافأته نقاط)، وتعديلها يحدّث البطاقات (`RefreshLoyaltyCards`).
- **ألوان «هوية المتجر»** بلا هوية ألوان للمتجر: لون الشعار الغالب إن كان داكنًا يُقرأ عليه الأبيض، وإلا الأسود.
- **Featured Actions** (زران على الأكثر): `ApplePass::featuredActions` بالأولوية: تتبّع الطلب المفتوح `order`، ثم شحن الرصيد `addToBalance`، ثم المتجر الإلكتروني `shop`، ثم مزايا الولاء أو العضوية في صفحة البطاقة `membershipBenefits`. الصيغة من Apple (WWDC26، الجلسة 209): `[{identifier,type,url}]`، و`identifier` إجباري، والنص والأيقونة يضعهما Wallet حسب النوع (لا `label`). مفعّلة افتراضيًا، و`WALLET_APPLE_FEATURED_ACTIONS=false` يوقفها. لا زر `place` لأنه يفتح الخرائط بمعرّف مكان لم تنشر Apple مفتاحه. زر `addToBalance` لا يظهر إلا حين يحمل محتوى البطاقة رابط شحن ذاتي `topup_url`. تظهر الأزرار في iOS 27 فقط، وعلى البطاقة المضافة إلى Wallet.
- **البطاقة الذكية لبطاقة الطلب وبطاقة الموظف** (TAS-3940): `ApplePass::smart` يضيف `posterGeneric` من حقول storeCard نفسها وصور Poster (`primaryLogo` و`artwork` بشعار المتجر)، وزر الوجه `order`: يفتح صفحة متابعة الطلب في بطاقة الطلب، والطلبات المنتظرة في بطاقة الموظف (يقبلها أو يجهزها). والموقوفة أو المنتهية بلا أزرار.
- **بطاقة الطلب على شاشة القفل حتى التسليم** (طلب حسن، TAS-3940): نمط `generic` لا `storeCard`، لأن Wallet لا يأخذ بتاريخ الصلة في storeCard (يأخذ به في generic وبطاقات الصعود والفعاليات فقط). `relevantDates` ‏[{startDate: وقت الطلب، endDate: انتهاؤه بعد يوم}] لـ iOS 18+ و`relevantDate` للأقدم، فتبقى البطاقة على شاشة القفل طوال الطلب، وكل تغيّر في الحالة يصل إشعارًا. والتسليم أو الرفض يلغي البطاقة (voided) بلا فترة صلة فتختفي. ولوحة «Live Activity» المتحركة مثل الرحلات خاصة ببطاقات الصعود في Wallet ولا يتيحها Apple لغيرها.
- **بعد نشر تغيير في شكل البطاقة**: `php artisan wallet:refresh` (أو `--establishment=<id>`) يحدّث وقت البطاقات ويرسل إشعار APNs لكل جهاز سجّلها، فتصل النسخة الجديدة دون إعادة الإضافة.
- **الرموز**: خيار «باركود Code 39» في التصميم (`CardDesign::code39Ok`: حروف لاتينية كبيرة وأرقام و`- . $ / + %` والمسافة). في Apple قائمة `barcodes` بالترتيب Code 39 ثم Code 128 (يعرض الجهاز أول رمز يدعمه)، وفي Google `CODE_39`، وفي صفحة البطاقة `Barcode::code39Svg`. الرقم الذي لا يُكتب بـ Code 39 يعود إلى Code 128. ولا EAN-13 لأن أرقام العملاء ليست أرقامًا صرفة.

## «محفظتي» الموحدة (TAS-3369، المرحلة 1)
- في /my-account قسم «محفظتي» (`App\Wallet\CustomerWallet::for`)، وهو عرض فقط من دفاتر كل متجر ربط العميل حسابه به: «الآن» للطلبات المفتوحة (`CustomerHub::lastOrder`)، و«مكافآت جاهزة» للقسائم الترويجية السارية وللنقاط التي بلغت حد الاستبدال، وبطاقة لكل متجر تضم النقاط وقيمتها، والمستوى والمتبقي للمستوى التالي، والأختام، ورصيد بطاقات الهدية والاسترجاع، والرصيد الدائن، مع رابطَي البطاقة والمتجر.
- لا يظهر ما لم يفعّله المتجر، ولا تظهر قيمة صفرية. ولا ينتقل رصيد بين متجرين. واسم المتجر هو اسمه الظاهر (`OnlineStore::title`) لا الاسم القانوني للمنشأة.
- المرحلة 2: «رصيدي ومكافآتي» في حساب العميل بالمتجر `/s/{slug}/balance` (`StorefrontController::balance`، و`?next=balance` بعد الدخول): الرصيد والنقاط، والمستوى والمتبقي له، ومكافآتي (القسائم، والنقاط القابلة للاستبدال، والأختام، وتقدّم أهداف الشراء)، وآخر 10 حركات نقاط، وآخر 5 فواتير برابطها العام، وروابط الطلبات والفروع والتواصل والشروط. ومن دفاتر هذا المتجر وحده.

## بطاقة الطلب بدل البيجر (TAS-3936)
- نوع `order` في `wallet_passes`: لطلب نقطة البيع (`restaurant_order_id`) أو لطلب المنيو (`table_request_id`)، والمنطق في `App\Wallet\OrderPass`.
- يحصل عليها الزبون من رمز «طلبك رقم» في الفاتورة الحرارية لطلب مطعم لم يُسلَّم (`OrderPass::receipt`، ويفتح صفحة الطلب `/w/{serial}`)، أو من زر إيصال المنيو (`/m/{token}/o/{order}/wallet/{apple|google}`، فتُصدر البطاقة عند أول ضغطة).
- الحالة: لطلب المنيو من `MenuReceipt::state`، ولطلب نقطة البيع من تذاكر المطبخ (`OrderPass::orderState`: قيد التحضير، ثم جاهز، ثم سُلّم). وتتابعها أحداث `KitchenTicket` و`RestaurantOrder` و`TableRequest` (`OrderPass::sync`)، وتُرسل إلى الأجهزة فقط حين تتغير عن `wallet_passes.state`.
- الإشعار: في Apple يظهر من `changeMessage` لحقل الحالة («طلبك رقم 12: جاهز للاستلام»)، مع `relevantDate` عند الجهوزية. وفي Google رسالة `TEXT_AND_NOTIFY` عند «جاهز» فقط. وتنتهي البطاقة بعد يوم من الطلب أو عند تسليمه أو إلغائه.
- يوقفها التاجر من صفحة الطاولات («تنبيه جاهزية الطلب في محفظة الجوال»، `establishments.settings.order_pager`، وهو مفعّل افتراضيًا). ولا يظهر شيء بلا مفاتيح محفظة.

## بطاقة الموظف (TAS-3938)
- نوع `staff` في `wallet_passes` بعمود `user_id` (فريد، ويصير null عند حذف المستخدم فتظهر موقوفة)، والمنطق في `App\Wallet\StaffPass`.
- يضيفها الموظف من «حسابي» (`/me/account/wallet/{apple|google}` تُصدرها ثم تفتح ملفها) أو من تطبيق الموظف (`GET /api/v1/wallet-pass`). وتعرض اسمه والمنشأة وفروعه وعدد ما ينتظره وآخر طلب.
- القنوات حسب نشاط المنشأة وصلاحياته (`StaffPass::available`): طلبات المنيو بانتظار القبول (`sell`، للمطعم)، وطلبات المتجر الجديدة (`sell`)، وتذاكر المطبخ الجديدة (`kitchen`)، في فروعه فقط. ويختار منها في `users.ui_prefs.staff_pass`.
- الإطلاق: إنشاء `TableRequest` أو `OnlineOrder` أو `KitchenTicket` منتظر (`StaffPass::ping` بمرجع الطلب) يرسل إشعارًا «طلب جديد #12 — المنيو» (Apple: `changeMessage` لحقل «آخر طلب»، Google: `TEXT_AND_NOTIFY`، وGoogle تحدّها بثلاثة في اليوم لكل بطاقة). وتغيّر الحالة يحدّث العدد بصمت (`wallet_passes.state`) إن تغيّر.
- الحد: تحديث واحد لكل بطاقة كل 30 ثانية (`StaffPass::THROTTLE`)، وما يصل داخل المدة تحديث مؤجل واحد يحمل آخر طلب (`StaffPass::LATEST` في `RefreshWalletPass`).
- إيقاف المستخدم أو تغيير دوره أو حذفه يحدّث البطاقة (`User::booted`)، والموقوفة `voided` في Apple و`INACTIVE` في Google.

## الملفات
- `app/Wallet/ApplePass.php` (pass.json، والتوقيع CMS، والإشعار)، و`GoogleWallet.php` (JWT الحفظ، والتحديث)، و`Images.php` (الأيقونة والشعار من شعار الفاتورة أو شعار المنصة).
- `app/Models/WalletPass.php` (`for`، و`content`، و`refreshFor`) و`WalletDevice`، والجدولان `wallet_passes` و`wallet_devices`.
- `app/Http/Controllers/Wallet/{WalletController,AppleWalletController}.php`، والاختبارات `tests/Feature/WalletPassTest.php`.
