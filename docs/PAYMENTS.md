# الدفع الإلكتروني والتجديد التلقائي (HyperPay)

يدفع صاحب المتجر الاشتراك والإضافات المدفوعة بمدى أو فيزا وماستركارد أو Apple Pay عبر واجهة **COPYandPAY** من HyperPay، ويمكنه حفظ البطاقة ليتجدد الاشتراك تلقائيًا. ويبقى التحويل البنكي بديلًا في كل الأحوال (يسجّله المشرف من `/admin`).

## المفاتيح (‎.env)

من TAS-2949 تُدخل المفاتيح من لوحة المنصة (`/admin/store-payments?tab=settings` ← قسم HyperPay): البيئة، والرمز، ومعرّف كل وسيلة ومعرّفا الخصم المتكرر، وسر الـ Webhook. تُحفظ في `platform_settings.hyperpay` (الرمز والسر مشفّران)، وكل حقل محفوظ يتقدّم على ‎.env، والحقل غير المحفوظ يُؤخذ من ‎.env (`App\Payments\HyperPaySettings::value`). زر «تحقق من المفاتيح» ينشئ صفحة دفع بريال لكل وسيلة دون خصم (`HyperPay::probe`).

| المفتاح | من أين | ملاحظات |
|---|---|---|
| `HYPERPAY_MODE` | — | `test` (‏eu-test.oppwa.com) أو `live` (‏eu-prod.oppwa.com). و`simulator` للتجربة المحلية بلا مفاتيح، ولا يعمل إلا في `APP_ENV=local`. |
| `HYPERPAY_TOKEN` | لوحة HyperPay ← Administration ← Account data ← Access Token | يُرسل في `Authorization: Bearer`. |
| `HYPERPAY_ENTITY_MADA` | Entity ID لمدى | الوسيلة بلا Entity لا تظهر للمالك. |
| `HYPERPAY_ENTITY_CARD` | Entity ID لفيزا وماستركارد | |
| `HYPERPAY_ENTITY_APPLEPAY` | Entity ID لـ Apple Pay | يحتاج توثيق النطاق لدى HyperPay/Apple (ملف domain association على `/.well-known/`). |
| `HYPERPAY_ENTITY_MADA_RECURRING`، `HYPERPAY_ENTITY_CARD_RECURRING` | اختياري | إن أعطتكم HyperPay Entity خاصًا بالخصم المتكرر (MIT)، وإلا يُستخدم Entity الوسيلة نفسها. |
| `HYPERPAY_WEBHOOK_SECRET` | لوحة HyperPay ← Webhooks (Secret for encryption، صيغة hex) | لفك تشفير الإشعارات. |
| `HYPERPAY_DISPLAY_NAME` | — | الاسم في نافذة Apple Pay. |

بعد تعديل ‎.env في الإنتاج: `php artisan config:cache`.

الدفع الإلكتروني يظهر للمالك حين يوجد التوكن وEntity واحد على الأقل، وإلا يظهر التحويل البنكي وحده.

## الـ Webhook

- الرابط: `https://<النطاق>/payments/hyperpay/webhook` (POST، بلا جلسة ولا CSRF).
- في لوحة HyperPay ← Webhooks: أضف الرابط، ونوع الإشعارات **Payments**، وانسخ الـ Secret إلى `HYPERPAY_WEBHOOK_SECRET`.
- الإشعار مشفّر (AES-256-GCM، الترويسات `X-Initialization-Vector` و`X-Authentication-Tag`). الإشعار الذي لا يتطابق وسمه يُرفض (400).
- فائدته: إن أغلق المالك الصفحة بعد الدفع وقبل العودة، أو بقيت النتيجة «قيد التأكيد»، يكتمل الدفع من الإشعار.

## المسار

1. صفحة «الاشتراك» (أو «الإضافات» للإضافة المدفوعة): يختار المالك المدة والوسيلة، و«احفظ البطاقة للتجديد التلقائي» (مفعّل افتراضيًا، ولا يتاح مع Apple Pay).
2. `POST /v1/checkouts` من الخادم (المبلغ والعملة والمرجع `merchantTransactionId`، وبيانات العميل والعنوان المطلوبة لـ 3DS2، و`createRegistration` مع `standingInstruction` من نوع CIT/INITIAL عند حفظ البطاقة).
3. صفحة الدفع `/settings/subscription/pay/{id}` تعرض نموذج HyperPay (`paymentWidgets.js` مع `integrity`). بيانات البطاقة لا تمر بخادمنا.
4. صفحة النتيجة `/settings/subscription/pay/{id}/result`: يسأل الخادم HyperPay عن النتيجة (`GET /v1/checkouts/{id}/payment`)، ويطابق المبلغ والعملة والمرجع، ثم ينفّذ مرة واحدة فقط: يمدد الاشتراك (ويسجّل دفعة في `subscription_payments` بطريقة card/mada/applepay، فيبدأ ضمان الاسترداد) أو يفعّل الإضافة، ويحفظ البطاقة (`payment_cards.registration_id` مشفّر).
5. سجل كل المحاولات في `online_payments`: للمالك في صفحة الاشتراك، وللمشرف في `/admin/payments` وصفحة كل متجر.

تصنيف رموز النتيجة حسب HyperPay: ناجح `000.000.*` و`000.100.1*` و`000.3*` و`000.6*` و`000.400.0x` (عدا 03) و`000.400.100`. معلّق `000.200.*` و`800.400.5*` و`100.400.500`. والباقي مرفوض.

## التجديد التلقائي

