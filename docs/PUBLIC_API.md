# الواجهة البرمجية العامة لنظام لفين — Public API v1

الواجهة البرمجية للتكامل مع الأنظمة الخارجية (المتاجر، والمحاسبة، وتطبيقات التوصيل، وأنظمة الشركاء). وهي منفصلة عن واجهة تطبيق الموظف (`/api/v1`، في docs/API.md)، وعقدها ثابت في الإصدار v1: الإضافات لا تكسر ما قبلها، وأي تغيير كاسر يأتي في إصدار جديد.

- العنوان الأساسي: `https://<نطاق المنصة>/api/public/v1`
- الصيغة: JSON بترميز UTF-8. أرسل `Content-Type: application/json` مع كل طلب فيه بدن.

## المصادقة

أنشئ مفتاحًا من **الإعدادات ← الواجهة البرمجية** (صلاحية الإعدادات)، واختر نطاقاته وحدّه، ويمكن تقييده بعناوين IP وتاريخ انتهاء. يُعرض المفتاح **مرة واحدة**، ونحفظ بصمته فقط.

```
Authorization: Bearer lf_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

- اجعل لكل نظام مربوط مفتاحًا خاصًا به، بالنطاقات التي يحتاجها فقط.
- **التدوير**: ينشئ مفتاحًا جديدًا بالإعدادات نفسها، ويتوقف القديم فورًا أو بعد ساعة أو يوم أو أسبوع، فتستبدله في نظامك دون توقف.
- **الإلغاء**: يوقف المفتاح فورًا.
- لا تضع المفتاح في تطبيق جوال أو صفحة ويب يراها الزوار؛ استعمله من الخادم فقط.

## النطاقات

| النطاق | يسمح بـ |
|---|---|
| `products:read` | قراءة المنتجات والتصنيفات |
| `products:write` | إنشاء المنتجات والتصنيفات وتعديلها، وحذف التصنيف الفارغ (يتضمن القراءة) |
| `inventory:read` | الفروع والمواقع والصناديق وأرصدة المخزون |
| `inventory:write` | تعديل رصيد صنف في موقع (جرد أو فرق) |
| `customers:read` | العملاء ومحفظتهم في المنشأة (النقاط والأرصدة) |
| `customers:write` | إنشاء العملاء وتعديلهم، وإضافة النقاط وخصمها |
| `sales:read` | الفواتير ومردوداتها، ووسائل الدفع |
| `sales:write` | إصدار فاتورة بيع من صندوق |
| `orders:read` | الطلبات الإلكترونية (المتجر وزد وسلة والواجهة البرمجية) |
| `orders:write` | إنشاء طلب من قناة بيع خارجية وإلغاؤه |
| `bookings:read` | خدمات الحجز ومقدموها والأوقات المتاحة والمواعيد |
| `bookings:write` | حجز موعد وإعادة جدولته وتغيير حالته وإلغاؤه |
| `work_orders:read` | أوامر العمل بحالاتها وقطعها |
| `work_orders:write` | فتح أمر عمل وتعديله ونقله بين الحالات |
| `shipments:read` | أنواع الشحن ونقاط الخدمة والتسعير والشحنات |
| `shipments:write` | إنشاء الشحنات ونقلها بين الحالات |
| `restaurant:read` | الطاولات وطلبات المطعم وتذاكر المطبخ |
| `restaurant:write` | نقل تذكرة المطبخ بين حالاتها |
| `webhooks:read` | نقاط استقبال Webhooks وسجل الأحداث |
| `webhooks:write` | إضافة نقاط الاستقبال وتعديلها وإيقافها وحذفها |

الطلب بلا النطاق المطلوب يُرفض بـ `403 insufficient_scope`، وفي الخطأ `required_scope`.

## الترويسات

| الترويسة | الاتجاه | المعنى |
|---|---|---|
| `X-Request-Id` | الرد | رقم الطلب. تجده في «سجل الطلبات»، وأرسله للدعم عند أي مشكلة |
| `X-RateLimit-Limit` / `-Remaining` / `-Reset` | الرد | حد المفتاح في الدقيقة، والمتبقي، ووقت التجدد (Unix) |
| `Retry-After` | الرد | بالثواني، مع 429 |
| `Idempotency-Key` | الطلب | إلزامي في كل POST (انظر أدناه) |
| `Idempotent-Replayed: true` | الرد | الرد معاد من طلب سابق بالمفتاح نفسه |
| `X-Locale` أو `Accept-Language` | الطلب | لغة رسائل الأخطاء: `ar` (الافتراضية) أو `en` |

## الحدود

لكل مفتاح حد بالدقيقة (60 أو 120 أو 300 أو 600، والافتراضي 120). عند تجاوزه: `429 rate_limited` مع `Retry-After`.

## الأخطاء

شكل واحد لكل خطأ:

```json
{
  "error": {
    "type": "invalid_request_error",
    "code": "validation_failed",
    "message": "حقل السعر مطلوب.",
    "param": "price",
    "errors": { "price": ["حقل السعر مطلوب."] },
    "request_id": "req_8dQ2…"
  }
}
```

| الحالة | type | code |
|---|---|---|
| 400 | `invalid_request_error` | `idempotency_key_required`، `invalid_cursor` |
| 401 | `authentication_error` | `invalid_api_key` (مفقود، أو خاطئ، أو ملغى، أو منتهٍ) |
| 402 | `permission_error` | `subscription_inactive` |
| 403 | `permission_error` | `insufficient_scope`، `ip_not_allowed` |
| 404 | `invalid_request_error` | `resource_missing` |
| 409 | `idempotency_error` | `idempotency_key_reused`، `idempotency_in_progress` |
| 409 | `invalid_request_error` | `category_in_use` |
| 422 | `invalid_request_error` | `validation_failed`، `category_missing` |
| 429 | `rate_limit_error` | `rate_limited` |
| 500 | `api_error` | `internal_error` |

## Idempotency-Key

أرسل قيمة فريدة (UUID مثلًا، حتى 255 حرفًا) مع كل `POST`. إن انقطع الاتصال فأعد الطلب بالقيمة نفسها: لا تتكرر العملية، ويعود الرد الأول نفسه مع `Idempotent-Replayed: true`.

- تُحفظ النتيجة 24 ساعة لكل مفتاح API.
- القيمة نفسها مع بدن أو مسار مختلف ← `409 idempotency_key_reused`.
- أثناء تنفيذ الطلب الأول ← `409 idempotency_in_progress`.
- خطأ الخادم (5xx) لا يُحفظ، فتُعاد المحاولة بالقيمة نفسها.

## القوائم والترقيم

القوائم بالمؤشر، الأحدث أولًا:

```
GET /products?limit=50&starting_after=<id آخر عنصر>
```

```json
{ "object": "list", "data": [ … ], "has_more": true, "next_cursor": "k3j…" }
```

- `limit` من 1 إلى 100 (الافتراضي 25).
- مرّر `next_cursor` في `starting_after` للصفحة التالية حتى يصير `has_more` = false.

## الأعراف

- المعرّفات `id` نصية (20 حرفًا)، ولا تعتمد على ترتيبها.
- المبالغ نصوص بخانتين عشريتين (`"18.50"`) بعملة المنشأة (`currency`).
- التواريخ ISO 8601 بتوقيت UTC (`2026-12-11T09:30:00Z`).
- `PATCH` تعديل جزئي: تتغير الحقول المرسلة فقط.

## الموارد

### الحساب

`GET /me` — المنشأة صاحبة المفتاح، والمفتاح نفسه (نطاقاته وحده وانتهاؤه). ابدأ به لفحص الربط.

```json
{ "object": "account", "id": "…", "name": "متجر الورد", "currency": "SAR", "vat_number": "300…", "timezone": "Asia/Riyadh",
  "activities": ["retail"], "key": { "id": "…", "name": "نظام المحاسبة", "mode": "live", "scopes": ["products:read"], "rate_limit": 120, "expires_at": null } }
