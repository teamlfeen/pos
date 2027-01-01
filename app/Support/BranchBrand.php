<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Establishment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * هوية الفرع (TAS-2971): ميزة تمنحها المنصة لمنشأة مختارة (establishments.branch_brands)، ثم لكل فرع
 * اسم علامة بالعربية والإنجليزية، وشعار للوضع الفاتح وآخر للداكن، ولون (branches.brand). الفرع غير المفعّل،
 * أو في منشأة لم تُمنح الميزة، يتبع هوية المنشأة في كل مكان. البيانات الضريبية والاسم القانوني للمنشأة دائمًا.
 */
class BranchBrand
{
    public const NAME_MAX = 60;

    /** المنصة منحت المنشأة الميزة؟ */
    public static function enabled(?Establishment $est): bool
    {
        return (bool) ($est?->branch_brands['on'] ?? false);
    }

    /** المنصة تمنح الميزة أو تسحبها، ويُحفظ في السجل من فعل ذلك ومتى (آخر 20) */
    public static function grant(Establishment $est, bool $on, string $by): void
    {
        $state = $est->branch_brands ?? [];
        $log = array_slice(array_merge([['on' => $on, 'at' => now()->toIso8601String(), 'by' => $by]], $state['log'] ?? []), 0, 20);
        $est->forceFill(['branch_brands' => ['on' => $on, 'log' => $log]])->save();
    }

    /** القيم المحفوظة للفرع بشكل ثابت */
    public static function get(Branch $branch): array
    {
        return self::shape((array) ($branch->brand ?? []));
    }

    /** شكل ثابت لقيم الهوية (من الحقل أو من أدوات المساعد) */
    public static function shape(array $b): array
    {
        return [
            'on' => (bool) ($b['on'] ?? false),
            'name' => self::text($b['name'] ?? null),
            'name_en' => self::text($b['name_en'] ?? null),
            'logo' => $b['logo'] ?? null,
            'logo_dark' => $b['logo_dark'] ?? null,
            'color' => self::color($b['color'] ?? null),
        ];
    }

    /** للفرع هوية خاصة فعّالة الآن؟ (الميزة ممنوحة، والفرع اختار هويته) */
    public static function active(?Branch $branch): bool
    {
        return $branch && self::enabled($branch->establishment) && self::get($branch)['on'];
    }

    /** اسم العلامة الظاهر لعملاء الفرع بلغة الصفحة، وإلا علامة المنشأة */
    public static function name(?Branch $branch, ?Establishment $est = null, ?string $locale = null): string
    {
        $est ??= $branch?->establishment;
        $locale ??= app()->getLocale();
        if (self::active($branch)) {
            $b = self::get($branch);
            $name = $locale === 'ar' ? ($b['name'] ?: $b['name_en']) : ($b['name_en'] ?: (preg_match('/\p{Arabic}/u', (string) $b['name']) ? null : $b['name']));
            if ($name) {
                return $name;
            }
        }

        return (string) $est?->displayBrand($locale);
    }

    /** مسار الشعار في القرص المحلي: شعار الفرع (الداكن إن طُلب ووُجد)، وإلا شعار المنشأة */
    public static function logoPath(?Branch $branch, bool $dark = false, ?Establishment $est = null): ?string
    {
        $est ??= $branch?->establishment;
        if (self::active($branch)) {
            $b = self::get($branch);
            foreach ($dark ? [$b['logo_dark'], $b['logo']] : [$b['logo']] as $path) {
                if ($path && Storage::disk('local')->exists($path)) {
                    return $path;
                }
            }
        }

        return $est?->settings['invoice']['logo'] ?? null;
    }

    /** الفرع الذي اختار التاجر هويته لبطاقة العميل (CardDesign.branch)، إن كانت هويته فعّالة */
    public static function cardBranch(Establishment $est, ?array $design): ?Branch
    {
        $id = $design['branch'] ?? null;
        if (! $id || ! self::enabled($est)) {
            return null;
        }
        $branch = Branch::query()->where(['establishment_id' => $est->id, 'id' => (int) $id])->first()?->setRelation('establishment', $est);

        return self::active($branch) ? $branch : null;
    }

    /** الشعار من الفرع لا من المنشأة؟ */
    public static function ownLogo(?Branch $branch): bool
    {
        return self::active($branch) && self::logoPath($branch) !== ($branch->establishment->settings['invoice']['logo'] ?? null);
    }

