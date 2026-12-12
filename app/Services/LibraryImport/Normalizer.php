<?php

namespace App\Services\LibraryImport;

use App\Models\ProductLibraryItem;

/**
 * تطبيع أصناف المصادر المفتوحة إلى قاعدة المكتبة (TAS-3103): «العلامة + المنتج + الحجم» بالعربية والإنجليزية.
 * يحذف الرموز التعبيرية والضجيج، ويستخرج الحجم من الاسم إن لم يأتِ في المصدر (180g، 1.5 لتر، 330ml x 6)،
 * ويوحّد العلامة من المعجم (database/data/library-brands.php) أو ينسّقها، ويعيد التصنيف.
 * التصحيحات المراجعة بالباركود (database/data/library-off-overrides.php: العلامة والمنتج بالعربية والإنجليزية والتصنيف)
 * تُطبَّق في كل استيراد وتدقيق فلا تضيع بتحديث المصدر. الصنف بلا اسم عربي ولا تصحيح يبقى مخالفًا (ar)، ومتاحًا بمسح الباركود.
 * التطبيع ثابت: تشغيله مرتين يعطي النتيجة نفسها.
 */
class Normalizer
{
    private const UNITS = [
        'kg' => 'kg', 'kgs' => 'kg', 'كغ' => 'kg', 'كجم' => 'kg', 'كيلو' => 'kg', 'كيلوجرام' => 'kg',
        'g' => 'g', 'gr' => 'g', 'grs' => 'g', 'gm' => 'g', 'gms' => 'g', 'gram' => 'g', 'grams' => 'g', 'غ' => 'g', 'غم' => 'g', 'جم' => 'g', 'جرام' => 'g', 'غرام' => 'g',
        'ml' => 'ml', 'مل' => 'ml', 'ملل' => 'ml', 'مللتر' => 'ml', 'cl' => 'cl',
        'l' => 'l', 'lt' => 'l', 'ltr' => 'l', 'litre' => 'l', 'liter' => 'l', 'لتر' => 'l',
        'pcs' => 'pc', 'حبة' => 'pc',
    ];

    private static ?array $brands = null;

    private static ?array $overrides = null;

