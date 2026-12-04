<?php

namespace App\Platform;

use App\Models\Brand;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Services\RentalCatalog;
use App\Services\Rentals;
use App\Services\SaleService;
use App\Services\StockService;
use App\Support\ActivityCatalog;
use App\Support\ProductImage;
use App\Support\StoreDomain;
use App\Support\Vehicles;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * حسابات المعاينة (TAS-3060): منشأة لكل قطاع بمالك ودخول، ومتجر إلكتروني منشور، وأصناف بصور ورصيد، وعملاء، ومبيعات في وردية مفتوحة.
 * البيانات في database/data/demo-accounts.php والصور في database/data/demo. الحساب الموجود لا يُمس (البريد هو المفتاح).
 */
class DemoAccounts
{
    public const DOMAIN = 'demo.sabeel.sa';

    public static function profiles(): array
    {
        return require database_path('data/demo-accounts.php');
    }

    public static function email(string $key): string
    {
        return $key.'@'.self::DOMAIN;
    }

    public static function slug(string $key): string
    {
        return 'demo-'.$key;
    }

    /**
     * كل خطوة تعمل فقط إن لم يكن ناتجها موجودًا، فالحساب الذي انقطع إنشاؤه يكتمل بتشغيل الأمر مرة أخرى، والمكتمل (له متجر) لا يُمس.
     *
     * @return array{status:string, email:string, store:?string, name:string}
     */
    public function create(string $key, string $password): array
    {
        $p = self::profiles()[$key] ?? throw new \InvalidArgumentException("Unknown demo account [{$key}]");
        $email = self::email($key);
        $owner = User::where('email', $email)->first();
        if ($owner && OnlineStore::where('establishment_id', $owner->establishment_id)->exists()) {
            return ['status' => 'exists', 'email' => $email, 'name' => $p['name'][0], 'store' => $this->storeUrl($owner->establishment_id)];
        }
        $status = $owner ? 'completed' : 'created';
        if (! $owner) {
            $sector = ActivityCatalog::sectorOf($p['kind']);
            $plan = Plan::where('is_active', true)->orderByDesc('price_monthly')->first() ?? Plan::orderBy('sort')->firstOrFail();
            $owner = app(StoreProvisioner::class)->create([
                'store_name' => $p['name'][0], 'store_name_other' => $p['name'][1], 'owner_name' => $p['owner'], 'email' => $email, 'password' => $password,
                'phone' => '05'.str_pad((string) (50000000 + crc32($key) % 49999999), 8, '0', STR_PAD_LEFT), 'business_mode' => ActivityCatalog::SECTORS[$sector]['mode'] ?? 'retail', 'business_kind' => $p['kind'],
            ], $plan, 'yearly', 365);
            $owner->forceFill(['email_verified_at' => now()])->save();
        }
        $est = $owner->establishment;
        $est->update(['addons' => array_values(array_unique([...($est->addons ?? []), 'online_store'])),
            'vat_number' => '3'.str_pad((string) (crc32('vat'.$key) % 1000000000), 12, '0', STR_PAD_LEFT).'03', 'cr_number' => '10'.str_pad((string) (crc32('cr'.$key) % 100000000), 8, '0', STR_PAD_LEFT)]);
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->firstOrFail();
        if (! $register->openSession) {
            app(RegisterSessionService::class)->open($register, 500, $owner);
            $register->refresh();
        }

        $products = Product::where('establishment_id', $est->id)->where('sku', 'like', 'D%')->orderBy('sku')->get()->all()
            ?: $this->products($est->id, $key, $p, $register, $owner);
        if ($p['kind'] === 'car_dealer' && ! Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'SHINE')->exists()) {
            $this->vehicles($est->id);
        }
        if (! empty($p['rent']) && ! RentalItem::where('establishment_id', $est->id)->exists()) {
            $this->rentals($products);
        }
        $customers = Party::where('establishment_id', $est->id)->where('is_customer', true)->where('code', 'like', 'C-%')->get()->all() ?: $this->customers($est->id);
        if (empty($p['rent']) && ! Invoice::where('establishment_id', $est->id)->exists()) {
            $this->sales($register, $owner, $customers, $products);
        }
        OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id, 'slug' => self::slug($key),
            'name' => $p['name'][0], 'is_active' => true, 'pickup' => true, 'require_login' => false, 'phone' => $owner->phone]);

        return ['status' => $status, 'email' => $email, 'name' => $p['name'][0], 'store' => $this->storeUrl($est->id)];
    }

    private function storeUrl(?int $estId): ?string
    {
        $slug = OnlineStore::where('establishment_id', $estId)->value('slug');

        return $slug ? StoreDomain::route('store.show', $slug) : null;
    }

    /** الأصناف بتصنيفاتها وصورها، والمخزنية برصيد افتتاحي في موقع البيع */
    private function products(int $estId, string $key, array $p, CashRegister $register, User $owner): array
    {
        $out = [];
        $n = 0;
        foreach ($p['items'] as $catName => $items) {
            $cat = Category::firstOrCreate(['establishment_id' => $estId, 'name' => $catName]);
            foreach ($items as $row) {
                [$ar, $en, $price] = $row;
                $type = $row[4] ?? 'stock';
                $product = Product::create(['establishment_id' => $estId, 'category_id' => $cat->id, 'sku' => 'D'.str_pad((string) (++$n), 3, '0', STR_PAD_LEFT),
                    'name' => $ar, 'name_en' => $en, 'type' => $type, 'price' => $price, 'cost' => round($price * 0.6, 2), 'is_active' => true, 'is_sellable' => true]);
                $img = database_path("data/demo/img/{$key}/{$n}.webp");
                if (is_file($img)) {
                    ProductImage::store($product, $this->file($img));
                    // صورة التصنيف في المتجر: صورة أول صنف فيه
                    if (! $cat->image_path) {
                        ProductImage::storeCategory($cat, $this->file($img));
                        $cat->refresh();
                    }
                }
                if ($type === 'stock') {
                    app(StockService::class)->move($register->location_id, $product, 25 + ($n * 7) % 40, 'manual_fill', null, $owner, (float) $product->cost);
                }
                $out[] = $product->refresh();
            }
        }

        return $out;
    }

    private function file(string $path): UploadedFile
    {
        return new UploadedFile($path, basename($path), mime_content_type($path) ?: 'image/webp', null, true);
    }

    private function customers(int $estId): array
    {
        $names = ['عبدالرحمن السالم', 'سارة المالكي', 'ناصر الحربي', 'منى العمري', 'يوسف الجهني'];

        return array_map(fn ($name, $i) => Party::create(['establishment_id' => $estId, 'kind' => 'person', 'code' => 'C-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'name' => $name,
            'is_customer' => true, 'phone' => '05'.(55100200 + $i * 1111)]), $names, array_keys($names));
    }

    /** ست فواتير نقدية (بعميل وبدونه) ليظهر في التقارير ولوحة التحكم شيء */
    private function sales(CashRegister $register, User $owner, array $customers, array $products): void
    {
        if (! $products) {
            return;
        }
        $sales = app(SaleService::class);
        $est = $register->branch->establishment;
        foreach (range(0, 5) as $i) {
            $items = [['product_id' => $products[$i % count($products)]->id, 'quantity' => 1 + $i % 3]];
            if (count($products) > 1) {
                $items[] = ['product_id' => $products[($i * 3 + 1) % count($products)]->id, 'quantity' => 1];
            }
            $total = round(array_sum(array_column($sales->priceLines($est, $items, $register->branch_id), 'line_total')), 2);
            $sales->create($register, ['party_id' => $i % 2 ? $customers[$i % count($customers)]->id : null, 'items' => $items,
                'payments' => [['method' => 'cash', 'amount' => $total]]], $owner);
        }
    }

    /** المعدات للإيجار: كل صنف بطاقة إيجار بكمية وأسعار يومية وأسبوعية وتأمين */
    private function rentals(array $products): void
    {
        // قبل TAS-3019 المعدة سجل مستقل لا بطاقة صنف: تُنشأ من بيانات الصنف، ويُخفى الصنف من البيع والمتجر
        $cards = class_exists(RentalCatalog::class) && Schema::hasColumn('rental_items', 'card_product_id');
        foreach ($products as $i => $product) {
            $day = (float) $product->price;
            if (! $cards) {
                $item = RentalItem::create(['establishment_id' => $product->establishment_id, 'name' => $product->name, 'name_en' => $product->name_en, 'category' => $product->category?->name,
                    'tracking' => 'quantity', 'quantity' => 4 + $i % 5 * 10, 'rate_day' => $day, 'rate_week' => round($day * 5), 'deposit' => round($day * 2), 'replacement_value' => round($day * 12), 'is_active' => true]);
                app(Rentals::class)->productFor($item);
                $product->update(['is_active' => false]);

                continue;
            }
            app(RentalCatalog::class)->fromProduct(Request::create('/', 'POST', ['rental_form' => 1, 'rental' => 'rent', 'rental_tracking' => 'quantity', 'rental_quantity' => 4 + $i % 5 * 10,
                'rental_rate_day' => $day, 'rental_rate_week' => round($day * 5), 'rental_deposit' => round($day * 2), 'rental_replacement_value' => round($day * 12)]), $product->load('category'));
        }
    }

    /** معرض السيارات: سيارة جديدة بثلاثة ألوان وفئتين، بصور مصنّفة ومعاينة 360° (دوران لكل لون وبانوراما داخلية)، وسيارة مستعملة بتقرير فحص */
    private function vehicles(int $estId): array
    {
        $dir = database_path('data/demo/cars');
        $newCat = Category::firstOrCreate(['establishment_id' => $estId, 'name' => 'سيارات جديدة']);
        $usedCat = Category::firstOrCreate(['establishment_id' => $estId, 'name' => 'سيارات مستعملة']);
        $mk = fn ($x) => Product::withTemplates()->create(array_replace(['establishment_id' => $estId, 'category_id' => $newCat->id, 'price' => 89900, 'vat_rate' => 15,
            'type' => 'service', 'is_active' => true, 'is_sellable' => true], $x));
        $colours = ['أبيض لؤلؤي' => 'white', 'أحمر ياقوتي' => 'red', 'رمادي معدني' => 'grey'];
        ProductImage::storeCategory($newCat, $this->file("{$dir}/photos/red-side.webp"));
        ProductImage::storeCategory($usedCat, $this->file("{$dir}/photos/white-front.webp"));

        $car = $mk(['sku' => 'SHINE', 'name' => 'دونج فينج شاين E1 2026', 'name_en' => 'Dongfeng Shine E1 2026', 'has_variants' => true,
            'brand_id' => Brand::firstOrCreate(['establishment_id' => $estId, 'name' => 'دونج فينج'])->id,
            'description' => 'سيدان عائلية اقتصادية بمحرك 1.5 لتر وناقل أوتوماتيكي، بضمان الوكيل خمس سنوات.',
            'variant_options' => [['name' => 'اللون', 'values' => array_keys($colours)], ['name' => 'الفئة', 'values' => ['Standard', 'Flagship']]]]);
        $i = 0;
        foreach (['Standard' => 89900, 'Flagship' => 104900] as $trim => $price) {
            foreach (array_keys($colours) as $c) {
                $mk(['sku' => 'SHINE-'.(++$i), 'name' => "دونج فينج شاين E1 — {$c} / {$trim}", 'parent_id' => $car->id, 'price' => $price, 'variant_values' => ['اللون' => $c, 'الفئة' => $trim]]);
            }
        }
        $car->update(['option_images' => ['option' => 'اللون', 'values' => []]]);
        $cats = [];
        foreach ($colours as $c => $f) {
            foreach (['side' => 'ext', 'front' => 'ext', 'rear' => 'ext', 'interior' => 'int', 'seats' => 'int', 'engine' => 'eng', 'wheel' => 'whl'] as $view => $cat) {
                ProductImage::addOptionImage($car->fresh(), $c, $this->file("{$dir}/photos/{$f}-{$view}.webp"), false, null);
                if ($cat !== 'ext') {
                    $cats[basename(collect($car->fresh()->option_images['values'][$c])->last())] = $cat;
                }
            }
        }
        // المعاينة 360°: اللقطات جاهزة بدقتها فتُنسخ كما هي
        $put = function (string $src) use ($car) {
            $path = 'product-images/'.$car->establishment_id.'/'.$car->id.'-'.Str::lower(Str::random(10)).'.webp';
            Storage::disk('local')->put($path, file_get_contents($src));

            return $path;
        };
        $spin = [];
        foreach ($colours as $c => $f) {
            $frames = glob("{$dir}/spin/{$f}-*.webp");
            natsort($frames);
            $spin[$c] = array_map($put, array_values($frames));
        }
        $car->refresh()->update(['vehicle' => ['condition' => 'new', 'photos' => $cats, 'view360' => ['spin' => $spin, 'pano' => ['' => $put("{$dir}/pano-beige.webp")]],
            'values' => ['model' => 'شاين E1 | Shine E1', 'year' => 2026, 'body' => 'سيدان', 'origin' => 'سعودي', 'fuel' => 'بنزين', 'engine_size' => 1.5, 'cylinders' => 4,
                'horsepower' => 115, 'torque' => 147, 'transmission' => 'CVT', 'drive' => 'أمامي (FWD)', 'consumption' => 16.4, 'tank' => 48, 'seats' => 5, 'doors' => 4,
                'length' => 4700, 'trunk' => 450, 'rims' => 16, 'upholstery' => 'قماش', 'dealer_warranty' => true, 'warranty' => '5 سنوات أو 150,000 كم | 5 years or 150,000 km'],
            'features' => ['abs', 'airbags_front', 'esc', 'hill_start', 'rear_camera', 'parking_sensors', 'tpms', 'isofix', 'keyless', 'auto_ac', 'cruise', 'steering_controls', 'touchscreen', 'carplay', 'android_auto', 'bluetooth', 'led_lights', 'alloy_wheels'],
            'showcase' => ['on' => true, 'tagline' => 'سيدان عائلية بمحرك تيربو وضمان خمس سنوات', 'intro' => 'شاين E1 تجمع الراحة والاقتصاد في استهلاك الوقود، بتقنيات أمان كاملة وشاشة لمس كبيرة.',
                'hero' => null, 'sections' => [], 'brochure' => null, 'brochure_name' => null],
        ]]);
        foreach ($car->variants()->get() as $v) {
            if ($v->variant_values['الفئة'] === 'Flagship') {
                $v->update(['vehicle' => ['values' => ['horsepower' => 136, 'aspiration' => 'تيربو', 'consumption' => 15.8, 'rims' => 17, 'upholstery' => 'جلد'],
                    'features' => ['abs', 'airbags_front', 'airbags_side', 'esc', 'hill_start', 'blind_spot', 'lane_assist', 'aeb', 'adaptive_cruise', 'camera_360', 'parking_sensors', 'tpms',
                        'isofix', 'keyless', 'auto_ac', 'power_seats', 'ventilated_seats', 'cruise', 'steering_controls', 'touchscreen', 'carplay', 'android_auto', 'navigation', 'digital_cluster',
                        'led_lights', 'panoramic', 'alloy_wheels']]]);
            }
        }

        $used = $mk(['sku' => 'CAMRY-21', 'category_id' => $usedCat->id, 'brand_id' => Brand::firstOrCreate(['establishment_id' => $estId, 'name' => 'تويوتا'])->id,
            'name' => 'تويوتا كامري GLE 2021', 'name_en' => 'Toyota Camry GLE 2021', 'price' => 72500, 'description' => 'كامري مستعملة بحالة ممتازة، مالك واحد، وسجل صيانة كامل لدى الوكيل.']);
        foreach (['side', 'front', 'rear', 'interior', 'seats', 'engine', 'wheel'] as $i => $view) {
            $f = $this->file("{$dir}/photos/white-{$view}.webp");
            $i === 0 ? ProductImage::store($used, $f) : ProductImage::addToGallery($used->fresh(), $f);
        }
        $all = array_column(Vehicles::photos($used->refresh()), 'file');
        [, , , $int, $seats, $eng, $whl] = array_pad($all, 7, null);
        $used->update(['vehicle' => ['condition' => 'used', 'photos' => array_filter([$int => 'int', $seats => 'int', $eng => 'eng', $whl => 'whl']),
            'values' => ['model' => 'كامري GLE | Camry GLE', 'year' => 2021, 'body' => 'سيدان', 'origin' => 'سعودي', 'fuel' => 'بنزين', 'engine_size' => 2.5, 'cylinders' => 4,
                'horsepower' => 203, 'transmission' => 'أوتوماتيك', 'drive' => 'أمامي (FWD)', 'seats' => 5, 'mileage' => 68400, 'owners' => 1, 'dealer_warranty' => false],
            'features' => ['abs', 'airbags_front', 'esc', 'rear_camera', 'parking_sensors', 'keyless', 'auto_ac', 'cruise', 'touchscreen', 'carplay', 'bluetooth', 'led_lights', 'alloy_wheels'],
            'inspection' => Vehicles::cleanInspection(['on' => true, 'date' => now()->subDays(6)->toDateString(), 'by' => 'فحص المعرض', 'note' => 'السيارة بحالة جيدة جدًا، والفرامل الخلفية تحتاج إلى تبديل الفحمات قريبًا.',
                'items' => ['engine_noise' => ['s' => 'ok'], 'gearbox' => ['s' => 'ok'], 'brakes' => ['s' => 'note', 'n' => 'الفحمات الخلفية 30%'], 'ac' => ['s' => 'ok'], 'tyres' => ['s' => 'note', 'n' => 'تبديل خلال 10,000 كم']],
                'body' => array_merge(array_fill_keys(array_keys(Vehicles::PANELS), ['s' => 'original']), ['rr_door' => ['s' => 'scratch', 'n' => 'خدش 4 سم']]),
            ], $all),
        ]]);

        return [$car->refresh(), $used->refresh()];
    }
}
