<?php

namespace App\Support;

use App\Models\Establishment;
use Illuminate\Http\Request;

/**
 * تخصيص مظهر المنشأة (TAS-2724): متغيرات جاهزة (اللون الأساسي والخلفية للفاتح والداكن، والخط) وCSS متقدم اختياري.
 * يُحفظ في establishments.settings.theme ويُحقن في تخطيط لوحة التحكم ونقطة البيع فقط (x-layouts.app)، لا في /admin.
 * لا JavaScript إطلاقًا، والـ CSS يُنقّى في الخادم عند الحفظ وعند الحقن.
 */
class CustomTheme
{
    public const MAX_CSS = 20000;

    /** القيم الافتراضية للهوية (أبيض وأسود) كما في resources/css/app.css */
    public const DEFAULTS = [
        'light' => ['primary' => '#09090b', 'background' => '#fafafa'],
        'dark' => ['primary' => '#fafafa', 'background' => '#0a0a0a'],
    ];

    /** الخطوط المتاحة: Cairo مضمّن في النظام، والباقي خطوط الجهاز (لا تحميل من مصدر خارجي) */
    public const FONTS = [
        'cairo' => ['Cairo', "'Cairo', 'Segoe UI', Tahoma, 'Noto Sans Arabic', system-ui, sans-serif"],
        'system' => ['خط الجهاز', "system-ui, -apple-system, 'Segoe UI', 'Noto Sans Arabic', 'Geeza Pro', sans-serif"],
        'tahoma' => ['Tahoma', "Tahoma, 'Segoe UI', 'Geeza Pro', sans-serif"],
        'arial' => ['Arial', "Arial, 'Helvetica Neue', 'Geeza Pro', sans-serif"],
        'naskh' => ['خط النسخ', "'Noto Naskh Arabic', 'Traditional Arabic', 'Times New Roman', 'Geeza Pro', serif"],
    ];

    public const SESSION_OFF = 'custom_css_off';

    /** الإعدادات المحفوظة بعد إكمالها بالافتراضي */
    public static function settings(?Establishment $est): array
    {
        $t = $est?->settings['theme'] ?? [];
        $out = ['font' => isset(self::FONTS[$t['font'] ?? '']) ? $t['font'] : 'cairo', 'css' => (string) ($t['css'] ?? '')];
        foreach (self::DEFAULTS as $mode => $colors) {
            foreach ($colors as $key => $default) {
                $v = $t[$mode][$key] ?? null;
                $out[$mode][$key] = is_string($v) && self::isColor($v) ? strtolower($v) : $default;
            }
        }

        return $out;
    }

    /** عدد الإعدادات المختلفة عن الافتراضي (للبطاقة في صفحة الإعدادات) */
    public static function changes(?Establishment $est): int
    {
        if (empty($est?->settings['theme'])) {
            return 0;
        }
        $s = self::settings($est);
        $n = ($s['font'] !== 'cairo') + (trim($s['css']) !== '');
        foreach (self::DEFAULTS as $mode => $colors) {
            foreach ($colors as $key => $default) {
                $n += $s[$mode][$key] !== $default;
            }
        }

        return $n;
    }