- الأمر `php artisan billing:renew` كل ساعة (المجدول يعمل بـ `schedule:run` في cron أو `schedule:work`).
- يخصم من البطاقة المحفوظة قبل نهاية الفترة بـ 24 ساعة (`HYPERPAY_RENEW_BEFORE_HOURS`): `POST /v1/registrations/{id}/payments` بـ `standingInstruction` من نوع MIT/REPEATED و`initialTransactionId`.
- عند الفشل: إعادة المحاولة بعد 24 ساعة ثلاث مرات (`hyperpay.retry_hours`)، وتنبيه المالك بالبريد وفي الجرس بعد كل فشل، ثم يتوقف وينبَّه المشرفون. والاشتراك يأخذ مهلة السداد المعتادة (`PLATFORM_GRACE_DAYS`).
- لا محاولة إن انتهت صلاحية البطاقة أو لم تعد المدة متاحة (يُنبَّه المالك فورًا).
- المالك يوقف التجديد أو يحذف البطاقة من صفحة «الاشتراك» (الحذف يُرسل `DELETE /v1/registrations/{id}`)، وإلغاء الاشتراك يوقف التجديد.
- الإضافات المدفوعة تتجدد بالطريقة نفسها، كلٌّ بمدتها.
- الأمر نفسه يتابع الدفعات التي بدأها المالك ولم تعد نتيجتها (بعد 30 دقيقة)، ويعلّم ما لم يُدفع خلال يوم «منتهيًا».

## الإضافات المدفوعة

- المشرف يحدد نموذج التسعير لكل إضافة من `/admin/addons` (‏`addon_prices.model`، TAS-2882):
  - `free` مجانية (الافتراضي): يفعّلها التاجر، ويُسجَّل التفعيل في `addon_subscriptions` بدورة `free`.
  - `once` شراء لمرة واحدة بسعر `price_once`: دورة `once` بلا `ends_at`، فلا تنتهي ولا تتجدد.
  - `recurring` اشتراك شهري و/أو سنوي (`price_monthly`/`price_yearly`): يتجدد من البطاقة المحفوظة (`billing:renew`)، ويُذكَّر المالك قبل نهايته بثلاثة أيام (`platform:remind`، ‏`AddonEnding`)، ويتوقف بعد مهلة السداد (`platform.grace_days`) إن لم يُدفع.
  - `trial_days` للمدفوعة: تجربة واحدة لكل منشأة (`POST /settings/addons/{key}/trial`، المالك فقط)، دورة `trial` حتى نهايتها بلا مهلة.
- الإضافة المدفوعة لا تعمل إلا بحق فعّال فيها (شراء أو اشتراك أو تجربة)، وتفعيلها أيام كانت مجانية لا يكفي إن صارت مدفوعة.
- السجل: `addon_events` (‏activated، deactivated، trial، purchased، subscribed، renewed، renew_failed، renew_stopped، reminded)، ويظهر للمالك في «الاشتراك» وللمشرف في صفحة المتجر. والفاتورة لكل دفعة مدفوعة: `/settings/subscription/invoices/{payment}` و`/admin/payments/{payment}/invoice` (تُفصَّل الضريبة 15% حين يُضبط `PLATFORM_COMPANY_VAT`).
- إيراد الإضافات حسب النوع (مرة واحدة، شهري، سنوي، والجديد مقابل التجديد) ولكل إضافة: `/admin/addons?tab=revenue&period=month|30|year|all` (‏`AddonLedger::revenue`).

## التجربة

- **بلا مفاتيح**: `HYPERPAY_MODE=simulator` (محلي فقط). بطاقات المحاكي: `4111111111111111` تنجح، و`4000000000000002` تُرفض، و`5105105105105100` تنجح ويُرفض تجديدها، و`4464040000000007` تنجح باسم مدى.
- **بيئة اختبار HyperPay**: `HYPERPAY_MODE=test` مع مفاتيح الاختبار. يُرسل `testMode=INTERNAL` لكل الوسائل (محاكي 3DS لدى HyperPay كما في إقامتك؛ EXTERNAL يوجّه إلى MIGS المتوقف) و`customParameters[3DS2_enrolled]=true` للبطاقات. وبطاقات الاختبار من صفحة Test cards في وثائق HyperPay أو من مدير الحساب لديهم.
- لتجربة التجديد دون انتظار شهر: عدّل `ends_at` للاشتراك إلى الغد ثم شغّل `php artisan billing:renew`.
- الاختبارات: `tests/Feature/OnlinePaymentTest.php` و`tests/Feature/AddonPricingTest.php` (‏Http::fake لردود HyperPay).

## قبل الإنتاج

1. مفاتيح الإنتاج و`HYPERPAY_MODE=live`.
2. الـ Webhook على رابط الإنتاج.
3. Apple Pay: توثيق النطاق.
4. cron للمجدول: `* * * * * php /path/artisan schedule:run`.
5. البريد (SMTP) لتصل تنبيهات التجديد.

