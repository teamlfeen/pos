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
        if ($this->isRunningHot() || ! in_array(self::ENTRY, (array) $entrypoints, true) || ! ($file = $this->legacyFile($buildDirectory ?? $this->buildDirectory))) {
            return $html;
        }
        $href = $this->assetPath(($buildDirectory ?? $this->buildDirectory).'/'.$file);
        $nonce = $this->cspNonce() ? ' nonce="'.e($this->cspNonce()).'"' : '';
        $link = '<link rel="stylesheet" href="'.e($href).'">';

        return new HtmlString($html.'<script'.$nonce.'>window.CSSLayerBlockRule||document.write('.Js::from($link).')</script>');
    }

    /** مسار النسخة القديمة من آخر بناء (null إن لم تُبنَ) */
    protected function legacyFile(string $buildDirectory): ?string
    {
        $path = public_path($buildDirectory.'/legacy-css.json');

        return once(fn () => is_file($path) ? (json_decode((string) file_get_contents($path), true)[self::ENTRY] ?? null) : null);
    }
}
