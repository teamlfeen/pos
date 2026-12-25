<?php

// بطاقات المحفظة (Apple Wallet وGoogle Wallet): بطاقة الهدية وبطاقة العميل. كل منصة تُفعَّل بضبط مفاتيحها فقط،
// وبلا مفاتيح لا يظهر زرها. خطوات الحصول على المفاتيح في docs/WALLET.md.
return [
    'apple' => [
        'pass_type_id' => env('WALLET_APPLE_PASS_TYPE_ID'), // pass.com.roydigi.pos
        'team_id' => env('WALLET_APPLE_TEAM_ID'),
        // شهادة Pass Type ID: ملف ‎.p12 أو PEM فيه الشهادة والمفتاح معًا، وكلمة مروره
        'certificate' => env('WALLET_APPLE_CERTIFICATE'),
        'password' => env('WALLET_APPLE_CERTIFICATE_PASSWORD', ''),
        // شهادة Apple WWDR الوسيطة (G4) بصيغة PEM
        'wwdr' => env('WALLET_APPLE_WWDR'),
        'push_url' => env('WALLET_APPLE_PUSH_URL', 'https://api.push.apple.com'),
        // أزرار Featured Actions في وجه البطاقة (iOS 27، TAS-3368): مفعّلة، والقيمة false توقفها
        'featured_actions' => (bool) env('WALLET_APPLE_FEATURED_ACTIONS', true),
        // نمط Poster Generic في iOS 27 (TAS-3368): موقوف، لأنه يضع اسم المتجر تحت الشعار ويفصل حروف العربية (بلاغ حسن 25/12)
        'poster' => (bool) env('WALLET_APPLE_POSTER', false),
    ],
    'google' => [
        'issuer_id' => env('WALLET_GOOGLE_ISSUER_ID'),
        // ملف JSON لحساب الخدمة (Service Account) المضاف مستخدمًا في Google Pay & Wallet Console
        'service_account' => env('WALLET_GOOGLE_SERVICE_ACCOUNT'),
        'api_url' => 'https://walletobjects.googleapis.com/walletobjects/v1',
    ],
];
