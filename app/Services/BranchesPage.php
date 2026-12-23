<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Support\Addons;
use App\Support\Barcode;
use App\Support\Brand;
use Illuminate\Support\Facades\URL;

/**
 * صفحة الفروع العامة (TAS-3204): للمنشأة التي لها فروع ولا متجر إلكتروني لها، صفحة ‎/b/{slug} بأسلوب المتجر،
 * فيها الفروع على الخريطة، و«الأقرب إليّ»، وحالة الدوام، وأزرار الاتصال وواتساب والاتجاهات، والمنيو إن وُجد،
 * وحسابات التواصل الاجتماعي. وصفحة لكل فرع ‎/b/{slug}/{branch} برمز QR يُعلَّق فيه.
 * جمع الفروع (locations) مشترك مع صفحة «مواقع الفروع» في المتجر الإلكتروني.
 * الاسم الظاهر هو العلامة التجارية أو الاسم الذي يكتبه التاجر، ولا يظهر الاسم القانوني (طلب حسن 07/12).
 */
class BranchesPage
{
    public const MIN = 3;

    public const MAX = 40;

    /** نصوص «نبذة» والرسالة الجاهزة */
    public const ABOUT_MAX = 300;

    /** شكل علامة الفرع على الخريطة (TAS-3217) */
    public const PINS = ['logo' => 'الشعار فقط، والاسم والبيانات عند الضغط', 'name' => 'الشعار واسم الفرع'];

    /** نمط الخريطة الافتراضي، ويبقى للزائر أن يغيّره */
    public const MAP_TYPES = ['roadmap' => 'خريطة', 'satellite' => 'قمر صناعي', 'terrain' => 'تضاريس', 'hybrid' => 'مختلط'];

    public static function settings(Establishment $est): array
    {
        $s = (array) (($est->settings ?? [])['branches_page'] ?? []);
        $str = fn ($v, int $max = 300) => filled($v) ? mb_substr(trim((string) $v), 0, $max) : null;

        return [
            'on' => (bool) ($s['on'] ?? false),
            'title' => $str($s['title'] ?? null, 80),
            'about' => $str($s['about'] ?? null),
            'about_en' => $str($s['about_en'] ?? null),
            'view' => isset(OnlineStore::BRANCH_VIEWS[$s['view'] ?? '']) ? $s['view'] : 'both',
            'wa_text' => $str($s['wa_text'] ?? null),
            'hidden' => array_values(array_unique(array_map('intval', array_filter((array) ($s['hidden'] ?? []), 'is_numeric')))),
            'social' => collect(OnlineStore::SOCIALS)->map(fn ($l, $k) => $str($s['social'][$k] ?? null))->all(),
            'website' => $str($s['website'] ?? null),
            'email' => $str($s['email'] ?? null, 120),
            // شكل الصفحة (TAS-3217): عنوان القسم، وشكل العلامة، ونمط الخريطة، ورمز QR على الخريطة، والبحث وتصفية المدن
            'heading' => $str($s['heading'] ?? null, 60),
            'heading_en' => $str($s['heading_en'] ?? null, 60),
            'pin' => isset(self::PINS[$s['pin'] ?? '']) ? $s['pin'] : 'logo',
            'map_type' => isset(self::MAP_TYPES[$s['map_type'] ?? '']) ? $s['map_type'] : 'roadmap',
            'qr' => (bool) ($s['qr'] ?? true),
            'filters' => (bool) ($s['filters'] ?? true),
        ];
    }

    /** الصفحة منشورة: مفعّلة ولها رابط */
    public static function enabled(Establishment $est): bool
    {
        return filled($est->branches_slug) && self::settings($est)['on'];
    }

    public static function find(string $slug): ?Establishment
    {
        return Establishment::query()->where('branches_slug', strtolower($slug))->first();
    }

    /** رابط الصفحة على نطاق الفروع (maps.lfeen.com/{slug}) حين يُضبط، وإلا ‎/b/{slug}‎ على نطاق المنصة */
    public static function url(Establishment $est): string
    {
        return self::link(route('branches-page.show', $est->branches_slug, false));
    }

    /** رابط صفحة الفرع (برقمه العام) */
    public static function branchUrl(Establishment $est, Branch|string $branch): string
    {
        return self::link(route('branches-page.branch', [$est->branches_slug, is_string($branch) ? $branch : $branch->public_id], false));
    }

    /** رابط المعاينة للتاجر قبل النشر: موقّع لساعة على النطاق الحالي (نطاق الفروع لا يحمل جلسته) */
    public static function previewUrl(Establishment $est): string
    {
        return URL::temporarySignedRoute('branches-page.show', now()->addHour(), [$est->branches_slug]);
    }

    private static function link(string $path): string
    {
        $root = Brand::root('maps');

        return $root ? $root.Brand::shortPath('maps', $path) : url($path);
    }