```

### المنتجات

| الطريقة | المسار | النطاق |
|---|---|---|
| GET | `/products` | `products:read` |
| GET | `/products/{id}` | `products:read` |
| POST | `/products` | `products:write` |
| PATCH | `/products/{id}` | `products:write` |

`categories` كل تصنيفات الصنف (الأساسي `category` أولًا ثم الإضافية، TAS-3751).

مرشحات القائمة: `category` (الأساسي أو الإضافي)، `search` (الاسم)، `sku`، `barcode`، `active` (true/false)، `updated_since` (تاريخ؛ للمزامنة التزايدية).

الكائن:

```json
{
  "id": "a1b2…", "object": "product", "sku": "P00042", "name": "قهوة مختصة", "name_en": "Specialty coffee",
  "description": null, "description_en": null, "type": "stock", "unit": "pcs",
  "price": "18.50", "cost": "9.00", "currency": "SAR", "weight": 0.25, "hs_code": "090121", "origin_country": "SA", "category": "c9d8…", "categories": ["c9d8…", "f1a2…"], "parent": null, "has_variants": false,
  "barcodes": [ { "barcode": "6281000000017", "quantity": 1 }, { "barcode": "6281000000024", "quantity": 12 } ],
  "active": true, "sellable": true, "purchasable": true, "image_url": null,
  "created_at": "2026-12-11T09:30:00Z", "updated_at": "2026-12-11T09:30:00Z"
}
```

حقول الإنشاء والتعديل: `name` (إلزامي عند الإنشاء)، `name_en`، `description`، `description_en`، `sku` (يتولد إن لم يُرسل)، `type` (`stock` أو `service`، عند الإنشاء فقط)، `unit`، `price` (إلزامي عند الإنشاء)، `cost`، `category` (معرّف التصنيف أو null)، `barcodes` (مصفوفة نصوص أو `{barcode, quantity}` للكرتون، وتستبدل الباركودات كلها)، `active`، `sellable`، `purchasable`، و`weight` (الوزن بالكيلوجرام، من 0.001 حتى 1000)، و`hs_code` (رمز التنسيق الجمركي، من 6 إلى 12 رقمًا، وتُحذف المسافات والنقاط)، و`origin_country` (بلد المنشأ برمز ISO 3166-1 من حرفين). وnull يحذف القيمة (TAS-3759).

- لا يوجد حذف للمنتج لأن له حركات وفواتير: أوقفه بـ `"active": false`.
- المنتج الأب للمتغيرات (`has_variants`) تُنسخ تعديلاته إلى متغيراته، والمتغير له `parent`.

```bash
curl -X POST https://<النطاق>/api/public/v1/products \
  -H "Authorization: Bearer $LFEEN_KEY" -H "Content-Type: application/json" \
  -H "Idempotency-Key: 5f0c2c9e-6a1d-4c51-9a55-0b7f0a3e2d11" \
  -d '{"name": "قهوة مختصة", "price": 18.5, "barcodes": ["6281000000017"]}'
