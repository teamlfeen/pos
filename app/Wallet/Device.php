<?php

namespace App\Wallet;

use Illuminate\Http\Request;

/**
 * محفظة جهاز الزائر (BUG-3859): Apple على iPhone وiPad، وGoogle على أندرويد، وnull على الحاسب (يظهر الزران).
 * يُقرأ في الخادم فلا يتوقف على سكربت أو على اللمس: أندرويد بوضع سطح المكتب (الأجهزة اللوحية، و«طلب موقع سطح المكتب»)
 * يرسل «X11; Linux x86_64» بلا كلمة Android، فيُعدّ Linux (وChromeOS) جهاز Google، لأن Apple Wallet لا يعمل عليهما أصلًا.
 * وiPad بوضع سطح المكتب يرسل «Macintosh» كالماك، فيميّزه سكربت الصفحة باللمس.
 */
final class Device
{
    /** @return 'apple'|'google'|null */
    public static function wallet(?Request $request = null): ?string
    {
        $request ??= request();
        $ua = (string) $request->userAgent();
        // Client Hints من Chrome: المنصة الحقيقية حتى مع وكيل مستخدم مختصر
        $platform = trim((string) $request->header('Sec-CH-UA-Platform'), '" ');

        return match (true) {
            preg_match('/iPhone|iPad|iPod/', $ua) === 1 => 'apple',
            strcasecmp($platform, 'Android') === 0, str_contains($ua, 'Android') => 'google',
            preg_match('/Linux|CrOS/', $ua) === 1 => 'google',
            default => null,
        };
    }
}
