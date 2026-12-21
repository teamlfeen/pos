<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DataImport;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** السعر قبل الخصم وصور الصنف من روابط ملف الاستيراد (TAS-3771) */
class ProductComparePriceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->owner->establishment->update(['prices_include_vat' => true]);
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'was-shop', 'name' => 'متجر الشطب', 'is_active' => true, 'pickup' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->pluck('product_id'))->firstOrFail();
        DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $this->product->id])->update(['quantity' => 5]);
    }

    private function csv(array $rows): UploadedFile
    {
        $h = fopen('php://temp', 'r+');
        foreach ($rows as $r) {
            fputcsv($h, $r);
        }
        rewind($h);

        return UploadedFile::fake()->createWithContent('data.csv', stream_get_contents($h));
    }

    public function test_product_form_saves_compare_price_and_store_strikes_it_only_when_higher(): void
    {
        $p = $this->product;
        $this->actingAs($this->owner)->put(route('products.update', $p), ['name' => $p->name, 'sku' => $p->sku, 'type' => 'stock', 'unit' => $p->unit, 'price' => 40, 'compare_price' => 55, 'cost' => 10, 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $this->assertEquals(55, (float) $p->fresh()->compare_price);
        $this->assertEquals(55, $p->fresh()->formValues()['compare_price']);

        $page = $this->get(route('store.product', [$this->store->slug, $p->public_id], false))->assertOk();
        $this->assertMatchesRegularExpression('~id="was"[^>]*class="[^"]*line-through[^"]*"[^>]*>55\.00<~', $page->getContent());
        $this->assertStringNotContainsString('id="offerBadge" class="absolute start-4 top-4 rounded-full bg-accent-600 px-3 py-1 text-xs font-bold text-on-accent hidden"', $page->getContent());
        // البطاقة في صفحة كل المنتجات
        $this->assertMatchesRegularExpression('~data-card-was>55\.00</s>~', $this->get(route('store.products', [$this->store->slug], false))->assertOk()->getContent());

        // يساوي السعر أو أقل: لا شطب
        $p->update(['compare_price' => 40]);
        $page = $this->get(route('store.product', [$this->store->slug, $p->public_id], false))->assertOk();
        $this->assertMatchesRegularExpression('~id="was"[^>]*class="[^"]*hidden[^"]*"~', $page->getContent());
        $this->assertDoesNotMatchRegularExpression('~data-card-was>\d~', $this->get(route('store.products', [$this->store->slug], false))->getContent());

        // يُمسح من النموذج بتركه فارغًا
        $this->put(route('products.update', $p), ['name' => $p->name, 'sku' => $p->sku, 'type' => 'stock', 'unit' => $p->unit, 'price' => 40, 'compare_price' => '', 'cost' => 10, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->compare_price);
    }

    public function test_import_maps_compare_price_and_image_links_downloaded_in_background(): void
    {
        Storage::fake('local');
        $png = (function () {
            $im = imagecreatetruecolor(20, 20);
            ob_start();
            imagepng($im);

            return ob_get_clean();
        })();
        Http::fake([
            'https://93.184.216.34/a.png' => Http::response($png, 200, ['Content-Type' => 'image/png']),
            'https://93.184.216.34/b.png' => Http::response($png, 200, ['Content-Type' => 'image/png']),
            'https://93.184.216.34/broken.png' => Http::response('not an image', 200),
            '*' => Http::response('', 404),
        ]);

        $this->actingAs($this->owner)->post(route('imports.store'), ['type' => 'products', 'file' => $this->csv([
            ['Product Name', 'SKU', 'Price', 'Compare at price', 'Images'],
            ['عطر العود', 'OUD-1', '90', '120', 'https://93.184.216.34/a.png | https://93.184.216.34/broken.png | http://93.184.216.34/c.png | https://93.184.216.34/b.png'],
            ['بخور', 'BKH-1', '50', '40', ''],
        ])])->assertRedirect();
        $import = DataImport::latest('id')->firstOrFail();
        $this->assertSame([0 => 'name', 1 => 'sku', 2 => 'price', 3 => 'compare_price', 4 => 'images'], $import->mapping());
        $this->get(route('imports.show', $import))->assertOk()->assertSee('المقبول https فقط')->assertSee('ليس أكبر من سعر البيع');

        $this->post(route('imports.run', $import))->assertRedirect();
        $this->assertSame(2, $import->fresh()->created_count);
        $oud = Product::where('establishment_id', $this->owner->establishment_id)->where('sku', 'OUD-1')->firstOrFail();
        $this->assertEquals(120, (float) $oud->compare_price);
        // الأولى صورة الصنف، والمعطوبة تُتجاهل، والثانية في المعرض
        $this->assertNotNull($oud->image_path);
        $this->assertCount(1, (array) $oud->gallery);
        Storage::disk('local')->assertExists([$oud->image_path, $oud->gallery[0]]);
        Http::assertNotSent(fn ($r) => str_starts_with($r->url(), 'http://'));
        $this->assertEquals(40, (float) Product::where('establishment_id', $this->owner->establishment_id)->where('sku', 'BKH-1')->value('compare_price'));
    }

    public function test_image_links_to_internal_addresses_are_refused(): void
    {
        Http::fake();
        $this->assertNull(\App\Jobs\ImportProductImages::fetch('https://127.0.0.1/a.png'));
        $this->assertNull(\App\Jobs\ImportProductImages::fetch('https://10.0.0.5/a.png'));
        $this->assertNull(\App\Jobs\ImportProductImages::fetch('https://169.254.169.254/latest'));
        Http::assertNothingSent();
    }
}