```

### التصنيفات

| الطريقة | المسار | النطاق |
|---|---|---|
| GET | `/categories` | `products:read` |
| GET | `/categories/{id}` | `products:read` |
| POST | `/categories` | `products:write` |
| PATCH | `/categories/{id}` | `products:write` |
| DELETE | `/categories/{id}` | `products:write` |

الكائن: `id`، `object` = `category`، `name`، `name_en`، `parent`، `sort`، `icon`، `image_url`، `created_at`، `updated_at`.
الحقول: `name` (فريد في المنشأة)، `name_en`، `parent`، `sort`. لا يكون التصنيف أبًا لنفسه أو لأحد فروعه. ويُحذف التصنيف الفارغ فقط (بلا فروع ولا منتجات ولا قواعد أسعار)، وإلا `409 category_in_use`.

### الفروع والمواقع والصناديق

| الطريقة | المسار | النطاق |
|---|---|---|
| GET | `/branches` | `inventory:read` |
| GET | `/locations` (`?branch=`) | `inventory:read` |
| GET | `/registers` | `inventory:read` |

- الفرع: `id`، `code`، `name`، `name_en`، `address`، `phone`، `active`.
- الموقع (صالة عرض أو مستودع): `id`، `branch`، `code`، `name`، `type`، `sellable`، `active`.
- الصندوق: `id`، `branch`، `name`، `active`، `session_open` (الفاتورة تصدر من صندوق ورديته مفتوحة).

### المخزون

| الطريقة | المسار | النطاق |
|---|---|---|
| GET | `/stock` | `inventory:read` |
| GET | `/stock/{product}` | `inventory:read` |
| POST | `/stock/adjustments` | `inventory:write` |

مرشحات القائمة: `location`، `product`، `updated_since` (ما تغيّر رصيده بعد وقت، للمزامنة). القائمة للأصناف المخزنية بلا الأب ذي المتغيرات.

```json
{ "object": "stock", "product": "a1b2…", "sku": "P00042", "stocked": true, "quantity": 37,
  "levels": [ { "location": "l9k8…", "quantity": 25, "reorder_level": 5, "updated_at": "2026-12-11T10:00:00Z" } ] }
