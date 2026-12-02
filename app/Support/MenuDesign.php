<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Establishment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * تصميم المنيو الإلكتروني (TAS-2963): قالب جاهز يعدّله التاجر — الوضع والألوان لكل وضع، والخطان، وزوايا البطاقات وظلالها،
 * والغلاف (صورة أو فيديو قصير، والشعار في الوسط، والاسم والعبارة)، وشكل الأقسام والأصناف، وما يظهر على الصنف.
 * يُحفظ للمنشأة في establishments.settings.menu_design، ولكل فرع أن يخصص تصميمه (branches.menu_design، null = يتبع المنشأة).
 * يطبَّق على منيو الفرع /m/{token} ومنيو الطاولة /t/{token}.
 */
class MenuDesign
{
    public const TEMPLATES = ['classic' => 'كلاسيكي', 'modern' => 'عصري', 'luxe' => 'داكن فاخر', 'photo' => 'صور كبيرة', 'text' => 'قائمة نصية'];

    public const TEMPLATE_HINTS = [
        'classic' => 'قائمة مرتبة بصورة صغيرة بجانب كل صنف، تناسب أغلب المطاعم.',
        'modern' => 'بطاقات بصور وأقسام بصور، وغلاف بالشعار في الوسط.',
        'luxe' => 'خلفية داكنة ولمسة ذهبية وخط النسخ للعناوين.',
        'photo' => 'صورة كبيرة لكل صنف، للمطاعم التي تعتمد على صور أطباقها.',
        'text' => 'أسماء وأسعار بلا صور مثل منيو المطاعم الراقية، والأقسام في قائمة جانبية.',
    ];

    /** وضع العرض: زر يبدّل بين الفاتح والداكن، أو ثابت */
    public const MODES = ['toggle' => 'فاتح وداكن (زر للزبون)', 'light' => 'فاتح دائمًا', 'dark' => 'داكن دائمًا'];

    /** الألوان لكل وضع (null = ألوان النظام) */
    public const COLORS = ['bg' => 'الخلفية', 'card' => 'البطاقات', 'text' => 'النص', 'accent' => 'لون التمييز'];

    public const CATS = ['chips' => 'شرائح أعلى القائمة', 'grid' => 'شبكة بصور', 'side' => 'قائمة جانبية'];

    public const ITEMS = ['row' => 'صف بسعر وصورة صغيرة', 'card' => 'بطاقة بصورة', 'large' => 'صورة كبيرة', 'text' => 'نصية بلا صور'];

    public const RADII = ['none' => ['بلا', 0], 'sm' => ['خفيفة', 6], 'md' => ['متوسطة', 12], 'lg' => ['كبيرة', 18], 'xl' => ['دائرية', 28]];

    public const SHADOWS = ['none' => ['بلا', 'none'], 'soft' => ['خفيف', '0 1px 2px rgb(0 0 0 / .06), 0 4px 14px rgb(0 0 0 / .06)'], 'strong' => ['بارز', '0 2px 6px rgb(0 0 0 / .1), 0 14px 34px rgb(0 0 0 / .14)']];

    public const COVER_HEIGHTS = ['sm' => ['منخفض', 170], 'md' => ['متوسط', 250], 'lg' => ['مرتفع', 360]];

    /** ما يظهر على الصنف */
    public const SHOW = ['images' => 'صور الأصناف', 'desc' => 'الوصف والمكونات', 'cal' => 'السعرات', 'popular_row' => 'شريط «الأكثر طلبًا» أعلى القائمة'];

    /** الشارات: popular تُحسب من المبيعات، والباقي من وسوم الصنف (other = بقية الوسوم مثل نباتي وتوصية الشيف) */
    public const BADGES = ['new' => 'جديد', 'popular' => 'الأكثر طلبًا', 'spicy' => 'حار', 'other' => 'بقية الوسوم (نباتي، توصية الشيف…)'];

    public const TEXT_MAX = 60;

    public const TAGLINE_MAX = 140;

