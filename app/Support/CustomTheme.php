<?php

namespace App\Support;

use App\Models\Establishment;
use Illuminate\Http\Request;

/**
 * تخصيص مظهر المنشأة (TAS-2724، TAS-2732): رموز ألوان لكل وضع (TOKENS) تُبنى منها متغيرات الواجهة كلها، وقوالب جاهزة،
 * وتصدير القالب واستيراده بـ JSON، والخط، وCSS متقدم اختياري.
 * يُحفظ في establishments.settings.theme ويُحقن في تخطيط لوحة التحكم ونقطة البيع (x-layouts.app)، لا في /admin.
 * وللمتجر الإلكتروني والمنيو مظهر مستقل أو موروث (SURFACES، TAS-2731) يُحقن في صفحاتهما العامة.
 * لا JavaScript إطلاقًا، والـ CSS يُنقّى في الخادم عند الحفظ وعند الحقن.
 */
class CustomTheme
{
    public const MAX_CSS = 20000;

    public const SCHEMA = 'lfeen-pos/theme@1';

    /** ملفات السمات المصدَّرة قبل اعتماد اسم لفين (TAS-3096) */
    public const LEGACY_SCHEMAS = ['sabeel-pos/theme@1'];

    /** رموز الألوان لكل وضع. الأساسي والخلفية إجباريان، والباقي null = يُشتق تلقائيًا بتباين مقروء */
    public const TOKENS = ['primary', 'secondary', 'background', 'surface', 'sidebar', 'border', 'text', 'muted'];

    public const REQUIRED = ['primary', 'background'];

    /** القيم الافتراضية للهوية (أبيض وأسود) كما في resources/css/app.css */
    public const DEFAULTS = [
        'light' => ['primary' => '#09090b', 'secondary' => '#e11d48', 'background' => '#fafafa', 'surface' => '#ffffff', 'sidebar' => '#ffffff', 'border' => '#e4e4e7', 'text' => '#18181b', 'muted' => '#71717a'],
        'dark' => ['primary' => '#fafafa', 'secondary' => '#fda4af', 'background' => '#0a0a0a', 'surface' => '#18181b', 'sidebar' => '#18181b', 'border' => '#27272a', 'text' => '#f4f4f5', 'muted' => '#a1a1aa'],
    ];

