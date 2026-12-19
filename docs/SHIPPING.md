# إضافات المتجر الإلكتروني وشركات الشحن (TAS-2741)

## متجر الإضافات
- `Addons::STORE`: إضافات المتجر الإلكتروني (الشحن، والكوبونات، والدفع الإلكتروني، وتابي وتمارا، والتقييمات، والسلة المتروكة). الأخيرة الأربع «قريبًا» ولا تُفعَّل.
- تُفعَّل لكل متجر من «المتاجر ← الإضافات» (`/settings/online-stores/{store}/addons`)، وتُحفظ في `online_stores.addons` (null = `STORE_DEFAULT` أي الكوبونات).
- المدفوعة منها بسعر في `/admin/addons` (تظهر بتصنيف «المتجر الإلكتروني — …»)، واشتراكها للمنشأة كباقي الإضافات (`AddonSubscription`)، وبعد الدفع تُفعَّل في متاجر المنشأة.
- `Addons::storeEnabled($store)` و`Addons::storeOn($store, $key)`. الكوبونات المطفأة تخفي خانة الكود ويتجاهله الخادم.

## شركات الشحن
- `shipping_carriers` (لكل متجر وشركة سطر): بيانات الاعتماد مشفّرة (`encrypted:array`)، و`test_mode` (بيئة الشركة التجريبية)، والسعر المحلي: `base_fee` يشمل `base_weight` كجم، و`per_kg` لكل كجم زائد (مقرّبًا لأعلى)، و`free_over`. الوزن تقديري = عدد القطع × `item_weight`.
- السائقون في `app/Shipping` (يرثون `Carrier`): `Smsa` (ecomapis: ‏`api/shipment/b2c/new` وملف PDF، و`api/track/single/{awb}`)، و`Aramex` (ShippingAPI.V2: ‏CreateShipments وTrackShipments)، و`Manual` (سبل، وجي آند تي: رقم البوليصة يكتبه الموظف والحالة يدوية)، و`TestCarrier` (بلا اتصال، والتتبع يتقدم مرحلة كل مرة).
- عناوين الواجهات في `config/services.php` (`SMSA_API_URL`، `SMSA_SANDBOX_URL`، `ARAMEX_API_URL`، `ARAMEX_SANDBOX_URL`). لم تُجرَّب على حسابات حقيقية بعد: تحتاج حسابات من حسن.
- إتمام الطلب: «طريقة التوصيل» تحت التوصيل (مندوب المتجر إن كان `own_delivery`، وكل شركة بسعرها)، والمدينة إلزامية للشحن. الطلب: `shipping_carrier_id` و`carrier_name` و`city` و`weight`، ورسوم الشحن في `delivery_fee`.
- صفحة الطلب: «إنشاء البوليصة» (`ship`) بعد القبول ← `awb` و`label_path` (PDF في القرص local، أو رابط الشركة) والحالة «مع شركة الشحن». «طباعة البوليصة» = ملف الشركة، أو ملصق 100×150 مم من النظام. «تحديث الحالة» (`track`)، و`shipping:track` كل ساعة للشحنات المفتوحة.
- حالات الشحنة الموحدة `Carrier::STATUSES`. الفاتورة بعد وصول الشحنة تُصدر من «تحصيل» في نقطة البيع كباقي الطلبات.
