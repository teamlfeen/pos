# نظام لفين (LFEEN) — الموقع والخادم (teamlfeen/pos)

نظام نقاط بيع للمتاجر: نقطة البيع، والمخزون، والمشتريات، والصناديق والورديات، والمحاسبة، والفواتير المتوافقة مع زاتكا، ولوحة أدمن المنصة، والصفحة الرئيسية والأسعار. ويقدّم API ‏`/api/v1` يستخدمها تطبيق الموظف.

| المستودع | المحتوى |
|---|---|
| `teamlfeen/pos` (هذا) | Laravel: الموقع، ولوحة التحكم، ونقطة البيع، والأدمن، وAPI |
| `teamlfeen/pos-app` | تطبيق الموظف (Flutter): الجوال، ونسخة الويب على `/staff/` |

## التقنيات
- PHP 8.3، وLaravel 13، وSanctum (توكن API)، وmPDF (الفواتير PDF)، وbacon-qr-code.
- Blade وTailwind عبر Vite، وواجهة عربية RTL، وأبيض وأسود فقط، ووضع فاتح وداكن.
- MySQL 8.4 للتشغيل، وSQLite للاختبارات. والاستعلامات مكتوبة لتعمل على الاثنين (القواعد في `docs/DATABASE.md`).

## التشغيل محليًا
```bash
composer install
npm ci && npm run build
cp .env.example .env && php artisan key:generate
# اضبط DB_* في .env، ثم:
php artisan migrate --seed
php artisan serve --port=8090
```

## الاختبارات
```bash
php artisan test            # SQLite في الذاكرة (phpunit.xml)
```
لكل سلوك جديد اختبار Feature، ويجب أن تنجح الاختبارات كلها قبل الدمج.

## نسخة الويب من تطبيق الموظف
تُبنى من مستودع `teamlfeen/pos-app` بالأمر `./build-web.sh`، فتوضع في `public/staff` هنا (المجلد مستثنى من git).

## الفروع
- `main`: النسخة المستقرة، ولا يُدفع إليها مباشرة.
- فروع العمل (مثل `ai/sbyl-65`): تُدمج في `main` عبر Pull Request بعد نجاح الاختبارات.
- فحص CI في `.github/workflows/tests.yml`: الاختبارات على SQLite وMySQL 8.4 لكل push وPull Request. وقواعد المساهمة في `CONTRIBUTING.md`.

## التوثيق
- `PLAN.md`: الهيكل والقرارات.
- `docs/API.md`: واجهة API v1.
- `docs/DATABASE.md`: قواعد قاعدة البيانات.
- `docs/PLATFORM.md`: المنصة (الأدمن، والاشتراكات، والأسعار).
- `docs/ECR-BRIDGE.md`: ربط أجهزة الشبكة.
- `docs/STORE-INTEGRATIONS.md`: ربط المتاجر (زد وسلة).