## الدفع في المتجر الإلكتروني (TAS-2771)
- الطرق: «البطاقات البنكية» (HyperPay: مدى، فيزا وماستركارد، Apple Pay، ولا يظهر اسم المزود للعميل)، وتابي (4 دفعات)، وتمارا (3 دفعات). تتيحها إضافتا المتجر `store_online_payment` و`store_bnpl`، ويضبطها المالك من «إضافات المتجر ← الدفع الإلكتروني».
- لكل طريقة وضع: **حساب المنصة** (مفاتيح HyperPay من ‎.env، ومفاتيح تابي وتمارا من `/admin/store-payments`)، أو **حساب المتجر الخاص** (مفاتيحه مشفّرة في `online_stores.payment_settings`، وإشعار HyperPay الخاص على `/payments/hyperpay/webhook/{store}`).
- الطلب المدفوع إلكترونيًا يبدأ بحالة `pending_payment` ولا يظهر للتاجر، ثم يصير `new` بعد التحقق من الخادم (الرجوع أو الإشعار؛ تابي وتمارا: سؤال المزود ثم الاعتماد والتحصيل). إن لم يُدفع خلال 40 دقيقة يصير `unpaid` (أمر `store-payments:reconcile` كل 5 دقائق). الإلغاء يسترد المبلغ آليًا.
- إشعارات مزودي التقسيط: `/payments/<المزود>/notify` (تابي، وتمارا، وMISpay، وNEO؛ تحدد الدفعة فقط، والحالة تُسأل من المزود).
- تمارا حسب قائمة الفحص الرسمية (TAS-3070، نسخة الوثائق في notes/ref/tamara بمجلد العمل):
  - فحص الأهلية `POST /pre-checkout/v1/eligibility` بجوال العميل والمبلغ (`Tamara::eligible`، مهلة 800ms، والنتيجة تُحفظ 10 دقائق، وعند الفشل أو بلا جوال تظهر). غير المؤهل يرى تمارا معطّلة بسببها في صفحة الدفع ورابط الفاتورة وإتمام الطلب (`bnpl_off` في رد `quote`)، والخادم يرفض بدءها (`StorePayments::unavailable`).
  - الجلسة: البند بسعره قبل العرض وخصمه وإجماليه، والتوصيل `shipping_amount`، و`discount` باسم العرض، و`risk_assessment` من طلبات العميل المدفوعة في المنشأة، و`platform` و`is_mobile` و`additional_data`. لا رابط إشعار في الجلسة.
  - الإشعارات تُسجَّل `POST /webhooks` بالأحداث السبعة عند «فحص المفاتيح» (المنصة ولكل متجر بحسابه)، ورقمها `webhook_id` في الإعداد. إشعار المنصة يُرفض بلا `tamaraToken` موقّع بمفتاح الإشعارات متى حُفظ.
  - `approved` → `authorise`، و`authorised` مدفوع ويُحصَّل فورًا (`/payments/capture`). المبلغ المختلف لا يُعتمد، والمعتمد آليًا يُلغى (`/orders/{id}/cancel`). الرجوع الناجح قبل معرفة الحكم «قيد التأكيد».
  - الاسترداد عبر تمارا فقط `POST /payments/simplified-refund/{id}` برقم `merchant_refund_id`، ويُسجَّل ما تقوله تمارا إنه استُرد (`syncRefund`)، فاسترداد بوابة الشركاء يصل بإشعار `order_refunded` ويُسجَّل فرقه مرة واحدة.
  - الودجت `tamara-summary` (صفحة المنتج وخيار تمارا في إتمام الطلب) بالمفتاح العام (`public_key` للمنصة أو المتجر) وسكربت بيئته وبلغة الموقع.
- تابي حسب قائمة الفحص الرسمية (TAS-3071، واختُبرت حيًا على بيئة التجربة، وطوبقت مع docs.tabby.ai):
  - النطاق: `api.tabby.sa` و`checkout.tabby.sa` (نطاق السعودية؛ التوثيق يشترط نطاق بلد التاجر لكل طلب).
  - اسم الطريقة المعتمد: «ادفع لاحقًا مع تابي» / «Pay later with Tabby» في إتمام الطلب وصفحة الدفع.
  - الرفض عند إنشاء الجلسة (`status=rejected`) نتيجة عادية لا خطأ: `GatewayException` برمز `REJECTED` لا يُبلَّغ، ويرى العميل رسالة تابي (`METHOD_DISABLED`).
  - فحص ما قبل الدفع: جلسة `POST /api/v2/checkout` بالمبلغ والجوال (`Tabby::rejection`، مهلة 3 ثوانٍ، ويُحفظ رمز السبب 10 دقائق لكل جوال ومبلغ). `status=rejected` يعطّل تابي برسالتها الرسمية حسب `rejection_reason` (not_available، order_amount_too_high، order_amount_too_low). بلا جوال أو عند الفشل تظهر تابي.
  - الجلسة: البنود والشحن `shipping_amount`، و`buyer_history` (تاريخ التسجيل وعدد الطلبات المدفوعة)، و`order_history` (آخر 10 طلبات للجوال بحالاتها new/processing/complete/refunded/canceled)، و`meta` (رقم الطلب والعميل)، و`lang` بلغة الموقع.
  - `AUTHORIZED` بمبلغ الدفعة يُحصَّل كاملًا `POST /payments/{id}/captures` برقم مرجعي `<ref>-C` (لا يتكرر بين الرجوع والإشعار)، والمبلغ المختلف يُغلق `POST /payments/{id}/close` بلا تحصيل. `CLOSED` بلا تحصيل = ملغاة لا مدفوعة.
  - الإلغاء من صفحة تابي: `Tabby::CANCELLED`، والرفض: `Tabby::REJECTIONS` (نصوص تابي المعتمدة حرفيًا).
  - الاسترداد الكلي والجزئي `POST /payments/{id}/refunds` برقم `<ref>-R<المسترد حتى الآن بالهللة>-<المبلغ بالهللة>` (من الطلب لا الوقت، فإعادة المحاولة لا تكرر الاسترداد)، ويُسجَّل ما تقول تابي إنه استُرد، وإشعار فيه `refunds` يسجّل فرق ما استُرد من لوحة تابي مرة واحدة.
  - الإشعارات: «فحص المفاتيح» يسجّل `/payments/tabby/notify` لحساب المنصة (بلا سر، والحالة تُسأل من تابي)، و`/payments/tabby/notify/{store}` بسر `X-Webhook-Secret` للحساب الخاص.
  - الودجت: `TabbyPromo` في صفحة المنتج والسلة (`source=cart` تحت الإجمالي ويتحدث مع السلة) و`TabbyCard` في خيار تابي بإتمام الطلب، بالمفتاح العام ورمز التاجر (`public_key` للمنصة أو المتجر) ولغة الموقع. بلا مفتاح عام لا ودجت.
  - أرقام التجربة: ‎+966500000001 (otp.success@tabby.ai) ينجح، و‎+966500000002 يُرفض، ورمز OTP ‏8888. سكربت الاختبار الحي: notes/scripts/tabby-live.php بمجلد العمل.
