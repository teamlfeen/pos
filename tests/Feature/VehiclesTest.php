<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Platform\StoreProvisioner;
use App\Support\Vehicles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** معرض السيارات (TAS-2931): النشاط، وقالب المواصفات، وبيانات السيارة وفئاتها، وتصنيف الصور، والمزايا، والتمويل والعربون، وصفحة المتجر */
class VehiclesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private OnlineStore $store;

    private Product $car;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->est->update(['addons' => ['online_store', 'vehicles', 'deposits', 'serials']]);
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'cars', 'name' => 'معرض الريادة', 'is_active' => true, 'pickup' => true, 'phone' => '0551234567']);
        $mk = fn ($extra) => Product::withTemplates()->create(array_replace(['establishment_id' => $this->est->id, 'price' => 100000, 'tax_rate_id' => null, 'vat_rate' => 0, 'type' => 'service', 'is_active' => true], $extra));
        $this->car = $mk(['sku' => 'SHINE', 'name' => 'دونج فينج شاين 2026', 'has_variants' => true,
            'variant_options' => [['name' => 'اللون', 'values' => ['أبيض', 'أحمر']], ['name' => 'الفئة', 'values' => ['Standard', 'Flagship']]]]);
        foreach ([['أبيض', 'Standard', 90000], ['أحمر', 'Standard', 90000], ['أبيض', 'Flagship', 110000], ['أحمر', 'Flagship', 110000]] as $i => [$c, $t, $price]) {
            $mk(['sku' => 'SHINE-'.$i, 'name' => "شاين — {$c} / {$t}", 'parent_id' => $this->car->id, 'price' => $price, 'variant_values' => ['اللون' => $c, 'الفئة' => $t]]);
        }
    }

    private function variant(string $colour, string $trim): Product
    {
        return Product::where('parent_id', $this->car->id)->get()->first(fn ($v) => $v->variant_values == ['اللون' => $colour, 'الفئة' => $trim]);
    }

    private function trimKey(string $label): string
    {
        return md5($label);
    }

    public function test_car_dealer_signup_starts_with_the_vehicles_section(): void
    {
        $plan = Plan::create(['code' => 'cr', 'name' => 'خطة', 'price_monthly' => 49, 'price_yearly' => 490, 'max_branches' => 1, 'max_users' => 3, 'max_registers' => 1, 'sort' => 9]);
        $owner = app(StoreProvisioner::class)->create(['store_name' => 'معرض الريادة', 'owner_name' => 'فهد', 'email' => 'cars@example.test', 'password' => 'Secret123',
            'business_mode' => 'retail', 'business_kind' => 'car_dealer'], $plan);
        $est = $owner->establishment;
        foreach (['vehicles', 'deposits', 'serials'] as $addon) {
            $this->assertContains($addon, $est->addons);
        }
        $this->assertTrue(Vehicles::on($est));
        $this->assertEqualsCanonicalizing(['سيارات جديدة', 'سيارات مستعملة', 'إكسسوارات وخدمات'], \App\Models\Category::where("establishment_id", $est->id)->pluck("name")->all());
        $this->actingAs($owner)->get(route('vehicles.index'))->assertOk()->assertSee('لا توجد سيارات بعد');

        // منشأة بلا الإضافة لا ترى القسم
        $this->est->update(['addons' => ['online_store']]);
        $this->actingAs($this->owner)->get(route('vehicles.index'))->assertRedirect();
    }

    public function test_a_product_becomes_a_car_with_general_and_per_trim_specs(): void
    {
        $this->actingAs($this->owner)->post(route('vehicles.store'), ['product_id' => $this->car->id, 'condition' => 'new'])->assertRedirect(route('vehicles.show', $this->car));
        $this->assertSame('new', Vehicles::data($this->car->fresh())['condition']);

        // القيم تُنظَّف بحسب نوع الحقل: الرقم رقم، والاختيار من قائمته، ونعم/لا، والمجهول يُهمل
        $this->actingAs($this->owner)->put(route('vehicles.update', $this->car), ['section' => 'specs', 'condition' => 'new', 'values' => [
            'year' => '2026', 'fuel' => 'بنزين', 'transmission' => 'غير موجود', 'horsepower' => '120', 'engine_size' => 'كثير', 'dealer_warranty' => '1', 'origin' => 'سعودي', 'unknown' => 'x', 'seats' => '5',
        ]])->assertRedirect();
        $values = Vehicles::data($this->car->fresh())['values'];
        $this->assertEquals(['year' => 2026, 'fuel' => 'بنزين', 'horsepower' => 120, 'dealer_warranty' => true, 'origin' => 'سعودي', 'seats' => 5], $values);

        // الفئة Flagship: قيمها «حسب الفئة» ومزايا خاصة، وتسري على لونيها
        $this->actingAs($this->owner)->put(route('vehicles.trim', $this->car), ['trim' => $this->trimKey('Flagship'), 'values' => ['horsepower' => '150', 'year' => '2030'], 'own_features' => 1, 'features' => ['sunroof', 'camera_360', 'nope']])->assertRedirect();
        foreach (['أبيض', 'أحمر'] as $c) {
            $d = Vehicles::data($this->variant($c, 'Flagship'));
            $this->assertEquals(['horsepower' => 150], $d['values']); // السنة ليست «حسب الفئة»
            $this->assertSame(['camera_360', 'sunroof'], collect($d['features'])->sort()->values()->all());
        }
        $this->assertSame([], Vehicles::data($this->variant('أبيض', 'Standard'))['values']);

        $this->actingAs($this->owner)->put(route('vehicles.update', $this->car), ['section' => 'features', 'condition' => 'new', 'features' => ['abs', 'carplay', 'sunroof']])->assertRedirect();
        $car = $this->car->fresh();
        $this->assertEqualsCanonicalizing(['abs', 'carplay', 'sunroof'], Vehicles::data($car)['features']);
        $this->assertSame(2026, (int) Vehicles::data($car)['values']['year']); // حفظ المزايا لا يمس المواصفات

        // ورقة الفئة: Flagship قدرتها 150، والمزايا غير المتوفرة فيها مشطوبة
        $sheet = Vehicles::sheet($this->est, $car, $this->variant('أحمر', 'Flagship'));
        $top = collect($sheet['top'])->pluck('value', 'key');
        $this->assertSame('150 حصان', $top['horsepower']);
        $this->assertContains('ضمان الوكيل', $sheet['badges']);
        $this->assertContains('وارد سعودي', $sheet['badges']);
        $items = collect($sheet['features'])->flatMap(fn ($g) => $g['items'])->keyBy('key');
        $this->assertTrue($items['sunroof']['on']);
        $this->assertFalse($items['abs']['on']);
        // مزايا Flagship الخاصة تظهر مشطوبة في Standard
        $std = collect(Vehicles::sheet($this->est, $car, $this->variant('أبيض', 'Standard'))['features'])->flatMap(fn ($g) => $g['items'])->keyBy('key');
        $this->assertFalse($std['camera_360']['on']);
        $this->assertTrue($std['abs']['on']);
        $standard = collect(Vehicles::sheet($this->est, $car, $this->variant('أبيض', 'Standard'))['top'])->pluck('value', 'key');
        $this->assertSame('120 حصان', $standard['horsepower']);

        $this->actingAs($this->owner)->get(route('vehicles.show', $this->car))->assertOk()->assertSee('Flagship')->assertSee('مزايا خاصة بهذه الفئة');
        $this->actingAs($this->owner)->get(route('vehicles.index'))->assertOk()->assertSee('دونج فينج شاين 2026')->assertSee('2026');
    }

    public function test_used_car_groups_show_only_for_used_cars(): void
    {
        $this->car->update(['vehicle' => ['condition' => 'new', 'values' => ['mileage' => 45000, 'year' => 2022]]]);
        $keys = fn () => collect(Vehicles::sheet($this->est, $this->car->fresh())['groups'])->pluck('key')->all();
        $this->assertNotContains('history', $keys());
        $this->car->update(['vehicle' => ['condition' => 'used', 'values' => ['mileage' => 45000, 'year' => 2022, 'accidents' => 'بلا حوادث']]]);
        $this->assertContains('history', $keys());
        $sheet = Vehicles::sheet($this->est, $this->car->fresh());
        $this->assertSame('مستعملة', $sheet['badges'][0]);
        $this->assertContains('بلا حوادث', $sheet['badges']);
        $this->assertSame('45,000 كم', collect($sheet['top'])->firstWhere('key', 'mileage')['value']);
    }

    public function test_photos_are_classified_and_the_store_page_shows_the_car(): void
    {
        $this->car->update(['vehicle' => ['condition' => 'new', 'values' => ['year' => 2026, 'fuel' => 'بنزين'], 'features' => ['abs']]]);
        $this->actingAs($this->owner)->putJson(route('products.variants.image-option', $this->car), ['option' => 'اللون'])->assertOk();
        foreach ([1, 2] as $_) {
            $this->actingAs($this->owner)->post(route('products.variants.images.store', $this->car), ['value' => 'أحمر', 'image' => UploadedFile::fake()->image('a.png', 300, 300)], ['Accept' => 'application/json'])->assertOk();
        }
        $files = array_map('basename', $this->car->fresh()->option_images['values']['أحمر']);
        $this->actingAs($this->owner)->put(route('vehicles.photos', $this->car), ['photos' => [$files[0] => 'ext', $files[1] => 'int', 'stranger.webp' => 'int']])->assertRedirect();
        $this->assertSame([$files[1] => 'int'], Vehicles::photoCats($this->car->fresh()));
        $this->actingAs($this->owner)->put(route('vehicles.photos', $this->car), ['photos' => [$files[0] => 'bad']])->assertSessionHasErrors('photos.'.$files[0]);

        $page = $this->get(route('store.product', [$this->store->slug, $this->car->public_id]))->assertOk();
        $page->assertSee('data-veh-top', false)->assertSee('2026')->assertSee('احسب التمويل')->assertSee('احجزها بعربون')->assertSee('احجز تجربة قيادة')
            ->assertSee('id="vehTabs"', false)->assertSee($files[1]);
        $this->assertSame(1, substr_count($page->getContent(), 'data-veh-top')); // الفئات متطابقة فتُعرض ورقة واحدة

        // بعد إيقاف الإضافة تعود صفحة منتج عادية
        $this->est->update(['addons' => ['online_store']]);
        $this->get(route('store.product', [$this->store->slug, $this->car->public_id]))->assertOk()->assertDontSee('data-veh-top', false)->assertDontSee('احسب التمويل');
    }

    public function test_settings_edit_groups_custom_features_and_finance(): void
    {
        $groups = Vehicles::defaultGroups();
        $groups[0]['fields'][] = ['label' => 'رقم الإعلان', 'label_en' => 'Ad number', 'type' => 'text', 'icon' => 'hash', 'top' => '1'];
        $groups[] = ['label' => 'الأداء على الطريق', 'for' => 'used', 'fields' => [['label' => 'حالة الإطارات', 'type' => 'select', 'options' => "جديدة | New\nجيدة | Good\nجديدة"]]];
        $this->actingAs($this->owner)->put(route('vehicles.settings.groups'), ['groups' => $groups])->assertRedirect();
        $saved = Vehicles::settings($this->est->fresh())['groups'];
        $this->assertCount(count(Vehicles::defaultGroups()) + 1, $saved);
        $ad = collect($saved[0]['fields'])->last();
        $this->assertSame('رقم الإعلان', $ad['label']);
        $this->assertTrue($ad['top']);
        $this->assertMatchesRegularExpression('/^f[a-f0-9]{6}$/', $ad['key']);
        $tyres = end($saved)['fields'][0];
        $this->assertSame([['v' => 'جديدة', 'en' => 'New'], ['v' => 'جيدة', 'en' => 'Good']], $tyres['options']);
        $this->assertSame('used', end($saved)['for']);
        // المفاتيح القائمة تبقى بعد الحفظ فلا تضيع القيم
        $this->assertSame('year', $saved[0]['fields'][1]['key']);

        $this->actingAs($this->owner)->put(route('vehicles.settings.groups'), ['reset' => 1])->assertRedirect();
        $this->assertEquals(Vehicles::defaultGroups(), Vehicles::settings($this->est->fresh())['groups']);

        $this->actingAs($this->owner)->put(route('vehicles.settings.features'), ['features' => [['group' => 'tech', 'label' => 'شاشة خلفية للركاب', 'label_en' => 'Rear screens'], ['group' => 'tech', 'label' => '']]])->assertRedirect();
        $custom = Vehicles::settings($this->est->fresh())['features'];
        $this->assertCount(1, $custom);
        $this->assertArrayHasKey($custom[0]['key'], Vehicles::featureLibrary($this->est->fresh())['tech']['items']);

        $this->actingAs($this->owner)->put(route('vehicles.settings.sales'), ['finance_on' => 1, 'down' => 15, 'terms' => [24, 60], 'providers' => [['name' => 'بنك الاختبار', 'rate' => 4, 'min_down' => 10, 'max_term' => 48], ['name' => '']],
            'deposit_on' => 1, 'deposit_type' => 'percent', 'deposit_value' => 5, 'hold_days' => 5, 'refund' => 'partial', 'policy' => 'سياسة', 'test_drive' => 0])->assertRedirect();
        $s = Vehicles::settings($this->est->fresh());
        $this->assertSame([24, 60], $s['finance']['terms']);
        $this->assertCount(1, $s['finance']['providers']);
        $this->assertFalse($s['test_drive']);
        $this->assertEquals(5000.0, Vehicles::deposit($this->est->fresh(), 100000)['amount']);
        $this->actingAs($this->owner)->put(route('vehicles.settings.sales'), ['down' => 15, 'deposit_type' => 'percent', 'deposit_value' => 150, 'hold_days' => 5, 'refund' => 'full'])->assertSessionHasErrors('deposit_value');
        $this->actingAs($this->owner)->get(route('vehicles.settings'))->assertOk()->assertSee('بنك الاختبار')->assertSee('شاشة خلفية للركاب');
    }

    public function test_monthly_instalment_uses_the_flat_annual_rate(): void
    {
        // 100,000 − 20,000 = 80,000 × (1 + 4% × 5) = 96,000 ÷ 60 = 1,600
        $this->assertSame(1600.0, Vehicles::monthly(100000, 20000, 4, 60));
        $this->assertSame(0.0, Vehicles::monthly(100000, 0, 4, 0));
    }

    public function test_a_variant_is_not_opened_as_a_car(): void
    {
        $this->car->update(['vehicle' => ['condition' => 'new']]);
        $this->actingAs($this->owner)->get(route('vehicles.show', $this->variant('أبيض', 'Standard')))->assertNotFound();
    }
}
