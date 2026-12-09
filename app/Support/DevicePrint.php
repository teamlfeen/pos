<?php

namespace App\Support;

use App\Models\CashRegister;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\RegisterSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

/**
 * الطباعة على طابعة الجهاز (TAS-3284): تطبيق الموظف على جهاز أندرويد بطابعة مدمجة (Sunmi V2s، ورق 58 ملم يُطبع منه 48 ملم = 384 نقطة)
 * يفتح صفحة الإيصال نفسها التي يطبعها الموقع برابط موقّع قصير العمر، ويرسمها صورة بعرض 384 نقطة ثم يرسلها إلى الطابعة.
 * فالمطبوع من الجهاز يطابق إيصال الموقع (القالب والشعار وQR الزكاة والعربية) بلا قالب ثانٍ يختلف عنه.
 */
class DevicePrint
{
    /** النوع ← النموذج، وخيارات صفحة الطباعة بمقاس 58 */
    public const KINDS = [
        'invoice' => [Invoice::class, ['format' => 'thermal', 'width' => 58]], // الفاتورة والمرتجع (إشعار دائن)
        'gift-card' => [GiftCard::class, ['format' => '58']],
        'kitchen' => [KitchenTicket::class, ['width' => 58]],
        'session' => [RegisterSession::class, ['width' => 58]], // تقرير إغلاق الوردية (Z)
        'test' => [CashRegister::class, ['device' => 1]], // ورقة تجريبية بمقاس طابعة الجهاز
    ];

    public const DOTS = 384;

    public const MM = 48;

    public const MINUTES = 10;

    /** رابط صفحة الطباعة باسم المستخدم: الصفحة تتحقق من صلاحيته كما لو فتحها من الموقع. copy=reprint لإعادة طباعة الفاتورة */
    public static function url(User $user, string $kind, Model $model, array $query = []): string
    {
        return URL::temporarySignedRoute('device-print', now()->addMinutes(self::MINUTES), [
            'kind' => $kind, 'key' => $model->getRouteKey(), 'u' => $user->public_id,
        ] + self::KINDS[$kind][1] + array_filter($query, fn ($v) => $v !== null && $v !== ''));
    }

    /** ما يرسله الخادم للتطبيق: الرابط ومقاس الرسم */
    public static function payload(User $user, string $kind, Model $model, array $query = []): array
    {
        return [
            'url' => self::url($user, $kind, $model, $query),
            'dots' => self::DOTS,
            'mm' => self::MM,
            'expires_at' => now()->addMinutes(self::MINUTES)->toIso8601String(),
        ];
    }

    /**
     * صفحة الطباعة كما تُرسم على الجهاز: بلا شريط الأدوات ولا الطباعة التلقائية للمتصفح، وخلفية بيضاء،
     * والإيصال من أول الصفحة بعرض المنطقة المطبوعة (48 ملم) فيرسمه التطبيق كما هو.
     */
    public static function html(string $html): string
    {
        $head = '<script>window.print = function () {};</script>';
        $style = '<style id="device-print">'
            .'html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; width: '.self::MM.'mm !important; }'
            .'.toolbar, [data-pd-toolbar], .cutline { display: none !important; }'
            .'.r, .paper { width: '.self::MM.'mm !important; margin: 0 !important; box-shadow: none !important; }'
            .'body:not(:has(.r, .paper)) { padding: 0 2mm !important; box-sizing: border-box; }' // الصفحات بلا إطار إيصال (الورقة التجريبية) بهامش جانبي
            .'</style>';
        $html = preg_replace('/<head(\s[^>]*)?>/i', '$0'.$head, $html, 1) ?? $html;

        return str_ireplace('</head>', $style.'</head>', $html);
    }
}