    public static function isColor(string $v): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $v);
    }

    /**
     * أخطاء الكود المتقدم (فارغة = مقبول). الفحص على نسخة مطبّعة: بلا تعليقات، وبفك ترميز \XX، وبحروف صغيرة،
     * فلا تمر الحيل مثل \75rl( أو @im\70ort.
     */
    public static function violations(string $css): array
    {
        $errors = [];
        if (mb_strlen($css) > self::MAX_CSS) {
            $errors[] = __('الكود أطول من :n حرف.', ['n' => number_format(self::MAX_CSS)]);
        }
        $n = self::normalize($css);
        if (str_contains($n, '<')) {
            $errors[] = __('الرمز < غير مسموح (ومنه </style> وأي وسم HTML).');
        }
        foreach ([
            '/@import/' => __('@import غير مسموح: لا يُحمّل كود من مصدر آخر.'),
            '/expression ?\(/' => __('expression() غير مسموح.'),
            '/javascript ?:/' => __('javascript: غير مسموح.'),
            '/vbscript ?:/' => __('vbscript: غير مسموح.'),
            '/(?<![\w-])behavior ?:/' => __('الخاصية behavior غير مسموحة.'),
            '/-moz-binding/' => __('الخاصية -moz-binding غير مسموحة.'),
            '/image-set ?\(/' => __('image-set() غير مسموح، استعمل url() بمسار داخل النظام.'),
            '/(?<![\w-])src ?\(/' => __('src() غير مسموح، استعمل url() بمسار داخل النظام.'),
        ] as $pattern => $msg) {
            if (preg_match($pattern, $n)) {
                $errors[] = $msg;
            }
        }
        preg_match_all('/url\(\s*([^)]*)\)?/', $n, $m);
        foreach ($m[1] as $target) {
            if (! self::allowedUrl(trim($target, " \t\n\r\"'"))) {
                $errors[] = __('الرابط «:url» غير مسموح: url() يقبل مسارًا داخل النظام (مثل /storage/…) أو صورة data:image فقط.', ['url' => mb_strimwidth(trim($target, " \t\n\r\"'"), 0, 60, '…')]);
            }
        }

        return array_values(array_unique($errors));
    }

    /** مسار داخل النظام (بلا بروتوكول ولا //) أو صورة مضمّنة */
    private static function allowedUrl(string $u): bool
    {
        if (preg_match('#^data:image/(png|jpe?g|gif|webp|svg\+xml)[;,]#', $u)) {
            return true;
        }

        return $u !== '' && ! str_contains($u, ':') && ! str_starts_with($u, '//') && ! str_contains($u, '\\');
    }

    private static function normalize(string $css): string
    {
        $css = str_replace("\0", '', $css);
        $css = preg_replace('#/\*.*?(\*/|$)#s', '', $css);
        // فك ترميز CSS: \3c أو \00003C (مع مسافة اختيارية بعده)، ثم \X = X
        $css = preg_replace_callback('/\\\\([0-9a-fA-F]{1,6})\s?/', fn ($m) => mb_chr(hexdec($m[1]) ?: 0xFFFD) ?: '', $css);
        $css = preg_replace('/\\\\(.)/s', '$1', $css);

        return strtolower(preg_replace('/\s+/', ' ', $css));
    }

    /** هل التخصيص معطّل لهذه الجلسة؟ ?nocss=1 يعطله حتى ?nocss=0 (لإصلاح تخصيص يكسر الواجهة) */
    public static function off(Request $request): bool
    {
        if ($request->query->has('nocss') && $request->hasSession()) {
            $request->boolean('nocss') ? $request->session()->put(self::SESSION_OFF, true) : $request->session()->forget(self::SESSION_OFF);
        }

        return $request->boolean('nocss') || ($request->hasSession() && $request->session()->get(self::SESSION_OFF, false));
    }

    /** الـ CSS الذي يُحقن في الصفحة (null = لا تخصيص) */
    public static function css(?Establishment $est): ?string
    {
        if (! $est || empty($est->settings['theme'])) {
            return null;
        }
        $s = self::settings($est);
        $out = [];
        foreach (['light' => ':root', 'dark' => '.dark'] as $mode => $sel) {
            ['primary' => $p, 'background' => $bg] = $s[$mode];
            $d = self::DEFAULTS[$mode];
            if ($p !== $d['primary']) {
                $edge = $mode === 'light' ? '#000' : '#fff';
                $soft = $mode === 'light' ? '#fff' : '#000';
                $out[] = "$sel{--color-brand-600:$p;--color-brand-700:color-mix(in srgb,$p 82%,$edge);--color-brand-500:color-mix(in srgb,$p 70%,$soft);"
                    ."--color-brand-100:color-mix(in srgb,$p 16%,$soft);--color-brand-50:color-mix(in srgb,$p 8%,$soft);--color-on-brand:".self::onColor($p).'}';
            }
            if ($bg !== $d['background']) {
                // الجسم وشريط عنوان الصفحة الثابت (#pageHead) بلون الخلفية نفسه
                $out[] = ($mode === 'light' ? 'body,#pageHead' : '.dark body,.dark #pageHead').'{background-color:'.$bg.'}';
            }
        }
        if ($s['font'] !== 'cairo') {
            $out[] = ":root{--font-sans:'SaudiRiyal', ".self::FONTS[$s['font']][1].'}';
        }
        // يُعاد الفحص عند الحقن أيضًا: كود محفوظ قبل تشديد القواعد لا يُحقن
        if (trim($s['css']) !== '' && self::violations($s['css']) === []) {
            $out[] = $s['css'];
        }

        return $out ? implode("\n", $out) : null;
    }

    /** لون النص فوق اللون الأساسي: أسود على الفاتح وأبيض على الداكن */
    public static function onColor(string $hex): string
    {
        return self::luminance($hex) > 0.45 ? '#09090b' : '#ffffff';
    }

    public static function contrast(string $a, string $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $c = array_map(function ($i) use ($hex) {
            $v = hexdec(substr($hex, $i, 2)) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, [1, 3, 5]);

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }
}