- الدفاتر: الفاتورة تُسجّل الدفعة «تحويل» إلى حساب `store_wallet` (محفظة مدفوعات المتجر الإلكتروني) لوضع المنصة، أو `store_card`/`store_tabby`/`store_tamara` للحساب الخاص.
- المحفظة (وضع المنصة): `store_wallet_entries` (دفعة، ورسوم، واسترداد) معلّقة حتى يكتمل الطلب ثم مدة الحجز، و`store_payouts` تُنشأ في يوم التسوية (`store-payouts:prepare` يوميًا 06:00، ويعمل في اليوم المحدد) لمن حدد حساب الاستلام. تنفيذها من `/admin/store-payments` برقم الحوالة يسجّل سند تحويل من `store_wallet` إلى بنك المنشأة والرسوم مصروفًا. موعد إتاحة كل دفعة في القسم التالي.

### MISpay وNEO (TAS-3613)
- مزود التقسيط = كلاس في `app/Payments` يرث `Bnpl`، وسطر في `Bnpl::PROVIDERS` و`NAMES` و`StorePayments::METHODS`. كل ما يعرض الطرق أو يسترد أو يوقف يقرأ القائمة من `Bnpl::keys()`، وأوصاف المزود في كلاسه: `fields` و`secrets` و`plain` (حقول الحساب)، و`notified` (ما يعرّف الدفعة في الإشعار)، و`refundNotice`، و`platformAuthentic`، و`ownWebhookSecret` و`hookUrl`.
- `Bnpl::OFF_BY_DEFAULT` (MISpay وNEO): موقوفان بحساب المنصة حتى تشغّلهما المنصة من `/admin/store-payments`، ولا يظهران للتاجر قبلها (`StorePayments::listed`) إلا لمتجر ربط حسابه الخاص. عدد الدفعات لا يُذكر للعميل إلا لمن أعلنه رسميًا (`Bnpl::INSTALMENTS`: تابي 4، وتمارا 3).
- **MISpay** (ترخيص ساما للتقسيط، الوثائق doc.mispay.co، ونسخة منها في notes/ref/mispay): `GET /token` بـ `x-app-id` و`x-app-secret` يعطي رمزًا مشفّرًا AES-256-GCM (base64 لـ salt16 + nonce12 + النص + tag16، والمفتاح PBKDF2-SHA256 بـ 40000 دورة من السر، كما في حزمتها الرسمية) فيه JWT صالح 8 ساعات ويُحفظ 7. ثم `POST /start-checkout` (‏version `v1.2`، والمبالغ نصوص، و`callbackUri` = رابط الرجوع) → `result.url` و`result.trackId` (= `gateway_id`)، والحكم من `GET /track-checkout/{trackId}` (success = مدفوع نهائيًا بلا تحصيل). الاسترداد `POST /refund` برقم الشراء `checkoutId` من التتبع. الإشعار يُسجَّل لدى فريق MISpay يدويًا مع عنوان IP لخادمنا، ويُقبل من عناوينها المعلنة (`Mispay::WEBHOOK_IPS`) بمعرّف التطبيق نفسه، ويعرّف الدفعة بـ `orderId` (= `merchant_reference`). الإنتاج `api.mispay.co/v1/api`، والتجربة `api-sandbox.mispay.dev/v1/api`.
- **NEO** (البنك الأهلي، بوابة تجاره merchant-bnpl.neo.sa مبنية على Spotii، والوثائق docs.spotii.me، ونسخة منها في notes/ref/neo): `POST /auth/api/v1.0/merchant/authentication/` بالمفتاحين → رمز 5 دقائق (يُحفظ 4)، ثم `POST /api/v1.0/checkouts/` بمرجعنا (`reference` = `gateway_id`) → `checkout_url`. الطلب لا يوجد قبل الاعتماد (404 = قيد الانتظار)، و`OPENED` يُحصَّل فورًا `POST /orders/{reference}/capture/`، و`COMPLETED` مدفوع. الاسترداد `POST /orders/{reference}/refund/`، و`total_refund` للمطابقة. لا توقيع على الإشعارات: حساب المتجر الخاص يحمل سرّه في رابط الإشعار (`?key=`). الإنتاج `api-bnpl.neo.sa`، والتجربة `api.sandbox.spotii.me` (للتأكد من NEO عند التسجيل).
- المحاكي يرد على مسارات الاثنين بالشكل نفسه (`/v1/api/*` و`/api/v1.0/*`)، وأرقام جلساته `sim-mispay-…` و`sim-neo-…`. ورابط نقطة البيع يعرضهما طريقتين عاديتين في صفحة الرابط (لا رسالة من المزود كتابي وتمارا، `PosPayLinks::DIRECT`). ووصول مبالغهما بحساب المنصة بعد `settle_days_<المزود>` (7 افتراضيًا)، لأن كشوف التسوية المستوردة لتابي وتمارا فقط.

