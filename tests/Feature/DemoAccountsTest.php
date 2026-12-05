<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\RentalItem;
use App\Models\User;
use App\Platform\DemoAccounts;
use App\Support\Vehicles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3060: حسابات المعاينة — منشأة لكل نشاط بمتجر منشور وأصناف بصور ورصيد وعملاء ومبيعات، والسيارات بمعاينة 360° */
class DemoAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
    }

    public function test_every_profile_has_a_known_activity_and_an_image_per_item(): void
    {
        foreach (DemoAccounts::profiles() as $key => $p) {
            $this->assertNotNull(\App\Support\ActivityCatalog::sectorOf($p['kind']), $key);
            $n = array_sum(array_map('count', $p['items']));
            foreach (range(1, $n) as $i) {
                $this->assertFileExists(database_path("data/demo/img/{$key}/{$i}.webp"));
            }
        }
    }

    public function test_the_command_creates_ready_accounts_once(): void
    {
        $this->artisan('demo:accounts', ['keys' => ['cars', 'rental', 'restaurant']])->assertSuccessful();

        $owner = User::where('email', DemoAccounts::email('cars'))->firstOrFail();
        $this->assertTrue(Hash::check('Demo@2026', $owner->password));
        $est = $owner->establishment;
        $this->assertContains('vehicles', $est->addons);
        $this->assertContains('online_store', $est->addons);
        // سيارة حقيقية (طلب حسن): كامري بصور مصنّفة وبانوراما داخلية، ومصدر الصور وترخيصها في الوصف
        $car = Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'CAMRY-23')->firstOrFail();
        $view = Vehicles::view360Urls($car);
        $this->assertSame([], (array) $view['spin']);
        $this->assertArrayHasKey('', (array) $view['pano']);
        $this->assertCount(7, Vehicles::photos($car));
        $this->assertEqualsCanonicalizing(['int', 'int', 'eng'], array_values(Vehicles::data($car)['photos']));
        $this->assertStringContainsString('CC BY-SA 4.0', $car->description);
        // الدوران الخارجي: ثماني لقطات حقيقية حول كامري 2025 واحدة
        $hybrid = Product::withTemplates()->where('establishment_id', $est->id)->where('sku', 'CAMRY-25')->firstOrFail();
        $this->assertCount(8, ((array) Vehicles::view360Urls($hybrid)['spin'])['']);
        $this->assertCount(5, Vehicles::photos($hybrid));
        foreach (Vehicles::view360Paths($hybrid) as $path) {
            Storage::disk('local')->assertExists($path);
        }
        $this->assertSame(6, Invoice::where('establishment_id', $est->id)->count());
        $store = OnlineStore::where('establishment_id', $est->id)->firstOrFail();
        $this->get(route('store.show', $store->slug))->assertOk();
        $this->get(route('store.product', [$store->slug, $car->public_id]))->assertOk()->assertSee('vehicle-360', false);
        $this->actingAs($owner)->get(route('vehicles.show', $car))->assertOk();

        $rental = User::where('email', DemoAccounts::email('rental'))->firstOrFail()->establishment;
        $this->assertSame(8, RentalItem::where('establishment_id', $rental->id)->count());
        $food = User::where('email', DemoAccounts::email('restaurant'))->firstOrFail()->establishment;
        $this->assertSame('restaurant', $food->business_mode);
        $this->assertNotNull(Product::where('establishment_id', $food->id)->where('sku', 'D001')->value('image_path'));

        // التشغيل مرة أخرى لا يكرر شيئًا
        $this->artisan('demo:accounts', ['keys' => ['cars']])->assertSuccessful();
        $this->assertSame(1, User::where('email', DemoAccounts::email('cars'))->count());
        $this->assertSame(6, Invoice::where('establishment_id', $est->id)->count());
    }

    public function test_an_interrupted_account_is_completed_without_duplicates(): void
    {
        $demo = app(DemoAccounts::class);
        $demo->create('supermarket', 'Demo@2026');
        $est = User::where('email', DemoAccounts::email('supermarket'))->firstOrFail()->establishment;
        $products = Product::where('establishment_id', $est->id)->count();
        // انقطع الإنشاء قبل المتجر
        OnlineStore::where('establishment_id', $est->id)->delete();

        $this->assertSame('completed', $demo->create('supermarket', 'Demo@2026')['status']);
        $this->assertSame($products, Product::where('establishment_id', $est->id)->count());
        $this->assertSame(6, Invoice::where('establishment_id', $est->id)->count());
        $this->assertSame(1, OnlineStore::where('establishment_id', $est->id)->count());
    }
}