    /**
     * @param  array{name:?string, name_en:?string, brand:?string, brand_en?:?string, net_amount:?float, net_unit:?string, pack?:?int}  $row
     * @return array{name:string, name_en:?string, brand:?string, brand_en:?string, net_amount:?float, net_unit:?string, pack:?int, category:string, category_en:string}
     */
    public static function normalize(array $row): array
    {
        $ar = self::clean((string) ($row['name'] ?? ''));
        $en = self::clean((string) ($row['name_en'] ?? ''));
        if ($en === '' && $ar !== '' && ! preg_match('/\p{Arabic}/u', $ar)) {
            $en = $ar;
        }
        [$brandAr, $brandEn] = self::brand($row['brand'] ?? null, $row['brand_en'] ?? null);
        $raw = array_filter([$row['brand'] ?? null, $row['brand_en'] ?? null, $brandAr, $brandEn]);

        [$amount, $unit, $pack] = [$row['net_amount'] ?? null, $row['net_unit'] ?? null, $row['pack'] ?? null];
        foreach ([$en, $ar] as $text) {
            if (! $amount && ($size = self::sizeIn($text))) {
                [$amount, $unit, $pack] = $size;
            }
        }
        if ($amount && in_array($unit, ['g', 'ml'], true) && $amount >= 1000 && fmod((float) $amount, 100) == 0) {
            [$amount, $unit] = [$amount / 1000, $unit === 'g' ? 'kg' : 'l'];
        }
        // الأحجام المحوّلة من الأونصة في المصدر (73.709 غ): الغرام والمل عدد صحيح فوق 20، واللتر والكيلو بخانتين
        $amount = $amount ? round((float) $amount, in_array($unit, ['g', 'ml'], true) ? ($amount >= 20 ? 0 : 1) : 2) : null;
        $unit = $amount ? $unit : null;
        $pack = $amount && $pack > 1 ? (int) $pack : null;

        $arabic = (bool) preg_match('/\p{Arabic}/u', $ar);
        $nameEn = $en !== '' ? ProductLibraryItem::compose($brandEn, self::title(self::stripBrand(self::stripSize($en), $raw)), $amount, $unit, $pack, false) : null;
        $name = $arabic
            ? ProductLibraryItem::compose($brandAr, self::stripBrand(self::stripSize($ar), $raw), $amount, $unit, $pack, true)
            : ($nameEn ?? $ar);
        [$cat, $catEn] = OpenFoodFacts::category($ar.' '.$en);
        if ($fix = self::override($row['barcode'] ?? null)) {
            [$brandAr, $brandEn, $productAr, $productEn, $fixCat] = $fix;
            // المعجم هو المرجع لكتابة العلامة (المراعي، السنبلة…) فلا تختلف بين الأصناف
            [$brandAr, $brandEn] = self::$brands[self::key($brandEn)] ?? [$brandAr, $brandEn];
            $name = ProductLibraryItem::compose($brandAr, $productAr, $amount, $unit, $pack, true);
            $nameEn = ProductLibraryItem::compose($brandEn, $productEn, $amount, $unit, $pack, false);
            $cat = collect(OpenFoodFacts::CATEGORIES)->first(fn ($c) => $c[0] === $fixCat) ? $fixCat : $cat;
            $catEn = collect(OpenFoodFacts::CATEGORIES)->first(fn ($c) => $c[0] === $cat)[1] ?? $catEn;
        }

        return [
            'name' => mb_substr($name, 0, 255), 'name_en' => $nameEn ? mb_substr($nameEn, 0, 255) : null,
            'brand' => $brandAr, 'brand_en' => $brandEn, 'net_amount' => $amount, 'net_unit' => $unit, 'pack' => $pack,
            'category' => $cat, 'category_en' => $catEn,
        ];
    }

    /** [العربية، الإنجليزية] من المعجم، وإلا العلامة كما هي في خانة لغتها (منسّقة) */
    public static function brand(?string $brand, ?string $brandEn = null): array
    {
        self::$brands ??= is_file($f = database_path('data/library-brands.php')) ? require $f : [];
        foreach (array_filter([$brandEn, $brand]) as $b) {
            if ($hit = self::$brands[self::key($b)] ?? null) {
                return $hit;
            }
            if (($ar = array_search(trim($b), array_column(self::$brands, 0), true)) !== false) {
                return array_values(self::$brands)[$ar];
            }
        }
        $brand = $brand ? trim($brand) : null;
        if ($brand && preg_match('/\p{Arabic}/u', $brand)) {
            return [$brand, $brandEn ? self::prettyBrand($brandEn) : null];
        }

        return [null, ($b = $brandEn ?: $brand) ? self::prettyBrand($b) : null];
    }

    /** للاختبارات: تصحيحات بدل الملف (null = الملف) */
    public static function useOverrides(?array $overrides): void
    {
        self::$overrides = $overrides;
    }

    /** التصحيح المراجع للباركود: [العلامة، العلامة EN، المنتج، المنتج EN، التصنيف] */
    public static function override(?string $barcode): ?array
    {
        self::$overrides ??= is_file($f = database_path('data/library-off-overrides.php')) ? require $f : [];

        return $barcode ? (self::$overrides[$barcode] ?? null) : null;
    }

