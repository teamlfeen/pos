# ربط المتاجر الإلكترونية (زد وسلة)

الصفحة: الإعدادات ← المبيعات ← «ربط زد وسلة» (`/settings/integrations`). صلاحية `settings`.

## ما يفعله الربط
- يصل كل طلب من المتجر إلى «طلبات المتجر» بأسعار المتجر، ويحجز الكمية من موقع المتجر المحلي فور وصوله.
- يتابع الربط الدفع والإلغاء. الطلب المدفوع يُفوتر تحويلًا إلى «حساب المستحقات».
- يربط الأصناف برمز الصنف (SKU): الصنف الذي لا يطابق رمزه يظهر في ملاحظة الطلب وفي آخر خطأ للربط.
- يرسل الأمر `integrations:sync-stock` كل 15 دقيقة الكمية المتوفرة (المخزون ناقص المحجوز) إلى المتجر. يلزم تشغيل `schedule:work` أو cron على الخادم.

## المتطلبات المشتركة
- عنوان عام للنظام بـ https، لأن المتجر يرسل الطلبات إلى `POST /api/hooks/{provider}/{token}`، ويعيد التاجر بعد الموافقة إلى `/settings/integrations/{provider}/callback`.
- أن يكون رمز الصنف (SKU) في المتجر مطابقًا لرمزه في النظام.

## زد
1. أنشئ تطبيقًا في partners.zid.sa.
2. ضع عنوان العودة: `https://<العنوان>/settings/integrations/zid/callback`.
3. أضف إلى `.env`:
   ```
   ZID_CLIENT_ID=
   ZID_CLIENT_SECRET=
   ```
4. اضغط «ربط مع زد» في الصفحة. يشترك النظام في `order.create` و`order.status.update`.

## سلة
1. أنشئ تطبيقًا في salla.partners، واختر **Custom Mode** في طريقة الربط.
2. ضع عنوان العودة: `https://<العنوان>/settings/integrations/salla/callback`.
3. فعّل الصلاحيات: الطلبات (قراءة)، والمنتجات (قراءة وكتابة)، والـ webhooks (قراءة وكتابة).
4. أضف إلى `.env`:
   ```
   SALLA_CLIENT_ID=
   SALLA_CLIENT_SECRET=
   SALLA_WEBHOOK_SECRET=   # اختياري: يُفحص به توقيع X-Salla-Signature
   ```
5. اضغط «ربط مع سلة». يشترك النظام في `order.created` و`order.status.updated` و`order.payment.updated` و`order.cancelled`.

ملاحظات سلة:
- التوكن صالح 14 يومًا ويُجدد قبل انتهائه بثلاثة أيام. refresh token يُستخدم مرة واحدة، والتجديد محمي بقفل.
- التحويل البنكي «بانتظار المراجعة» والدفع عند الاستلام يُعدّان غير مدفوعين حتى يتغير الطلب في سلة.

## التجربة
`tests/Feature/StoreIntegrationTest.php` (زد) و`tests/Feature/SallaIntegrationTest.php` (سلة) بـ `Http::fake`.