### نموذجا تابي وتمارا (TAS-3089)
| | مفاتيح التاجر (`mode=own`) | مفاتيح المنصة (`mode=platform`) |
|---|---|---|
| المفاتيح | في `online_stores.payment_settings` (مشفّرة)، ويفحصها «فحص المفاتيح» | في `/admin/store-payments` ← الإعداد |
| الإشعارات | `/payments/<المزود>/notify/{store}` بسر المتجر (تابي `X-Webhook-Secret`، وتمارا `tamaraToken` بمفتاح إشعاراته) | `/payments/<المزود>/notify` بحساب المنصة |
| وصول المال | من المزود إلى حساب التاجر مباشرة، بتسويته وعمولته في عقده | إلى حساب المنصة، ثم إلى التاجر في دورة التسوية |
| عمولة المنصة | لا شيء (`fee = 0`) | `tabby_fee_percent` / `tamara_fee_percent` (الفارغة = `bnpl_fee_percent`) |
| المحفظة | لا حركة | دفعة ورسوم، ثم استرداد ورد رسوم بنسبته |
| حساب الفاتورة في دفاتر التاجر | `store_tabby` / `store_tamara` (نوع bnpl: مستحق على المزود حتى يحوّله) | `store_wallet` (مستحق على المنصة حتى تسوّيه) |
| اعتماد المتجر من المنصة | لا يشترط | يشترط (TAS-2774) |

- **موعد الإتاحة (وضع المنصة)** = الأبعد من: اكتمال الطلب + `hold_days` (رابط نقطة البيع: الدفع نفسه + `hold_days`)، ووصول المبلغ من المزود. الوصول لتابي وتمارا = استيراد كشف تسويتهما الذي فيه الدفعة متى كان `await_tabby`/`await_tamara` مفعّلًا (الافتراضي)، وإلا التحصيل + `settle_days_tabby` (9) أو `settle_days_tamara` (7). وللبطاقات التحصيل + `settle_days_card` (2). الحساب في `StorePayments::availableAt`، ويُكتب في الحركات المعلّقة بـ `refreshAvailability` عند اكتمال الطلب وعند استيراد الكشف.
- **الاسترداد**: الكامل يفتح الدفعة ورسومها مع عكسها فيصير أثرها صفرًا فورًا. والجزئي قبل الإتاحة يبقى معها حتى تُتاح (فلا يُفتح باقي المبلغ قبل وصوله من المزود)، وبعد الإتاحة أو التسوية يُخصم فورًا. والعمولة تُرد بنسبة المسترد.
- **كشوف تسوية المزود** (`App\Payments\ProviderSettlements`، جدول `provider_settlements`، لوحة المنصة ← «تسويات تابي وتمارا»): يرفع المشرف كشف تابي (xlsx من لوحة تابي ← Money ← Download report) أو كشف تمارا (xlsx أو CSV). صف العناوين يُكتشف بالاسم (Payment ID أو Order ID، وOrder Number أو Order Reference ID، وType، وOrder Amount، وTotal Deduction، وTransferred amount)، ورقم الكشف من «Statement #» وإلا اسم الملف، والكشف لا يُستورد مرتين. كل سطر بيع يطابق دفعة منصة بمعرّف المزود (`gateway_id`) ثم برقمنا المرجعي (`merchant_reference`)، فيُكتب `provider_settled_at` و`provider_settlement_id` و`provider_fee` (خصم المزود الفعلي لمقارنته بعمولتنا). أسطر الملخص (رسوم التحويل) تدخل في الصافي، وغير المطابق يظهر تحت الكشف للمراجعة. وأعلى التبويب المعلّق بانتظار كل مزود وأقدمه.
- التاجر يرى في محفظته سبب التعليق: «حتى يكتمل الطلب» أو «حتى يصل المبلغ من تابي/تمارا» (`StoreWalletEntry::waitingFor`).
- مرجع تابي: تحوّل كل اثنين ما حُصّل ناقص العمولة والمردود، ويصل خلال يومي عمل (docs.tabby.ai ← Payouts and Settlements). وتمارا: التحصيل تأكيد بإضافة المبلغ إلى التسوية التالية.
- التجربة بلا مفاتيح: `HYPERPAY_MODE=simulator`، وتابي وتمارا بلا مفاتيح في local/testing تعمل بمحاكٍ (`/o/sim/{id}`: موافقة أو رفض).

## رابط الدفع من نقطة البيع (TAS-3003)
- في نافذة الدفع طريقة «رابط دفع» تظهر إن كان في المنشأة متجر فيه طريقة دفع إلكتروني جاهزة (`PosPayLinks::store`: متجر فرع الصندوق أولًا). يختار الكاشير الطرق المسموحة للعميل (مدى، فيزا وماستركارد، Apple Pay، تابي، تمارا من المفعّل) ويكتب جواله (يُملأ من العميل المختار).
- الدفعة `{method: 'link'}` مع `pay_link: {methods, phone}` في `POST /pos/sales`. يحوّلها `PosController::payLink` إلى بيع على حساب العميل (`credit` بعلامة `link`) لا يخضع لحد الائتمان ولا لإخفاء «على الحساب»، ومبلغها هو المتبقي بعد الدفعات الأخرى (`SaleService::normalizePayments`). بلا عميل مختار يُستعمل العميل الموجود بالجوال أو يُنشأ.
- بعد الإصدار، في المعاملة نفسها، `pay_requests` بـ `invoice_id` و`methods` و`phone` و`amount` (صلاحيته من إعداد LFEEN Pay للمتجر). الرد فيه `pay_link` (الرابط ونص الرسالة وروابط واتساب وSMS)، وصفحة الفاتورة تعرض حالته.
- العميل يفتح `/lp/{token}` (`InvoicePayController`): الفاتورة والمتبقي والطرق المختارة فقط. البطاقة في الصفحة نفسها (`lp/{token}/card/{payment}` ثم `result`)، وتابي وتمارا يرجعان إلى `lp/{token}/back/{payment}/{outcome}`.
- الدفعة `online_payments` بـ `purpose = store_order` و`invoice_id` (بلا طلب)، فتظهر في محفظة المتجر وقوائم المنصة. عند تأكيدها (`StorePayments::applyInvoice`) سند قبض (`PartyVoucherService`، القناة `link`) على الفاتورة في حساب مدفوعات المتجر (`StorePayments::account`)، وحركتا المحفظة متاحتان بعد مدة الحجز. إن سُددت الفاتورة بطريقة أخرى قبل التأكيد تُسترد الدفعة.
- حسابات المنصة (`StorePayments::SYSTEM_ACCOUNTS`) لا تظهر في طرق الدفع ولا في حسابات سحب الدرج في نقطة البيع.

