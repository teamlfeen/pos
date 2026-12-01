<?php

namespace App\Wallet;

use App\Models\Establishment;
use App\Support\CustomTheme;
use App\Support\LogoBackground;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * تصميم بطاقة العميل (الولاء) في Apple Wallet وGoogle Wallet وصفحتها العامة /w/{serial} (TAS-2874):
 * قالب ألوان (من هوية المتجر أو جاهز أو مخصص)، وشعار خاص بالبطاقة، والشريط (نقش أو صورة أو بلا)،
 * والحقول الظاهرة، ونصا العنوان والتذييل. يُحفظ في establishment.settings.loyalty.card.
 */
class CardDesign
{
    /** القوالب الجاهزة: الخلفية والنص والتسميات. brand = ألوان هوية المتجر، وcustom = ألوان يختارها التاجر */
    public const TEMPLATES = [
        'brand' => ['name' => 'هوية المتجر'],
        'midnight' => ['name' => 'أسود كلاسيكي', 'bg' => '#09090b', 'fg' => '#ffffff', 'label' => '#a1a1aa'],
        'gold' => ['name' => 'ذهبي', 'bg' => '#1c1917', 'fg' => '#fef3c7', 'label' => '#d4a017'],
        'emerald' => ['name' => 'زمردي', 'bg' => '#064e3b', 'fg' => '#ffffff', 'label' => '#6ee7b7'],
        'navy' => ['name' => 'أزرق ليلي', 'bg' => '#172554', 'fg' => '#ffffff', 'label' => '#93c5fd'],
        'plum' => ['name' => 'برقوقي', 'bg' => '#4a044e', 'fg' => '#ffffff', 'label' => '#f0abfc'],
        'sand' => ['name' => 'رملي فاتح', 'bg' => '#f5efe3', 'fg' => '#1c1917', 'label' => '#8a6a1f'],
        'pearl' => ['name' => 'أبيض لؤلؤي', 'bg' => '#ffffff', 'fg' => '#09090b', 'label' => '#71717a'],
        'custom' => ['name' => 'ألوان مخصصة'],
    ];

    /** الحقول الظاهرة على البطاقة بترتيبها */
    public const FIELDS = [
        'points' => 'النقاط',
        'value' => 'قيمة النقاط',
        'tier' => 'المستوى',
        'balance' => 'الرصيد',
        'name' => 'اسم العميل',
        'code' => 'رقم العميل',
    ];

    public const STRIPS = ['pattern' => 'نقش من لون البطاقة', 'image' => 'صورة', 'none' => 'بلا شريط'];

    private const DEFAULT_FIELDS = ['points', 'value', 'tier', 'name', 'code'];

    /**
     * التصميم المحفوظ بعد التطبيع.
     *
     * @return array{template: string, bg: ?string, fg: ?string, label: ?string, logo: ?string, strip: string, strip_image: ?string,
     *     fields: list<string>, title: ?string, footer: ?string}
     */
    public static function for(Establishment $est): array
    {
        return self::normalize($est->settings['loyalty']['card'] ?? []);
    }

    /** تطبيع أي مدخل: قالب معروف، وألوان سداسية، وحقول من القائمة فقط، ونصوص مقصوصة، والصورة غير الموجودة تُهمل */
    public static function normalize(array $d): array
    {
        $hex = fn ($v) => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : null;
        $text = fn ($v, int $max) => is_string($v) && trim($v) !== '' ? Str::limit(trim(preg_replace('/\s+/u', ' ', $v)), $max, '') : null;
        $file = fn ($v) => is_string($v) && $v !== '' && Storage::disk('local')->exists($v) ? $v : null;
        $template = isset(self::TEMPLATES[$d['template'] ?? null]) ? $d['template'] : 'brand';
        $fields = array_key_exists('fields', $d) && is_array($d['fields']) ? array_values(array_intersect(array_keys(self::FIELDS), $d['fields'])) : self::DEFAULT_FIELDS;
        $stripImage = $file($d['strip_image'] ?? null);
        $strip = isset(self::STRIPS[$d['strip'] ?? null]) ? $d['strip'] : 'pattern';

        return [
            'template' => $template,
            'bg' => $hex($d['bg'] ?? null), 'fg' => $hex($d['fg'] ?? null), 'label' => $hex($d['label'] ?? null),
            'logo' => $file($d['logo'] ?? null),
            // الصورة المحذوفة تُرجع النقش
            'strip' => $strip === 'image' && ! $stripImage ? 'pattern' : $strip,
            'strip_image' => $stripImage,
            'fields' => $fields,
            'title' => $text($d['title'] ?? null, 40),
            'footer' => $text($d['footer'] ?? null, 160),
        ];
    }