```

التعديل: `product` و`location`، ثم `quantity` (الكمية الفعلية بعد الجرد) **أو** `change` (فرق موجب أو سالب)، و`reorder_level` اختياري. يُسجَّل حركة «تعديل يدوي» باسم منشئ المفتاح، والخصم فوق الرصيد `422 insufficient_stock`، والخدمة والأب ذو المتغيرات `422 product_not_stocked`.

### العملاء

| الطريقة | المسار | النطاق |
|---|---|---|
| GET | `/customers` | `customers:read` |
| GET | `/customers/{id}` | `customers:read` |
| POST | `/customers` | `customers:write` |
| PATCH | `/customers/{id}` | `customers:write` |
| POST | `/customers/{id}/points` | `customers:write` |

مرشحات القائمة: `phone` (بأي صيغة، يُوحَّد)، `email`، `search` (الاسم أو الرمز)، `updated_since`.

الكائن: `id`، `code`، `kind` (`individual` أو `company`)، `name`، `phone` (05xxxxxxxx)، `email`، `gender`، `birth_date`، `vat_number`، `cr_number`، `group`، `credit_limit`، `balance` (موجب = على العميل، سالب = له)، `loyalty_points` (null إن لم يُفعَّل الولاء)، `notes`. والعرض والإنشاء والتعديل تضيف `wallet`:

```json
"wallet": { "points": 300, "points_value": "15.00", "gift_card_balance": "50.00", "voucher_balance": "0.00", "credit": "0.00" }
```

- الجوال فريد في المنشأة: المكرر `409 phone_taken` وفي الرسالة معرّف العميل الحالي، فابحث بـ `?phone=` قبل الإنشاء.
- النقاط: `{"points": 300, "note": "تعويض"}` (سالب للخصم، وبحد الرصيد)، ويرد بـ `wallet`. وبلا برنامج ولاء `409 loyalty_disabled`.
- لا يوجد حذف للعميل لأن له فواتير وقيود.

### الفواتير

| الطريقة | المسار | النطاق |
|---|---|---|
| GET | `/invoices` | `sales:read` |
| GET | `/invoices/{id}` | `sales:read` |
| GET | `/payment-methods` | `sales:read` |
| POST | `/invoices` | `sales:write` |

مرشحات القائمة: `customer`، `branch`، `kind` (`sale` أو `credit_note` للمردود)، `created_since`، `created_until`.

الكائن: `id`، `number`، `type` (`simplified` أو `standard`)، `kind`، `status`، `payment_status`، `branch`، `register`، `customer`، `original_invoice` (للمردود)، `order` (الطلب الإلكتروني)، `subtotal`، `discount`، `vat`، `total`، `paid`، `currency`، `items[]` (`product`، `name`، `quantity`، `unit_price` قبل الضريبة، `discount`، `vat_rate`، `vat`، `total`)، `payments[]` (`method`، `amount`، `reference`، `terminal`، `account`)، `notes`، `url` (رابط الفاتورة العام برمز ZATCA)، `issued_at`.

الإصدار يمر بمحرك البيع نفسه في نقطة البيع: الأسعار وقوائم أسعار العميل والعروض والضريبة، وخصم المخزون من موقع الصندوق، والقيود، والإرسال إلى ZATCA، ونقاط الولاء.

```bash
curl -X POST https://<النطاق>/api/public/v1/invoices \
  -H "Authorization: Bearer $LFEEN_KEY" -H "Content-Type: application/json" -H "Idempotency-Key: inv-2026-0001" \
  -d '{"register": "r1…", "customer": "c1…",
       "items": [ {"product": "a1b2…", "quantity": 2} ],
       "payments": [ {"method": "cash", "amount": 100} ]}'
```

- `register` إلزامي وورديته مفتوحة (وإلا `422` على `cash_register_id`). المبيعات باسم منشئ المفتاح.
- السطر: `product`، `quantity`، و`price` (اختياري، بعرف أسعار المنشأة شاملة الضريبة أو لا) و`discount` (مبلغ).
- الدفعات (`GET /payment-methods` يعرض المتاح): `cash` (الزائد باقٍ)، و`card` مع `terminal` من فرع الصندوق، و`transfer` مع `account` و`reference`، و`credit` (آجل) مع `customer` وفي حد ائتمانه، و`due_date` اختياري.
- المردود يُصدر من نقطة البيع، ويظهر هنا بـ `kind=credit_note`.

### الطلبات الإلكترونية

| الطريقة | المسار | النطاق |
|---|---|---|
| GET | `/orders` | `orders:read` |
| GET | `/orders/{id}` | `orders:read` |
| POST | `/orders` | `orders:write` |
| POST | `/orders/{id}/cancel` | `orders:write` |

مرشحات القائمة: `status`، `source` (`store` لمتجر لفين، و`zid`، و`salla`، و`api`)، `external_id`، `updated_since`.

الطلب من قناة بيع خارجية (متجرك أو تطبيقك) يدخل **الطلبات الإلكترونية** بحالة `new` ويحجز الكمية، فيقبله الفرع ويجهّزه ويصدر فاتورته كطلبات زد وسلة، وتتابع حالته بـ `GET /orders/{id}` (`new` ← `accepted` ← `ready` ← `out_for_delivery` ← `completed`، أو `cancelled`).

```json
{ "external_id": "SHOP-1001", "external_number": "1001", "customer_name": "خالد", "customer_phone": "0559876543",
  "fulfilment": "delivery", "address": "الرياض، حي النخيل", "delivery_fee": 15, "paid": true,
  "items": [ { "product": "a1b2…", "quantity": 1, "price": 50 } ] }
