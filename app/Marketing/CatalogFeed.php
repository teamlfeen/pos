<?php

namespace App\Marketing;

use App\Models\OnlineStore;
use App\Models\Product;
use App\Services\OnlineOrderService;
use App\Services\PriceLists;
use App\Services\Pricing;
use App\Services\Tax;
use App\Support\StoreDomain;
use Illuminate\Support\Collection;

/**
 * كتالوج منتجات المتجر للمنصات الإعلانية (TAS-4162): ملف RSS 2.0 بحقول Google (g:)، وتقبله Meta وTikTok وSnapchat وX كما هو.
 * يُبنى عند كل طلب من المنتجات والأسعار والمخزون الحالية، فيتحدّث تلقائيًا، وبلغة الكتالوج وعملته (بسعر تحويل يحدده التاجر).
 */
class CatalogFeed
{
    /** المنصة ← [الاسم، ومكان إضافة الرابط] */
    public const PLATFORMS = [
        'google' => ['Google Merchant Center', 'Merchant Center ← المنتجات ← مصادر البيانات ← إضافة مصدر ← ملف بالرابط'],
        'meta' => ['Meta (فيسبوك وإنستغرام)', 'Commerce Manager ← الكتالوج ← مصادر البيانات ← موجز بيانات ← رابط مجدول'],
        'tiktok' => ['TikTok', 'TikTok Ads Manager ← الأصول ← الكتالوجات ← إضافة منتجات ← موجز بيانات'],
        'snap' => ['Snapchat', 'Snapchat Ads Manager ← الكتالوجات ← إنشاء كتالوج ← موجز مجدول'],
        'x' => ['X', 'X Ads ← الأدوات ← مدير الكتالوج ← موجز مجدول'],
    ];

    public const CURRENCIES = ['SAR' => 'ريال سعودي', 'AED' => 'درهم إماراتي', 'KWD' => 'دينار كويتي', 'BHD' => 'دينار بحريني', 'QAR' => 'ريال قطري', 'OMR' => 'ريال عماني', 'EGP' => 'جنيه مصري', 'USD' => 'دولار أمريكي'];

    /** @return array<string, string> روابط الكتالوج لكل منصة بإعدادات المتجر */
    public static function urls(OnlineStore $store): array
    {
        return collect(self::PLATFORMS)->map(fn ($_, $k) => StoreDomain::route('store.feed', [$store->slug, $k]))->all();
    }

    /** @return list<array<string, string>> عناصر الكتالوج */
    public static function items(OnlineStore $store, string $platform): array
    {
        $est = $store->establishment;
        $cat = MarketingTools::settings($store)['catalog'];
        $en = $cat['lang'] === 'en';
        $base = $est->currency ?? 'SAR';
        $currency = $cat['currency'] && $cat['currency'] !== $base && ($cat['rate'] ?? 0) > 0 ? $cat['currency'] : $base;
        $rate = $currency === $base ? 1.0 : (float) $cat['rate'];
        $list = PriceLists::forStore($store->establishment_id, (int) $store->branch_id);

        /** @var Collection<int, Product> $products */
        $products = OnlineOrderService::catalogQuery($store)->whereNull('parent_id')->with('brand', 'category')->orderBy('id')->limit(5000)->get();
        $stocked = $products->filter(fn (Product $p) => $p->isStocked())->pluck('id')->all();
        $avail = $stocked ? $store->stockAvailable($stocked) : [];
        $money = fn (float $v) => number_format(round($v * $rate, 2), 2, '.', '').' '.$currency;
        $text = fn (?string $s, int $max) => mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $s))), 0, $max);

        return $products->map(function (Product $p) use ($est, $store, $list, $avail, $en, $money, $text, $platform) {
            $vat = Tax::forSale($p, $est)['vat_rate'];
            $sale = $p->salePrice(null, (int) $store->branch_id);
            $price = Pricing::line(1, $list?->priceFor($p, null, 1, $sale)['price'] ?? $sale, 0, $vat, (bool) $est->prices_include_vat)['line_total'];
            $was = (float) $p->compare_price > 0 ? Pricing::line(1, (float) $p->compare_price, 0, $vat, (bool) $est->prices_include_vat)['line_total'] : 0;
            $title = $text($en ? ($p->name_en ?: $p->name) : $p->name, 150);
            $desc = $text($en ? ($p->description_en ?: $p->seo_description ?: $p->description) : ($p->description ?: $p->seo_description), 5000) ?: $title;
            $inStock = ! $p->isStocked() || ($avail[$p->id] ?? 0) > 0;
            $url = StoreDomain::route('store.product', [$store->slug, $p->public_id]);
            $utm = ['utm_source' => $platform, 'utm_medium' => 'catalog'];

            return array_filter([
                'g:id' => $p->public_id,
                'g:title' => $title,
                'g:description' => $desc,
                'g:link' => $url.'?'.http_build_query($utm),
                'g:image_link' => $p->imageUrl(),
                'g:availability' => $inStock ? 'in stock' : 'out of stock',
                'g:price' => $was > $price ? $money($was) : $money($price),
                'g:sale_price' => $was > $price ? $money($price) : null,
                'g:brand' => $p->brand ? $text($en ? ($p->brand->name_en ?? null) ?: $p->brand->name : $p->brand->name, 70) : $text($store->title(), 70),
                'g:condition' => 'new',
                'g:identifier_exists' => 'no',
                'g:product_type' => $p->category ? $text($en ? ($p->category->name_en ?: $p->category->name) : $p->category->name, 750) : null,
            ], fn ($v) => $v !== null && $v !== '');
        })->values()->all();
    }

    public static function xml(OnlineStore $store, string $platform): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>'
            .'<title>'.$e($store->title()).'</title><link>'.$e(StoreDomain::route('store.show', $store->slug)).'</link><description>'.$e($store->tagline ?: $store->title()).'</description>';
        foreach (self::items($store, $platform) as $item) {
            $out .= "\n<item>";
            foreach ($item as $k => $v) {
                $out .= "<$k>".$e($v)."</$k>";
            }
            $out .= '</item>';
        }

        return $out."\n</channel></rss>\n";
    }

    /** robots.txt لنطاق المتجر الخاص: قواعد التاجر (User-agent وAllow وDisallow وCrawl-delay فقط) ثم خريطة الموقع */
    public static function robots(OnlineStore $store): string
    {
        $rules = trim(MarketingTools::settings($store)['robots']) ?: "User-agent: *\nDisallow: /s/*/checkout\nDisallow: /s/*/cart\nDisallow: /s/*/account";

        return $rules."\n\nSitemap: ".StoreDomain::route('store.sitemap', $store->slug)."\n";
    }

    /** يُبقي سطور robots المعروفة فقط، فلا يُحقن فيه شيء آخر */
    public static function cleanRobots(string $text): string
    {
        return collect(preg_split('/\R/', $text))->map(fn ($l) => trim($l))
            ->filter(fn ($l) => $l === '' || str_starts_with($l, '#') || preg_match('/^(User-agent|Allow|Disallow|Crawl-delay)\s*:\s*[^\s<>"]*$/i', $l))
            ->reject(fn ($l) => preg_match('/^sitemap/i', $l))->implode("\n");
    }
}