    /** الرابط العام للشعار (brand.logo بمعرّف الفرع): أيقونة التبويب وشاشة العميل، ويقبل theme كما في شعار المنشأة */
    public static function logoUrl(?Branch $branch, bool $dark = false): ?string
    {
        if (! self::ownLogo($branch)) {
            return $branch?->establishment?->logoUrl();
        }
        $path = (string) self::logoPath($branch, $dark);

        return route('brand.logo', ['establishment' => $branch->establishment->public_id, 'b' => $branch->public_id] + ($dark ? ['dark' => 1] : []) + ['v' => substr(md5($path), 0, 8)]);
    }

    /** أيقونة التبويب لشريط فاتح أو داكن */
    public static function tabIconUrl(?Branch $branch, string $theme): ?string
    {
        $url = self::logoUrl($branch);

        return $url ? $url.'&theme='.($theme === 'dark' ? 'dark' : 'light').'&i='.Establishment::TAB_ICON_VERSION : null;
    }

    /** لون الفرع لزر وعناصر الهوية في واجهات العميل (متغيرات brand في app.css)، وnull = ألوان المنشأة */
    public static function css(?Branch $branch): ?string
    {
        $c = self::active($branch) ? self::get($branch)['color'] : null;
        if (! $c) {
            return null;
        }
        $set = fn (string $edge, string $base) => implode(';', [
            "--color-brand-600:$c", '--color-brand-700:'.CustomTheme::mix($c, $edge, 0.18), '--color-brand-500:'.CustomTheme::mix($c, $base, 0.3),
            '--color-brand-100:'.CustomTheme::mix($c, $base, 0.84), '--color-brand-50:'.CustomTheme::mix($c, $base, 0.92), '--color-on-brand:'.CustomTheme::onColor($c),
        ]);

        return ':root{'.$set('#000000', '#ffffff').'}:root.dark{'.$set('#ffffff', '#0f172a').'}';
    }

    /**
     * يحفظ هوية الفرع من النموذج أو من أدوات المساعد: الشعاران صورتان (PNG/JPG/WebP) تُحفظان PNG،
     * وremove_logo/remove_logo_dark تحذفانهما. يعيد القيم بعد الحفظ.
     *
     * @param  array{on?: bool, name?: ?string, name_en?: ?string, color?: ?string, remove_logo?: bool, remove_logo_dark?: bool}  $data
     */
    public static function save(Branch $branch, array $data, ?UploadedFile $logo = null, ?UploadedFile $logoDark = null): array
    {
        $old = self::get($branch);
        $new = [
            'on' => array_key_exists('on', $data) ? (bool) $data['on'] : $old['on'],
            'name' => array_key_exists('name', $data) ? self::text($data['name']) : $old['name'],
            'name_en' => array_key_exists('name_en', $data) ? self::text($data['name_en']) : $old['name_en'],
            'color' => array_key_exists('color', $data) ? self::color($data['color']) : $old['color'],
        ];
        foreach (['logo' => $logo, 'logo_dark' => $logoDark] as $key => $file) {
            $path = $old[$key];
            if ($path && ($file || ! empty($data['remove_'.$key]))) {
                Storage::disk('local')->delete($path);
                $path = null;
            }
            if ($file) {
                $path = self::store($branch, $file, $key);
            }
            $new[$key] = $path;
        }
        $branch->forceFill(['brand' => $new])->save();

        return self::get($branch);
    }

    /** للعرض في النماذج والمساعد: القيم مع روابط معاينة الشعارين */
    public static function formValues(Branch $branch): array
    {
        $b = self::get($branch);

        return ['brand_on' => $b['on'] ? 1 : 0, 'brand_name' => $b['name'], 'brand_name_en' => $b['name_en'], 'brand_color' => $b['color'] ?? ''] + [
            'logo_src' => InvoiceTerms::logoUri($b['logo']), 'logo_dark_src' => InvoiceTerms::logoUri($b['logo_dark']),
        ];
    }

    private static function store(Branch $branch, UploadedFile $file, string $key): string
    {
        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath())) ?: throw new \RuntimeException(__('الملف ليس صورة صالحة (JPG أو PNG أو WebP).'));
        imagesavealpha($src, true);
        ob_start();
        imagepng($src);
        $path = 'logos/branch-'.$branch->id.'-'.str_replace('_', '-', $key).'-'.Str::lower(Str::random(8)).'.png';
        Storage::disk('local')->put($path, (string) ob_get_clean());
        imagedestroy($src);

        return $path;
    }

    private static function text(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : Str::limit($v, self::NAME_MAX, '');
    }

    private static function color(mixed $v): ?string
    {
        $v = strtolower(trim((string) $v));

        return preg_match('/^#[0-9a-f]{6}$/', $v) ? $v : null;
    }
}
