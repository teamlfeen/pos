<?php

// صفحة HTML برسوم أختام بطاقة الولاء لتصويرها PNG (TAS-3944): php resources/stamp-art/render.php > /path/stamps.html
// ثم: node resources/gift-art/render.mjs /path/stamps.html resources/stamp-art
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Wallet\StampArt;

$items = '';
foreach (array_keys(StampArt::ICONS) as $k) {
    // أبيض على شفاف بمقاس 300 (render.mjs يصوّر بكثافة 1.5)
    $items .= '<div id="'.$k.'" style="width:200px;height:200px"><svg viewBox="0 0 100 100">'.StampArt::svg($k).'</svg></div>';
}
echo '<!DOCTYPE html><html><head><style>body{margin:0;background:transparent}div{color:#fff}svg{display:block;width:100%;height:100%}</style></head><body>'.$items.'</body></html>';