    public const IMAGE_KB = 6144;

    public const VIDEO_KB = 12288;

    public const BASE = [
        'template' => 'classic', 'mode' => 'toggle',
        'light' => ['bg' => null, 'card' => null, 'text' => null, 'accent' => null],
        'dark' => ['bg' => null, 'card' => null, 'text' => null, 'accent' => null],
        'font' => 'cairo', 'font_head' => 'cairo', 'radius' => 'lg', 'shadow' => 'none',
        'cover' => ['on' => false, 'image' => null, 'video' => null, 'logo' => true, 'title' => null, 'title_en' => null, 'tagline' => null, 'tagline_en' => null, 'height' => 'md', 'overlay' => 40],
        'cats' => 'chips', 'items' => 'row',
        'show' => ['images' => true, 'desc' => true, 'cal' => true, 'popular_row' => true],
        'badges' => ['new' => true, 'popular' => true, 'spicy' => true, 'other' => true],
    ];

    /** إعدادات كل قالب (تُدمج فوق BASE، ومحتوى الغلاف من نصوص ووسائط يبقى كما هو عند تبديل القالب) */
    public const PRESETS = [
        'classic' => [],
        'modern' => [
            'light' => ['bg' => '#f1f4f6', 'card' => '#ffffff', 'text' => '#0f1720', 'accent' => '#0f766e'],
            'dark' => ['bg' => '#06110f', 'card' => '#0f1f1c', 'text' => '#eef6f4', 'accent' => '#5eead4'],
            'radius' => 'xl', 'shadow' => 'soft', 'cats' => 'grid', 'items' => 'card', 'cover' => ['on' => true, 'logo' => true, 'height' => 'md', 'overlay' => 45],
        ],
        'luxe' => [
            'mode' => 'dark',
            'light' => ['bg' => '#f7f3ea', 'card' => '#fffdf8', 'text' => '#1c1917', 'accent' => '#8a6a1f'],
            'dark' => ['bg' => '#0b0b0c', 'card' => '#151517', 'text' => '#f3efe6', 'accent' => '#c9a24b'],
            'font_head' => 'naskh', 'radius' => 'sm', 'shadow' => 'none', 'cats' => 'chips', 'items' => 'row', 'cover' => ['on' => true, 'logo' => true, 'height' => 'lg', 'overlay' => 60],
        ],
        'photo' => [
            'light' => ['bg' => '#fafafa', 'card' => '#ffffff', 'text' => '#18181b', 'accent' => '#e11d48'],
            'dark' => ['bg' => '#0a0a0a', 'card' => '#18181b', 'text' => '#f4f4f5', 'accent' => '#fb7185'],
            'radius' => 'xl', 'shadow' => 'strong', 'cats' => 'chips', 'items' => 'large', 'cover' => ['on' => true, 'logo' => true, 'height' => 'sm', 'overlay' => 35],
        ],
        'text' => [
            'light' => ['bg' => '#fbf8f1', 'card' => '#fbf8f1', 'text' => '#1f1b16', 'accent' => '#7c4a2d'],
            'dark' => ['bg' => '#14110d', 'card' => '#14110d', 'text' => '#f1ebe0', 'accent' => '#dba97e'],
            'font' => 'naskh', 'font_head' => 'naskh', 'radius' => 'none', 'shadow' => 'none', 'cats' => 'side', 'items' => 'text',
            'show' => ['images' => false, 'popular_row' => false],
        ],
    ];

    /** القالب كاملًا (BASE + إعداداته) */
    public static function preset(string $template): array
    {
        $t = isset(self::TEMPLATES[$template]) ? $template : 'classic';

        return self::clean(array_replace_recursive(self::BASE, self::PRESETS[$t], ['template' => $t]));
    }