    /**
     * ألوان البطاقة: القالب الجاهز كما هو، والمخصص بنص يُختار تلقائيًا (أبيض أو أسود الأعلى تباينًا) إن لم يُقرأ،
     * وتسميات تبقى مقروءة (3:1)، وهوية المتجر كما في TAS-2864.
     *
     * @return array{bg: string, fg: string, label: string}
     */
    public static function colors(Establishment $est, ?array $design = null): array
    {
        $d = $design ?? self::for($est);
        if ($d['template'] === 'brand') {
            return self::brandColors($est);
        }
        if ($d['template'] !== 'custom') {
            return array_intersect_key(self::TEMPLATES[$d['template']], array_flip(['bg', 'fg', 'label']));
        }
        $bg = $d['bg'] ?? '#09090b';
        $fg = $d['fg'] && CustomTheme::contrast($d['fg'], $bg) >= 4.5 ? $d['fg'] : self::onBest($bg);
        $label = $d['label'] && CustomTheme::contrast($d['label'], $bg) >= 3 ? $d['label'] : CustomTheme::mix($fg, $bg, 0.35);

        return ['bg' => $bg, 'fg' => $fg, 'label' => $label];
    }

    /** ألوان هوية المتجر: الأساسي إن كان داكنًا يُقرأ عليه الأبيض وإلا الأسود، والتسميات بالثانوي إن كان مقروءًا */
    public static function brandColors(Establishment $est): array
    {
        $r = CustomTheme::resolve(CustomTheme::settingsFor($est, 'store')['light'], 'light');
        $bg = CustomTheme::contrast($r['primary'], '#ffffff') >= 4.5 ? $r['primary'] : '#09090b';
        // بلا هوية مخصصة تبقى التسميات رمادية كما كانت
        $label = $r['secondary'] !== CustomTheme::DEFAULTS['light']['secondary'] && CustomTheme::contrast($r['secondary'], $bg) >= 3 ? $r['secondary'] : ($bg === '#09090b' ? '#a1a1aa' : CustomTheme::mix($bg, '#ffffff', 0.62));

        return ['bg' => $bg, 'fg' => '#ffffff', 'label' => $label];
    }

    /** ألوان كل القوالب للمعاينة الحية @return array<string, array{bg: string, fg: string, label: string}> */
    public static function palettes(Establishment $est): array
    {
        return collect(self::TEMPLATES)->except('custom')->map(fn ($t, $k) => $k === 'brand' ? self::brandColors($est) : array_intersect_key($t, array_flip(['bg', 'fg', 'label'])))->all();
    }

    /** تنبيهات قراءة الألوان المخصصة قبل الحفظ */
    public static function warnings(array $d): array
    {
        if ($d['template'] !== 'custom' || ! $d['bg']) {
            return [];
        }
        $w = [];
        if ($d['fg'] && CustomTheme::contrast($d['fg'], $d['bg']) < 4.5) {
            $w[] = __('لون النص غير مقروء على الخلفية، فاستُخدم بدله لون تلقائي.');
        }
        if ($d['label'] && CustomTheme::contrast($d['label'], $d['bg']) < 3) {
            $w[] = __('لون التسميات غير مقروء على الخلفية، فاستُخدم بدله لون تلقائي.');
        }

        return $w;
    }

    public static function onBest(string $bg): string
    {
        return CustomTheme::contrast('#ffffff', $bg) >= CustomTheme::contrast('#09090b', $bg) ? '#ffffff' : '#09090b';
    }

    /** الشعار أحادي اللون (يظهر أبيض بلا مربع على الخلفية الداكنة) */
    public static function logoIsMono(string $path): bool
    {
        return Cache::rememberForever('logo-mono:'.md5($path), fn () => LogoBackground::isMonochrome(Storage::disk('local')->get($path)));
    }

    /** يحفظ صورة مرفوعة بصيغة PNG بعد تصغيرها: الشعار داخل 660 بكسل، والشريط مقصوص إلى 1125×432 (نسبة شريط Apple) */
    public static function storeImage(Establishment $est, UploadedFile $file, string $kind): ?string
    {
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $src) {
            return null;
        }
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        if ($kind === 'strip') {
            [$w, $h] = [1125, 432];
            $scale = max($w / $sw, $h / $sh);
            [$cw, $ch] = [(int) round($w / $scale), (int) round($h / $scale)];
            $out = imagecreatetruecolor($w, $h);
            imagecopyresampled($out, $src, 0, 0, intdiv($sw - $cw, 2), intdiv($sh - $ch, 2), $w, $h, $cw, $ch);
        } else {
            $scale = min(1, 660 / max($sw, $sh));
            [$w, $h] = [max(1, (int) round($sw * $scale)), max(1, (int) round($sh * $scale))];
            $out = imagecreatetruecolor($w, $h);
            imagesavealpha($out, true);
            imagealphablending($out, false);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
            imagecopyresampled($out, $src, 0, 0, 0, 0, $w, $h, $sw, $sh);
        }
        ob_start();
        imagepng($out, null, 9);
        $path = "wallet-cards/{$est->id}/{$kind}-".Str::random(12).'.png';
        Storage::disk('local')->put($path, (string) ob_get_clean());

        return $path;
    }

    /** صورة مصغرة بصيغة data URI لمعاينة الصفحة */
    public static function dataUri(?string $path): ?string
    {
        return $path && Storage::disk('local')->exists($path) ? 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($path)) : null;
    }
}
