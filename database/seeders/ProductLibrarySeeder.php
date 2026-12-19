<?php

namespace Database\Seeders;

use App\Models\ProductLibrary;
use App\Models\ProductLibraryItem;
use App\Services\LibraryAudit;
use Illuminate\Database\Seeder;

/**
 * مكتبات المنتجات المسعّرة (TAS-2978، وتدقيقها وتوسيعها في TAS-3103). آمن للتكرار على الإنتاج
 * (php artisan db:seed --class=ProductLibrarySeeder --force): المكتبة بمفتاحها، والصنف باسمه، ولا يمس سعرًا عدّلته المنصة.
 * الملفات في database/data/library-<key>.php بالصيغة [العلامة، العلامة EN، المنتج، المنتج EN، التصنيف، الحجم، السعر]،
 * والاسم يُركَّب بالقاعدة «العلامة + المنتج + الحجم». الصنف الذي لم يعد في الملف ولم يُضفه متجر يُحذف.
 */
class ProductLibrarySeeder extends Seeder
{
    /** المفتاح => [الاسم، الاسم EN، الوصف، الأنشطة، العلامة مطلوبة، الحجم مطلوب] */
    public const LIBRARIES = [
        'grocery' => ['بقالة وسوبر ماركت', 'Grocery & supermarket', 'مواد غذائية ومشروبات وألبان ومنظفات وعناية شخصية بعلاماتها وأحجامها', ['general', 'minimarket', 'grocery', 'supermarket', 'wholesale'], true, true],
        'cafe' => ['مقهى', 'Café', 'القهوة الساخنة والباردة والشاي والمعجنات', ['cafe', 'roastery'], false, false],
        'sweets' => ['حلويات ومخابز', 'Sweets & bakery', 'الحلويات الشرقية والغربية والكيك والمخبوزات', ['sweets', 'bakery'], false, false],
        'pharmacy' => ['صيدلية', 'Pharmacy', 'أدوية بلا وصفة وفيتامينات وعناية بالبشرة والطفل وأجهزة طبية', ['pharmacy', 'medical_supplies'], false, false],
        'perfumes' => ['عطور ومستحضرات تجميل', 'Perfumes & cosmetics', 'عطور ودهن عود وبخور ومكياج وعناية', ['perfumes', 'oud', 'cosmetics'], false, false],
        'electronics' => ['جوالات وإلكترونيات', 'Mobiles & electronics', 'جوالات وأجهزة لوحية وسماعات وشواحن وحاسبات وألعاب وأجهزة منزلية صغيرة', ['electronics', 'mobiles', 'computers', 'gaming', 'appliances', 'device_repair'], true, false],
        'clothing' => ['ملابس وأحذية', 'Clothing & shoes', 'ثياب وأشمغة وعبايات وملابس وأحذية وحقائب وإكسسوارات', ['clothing', 'menswear', 'abayas', 'kids_wear', 'shoes_bags'], false, false],
        'household' => ['أدوات منزلية ومنظفات', 'Household & cleaning', 'أواني وأدوات مطبخ وتخزين ومنظفات وورقيات وإضاءة', ['home', 'cleaning', 'packaging', 'one_price', 'lighting'], false, false],
    ];

    public function run(): void
    {
        foreach (self::LIBRARIES as $key => [$name, $nameEn, $desc, $kinds, $brand, $size]) {
            $library = ProductLibrary::query()->firstOrCreate(['key' => $key], ['name' => $name, 'name_en' => $nameEn, 'description' => $desc, 'kinds' => $kinds, 'is_active' => true]);
            $library->forceFill(['requires_brand' => $brand, 'requires_size' => $size, 'description' => $desc, 'kinds' => array_values(array_unique([...(array) $library->kinds, ...$kinds]))])->save();
            $data = require database_path("data/library-{$key}.php");
            $names = [];
            $fresh = ! $library->items()->exists();
            $insert = [];
            $seen = [];
            foreach ($data['items'] as [$brandAr, $brandEn, $ar, $en, $cat, $sizeText, $price]) {
                [$amount, $unit, $pack, $loose] = self::size((string) $sizeText);
                $row = [
                    'name' => ProductLibraryItem::compose($brandAr, $ar, $amount, $unit, $pack, true),
                    'name_en' => ProductLibraryItem::compose($brandEn, $en, $amount, $unit, $pack, false),
                    'brand' => $brandAr, 'brand_en' => $brandEn, 'category' => $cat, 'category_en' => $data['categories'][$cat] ?? null,
                    'net_amount' => $amount, 'net_unit' => $unit, 'pack' => $pack, 'unit' => $loose ? 'kg' : 'pcs',
                ];
                $names[] = $row['name'];
                if ($fresh) {
                    // مكتبة فارغة (قاعدة جديدة أو اختبار): إدراج دفعة واحدة بنتيجة الفحص، والمكرر يُعلَّم في الدفعة نفسها
                    $issues = (new ProductLibraryItem($row))->problems($library);
                    if (isset($seen[$row['name']])) {
                        $issues[] = 'duplicate';
                    }
                    $seen[$row['name']] = true;
                    $search = ProductLibraryItem::fold(implode(' ', [$row['name'], $row['name_en'], $brandAr, $brandEn, $cat, $row['category_en']]));
                    $insert[] = $row + ['product_library_id' => $library->id, 'price' => $price, 'search' => $search, 'issues' => $issues ? json_encode($issues) : null,
                        'is_valid' => ! $issues, 'created_at' => now(), 'updated_at' => now()];

                    continue;
                }
                $item = $library->items()->firstOrNew(['name' => $row['name']], ['price' => $price]);
                $item->setRelation('library', $library);
                $item->fill($row)->save();
            }
            foreach (array_chunk($insert, 200) as $chunk) {
                ProductLibraryItem::query()->insert($chunk);
            }
            if (! $fresh) {
                $library->items()->whereNotIn('name', $names)->where('adopted', 0)->whereNull('barcode')->delete();
                app(LibraryAudit::class)->audit($library);
            }
        }
    }

    /**
     * «330 ml x 40» → [330, 'ml', 40, false]، و«kg» → سائب بالكيلو، و«» → بلا حجم.
     *
     * @return array{?float, ?string, ?int, bool}
     */
    public static function size(string $text): array
    {
        $t = trim($text);
        if ($t === 'kg') {
            return [null, null, null, true];
        }
        if (! preg_match('/^(\d+(?:\.\d+)?)\s*(ml|l|g|kg|pc)(?:\s*x\s*(\d+))?$/i', $t, $m)) {
            return [null, null, null, false];
        }

        return [(float) $m[1], strtolower($m[2]), isset($m[3]) && (int) $m[3] > 1 ? (int) $m[3] : null, false];
    }
}