```

- `external_id` فريد: تكراره `409 order_exists`. والعميل يُربط بجواله أو يُنشأ.
- `price` شامل الضريبة كما دفعه العميل (بدونه سعر الصنف)، و`delivery_fee` شامل الضريبة، و`store` اختياري (المتجر الأول).
- الإلغاء `{"reason": "…"}` لطلبات الواجهة البرمجية قبل فوترتها فقط، وغيرها `409 order_not_cancellable`.

### الحجوزات

| الطريقة | المسار | النطاق |
|---|---|---|
| GET | `/booking-services` | `bookings:read` |
| GET | `/booking-services/{id}` | `bookings:read` |
| GET | `/booking-services/{id}/availability?date=YYYY-MM-DD` | `bookings:read` |
| GET | `/bookings` | `bookings:read` |
| GET | `/bookings/{id}` | `bookings:read` |
| POST | `/bookings` | `bookings:write` |
| POST | `/bookings/{id}/reschedule` | `bookings:write` |
| POST | `/bookings/{id}/status` | `bookings:write` |
| POST | `/bookings/{id}/cancel` | `bookings:write` |

الخدمة فيها مدتها وسعرها وأنواعها (`in_person`، `remote`) ومقدموها. و`availability` تعيد بدايات المواعيد المتاحة لكل مقدم خدمة بتوقيت المنشأة (`timezone`)، ومرشحاتها `provider` و`branch` و`mode`.

```json
{ "service": "k2…", "provider": "p7…", "date": "2026-12-14", "time": "10:00", "mode": "in_person",
  "customer_name": "خالد العتيبي", "customer_phone": "0551234567", "note": "أول زيارة" }
```

- بلا `provider` يُختار أول مقدم متاح في الوقت (ومعه `branch` لفرع محدد). والعميل `customer` بمعرّفه، أو بالاسم والجوال فيُربط بعميل بالجوال نفسه إن وُجد.
- ورش السيارات: `vehicles` حتى 10 سيارات `[{"make": "كامري 2022", "plate": "ABC 1234", "service": "…", "note": "…"}]`، وكل سيارة تشغل وحدة من سعة مقدم الخدمة.
- الوقت المحجوز `422` على `time`. والحجز من الواجهة البرمجية لا يطلب دفعًا مسبقًا، ومصدره `api`، ويصل العميلَ تأكيده كحجز الموظف.
- `reschedule` ‏`{"date", "time"}`، و`status` ‏`{"status": "booked|arrived|no_show"}`، و`cancel` ‏`{"reason"}` للموعد المفتوح.
- مرشحات القائمة: `status` (`pending_payment`، `booked`، `arrived`، `no_show`، `cancelled`)، `service`، `branch`، `customer`، `starts_since`، `starts_until`، `updated_since`.

### أوامر العمل

| الطريقة | المسار | النطاق |
|---|---|---|
| GET | `/work-orders` | `work_orders:read` |
| GET | `/work-orders/{id}` | `work_orders:read` |
| POST | `/work-orders` | `work_orders:write` |
| PATCH | `/work-orders/{id}` | `work_orders:write` |
| POST | `/work-orders/{id}/status` | `work_orders:write` |

أمر عمل لصيانة سيارة أو جهاز أو خياطة أو عمل عام (`kind`: `vehicle`، `device`، `tailoring`، `general`).

```json
{ "branch": "b1…", "kind": "device", "item": "آيفون 15", "identifier": "356789…", "problem": "الشاشة مكسورة",
  "customer_name": "ماجد", "customer_phone": "0551234567", "estimate": 450, "promised_on": "2026-12-15",
  "tasks": [ { "type": "repair", "text": "تغيير الشاشة" } ], "items": [ { "product": "a1…", "quantity": 1 } ] }
```

- `service_center` موقع مركز صيانة في الفرع (من `/locations`)، و`items` القطع والأجور بأصناف المنشأة (`price` للصنف الذي بلا سعر).
- `PATCH` يعدّل `report` (تقرير الفني)، و`notes`، و`estimate`، و`promised_on`، و`item`، و`identifier`، و`problem`، و`tasks`، و`items` للأمر المفتوح.
- الحالات: `new` ← `in_progress` ← `ready` ← `delivered`، أو `cancelled`. و«جاهز» يحتاج تقرير الفني (`422` على `report`)، و«مُسلَّم» يحتاج تحصيل فاتورة القطع من الصندوق.
- مرشحات القائمة: `status`، `kind`، `branch`، `customer`، `updated_since`.

### الشحنات (شركات الشحن والتوصيل)

| الطريقة | المسار | النطاق |
|---|---|---|
| GET | `/shipment-types` | `shipments:read` |
| GET | `/service-points` | `shipments:read` |
| GET | `/shipping-rates` | `shipments:read` |
| GET | `/shipments` | `shipments:read` |
| GET | `/shipments/{id}` | `shipments:read` |
| POST | `/shipments` | `shipments:write` |
| POST | `/shipments/{id}/status` | `shipments:write` |

للمنشأة التي نشاطها شركة شحن: أنواع الشحن بطرق تسليمها وحدودها، ونقاط الخدمة (`branch`، `hub`، `point`، `locker`)، والتسعير قبل الإنشاء:
`GET /shipping-rates?type=PARCEL&from=الرياض&to=جدة&weight=12&cod_amount=100&method=door` (الوزن المحتسب: الفعلي أو الحجمي، الأكبر).

```json
{ "type": "PARCEL", "method": "door", "reference": "ORD-77", "cod_amount": 100,
  "sender": { "name": "متجر الورد", "phone": "0551112233", "city": "الرياض" },
  "receiver": { "name": "سارة", "phone": "0559876543", "city": "جدة", "national_address": "RRRD2929" },
  "pieces": [ { "weight": 3, "length": 50, "width": 40, "height": 30 }, { "weight": 2 } ] }
