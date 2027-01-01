<?php

namespace Tests\Feature;

use App\Mcp\Tools;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\McpClient;
use App\Models\McpGrant;
use App\Models\PlatformAdmin;
use App\Models\Product;
use App\Models\ProductLibrary as Library;
use App\Models\ProductLibraryItem;
use App\Models\User;
use App\Services\ProductLibrary;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** مكتبة المنتجات الجاهزة (TAS-2978) */
class ProductLibraryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Library $grocery;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->grocery = Library::where('key', 'grocery')->firstOrFail();
    }

    private function item(string $name): ProductLibraryItem
    {
        return $this->grocery->items()->where('name', $name)->firstOrFail();
    }

    public function test_seeded_libraries_have_sized_names_and_by_kilo_produce(): void
    {
        $this->assertSame(['grocery', 'cafe', 'sweets', 'pharmacy', 'perfumes', 'electronics', 'clothing', 'household'], Library::orderBy('id')->pluck('key')->all());
        $this->assertGreaterThan(400, $this->grocery->items()->count());
        $milk = $this->item('المراعي حليب طازج كامل الدسم 1 لتر');
        $this->assertSame('Almarai Fresh Full Fat Milk 1L', $milk->name_en);
        $this->assertSame(['المراعي', 'Almarai'], [$milk->brand, $milk->brand_en]);
        $this->assertSame('ألبان وأجبان', $milk->category);
        $this->assertSame('Dairy & Cheese', $milk->category_en);
        $this->assertSame(['l', 1.0], [$milk->net_unit, $milk->net_amount]);
        $this->assertTrue($this->grocery->items()->where('name', 'المراعي حليب طازج كامل الدسم 2 لتر')->exists());
        $tomato = $this->item('طماطم');
        $this->assertSame(['kg', null], [$tomato->unit, $tomato->net_amount]);
        // التكرار لا يضاعف الأصناف
        $n = ProductLibraryItem::count();
        $this->seed(\Database\Seeders\ProductLibrarySeeder::class);
        $this->assertSame($n, ProductLibraryItem::count());
    }

    public function test_search_hides_merchant_products_and_adopt_creates_product_with_suggested_price(): void
    {
        $est = $this->owner->establishment;
        $lib = app(ProductLibrary::class);
        $this->assertSame([$this->grocery->id], $lib->enabledIds($est));

        $hits = $this->actingAs($this->owner)->getJson(route('products.library.search', ['q' => 'حليب طازج']))->assertOk()->json('items');
        $this->assertContains('المراعي حليب طازج كامل الدسم 1 لتر', array_column($hits, 'name'));
        $milk = $this->item('المراعي حليب طازج كامل الدسم 1 لتر');
        $milk->update(['barcode' => '6281007000017']);
        $this->getJson(route('products.library.search', ['q' => '6281007000017']))->assertOk()->assertJsonPath('items.0.id', $milk->id);

        $res = $this->postJson(route('products.library.adopt', $milk))->assertCreated()->assertJsonPath('product.name', 'المراعي حليب طازج كامل الدسم 1 لتر')
            ->assertJsonPath('product.barcode', '6281007000017');
        $p = Product::findOrFail($res->json('product.id'));
        $this->assertSame($est->id, $p->establishment_id);
        $this->assertEquals($lib->priceFor($est->refresh(), $milk), (float) $p->price);
        $this->assertSame('Almarai Fresh Full Fat Milk 1L', $p->name_en);
        $this->assertSame(['l', 1.0], [$p->net_unit, (float) $p->net_amount]);
        $this->assertSame('ألبان وأجبان', $p->category?->name);
        $this->assertSame(1, $milk->refresh()->adopted);

        // بعد إضافته لا يظهر في نتائج المكتبة، والإضافة الثانية تعيد الصنف نفسه
        $this->assertNotContains($milk->id, array_column($this->getJson(route('products.library.search', ['q' => 'حليب طازج']))->json('items'), 'id'));
        $this->postJson(route('products.library.adopt', $milk))->assertCreated()->assertJsonPath('product.id', $p->id);
        $this->assertSame(1, Product::where('establishment_id', $est->id)->where('name', $milk->name)->count());

        // سعر يكتبه التاجر من صفحة الأصناف
        $rice = $this->item('أبو كاس أرز بسمتي 5 كغ');
        $this->from(route('products'))->post(route('products.library.adopt', $rice), ['price' => 49.5])->assertRedirect(route('products'))->assertSessionHas('status');
        $this->assertEquals(49.5, Product::where('establishment_id', $est->id)->where('name', $rice->name)->value('price'));
    }

    public function test_price_without_vat_and_disabled_library_and_other_stores(): void
    {
        $est = $this->owner->establishment;
        $est->update(['prices_include_vat' => false]);
        $water = $this->item('نوفا مياه شرب 1.5 لتر × 6');
        $rate = (float) \App\Services\Tax::default($est)?->rate;
        $this->assertEquals(round($water->price / (1 + $rate / 100), 2), app(ProductLibrary::class)->priceFor($est->refresh(), $water));

        // مكتبة غير مفعّلة: لا بحث ولا إضافة
        $cafe = Library::where('key', 'cafe')->firstOrFail();
        $latte = $cafe->items()->where('name', 'لاتيه')->firstOrFail();
        $this->actingAs($this->owner)->postJson(route('products.library.adopt', $latte))->assertNotFound();
        \App\Models\Activity::create(['establishment_id' => $est->id, 'name' => 'مقهى', 'mode' => 'restaurant', 'kind' => 'cafe', 'is_active' => true]);
        $this->post(route('products.library.toggle', $cafe), ['on' => 1])->assertSessionHas('status');
        $this->postJson(route('products.library.adopt', $latte))->assertCreated();
        $this->post(route('products.library.toggle', $this->grocery), ['on' => 0]);
        $this->assertSame([$cafe->id], app(ProductLibrary::class)->enabledIds($est->refresh()));
        $this->getJson(route('products.library.search', ['q' => 'أرز بسمتي']))->assertOk()->assertJsonCount(0, 'items');

        // المكتبة الموقوفة من المنصة لا تُضاف منها
        $cafe->update(['is_active' => false]);
        $this->postJson(route('products.library.adopt', $cafe->items()->where('name', 'موكا')->first()))->assertNotFound();

        // من لا يملك صلاحية المخزون
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        if (! $cashier->can('stock')) {
            $this->actingAs($cashier)->getJson(route('products.library.search', ['q' => 'حليب']))->assertForbidden();
        }
    }

    public function test_pos_shows_library_and_adopts_in_pos_shape(): void
    {
        $register = CashRegister::whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()->assertSee(route('products.library.search'), false);
        $chips = $this->item('ليز رقائق بطاطس بالملح 23 غ');
        $res = $this->postJson(route('pos.library', [$register, $chips]))->assertCreated()
            ->assertJsonPath('product.name', 'ليز رقائق بطاطس بالملح 23 غ')->assertJsonPath('product.stocked', true)->assertJsonPath('product.category', 'وجبات خفيفة وحلويات');
        $this->assertArrayHasKey('vat', $res->json('product'));
        $this->assertArrayHasKey('barcodes', $res->json('product'));

        // بلا مكتبة مفعّلة لا يُضمَّن رابط البحث
        app(ProductLibrary::class)->enable($this->owner->establishment, $this->grocery, false);
        $this->get(route('pos', ['register' => $register->id]))->assertOk()->assertDontSee(route('products.library.search'), false);
    }

    public function test_products_page_and_onboarding_show_library(): void
    {
        $this->actingAs($this->owner)->get(route('products', ['q' => 'شامبو']))->assertOk()->assertSee('data-library-hits', false)->assertSee('بانتين شامبو العناية اليومية 400 مل');
        // اختيار المكتبة وتصفحها في صفحتها المستقلة لا في صفحة الأصناف (طلب حسن 21/12)
        $this->get(route('products'))->assertOk()->assertDontSee('data-library-card', false)->assertSee(route('products.library'), false);
        $this->get(route('products.library'))->assertOk()->assertSee('data-library-card', false)->assertSee(__('مفعّلة · إيقاف'))
            ->assertSee('data-library-item', false)->assertSee('data-pager', false);
        $this->get(route('products.library', ['q' => 'شامبو']))->assertOk()->assertSee('بانتين شامبو العناية اليومية 400 مل');
        $this->withHeader('X-Live', '1')->get(route('products', ['q' => 'شامبو']))->assertOk()->assertSee('listExtra', false);
        $this->flushHeaders();

        $this->get(route('onboarding', 'products'))->assertOk()->assertSee('data-library-step', false)->assertSee('بقالة وسوبر ماركت');
        app()->setLocale('en');
        $this->assertSame('Grocery & supermarket', $this->grocery->label());
    }

    /** TAS-3697: التاجر يختار مكتبة واحدة؛ اختيار أخرى يحل محلها، والمختارة وحدها ظاهرة والبقية خلف «تغيير المكتبة» */
    public function test_merchant_chooses_a_single_library(): void
    {
        $est = $this->owner->establishment;
        $cafe = Library::where('key', 'cafe')->firstOrFail();
        $this->assertSame([$this->grocery->id], app(ProductLibrary::class)->enabledIds($est->refresh()));
        // مكتبة المقهى تُختار لمنشأة لها نشاط مقهى فعّال (BUG-5145)
        \App\Models\Activity::create(['establishment_id' => $est->id, 'name' => 'مقهى', 'mode' => 'restaurant', 'kind' => 'cafe', 'is_active' => true]);

        $this->actingAs($this->owner)->post(route('products.library.toggle', $cafe), ['on' => 1])->assertSessionHas('status');
        $this->assertSame([$cafe->id], app(ProductLibrary::class)->enabledIds($est->refresh()));
        $this->getJson(route('products.library.search', ['q' => 'أرز بسمتي']))->assertOk()->assertJsonCount(0, 'items');

        // المنشأة القديمة التي فعّلت أكثر من مكتبة تُعامل بأولاها
        $est->forceFill(['settings' => [...(array) $est->settings, 'product_libraries' => [$cafe->id, $this->grocery->id]]])->save();
        $this->assertSame([$cafe->id], app(ProductLibrary::class)->enabledIds($est->refresh()));

        $page = $this->get(route('onboarding', 'products'))->assertOk()->assertSee('data-library-change', false)->assertSee(__('تغيير المكتبة'))->getContent();
        $this->assertSame(1, substr_count($page, __('المختارة')));
        $this->assertSame(1, substr_count($page, 'name="on" value="0"'));
        $lib = $this->get(route('products.library'))->assertOk()->assertSee(__('تغيير إليها'))->assertSee(__('مفعّلة · إيقاف'))->getContent();
        $this->assertSame(1, substr_count($lib, 'name="on" value="0"'));

        // بلا مكتبة مختارة: كل المكتبات بزر «اختيار هذه المكتبة» ولا «تغيير»
        $this->post(route('products.library.toggle', $cafe), ['on' => 0]);
        $this->assertSame([], app(ProductLibrary::class)->enabledIds($est->refresh()));
        $this->get(route('onboarding', 'products'))->assertOk()->assertSee(__('اختيار هذه المكتبة'))->assertDontSee('data-library-change', false);
    }

    /** BUG-5145: النشاط الذي ليس له مكتبة لا يرى المكتبة ولا مكتبات الأنشطة الأخرى، والنشاط الموقوف لا يُقترح له شيء */
    public function test_library_follows_the_active_activities_only(): void
    {
        $est = $this->owner->establishment;
        $lib = app(ProductLibrary::class);
        $est->forceFill(['business_kind' => 'auto_accessories', 'settings' => [...(array) $est->settings, 'product_libraries' => []]])->save();
        DB::table('activities')->where('establishment_id', $est->id)->update(['is_active' => false]);
        \App\Models\Activity::create(['establishment_id' => $est->id, 'name' => 'إكسسوارات سيارات', 'mode' => 'retail', 'kind' => 'auto_accessories', 'is_active' => true]);
        \App\Models\Activity::create(['establishment_id' => $est->id, 'name' => 'مخبز', 'mode' => 'restaurant', 'kind' => 'bakery', 'is_active' => false]);
        $sweets = Library::where('key', 'sweets')->firstOrFail();

        $this->assertCount(0, $lib->available($est->refresh()));
        $this->assertFalse($lib->offered($est));
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertDontSee(route('products.library'), false);
        $this->get(route('products.library'))->assertNotFound();
        $this->post(route('products.library.toggle', $sweets), ['on' => 1])->assertNotFound();
        $this->assertSame([], $lib->enabledIds($est->refresh()));
        $this->get(route('onboarding', 'products'))->assertOk()->assertDontSee('data-library-step', false);

        // تفعيل نشاط المخبز يُظهر مكتبته وحدها
        DB::table('activities')->where(['establishment_id' => $est->id, 'kind' => 'bakery'])->update(['is_active' => true]);
        $est = $est->fresh();
        $this->assertSame(['sweets'], $lib->available($est)->pluck('key')->all());
        $this->assertTrue($lib->offered($est));
        $page = $this->get(route('products.library'))->assertOk()->assertSee('حلويات ومخابز')->getContent();
        $this->assertStringNotContainsString('بقالة وسوبر ماركت', $page);
        $this->assertStringNotContainsString(route('products.library.toggle', $this->grocery), $page);
    }

    public function test_activating_library_completes_onboarding_products_step(): void
    {
        $est = \App\Models\Establishment::create(['name' => 'متجر جديد']);
        $this->assertFalse(\App\Platform\Onboarding::for($est->refresh())->steps()['products']['done']);
        app(ProductLibrary::class)->enable($est, $this->grocery);
        $this->assertTrue(\App\Platform\Onboarding::for($est->refresh())->steps()['products']['done']);
    }

    /** TAS-3103: المتجر الجديد يبدأ بمكتبات نشاطه مفعّلة فيجد البحث منتجاتها، ولا تكتمل بها خطوة «أول المنتجات» حتى يختار التاجر */
    public function test_a_new_store_starts_with_its_activity_libraries_enabled(): void
    {
        $plan = \App\Models\Plan::firstOrFail();
        $user = app(\App\Platform\StoreProvisioner::class)->create(['store_name' => 'أسواق التجربة', 'owner_name' => 'سعد', 'email' => 'lib3103@x.test', 'password' => 'Secret123', 'business_kind' => 'supermarket'], $plan);
        $est = $user->establishment->refresh();
        $this->assertSame([$this->grocery->id], app(ProductLibrary::class)->enabledIds($est));
        $this->assertSame('بانتين شامبو العناية اليومية 400 مل', app(ProductLibrary::class)->search($est, 'بانتين')->first()?->name);
        $this->assertFalse(\App\Platform\Onboarding::for($est)->steps()['products']['done']);

        // اختيار التاجر يثبّت قراره: الإيقاف لا يُعاد تفعيله، والتفعيل يُكمل الخطوة
        app(ProductLibrary::class)->enable($est, $this->grocery, false);
        app(ProductLibrary::class)->enableSuggested($est->refresh());
        $this->assertSame([], app(ProductLibrary::class)->enabledIds($est->refresh()));
        app(ProductLibrary::class)->enable($est, $this->grocery);
        $this->assertTrue(\App\Platform\Onboarding::for($est->refresh())->steps()['products']['done']);

        // نشاط بلا مكتبة: لا شيء مفعّل
        $food = app(\App\Platform\StoreProvisioner::class)->create(['store_name' => 'مطعم التجربة', 'owner_name' => 'م', 'email' => 'food3103@x.test', 'password' => 'Secret123', 'business_mode' => 'restaurant'], $plan)->establishment;
        $this->assertSame([], app(ProductLibrary::class)->enabledIds($food->refresh()));
    }

    public function test_admin_manages_libraries_and_imports_csv(): void
    {
        Storage::fake('local');
        Http::fake(['https://img.example.com/*' => Http::response($this->png(), 200, ['Content-Type' => 'image/png'])]);
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.libraries.index'))->assertOk()->assertSee('بقالة وسوبر ماركت');

        $this->post(route('admin.libraries.store'), ['name' => 'صيدلية تجريبية', 'name_en' => 'Test pharmacy', 'kinds' => ['pharmacy'], 'is_active' => 1])->assertRedirect();
        $ph = Library::where('name', 'صيدلية تجريبية')->firstOrFail();
        $this->assertSame(['pharmacy'], $ph->kinds);
        $this->post(route('admin.libraries.store'), ['name' => 'x', 'kinds' => ['nope']])->assertSessionHasErrors('kinds.0');

        $csv = "name,name_en,brand,brand_en,barcode,category,size,unit,price,image\n"
            ."بانادول أقراص 24 حبة,Panadol Tablets 24 pcs,بانادول,Panadol,6285000000011,أدوية,24 pc,علبة,12.5,https://img.example.com/p.png\n"
            ."سنتروم فيتامين سي 500 غ,Centrum Vitamin C 500g,سنتروم,Centrum,,مكملات غذائية,500 g,,30\n"
            .",بلا اسم,,,,,,,5\n";
        $this->post(route('admin.libraries.import', $ph), ['file' => UploadedFile::fake()->createWithContent('lib.csv', $csv)])->assertSessionHas('status');
        $this->assertSame(2, $ph->items()->count());
        $pan = $ph->items()->where('barcode', '6285000000011')->firstOrFail();
        $this->assertSame(['box', 12.5, 'pc', 24.0], [$pan->unit, $pan->price, $pan->net_unit, $pan->net_amount]);
        $this->assertNotNull($pan->image_path);
        $this->get(route('library.image', basename($pan->image_path)))->assertOk();

        // إعادة الاستيراد تحدّث السعر بالباركود ولا تكرر
        $this->post(route('admin.libraries.import', $ph), ['file' => UploadedFile::fake()->createWithContent('lib.csv', "الاسم,الاسم بالإنجليزية,العلامة,العلامة بالإنجليزية,التصنيف,الحجم,الباركود,السعر\nبانادول أقراص 24 حبة,Panadol Tablets 24 pcs,بانادول,Panadol,أدوية,24 pc,6285000000011,11\n")]);
        $this->assertSame(2, $ph->items()->count());
        $this->assertEquals(11, $pan->refresh()->price);

        // صنف يدوي وتعديله وحذفه
        $mask = ['brand' => 'ميديكال', 'brand_en' => 'Medical', 'category' => 'مستلزمات طبية', 'net_amount' => 50, 'net_unit' => 'pc', 'unit' => 'box'];
        $this->post(route('admin.libraries.items.store', $ph), $mask + ['name' => 'ميديكال كمامات 50 حبة', 'name_en' => 'Medical Face Masks 50 pcs', 'price' => 15, 'barcode' => '12'])->assertSessionHasErrors('barcode');
        $this->post(route('admin.libraries.items.store', $ph), $mask + ['name' => 'ميديكال كمامات 50 حبة', 'name_en' => 'Medical Face Masks 50 pcs', 'price' => 15])->assertSessionHas('status');
        $item = $ph->items()->where('name', 'ميديكال كمامات 50 حبة')->firstOrFail();
        $this->put(route('admin.libraries.items.update', [$ph, $item]), $mask + ['name' => 'ميديكال كمامات طبية 50 حبة', 'name_en' => 'Medical Surgical Face Masks 50 pcs', 'price' => 14])->assertSessionHas('status');
        $this->assertSame(['ميديكال كمامات طبية 50 حبة', 14.0], [$item->refresh()->name, $item->price]);
        $this->get(route('admin.libraries.show', [$ph, 'q' => 'كمامات']))->assertOk()->assertSee('ميديكال كمامات طبية 50 حبة');
        $this->delete(route('admin.libraries.items.destroy', [$ph, $item]))->assertSessionHas('status');
        $this->assertSame(2, $ph->items()->count());

        // المتاجر غير المسجّلة لا تصل إلى لوحة المكتبات
        auth('platform')->logout();
        $this->actingAs($this->owner, 'web')->get(route('admin.libraries.index'))->assertRedirect();
    }

    public function test_mcp_library_search_and_add(): void
    {
        $client = McpClient::create(['client_id' => (string) Str::uuid(), 'name' => 'Claude', 'redirect_uris' => ['https://claude.ai/cb']]);
        $grant = McpGrant::create(['establishment_id' => $this->owner->establishment_id, 'user_id' => $this->owner->id, 'mcp_client_id' => $client->id, 'scopes' => ['products.read', 'products.write']]);
        $tools = new Tools($grant);

        [$res, $err] = $tools->call('library_search', ['search' => 'معجون أسنان']);
        $this->assertFalse($err);
        $this->assertTrue($res['enabled']);
        $id = $res['items'][0]['item'];

        [$add, $err] = $tools->call('library_add', ['item' => $id, 'price' => 8.75]);
        $this->assertFalse($err, json_encode($add, JSON_UNESCAPED_UNICODE));
        $p = Product::where('establishment_id', $this->owner->establishment_id)->where('name', $res['items'][0]['name'])->firstOrFail();
        $this->assertEquals(8.75, (float) $p->price);
        $this->assertSame($p->public_id, $add['product_id']);
        [, $err] = $tools->call('library_add', ['item' => $id]);
        $this->assertTrue($err);

        app(ProductLibrary::class)->enable($this->owner->establishment, $this->grocery, false);
        [$res] = $tools->call('library_search', ['search' => 'حليب']);
        $this->assertFalse($res['enabled']);
        $this->assertContains('بقالة وسوبر ماركت', array_column($res['libraries'], 'name'));
    }

    private function png(): string
    {
        $im = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }
}
