{{-- خطوات تركيب أجهزة نقطة البيع (TAS-3383): صفحة عامة يفتحها رمز QR في شاشة «إعداد الأجهزة» على جوال الكاشير --}}
@php
    $en = app()->getLocale() === 'en';
    $sections = $en ? [
        ['printer', 'Receipt printer (thermal 80 or 58 mm)', [
            'Connect the printer to power, load the paper roll with the shiny side facing the print head, and turn it on. Hold the FEED button while switching it on to print its self-test page.',
            'Connect it to the computer or tablet with its USB cable (or pair it over Bluetooth).',
            'In the system: Settings › Printers › «+ Printer», and choose «Connected to this device (no software)». Then press «Link to this device» and pick the printer from the list the browser shows. This is done once on each device.',
            'In the same page, set this printer for «Invoice» in the register settings, and choose direct printing.',
            'From «Device setup» in the POS, press «Test print». If the page does not print on Windows, link it as «Serial port or Bluetooth», or use the LFEEN POS desktop app, which prints on the computer’s printer directly.',
        ]],
        ['scanner', 'Barcode scanner', [
            'Plug the scanner into a USB port, or pair a wireless scanner with its base or over Bluetooth. It works like a keyboard and needs no software.',
            'Open «Device setup», press «Test the scanner» and scan any product barcode. When the code appears, the scanner is ready.',
            'If no code appears: scan the «USB keyboard (HID)» setting code from the scanner’s manual, and make sure the keyboard language does not change the digits. If the code appears without finishing, enable the «Enter suffix» (CR) setting from the manual.',
        ]],
        ['drawer', 'Cash drawer', [
            'The drawer connects to the receipt printer, not the computer: plug its cable (RJ11/RJ12) into the port marked DK or Cash Drawer on the back of the printer.',
            'In «Device setup», press «Open drawer». The printer sends the open pulse to the drawer.',
            'Turn on «Open the drawer automatically on cash sales» on this device, so the drawer opens with every sale that has a cash payment.',
            'With the desktop app or the device printer from the browser, the drawer opens from the printer driver: in the printer properties on Windows, enable «Open cash drawer» before or after printing.',
        ]],
        ['labels', 'Barcode label printer', [
            'Load the label roll, then calibrate the paper (on most printers: hold FEED until one label comes out).',
            'Add the printer in Settings › Printers with the «Labels» paper size, then set it for «Labels» in the register settings.',
            'Print the labels from «Barcode labels» or from the product page, and check the label size in the template.',
        ]],
        ['terminal', 'Card payment terminal (mada)', [
            'Settings › «Registers and card terminals»: add the device with its terminal number and the bank account it settles to, and link it to the register.',
            'Linked devices receive the amount from the POS directly. Without linking, the cashier enters the amount on the device and records the approval number on the invoice.',
        ]],
        ['screen', 'Customer display', [
            'From the POS menu choose «Customer display», scan the code with the screen device, then choose the number that appears on it.',
            'The screen shows the cart lines and the total to the customer during the sale, and the store’s ads when idle (Settings › Display screens).',
        ]],
        ['checker', 'Price check device', [
            'Settings › Customer price check › «+ Device», then open the link on the device and enter the pairing code.',
            'The customer scans the product and sees its price and offers without the cashier.',
        ]],
        ['desktop', 'LFEEN POS desktop app', [
            'For Windows and Mac computers: download it from «Desktop app» in the POS and install it.',
            'It opens the POS in a full-screen window and prints receipts and kitchen tickets on the computer’s printer without the print dialog.',
        ]],
    ] : [
        ['printer', 'طابعة الإيصالات (حرارية 80 أو 58 ملم)', [
            'صِل الطابعة بالكهرباء، وضع لفة الورق ووجهها اللامع نحو رأس الطباعة، ثم شغّلها. اضغط زر FEED مع التشغيل لتطبع صفحة الفحص الذاتي.',
            'صِلها بالحاسب أو الجهاز اللوحي بكيبل USB، أو اربطها بالبلوتوث.',
            'في النظام: الإعدادات ← الطابعات ← «+ طابعة»، واختر «موصولة بهذا الجهاز (بلا برامج)». ثم اضغط «ربط بهذا الجهاز» واختر الطابعة من القائمة التي يعرضها المتصفح. يكفي هذا مرة واحدة في كل جهاز.',
            'من الصفحة نفسها حدّد هذه الطابعة لـ«الفاتورة» في إعداد الصندوق، واختر الطباعة المباشرة.',
            'من «إعداد الأجهزة» في نقطة البيع اضغط «طباعة تجريبية». وإن لم تُطبع على ويندوز فاربطها بنوع «منفذ تسلسلي أو بلوتوث»، أو استخدم تطبيق LFEEN POS لسطح المكتب، فهو يطبع على طابعة الحاسب مباشرة.',
        ]],
        ['scanner', 'قارئ الباركود', [
            'صِل القارئ بمنفذ USB، أو اربط القارئ اللاسلكي بقاعدته أو بالبلوتوث. يعمل مثل لوحة المفاتيح ولا يحتاج إلى برنامج.',
            'افتح «إعداد الأجهزة»، واضغط «تجربة القارئ»، وامسح باركود أي منتج. إذا ظهر الرمز فالقارئ جاهز.',
            'إن لم يظهر الرمز فامسح رمز إعداد «لوحة مفاتيح USB ‏(HID)» من دليل القارئ، وتأكد أن لغة لوحة المفاتيح لا تغيّر الأرقام. وإن ظهر الرمز ولم يكتمل فعّل إعداد إضافة Enter ‏(CR) بعد الرمز من الدليل.',
        ]],
        ['drawer', 'درج النقود', [
            'يتصل الدرج بطابعة الإيصالات لا بالحاسب: صِل كيبله (RJ11 أو RJ12) بالمنفذ المكتوب عليه DK أو Cash Drawer خلف الطابعة.',
            'من «إعداد الأجهزة» اضغط «فتح الدرج»، فترسل الطابعة نبضة الفتح إلى الدرج.',
            'فعّل «فتح الدرج تلقائيًا في البيع النقدي» على هذا الجهاز، فيُفتح الدرج مع كل فاتورة فيها دفع نقدي.',
            'مع تطبيق سطح المكتب أو طابعة الجهاز من المتصفح يُفتح الدرج من تعريف الطابعة: في خصائص الطابعة على ويندوز فعّل «فتح درج النقود» قبل الطباعة أو بعدها.',
        ]],
        ['labels', 'طابعة ملصقات الباركود', [
            'ركّب لفة الملصقات، ثم اضبط الورق (في أغلب الطابعات: اضغط FEED مطولًا حتى يخرج ملصق واحد).',
            'أضف الطابعة في الإعدادات ← الطابعات بمقاس «ملصقات»، ثم حدّدها لـ«الملصقات» في إعداد الصندوق.',
            'اطبع الملصقات من صفحة «ملصقات الباركود» أو من صفحة المنتج، وتأكد من مقاس الملصق في القالب.',
        ]],
        ['terminal', 'جهاز الشبكة (مدى)', [
            'الإعدادات ← «الصناديق وأجهزة الشبكة»: أضف الجهاز برقمه والحساب البنكي الذي يُسوّى فيه، واربطه بالصندوق.',
            'الجهاز المربوط يستقبل المبلغ من نقطة البيع مباشرة. ودون ربط يُدخل الكاشير المبلغ في الجهاز ويسجّل رقم الموافقة في الفاتورة.',
        ]],
        ['screen', 'شاشة العميل', [
            'من قائمة نقطة البيع اختر «شاشة العميل»، وامسح الرمز بجهاز الشاشة، ثم اختر الرقم الذي يظهر عليها.',
            'تعرض الشاشة للعميل أصناف السلة والإجمالي أثناء البيع، وإعلانات المتجر وقت الانتظار (الإعدادات ← شاشات العرض الإعلانية).',
        ]],
        ['checker', 'جهاز معاينة الأسعار', [
            'الإعدادات ← معاينة الأسعار للعملاء ← «+ جهاز»، ثم افتح الرابط على الجهاز وأدخل رمز الربط.',
            'يمسح العميل المنتج فيرى سعره وعروضه دون الرجوع إلى الكاشير.',
        ]],
        ['desktop', 'تطبيق LFEEN POS لسطح المكتب', [
            'لأجهزة ويندوز وماك: حمّله من زر «تطبيق سطح المكتب» في نقطة البيع، ثم ثبّته.',
            'يفتح نقطة البيع في نافذة كاملة، ويطبع الإيصالات وتذاكر المطبخ على طابعة الحاسب دون نافذة الطباعة.',
        ]],
    ];
@endphp
@include('platform.legal', [
    'title' => __('تركيب أجهزة نقطة البيع'),
    'intro' => __('خطوات تركيب كل جهاز وتجربته مع نظام لفين.'),
    'updated' => '2026-12-12',
    'route' => 'devices.guide',
])