```

- `type` رمز النوع أو معرّفه. والعنوان الوطني المختصر للمستلم إلزامي في التوصيل إلى العنوان (`door`)، و`destination_point` إلزامي لـ`point` و`locker` و`branch`، والخزائن للشحنات المدفوعة مسبقًا.
- الرد فيه رقم الشحنة `number` وباركود كل قطعة والسعر ورابط التتبع العام `tracking_url`. و`/shipments/{id}` يقبل المعرّف أو رقم الشحنة، ومعه `pieces` و`events` (سجل الحالات).
- `status` ‏`{"status", "point", "note"}` بالانتقالات المسموحة فقط (`422` على `status`)، والتعذّر `failed` يحتاج `note`. ويصل المستلمَ إشعار كل حالة كما في اللوحة.
- مرشحات القائمة: `status`، `reference`، `customer`، `created_since`، `updated_since`.

### المطعم

| الطريقة | المسار | النطاق |
|---|---|---|
| GET | `/dining-tables` | `restaurant:read` |
| GET | `/restaurant-orders` | `restaurant:read` |
| GET | `/restaurant-orders/{id}` | `restaurant:read` |
| GET | `/kitchen-tickets` | `restaurant:read` |
| POST | `/kitchen-tickets/{id}/advance` | `restaurant:write` |

- الطاولة فيها `occupied` و`open_order` (الطلب المفتوح عليها)، و`floor` و`section` ({id, name, name_en}، وللقسم `kind`)، والسعة `min_seats` إلى `seats`، والنوع `kind` (`families` عائلات، `individuals` أفراد، `mixed` مختلط؛ نوع القسم ما لم تغيّره الطاولة)، و`shape` (`square`، `round`، `rect`، `booth` أو null). و`area` اسم القسم (للتوافق). و`open_seating` ‏true = منطقة جلوس بلا ترقيم (مثل «الجلسات الخارجية»، TAS-3937): تأخذ طلبات كثيرة معًا فلا تكون `occupied` أبدًا، ووصف مكان كل طلب في `seat_label` الطلب، و`seats` ‏0 = بلا حد للسعة.
- طلب المطعم: النوع `service` (`dine_in`، `takeaway`، `pickup`، `delivery`)، والطاولة، والأصناف بملاحظة المطبخ والإضافات، و`kitchen_tickets` (`new` ← `preparing` ← `ready` ← `served`). والحالة `open` أو `paid` أو `cancelled`.
- `advance` ينقل التذكرة إلى حالتها التالية، أو إلى `{"status"}` محددة، لشاشة مطبخ خارجية، ويبلّغ الصندوق والزبون بالجاهزية كما في شاشة المطبخ.
- طلبات الزبائن من قناة خارجية تُرسل إلى `POST /orders` فتصل المطبخ كطلبات المتجر.

## Webhooks

بدل أن يسأل نظامك الواجهة البرمجية كل دقيقة، أضف **نقطة استقبال** (رابط HTTPS في نظامك) من **الإعدادات ← الواجهة البرمجية ← Webhooks** أو بالواجهة البرمجية، واختر أحداثها. يصلها طلب `POST` بصيغة JSON بعد كل حدث بثوانٍ.

| الحدث | متى |
|---|---|
| `product.created` / `product.updated` / `product.deleted` | إضافة منتج، أو تعديله، أو حذفه (من أي مكان: اللوحة، أو الاستيراد، أو الواجهة البرمجية) |
| `stock.changed` | تغيّر رصيد صنف في أي موقع (بيع، أو شراء، أو تحويل، أو جرد)، والكائن رصيد الصنف في كل المواقع |
| `customer.created` / `customer.updated` | إضافة عميل، أو تعديل بياناته أو رصيده أو نقاطه |
| `invoice.created` | إصدار فاتورة بيع أو مردود (`type`) |
| `order.created` | طلب إلكتروني جديد (بعد دفعه إن كان مدفوعًا إلكترونيًا) |
| `order.updated` | تغيّر حالة الطلب، وفي `previous_attributes.status` الحالة السابقة |
| `booking.created` / `booking.updated` | حجز جديد، أو تغيّر حالته أو موعده (`previous_attributes.status` و`starts_at`) |
| `work_order.created` / `work_order.updated` | أمر عمل جديد، أو تغيّر حالته |
| `shipment.created` / `shipment.updated` | شحنة جديدة، أو تغيّر حالتها (والكائن معه سجل الحالات) |
| `restaurant_order.created` / `restaurant_order.updated` | طلب مطعم جديد، أو دفعه أو إلغاؤه |
| `kitchen_ticket.created` / `kitchen_ticket.updated` | تذكرة مطبخ جديدة، أو تغيّر حالتها (قيد التحضير، جاهز، قُدّم) |
| `ping` | الحدث التجريبي من زر «إرسال حدث تجريبي» |

`*` تعني كل الأحداث، ومنها ما يُضاف لاحقًا. والتغييرات المتعددة للكائن في العملية نفسها حدث واحد بحالته النهائية، والعملية التي تفشل لا تُرسل شيئًا.

```json
{"id": "k3m…", "object": "event", "type": "order.created", "api_version": "v1", "created_at": "2026-12-11T09:30:00Z",
 "data": {"object": {"id": "…", "object": "order", "status": "new", …}}}