## بوابة دفع لفين — Lfeen Payments API v1 (TAS-2851)
لفين تبني بوابتها (TAS-3023 لديهم، العقد rev 3) وتستقبل الدفع على pay.lfeen.com وpay-test.lfeen.com. نبني عندنا على المحاكي حتى يُفتح الـ Sandbox.

**المسارات النهائية (TAS-3040)**: الدفع `payment_intents` (لا payments)، والاسترداد بـ `payment_intent`، والصلاحيات بالنقطة (merchants.read/write، payments.read/write، refunds.write، webhooks.write، events.read، reports.read، customers.write). جذر الـ API لبيئتي test وlive من `LFEEN_PAY_BASE_URL` (بديل مركزي)، وإلا `LFEEN_PAY_TEST_URL`/`LFEEN_PAY_LIVE_URL`، والمحفوظ من اللوحة يتقدّم عليهما. «اختبار الاتصال» في الإنتاج ينبّه إذا كان العميل livemode=false، وكذلك السجل عند وصول حدث تجريبي في بيئة live.

**المرحلة 1 (منفّذة): الاتصال والمصادقة** — `app/Payments/LfeenPayments/`
- `Settings`: الإعداد في `platform_settings.lfeen_payments` (البيئة mock|test|live، وbase_url، وclient_id، وclient_secret، وscope) من لوحة المنصة ← مدفوعات المتاجر ← الإعدادات ← «بوابة دفع لفين»، بلا نشر. السر مشفّر بـ AES-256-GCM بمفتاح مستقل (`LFEEN_PAY_KEY`، وإلا يُشتق من APP_KEY بـ HKDF)، بالبادئة `lp1:`، ولا يُعرض بعد الحفظ إلا بصمته (أول 8 حروف من SHA-256). معرّف العميل `cli_test_…` للتجربة والمحاكي و`cli_live_…` للإنتاج.
- `Client`: التوكن `POST oauth/token` (‏client_credentials وscope إن ضُبط) في الكاش، ويُجدَّد قبل انتهائه بدقيقتين، وقفل يمنع طلبين معًا. عند 401 بـ code ‏`invalid_token` يُطلب توكن جديد مرة واحدة ويُعاد النداء. كل طلب يرسل `Request-Id`، ويُسجَّل ما يعيده الخادم في `lfeen_payment_calls` (الطريقة، والمسار، والحالة، وcode، والمدة؛ بلا أجسام ولا أسرار، ويُحذف بعد 90 يومًا). الخطأ `LfeenPaymentsException` بـ status وerrorCode وrequestId وretryAfter وparam. طلبات القراءة تُعاد تلقائيًا مرة عند 429/503 إن كانت Retry-After ≤ 3 ثوانٍ، وإلا يصل الخطأ للمستدعي. الكتابة (POST) ترسل `Idempotency-Key`.
- `Mock`: معالج Guzzle داخل التطبيق بعقد لفين نفسه، بلا اتصال بالشبكة (بيانات دخوله `config('lfeenpay.mock')`). يدعم oauth/token وGET client وأخطاء invalid_client وinvalid_token وrate_limited.
- «اختبار الاتصال» في اللوحة: توكن جديد ثم `GET client`، ويعرض الاسم والصلاحيات وRequest-Id، وتحته آخر 8 نداءات.

