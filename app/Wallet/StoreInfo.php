<?php

namespace App\Wallet;

use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Services\BranchesPage;
use App\Support\StoreDomain;

/**
 * بيانات المتجر في ظهر بطاقة المحفظة (TAS-3218): الفروع (العنوان والهاتف والدوام والاتجاهات)، وصفحة الفروع والمتجر الإلكتروني،
 * وروابط التواصل والحسابات. التواصل من تصميم بطاقة العميل أولًا، ثم إعداد صفحة الفروع، ثم ذيل المتجر الإلكتروني.
 */
class StoreInfo
{
    /** حد Apple لمواقع البطاقة (تظهر على شاشة القفل قربها)، وحد Google لمواقع التاجر في الفئة */
    public const MAX_LOCATIONS = 10;

    /** أقصى عدد للفروع المفصّلة في الظهر، والباقي عددٌ ورابط صفحة الفروع */
    public const MAX_BRANCHES = 10;

    /** ترتيب التواصل: المباشر أولًا ثم الحسابات */
    private const ORDER = ['whatsapp', 'phone', 'website', 'email', 'instagram', 'x', 'tiktok', 'snapchat', 'youtube', 'facebook', 'linkedin', 'address'];

    /**
     * @return array{branches: list<array>, total: int, branches_url: ?string, store_url: ?string, contacts: list<array{key: string, label: string, value: string, url: ?string}>}
     */
    public static function for(Establishment $est, ?array $design = null): array
    {
        $page = BranchesPage::settings($est);
        $title = BranchesPage::title($est) ?? ($est->brand_name ?: $est->name);
        $store = BranchesPage::store($est);
        $branches = BranchesPage::locations($est, $page['on'] ? $page['hidden'] : [], $page['wa_text'], (string) $title);

        return [
            'branches' => array_slice($branches, 0, self::MAX_BRANCHES),
            'total' => count($branches),
            // صفحة الفروع العامة، وإلا صفحة فروع المتجر الإلكتروني (TAS-3218)
            'branches_url' => BranchesPage::enabled($est) ? BranchesPage::url($est) : ($store?->showsBranches() ? StoreDomain::route('store.branches', $store->slug) : null),
            'store_url' => $store?->url(),
            'contacts' => self::contacts($design, $page, $store),
        ];
    }

    /** مواقع الفروع ذات الإحداثيات بنص يظهر على شاشة القفل قربها */
    public static function locations(array $branches): array
    {
        return collect($branches)->filter(fn ($b) => is_numeric($b['lat']) && is_numeric($b['lng']))->take(self::MAX_LOCATIONS)
            ->map(fn ($b) => ['latitude' => (float) $b['lat'], 'longitude' => (float) $b['lng'], 'name' => $b['name']])->values()->all();
    }

    /** سطور الفرع: العنوان، ثم الهاتف، ثم الدوام */
    public static function branchLines(array $b): array
    {
        return array_values(array_filter([
            $b['address'],
            $b['phone'] ? __('الهاتف').': '.$b['phone'] : null,
            $b['hours'] ? __('الدوام').': '.$b['hours'] : null,
        ]));
    }

    private static function contacts(?array $design, array $page, ?OnlineStore $store): array
    {
        $out = [];
        foreach ($design ? CardDesign::contactLinks($design) : [] as $l) {
            $out[$l['key']] = $l;
        }
        $footer = $store?->designed()['footer'] ?? null;
        $add = function (string $k, ?string $v) use (&$out) {
            if (isset($out[$k]) || ! filled($v)) {
                return;
            }
            $v = trim($v);
            $out[$k] = match ($k) {
                'whatsapp' => ($n = OnlineStore::waNumber($v)) ? ['key' => $k, 'label' => __('واتساب'), 'value' => self::localNumber($n), 'url' => 'https://wa.me/'.$n] : null,
                'phone' => ['key' => $k, 'label' => __('الهاتف'), 'value' => $v, 'url' => 'tel:'.preg_replace('/[^\d+]/', '', $v)],
                'email' => ['key' => $k, 'label' => __('البريد الإلكتروني'), 'value' => $v, 'url' => 'mailto:'.$v],
                'website' => ['key' => $k, 'label' => __('الموقع الإلكتروني'), 'value' => self::bare($v), 'url' => $v],
                default => ['key' => $k, 'label' => __(OnlineStore::SOCIALS[$k]), 'value' => self::handle($v), 'url' => $v],
            };
            if ($out[$k] === null) {
                unset($out[$k]);
            }
        };
        $add('website', $page['website']);
        $add('email', $page['email']);
        foreach ($page['social'] as $k => $v) {
            $add($k, $v);
        }
        if ($footer) {
            foreach (['whatsapp', 'phone', 'email'] as $k) {
                $add($k, $footer['contact'][$k] ?? null);
            }
            foreach ($footer['social'] as $k => $v) {
                $add($k, $v);
            }
        }

        return array_values(array_filter(array_map(fn ($k) => $out[$k] ?? null, self::ORDER)));
    }

    /** الرابط بلا البروتوكول وwww */
    private static function bare(string $url): string
    {
        return preg_replace('~^https?://(www\.)?~i', '', rtrim($url, '/'));
    }

    /** اسم الحساب من آخر جزء في رابطه (‎@name، ومنه snapchat.com/add/name)، وإلا الرابط مختصرًا */
    private static function handle(string $url): string
    {
        $last = ltrim(basename(trim((string) parse_url($url, PHP_URL_PATH), '/')), '@');

        return $last !== '' ? '@'.$last : self::bare($url);
    }

    /** الرقم السعودي بصيغته المحلية (05…)، فلا تنقلب علامة + في النص العربي */
    private static function localNumber(string $n): string
    {
        return str_starts_with($n, '966') ? '0'.substr($n, 3) : '+'.$n;
    }
}
