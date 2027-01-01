<?php

namespace Tests\Feature;

use App\Models\DataImport;
use App\Models\Location;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\DataImporter;
use App\Services\PriceLists;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الوصف وسعر الجملة وقابلية البيع والشراء، واستيراد ملفات الأنظمة الأخرى بأعمدة لكل موقع («1 Quantity»، «1 Retail Price»…) */
class ProductImportLocationsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
    }

    private function csv(array $rows): UploadedFile
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");
        foreach ($rows as $r) {
            fputcsv($h, $r);
        }
        rewind($h);

        return UploadedFile::fake()->createWithContent('simpleProducts.csv', stream_get_contents($h));
    }

    private function form(array $over = []): array
    {
        return $over + ['name' => 'سماعة اختبار', 'sku' => 'HS-T1', 'type' => 'stock', 'unit' => 'حبة', 'price' => 100, 'cost' => 60, 'is_active' => 1];
    }

    public function test_product_form_saves_description_wholesale_price_and_sale_flags(): void
    {
        $this->actingAs($this->owner)->post(route('products.store'), $this->form(['description' => 'ضمان سنة', 'wholesale_price' => 85, 'online_price' => 105, 'is_sellable' => 1, 'is_purchasable' => 0]))->assertSessionHasNoErrors();
        $p = Product::where('sku', 'HS-T1')->firstOrFail();
        $this->assertSame(['ضمان سنة', true, false], [$p->description, $p->is_sellable, $p->is_purchasable]);
        $this->assertSame(85.0, (float) $p->formValues()['wholesale_price']);
        $this->assertSame(105.0, (float) $p->formValues()['online_price']);
        $online = PriceLists::online($this->owner->establishment_id);
        $this->assertTrue($online->with_promotions); // عروض المتجر تبقى تعمل مع سعر الأونلاين
        $this->assertSame(105.0, $online->priceFor($p, null, 1, 100)['price']);

        // قائمة «سعر الجملة» تُنشأ مرة واحدة، والسعر فيها يُطبَّق كأي قائمة أسعار
        $list = PriceLists::wholesale($this->owner->establishment_id);
        $this->assertSame(PriceLists::WHOLESALE, $list->code);
        $this->assertSame(85.0, $list->priceFor($p, null, 1, 100)['price']);

        // المشتريات لا تعرض الصنف غير القابل للشراء
        $this->get(route('purchases.index'))->assertOk()->assertDontSee('HS-T1');

        // التعديل: تفريغ سعر الجملة يحذفه، وإيقاف البيع يخفيه من عروض الأسعار
        $this->put(route('products.update', $p), $this->form(['wholesale_price' => '', 'online_price' => '', 'is_sellable' => 0, 'is_purchasable' => 1]))->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->formValues()['wholesale_price']);
        $this->assertSame(1, PriceList::where('code', PriceLists::WHOLESALE)->where('establishment_id', $this->owner->establishment_id)->count());
        $this->get(route('quotations.create'))->assertOk()->assertDontSee('HS-T1');
        $this->get(route('purchases.index'))->assertOk()->assertSee('HS-T1');

        // الإضافة السريعة (بدون الخانات) تبقي الصنف قابلًا للبيع والشراء
        $this->postJson(route('products.quick'), ['name' => 'سريع', 'price' => 5])->assertCreated();
        $quick = Product::where('name', 'سريع')->firstOrFail();
        $this->assertTrue($quick->fresh()->is_sellable && $quick->fresh()->is_purchasable);
    }

    public function test_import_reads_per_location_columns_from_another_system(): void
    {
        $est = $this->owner->establishment_id;
        $locs = Location::whereIn('branch_id', $this->owner->branchIds())->orderBy('branch_id')->orderBy('id')->get();
        $a = $locs->first();
        $b = $locs->first(fn ($l) => $l->branch_id !== $a->branch_id) ?? $this->markTestSkipped('السيدر يحتاج فرعين');
        $head = ['Product Name', 'Product SKU', 'BarCode', 'Category', 'Supplier', 'Brand', 'Description', 'Sellable', 'type', 'Enable stock management', 'Weighted', 'Tracked by batch', 'Tracked by serial', 'Purchasable', 'Cost'];
        foreach (['4', '1', '2'] as $n) {
            array_push($head, "$n Quantity", "$n Buy Price", "$n Retail Price", "$n WholeSale Price", "$n Online Price", "$n Tax Code");
        }
        $rows = [$head,
            // السعر الأكثر تكرارًا 45، والموقع 2 بسعر 50 فيصير سعرًا لفرعه، وسعر الأونلاين 48
            ['شاحن جداري PD 30W', 'IMP-749325', '6977623103453', 'شواحن', '', 'DENX', 'ضمان 5 شهور', 'Yes', 'simple', 'Yes', 'No', 'No', 'No', 'Yes', '0',
                '0', '35', '45.00', '40.00', '48.00', 'S', '3', '35', '45.00', '40.00', '48.00', 'S', '7', '36', '50.00', '0.00', '0.00', 'S'],
            // رمز بمسافات، وباركود نصي، وغير قابل للبيع، وخارج نطاق الضريبة
            ['كيس تغليف', 'AZDOME CAMRA', 'رقم الظريبي', '', '', '', '', 'No', 'simple', 'No', 'No', 'No', 'No', 'No', '2',
                '0', '0', '0.00', '0.00', '0.00', 'VATEX-SA-OOS', '0', '0', '0.00', '0.00', '0.00', 'VATEX-SA-OOS', '0', '0', '0.00', '0.00', '0.00', 'S'],
        ];
        $this->actingAs($this->owner)->post(route('imports.store'), ['type' => 'products', 'file' => $this->csv($rows)])->assertRedirect();
        $import = DataImport::latest('id')->firstOrFail();

        // أعمدة المواقع لا تظهر في الربط العادي، وسعر البيع ليس ناقصًا لأنه في أعمدة المواقع
        $this->assertSame(['4', '1', '2'], array_map('strval', array_keys(DataImporter::locationGroups($import->headers))));
        $this->assertNotContains('price', $import->mapping());
        $this->assertSame([], app(DataImporter::class)->missingRequired($import));
        foreach (['description', 'is_sellable', 'is_purchasable', 'stock_managed', 'is_weighed', 'track_batches', 'track_serials', 'cost', 'brand'] as $f) {
            $this->assertContains($f, $import->mapping());
        }
        $this->get(route('imports.show', $import))->assertOk()->assertSee('أعمدة المواقع في الملف')->assertSee('الموقع «4»')->assertSee('بلا إدارة مخزون')->assertSee('كمية غير محدودة');

        $this->put(route('imports.update', $import), ['mode' => 'create', 'mapping' => $import->mapping(), 'location_id' => $a->id,
            'group_locations' => ['1' => $a->id, '2' => $b->id]])->assertRedirect();
        $this->assertEquals([4 => null, 1 => $a->id, 2 => $b->id], $import->fresh()->options['locations']); // MySQL يرتّب مفاتيح JSON
        $this->post(route('imports.run', $import->fresh()))->assertRedirect();
        $this->assertSame(2, $import->fresh()->created_count);

        $p = Product::where('establishment_id', $est)->where('sku', 'IMP-749325')->with('branchPrices', 'wholesaleItem', 'onlineItem', 'brand', 'category')->firstOrFail();
        $this->assertSame([45.0, 35.0, 'ضمان 5 شهور', 'DENX', 'شواحن', true], [(float) $p->price, (float) $p->cost, $p->description, $p->brand->name, $p->category->name, $p->branch_pricing]);
        $this->assertSame([$b->branch_id => 50.0], $p->branchPrices->mapWithKeys(fn ($bp) => [$bp->branch_id => (float) $bp->price])->all());
        $this->assertSame(40.0, (float) $p->wholesaleItem->price);
        $this->assertSame(48.0, (float) $p->onlineItem->price);
        $qty = fn ($loc) => (float) DB::table('stock_levels')->where(['location_id' => $loc->id, 'product_id' => $p->id])->value('quantity');
        $this->assertSame([3.0, 7.0], [$qty($a), $qty($b)]);

        $bag = Product::where('establishment_id', $est)->where('sku', 'AZDOME-CAMRA')->firstOrFail();
        $this->assertSame([false, false, 'stock', 2.0], [$bag->is_sellable, $bag->is_purchasable, $bag->type, (float) $bag->cost]);
        // بلا إدارة مخزون في النظام السابق = كمية غير محدودة (TAS-3771)، والمُدار يبقى برصيده
        $this->assertSame([true, false, false, true], [$bag->unlimited_stock, $bag->isStocked(), $p->unlimited_stock, $p->isStocked()]);
        $this->assertSame('O', TaxRate::find($bag->tax_rate_id)->category);
        $this->assertSame(0, $bag->barcodes()->count());
        $this->assertNull($bag->onlineItem); // سعر أونلاين صفر = يُباع بسعر المحل
        $warnings = collect($import->fresh()->results)->firstWhere('key', 'AZDOME-CAMRA')['warnings'];
        $this->assertContains('الباركود «رقم» غير صالح — لم يُستورد.', $warnings);
        $this->assertTrue(collect($warnings)->contains(fn ($w) => str_contains($w, 'يُحفظ «AZDOME-CAMRA»')));
    }

    public function test_update_imports_quantities_only_where_the_product_never_moved(): void
    {
        $est = $this->owner->establishment_id;
        $loc = Location::whereIn('branch_id', $this->owner->branchIds())->orderBy('branch_id')->orderBy('id')->first();
        $this->actingAs($this->owner)->post(route('products.store'), $this->form(['sku' => 'OLD-1', 'name' => 'مستورد سابقًا']))->assertSessionHasNoErrors();
        $moved = Product::where('establishment_id', $est)->where('type', 'stock')->whereIn('id', DB::table('stock_movements')->where('location_id', $loc->id)->select('product_id'))->firstOrFail();
        $before = (float) DB::table('stock_levels')->where(['location_id' => $loc->id, 'product_id' => $moved->id])->value('quantity');
        $rows = [['Product Name', 'Product SKU', '1 Quantity', '1 Retail Price'], ['مستورد سابقًا', 'OLD-1', '6', '100'], [$moved->name, $moved->sku, '999', (string) $moved->price]];
        $this->post(route('imports.store'), ['type' => 'products', 'file' => $this->csv($rows)])->assertRedirect();
        $import = DataImport::latest('id')->firstOrFail();
        $this->put(route('imports.update', $import), ['mode' => 'upsert', 'mapping' => $import->mapping(), 'group_locations' => ['1' => $loc->id]])->assertRedirect();
        $this->post(route('imports.run', $import->fresh()))->assertRedirect();
        $this->assertSame(2, $import->fresh()->updated_count);
        $old = Product::where('establishment_id', $est)->where('sku', 'OLD-1')->firstOrFail();
        $this->assertSame(6.0, (float) DB::table('stock_levels')->where(['location_id' => $loc->id, 'product_id' => $old->id])->value('quantity'));
        $this->assertSame($before, (float) DB::table('stock_levels')->where(['location_id' => $loc->id, 'product_id' => $moved->id])->value('quantity'));
        $this->assertStringContainsString('يُعدَّل بالجرد', implode(' ', collect($import->fresh()->results)->firstWhere('key', $moved->sku)['warnings']));
    }
}