    /** الاسم الظاهر: ما كتبه التاجر، ثم العلامة التجارية، ثم اسم المتجر الإلكتروني. بلا أي منها لا تُنشر الصفحة */
    public static function title(Establishment $est): ?string
    {
        $s = self::settings($est);

        return $s['title'] ?? (filled($est->brand_name) || filled($est->brand_name_en) ? $est->displayBrand() : self::store($est)?->name);
    }

    /** المتجر الإلكتروني المفتوح للمنشأة (لزر «تسوّق أونلاين»)، إن كانت إضافته مفعّلة */
    public static function store(Establishment $est): ?OnlineStore
    {
        if (! Addons::on($est, 'online_store')) {
            return null;
        }

        return OnlineStore::query()->where('establishment_id', $est->id)->where('is_active', true)->where('maintenance', false)->orderBy('id')->first();
    }

    /** الفروع التي يمكن عرضها: المفعّلة غير السحابية (السحابي بلا محل يزوره العميل) */
    public static function candidates(Establishment $est)
    {
        return Branch::query()->where('establishment_id', $est->id)->where('is_active', true)->where('site_type', '!=', 'cloud')->orderBy('name')->get();
    }

    /**
     * فروع الصفحة للعرض. $first: الفرع الذي يتصدر القائمة (فرع المتجر)، و$title: اسم المنشأة في رسالة واتساب.
     * العنوان يظهر للفرع الذي له عنوانه الخاص فقط (أو لفرع المتجر)، فلا يتكرر عنوان المنشأة على كل الفروع.
     */
    public static function locations(Establishment $est, array $hidden, ?string $waText, string $title, ?int $first = null): array
    {
        $hidden = array_diff($hidden, [(int) $first]);
        $wa = $waText ?: __(OnlineStore::BRANCH_WA_TEXT);

        $all = Branch::with('establishment', 'activity')->where('establishment_id', $est->id)->where('is_active', true)->whereNotIn('id', $hidden ?: [0])
            ->get(['id', 'public_id', 'establishment_id', 'activity_id', 'name', 'site_type', 'phone', 'whatsapp', 'map_url', 'address', 'lat', 'lng', 'menu_layout', 'menu_token', 'menu_slug', 'menu_ordering'])
            ->sortBy(fn (Branch $b) => [$b->id === (int) $first ? 0 : 1, $b->name])->values();
        $waLink = fn (Branch $b) => ($n = OnlineStore::waNumber($b->whatsapp)) ? 'https://wa.me/'.$n.'?text='.rawurlencode(strtr($wa, ['{store}' => $title, '{branch}' => $b->name])) : null;
        // الفرع الرئيسي (أول فرع غير سحابي) يرث عنوان المنشأة إن لم يُكتب له عنوان، فلا يظهر بلا عنوان ولا اتجاهات (TAS-3218)
        $main = $all->reject(fn (Branch $b) => $b->isCloud())->min('id');

        return $all->flatMap(function (Branch $b) use ($waLink, $first) {
            if (! $b->isCloud()) {
                return [$b];
            }

            // الفرع السحابي بلا موقع للزوار، ويظهر بنقاط استلامه (TAS-3771): الاسم والعنوان ورابط الخرائط والساعات، بمعرّف سالب لا يتعارض مع الفروع
            return collect(MenuOrdering::points($b))->values()->map(fn (array $pt, int $i) => [
                'id' => -($b->id * 100 + $i + 1), 'public_id' => $b->public_id, 'name' => $pt['name'], 'address' => $pt['address'] ?: null, 'city' => null, 'district' => null, 'postal_code' => null, 'street' => null,
                'phone' => $b->phone, 'map' => $pt['map'], 'whatsapp' => $waLink($b), 'open' => null, 'hours' => $pt['hours'] ?: null, 'hours_raw' => null, 'menu' => null,
                'lat' => $pt['lat'], 'lng' => $pt['lng'], 'store' => $b->id === (int) $first, 'kind' => $b->activity?->kind, 'point' => true, 'logo' => $pt['logo'],
            ])->all();
        })->map(function (Branch|array $b) use ($waLink, $first, $main) {
            if (is_array($b)) {
                return $b;
            }
            $own = $b->hasOwnAddress() || $b->id === (int) $first || $b->id === $main;
            $addr = $own ? $b->sellerAddress() : [];
            // حالة الدوام من ساعات الفرع إن حُددت (TAS-2917)
            $hours = BranchMenu::for($b)['hours'];

            return ['id' => $b->id, 'public_id' => $b->public_id, 'name' => $b->name, 'address' => Branch::addressLine(array_intersect_key($addr, array_flip(['building_number', 'street', 'district', 'city']))) ?: null,
                'city' => $addr['city'] ?? null, 'district' => $addr['district'] ?? null, 'postal_code' => $addr['postal_code'] ?? null, 'street' => trim(($addr['building_number'] ?? '').' '.($addr['street'] ?? '')) ?: null,
                'phone' => $b->phone, 'map' => $own ? $b->directionsUrl() : $b->map_url,
                'whatsapp' => $waLink($b),
                'open' => $hours['on'] ? BranchMenu::openNow($b) : null, 'hours' => $hours['on'] ? BranchMenu::hoursText($b) : null, 'hours_raw' => $hours['on'] ? $hours : null,
                'menu' => BranchMenu::enabled($b) ? $b->menuUrl() : null,
                'lat' => $b->lat, 'lng' => $b->lng, 'store' => $b->id === (int) $first, 'kind' => $b->activity?->kind];
        })->all();
    }

