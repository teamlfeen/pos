# المساهمة في نظام لفين (teamlfeen/pos)

## سير العمل
1. أنشئ فرعًا من `main` (مثل `feature/<الوصف>` أو `ai/<المعرّف>`). لا يُدفع إلى `main` مباشرة.
2. اكتب رسالة الـ commit بالإنجليزية، وابدأها برمز المهمة إن وُجد (مثل `TAS-123: …`)، واشرح ما تغيّر ولماذا.
3. افتح Pull Request إلى `main` باستخدام القالب، ولا يُدمج إلا بعد نجاح فحص CI (‏Tests: SQLite وMySQL) ومراجعة شخص آخر.

## قبل فتح الطلب
```bash
php artisan test                      # SQLite في الذاكرة
DB_CONNECTION=mysql DB_DATABASE=sabeel_test DB_USERNAME=… DB_PASSWORD=… php artisan test   # MySQL 8.4
npm run build                         # بعد أي كلاسات Tailwind جديدة
```
- أضف اختبار Feature لكل سلوك جديد أو خطأ مُصلَح.
- إن غيّرت المخطط فأضف migration جديدًا (لا تعدّل migration قديمًا)، وحدّث السيدر إن لزم، وتحقق من `php artisan migrate:fresh --seed` ثم `php artisan accounting:check`.

## قواعد الكود
- المنطق في `app/Services`، والتحقق من المدخلات في الكونترولر، والواجهة Blade + Tailwind بالأبيض والأسود في الوضعين الفاتح والداكن، والإضافة والتعديل في نوافذ `form-dialog`.
- الاستعلامات تعمل على MySQL وSQLite معًا (التفاصيل في `docs/DATABASE.md`): لا `strftime` ولا `||`، واستعمل `JSON_UNQUOTE` عند مقارنة JSON بنص، و`reorder()` قبل التجميع، ولا أسماء محجوزة، ولا أرقام id ثابتة في الاختبارات.
- نصوص الواجهة بعربية فصحى معاصرة واضحة، ولكل نص مقابل إنجليزي في `lang/en.json` (أو `lang/en/`).
- كل مسار جديد محمي بالصلاحية المناسبة (`can:`)، وكل حركة مالية لها قيد يمر عليه `accounting:check`.
- لا أسرار في المستودع: الإعدادات في `.env` فقط (`.env.example` بلا قيم حقيقية).

## تطبيق الموظف
تطبيق Flutter في مستودع مستقل `teamlfeen/pos-app`، ونسخته على الويب تُبنى إلى `public/staff` بالأمر `./build-web.sh` هناك. وأي تغيير في API v1 يُوثَّق في `docs/API.md` ويُراعى فيه توافق النسخ المنشورة من التطبيق.
