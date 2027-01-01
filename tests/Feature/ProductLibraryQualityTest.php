<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\ProductLibrary as Library;
use App\Models\ProductLibraryItem;
use App\Services\LibraryAudit;
use App\Services\LibraryImport\Normalizer;
use App\Services\LibraryImport\OpenFoodFacts;
use App\Services\ProductLibrary;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ProductLibrarySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** تدقيق مكتبة المنتجات (TAS-3103): قاعدة التسمية، والتطبيع، والمكرر، والبحث بالعربية والإنجليزية */
class ProductLibraryQualityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function make(Library $lib, array $data): ProductLibraryItem
    {
        $item = new ProductLibraryItem($data + ['unit' => 'pcs', 'price' => 5]);
        $item->product_library_id = $lib->id;
        $item->setRelation('library', $lib);

        return $item;
    }

    public function test_every_seeded_library_item_follows_the_rule_without_duplicates(): void
    {
        $keys = array_keys(ProductLibrarySeeder::LIBRARIES);
        $this->assertSame($keys, Library::query()->whereIn('key', $keys)->orderBy('id')->pluck('key')->all());
        foreach (Library::query()->whereIn('key', $keys)->get() as $lib) {
            $bad = $lib->items()->where('is_valid', false)->limit(5)->get(['name', 'name_en', 'issues'])->toArray();
            $this->assertSame([], $bad, $lib->key.': '.json_encode($bad, JSON_UNESCAPED_UNICODE));
            $this->assertSame($lib->items()->count(), $lib->items()->distinct()->count('name'), $lib->key.' has duplicate names');
            $this->assertGreaterThanOrEqual(25, $lib->items()->count(), $lib->key);
        }
        $this->assertGreaterThan(1500, ProductLibraryItem::query()->whereIn('product_library_id', Library::query()->whereIn('key', $keys)->select('id'))->count());
        // الإعادة لا تكرر ولا تغيّر الأسعار التي عدّلتها المنصة
        $grocery = Library::where('key', 'grocery')->firstOrFail();
        $first = $grocery->items()->orderBy('id')->first();
        $first->update(['price' => 99.5]);
        $n = ProductLibraryItem::count();
        $this->seed(ProductLibrarySeeder::class);
        $this->assertSame($n, ProductLibraryItem::count());
        $this->assertEquals(99.5, $first->refresh()->price);
    }

    public function test_naming_rule_reports_each_problem(): void
    {
        $lib = Library::where('key', 'grocery')->firstOrFail();
        $ok = $this->make($lib, ['name' => 'المراعي حليب طازج كامل الدسم 1 لتر', 'name_en' => 'Almarai Fresh Full Fat Milk 1L', 'brand' => 'المراعي', 'brand_en' => 'Almarai',
            'category' => 'ألبان وأجبان', 'net_amount' => 1, 'net_unit' => 'l']);
        $this->assertSame([], $ok->problems());

        $this->assertSame(['ar'], $this->make($lib, ['name_en' => 'Almarai Fresh Full Fat Milk 1L', 'name' => 'Almarai Fresh Full Fat Milk 1L'] + $ok->only('brand', 'brand_en', 'category', 'net_amount', 'net_unit'))->problems());
        $this->assertSame(['en'], $this->make($lib, ['name_en' => null] + $ok->only('name', 'brand', 'brand_en', 'category', 'net_amount', 'net_unit'))->problems());
        $this->assertSame(['brand'], $this->make($lib, ['name' => 'حليب طازج 1 لتر', 'name_en' => 'Fresh Milk 1L', 'category' => 'ألبان وأجبان', 'net_amount' => 1, 'net_unit' => 'l'])->problems());
        $this->assertSame(['size'], $this->make($lib, ['net_amount' => null] + $ok->only('name', 'name_en', 'brand', 'brand_en', 'category'))->problems());
        $this->assertSame(['pattern'], $this->make($lib, ['name' => 'حليب المراعي 1 لتر'] + $ok->only('name_en', 'brand', 'brand_en', 'category', 'net_amount', 'net_unit'))->problems());
        $this->assertSame(['pattern'], $this->make($lib, ['name_en' => 'Almarai Fresh Milk'] + $ok->only('name', 'brand', 'brand_en', 'category', 'net_amount', 'net_unit'))->problems());
        $this->assertSame(['category'], $this->make($lib, ['category' => OpenFoodFacts::OTHER[0]] + $ok->only('name', 'name_en', 'brand', 'brand_en', 'net_amount', 'net_unit'))->problems());
        $this->assertSame(['symbols'], $this->make($lib, ['name_en' => 'Almarai Fresh 🎂 Milk 1L'] + $ok->only('name', 'brand', 'brand_en', 'category', 'net_amount', 'net_unit'))->problems());
        // عبوة × عدد
        $water = $this->make($lib, ['name' => 'نوفا مياه شرب 330 مل × 40', 'name_en' => 'Nova Drinking Water 330ml x 40', 'brand' => 'نوفا', 'brand_en' => 'Nova', 'category' => 'مشروبات', 'net_amount' => 330, 'net_unit' => 'ml', 'pack' => 40]);
        $this->assertSame([], $water->problems());
        $this->assertSame('330 مل × 40', $water->sizeLabel());
        $this->assertSame(['10 حبات', '24 حبة', '10 pcs'], [ProductLibraryItem::formatSize(10, 'pc', null, true), ProductLibraryItem::formatSize(24, 'pc', null, true), ProductLibraryItem::formatSize(10, 'pc', null, false)]);
        // السائب بالكيلو بلا علامة ولا حجم، ومكتبة المقهى لا تطلبهما
        $this->assertSame([], $this->make($lib, ['name' => 'طماطم', 'name_en' => 'Tomatoes', 'category' => 'خضار وفواكه', 'unit' => 'kg'])->problems());
        $cafe = Library::where('key', 'cafe')->firstOrFail();
        $this->assertSame([], $this->make($cafe, ['name' => 'كابتشينو', 'name_en' => 'Cappuccino', 'category' => 'القهوة الساخنة'])->problems());
    }

    public function test_normalizer_extracts_size_brand_and_title_case_idempotently(): void
    {
        $r = Normalizer::normalize(['name' => 'Puck Mozzarella & Kashkaval 180g', 'name_en' => 'Puck Mozzarella & Kashkaval 180g', 'brand' => 'Puck', 'net_amount' => null, 'net_unit' => null]);
        $this->assertSame(['Puck Mozzarella & Kashkaval 180g', 180.0, 'g'], [$r['name_en'], $r['net_amount'], $r['net_unit']]);
        $this->assertSame(['بوك', 'Puck'], [$r['brand'], $r['brand_en']]);

        $r = Normalizer::normalize(['name' => 'INSTANT COFFEE 200 GR', 'name_en' => null, 'brand' => 'nescafe', 'net_amount' => null, 'net_unit' => null]);
        $this->assertSame('Nescafé Instant Coffee 200g', $r['name_en']);
        $this->assertSame('مشروبات', $r['category']);

        $r = Normalizer::normalize(['name' => 'مياه شرب 6 × 1.5 لتر', 'name_en' => 'nova drinking water 1.5L x 6', 'brand' => 'nova', 'net_amount' => null, 'net_unit' => null]);
        $this->assertSame(['نوفا مياه شرب 1.5 لتر × 6', 'Nova Drinking Water 1.5L x 6', 6], [$r['name'], $r['name_en'], $r['pack']]);
        $this->assertSame($r, Normalizer::normalize($r));

        // الحجم المحوّل من الأونصة يُقرَّب
        $this->assertSame([74.0, 'g'], array_values(array_intersect_key(Normalizer::normalize(['name' => 'Ultra Max Deodorant 73.709g', 'name_en' => null, 'brand' => null, 'net_amount' => null, 'net_unit' => null]), array_flip(['net_amount', 'net_unit']))));

        // الرموز التعبيرية تُحذف، والعلامة المكتوبة slug تُنسَّق
        $r = Normalizer::normalize(['name' => 'betty-crocker Super moist cake 🎂 500 g', 'name_en' => null, 'brand' => 'betty-crocker', 'net_amount' => null, 'net_unit' => null]);
        $this->assertSame('Betty Crocker Super Moist Cake 500g', $r['name_en']);
    }

    public function test_reviewed_overrides_fix_untranslated_source_items_on_audit(): void
    {
        $off = app(OpenFoodFacts::class)->library();
        $item = $off->items()->create(['barcode' => '6281000000999', 'name' => 'Baja Arabic Coffee Saffron 200g', 'name_en' => 'Baja Arabic Coffee Saffron 200g', 'brand' => 'Baja',
            'category' => OpenFoodFacts::OTHER[0], 'category_en' => OpenFoodFacts::OTHER[1], 'net_amount' => 200, 'net_unit' => 'g', 'unit' => 'pcs']);
        $this->assertFalse($item->is_valid);
        Normalizer::useOverrides(['6281000000999' => ['باجة', 'Baja', 'قهوة عربية بالزعفران', 'Arabic Coffee with Saffron', 'مشروبات']]);
        try {
            app(LibraryAudit::class)->normalize($off);
            app(LibraryAudit::class)->audit($off);
        } finally {
            Normalizer::useOverrides(null);
        }
        $item->refresh();
        $this->assertSame(['باجة قهوة عربية بالزعفران 200 غ', 'Baja Arabic Coffee with Saffron 200g', 'مشروبات', 'Beverages'], [$item->name, $item->name_en, $item->category, $item->category_en]);
        $this->assertTrue($item->is_valid);
    }

    public function test_audit_flags_duplicates_and_name_search_shows_only_valid_items(): void
    {
        $off = app(OpenFoodFacts::class)->library();
        $good = ['name' => 'المراعي حليب طازج 1 لتر', 'name_en' => 'Almarai Fresh Milk 1L', 'brand' => 'المراعي', 'brand_en' => 'Almarai', 'category' => 'ألبان وأجبان', 'net_amount' => 1, 'net_unit' => 'l', 'unit' => 'pcs'];
        $a = $off->items()->create($good + ['barcode' => '6281007000901']);
        $b = $off->items()->create($good + ['barcode' => '6281007000902']);
        $bad = $off->items()->create(['name' => 'Fresh Yoghurt', 'name_en' => 'Fresh Yoghurt', 'barcode' => '6281007000903', 'category' => 'ألبان وأجبان', 'unit' => 'pcs']);
        $this->assertTrue($b->is_valid);

        $stats = app(LibraryAudit::class)->audit($off);
        $this->assertSame(1, $stats['issues']['duplicate']);
        $this->assertTrue($a->refresh()->is_valid);
        $this->assertSame(['duplicate'], $b->refresh()->issues);
        $this->assertEqualsCanonicalizing(['ar', 'brand', 'size'], $bad->refresh()->issues);

        $est = Establishment::create(['name' => 'متجر']);
        $lib = app(ProductLibrary::class);
        $lib->enable($est, $off);
        $this->assertSame([$a->id], $lib->search($est, 'حليب المراعي')->pluck('id')->all());
        $this->assertSame([$a->id], $lib->search($est, 'almarai milk')->pluck('id')->all());
        $this->assertSame([], $lib->search($est, 'yoghurt')->pluck('id')->all());
        // المخالف يبقى متاحًا بمسح الباركود
        $this->assertSame([$bad->id], $lib->search($est, '6281007000903')->pluck('id')->all());
    }

    public function test_seeded_library_search_in_arabic_and_english_shows_brand_and_size(): void
    {
        $est = Establishment::create(['name' => 'صيدلية']);
        $lib = app(ProductLibrary::class);
        // مكتبة واحدة في كل مرة (TAS-3697)
        $use = fn (string $key) => $lib->enable($est, Library::where('key', $key)->firstOrFail());
        $use('grocery');
        $milk = $lib->search($est, 'حليب المراعي');
        $this->assertNotEmpty($milk);
        $this->assertStringStartsWith('المراعي', $milk->first()->name);
        $this->assertNotNull($milk->first()->sizeLabel());
        app()->setLocale('en');
        $row = $lib->row($lib->search($est, 'almarai milk')->first());
        $this->assertStringStartsWith('Almarai', $row['name']);
        $names = $lib->search($est, 'حليب', 20)->pluck('name')->all();
        $this->assertSame($names, array_values(array_unique($names)));
        $use('pharmacy');
        $this->assertNotEmpty($lib->search($est, 'panadol'));
        $this->assertNotEmpty($lib->search($est, 'بانادول'));
        $this->assertEmpty($lib->search($est, 'حليب المراعي'));
        $use('electronics');
        $this->assertNotEmpty($lib->search($est, 'iphone'));
    }

    public function test_admin_form_and_csv_import_reject_items_that_break_the_rule(): void
    {
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $lib = Library::where('key', 'grocery')->firstOrFail();
        $this->actingAs($admin, 'platform');
        $base = ['brand' => 'الصافي', 'brand_en' => 'Al Safi', 'category' => 'ألبان وأجبان', 'net_amount' => 1, 'net_unit' => 'l', 'unit' => 'pcs', 'price' => 7];

        $this->post(route('admin.libraries.items.store', $lib), $base + ['name' => 'حليب طازج', 'name_en' => 'Fresh Milk'])->assertSessionHasErrors('name');
        $this->post(route('admin.libraries.items.store', $lib), $base + ['name' => 'الصافي حليب طازج 1 لتر'])->assertSessionHasErrors('name_en');
        $this->post(route('admin.libraries.items.store', $lib), ['brand' => null, 'brand_en' => null] + $base + ['name' => 'حليب طازج 1 لتر', 'name_en' => 'Fresh Milk 1L'])->assertSessionHasErrors('brand');
        $this->post(route('admin.libraries.items.store', $lib), $base + ['name' => 'الصافي حليب طازج تجريبي 1 لتر', 'name_en' => 'Al Safi Test Fresh Milk 1L'])->assertSessionHasNoErrors();
        $item = $lib->items()->where('name', 'الصافي حليب طازج تجريبي 1 لتر')->firstOrFail();
        $this->assertTrue($item->is_valid);
        // مكرر
        $this->post(route('admin.libraries.items.store', $lib), $base + ['name' => 'الصافي حليب طازج تجريبي 1 لتر', 'name_en' => 'Al Safi Test Fresh Milk 1L'])->assertSessionHasErrors('name');
        // صفحة المكتبة: عدّاد التدقيق والتصفية
        $this->get(route('admin.libraries.show', [$lib, 'status' => 'valid']))->assertOk()->assertSee('مطابق للقاعدة')->assertSee('الصافي حليب طازج تجريبي 1 لتر');

        $csv = "name,name_en,brand,brand_en,category,size,price\n"
            ."الصافي لبن طازج تجريبي 2 لتر,Al Safi Test Fresh Laban 2L,الصافي,Al Safi,ألبان وأجبان,2 l,11\n"
            ."لبن بلا علامة,Laban,,,ألبان وأجبان,,5\n";
        $this->post(route('admin.libraries.import', $lib), ['file' => UploadedFile::fake()->createWithContent('lib.csv', $csv)])->assertSessionHas('status');
        $this->assertTrue($lib->items()->where('name', 'الصافي لبن طازج تجريبي 2 لتر')->where('is_valid', true)->exists());
        $this->assertFalse($lib->items()->where('name', 'لبن بلا علامة')->exists());
        $this->assertStringContainsString('1', session('status'));
    }
}
