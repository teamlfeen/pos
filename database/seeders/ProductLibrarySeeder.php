<?php

namespace Database\Seeders;

use App\Http\Controllers\Admin\ProductLibraryController;
use App\Models\Product;
use App\Models\ProductLibrary;
use Illuminate\Database\Seeder;

/**
 * مكتبات المنتجات الأولية (TAS-2978): البقالة والمقهى والحلويات. آمن للتكرار على الإنتاج
 * (php artisan db:seed --class=ProductLibrarySeeder --force): المكتبة بمفتاحها، والصنف باسمه، ولا يمس ما عدّلته المنصة من الأسعار.
 */
class ProductLibrarySeeder extends Seeder
{
    public const LIBRARIES = [
        'grocery' => ['بقالة وسوبر ماركت', 'Grocery & supermarket', 'مواد غذائية ومشروبات وألبان ومنظفات وعناية شخصية', ['general', 'minimarket', 'grocery', 'supermarket', 'wholesale']],
        'cafe' => ['مقهى', 'Café', 'القهوة الساخنة والباردة والشاي والمعجنات', ['cafe', 'roastery']],
        'sweets' => ['حلويات ومخابز', 'Sweets & bakery', 'الحلويات الشرقية والغربية والكيك', ['sweets', 'bakery']],
    ];

    private const CATEGORY_EN = [
        'ألبان وأجبان' => 'Dairy & cheese', 'مواد غذائية' => 'Food staples', 'مجمدات' => 'Frozen', 'خضار وفواكه' => 'Fruit & vegetables', 'مشروبات' => 'Beverages',
        'وجبات خفيفة' => 'Snacks', 'منظفات' => 'Cleaning', 'عناية شخصية' => 'Personal care', 'القهوة الساخنة' => 'Hot coffee', 'القهوة الباردة' => 'Iced coffee',
        'الشاي والمشروبات' => 'Tea & drinks', 'الحلويات والمعجنات' => 'Sweets & pastries', 'الحلويات الشرقية' => 'Arabic sweets', 'الحلويات الغربية' => 'Western sweets',
        'الكيك' => 'Cakes', 'المشروبات' => 'Drinks',
    ];

    /** أقسام تُباع بالكيلو (الحجم 1 كغ = وحدة البيع، لا يُضاف إلى الاسم) */
    private const BY_KILO = ['خضار وفواكه'];

    public function run(): void
    {
        foreach (self::LIBRARIES as $key => [$name, $nameEn, $desc, $kinds]) {
            $library = ProductLibrary::query()->firstOrCreate(['key' => $key], ['name' => $name, 'name_en' => $nameEn, 'description' => $desc, 'kinds' => $kinds, 'is_active' => true]);
            foreach (require database_path("data/library-{$key}.php") as [$ar, $en, $cat, $size, $price]) {
                [$amount, $unit] = ProductLibraryController::size($size);
                $kilo = in_array($cat, self::BY_KILO, true) && $unit === 'kg' && $amount == 1;
                $label = $amount && $unit !== 'pc' && ! $kilo ? rtrim(rtrim(number_format($amount, 3, '.', ''), '0'), '.') : null;
                $item = [
                    'name' => $label ? $ar.' '.$label.' '.Product::NET_UNITS[$unit] : $ar,
                    'name_en' => $label ? $en.' '.$label.' '.match ($unit) { 'l' => 'L', 'kg' => 'kg', 'g' => 'g', 'ml' => 'ml', default => '' } : $en,
                ];
                $library->items()->firstOrCreate(['name' => $item['name']], $item + [
                    'category' => $cat, 'category_en' => self::CATEGORY_EN[$cat] ?? null, 'net_amount' => $kilo ? null : $amount, 'net_unit' => $kilo ? null : $unit,
                    'unit' => $kilo ? 'kg' : 'pcs', 'price' => $price,
                ]);
            }
        }
    }
}
