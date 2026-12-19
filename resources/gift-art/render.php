<?php

// صفحة HTML بكل رسوم بطاقة الهدية لتصويرها PNG (TAS-3283): php resources/gift-art/render.php > /path/art.html
// ثم: node resources/gift-art/render.mjs /path/art.html resources/gift-art
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\GiftCardArt;

$items = '';
foreach (GiftCardArt::keys() as $k) {
    // face/strip بيضاء على شفاف (وجه البطاقة الأسود وشريط المحفظة)، وhero سوداء (الإيصال الحراري)
    $items .= '<div class="w" id="'.$k.'-face-left" style="width:856px;height:540px">'.GiftCardArt::face($k, 'left').'</div>'
        .'<div class="w" id="'.$k.'-face-right" style="width:856px;height:540px">'.GiftCardArt::face($k, 'right').'</div>'
        .'<div class="w" id="'.$k.'-strip" style="width:750px;height:288px">'.GiftCardArt::strip($k).'</div>'
        .'<div class="b" id="'.$k.'-hero" style="width:300px;height:300px">'.GiftCardArt::heroSvg($k).'</div>';
}
echo '<!DOCTYPE html><html><head><style>body{margin:0;background:transparent}.w{color:#fff}.b{color:#000}.w,.b{margin:4px}svg{display:block;width:100%;height:100%}</style></head><body>'.$items.'</body></html>';
