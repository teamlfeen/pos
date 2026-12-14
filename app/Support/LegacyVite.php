<?php

namespace App\Support;

use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;

/**
 * @vite مع نسخة CSS للمحركات القديمة (BUG-4064). Tailwind 4 يضع التنسيق كله في كتل @layer، والمحرك الذي لا يدعمها
 * (قبل Chrome 99، مثل WebView 97 في جهاز الكاشير رواء V10 POS) يتجاهلها فتظهر الصفحة بلا تنسيق.
 * البناء (vite.config.js ← legacyCss) يكتب نسخة بلا طبقات وبصيغ مخفَّضة، واسمها في build/legacy-css.json،
 * وهنا تُضاف بعد app.css لهذه المحركات وحدها: المتصفح الحديث لا يحمّلها.
 */
class LegacyVite extends Vite
{
    public const ENTRY = 'resources/css/app.css';

    public function __invoke($entrypoints, $buildDirectory = null)
    {
        $html = parent::__invoke($entrypoints, $buildDirectory);
        $dir = $buildDirectory ?? $this->buildDirectory;
        if ($this->isRunningHot() || ! in_array(self::ENTRY, (array) $entrypoints, true) || ! ($file = $this->legacyFile($dir))) {
            return $html;
        }
        $nonce = $this->cspNonce() ? ' nonce="'.e($this->cspNonce()).'"' : '';
        $href = fn (string $f) => e($this->assetPath($dir.'/'.$f));
        if (! ($dark = $this->legacyFile($dir, '#dark'))) {
            return new HtmlString($html.'<script'.$nonce.'>window.CSSLayerBlockRule||document.write('.Js::from('<link rel="stylesheet" href="'.$href($file).'">').')</script>');
        }
        // نسختان فاتحة وداكنة (TAS-3483، vite.config.js ← legacyCss): تُطبَّق واحدة حسب html.dark، وتتبدّل مع تغيّره (زر الوضع، أو تفضيل النظام)
        $links = '<link rel="stylesheet" href="'.$href($file).'" id="lfLegacyL"><link rel="stylesheet" href="'.$href($dark).'" id="lfLegacyD" media="not all">';

        return new HtmlString($html.'<script'.$nonce.'>if(!window.CSSLayerBlockRule){document.write('.Js::from($links).');(function(h){'
            .'function s(){var d=h.classList.contains("dark");document.getElementById("lfLegacyL").media=d?"not all":"all";document.getElementById("lfLegacyD").media=d?"all":"not all"}'
            .'s();new MutationObserver(s).observe(h,{attributes:true,attributeFilter:["class"]})})(document.documentElement)}</script>');
    }

    /** مسار النسخة القديمة من آخر بناء (null إن لم تُبنَ)؛ ‎#dark للنسخة الداكنة */
    protected function legacyFile(string $buildDirectory, string $variant = ''): ?string
    {
        $path = public_path($buildDirectory.'/legacy-css.json');
        $map = once(fn () => is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : []);

        return $map[self::ENTRY.$variant] ?? null;
    }
}
