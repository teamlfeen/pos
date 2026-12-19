<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * سكربتات الصفحات على محركات الويب القديمة (TAS-3483). أجهزة الكاشير بأندرويد 9 و10 قد تبقى على WebView 69 إلى 110،
 * والسكربتات المضمّنة في Blade وسمات الأحداث (onclick…) تستخدم ?. و?? و||= وغيرها، فيرفض المحرك القديم السكربت كله.
 * لهذه المحركات وحدها تُخفَّض الصيغة على الخادم بملف esbuild التنفيذي (لا يحتاج node)، ويُحفظ الناتج ببصمة النص،
 * وتُحقن بدائل الدوال الحديثة الناقصة (resources/js/legacy/polyfills.js). المتصفح الحديث يأخذ الصفحة كما هي.
 * الحزم (Vite) مبنية أصلًا بهدف chrome69 (vite.config.js).
 */
class LegacyScripts
{
    /** هدف الصيغة: أقدم محرك ندعمه، وهو حد التنسيق نفسه (build/legacy-css.json). (بلا هدف Safari: esbuild لا يخفّض التفكيك لما قبل Safari 15، وSafari 14 يفهم صيغة Chrome 69) */
    public const TARGET = 'chrome69,firefox68';

    /** المحرك أقدم من الهدف الحديث لـ Vite 8 (baseline-widely-available) */
    public const MODERN = ['chrome' => 111, 'firefox' => 114, 'safari' => 16.4];

    private const CACHE_DIR = 'framework/legacy-js';

    /** المتصفح يحتاج النسخة المخفّضة؟ (من رمز المتصفح، وإن تعذّر تمييزه فهو حديث) */
    public static function needed(Request|string|null $agent): bool
    {
        $ua = $agent instanceof Request ? (string) $agent->userAgent() : (string) $agent;
        if (preg_match('/(?:iPhone|iPad|iPod).*? OS (\d+)_(\d+)/', $ua, $m)) {
            return (float) "$m[1].$m[2]" < self::MODERN['safari'];
        }
        if (preg_match('/(?:Chrome|Chromium|CriOS)\/(\d+)/', $ua, $m)) {
            return (int) $m[1] < self::MODERN['chrome'];
        }
        if (preg_match('/Firefox\/(\d+)/', $ua, $m)) {
            return (int) $m[1] < self::MODERN['firefox'];
        }
        if (str_contains($ua, 'Safari/') && preg_match('/Version\/(\d+)(?:\.(\d+))?/', $ua, $m)) {
            return (float) ($m[1].'.'.($m[2] ?? 0)) < self::MODERN['safari'];
        }

        return false;
    }

    /** ملف esbuild التنفيذي: المتغير، ثم صورة الخادم، ثم حزمة npm المحلية (null إن لم يوجد، أو ESBUILD_BINARY=none) */
    public static function binary(): ?string
    {
        if (config('app.esbuild') === 'none') {
            return null;
        }

        return once(function () {
            $candidates = array_merge(
                array_filter([config('app.esbuild')]),
                ['/usr/local/bin/esbuild'],
                glob(base_path('node_modules/@esbuild/*/bin/esbuild')) ?: [],
            );
            foreach ($candidates as $path) {
                if (is_file($path) && is_executable($path)) {
                    return $path;
                }
            }

            return null;
        });
    }

    /** الصفحة بسكربتات مخفّضة وبدائل الدوال. بلا esbuild تبقى الصفحة كما هي (وتبقى البدائل) */
    public function lower(string $html): string
    {
        $scripts = [];
        $html = preg_replace_callback('#(<script\b([^>]*)>)(.*?)(</script\s*>)#is', function ($m) use (&$scripts) {
            $key = "\x00LS".count($scripts)."\x00";
            $scripts[$key] = $this->isClassic($m[2]) && trim($m[3]) !== '' ? $m[1].$this->script($m[3]).$m[4] : $m[0];

            return $key;
        }, $html) ?? $html;

        $html = $this->handlers($html);
        $html = strtr($html, $scripts);

        return $this->injectPolyfills($html);
    }

    /** سكربت ينفّذه المتصفح (لا ملف خارجي ولا بيانات JSON) */
    private function isClassic(string $attrs): bool
    {
        if (preg_match('/\bsrc\s*=/i', $attrs)) {
            return false;
        }
        if (! preg_match('/\btype\s*=\s*["\']?([^"\'\s>]+)/i', $attrs, $m)) {
            return true;
        }

        return in_array(strtolower($m[1]), ['text/javascript', 'application/javascript', 'module'], true);
    }

    private function script(string $code): string
    {
        return $this->cached($code, fn () => $this->esbuild($code)) ?? $code;
    }

