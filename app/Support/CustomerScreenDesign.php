<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Establishment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * تصميم شاشة العميل لكل تاجر (TAS-3478): القالب واللون، ونصوص الترحيب والشكر، وشرائح وقت الانتظار،
 * وما يظهر أثناء البيع وبعد الدفع. يُحفظ للمنشأة في establishments.settings.customer_screen،
 * ولكل فرع أن يخصص تصميمه (branches.customer_screen، وnull = يتبع المنشأة).
 * الشرائح صور WebP في menu-media (رابط menu.media العام)، لأن الشاشة المربوطة تعمل بلا دخول.
 */
class CustomerScreenDesign
{
    /** القوالب: «يتبع الجهاز» يأخذ الفاتح أو الداكن من تفضيل الجهاز، و«بهوية المتجر» رأس وترحيب بلون المتجر */
    public const TEMPLATES = ['auto' => 'يتبع الجهاز', 'light' => 'فاتح', 'dark' => 'داكن', 'brand' => 'بهوية المتجر'];

    /** ما يظهر على الشاشة، وكله ظاهر افتراضيًا كما كانت الشاشة قبل التخصيص */
    public const SHOW = [
        'clock' => 'الساعة في الرأس',
        'join' => 'رمز التسجيل بالجوال',
        'promos' => 'العروض السارية في وقت الانتظار',
        'vat' => 'قبل الضريبة والضريبة',
        'save' => 'الخصم والتوفير',
        'points' => 'نقاط الولاء',
        'qr' => 'رمز الفاتورة الإلكترونية بعد الدفع',
    ];

    public const SLIDES_MAX = 8;

    public const IMAGE_KB = 4096;

    public const TEXT_MAX = 60;

    public const NOTE_MAX = 140;

    public const SECONDS = [5, 8, 12, 20, 30];

    public const DONE_SECONDS = [15, 30, 45, 60, 120];

    public static function blank(): array
    {
        return [
            'template' => 'auto', 'color' => null,
            'welcome' => null, 'welcome_en' => null, 'tagline' => null, 'tagline_en' => null,
            'thanks' => null, 'thanks_en' => null, 'thanks_note' => null, 'thanks_note_en' => null,
            'slides' => [], 'seconds' => 8, 'done_seconds' => 45,
            'show' => array_fill_keys(array_keys(self::SHOW), true),
        ];
    }