```

### الترويسات والتحقق

| الترويسة | القيمة |
|---|---|
| `Lfeen-Signature` | `t=<unix>,v1=<HMAC-SHA256(secret, t + "." + raw_body) hex>` |
| `Lfeen-Event` | نوع الحدث |
| `Lfeen-Event-Id` | معرّف الحدث (للتخلص من التكرار: قد يصل الحدث أكثر من مرة) |
| `Lfeen-Delivery` | معرّف محاولة الإرسال (في «سجل الإرسال») |

السرّ `whsec_…` يُرجع عند إنشاء النقطة بالواجهة البرمجية، ويُعرض لصاحب الصلاحية في الإعدادات، ويُدوَّر منها (القديم يتوقف فورًا). احسب التوقيع على البدن الخام قبل تحليله، وقارنه بمقارنة ثابتة الزمن، وارفض الطلب إن كان `t` أقدم من 5 دقائق.

```php
[$t, $v1] = sscanf($_SERVER['HTTP_LFEEN_SIGNATURE'], 't=%d,v1=%s');
$ok = abs(time() - $t) < 300 && hash_equals(hash_hmac('sha256', $t.'.'.file_get_contents('php://input'), $secret), $v1);
```

### الإرسال وإعادة المحاولة

- النجاح رد `2xx` خلال 10 ثوانٍ (لا تُتبع التحويلات). غير ذلك يُعاد بعد 1، ثم 5، ثم 30 دقيقة، ثم 2 و5 و10 و10 ساعات: 8 محاولات خلال نحو 28 ساعة.
- الفشل المتواصل 3 أيام يوقف النقطة (`disabled_reason: failing`) ويُنبَّه مالكو المتجر، وتُفعَّل من الإعدادات أو بـ `PATCH /webhooks/{id}` ‏`{"status": "enabled"}`.
- **سجل الإرسال** في الإعدادات (30 يومًا): كل محاولة بالبدن ورد الخادم ومدته، وإعادة الإرسال اليدوية (محاولة واحدة فورًا، حتى لنقطة موقوفة).

### إدارة النقاط والأحداث (`webhooks:read`، `webhooks:write`)

```
GET    /webhooks                 نقاط الاستقبال
POST   /webhooks                 {"url", "events": ["order.created"], "description"} → 201 ومعه secret (مرة واحدة)
GET    /webhooks/{id}
PATCH  /webhooks/{id}            url وevents وdescription وstatus (enabled | disabled)
DELETE /webhooks/{id}
GET    /events?type=order.created  الأحداث المسجلة (30 يومًا)، الأحدث أولًا
GET    /events/{id}
```

الأحداث تُسجَّل فقط حين تكون للمتجر نقطة فعّالة مشتركة فيها، فـ `/events` مرجع لاستدراك ما فات نظامك، لا بديل عن النقاط. الحد 10 نقاط لكل متجر.

## OAuth للتطبيقات الخارجية

المفتاح يناسب نظامك الخاص بمنشأتك. أما إن كنت تطوّر خدمة يربطها تجار كثيرون بمتاجرهم، فسجّل **تطبيقًا** واطلب موافقة كل تاجر بـ OAuth 2.0 (‏`authorization_code` مع PKCE)، فيصل التطبيق إلى بيانات منشأته بالنطاقات التي وافق عليها فقط.

1. سجّل التطبيق من **الإعدادات ← الواجهة البرمجية ← التطبيقات ← + تطبيق**: الاسم والوصف والموقع (تظهر للتاجر)، وروابط الرجوع (https، أو `http://localhost` للتجربة، وتُطابق حرفيًا)، وأقصى النطاقات. يظهر `client_id` (‏`lf_app_…`) والسر (‏`lf_sec_…`) مرة واحدة.
2. وجّه التاجر إلى صفحة الموافقة:

