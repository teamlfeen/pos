<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // ربط المتاجر الإلكترونية: بيانات التطبيق من لوحة الشركاء (partners.zid.sa، وportal.salla.partners)
    // رسائل رمز دخول عميل المتجر (App\Support\Sms): log | taqnyat | unifonic
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'key' => env('SMS_KEY'),
        'sender' => env('SMS_SENDER'),
    ],

    'zid' => [
        'client_id' => env('ZID_CLIENT_ID'),
        'client_secret' => env('ZID_CLIENT_SECRET'),
        'oauth_url' => env('ZID_OAUTH_URL', 'https://oauth.zid.sa'),
        'api_url' => env('ZID_API_URL', 'https://api.zid.sa/v1'),
    ],
    'salla' => [
        'client_id' => env('SALLA_CLIENT_ID'),
        'client_secret' => env('SALLA_CLIENT_SECRET'),
        'webhook_secret' => env('SALLA_WEBHOOK_SECRET'), // اختياري: من صفحة التطبيق في لوحة الشركاء
        'oauth_url' => env('SALLA_OAUTH_URL', 'https://accounts.salla.sa'),
        'api_url' => env('SALLA_API_URL', 'https://api.salla.dev/admin/v2'),
    ],
    // شركات الشحن (TAS-2741): بيانات الحساب لكل متجر في shipping_carriers، وهنا عناوين الواجهات فقط
    'smsa' => [
        'url' => env('SMSA_API_URL', 'https://ecomapis.smsaexpress.com'),
        'sandbox' => env('SMSA_SANDBOX_URL', 'https://ecomapis-sandbox.azurewebsites.net'),
    ],
    'aramex' => [
        'url' => env('ARAMEX_API_URL', 'https://ws.aramex.net/ShippingAPI.V2'),
        'sandbox' => env('ARAMEX_SANDBOX_URL', 'https://ws.sbx.aramex.net/ShippingAPI.V2'),
    ],
    'torod' => [
        'url' => env('TOROD_API_URL', 'https://torod.co/en/api'),
        'sandbox' => env('TOROD_SANDBOX_URL', 'https://demo.stage.torod.co/en/api'),
    ],
    // OTO (TAS-3388): مزود وسيط ثانٍ بحساب المنصة، والمفتاح (refresh token) من لوحة المنصة
    'oto' => [
        'url' => env('OTO_API_URL', 'https://api.tryoto.com/rest/v2'),
        'sandbox' => env('OTO_SANDBOX_URL', 'https://staging-api.tryoto.com/rest/v2'),
    ],

    // وسيط الطباعة QZ Tray (TAS-2886): شهادة المنصة ومفتاحها الخاص (نص PEM أو مسار ملف) لتوقيع طلبات الطباعة،
    // فيطبع الجهاز بلا سؤال «السماح لهذا الموقع». بلا شهادة يعمل الوسيط ويسأل الكاشير عند أول طباعة.
    'qz' => [
        'certificate' => env('QZ_CERTIFICATE'),
        'private_key' => env('QZ_PRIVATE_KEY'),
    ],


    // أزرار «الربط مع ChatGPT» و«الربط مع Claude» (TAS-3061): رابط إضافة المنصة المنشورة في كل مساعد. يُضبط أيضًا من لوحة المنصة ← التكاملات،
    // وبلا رابط يرجع الزر إلى الربط اليدوي برابط MCP.
    'ai_assistants' => [
        'chatgpt' => env('AI_CHATGPT_PLUGIN_URL'),
        'claude' => env('AI_CLAUDE_PLUGIN_URL'),
    ],

    // الموعد عن بعد (TAS-2981): خادم Jitsi لغرف الفيديو التلقائية (المنصة تستطيع تشغيل خادمها الخاص)
    'video' => [
        'jitsi' => env('JITSI_URL', 'https://meet.jit.si'),
    ],

    // منصة نفيس (TAS-3063): الإرسال موقوف حتى التسجيل منفذين ووصول شهادة mTLS، والرسائل تُبنى وتُنزَّل قبل ذلك
    'nphies' => [
        'enabled' => (bool) env('NPHIES_ENABLED', false),
        'url' => env('NPHIES_URL', 'https://HSB.nphies.sa/$process-message'),
        'cert' => env('NPHIES_CERT'), // مسار الشهادة PEM
        'key' => env('NPHIES_KEY'),
        'key_password' => env('NPHIES_KEY_PASSWORD'),
        'timeout' => (int) env('NPHIES_TIMEOUT', 60),
    ],

    // مشغّل Claude Code (TAS-4069، docker/claude-runner): توكن اشتراك Claude يعمل عبر البرنامج نفسه، لا عبر API
    'claude_runner' => [
        'url' => env('CLAUDE_RUNNER_URL'), // مثل http://claude:8787
        'key' => env('CLAUDE_RUNNER_KEY'),
    ],

];