    /** يضبط تصميمًا محفوظًا أو مرسلًا على الشكل الكامل، ويسقط ما لا يصح */
    public static function clean(array $d): array
    {
        $b = self::blank();
        $text = fn ($v, int $max) => is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;
        $out = [
            'template' => isset(self::TEMPLATES[$d['template'] ?? '']) ? $d['template'] : $b['template'],
            'color' => is_string($d['color'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $d['color']) ? strtolower($d['color']) : null,
            'slides' => array_values(array_slice(array_filter((array) ($d['slides'] ?? []), fn ($p) => is_string($p) && str_starts_with($p, 'menu-media/')), 0, self::SLIDES_MAX)),
            'seconds' => in_array((int) ($d['seconds'] ?? 0), self::SECONDS, true) ? (int) $d['seconds'] : $b['seconds'],
            'done_seconds' => in_array((int) ($d['done_seconds'] ?? 0), self::DONE_SECONDS, true) ? (int) $d['done_seconds'] : $b['done_seconds'],
            'show' => [],
        ];
        foreach (['welcome', 'welcome_en', 'tagline', 'tagline_en', 'thanks', 'thanks_en'] as $k) {
            $out[$k] = $text($d[$k] ?? null, self::TEXT_MAX);
        }
        foreach (['thanks_note', 'thanks_note_en'] as $k) {
            $out[$k] = $text($d[$k] ?? null, self::NOTE_MAX);
        }
        foreach (self::SHOW as $k => $_) {
            $out['show'][$k] = (bool) ($d['show'][$k] ?? true);
        }

        return $out;
    }

    public static function defaults(?Establishment $est): array
    {
        return self::clean((array) ($est?->settings['customer_screen'] ?? []));
    }

    public static function custom(Branch $branch): bool
    {
        return is_array($branch->customer_screen);
    }

    public static function for(?Branch $branch, ?Establishment $est = null): array
    {
        if ($branch && self::custom($branch)) {
            return self::clean($branch->customer_screen);
        }

        return self::defaults($est ?? $branch?->establishment);
    }

    /** نص بلغة الواجهة: الإنجليزي إن كُتب، وإلا العربي، وإلا النص الافتراضي المترجم */
    public static function text(array $d, string $key, string $fallback): string
    {
        $en = app()->getLocale() !== 'ar' ? ($d[$key.'_en'] ?? null) : null;

        return $en ?? ($d[$key] ?? null) ?? __($fallback);
    }

    public static function slideUrls(array $d): array
    {
        return array_values(array_filter(array_map(fn ($p) => MenuDesign::mediaUrl($p), $d['slides'])));
    }

    /** الوضع الثابت للصفحة: light أو dark، وnull = يتبع تفضيل الجهاز */
    public static function mode(array $d): ?string
    {
        return match ($d['template']) {
            'light', 'brand' => 'light',
            'dark' => 'dark',
            default => null,
        };
    }

    /** لون التصميم على متغيرات brand، وإلا لون هوية الفرع (null = ألوان المنشأة) */
    public static function css(array $d, ?Branch $branch): ?string
    {
        $c = $d['color'];
        if (! $c) {
            return BranchBrand::css($branch);
        }
        $set = fn (string $edge, string $base) => implode(';', [
            "--color-brand-600:$c", '--color-brand-700:'.CustomTheme::mix($c, $edge, 0.18), '--color-brand-500:'.CustomTheme::mix($c, $base, 0.3),
            '--color-brand-100:'.CustomTheme::mix($c, $base, 0.84), '--color-brand-50:'.CustomTheme::mix($c, $base, 0.92), '--color-on-brand:'.CustomTheme::onColor($c),
        ]);

        return ':root{'.$set('#000000', '#ffffff').'}:root.dark{'.$set('#ffffff', '#0f172a').'}';
    }

    /**
     * التصميم من بيانات النموذج: الشرائح المحفوظة التي بقيت (slides_keep) ثم الجديدة المرفوعة بالترتيب.
     * $store = false في المعاينة: لا تُحفظ الملفات المرفوعة.
     *
     * @param  UploadedFile[]  $uploads
     */
    public static function fromInput(array $data, array $current, array $uploads, Establishment $est, bool $store): array
    {
        $keep = array_values(array_intersect((array) ($data['slides_keep'] ?? []), $current['slides']));
        $added = [];
        if ($store) {
            foreach (array_slice($uploads, 0, max(0, self::SLIDES_MAX - count($keep))) as $file) {
                $added[] = MenuDesign::storeMedia($est, $file, 'image');
            }
        }
        $show = [];
        foreach (self::SHOW as $k => $_) {
            $show[$k] = (bool) ($data['show'][$k] ?? false);
        }

        return self::clean(['slides' => [...$keep, ...$added], 'show' => $show] + $data);
    }

    /** يحفظ التصميم للمنشأة ($branch = null) أو لفرع، و$follow يعيد الفرع إلى تصميم المنشأة. الشرائح المتروكة تُحذف */
    public static function save(Establishment $est, ?Branch $branch, array $design, bool $follow = false): void
    {
        $design = self::clean($design);
        $old = $branch ? (array) ($branch->customer_screen ?? []) : (array) ($est->settings['customer_screen'] ?? []);
        if ($branch) {
            $branch->forceFill(['customer_screen' => $follow ? null : $design])->save();
        } else {
            $s = (array) $est->settings;
            $s['customer_screen'] = $design;
            $est->forceFill(['settings' => $s])->save();
        }
        $keep = $follow ? [] : $design['slides'];
        foreach (self::clean($old)['slides'] as $path) {
            if (! in_array($path, $keep, true)) {
                self::forget($est, $path);
            }
        }
    }

    /** يحذف شريحة لم يعد يستخدمها تصميم المنشأة ولا أي فرع ولا تصميم المنيو */
    private static function forget(Establishment $est, string $path): void
    {
        $est->refresh();
        $used = [self::defaults($est)['slides'], ...Branch::query()->where('establishment_id', $est->id)->whereNotNull('customer_screen')->pluck('customer_screen')
            ->map(fn ($d) => self::clean((array) $d)['slides'])->all()];
        foreach ($used as $slides) {
            if (in_array($path, $slides, true)) {
                return;
            }
        }
        $menu = json_encode([$est->settings['menu_design'] ?? null, ...Branch::query()->where('establishment_id', $est->id)->whereNotNull('menu_design')->pluck('menu_design')->all()]);
        if (str_contains((string) $menu, json_encode($path))) {
            return;
        }
        if (str_starts_with($path, 'menu-media/'.$est->id.'-')) {
            Storage::disk('local')->delete($path);
        }
    }
}