**المرحلة 2 (منفّذة): المنشآت** — `Merchants` و`MockMerchants` وجدول `lfeen_pay_merchants` (سجل لكل منشأة في كل بيئة)
- التسجيل من لوحة المنصة ← المتجر ← «بوابة دفع لفين» (`admin.stores.lfeen.*`): `POST merchants` من بيانات المنشأة الموثقة: legal_name (صاحب حساب التسوية)، وdisplay_name ‏ar/en، وlogo_url (https فقط)، وcr_number أو freelance_number، وvat_number (15 رقمًا يبدأ وينتهي بـ 3)، والآيبان من حساب التسوية المعتمد، وcontact للمالك، وmetadata.establishment. المرجع ثابت `sabeel_est_<public_id>`. يشترط: إعداد العميل، والرقم الموحد أو وثيقة العمل الحر، وحساب تسوية معتمد، وبريد المالك.
- `Idempotency-Key` ثابت لنفس البيانات (إعادة الطلب تعيد الرد نفسه)، و409 `merchant_already_exists` يُربط بـ `existing_id` بدل منشأة ثانية.
- المزامنة: `PATCH` بالحقول المتغيرة فقط (بصمة كل حقل في `sent`، ولا يُحفظ الآيبان عندنا إلا آخر 4)، ثم تُحفظ الحالة (pending_review/active/restricted/suspended) والقدرات (card/mada/apple_pay) والحدود بالهللات وrequirements. اعتماد آيبان جديد في «حسابات التسوية» يرسله تلقائيًا (`syncQuietly`) فتعود المنشأة للمراجعة ويُطلب خطاب آيبان جديد.
- المستندات `POST merchants/{id}/documents` (multipart: type وfile؛ PDF/JPG/PNG حتى 10MB يُفحص من محتوى الملف): السجل التجاري (ملف طلب التوثيق) وخطاب الآيبان (شهادة حساب التسوية) يُرفعان تلقائيًا، والشهادة الضريبية وهوية المفوض يرفعها المشرف أو المالك من قسم حساب التسوية (`payout-account.lfeen-document`). الملف المرفوض نفسه لا يُعاد رفعه.
- نطاقات الرجوع: نطاقات المنشأة الموثقة (الأساسي والمتجر) تُسجَّل تلقائيًا وتعمل فورًا (النطاقات المحجوزة ونطاقات لفين مرفوضة)، ونطاقات المنصة `POST return_domains` من إعدادات بوابة لفين وتنتظر تفعيلهم.
- المحاكي: الحالة في الكاش، والتحقق كالعقد (422 parameter_invalid مع param، و409، و404 resource_missing لعميل آخر، والترقيم بـ limit وstarting_after). وفي وضع mock تظهر أزرار «قرار مراجعي لفين» (قبول وتفعيل، رفض المستندات، تقييد، إيقاف).
- مفتوح مع لفين: أسماء الحقول النهائية في العقد (freelance_number، وrequirements.documents_due/documents_required، وlimits.link.per_transaction، وreturn_domain_already_exists) — الربط كله في `Merchants::payload/absorb` و`MockMerchants::present`.

