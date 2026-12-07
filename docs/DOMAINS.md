# النطاق الخاص لكل متجر

## للمالك
الإعدادات ← النطاقات (/settings/domains): يختار الغرض (أساسي، أو المتجر الإلكتروني، أو المنيو) ويكتب النطاق (pos.mystore.com)، ويضيف سجل DNS كما يظهر في التعليمات (CNAME إلى نطاق المنصة)، ثم «تحقق الآن». النطاق يُفعَّل حين يشير إلى الخادم، والشهادة تصدر تلقائيًا عند أول زيارة.

## كيف يعمل
- `establishment_domains` (TAS-2730): ‏purpose ‏main|store|menu (نطاق واحد لكل غرض، والنطاق فريد)، وحالة التحقق والخطأ، و`redirect` و`ssl_ok_at`/`ssl_error`. ‏`EstablishmentDomain::PURPOSES` و`Establishment::verifiedDomain(purpose)`.
- `App\Support\StoreDomain::check()` يقبل سجل A بأحد عناوين `POS_DOMAIN_IP` (بفواصل)، أو CNAME إلى `POS_DOMAIN_CNAME` (مضيف بلا وكيل Cloudflare). ‏`POS_RESERVED_SUFFIX` (roydigi.com) ونطاقات المنصة (`APP_URL` و`POS_MAIN_HOSTS`) لا تُقبل نطاقًا لمتجر. والنطاق المفعّل يبقى مفعّلًا إن تعذّر تحقق لاحق، ويُعرض الخطأ.
- Caddy (`deploy/Caddyfile`): كتلة `https://` بـ `tls { on_demand }`، و`on_demand_tls { ask http://web/api/caddy/ask }`. نقطة `api/caddy/ask?domain=` ترد 200 لنطاق مفعّل فقط، فلا تصدر شهادة لنطاق غريب.
- `ResolveStoreDomain` (أول web): نطاق غير مفعّل أو صفحات المنصة (/admin والتسجيل والأسعار) ← 404، ويضبط `StoreDomain::current()`. ومستمع `eloquent.retrieved` في AppServiceProvider يرد 404 إن حُمِّل على نطاق متجر سجل `establishment_id` فيه لمنشأة أخرى (عدا User).
- `EnsureDomainUser`: مستخدم منشأة أخرى على نطاق متجر يُسجَّل خروجه. والكوكيز مقيدة بالمضيف، فجلسة كل نطاق مستقلة.
- الروابط العامة (الفاتورة، والعرض، والسند، والكشف، والمتجر، والقائمة، والطاولة، والمحفظة، والحجز، ورفع صور أمر الشغل) تُبنى بـ `StoreDomain::route()`، والموقّعة (الانضمام والحجز) بـ `StoreDomain::signedRoute()`. يأخذ النطاق من المستخدم الحالي، أو من منشأة تُمرَّر صراحة (بطاقات المحفظة في المهام الخلفية). **رابط عام جديد**: ابنِه بـ `StoreDomain::route` لا `route`.
- واجهة API (تطبيق الموظف) لا تتأثر.

## نطاقات المنصة وهويتها (TAS-2915)
- الاسم والموقع والنطاقات في `config/brand.php` و`App\Support\Brand` (‏`Brand::name()` بلغة الواجهة: لفين / LFEEN). الشعار مكوّن `<x-lfeen-logo>` (‏SVG بلون النص، فيتبع الفاتح والداكن)، والأيقونات في `public/brand` (‏favicon وapple-touch-icon وicon-192/512 وmark.png قناع الرمز وlogo.png الأبيض لبطاقات المحفظة، وملفات SVG ‏lfeen*.svg).
- الإنتاج: `APP_URL=https://pos.lfeen.com` و`BRAND_HOST_POS=pos.lfeen.com` و`BRAND_HOST_ADMIN=adminpos.lfeen.com` و`BRAND_HOST_STORE=store.lfeen.com` و`BRAND_HOST_MENU=menu.lfeen.com` و`BRAND_HOST_MCP=msps.lfeen.com` و`BRAND_LEGACY_HOSTS=pos.roydigi.com`. فارغة = يعمل كل شيء على مضيف الطلب (التطوير والاختبارات).
- `PlatformHosts` (وسيط عام قبل التوجيه): ‏`store.lfeen.com/{slug}…` يُخدم بمسار `/s/{slug}…`، و`menu.lfeen.com/{token}…` بمسار `/m/{token}…`. كل نطاق يعرض صفحاته والمشتركة فقط، وصفحة GET من غيرها تُحوَّل 301 إلى نطاق غرضها (‏/admin إلى adminpos، و/s و/m من نطاق اللوحة إلى نطاقيهما). msps يعرض MCP وOAuth والدخول فقط.
- النطاق القديم: كل صفحة GET تُحوَّل 301 بالمسار نفسه، عدا `api/*` (التطبيق وخدمة بطاقات Apple Wallet) و`mcp` و`oauth/*` و`.well-known/*` و`payments/*` والروابط الموقّعة وكل طلب غير GET. فالمساعدات المربوطة بالرابط القديم تبقى تعمل، والربط الجديد من «المساعدات الذكية» يعرض `https://msps.lfeen.com/mcp`.
- `StoreDomain::route` بلا نطاق خاص يبني روابط المتجر والمنيو بنطاق المنصة المختصر، والروابط الأخرى بنطاق اللوحة. ونقطة `api/caddy/ask` تقبل نطاقات المنصة فتصدر شهاداتها عند أول زيارة، و`lfeen.com` محجوز فلا يأخذه متجر.
- خرائط لفين وصفحات الفروع (TAS-3204 وTAS-3206): `BRAND_HOST_MAPS=maps.lfeen.com`. الجذر خريطة كل المنشآت التي نشرت صفحة فروعها (`/places`، وبياناتها `/places.json?l=ar|en` مخزّنة 10 دقائق وتُمسح عند حفظ الإعداد، و`/sitemap.xml` ← `/places/sitemap.xml`). ‏`maps.lfeen.com/فروع/{branches_slug}…` (مرمّزة في الرابط) يُخدم بمسار `/b/{slug}…`، والروابط القديمة `maps.lfeen.com/{slug}…` و`/branches/{slug}…` و`/b/*` (من نطاق اللوحة أو الرابط الطويل) تُحوَّل 301 إليها. روابطها (`BranchesPage::url` و`branchUrl`) على نطاق المنصة دائمًا، لا على نطاق المتجر الخاص، ومعاينة التاجر قبل النشر رابط موقّع لساعة على نطاق اللوحة. الخريطة Google حين يُضبط مفتاح المنصة، وإلا Leaflet مع OpenStreetMap، والتجميع بـ supercluster.
