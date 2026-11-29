@php
    $en = app()->getLocale() === 'en';
    $session = config('session.cookie');
    // الأقسام: [المعرّف، العنوان، الفقرات]
    $sections = $en ? [
        ['what', 'What we use', [
            "{$session}: keeps you signed in during your visit. Necessary; deleted when you sign out or after the session ends.",
            'XSRF-TOKEN: protects forms against forged requests. Necessary; same lifetime as the session.',
            'remember_web_…: set only if you tick «Remember me on this device» when signing in. Necessary for that choice; removed when you sign out.',
        ]],
        ['storage', 'Local storage on your device', [
            'The browser’s local storage keeps settings you choose, such as dark mode, the kitchen screen sound, dismissing this notice, and sales saved on the device while the connection is down until they are sent. It is not sent to anyone and is not used for tracking.',
        ]],
        ['none', 'What we do not use', [
            'No advertising, analytics or tracking cookies, and no third-party cookies on our pages.',
            'The online payment form is HyperPay’s and opens only when you pay; HyperPay may set its own cookies needed to process the payment securely.',
        ]],
        ['control', 'Your control', [
            'You can delete cookies from your browser settings at any time; you will then need to sign in again.',
            'Because these cookies are necessary for the service to work, they are not optional. If we ever add optional cookies we will ask for your consent first.',
        ]],
    ] : [
        ['what', 'ما نستخدمه', [
            "{$session}: يُبقيك مسجّلًا الدخول أثناء زيارتك. ضرورية، وتُحذف عند تسجيل الخروج أو انتهاء الجلسة.",
            'XSRF-TOKEN: تحمي النماذج من الطلبات المزوّرة. ضرورية، ومدتها مدة الجلسة.',
            'remember_web_…: لا تُضبط إلا إذا اخترت «تذكرني على هذا الجهاز» عند الدخول. ضرورية لهذا الخيار، وتُحذف عند تسجيل الخروج.',
        ]],
        ['storage', 'التخزين المحلي في جهازك', [
            'يحفظ التخزين المحلي في المتصفح إعدادات تختارها، مثل الوضع الداكن، وصوت شاشة المطبخ، وإخفاء هذا التنبيه، والمبيعات المحفوظة في الجهاز عند انقطاع الاتصال حتى تُرسل. ولا يُرسل لأي جهة ولا يُستخدم للتتبع.',
        ]],
        ['none', 'ما لا نستخدمه', [
            'لا كوكيز إعلانية ولا تحليلية ولا تتبع، ولا كوكيز لأطراف أخرى في صفحاتنا.',
            'نموذج الدفع الإلكتروني تابع لـ HyperPay ولا يُفتح إلا عند الدفع، وقد تضبط HyperPay كوكيز خاصة بها لازمة لمعالجة الدفع بأمان.',
        ]],
        ['control', 'تحكّمك', [
            'لك أن تحذف الكوكيز من إعدادات المتصفح في أي وقت، وستحتاج بعدها إلى تسجيل الدخول من جديد.',
            'هذه الكوكيز ضرورية لعمل الخدمة، فلا خيار لإيقافها. وإن أضفنا يومًا كوكيز اختيارية فسنطلب موافقتك أولًا.',
        ]],
    ];
@endphp
@include('platform.legal', [
    'title' => __('سياسة الكوكيز'),
    'intro' => __('الكوكيز والتخزين المحلي الذي تستخدمه المنصة، ولماذا.'),
    'updated' => '2026-11-29',
    'route' => 'cookies',
])