    /** تطبيق قالب على تصميم قائم: كل شيء من القالب، ونصوص الغلاف ووسائطه تبقى */
    public static function applyTemplate(array $design, string $template): array
    {
        $design = self::clean($design);
        $out = self::preset($template);
        foreach (['image', 'video', 'title', 'title_en', 'tagline', 'tagline_en'] as $k) {
            $out['cover'][$k] = $design['cover'][$k];
        }

        return $out;
    }

    public static function defaults(?Establishment $est): array
    {
        return self::clean((array) ($est?->settings['menu_design'] ?? []));
    }

    public static function custom(Branch $branch): bool
    {
        return is_array($branch->menu_design);
    }

    /** التصميم الفعلي لمنيو الفرع: تخصيصه، وإلا تصميم المنشأة */
    public static function for(Branch $branch): array
    {
        return self::custom($branch) ? self::clean($branch->menu_design) : self::defaults($branch->establishment);
    }

    /** يكمل التصميم ويطبّعه: القيمة غير الصالحة تعود إلى الافتراضي */
    public static function clean(array $d): array
    {
        $b = self::BASE;
        $pick = fn ($v, array $allowed, $def) => is_string($v) && array_key_exists($v, $allowed) ? $v : $def;
        $color = fn ($v) => is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : null;
        $text = fn ($v, int $max) => is_string($v) && trim($v) !== '' ? mb_substr(trim(preg_replace('/\s+/u', ' ', $v)), 0, $max) : null;
        $media = fn ($v, string $ext) => is_string($v) && preg_match('#^menu-media/\d+-[a-z0-9]{16}\.('.$ext.')$#', $v) ? $v : null;
        $c = (array) ($d['cover'] ?? []);
        $out = [
            'template' => $pick($d['template'] ?? null, self::TEMPLATES, $b['template']),
            'mode' => $pick($d['mode'] ?? null, self::MODES, $b['mode']),
        ];
        foreach (['light', 'dark'] as $m) {
            foreach (self::COLORS as $k => $_) {
                $out[$m][$k] = $color($d[$m][$k] ?? null);
            }
        }
        $out += [
            'font' => $pick($d['font'] ?? null, CustomTheme::FONTS, $b['font']),
            'font_head' => $pick($d['font_head'] ?? null, CustomTheme::FONTS, $b['font_head']),
            'radius' => $pick($d['radius'] ?? null, self::RADII, $b['radius']),
            'shadow' => $pick($d['shadow'] ?? null, self::SHADOWS, $b['shadow']),
            'cover' => [
                'on' => (bool) ($c['on'] ?? false),
                'image' => $media($c['image'] ?? null, 'webp'),
                'video' => $media($c['video'] ?? null, 'mp4|webm'),
                'logo' => (bool) ($c['logo'] ?? true),
                'title' => $text($c['title'] ?? null, self::TEXT_MAX), 'title_en' => $text($c['title_en'] ?? null, self::TEXT_MAX),
                'tagline' => $text($c['tagline'] ?? null, self::TAGLINE_MAX), 'tagline_en' => $text($c['tagline_en'] ?? null, self::TAGLINE_MAX),
                'height' => $pick($c['height'] ?? null, self::COVER_HEIGHTS, $b['cover']['height']),
                'overlay' => max(0, min(80, (int) round(((int) ($c['overlay'] ?? $b['cover']['overlay'])) / 10) * 10)),
            ],
            'cats' => $pick($d['cats'] ?? null, self::CATS, $b['cats']),
            'items' => $pick($d['items'] ?? null, self::ITEMS, $b['items']),
        ];
        foreach (['show' => self::SHOW, 'badges' => self::BADGES] as $group => $keys) {
            foreach ($keys as $k => $_) {
                $out[$group][$k] = (bool) ($d[$group][$k] ?? $b[$group][$k]);
            }
        }

        return $out;
    }

