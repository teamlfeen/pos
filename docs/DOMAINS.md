# النطاق الخاص لكل متجر

## للمالك
الإعدادات ← المنشأة والفروع ← تبويب «النطاق»: يكتب النطاق (pos.mystore.com)، ويضيف سجل DNS كما يظهر في التعليمات، ثم «تحقق الآن». النطاق يُفعَّل حين يشير إلى الخادم، والشهادة تصدر تلقائيًا عند أول زيارة.

## كيف يعمل
- `establishments.custom_domain` (فريد) و`domain_verified_at` و`domain_checked_at` و`domain_error`.
- `App\Support\StoreDomain::check()` يقبل سجل A بأحد عناوين `POS_DOMAIN_IP` (بفواصل)، أو CNAME إلى `POS_DOMAIN_CNAME` (مضيف بلا وكيل Cloudflare). ‏`POS_RESERVED_SUFFIX` (roydigi.com) ونطاقات المنصة (`APP_URL` و`POS_MAIN_HOSTS`) لا تُقبل نطاقًا لمتجر. والنطاق المفعّل يبقى مفعّلًا إن تعذّر تحقق لاحق، ويُعرض الخطأ.
- Caddy (`deploy/Caddyfile`): كتلة `https://` بـ `tls { on_demand }`، و`on_demand_tls { ask http://web/api/caddy/ask }`. نقطة `api/caddy/ask?domain=` ترد 200 لنطاق مفعّل فقط، فلا تصدر شهادة لنطاق غريب.
- `ResolveStoreDomain` (أول web): نطاق غير مفعّل أو صفحات المنصة (/admin والتسجيل والأسعار) ← 404، ويضبط `StoreDomain::current()`. ومستمع `eloquent.retrieved` في AppServiceProvider يرد 404 إن حُمِّل على نطاق متجر سجل `establishment_id` فيه لمنشأة أخرى (عدا User).
- `EnsureDomainUser`: مستخدم منشأة أخرى على نطاق متجر يُسجَّل خروجه. والكوكيز مقيدة بالمضيف، فجلسة كل نطاق مستقلة.
- الروابط العامة (الفاتورة، والعرض، والسند، والكشف، والمتجر، والقائمة، والطاولة، والمحفظة، والحجز، ورفع صور أمر الشغل) تُبنى بـ `StoreDomain::route()`، والموقّعة (الانضمام والحجز) بـ `StoreDomain::signedRoute()`. يأخذ النطاق من المستخدم الحالي، أو من منشأة تُمرَّر صراحة (بطاقات المحفظة في المهام الخلفية). **رابط عام جديد**: ابنِه بـ `StoreDomain::route` لا `route`.
- واجهة API (تطبيق الموظف) لا تتأثر.
