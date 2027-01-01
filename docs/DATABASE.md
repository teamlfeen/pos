# قاعدة البيانات: MySQL

يعمل النظام على MySQL 8.4 (أو أحدث). ويبقى SQLite مدعومًا للاختبارات السريعة فقط.

## الإعداد

1. أنشئ قاعدة بترميز utf8mb4 ومستخدمًا خاصًا بها:

```sql
CREATE DATABASE sabeel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'sabeel'@'127.0.0.1' IDENTIFIED BY '<كلمة مرور قوية>';
GRANT ALL ON sabeel.* TO 'sabeel'@'127.0.0.1';
```

2. في ملف `.env`:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sabeel
DB_USERNAME=sabeel
DB_PASSWORD=<كلمة المرور>
```

3. أنشئ الجداول: `php artisan migrate --force` (أو `migrate:fresh --seed` لبيانات تجريبية).

في الخادم المحلي (macOS) يعمل MySQL كخدمة: `brew services start mysql@8.4`، ويستمع على 127.0.0.1 فقط، وإعداده في `/opt/homebrew/etc/my.cnf`.

## نقل بيانات من SQLite

```
php artisan db:import-sqlite database/database.sqlite --fresh
```

- `--fresh` يبني جداول القاعدة الحالية من الترحيلات أولًا، ثم ينقل كل الجداول بترتيب المفاتيح الأجنبية (الأب قبل الابن).
- يرفض الأمر الملف إذا كانت فيه ترحيلات لا يعرفها الكود الحالي. شغّل `migrate` على الملف قبل النقل.
- يقارن عدد الصفوف في كل جدول، ويُرجع خطأً عند أي اختلاف. الكاش لا يُنقل.
- بعد النقل شغّل `php artisan accounting:check`، ويجب أن تطابق نتيجته نتيجة الفحص على SQLite.

## الاختبارات

- الافتراضي SQLite في الذاكرة (`php artisan test`)، وهو أسرع.
- قاعدة الذاكرة تُبنى من جديد قبل كل اختبار، فتبدأ من لقطة `database/schema/sqlite-schema.sql` (المخطط والبيانات الأولية) ثم تُشغَّل الترحيلات الأحدث منها فقط. أعد توليدها بـ `php artisan schema:dump-testing` كلما تراكمت ترحيلات جديدة بعدها، أو عند تعديل ترحيل قديم.
- على MySQL، قبل أي إصدار، أنشئ قاعدة `sabeel_test` ثم شغّل:

```
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=sabeel_test DB_USERNAME=sabeel DB_PASSWORD=... php artisan test
```

## قواعد كتابة الاستعلامات (لتعمل على القاعدتين)

- لا تستعمل دوال خاصة بـ SQLite (`strftime`، `julianday`، `||`). استعمل `ReportContext::concat()`، أو افصل بين المحركين بـ `DB::connection()->getDriverName()`.
- `json_extract` في MySQL ترجع قيمة JSON: استعمل `JSON_UNQUOTE` عند المقارنة بنص (انظر `CustomField::valueSql`).
- في MySQL الوضع الصارم `only_full_group_by` مفعّل: أضف `reorder()` قبل التجميع على علاقة مرتبة.
- تجنب الكلمات المحجوزة أسماءً بديلة (مثل `lines` و`rows` و`rank`).
- أسماء الفهارس 64 حرفًا على الأكثر. أعطِ الفهرس اسمًا صريحًا إذا طال الاسم التلقائي.
- قارن الأعمدة النصية بقيم نصية (`(string) $sku`)، لأن MySQL يحوّل المقارنة إلى رقمية.
- في الاختبارات لا تفترض أرقام id ثابتة، لأن العداد في MySQL لا يرجع إلى البداية بين الاختبارات.

ملاحظة: SQLite يقبل اسم عمود غير موجود بين علامتي تنصيص ويعامله نصًا ثابتًا، فيُخفي الخطأ. ولهذا يكشف التشغيل على MySQL أخطاء لا تظهر في SQLite.