    /** يحفظ التصميم للمنشأة ($branch = null) أو لفرع. $follow = يعود الفرع إلى تصميم المنشأة */
    public static function save(Establishment $est, ?Branch $branch, array $design, bool $follow = false): void
    {
        $design = self::clean($design);
        $old = $branch ? ($branch->menu_design ?? []) : ($est->settings['menu_design'] ?? []);
        if ($branch) {
            $branch->forceFill(['menu_design' => $follow ? null : $design])->save();
        } else {
            $s = (array) $est->settings;
            $s['menu_design'] = $design;
            $est->forceFill(['settings' => $s])->save();
        }
        $keep = $follow ? [] : [$design['cover']['image'], $design['cover']['video']];
        foreach ([$old['cover']['image'] ?? null, $old['cover']['video'] ?? null] as $path) {
            if (is_string($path) && ! in_array($path, $keep, true)) {
                self::forget($est, $path);
            }
        }
    }

    /** يحذف ملف غلاف لم يعد يستخدمه تصميم المنشأة ولا أي فرع */
    private static function forget(Establishment $est, string $path): void
    {
        $used = [self::defaults($est->refresh()), ...Branch::query()->where('establishment_id', $est->id)->whereNotNull('menu_design')->pluck('menu_design')->map(fn ($d) => self::clean((array) $d))->all()];
        foreach ($used as $d) {
            if (in_array($path, [$d['cover']['image'], $d['cover']['video']], true)) {
                return;
            }
        }
        if (str_starts_with($path, 'menu-media/'.$est->id.'-')) {
            Storage::disk('local')->delete($path);
        }
    }

    /** يحفظ صورة الغلاف (WebP حتى 1800 بكسل) أو الفيديو كما هو، ويعيد المسار */
    public static function storeMedia(Establishment $est, UploadedFile $file, string $kind): string
    {
        $name = 'menu-media/'.$est->id.'-'.Str::lower(Str::random(16));
        if ($kind === 'video') {
            $path = $name.'.'.($file->getMimeType() === 'video/webm' ? 'webm' : 'mp4');
            Storage::disk('local')->put($path, (string) file_get_contents($file->getRealPath()));

            return $path;
        }
        Storage::disk('local')->put($name.'.webp', ProductImage::encode($file, 1800));

        return $name.'.webp';
    }

    public static function mediaUrl(?string $path): ?string
    {
        return $path && Storage::disk('local')->exists($path) ? route('menu.media', basename($path)) : null;
    }

    /** أنماط المنيو: ألوان كل وضع على متغيرات الواجهة، والخطان، والزوايا والظلال، والخلفية */
    public static function css(array $d): string
    {
        $d = self::clean($d);
        $theme = ['font' => $d['font'], 'css' => ''];
        foreach (['light', 'dark'] as $m) {
            $theme[$m] = array_filter(['primary' => $d[$m]['accent'], 'background' => $d[$m]['bg'], 'surface' => $d[$m]['card'], 'text' => $d[$m]['text']]);
        }
        $out = CustomTheme::tokensCss($theme);
        foreach (['light' => 'html:not(.dark)', 'dark' => 'html.dark'] as $m => $root) {
            if ($d[$m]['bg']) {
                $out[] = "$root body.md{background:{$d[$m]['bg']}}";
            }
            $accent = $d[$m]['accent'] ?? ($m === 'light' ? '#09090b' : '#fafafa');
            $out[] = "$root .md{--md-accent:$accent}";
        }
        $out[] = '.md{--md-r:'.self::RADII[$d['radius']][1].'px;--md-sh:'.self::SHADOWS[$d['shadow']][1].'}';
        $out[] = '.md-h{font-family:'.CustomTheme::FONTS[$d['font_head']][1].'}';
        if ($d['radius'] === 'none') {
            $out[] = '.md-chip{border-radius:0}';
        }

        return implode("\n", $out);
    }

    /** وصف قصير للتصميم (للمساعد الذكي ولبطاقة الإعدادات) */
    public static function summary(array $d): string
    {
        $d = self::clean($d);

        return __(self::TEMPLATES[$d['template']]).' · '.__(self::CATS[$d['cats']]).' · '.__(self::ITEMS[$d['items']]);
    }
}