    /**
     * قوالب جاهزة: الأساسي والثانوي والخلفية والسطح والشريط لكل وضع، والحدود والنص والنص الثانوي تُشتق تلقائيًا
     * (والثانوي الغائب يُشتق من الأساسي).
     * الشريط الجانبي الداكن في الوضع الفاتح مقصود في بعضها (ويُحسب نصه تلقائيًا).
     */
    public const PRESETS = [
        'neutral' => ['name' => 'محايد', 'light' => ['primary' => '#09090b', 'background' => '#fafafa', 'surface' => '#ffffff', 'sidebar' => '#ffffff'], 'dark' => ['primary' => '#fafafa', 'background' => '#0a0a0a', 'surface' => '#18181b', 'sidebar' => '#18181b']],
        'emerald' => ['name' => 'زمردي', 'light' => ['primary' => '#047857', 'secondary' => '#b45309', 'background' => '#f3f7f5', 'surface' => '#ffffff', 'sidebar' => '#064e3b'], 'dark' => ['primary' => '#34d399', 'secondary' => '#fbbf24', 'background' => '#06110d', 'surface' => '#0d1f19', 'sidebar' => '#0a1813']],
        'navy' => ['name' => 'أزرق داكن', 'light' => ['primary' => '#1e3a8a', 'secondary' => '#c2410c', 'background' => '#f3f5fa', 'surface' => '#ffffff', 'sidebar' => '#0f1d3d'], 'dark' => ['primary' => '#93b4ff', 'secondary' => '#fdba74', 'background' => '#070b16', 'surface' => '#101828', 'sidebar' => '#0b1220']],
        'brown' => ['name' => 'بني دافئ', 'light' => ['primary' => '#7c4a2d', 'secondary' => '#a16207', 'background' => '#f6f1ea', 'surface' => '#fffdf9', 'sidebar' => '#fffdf9'], 'dark' => ['primary' => '#dba97e', 'secondary' => '#facc15', 'background' => '#13100c', 'surface' => '#1f1913', 'sidebar' => '#1a1510']],
        'maroon' => ['name' => 'عنابي', 'light' => ['primary' => '#8b1e3f', 'secondary' => '#a16207', 'background' => '#f8f3f4', 'surface' => '#ffffff', 'sidebar' => '#4a0f22'], 'dark' => ['primary' => '#f29ab4', 'secondary' => '#fcd34d', 'background' => '#13090c', 'surface' => '#1f1116', 'sidebar' => '#190d12']],
        'rose' => ['name' => 'وردي ترابي', 'light' => ['primary' => '#9c4f4f', 'secondary' => '#4f6f52', 'background' => '#f6efed', 'surface' => '#fffaf9', 'sidebar' => '#6a4444'], 'dark' => ['primary' => '#e3a6a6', 'secondary' => '#a3c4a6', 'background' => '#140e0e', 'surface' => '#221818', 'sidebar' => '#1c1414']],
        'sand' => ['name' => 'ذهبي رملي', 'light' => ['primary' => '#8a6a1f', 'secondary' => '#1e40af', 'background' => '#f8f5ec', 'surface' => '#fffefa', 'sidebar' => '#fffefa'], 'dark' => ['primary' => '#e2c06b', 'secondary' => '#93c5fd', 'background' => '#12100a', 'surface' => '#1d1a10', 'sidebar' => '#18150d']],
        'olive' => ['name' => 'زيتي', 'light' => ['primary' => '#4d5b23', 'secondary' => '#9a3412', 'background' => '#f4f5ee', 'surface' => '#ffffff', 'sidebar' => '#2f3816'], 'dark' => ['primary' => '#b8ca7d', 'secondary' => '#fdba74', 'background' => '#0e100a', 'surface' => '#181b11', 'sidebar' => '#14170e']],
        'teal' => ['name' => 'فيروزي', 'light' => ['primary' => '#0f766e', 'secondary' => '#c2410c', 'background' => '#f2f7f7', 'surface' => '#ffffff', 'sidebar' => '#ffffff'], 'dark' => ['primary' => '#5eead4', 'secondary' => '#fb923c', 'background' => '#061312', 'surface' => '#0d1f1d', 'sidebar' => '#0a1918']],
        'violet' => ['name' => 'بنفسجي', 'light' => ['primary' => '#6d28d9', 'secondary' => '#db2777', 'background' => '#f6f4fb', 'surface' => '#ffffff', 'sidebar' => '#2e1065'], 'dark' => ['primary' => '#c4b5fd', 'secondary' => '#f9a8d4', 'background' => '#0c0814', 'surface' => '#171124', 'sidebar' => '#120d1d']],
        'coffee' => ['name' => 'قهوة', 'light' => ['primary' => '#4b2e1f', 'secondary' => '#a16207', 'background' => '#f5efe8', 'surface' => '#fffaf5', 'sidebar' => '#2b1a11'], 'dark' => ['primary' => '#d6b08c', 'secondary' => '#f0c36d', 'background' => '#120d09', 'surface' => '#1f1711', 'sidebar' => '#18110c']],
        'sky' => ['name' => 'أزرق سماوي', 'light' => ['primary' => '#0369a1', 'secondary' => '#c2410c', 'background' => '#f3f8fb', 'surface' => '#ffffff', 'sidebar' => '#ffffff'], 'dark' => ['primary' => '#7dd3fc', 'secondary' => '#fdba74', 'background' => '#06101a', 'surface' => '#0d1a27', 'sidebar' => '#0a1520']],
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

    /** وصف الرموز (في الواجهة وفي ملف التصدير) */
    public static function tokenLabels(): array
    {
        return [
            'primary' => [__('اللون الأساسي'), __('الأزرار الرئيسية والعناصر المختارة. ولون النص فوقه يُختار تلقائيًا.')],
            'secondary' => [__('اللون الثانوي'), __('شارات الخصم والروابط البارزة وأقسام الصفحات في المتجر. و«تلقائي» يشتقه من الأساسي.')],
            'background' => [__('الخلفية'), __('خلفية الصفحات وشريط العنوان ورؤوس الجداول.')],
            'surface' => [__('السطح'), __('البطاقات والنوافذ والقوائم المنسدلة والحقول.')],
            'sidebar' => [__('الشريط الجانبي والعلوي'), __('القائمة الجانبية والشريط العلوي. ونصه يُحسب تلقائيًا ليبقى مقروءًا.')],
            'border' => [__('الحدود'), __('حدود البطاقات والجداول والحقول والفواصل.')],
            'text' => [__('النص'), __('العناوين والنص الأساسي.')],
            'muted' => [__('النص الثانوي'), __('الشروح والتسميات والأرقام الثانوية.')],
        ];
    }

    /** الإعدادات المحفوظة: الرموز (null = تلقائي) والخط والكود */
    public static function settings(?Establishment $est): array
    {
        return self::clean($est?->settings['theme'] ?? []);
    }

    /** يكمل مصفوفة قالب ويطبّعها (بلا تحقق صارم: القيمة غير الصالحة تُهمل) */
    public static function clean(array $t): array
    {
        $out = ['font' => isset(self::FONTS[$t['font'] ?? '']) ? $t['font'] : 'cairo', 'css' => (string) ($t['css'] ?? '')];
        foreach (self::DEFAULTS as $mode => $defaults) {
            foreach (self::TOKENS as $key) {
                $v = $t[$mode][$key] ?? null;
                $v = is_string($v) && self::isColor($v) ? strtolower($v) : null;
                $out[$mode][$key] = $v ?? (in_array($key, self::REQUIRED, true) ? $defaults[$key] : null);
            }
        }

        return $out;
    }

    /** هل القالب مطابق للافتراضي (فلا يُحفظ ولا يُحقن شيء)؟ */
    public static function isDefault(array $theme): bool
    {
        $theme = self::clean($theme);
        if ($theme['font'] !== 'cairo' || trim($theme['css']) !== '') {
            return false;
        }
        foreach (self::DEFAULTS as $mode => $defaults) {
            if (self::resolve($theme[$mode], $mode) !== $defaults) {
                return false;
            }
        }

        return true;
    }

    /** عدد الإعدادات المختلفة عن الافتراضي (للبطاقة في صفحة الإعدادات) */
    public static function changes(?Establishment $est): int
    {
        if (empty($est?->settings['theme'])) {
            return 0;
        }
        $s = self::settings($est);
        $n = ($s['font'] !== 'cairo') + (trim($s['css']) !== '');
        foreach (self::DEFAULTS as $mode => $defaults) {
            foreach (self::TOKENS as $key) {
                $n += $s[$mode][$key] !== null && $s[$mode][$key] !== $defaults[$key];
            }
        }

        return $n;
    }

    /**
     * الرموز السبعة بقيم فعلية لوضع واحد: المحدد كما هو، والتلقائي يُشتق من الخلفية والسطح بتباين مقروء.
     * الخلفية الافتراضية بلا رموز أخرى = ألوان النظام نفسها.
     */
    public static function resolve(array $tokens, string $mode): array
    {
        $d = self::DEFAULTS[$mode];
        $bg = $tokens['background'] ?? $d['background'];
        $pick = fn ($k) => $tokens[$k] ?? null;
        $plain = $bg === $d['background'];

        $surface = $pick('surface') ?? ($plain ? $d['surface'] : (self::luminance($bg) >= 0.4 ? self::mix($bg, '#ffffff', 0.7) : self::mix($bg, '#ffffff', 0.06)));
        $text = $pick('text') ?? ($plain && $surface === $d['surface'] ? $d['text'] : self::readable(self::luminance($surface) >= 0.4 ? self::mix('#18181b', $bg, 0.1) : self::mix('#f4f4f5', $bg, 0.08), [$surface, $bg], 7));
        $border = $pick('border') ?? ($plain && $surface === $d['surface'] && $text === $d['text'] ? $d['border'] : self::mix($surface, $text, 0.13));
        $muted = $pick('muted') ?? ($plain && $surface === $d['surface'] && $text === $d['text'] ? $d['muted'] : self::readable(self::mix($surface, $text, 0.55), [$surface, $bg], 4.6, $text));

        $primary = $tokens['primary'] ?? $d['primary'];

        return [
            'primary' => $primary, 'secondary' => $pick('secondary') ?? self::secondaryFor($primary, $bg, $mode), 'background' => $bg, 'surface' => $surface,
            'sidebar' => $pick('sidebar') ?? $surface, 'border' => $border, 'text' => $text, 'muted' => $muted,
        ];
    }

    /**
     * الثانوي التلقائي (TAS-2864): للأساسي الملوّن لون مجاور على دائرة الألوان (+30°) بتشبع واضح، وللأساسي الرمادي
     * (ومنه الافتراضي) ثانوي النظام. ويُعدَّل ليبلغ تباين 3:1 مع الخلفية.
     */
    public static function secondaryFor(string $primary, string $bg, string $mode): string
    {
        $d = self::DEFAULTS[$mode];
        if ($primary === $d['primary'] && $bg === $d['background']) {
            return $d['secondary'];
        }
        [$h, $s, $l] = self::hsl($primary);
        $c = $s < 0.15 ? $d['secondary'] : self::fromHsl(fmod($h + 30, 360), max($s, 0.55), $l);

        return self::readable($c, [$bg], 3);
    }

    /** يقرّب اللون من $toward (أو الأسود/الأبيض) حتى يبلغ التباين المطلوب مع كل الخلفيات */
    private static function readable(string $color, array $backs, float $ratio, ?string $toward = null): string
    {
        $toward ??= self::luminance($backs[0]) >= 0.4 ? '#000000' : '#ffffff';
        for ($t = 0; $t <= 1.0001; $t += 0.05) {
            $c = self::mix($color, $toward, $t);
            if (min(array_map(fn ($b) => self::contrast($c, $b), $backs)) >= $ratio) {
                return $c;
            }
        }

        return self::luminance($backs[0]) >= 0.4 ? '#000000' : '#ffffff';
    }

    /** نص الشريط الجانبي: نص القالب إن كان مقروءًا عليه، وإلا لون مشتق من الشريط نفسه */
    private static function sideTokens(array $r): array
    {
        $side = $r['sidebar'];
        $text = self::contrast($r['text'], $side) >= 7 ? $r['text'] : self::readable(self::mix(self::luminance($side) >= 0.4 ? '#18181b' : '#fafafa', $side, 0.08), [$side], 7);
        $muted = self::contrast($r['muted'], $side) >= 4.5 ? $r['muted'] : self::readable(self::mix($side, $text, 0.55), [$side], 4.6, $text);

        return ['primary' => self::contrast($r['primary'], $side) >= 2 ? $r['primary'] : $text, 'secondary' => $r['secondary'], 'background' => self::mix($side, $text, 0.04), 'surface' => $side,
            'sidebar' => $side, 'border' => self::mix($side, $text, 0.14), 'text' => $text, 'muted' => $muted];
    }

    /**
     * متغيرات Tailwind لوضع: سلّم الرمادي (slate) والأبيض يُبنيان من السطح والنص، فتتبع البطاقات والحقول والجداول
     * والقوائم والنوافذ ونقطة البيع القالبَ دون تعديل صفحاتها. في الفاتح: الأبيض = السطح و50 = الخلفية.
     * وفي الداكن: 950 = الخلفية و900 = السطح و800 = الحدود والأبيض = النص (كما في app.css).
     */
    public static function vars(array $r, string $mode): array
    {
        ['primary' => $p, 'secondary' => $a, 'background' => $bg, 'surface' => $s, 'border' => $b, 'text' => $t, 'muted' => $m] = $r;
        $edge = self::luminance($t) >= 0.4 ? '#ffffff' : '#000000';
        $scale = $mode === 'light' ? [
            'white' => $s, 'slate-50' => $bg, 'slate-100' => self::mix($s, $t, 0.06), 'slate-200' => $b, 'slate-300' => self::mix($b, $t, 0.14),
            'slate-400' => self::mix($m, $s, 0.3), 'slate-500' => $m, 'slate-600' => self::mix($m, $t, 0.45), 'slate-700' => self::mix($m, $t, 0.7),
            'slate-800' => $t, 'slate-900' => self::mix($t, $edge, 0.3), 'slate-950' => self::mix($t, $edge, 0.55),
        ] : [
            'white' => $t, 'slate-50' => $t, 'slate-100' => $t, 'slate-200' => self::mix($m, $t, 0.75), 'slate-300' => self::mix($m, $t, 0.45),
            'slate-400' => $m, 'slate-500' => $m, 'slate-600' => self::mix($m, $s, 0.3), 'slate-700' => self::mix($b, $t, 0.14),
            'slate-800' => $b, 'slate-900' => $s, 'slate-950' => $bg,
        ];
        $pEdge = $mode === 'light' ? '#000000' : '#ffffff';
        $brand = [
            'brand-600' => $p, 'brand-700' => self::mix($p, $pEdge, 0.18), 'brand-500' => self::mix($p, $s, 0.3),
            'brand-100' => self::mix($p, $s, 0.84), 'brand-50' => self::mix($p, $s, 0.92), 'on-brand' => self::onColor($p),
        ];
        // الثانوي (TAS-2864): الشارات والروابط البارزة وأقسام الصفحات في المتجر
        $accent = [
            'accent-600' => $a, 'accent-700' => self::mix($a, $pEdge, 0.18), 'accent-500' => self::mix($a, $s, 0.3),
            'accent-100' => self::mix($a, $s, 0.84), 'accent-50' => self::mix($a, $s, 0.92), 'on-accent' => self::onBest($a),
        ];

        return $scale + $brand + $accent;
    }

    private static function declare(array $vars): string
    {
        return implode(';', array_map(fn ($k, $v) => "--color-$k:$v", array_keys($vars), $vars));
    }

    /** الـ CSS الناتج عن الرموز والخط فقط (بلا الكود المتقدم) — للحقن وللمعاينة الحية */
    public static function tokensCss(array $theme): array
    {
        $theme = self::clean($theme);
        $out = [];
        foreach (['light' => 'html:not(.dark)', 'dark' => 'html.dark'] as $mode => $root) {
            $r = self::resolve($theme[$mode], $mode);
            if ($r === self::DEFAULTS[$mode]) {
                continue;
            }
            $out[] = "$root{".self::declare(self::vars($r, $mode)).'}';
            // الشريط الجانبي والعلوي بسلّم خاص به، فيبقى نصه وعناصره مقروءة ولو كان داكنًا في الوضع الفاتح
            if ($r['sidebar'] !== $r['surface']) {
                $side = self::sideTokens($r);
                // color صريح: النص بلا كلاس يرث لون الجسم المحسوب (الداكن) لا المتغير
                $out[] = "$root :is(.app-side,.app-top){".self::declare(self::vars($side, $mode)).';color:'.$side['text'].'}';
                // الشعار فوق شريط داكن في الوضع الفاتح يأخذ معالجة الوضع الداكن (هالة، والأحادي يُعكس)، والعكس للشريط الفاتح في الداكن
                $darkBar = self::luminance($side['surface']) < 0.4;
                if ($mode === 'light' && $darkBar) {
                    $out[] = "$root :is(.app-side,.app-top) .logo-img{filter:drop-shadow(0 0 1px rgb(255 255 255 / .85)) drop-shadow(0 0 2px rgb(255 255 255 / .35))}$root :is(.app-side,.app-top) .logo-img.logo-mono{filter:invert(1)}"
                        // والشعار الخطّي الداكن الملوّن يُعكس أبيض (طلب حسن #19)، فالهالة وحدها لا تُظهره
                        ."$root :is(.app-side,.app-top) .logo-img.logo-ink-dark{filter:brightness(0) invert(1)}";
                } elseif ($mode === 'dark' && ! $darkBar) {
                    $out[] = "$root :is(.app-side,.app-top) .logo-img{filter:none}$root :is(.app-side,.app-top) .logo-img.logo-ink-light{filter:brightness(0)}";
                }
            }
        }
        if ($out) {
            // النص الأبيض فوق ألوان الحالة (أحمر وأخضر…) يبقى أبيض مهما كان السطح
            $out[] = ':is([class*="bg-rose-"],[class*="bg-emerald-"],[class*="bg-amber-"],[class*="bg-red-"],[class*="bg-green-"],[class*="bg-sky-"],[class*="bg-blue-"],[class*="bg-black"]).text-white{color:#fff}';
        }
        if ($theme['font'] !== 'cairo') {
            $out[] = ":root{--font-sans:'SaudiRiyal', ".self::FONTS[$theme['font']][1].'}';
        }

        return $out;
    }

    /** تحذيرات التباين (WCAG AA): النص 4.5:1، والأساسي مقابل الخلفية 3:1 */
    public static function warnings(array $theme): array
    {
        $theme = self::clean($theme);
        $labels = self::tokenLabels();
        $out = [];
        foreach (['light' => __('الفاتح'), 'dark' => __('الداكن')] as $mode => $modeLabel) {
            $r = self::resolve($theme[$mode], $mode);
            foreach ([['text', 'surface', 4.5], ['text', 'background', 4.5], ['muted', 'surface', 4.5], ['primary', 'background', 3], ['primary', 'surface', 3], ['secondary', 'background', 3], ['secondary', 'surface', 3]] as [$a, $b, $min]) {
                $c = self::contrast($r[$a], $r[$b]);
                if ($c < $min) {
                    $out[] = __('الوضع :mode: تباين «:a» مع «:b» :c:1، والأدنى المقروء :min:1.', ['mode' => $modeLabel, 'a' => $labels[$a][0], 'b' => $labels[$b][0], 'c' => number_format($c, 1), 'min' => $min]);
                }
            }
        }

        return $out;
    }

    /** للمعاينة الحية: الرموز الفعلية لكل وضع ورموز الشريط الجانبي */
    public static function preview(array $theme): array
    {
        $theme = self::clean($theme);
        $modes = [];
        foreach (['light', 'dark'] as $mode) {
            $r = self::resolve($theme[$mode], $mode);
            $side = self::sideTokens($r);
            $modes[$mode] = $r + ['on_primary' => self::onColor($r['primary']), 'on_secondary' => self::onBest($r['secondary']), 'side_text' => $side['text'], 'side_muted' => $side['muted'],
                'side_primary' => $side['primary'], 'side_on_primary' => self::onColor($side['primary']), 'side_hover' => self::mix($side['surface'], $side['text'], 0.08)];
        }

        return ['modes' => $modes, 'css' => implode("\n", self::tokensCss($theme)), 'warnings' => self::warnings($theme)];
    }

    /** ملف القالب للتصدير: موثّق ليُعدَّل يدويًا أو في ChatGPT أو Claude ثم يُستورد */
    public static function export(array $theme, string $name): array
    {
        $theme = self::clean($theme);
        $tokens = [];
        foreach (self::tokenLabels() as $key => [$label, $desc]) {
            $tokens[$key] = $label.' — '.$desc.(in_array($key, self::REQUIRED, true) ? '' : ' '.__('(null = تلقائي)'));
        }

        return [
            '$schema' => self::SCHEMA,
            'name' => $name,
            'instructions' => __('قالب ألوان نظام لفين. عدّل القيم داخل theme فقط، واحفظ المفاتيح كما هي. الألوان بصيغة #rrggbb، والقيمة null تعني أن النظام يحسب اللون تلقائيًا بتباين مقروء. primary وbackground إجباريان. اجعل تباين text مع surface وbackground ‏4.5:1 على الأقل. font واحد من fonts. css اختياري (CSS فقط بلا @import ولا روابط خارجية). أعد الملف كاملًا بصيغة JSON صحيحة.'),
            'tokens' => $tokens,
            'fonts' => array_map(fn ($f) => __($f[0]), self::FONTS),
            'theme' => [
                'light' => $theme['light'], 'dark' => $theme['dark'], 'font' => $theme['font'], 'css' => $theme['css'],
            ],
        ];
    }

    /**
     * يقرأ ملف قالب (التصدير كاملًا أو كائن theme وحده) بتحقق صارم: مفاتيح معروفة فقط، وألوان hex أو null،
     * والخط من القائمة، والكود بالتنقية نفسها. يُرجع [القالب، الأخطاء].
     */
    public static function import(string $json): array
    {
        $data = json_decode(trim(preg_replace('/^\xEF\xBB\xBF|^```(?:json)?|```$/m', '', $json)), true);
        if (! is_array($data)) {
            return [null, [__('الملف ليس JSON صحيحًا.')]];
        }
        if (isset($data['$schema']) && $data['$schema'] !== self::SCHEMA && ! in_array($data['$schema'], self::LEGACY_SCHEMAS, true)) {
            return [null, [__('الملف ليس قالب مظهر لهذا النظام (:s).', ['s' => mb_strimwidth((string) json_encode($data['$schema']), 0, 40, '…')])]];
        }
        $t = isset($data['theme']) ? $data['theme'] : $data;
        if (! is_array($t) || ! isset($t['light'], $t['dark']) || ! is_array($t['light']) || ! is_array($t['dark'])) {
            return [null, [__('القالب يحتاج الكائنين light وdark.')]];
        }
        $errors = [];
        foreach (array_diff(array_keys($t), ['light', 'dark', 'font', 'css', 'name']) as $k) {
            $errors[] = __('مفتاح غير معروف: :k.', ['k' => $k]);
        }
        foreach (['light', 'dark'] as $mode) {
            foreach (array_diff(array_keys($t[$mode]), self::TOKENS) as $k) {
                $errors[] = __('رمز غير معروف في :mode: :k.', ['mode' => $mode, 'k' => $k]);
            }
            foreach (self::TOKENS as $key) {
                $v = $t[$mode][$key] ?? null;
                if ($v === null && in_array($key, self::REQUIRED, true)) {
                    $errors[] = __(':mode.:k مطلوب.', ['mode' => $mode, 'k' => $key]);
                } elseif ($v !== null && (! is_string($v) || ! self::isColor($v))) {
                    $errors[] = __(':mode.:k ليس لونًا بصيغة #rrggbb.', ['mode' => $mode, 'k' => $key]);
                }
            }
        }
        if (isset($t['font']) && (! is_string($t['font']) || ! isset(self::FONTS[$t['font']]))) {
            $errors[] = __('الخط غير معروف، والمسموح: :list.', ['list' => implode('، ', array_keys(self::FONTS))]);
        }
        if (isset($t['css']) && ! is_string($t['css'])) {
            $errors[] = __('css يجب أن يكون نصًا.');
        } else {
            array_push($errors, ...self::violations((string) ($t['css'] ?? '')));
        }

        return $errors ? [null, array_values(array_unique($errors))] : [self::clean($t), []];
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
        $out = self::tokensCss($s);
        // يُعاد الفحص عند الحقن أيضًا: كود محفوظ قبل تشديد القواعد لا يُحقن
        if (trim($s['css']) !== '' && self::violations($s['css']) === []) {
            $out[] = $s['css'];
        }

        return $out ? implode("\n", $out) : null;
    }

    /**
     * واجهات العميل (TAS-2731): لكل منها مظهر في settings.theme_<surface>: غائب = مثل لوحة التحكم (الألوان والخط بلا الكود المتقدم)،
     * و'default' = مظهر النظام الافتراضي، ومصفوفة قالب = ألوان وخط وكود خاصّة بها. تظهر فقط إن كانت إضافتها مفعّلة.
     */
    public const SURFACES = [
        'store' => ['المتجر الإلكتروني', 'صفحة المتجر وتتبع الطلب.', 'online_store'],
        'menu' => ['المنيو الإلكتروني', 'قائمة الفرع وقائمة الطاولة.', 'restaurant'],
    ];

    public const SURFACE_MODES = ['same', 'default', 'custom'];

    /** الواجهات المتاحة للمنشأة: main (لوحة التحكم) دائمًا، ثم ما فُعّلت إضافته */
    public static function surfaces(?Establishment $est): array
    {
        return ['main', ...array_keys(array_filter(self::SURFACES, fn ($s) => Addons::on($est, $s[2])))];
    }

    /** مفتاح الإعداد في establishments.settings */
    public static function key(string $surface): string
    {
        return $surface === 'main' ? 'theme' : 'theme_'.$surface;
    }

    /** same | default | custom (لوحة التحكم دائمًا custom) */
    public static function mode(?Establishment $est, string $surface): string
    {
        if ($surface === 'main') {
            return 'custom';
        }
        $raw = $est?->settings[self::key($surface)] ?? null;

        return is_array($raw) ? 'custom' : ($raw === 'default' ? 'default' : 'same');
    }

    /** القالب الفعلي لواجهة: الخاص بها، أو قالب لوحة التحكم، أو الافتراضي */
    public static function settingsFor(?Establishment $est, string $surface): array
    {
        return match (self::mode($est, $surface)) {
            'custom' => self::clean($surface === 'main' ? ($est?->settings['theme'] ?? []) : $est->settings[self::key($surface)]),
            'same' => ['css' => ''] + self::settings($est),
            default => self::clean([]),
        };
    }

    /** الـ CSS الذي يُحقن في صفحات واجهة عميل (المتجر أو المنيو)، بالتنقية نفسها */
    public static function surfaceCss(?Establishment $est, string $surface): ?string
    {
        if (! $est || ! isset(self::SURFACES[$surface]) || self::mode($est, $surface) === 'default') {
            return null;
        }
        if (self::mode($est, $surface) === 'same' && empty($est->settings['theme'])) {
            return null;
        }
        $s = self::settingsFor($est, $surface);
        $out = self::tokensCss($s);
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

    /** النص فوق الثانوي: الأسود أو الأبيض، أيهما أعلى تباينًا */
    public static function onBest(string $hex): string
    {
        return self::contrast($hex, '#09090b') >= self::contrast($hex, '#ffffff') ? '#09090b' : '#ffffff';
    }

    /**
     * لونا هوية مقترحان من الشعار (TAS-2864): أزواج [الأساسي، الثانوي] من ألوانه الغالبة، معدّلة لكل وضع لتبلغ
     * تباين 3:1 مع خلفيته. فارغ = لا شعار أو لا لون فيه.
     */
    public static function logoSuggestions(?Establishment $est, array $theme): array
    {
        $path = $est?->settings['invoice']['logo'] ?? null;
        if (! $path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            return [];
        }
        $colors = \Illuminate\Support\Facades\Cache::rememberForever('logo-palette:'.md5($path),
            fn () => LogoBackground::palette(\Illuminate\Support\Facades\Storage::disk('local')->get($path)));
        $pairs = match (count($colors)) {
            0 => [],
            1 => [[$colors[0], null]],
            2 => [[$colors[0], $colors[1]], [$colors[1], $colors[0]]],
            default => [[$colors[0], $colors[1]], [$colors[0], $colors[2]], [$colors[1], $colors[0]]],
        };
        $theme = self::clean($theme);
        $fit = fn ($c, $mode) => self::readable($c, [$theme[$mode]['background']], 3);

        return array_map(function ($pair) use ($theme, $fit) {
            $out = ['colors' => array_values(array_filter($pair))];
            foreach (['light', 'dark'] as $mode) {
                $p = $fit($pair[0], $mode);
                $out[$mode] = ['primary' => $p, 'secondary' => $pair[1] ? $fit($pair[1], $mode) : self::secondaryFor($p, $theme[$mode]['background'], $mode)];
            }

            return $out;
        }, $pairs);
    }

    /** [الدرجة 0–360، التشبع 0–1، الإضاءة 0–1] */
    private static function hsl(string $hex): array
    {
        [$r, $g, $b] = array_map(fn ($i) => hexdec(substr($hex, $i, 2)) / 255, [1, 3, 5]);
        [$max, $min] = [max($r, $g, $b), min($r, $g, $b)];
        $l = ($max + $min) / 2;
        if ($max === $min) {
            return [0.0, 0.0, $l];
        }
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => fmod(($g - $b) / $d + 6, 6),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [$h * 60, $s, $l];
    }

    private static function fromHsl(float $h, float $s, float $l): string
    {
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;
        [$r, $g, $b] = match (intdiv((int) $h, 60) % 6) {
            0 => [$c, $x, 0], 1 => [$x, $c, 0], 2 => [0, $c, $x], 3 => [0, $x, $c], 4 => [$x, 0, $c], default => [$c, 0, $x],
        };

        return sprintf('#%02x%02x%02x', ...array_map(fn ($v) => (int) round(($v + $m) * 255), [$r, $g, $b]));
    }

    public static function contrast(string $a, string $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /** خلط لونين: $t = نسبة الثاني (0 = الأول كما هو) */
    public static function mix(string $a, string $b, float $t): string
    {
        $t = max(0, min(1, $t));

        return '#'.implode('', array_map(fn ($i) => sprintf('%02x', (int) round(hexdec(substr($a, $i, 2)) * (1 - $t) + hexdec(substr($b, $i, 2)) * $t)), [1, 3, 5]));
    }

    public static function luminance(string $hex): float
    {
        $c = array_map(function ($i) use ($hex) {
            $v = hexdec(substr($hex, $i, 2)) / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, [1, 3, 5]);

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }
}
