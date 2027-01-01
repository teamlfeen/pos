# رسوم بطاقة الهدية (TAS-3283)

المصدر هو `App\Support\GiftCardArt` (SVG). ملفات PNG هنا نسخ منه لما لا يرسم SVG:
ملف PDF (mPDF) وشريط Apple/Google Wallet (GD).

- `<key>-face-left.png` و`<key>-face-right.png`: وجه البطاقة أبيض على شفاف (الرسم في اليسار للعربية، وفي اليمين للإنجليزية).
- `<key>-strip.png`: شريط المحفظة (1125×432).
- `<key>-hero.png`: الرسم وحده بالأسود للإيصال الحراري.

بعد أي تعديل في الرسوم أعد التوليد:

```sh
php resources/gift-art/render.php > /tmp/art.html
node resources/gift-art/render.mjs /tmp/art.html resources/gift-art   # يحتاج playwright-core ومتصفح Chromium
```
