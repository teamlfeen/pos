# تطبيق سطح المكتب لنقطة البيع (TAS-3110)

«لفين نقطة البيع» (LFEEN POS) تطبيق Electron لويندوز وماك يفتح بوابة المتجر في نافذة مستقلة، ويطبع الإيصالات وتذاكر المطبخ مباشرة دون نافذة الطباعة. الكود في `desktop/`.

## الترخيص والتعطيل عند إلغاء الاشتراك

- **الربط:** النسخة تفتح `/desktop-link?device=<uuid>&name=&platform=win32|darwin&version=` بعد دخول أي مستخدم من متجر باشتراك فعّال. زر «ربط الجهاز» (POST) ينشئ صفًا في `desktop_devices` ورمزًا من 48 حرفًا (يُحفظ مجزّأً SHA-256)، ويسلّمه للنسخة عبر `window.sabeelDesktop.activated` المتاح لأصل الخادم فقط. ربط الجهاز نفسه من جديد يُبطل رمزه القديم (`replaced`).
- **الفحص:** `POST /api/v1/desktop/check` برأس `Authorization: Bearer <الرمز>` وجسم `{device, version}`، عند كل تشغيل وكل `desktop.check_minutes` (30 دقيقة):
  - `200 {status: active, store, check_minutes, offline_hours}` تعمل النسخة.
  - `402 {status: locked, state: expired|suspended}` تُقفل النسخة دون مسح، وتعود عند التجديد.
  - `410 {status: revoked, reason}` تمسح النسخة الرمز والجلسة والكاش والتخزين المحلي، وتعرض «الاشتراك ملغى».
  - تعذّر الاتصال: تعمل ما دام آخر نجاح خلال `desktop.offline_hours` (72 ساعة)، ثم تتوقف. إرجاع ساعة الجهاز لا يمد المهلة.
- **ترتيب الإلغاء:** `Subscription::saving` يُبطل كل أجهزة المنشأة (`subscription_cancelled`) قبل حفظ `status = cancelled`، من أي مسار (المالك، أو استرداد المشرف، أو تعديله المباشر). والإلغاء بنهاية الفترة المدفوعة (يحدث بمرور الوقت) يُبطلها عند أول فحص بعده.
- **الإبطال اليدوي:** التاجر من «الإعدادات ← تطبيق سطح المكتب» (`merchant`)، والمنصة من صفحة المتجر، جهازًا أو الكل (`platform`).

## التحميل

- الملفات في `storage/app/desktop` (خارج `public`، وغير محفوظة في git): `LFEEN-POS-Setup.exe` و`LFEEN-POS.dmg` (`config/desktop.php`).
- صفحة الإعدادات تعطي رابطًا موقّعًا صالحًا 10 دقائق (`desktop.download`)، ويمر الطلب بفحص الجلسة والاشتراك، فلا يُحمَّل بعد الإلغاء ولو حُفظ الرابط.
- عند النشر: انسخ الملفين إلى `storage/app/desktop` على الخادم، وحدّث `DESKTOP_VERSION` في `.env` مع كل إصدار.

## البناء

```sh
cd desktop
npm ci && NODE_USE_ENV_PROXY=1 node node_modules/electron/install.js   # إن كانت سكربتات التثبيت معطلة
npm test                                                             # منطق الترخيص (node --test)
CSC_IDENTITY_AUTO_DISCOVERY=false npm run dist:mac                   # dist/LFEEN-POS.dmg (Apple Silicon وIntel)
npm run dist:win                                                     # dist/LFEEN-POS-Setup.exe (x64، NSIS)
```

- على ماك Apple Silicon بلا Rosetta: أداة makensis المرفقة لمعالجات Intel، فاستعمل نسخة brew (`brew install makensis`) في مجلد NSIS خاص: `Contrib Include Plugins Stubs nsisconf.nsh` من `/opt/homebrew/share/nsis`، و`elevate.exe` من حزمة electron-builder، و`mac/makensis` رابط إلى makensis، ثم `ELECTRON_BUILDER_NSIS_DIR=<المجلد> npm run dist:win`.
- الملفات غير موقّعة بعد: يظهر تحذير SmartScreen في ويندوز وGatekeeper في ماك عند أول تشغيل (التعليمات في صفحة التحميل). التوقيع يحتاج شهادة Authenticode وحساب Apple Developer.

## التطبيق

- `src/main.js`: النافذة، والتنقل (البوابة داخل التطبيق، وبوابات الدفع، وما عداها في المتصفح؛ وقبل الربط صفحات الدخول والربط والاشتراك فقط)، والفحص الدوري، والمسح، والقوائم (نافذة المطبخ، والطابعات، واللغة، وعنوان الخادم، وفك الربط).
- `src/preload.js`: يحوّل `window.print` في كل صفحة وإطار إلى طباعة التطبيق. الصفحة تُطبع مباشرة، والإطار المخفي (`printFrame`) يُحمَّل في نافذة مخفية ويُطبع منها. مسارات `/kitchen` و`/restaurant/tickets` تذهب إلى «طابعة المطبخ»، والباقي إلى «طابعة الإيصالات».
- `src/license.js`: قرار الترخيص بلا Electron (مختبر في `test/`).
- الخادم الافتراضي `https://pos.lfeen.com` (يغيّره المستخدم من «الجهاز ← عنوان الخادم»). وإن حوّل الخادم المسار نفسه إلى نطاق https آخر تعتمد النسخة النطاق الجديد وتعيد التشغيل مرة واحدة (`domainMove`)، ويبقى ترخيصها صالحًا.
- الفحص الآلي: `LFEEN_POS_SERVER` و`LFEEN_POS_USERDATA` و`LFEEN_POS_PRINT_DRYRUN=1` (يسجل طلبات الطباعة بدل إرسالها).