```
GET /oauth/apps/authorize?client_id=lf_app_…&redirect_uri=https://app.example.com/callback
    &response_type=code&scope=products:read orders:write&state=<عشوائي>
    &code_challenge=<BASE64URL(SHA256(verifier))>&code_challenge_method=S256
```

يسجّل التاجر دخوله (لمن له صلاحية الإعدادات)، ويرى اسم التطبيق ونطاقاته، فيوافق أو يرفض. `scope` ضمن نطاقات التطبيق (بدونه كلها)، ونطاق خارجها يعود بـ `error=invalid_scope`، والرفض بـ `error=access_denied`، ومعهما `state`.

3. يعود التاجر إلى رابطك ومعه `code` صالح 10 دقائق لمرة واحدة. استبدله من خادمك (السر بـ HTTP Basic أو في البدن):

```
POST /oauth/apps/token
grant_type=authorization_code&code=…&redirect_uri=…&code_verifier=…&client_id=lf_app_…&client_secret=lf_sec_…
```

```json
{ "access_token": "lf_oat_…", "token_type": "Bearer", "expires_in": 3600, "refresh_token": "lf_ort_…",
  "scope": "products:read orders:read orders:write", "account": { "id": "…", "name": "…" } }
```

4. أرسل `access_token` في `Authorization: Bearer` كالمفتاح تمامًا (النطاقات والحدود وسجل الطلبات وIdempotency-Key نفسها)، و`/me` يعيد `key.auth = "oauth"` و`key.app`. احفظ الرموز لكل `account.id`.
5. جدّد قبل انتهاء الساعة: `grant_type=refresh_token&refresh_token=lf_ort_…` مع السر. رمز التجديد صالح 90 يومًا ويُدوَّر في كل تجديد (القديم يتوقف).
6. ألغِ رمزًا من خادمك: `POST /oauth/apps/revoke` ‏`token=…` مع السر.

- أخطاء الرموز بصيغة OAuth: ‏`401 invalid_client` (التطبيق أو السر)، و`400 invalid_grant` (رمز تفويض أو تجديد غير صالح أو مستعمل أو ملغى)، و`400 unsupported_grant_type`.
- يلغي التاجر الربط من **التطبيقات ← التطبيقات المتصلة**، فتتوقف رموزه فورًا وتُحذف نقاط Webhooks التي أنشأها التطبيق. وتضييق نطاقات التطبيق يضيّق كل ربط قائم، وحذفه يلغي كل ربط. والموافقة الثانية من المنشأة نفسها تحدّث ربطها ولا تنشئ ربطًا آخر.
- حد الطلبات لكل ربط 300 في الدقيقة.

## سجل الطلبات

كل طلب بمفتاح صحيح يُسجَّل (الطريقة، والمسار، والحالة، والمدة، وعنوان IP، ورمز الخطأ، وIdempotency-Key) ويظهر في **الإعدادات ← الواجهة البرمجية ← سجل الطلبات** 90 يومًا، مع البحث برقم الطلب.

## بيئة التجربة

جرّب الربط قبل أن يمس بيانات منشأتك: من **الإعدادات ← الواجهة البرمجية ← بيئة التجربة** اختر نوعها (متجر تجزئة، أو مطعم، أو شركة شحن) فتُنشأ منشأة تجريبية مستقلة ببيانات جاهزة (أصناف بأرصدة، وعملاء، ومبيعات ووردية مفتوحة، أو أنواع شحن بقوائم أسعارها). ثم أنشئ **مفتاح تجربة** (`lf_test_…`) يعمل عليها وحدها.

- الرابط نفسه `/api/public/v1`، والمفتاح يحدد البيئة: `lf_test_` لمنشأة التجربة، و`lf_live_` لمنشأتك. و`/me` يعيد `key.mode`.
- لا يخرج من بيئة التجربة شيء إلى شخص حقيقي: لا رسائل نصية ولا واتساب ولا بريد، والدفع الإلكتروني فيها محاكاة.
- Webhooks تعمل فيها كالإنتاج: أضف نقطة استقبال بمفتاح التجربة (`POST /webhooks`).
- **إعادة الضبط** تحذف البيئة بكل بياناتها ومفاتيحها وتنشئ غيرها، وسجل الطلبات يجمع طلبات البيئتين.

## بوابة المطورين

- الدليل والمرجع ووحدة «جرّب الطلب» والأمثلة: `/developers`.
- ملف OpenAPI 3.1 يُولَّد من المسارات نفسها (الطريقة والنطاق وIdempotency-Key ومعاملات المسار): `/developers/openapi.json`، ويُستورد في Postman أو Insomnia أو مولّدات العملاء.
- كل إضافة تبقى داخل v1 دون كسر ما سبق: حقول جديدة في الردود، وموارد ونطاقات وأحداث جديدة. وتغيير يكسر التوافق يصدر في v2 مع بقاء v1.