    public static function key(string $brand): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace(['-', '_'], ' ', mb_strtolower(trim($brand)))));
    }

    private static function prettyBrand(string $b): string
    {
        $b = trim(preg_replace('/\s+/u', ' ', str_replace(['-', '_'], ' ', $b)));

        return $b === mb_strtolower($b) ? ucwords($b) : $b;
    }

    /** الرموز التعبيرية وأحرف التحكم والمسافات الزائدة وعلامات الترقيم في الطرفين */
    public static function clean(string $text): string
    {
        $t = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200B}-\x{200F}\x{202A}-\x{202E}\p{Cc}]/u', ' ', strip_tags($text));

        return trim(preg_replace('/\s+/u', ' ', $t), " \t.,;:-_/|*");
    }

    /** آخر حجم مكتوب في الاسم: [الكمية، الوحدة، العدد] */
    public static function sizeIn(string $text): ?array
    {
        $t = strtr($text, ['٠' => 0, '١' => 1, '٢' => 2, '٣' => 3, '٤' => 4, '٥' => 5, '٦' => 6, '٧' => 7, '٨' => 8, '٩' => 9, '٫' => '.']);
        if (! preg_match_all(self::sizePattern(), $t, $all, PREG_SET_ORDER)) {
            return null;
        }
        $m = end($all);
        $unit = self::UNITS[mb_strtolower($m['u'])] ?? null;
        $amount = (float) str_replace(',', '.', $m['n']);
        if ($unit === 'cl') {
            [$amount, $unit] = [$amount * 10, 'ml'];
        }
        if (! $unit || $amount <= 0 || $amount > 100000) {
            return null;
        }
        $pack = (int) (($m['p1'] ?? '') ?: ($m['p2'] ?? '') ?: 0);

        return [$amount, $unit, $pack > 1 && $pack <= 500 ? $pack : null];
    }

    private static function sizePattern(): string
    {
        $units = implode('|', array_map(fn ($u) => preg_quote($u, '/'), array_keys(self::UNITS)));

        return '/(?:(?<p1>\d{1,3})\s*[x×*]\s*)?(?<!\p{L})(?<n>\d+(?:[.,]\d+)?)\s*(?<u>'.$units.')(?!\p{L})\.?(?:\s*[x×*]\s*(?<p2>\d{1,3})(?!\d))?/iu';
    }

    private static function stripSize(string $text): string
    {
        return self::clean(preg_replace(self::sizePattern(), ' ', $text));
    }

    /** العلامة في أول الاسم أو آخره تُحذف (تُعاد في أوله بصيغتها الموحدة) */
    private static function stripBrand(string $text, array $brands): string
    {
        foreach ($brands as $b) {
            $q = preg_quote(trim($b), '/');
            $q = str_replace(['\-', ' '], ['[\s\-]?', '[\s\-]?'], $q);
            $text = preg_replace(['/^'.$q.'(?!\p{L})\s*/iu', '/\s*(?<!\p{L})'.$q.'$/iu'], '', $text);
        }

        return self::clean($text) ?: $text;
    }

    /**
     * أول كل كلمة كبير (Title Case): الكلمة بالأحرف الكبيرة كلها تُصغَّر إلا الاختصار القصير (BBQ، UHT)،
     * والكلمة المختلطة (iPhone، McVitie's) كما هي، وحروف الربط صغيرة في وسط الاسم.
     */
    public static function title(string $text): string
    {
        $small = ['and', 'or', 'of', 'with', 'in', 'for', 'the', 'a', 'an', 'to', 'on', 'de', 'du', 'la', 'le'];
        $words = explode(' ', $text);
        foreach ($words as $i => $w) {
            $lower = mb_strtolower($w);
            if ($i > 0 && in_array($lower, $small, true)) {
                $words[$i] = $lower;
            } elseif ($w === mb_strtoupper($w) && preg_match('/\p{Lu}/u', $w)) {
                $words[$i] = mb_strlen(preg_replace('/\P{L}/u', '', $w)) <= 3 && ! in_array($lower, $small, true) ? $w : mb_strtoupper(mb_substr($lower, 0, 1)).mb_substr($lower, 1);
            } elseif ($w === $lower) {
                $words[$i] = mb_strtoupper(mb_substr($w, 0, 1)).mb_substr($w, 1);
            }
        }

        return implode(' ', $words);
    }
}
