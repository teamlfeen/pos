<?php

// تطبيق سطح المكتب لنقطة البيع (TAS-3110). ملفات التثبيت خارج public حتى لا تُحمَّل إلا برابط موقّع لمتجر باشتراك فعّال.
return [
    'dir' => env('DESKTOP_DIR', storage_path('app/desktop')),
    'version' => env('DESKTOP_VERSION', '1.2.1'),
    // اسم الملف لكل نظام داخل dir
    'files' => [
        'win32' => 'LFEEN-POS-Setup.exe',
        'darwin' => 'LFEEN-POS.dmg',
    ],
    // صلاحية رابط التحميل بالدقائق
    'link_minutes' => 10,
    // كل كم دقيقة تتحقق النسخة من ترخيصها، وكم ساعة تعمل دون اتصال قبل أن تتوقف
    'check_minutes' => 30,
    'offline_hours' => 72,
];
