# رسوم أختام بطاقة الولاء (TAS-3944)

المصدر هو `App\Wallet\StampArt` (SVG). ملفات PNG هنا (بيضاء على شفاف، 300×300) نسخ منه لرسم الأختام بـ GD
في شريط Apple/Google Wallet ووجه Poster. بعد أي تعديل في الرسوم أعد التوليد:

```sh
php resources/stamp-art/render.php > /tmp/stamps.html
node resources/gift-art/render.mjs /tmp/stamps.html resources/stamp-art   # يحتاج playwright-core ومتصفح Chromium
```
