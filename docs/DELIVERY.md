# تطبيقات توصيل الأكل (TAS-3065)

طلبات هنقرستيشن وجاهز وكيتا ونينجا وغيرها تصل إلى نقطة البيع والمطبخ في شاشة واحدة (`/restaurant/delivery`) بدل جهاز لكل تطبيق.
الإعدادات في `/settings/delivery-apps` (صلاحية settings، وإضافة restaurant).

## البنية
- `delivery_channels`: حساب منصة في فرع (منصة واحدة لكل فرع). `connector` = `deliverect` أو `direct`، و`store_ref` = رقم المتجر لدى المنصة (في Deliverect: Channel Link ID)، و`credentials` مشفرة، و`webhook_token` في رابط الاستقبال، و`financial_account_id` حساب مستحقات المنصة (نوع `delivery`، تحت 1108 في الدليل المحاسبي).
- `delivery_item_links`: رمز الصنف لدى المنصة (PLU) ← صنف المنيو. بلا ربط يُطابَق الرمز مع SKU الصنف أو باركوده.
- `delivery_orders`: الطلب بحالاته `new ← accepted ← ready ← completed` (أو `rejected` / `cancelled`)، و`restaurant_orders.delivery_order_id` لطلب المطبخ.
- الكود: `app/Delivery` (`DeliveryApps` الخدمة، و`Connector` الواجهة، و`DeliverectConnector`، و`DirectConnector`).

## مسار الطلب
1. يصل `POST /api/hooks/delivery/{token}` موقّعًا، فيُربط بأصناف المنيو ويُسجَّل «جديدًا» (أو يُقبل تلقائيًا إن فُعّل ولا أصناف غير مربوطة).
2. القبول: طلب مطعم «توصيل» برقم المنصة وتذكرة مطبخ، ووقت الاستلام = الآن + مدة التحضير، ويصل المنصة.
3. «جاهز»: من الشاشة، أو تلقائيًا حين تجهز كل تذاكره في شاشة المطبخ.
4. «استلمه المندوب»: فاتورة مبسطة بأسعار المنصة، وخصم المطعم (لا خصم المنصة) موزعًا على السطور، ورسوم التوصيل إن كانت للمطعم، مدفوعة تحويلًا إلى حساب مستحقات المنصة.
5. التسوية من كشف المنصة: تحويل من حساب المستحقات إلى البنك بالمبلغ المستلم، والعمولة رسوم تحويل (مصروف).
- «نفد» في نقطة البيع أو المطبخ يوقف الصنف في كل منصات الفرع حتى نهاية اليوم، و«إيقاف مؤقت» يوقف الفرع (أو منصة) مدة محددة.
- خطأ المنصة عند إرسال الحالة يُسجَّل (`sync_error` و`last_error`) ولا يوقف العمل في الفرع.

## Deliverect
وثائق: developers.deliverect.com. التوقيع `x-server-authorization-hmac-sha256` = HMAC-SHA256 للجسم (hex) بسر الإنتاج، وفي بيئة الاختبار بقيمة channelLink.
المبالغ أعداد صحيحة بمنزلتين (`decimalDigits`)، والإلغاء طلب بالمعرّف نفسه و`status = 100`.
الصادر (OAuth client_credentials على `/oauth/token`): `POST /orderStatus/{orderId}` بالحالات 20 مقبول و70 جاهز و90 منتهٍ و110 ملغي، و`POST /updateStoreStatus/{locationId}` للإيقاف، و`POST /products/snoozeByPlus` لنفاد الأصناف.
بيانات الحساب: Client ID وSecret، وAccount ID، وLocation ID، وسر HMAC، وبيئة الاختبار.

## الربط المباشر (صيغة سبيل)
لمنصة أو وسيط يربط نقطة البيع بنفسه. كل رسالة في الاتجاهين JSON موقّع في الترويسة `X-Sabeel-Signature` = HMAC-SHA256 للجسم (hex) بسر الحساب (يظهر في الإعدادات).

الوارد إلى رابط الاستقبال:
```json
{"event": "order.created", "order": {
  "id": "nj-1", "number": "5521", "store_id": "N-55",
  "customer": {"name": "خالد", "phone": "+9665…"}, "address": "…", "notes": "…",
  "items": [{"id": "PLU-1", "name": "برجر", "quantity": 1, "price": 32, "notes": "بدون بصل"}],
  "discount": 0, "delivery_fee": 0, "total": 32, "paid": true,
  "pickup_at": "2026-12-05T13:30:00Z", "prep_minutes": 15}}
```
`price` سعر الوحدة شاملًا إضافاتها، و`discount` الخصم الذي يتحمله المطعم. والإلغاء: `{"event": "order.cancelled", "order": {"id": "nj-1"}}`.

الصادر إلى رابط المنصة (`callback_url`):
- `{"event": "order.status", "order_id": "nj-1", "status": "accepted|ready|completed|rejected|cancelled", "reason": "…", "prep_minutes": 15, "pickup_at": "…"}`
- `{"event": "store.pause", "store_id": "N-55", "paused": true, "until": "…"}`
- `{"event": "items.availability", "store_id": "N-55", "items": ["PLU-1"], "available": false, "until": "…"}`

الرد على الوارد: 200 `{"ok": true, "id": "…", "status": "new|accepted"}`، و401 للتوقيع الخاطئ، و404 لرابط غير معروف أو حساب موقوف.

## ما يلزم للتشغيل الحقيقي
- Deliverect: اشتراك المطعم، وربط حساباته في المنصات به، وبيانات الشريك (تُصدر بعد اعتماد التكامل).
- المباشر: حساب شريك لدى كل منصة (هنقرستيشن عبر بوابة Delivery Hero، وجاهز عبر integration@jahez.net، وكيتا عبر بوابة المطورين api-docs.mykeeta.com، ونينجا عبر فريق التكامل).