    /**
     * سمات الأحداث: كل قيمة فيها صيغة حديثة تُغلَّف دالةً وتُخفَّض دفعة واحدة للصفحة كلها،
     * ثم تُعاد جسمًا لكل سمة. القيمة نص HTML، فتُفك ترميزها قبل التحويل وتُرمَّز بعده.
     */
    private function handlers(string $html): string
    {
        $pattern = '#(\son[a-z]+\s*=\s*)(["\'])(.*?)\2#is';
        if (! preg_match_all($pattern, $html, $all, PREG_SET_ORDER)) {
            return $html;
        }

        $todo = [];
        foreach ($all as $m) {
            $code = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/\?\.|\?\?|\|\|=|&&=|\*\*/', $code) && ! array_key_exists($code, $todo)) {
                $todo[$code] = $this->fromCache('h'.$code);
            }
        }
        $missing = array_keys(array_filter($todo, fn ($v) => $v === null));
        if ($missing && self::binary()) {
            $todo = array_merge($todo, $this->lowerHandlers($missing));
        }
        $todo = array_filter($todo, fn ($v) => $v !== null);
        if (! $todo) {
            return $html;
        }

        return preg_replace_callback($pattern, function ($m) use ($todo) {
            $code = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (! isset($todo[$code])) {
                return $m[0];
            }

            return $m[1].$m[2].htmlspecialchars($todo[$code], ENT_QUOTES | ENT_HTML5, 'UTF-8', false).$m[2];
        }, $html) ?? $html;
    }

    /** @param list<string> $codes @return array<string, ?string> */
    private function lowerHandlers(array $codes): array
    {
        $src = '';
        foreach ($codes as $i => $code) {
            $src .= "__lf($i, function(event) {\n$code\n});\n";
        }
        $out = $this->esbuild($src);
        $result = [];
        if ($out !== null && preg_match_all('/^__lf\((\d+), function\(event\) \{\n(.*?)\n\}\);$/ms', $out, $parts, PREG_SET_ORDER) && count($parts) === count($codes)) {
            foreach ($parts as $p) {
                $result[$codes[(int) $p[1]]] = $this->body($p[2]);
            }
        } else {
            // نص واحد فيه خطأ يُفشل الدفعة: كل سمة وحدها، والمعطوبة تبقى كما هي
            foreach ($codes as $code) {
                $one = $this->esbuild("__lf(0, function(event) {\n$code\n});\n");
                $result[$code] = $one !== null && preg_match('/^__lf\(0, function\(event\) \{\n(.*?)\n\}\);$/ms', $one, $p) ? $this->body($p[1]) : null;
            }
        }
        foreach ($result as $code => $lowered) {
            if ($lowered !== null) {
                $this->toCache('h'.$code, $lowered);
            }
        }

        return $result;
    }

    /** جسم الدالة بلا المسافة البادئة التي يضيفها esbuild */
    private function body(string $code): string
    {
        return implode("\n", array_map(fn ($l) => preg_replace('/^  /', '', $l), explode("\n", $code)));
    }

    private function cached(string $code, callable $make): ?string
    {
        if (($hit = $this->fromCache('s'.$code)) !== null) {
            return $hit;
        }
        $out = self::binary() ? $make() : null;
        if ($out !== null) {
            $this->toCache('s'.$code, $out);
        }

        return $out;
    }

    private function cachePath(string $key): string
    {
        return storage_path(self::CACHE_DIR.'/'.sha1(self::TARGET.$key).'.js');
    }

    private function fromCache(string $key): ?string
    {
        $path = $this->cachePath($key);
        if (! is_file($path)) {
            return null;
        }
        @touch($path); // المستعمل يبقى، والقديم يحذفه legacy-js:prune

        return (string) file_get_contents($path);
    }

    private function toCache(string $key, string $code): void
    {
        File::ensureDirectoryExists(storage_path(self::CACHE_DIR));
        $path = $this->cachePath($key);
        $tmp = $path.'.'.getmypid();
        if (@file_put_contents($tmp, $code) !== false) {
            @rename($tmp, $path);
        }
    }

    /** الصيغة المخفّضة، أو null إن تعذّر التحويل (خطأ في النص أو صيغة لا تُخفَّض) */
    private function esbuild(string $code): ?string
    {
        $proc = @proc_open([self::binary(), '--target='.self::TARGET, '--log-level=error', '--charset=utf8'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        if (! is_resource($proc)) {
            return null;
        }
        fwrite($pipes[0], $code);
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($proc) !== 0 || $out === false) {
            Log::warning('legacy-js: esbuild failed', ['error' => mb_substr((string) $err, 0, 1200)]);

            return null;
        }

        return rtrim($out, "\n");
    }

    /** البدائل في أول <head> قبل أي سكربت */
    private function injectPolyfills(string $html): string
    {
        $tag = '<script>'.self::polyfills().'</script>';
        if (preg_match('#<head\b[^>]*>#i', $html, $m, PREG_OFFSET_CAPTURE)) {
            $at = $m[0][1] + strlen($m[0][0]);

            return substr($html, 0, $at).$tag.substr($html, $at);
        }

        return $html;
    }

    public static function polyfills(): string
    {
        return once(fn () => trim((string) file_get_contents(resource_path('js/legacy/polyfills.js'))));
    }

    /** حذف الملفات المحوّلة التي لم تُستعمل منذ $days يومًا (النسخ ذات البيانات المتغيرة لا تتكرر) */
    public static function prune(int $days = 7): int
    {
        $dir = storage_path(self::CACHE_DIR);
        $n = 0;
        foreach (is_dir($dir) ? (glob($dir.'/*.js') ?: []) : [] as $file) {
            if (filemtime($file) < time() - $days * 86400 && @unlink($file)) {
                $n++;
            }
        }

        return $n;
    }
}
