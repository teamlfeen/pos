<?php

namespace Tests\Feature;

use App\Mcp\Tools;
use App\Models\CashRegister;
use App\Models\McpClient;
use App\Models\McpGrant;
use App\Models\PlatformAdmin;
use App\Models\Product;
use App\Models\ProductLibrary as Library;
use App\Models\ProductLibraryItem;
use App\Models\User;
use App\Services\LibraryImport\OpenFoodFacts;
use App\Services\ProductLibrary;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** مكتبة المنتجات الاستهلاكية في السعودية من Open Food Facts (TAS-2983) */
class ProductLibraryOffTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
    }

    private function hit(string $code, array $extra = []): array
    {
        return $extra + ['code' => $code, 'product_name_ar' => 'منتج '.$code, 'product_name_en' => 'Product '.$code, 'brands' => ['xx:Brand'],
            'image_front_url' => 'https://images.openfoodfacts.org/images/products/'.$code.'/front_ar.3.400.jpg'];
    }

    /**
     * مصدر وهمي: البادئة 6 فيها أكثر من 10 آلاف فتُقسَّم، و62 فيها 150 صنفًا على صفحتين، والباقي فارغ.
     * يعيد سجل الطلبات (البادئة والصفحة).
     */
    private function fakeSource(array &$calls): void
    {
        Http::fake(function (Request $r) use (&$calls) {
            if (! str_starts_with($r->url(), OpenFoodFacts::ENDPOINT)) {
                return Http::response($this->png(), 200, ['Content-Type' => 'image/png']);
            }
            preg_match('/code:(\d+)\*/', $r['q'], $m);
            $prefix = $m[1];
            $page = (int) $r['page'];
            $calls[] = $prefix.'#'.$page;
            if ($prefix === '6') {
                return Http::response(['hits' => [], 'count' => 10000]);
            }
            if ($prefix === '62') {
                $codes = range(($page - 1) * 100, min(149, $page * 100 - 1));

                return Http::response(['count' => 150, 'hits' => array_map(fn ($i) => $this->hit('62810000'.str_pad((string) $i, 5, '0', STR_PAD_LEFT)), $codes)]);
            }
            if ($prefix === '0') {
                // بلا اسم (يُتخطّى)، وباركود موجود في مكتبة البقالة (لا يتكرر)
                return Http::response(['count' => 2, 'hits' => [['code' => '0000546102000'], $this->hit((string) ProductLibraryItem::whereNotNull('barcode')->value('barcode'))]]);
            }

            return Http::response(['count' => 0, 'hits' => []]);
        });
    }

    public function test_map_cleans_names_brand_size_and_category(): void
    {
        \App\Services\LibraryImport\Normalizer::useOverrides([]); // المصدر كما هو، بلا التصحيحات المراجعة
        $row = OpenFoodFacts::map(['code' => '6281007000123', 'product_name' => 'حليب طازج كامل الدسم', 'product_name_en' => 'Fresh Milk', 'brands' => ['xx:السعر 10 ريال', 'en:Almarai'],
            'product_quantity' => 1000, 'product_quantity_unit' => 'ml', 'image_front_url' => 'https://images.openfoodfacts.org/x.jpg']);
        $this->assertSame('المراعي حليب طازج كامل الدسم 1 لتر', $row['name']);
        $this->assertSame('Almarai Fresh Milk 1L', $row['name_en']);
        $this->assertSame(['المراعي', 'Almarai'], [$row['brand'], $row['brand_en']]);
        $this->assertSame(['ألبان وأجبان', 'Dairy & cheese'], [$row['category'], $row['category_en']]);
        $this->assertSame([1.0, 'l'], [$row['net_amount'], $row['net_unit']]);

        $en = OpenFoodFacts::map(['code' => '6281000400159', 'product_name' => 'Lala Bars 34g', 'brands' => ['xx:Lala'], 'product_quantity' => 34, 'product_quantity_unit' => 'g', 'image_front_url' => 'http://evil.test/x.jpg']);
        $this->assertSame('Lala Bars 34g', $en['name']);
        $this->assertNull($en['image_url']);
        $this->assertSame('وجبات خفيفة وحلويات', $en['category']);
        $this->assertSame('منتجات متنوعة', OpenFoodFacts::category('مخلوط داخلي Barley')[0]);
        $this->assertSame('ألبان وأجبان', OpenFoodFacts::category('شاي بالحليب')[0]);
        $this->assertSame('مشروبات', OpenFoodFacts::category('Barley Coffee')[0]);
        $this->assertSame('مجمدات', OpenFoodFacts::category('آيس كريم فانيلا')[0]);

        $noisy = OpenFoodFacts::map(['code' => '6281007063081', 'product_name' => '6281007063081 Almarai Lite mozzarella cheese 180g في ٣٠ غرام ٧٠ سعرة حرارية']);
        $this->assertSame('Almarai Lite Mozzarella Cheese 180g', $noisy['name']);
        $this->assertSame('Almarai Lite Mozzarella Cheese 180g', $noisy['name_en']);

        $this->assertNull(OpenFoodFacts::map(['code' => '0000546102000']));
        $this->assertNull(OpenFoodFacts::map(['code' => '12', 'product_name' => 'x y']));
        \App\Services\LibraryImport\Normalizer::useOverrides(null);
    }

    public function test_import_splits_large_prefixes_resumes_and_skips_duplicates(): void
    {
        $calls = [];
        $this->fakeSource($calls);
        $off = app(OpenFoodFacts::class);

        $r = $off->run(3); // 0، ثم 1، ثم 2
        $this->assertFalse($r['done']);
        $this->assertSame(['0#1', '1#1', '2#1'], $calls);
        $library = Library::where('key', OpenFoodFacts::KEY)->firstOrFail();
        $this->assertTrue($library->barcode_lookup);
        $this->assertSame(0, $library->items()->count());
        $this->assertSame(2, $library->sync['skipped']);

        $calls = [];
        $r = $off->run(100);
        $this->assertTrue($r['done']);
        $this->assertContains('6#1', $calls);
        $this->assertContains('62#2', $calls);
        $this->assertNotContains('6#2', $calls);
        $this->assertSame(150, $library->items()->count());
        $this->assertNotNull($library->fresh()->synced_at);
        $this->assertSame(150, $library->fresh()->sync['last']['added']);

        // دورة جديدة: لا تكرار، والسعر الذي وضعته المنصة يبقى، والاسم المعدّل في المصدر يُحدَّث
        $item = $library->items()->where('barcode', '6281000000007')->firstOrFail();
        $this->assertSame('منتج 6281000000007', $item->name);
        $this->assertStringContainsString('brand', $item->search);
        $item->update(['price' => 4.5, 'name' => 'قديم']);
        $off->run(100);
        $this->assertSame(150, $library->items()->count());
        $this->assertEquals(4.5, $item->fresh()->price);
        $this->assertSame('منتج 6281000000007', $item->fresh()->name);
    }

    public function test_failed_fetch_keeps_progress_and_is_shown_to_admin(): void
    {
        Http::fake([OpenFoodFacts::ENDPOINT.'*' => Http::response('down', 503)]);
        $this->artisan('library:import-off', ['--pages' => 2])->assertFailed();
        $library = Library::where('key', OpenFoodFacts::KEY)->firstOrFail();
        $this->assertStringContainsString('HTTP 503', $library->sync['error']);

        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.libraries.show', $library))->assertOk()
            ->assertSee('Open Food Facts')->assertSee(__('آخر محاولة فشلت:'))->assertSee(__('يُقترح صنفها بمسح الباركود في كل المتاجر، ولو لم تُفعّل المكتبة.'));
    }

    public function test_barcode_lookup_for_every_store_and_price_required(): void
    {
        Storage::fake('local');
        $calls = [];
        $this->fakeSource($calls);
        app(OpenFoodFacts::class)->run(100);
        $item = ProductLibraryItem::where('barcode', '6281000000042')->firstOrFail();
        $est = $this->owner->establishment;
        foreach (app(ProductLibrary::class)->enabledIds($est) as $id) {
            app(ProductLibrary::class)->enable($est, Library::find($id), false);
        }

        // الاسم لا يبحث في مكتبة غير مفعّلة، والباركود يبحث (ومنه بلا الأصفار الأولى وبإكمالها إلى 13 رقمًا)
        $this->actingAs($this->owner)->getJson(route('products.library.search', ['q' => 'منتج 6281000000042']))->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(route('products.library.search', ['q' => '6281000000042']))->assertOk()
            ->assertJsonPath('items.0.id', $item->id)->assertJsonPath('items.0.needs_price', true)->assertJsonPath('items.0.brand', 'Brand');
        $this->get(route('products', ['q' => '6281000000042']))->assertOk()->assertSee('data-library-hits', false)->assertSee(__('سعرك'));

        // بلا سعر: يُطلب السعر، ثم يُضاف بسعر التاجر وتُنزَّل الصورة مرة واحدة للمكتبة
        $this->postJson(route('products.library.adopt', $item))->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->postJson(route('products.library.adopt', $item), ['price' => 7.25])->assertCreated()->assertJsonPath('product.name', 'منتج 6281000000042');
        $p = Product::where('establishment_id', $est->id)->where('name', 'منتج 6281000000042')->firstOrFail();
        $this->assertEquals(7.25, (float) $p->price);
        $this->assertNotNull($p->image_path);
        $this->assertSame('منتجات متنوعة', $p->category?->name);
        $this->assertNotNull($item->fresh()->image_path);
        $this->assertSame(1, $item->fresh()->adopted);
        // المسح مرة أخرى لا يقترحه لأنه صار عند التاجر
        $this->getJson(route('products.library.search', ['q' => '6281000000042']))->assertOk()->assertJsonCount(0, 'items');

        // صنف آخر من المكتبة نفسها بلا باركود لا يُضاف إلا بتفعيلها
        $noCode = Library::where('key', OpenFoodFacts::KEY)->firstOrFail()->items()->create(['name' => 'بلا باركود', 'price' => 0]);
        $this->postJson(route('products.library.adopt', $noCode), ['price' => 1])->assertNotFound();
    }

    public function test_pos_scans_unknown_barcode_and_asks_for_price(): void
    {
        Storage::fake('local');
        $calls = [];
        $this->fakeSource($calls);
        app(OpenFoodFacts::class)->run(100);
        $est = $this->owner->establishment;
        foreach (app(ProductLibrary::class)->enabledIds($est) as $id) {
            app(ProductLibrary::class)->enable($est, Library::find($id), false);
        }
        $register = CashRegister::whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()
            ->assertSee('const LIB = JSON.parse', false)->assertSee('names\u0022:false', false)->assertSee('id="libDlg"', false);

        $item = ProductLibraryItem::where('barcode', '6281000000099')->firstOrFail();
        $this->postJson(route('pos.library', [$register, $item]))->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->postJson(route('pos.library', [$register, $item]), ['price' => 3])->assertCreated()->assertJsonPath('product.price', 3);

        // مكتبة البحث بالباركود موقوفة: لا رابط للمكتبة في نقطة البيع
        Library::where('key', OpenFoodFacts::KEY)->update(['is_active' => false]);
        $this->get(route('pos', ['register' => $register->id]))->assertOk()->assertSee('const LIB = null', false);
    }

    public function test_admin_imports_from_panel_and_mcp_needs_price(): void
    {
        $calls = [];
        $this->fakeSource($calls);
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.libraries.index'))->assertOk()->assertSee(__('استيراد من Open Food Facts'))->assertSee(__('أصناف المنصة (يدوي أو ملف CSV)'));
        $this->post(route('admin.libraries.sync'))->assertRedirect()->assertSessionHas('status');
        $library = Library::where('key', OpenFoodFacts::KEY)->firstOrFail();
        $this->post(route('admin.libraries.sync'))->assertRedirect(route('admin.libraries.show', $library));
        $this->get(route('admin.libraries.index'))->assertOk()->assertDontSee(__('استيراد من Open Food Facts'))->assertSee('المنتجات الاستهلاكية في السعودية');
        $this->get(route('admin.libraries.show', [$library, 'q' => 'منتج']))->assertOk()->assertSee(__('بلا سعر'))->assertSee(__('تحديث الآن'));

        $client = McpClient::create(['client_id' => (string) Str::uuid(), 'name' => 'Claude', 'redirect_uris' => ['https://claude.ai/cb']]);
        $grant = McpGrant::create(['establishment_id' => $this->owner->establishment_id, 'user_id' => $this->owner->id, 'mcp_client_id' => $client->id, 'scopes' => ['products.read', 'products.write']]);
        $tools = new Tools($grant);
        $code = $library->items()->value('barcode');
        [$res, $err] = $tools->call('library_search', ['search' => $code]);
        $this->assertFalse($err);
        $this->assertNull($res['items'][0]['suggested_price']);
        [, $err] = $tools->call('library_add', ['item' => $res['items'][0]['item']]);
        $this->assertTrue($err);
        [$add, $err] = $tools->call('library_add', ['item' => $res['items'][0]['item'], 'price' => 5]);
        $this->assertFalse($err, json_encode($add, JSON_UNESCAPED_UNICODE));
    }

    private function png(): string
    {
        $im = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }
}