    /** فروع الصفحة العامة بإعدادها */
    public static function branches(Establishment $est): array
    {
        $s = self::settings($est);

        return self::locations($est, $s['hidden'], $s['wa_text'], (string) self::title($est));
    }

    /** امتداد الرابط: يوحَّد كامتداد المنيو */
    public static function normalize(?string $input): string
    {
        return MenuSlug::normalize($input);
    }

    /** سبب رفض الامتداد، أو null إن كان صالحًا ومتاحًا لهذه المنشأة */
    public static function invalidReason(string $slug, Establishment $est): ?string
    {
        if (mb_strlen($slug) < self::MIN || mb_strlen($slug) > self::MAX || ! preg_match(MenuSlug::PATTERN, $slug)) {
            return __('الرابط من :min إلى :max حرفًا: أحرف إنجليزية صغيرة وأرقام وشرطة بينها، مثل my-brand.', ['min' => self::MIN, 'max' => self::MAX]);
        }
        if (in_array($slug, MenuSlug::RESERVED, true)) {
            return __('هذا الاسم محجوز للمنصة، فاختر اسمًا آخر.');
        }
        if (Establishment::withTrashed()->where('branches_slug', $slug)->whereKeyNot($est->id)->exists()) {
            return __('هذا الرابط مستخدم لمنشأة أخرى، فاختر اسمًا آخر.');
        }

        return null;
    }

    /** يقترح امتدادًا متاحًا: من العلامة الإنجليزية، ثم رابط المتجر الإلكتروني، ثم الاسم الإنجليزي */
    public static function suggest(Establishment $est): ?string
    {
        $storeSlug = OnlineStore::query()->where('establishment_id', $est->id)->orderBy('id')->value('slug');
        foreach ([$est->brand_name_en, $est->brand_name, $storeSlug, $est->name_en] as $name) {
            $base = trim(substr(self::normalize(preg_replace('/[^A-Za-z0-9\s_-]/', '', (string) $name)), 0, self::MAX), '-');
            if (mb_strlen($base) < self::MIN) {
                continue;
            }
            foreach (['', '-branches', '-'.$est->id] as $suffix) {
                $s = trim(substr($base.$suffix, 0, self::MAX), '-');
                if (! self::invalidReason($s, $est)) {
                    return $s;
                }
            }
        }

        return null;
    }

    /** رمز QR لرابط الصفحة أو الفرع (SVG) */
    public static function qr(string $url): string
    {
        return Barcode::qrSvg($url, 512, true);
    }

    /** أيام الأسبوع في schema.org بترتيب Carbon (0 = الأحد) */
    private const SCHEMA_DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    /** بيانات منظمة (schema.org) لكل فرع، فتظهر الفروع في نتائج البحث والخرائط */
    public static function jsonLd(string $title, ?string $logo, array $branches, string $pageUrl, array $sameAs): array
    {
        $place = fn (array $b) => array_filter([
            '@type' => 'LocalBusiness',
            'name' => $title.' — '.$b['name'],
            'url' => $b['url'] ?? null,
            'image' => $logo,
            'telephone' => $b['phone'] ?: null,
            'address' => $b['address'] ? array_filter(['@type' => 'PostalAddress', 'streetAddress' => $b['street'], 'addressLocality' => $b['city'], 'postalCode' => $b['postal_code'], 'addressCountry' => 'SA']) : null,
            'geo' => $b['lat'] !== null ? ['@type' => 'GeoCoordinates', 'latitude' => $b['lat'], 'longitude' => $b['lng']] : null,
            'hasMap' => $b['map'] ?: null,
            'openingHoursSpecification' => $b['hours_raw'] ? array_map(fn ($p) => ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => array_map(fn ($d) => self::SCHEMA_DAYS[$d], $b['hours_raw']['days']), 'opens' => $p['from'], 'closes' => $p['to']], $b['hours_raw']['periods']) : null,
        ]);

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $title,
            'url' => $pageUrl,
            'logo' => $logo,
            'sameAs' => array_values($sameAs) ?: null,
            'department' => array_map($place, $branches),
        ]);
    }
}