**المرحلة 3 (منفّذة): الدفع** — `Payments` و`MockPayments` و`LfeenPaymentController`، والعمود `online_payments.gateway` (= lfeen)
- `capabilities` في رد التاجر نصوص `{"card":"active","mada":"active","apple_pay":"active"}` (TAS-3093)، و`LfeenPayMerchant::capabilityStatus()` يقرؤها والشكل القديم `{status}`. بدونها لا يمر أي دفع عبر لفين (`routes()` = false).
- `requirements` في رد التاجر قائمة مسطحة (TAS-3093) مثل `["document.commercial_registration", "document.iban_letter", "document.vat_certificate"]`، و`LfeenPayMerchant::documentsDue()` يقرؤها (والشكل القديم `documents_due` أيضًا)، فيُرفع السجل وخطاب الآيبان تلقائيًا بعد التسجيل.
- تفاصيل البطاقة بعد الدفع في `payment_method_details` ‏{type, brand (VISA/MASTER/MADA بأحرف كبيرة), last4, wallet, authorization_code, transaction_id}، والرجوع إلى return_url بـ `?payment_intent=pi_…`. والاسترداد `reason` قيمة من أربع: requested_by_customer أو duplicate أو fraudulent أو other (`Payments::REFUND_REASONS`؛ الدفعة المتأخرة = duplicate، والإلغاء = other)، ونص السبب يبقى في `lfeen_pay_refunds.reason`. الحالة تبقى succeeded بعد الاسترداد، والمسترد في `amount_refunded`.
- جُرّبت حيًا على pay-test (05/12، مطعم الديرة): نجاح فيزا 4440000009900010 وماستركارد 5123450000000008 (3DS بزر Submit داخل إطار في صفحة لفين)، واسترداد جزئي ثم الباقي، وكامل، ورفض الزائد `amount_exceeds_refundable`. البطاقة 5204730000002514 نجحت على البيئة التجريبية رغم أنها بطاقة رفض (أُبلغت لفين).
- `POST payment_intents` (العقد الحي، TAS-3092): `merchant_reference` (لا reference، حتى 64 حرفًا) و`channel` إلزامي (`online` للمتجر والاشتراك، و`link` لرابط الدفع من نقطة البيع، و`pos` للدفع الحضوري)، و`return_url`/`cancel_url` بـ https على نطاق رجوع مفعّل للمنصة أو للتاجر (`return_url_not_allowed`). نطاقا المنصة pos.lfeen.com وstore.lfeen.com يُسجَّلان بـ `POST return_domains` ويفعّلهما لفين (pending_review ثم active).
- التشغيل: مفتاح «تحصيل مدفوعات المتاجر عبر بوابة لفين» في إعدادات البوابة (`platform_settings.lfeen_payments.route`، موقوف افتراضيًا)، ومعه سر توقيع الإشعارات (`webhook_secret`، مشفّر كالسر). `Settings::routing()` لا يوجّه الدفع إلى المحاكي في بيئة الإنتاج أبدًا.
- متى تمر الدفعة عبر لفين (`StorePayments::viaLfeen`): حساب المنصة (لا الحساب الخاص بمفاتيح المتجر)، والمفتاح مفعّل، والإعداد مكتمل، ومنشأة المتجر `active` في البيئة الحالية وقدرة الطريقة `active` (card / mada / apple_pay). ما لا يحقق ذلك يبقى على HyperPay كما كان. **بوابة لفين للبطاقات وApple Pay فقط** (TAS-3089، تأكيد ميادة): تابي وتمارا بربط مباشر دائمًا (`Payments::METHODS` بلا tabby وtamara) ولو فعّلت لفين قدرتهما للمنشأة. `cardBrands` و`ready` تقرأ من لفين، فتظهر الطرق ولو بلا مفاتيح HyperPay.
- الإنشاء: `POST payment_intents` {merchant، amount بالهللة، currency، method، reference = merchant_reference، description، return_url، cancel_url، customer، expires_in، metadata} بـ `Idempotency-Key` = `op_<public_id>`، فيُحفظ `gateway_id` = pi_… و`redirect_url` = checkout_url. طريقة card تقبل مدى أيضًا (العلامة تُعرف في صفحة لفين).
- صفحة الدفع: «بطاقة بنكية» تبقى خيارًا واحدًا بلا حقول بطاقة (`hosted`)، والدافع يُحوَّل إلى checkout_url. الرجوع `/lfp/{payment}/return` (‏cancel=1 عند الإلغاء) يسأل لفين؛ processing ← صفحة «جارٍ التأكيد» تستطلع `/lfp/{payment}/status` كل ثانيتين ثم صفحة النتيجة المعتادة (store.pay.result أو store.lfeen.result). الطلب والفاتورة لا يصدران إلا بعد succeeded، وأي مبلغ أو عملة أو مرجع لا يطابق = مرفوضة.
- الحالات: succeeded → paid، processing → pending، failed/canceled → failed، expired → expired، requires_action → initiated. التفاصيل في حقول الدفعة نفسها: brand (VISA/MASTER/MADA/APPLEPAY كما من HyperPay)، last4، approval_code (authorization_code)، result_code/result_message (failure_code/message) — فتظهر في الفاتورة والطباعة كما كانت: الطريقة، والعلامة، وآخر الأرقام، والمرجع، ورقم العملية، والموافقة. رسائل الرفض للدافع في `StorePayments::failure`.
- الإشعار `POST /payments/lfeen/webhook` بتوقيع `Lfeen-Signature: t=<unix>,v1=<HMAC-SHA256("t.body")>` خلال 300 ثانية (يُقبل أكثر من v1، والسر السابق حتى previous_secret_expires_at بعد التبديل). كل حدث يُعالج مرة واحدة بمعرّفه `Lfeen-Event-Id` (أو id في الجسم) في `lfeen_pay_events`، والمعاد يُرد بـ 200 «duplicate». الأحداث: `payment_intent.*` (منها requires_payment وsucceeded وrefunded وpartially_refunded وlate_payment_refunded) تحدد الدفعة ثم تُسأل حالتها من لفين، و`refund.succeeded`/`refund.failed` تحسم الاسترداد المحلي، و`webhook.ping` للإشعار التجريبي. والمطابقة الدورية (`sweep`) تشمل دفعات لفين.
- الحالات: succeeded وrefunded وpartially_refunded = مدفوعة، وprocessing = قيد التأكيد، وfailed وcanceled وlate_payment_refunded (دُفعت بعد الإغلاق فردّها لفين) = مرفوضة بلا فاتورة، وexpired = منتهية، وrequires_payment = تنتظر الدافع.
- رابط الإشعارات (`Webhooks`، صلاحية webhooks.write): من إعدادات البوابة ← «رابط الإشعارات»: «تسجيل الرابط لدى لفين» = `PUT webhook_endpoint {url}` (الرابط `LFEEN_PAY_WEBHOOK_URL` وإلا مسار النظام؛ https على نطاق عام فقط)، والسر في الرد يُحفظ مشفّرًا فورًا ولا يُعرض. «تبديل السر» = `POST webhook_endpoint/rotate_secret`، و«إشعار تجريبي» = `POST webhook_endpoint/test`.
- نقطة البيع: نافذة الرابط فيها عدّاد صلاحية (`expires_ts` بفرق ساعة الخادم)، و«قيد تأكيد الدفع» (`paying`). إلغاء الرابط يلغي دفعة لفين المفتوحة (`POST payment_intents/{id}/cancel`)، ويُرفض بـ 409 إن كانت الدفعة قيد التأكيد أو دُفعت.
- الاسترداد `POST refunds` {payment_intent، amount بالهللة، reason} من `refundOrder`/`refundPart` والدفعات المكررة. يُحفظ أولًا في `lfeen_pay_refunds` (pending) ومفتاحه `refund_<public_id>_<id المحلي>`. ما دام للدفعة استرداد معلق لا يُنشأ غيره (refund_pending)، والباقي للاسترداد يطرح المعلّق. أثره في المحفظة (refunded_amount وقيود refund وfee_refund) يُسجَّل عند succeeded فقط: فورًا إن ردّ لفين به، وإلا من `refund.succeeded`. و`refund.failed` يترك السبب في الدفعة بلا أثر. رفض لفين الصريح (4xx) يحذف السجل المحلي، وانقطاع الاتصال يبقيه لتُعاد المحاولة بالمفتاح نفسه.
- المحاكي: صفحة الدفع `/lfp/mock/{pay_id}` (وضع mock فقط): البطاقة المنتهية بـ 0002 تُرفض (card_declined)، و9995 رصيدها لا يكفي، ومدى تُعرف ببادئاتها، وتبقى الناجحة processing مدة `lfeenpay.mock.confirm_seconds` ثم succeeded. تابي وتمارا: موافقة أو رفض. وApple Pay زر واحد. `Mock::sign()` يوقّع إشعارًا للاختبار.
- مفتوح مع لفين: أسماء الحقول النهائية لعقد الدفع (payment_method.brand/last4/wallet، وauthorization_code، وrrn، وfailure_code)، وصيغة التوقيع، والأحداث — الربط في `Payments::status` و`Payments::validSignature` و`MockPayments::present`.

**التالي**: دفع الاشتراكات والإضافات عبر لفين (Billing)، ثم الربط بالـ Sandbox حين يُفتح.
