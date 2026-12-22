<?php

namespace App\Support;

use App\Models\CashRegister;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\OnlineOrder;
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
        // طلب المتجر (TAS-3779): ورقة التجهيز، والبوليصة (صفحتنا 100×150 مصغّرة لعرض الورق، أو ملف PDF الشركة يرسمه التطبيق)
        'pick-list' => [OnlineOrder::class, ['format' => 'thermal', 'width' => 58]],
        'waybill' => [OnlineOrder::class, []],
    ];

    public const DOTS = 384;

    public const MM = 48;

    public const MINUTES = 10;

    /**
     * مقاسات الطباعة من التطبيق (TAS-3385): 58 لطابعة الجهاز وطابعات الشبكة الصغيرة، و80 لطابعات الإيصالات على الشبكة
     * (المنطقة المطبوعة 72 ملم = 576 نقطة)، وa4 لـ AirPrint وطباعة النظام. المقاس ← [النقاط، عرض المنطقة المطبوعة بالملم]
     */
    public const SIZES = ['58' => [self::DOTS, self::MM], '80' => [576, 72], 'a4' => [0, 210], '100' => [800, 100]];

    /** طابعة الملصقات 100 ملم (طابعة البوليصات في التطبيق، TAS-3840): للبوليصة وقائمة التجهيز فقط، وغيرهما بعرض 80 */
    public const LABEL_KINDS = ['waybill', 'pick-list'];

    /** القوالب التي لها A4؛ الباقي (تذكرة المطبخ، وتقرير الوردية، والورقة التجريبية) يُطبع بعرض 80 */
    public const A4_KINDS = ['invoice', 'gift-card', 'pick-list'];

    /** المقاس الذي يُطبع به النوع: المطلوب إن كان للقالب، وإلا 80، وبلا طلب 58 */
    public static function size(string $kind, ?string $size): string
    {
        $size = isset(self::SIZES[(string) $size]) ? (string) $size : '58';

        return ($size === 'a4' && ! in_array($kind, self::A4_KINDS, true)) || ($size === '100' && ! in_array($kind, self::LABEL_KINDS, true)) ? '80' : $size;
    }

    /** خيارات صفحة الطباعة للنوع بالمقاس */
    public static function options(string $kind, string $size): array
    {
        if ($size === '58') {
            return self::KINDS[$kind][1];
        }

        return match ($kind) {
            'invoice', 'pick-list' => $size === 'a4' ? ['format' => 'a4'] : ['format' => 'thermal', 'width' => 80],
            'gift-card' => ['format' => $size],
            'test' => ['device' => 1, 'width' => 80],
            'waybill' => [],
            default => ['width' => 80],
        } + ['size' => $size];
    }

    /** رابط صفحة الطباعة باسم المستخدم: الصفحة تتحقق من صلاحيته كما لو فتحها من الموقع. copy=reprint لإعادة طباعة الفاتورة */
    public static function url(User $user, string $kind, Model $model, array $query = [], string $size = '58'): string
    {
        return URL::temporarySignedRoute('device-print', now()->addMinutes(self::MINUTES), [
            'kind' => $kind, 'key' => $model->getRouteKey(), 'u' => $user->public_id,
        ] + self::options($kind, $size) + array_filter($query, fn ($v) => $v !== null && $v !== ''));
    }

    /** ما يرسله الخادم للتطبيق: الرابط ومقاس الرسم */
    public static function payload(User $user, string $kind, Model $model, array $query = [], string $size = '58'): array
    {
        [$dots, $mm] = self::SIZES[$size];

        return [
            // ملف PDF من شركة الشحن: يُنزّله التطبيق ويرسم صفحاته بعرض الورق بدل رسم صفحة HTML
            'pdf' => $kind === 'waybill' && $model instanceof OnlineOrder && self::pdfLabel($model),
            'url' => self::url($user, $kind, $model, $query, $size),
            'dots' => $dots,
            'mm' => $mm,
            'size' => $size,
            'expires_at' => now()->addMinutes(self::MINUTES)->toIso8601String(),
        ];
    }

    /** بوليصة الطلب ملف PDF (محفوظ عندنا أو على رابط الشركة) لا صفحتنا */
    public static function pdfLabel(OnlineOrder $order): bool
    {
        return (bool) $order->label_path;
    }

    /**
     * صفحة الطباعة كما تُرسم على الجهاز: بلا شريط الأدوات ولا الطباعة التلقائية للمتصفح، وخلفية بيضاء،
     * والإيصال من أول الصفحة بعرض المنطقة المطبوعة (48 أو 72 ملم) فيرسمه التطبيق كما هو، وصفحة A4 كما هي.
     */
    public static function html(string $html, string $size = '58', string $kind = ''): string
    {
        $head = '<script>window.print = function () {};</script>';
        if ($size === 'a4') {
            // A4 لنافذة الطباعة في الجهاز: الصفحة كما هي بلا شريط الأدوات
            $style = '<style id="device-print">.toolbar, [data-pd-toolbar], .cutline { display: none !important; } html, body { background: #fff !important; }</style>';
        } else {
            $mm = self::SIZES[$size][1] ?? self::MM;
            $style = '<style id="device-print">'
                .'html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; width: '.$mm.'mm !important; }'
                .'.toolbar, [data-pd-toolbar], .cutline { display: none !important; }'
                .'.r, .paper { width: '.$mm.'mm !important; margin: 0 !important; box-shadow: none !important; }'
                .'body:not(:has(.r, .paper, .l)) { padding: 0 2mm !important; box-sizing: border-box; }' // الصفحات بلا إطار إيصال (الورقة التجريبية) بهامش جانبي
                // البوليصة 100×150 ملم مصغّرة إلى عرض المنطقة المطبوعة
                .($kind === 'waybill' ? '.l { zoom: '.round($mm / 100, 2).'; } @page { size: '.$mm.'mm auto; margin: 0; }' : '')
                .'</style>';
        }
        $html = preg_replace('/<head(\s[^>]*)?>/i', '$0'.$head, $html, 1) ?? $html;

        return str_ireplace('</head>', $style.'</head>', $html);
    }
}
