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
    /**
     * المحافظ التي يُعرض زرها لهذا الجهاز (BUG-3855): محفظة الجوال وحدها، فلا زر Google على iPhone وiPad ولا Apple على أندرويد
     * حتى إن لم تُضبط محفظة الجهاز (لا زر حينها)، والحاسب يعرض المضبوط منهما.
     *
     * @return array{apple: bool, google: bool}
     */
    public static function wallets(?Request $request = null): array
    {
        $os = self::wallet($request);

        return ['apple' => ApplePass::enabled() && $os !== 'google', 'google' => GoogleWallet::enabled() && $os !== 'apple'];
    }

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
