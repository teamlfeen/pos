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

مرشحات القائمة: `category`، `search` (الاسم)، `sku`، `barcode`، `active` (true/false)، `updated_since` (تاريخ؛ للمزامنة التزايدية).

الكائن:

```json
{
  "id": "a1b2…", "object": "product", "sku": "P00042", "name": "قهوة مختصة", "name_en": "Specialty coffee",
  "description": null, "description_en": null, "type": "stock", "unit": "pcs",
  "price": "18.50", "cost": "9.00", "currency": "SAR", "category": "c9d8…", "parent": null, "has_variants": false,
  "barcodes": [ { "barcode": "6281000000017", "quantity": 1 }, { "barcode": "6281000000024", "quantity": 12 } ],
  "active": true, "sellable": true, "purchasable": true, "image_url": null,
  "created_at": "2026-12-11T09:30:00Z", "updated_at": "2026-12-11T09:30:00Z"
}
```

حقول الإنشاء والتعديل: `name` (إلزامي عند الإنشاء)، `name_en`، `description`، `description_en`، `sku` (يتولد إن لم يُرسل)، `type` (`stock` أو `service`، عند الإنشاء فقط)، `unit`، `price` (إلزامي عند الإنشاء)، `cost`، `category` (معرّف التصنيف أو null)، `barcodes` (مصفوفة نصوص أو `{barcode, quantity}` للكرتون، وتستبدل الباركودات كلها)، `active`، `sellable`، `purchasable`.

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

## سجل الطلبات

كل طلب بمفتاح صحيح يُسجَّل (الطريقة، والمسار، والحالة، والمدة، وعنوان IP، ورمز الخطأ، وIdempotency-Key) ويظهر في **الإعدادات ← الواجهة البرمجية ← سجل الطلبات** 90 يومًا، مع البحث برقم الطلب.

## القادم

الموارد التالية تُضاف إلى v1 دون كسر ما سبق: المخزون والمواقع، والعملاء والولاء والمحفظة، والفواتير والمدفوعات، والطلبات الإلكترونية، ثم Webhooks الصادرة الموقّعة، وموارد الأنشطة (الحجوزات، وأوامر العمل، والشحنات، والمطعم)، وOAuth للتطبيقات، وبوابة المطورين ببيئة التجربة (مفاتيح `lf_test_`).
