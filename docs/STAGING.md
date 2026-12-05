# بيئة التجربة (staging)

نسخة كاملة من النظام لتجربة كل تغيير قبل الإنتاج. الإنتاج للتشغيل الحقيقي فقط.

## الفصل عن الإنتاج
| | الإنتاج | التجربة |
|---|---|---|
| المجلد على السيرفر | `/opt/roydigi-pos` | `/opt/roydigi-pos-staging` |
| الحاويات | app، queue، scheduler، web، db، caddy | s-app، s-queue، s-scheduler، s-web |
| القاعدة | `roydigi_pos` (المستخدم roydigi) | `roydigi_pos_staging` (المستخدم staging، لا يرى غيرها) |
| الكود والتخزين والطابور والجدولة | مستقلة | مستقلة |
| `APP_ENV` | production | staging |
| بوابات الدفع | الحقيقية | التجربة دائمًا (`PLATFORM_SANDBOX=true`) |
| البريد والرسائل النصية | حقيقية | سجل فقط (`MAIL_MAILER=log`، وSMS بلا مزوّد)، ورموز التحقق تظهر على الشاشة |
| البيانات | حقيقية | بيانات التجربة من `db:seed`، ولا تُنسخ بيانات الإنتاج إليها |

- المشترك فقط: صورة PHP، وخادم MySQL (ذاكرة السيرفر 2GB لا تتسع لخادم ثانٍ)، وCaddy الإنتاج الذي يوجّه نطاقات التجربة إلى `s-web`.
- `PLATFORM_SANDBOX=true` (‏`config('platform.sandbox')`): تابي وتمارا وHyperPay ولفين على بيئة التجربة مهما كان الإعداد المحفوظ، وكل منشأة بيئتها «التجربة»، وكل صفحة عليها شارة «بيئة التجربة» وترويسة `X-Robots-Tag: noindex`، و`robots.txt` يمنع الفهرسة. لا يُضبط في الإنتاج أبدًا.

## الإعداد أول مرة
1. انسخ `deploy/staging/*` إلى `/opt/roydigi-pos-staging/` والكود إلى `app/` (بلا `.env`).
2. اكتب النطاقات في `/opt/roydigi-pos-staging/.env`: ‏`STAGING_HOSTS="pos admin store menu mcp med [pay]"` بالترتيب (يولّد deploy.sh القيم المقترحة إن لم توجد).
3. `./deploy.sh`: ينشئ القاعدة ومستخدمها، و`app/.env`، ويرحّل ويعبّئ بيانات التجربة، ويحفظ كلمات مرور حسابات التجربة العشوائية في `credentials.txt` (على السيرفر فقط).
4. أضف إلى Caddyfile الإنتاج كتلة نطاقات التجربة، ثم `docker compose exec caddy caddy reload --config /etc/caddy/Caddyfile`:
   ```
   pos-test.lfeen.com, adminpos-test.lfeen.com, store-test.lfeen.com, menu-test.lfeen.com, msps-test.lfeen.com, med-test.lfeen.com {
   	encode zstd gzip
   	reverse_proxy s-web:80 {
   		header_up X-Forwarded-For {client_ip}
   	}
   }
   ```
5. سجلات DNS: كل نطاق A إلى عنوان السيرفر (أو CNAME إلى نطاق الإنتاج)، بلا وكيل Cloudflare حتى تصدر الشهادة.

## التحديث
الفرع نفسه يُنشر إلى التجربة أولًا، ثم إلى الإنتاج بعد الاعتماد: انقل الكود إلى `app/` (مثل الإنتاج، مع `public/build`) ثم `./deploy.sh`.
