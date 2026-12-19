<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Models\VehicleLead;
use App\Support\Vehicles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3021: صفحة عرض السيارة: الواجهة والأقسام والكتيّب، و«يبدأ من» شاملًا الضريبة، وبطاقات الفئات ومقارنتها، وطلب عرض السعر */
class VehicleShowcaseTest extends TestCase
{
    use RefreshDatabase;

    private const HERO = '1-herophoto1.webp';

    private const SIDE = '1-sidephoto1.webp';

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
        $this->est->update(['addons' => ['online_store', 'vehicles'], 'prices_include_vat' => false]);
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'cars', 'name' => 'معرض الريادة', 'is_active' => true, 'pickup' => true]);
        $mk = fn ($extra) => Product::withTemplates()->create(array_replace(['establishment_id' => $this->est->id, 'price' => 100000, 'tax_rate_id' => null, 'type' => 'stock', 'is_active' => true], $extra));
        $this->car = $mk(['sku' => 'DST', 'name' => 'رينو داستر', 'has_variants' => true, 'image_path' => 'products/'.self::HERO, 'gallery' => ['products/'.self::SIDE],
            'vehicle' => ['condition' => 'new', 'values' => ['year' => 2026, 'fuel' => 'بنزين'], 'features' => ['abs', 'carplay', 'sunroof']],
            'variant_options' => [['name' => 'اللون', 'values' => ['أبيض', 'رمادي']], ['name' => 'الفئة', 'values' => ['PE', 'LE']]]]);
        foreach ([['أبيض', 'PE', 60000], ['أبيض', 'LE', 75000], ['رمادي', 'LE', 75000]] as $i => [$c, $t, $price]) {
            $v = $mk(['sku' => 'DST-'.$i, 'name' => "داستر {$c} {$t}", 'parent_id' => $this->car->id, 'price' => $price, 'variant_values' => ['اللون' => $c, 'الفئة' => $t]]);
            if ($t === 'PE') {
                $v->update(['vehicle' => ['values' => [], 'features' => ['abs']]]);
            }
        }
    }

    private function page()
    {
        return $this->get(route('store.product', [$this->store->slug, $this->car->public_id]));
    }

    private function save(array $data = [])
    {
        return $this->actingAs($this->owner)->put(route('vehicles.showcase', $this->car), $data + [
            'on' => 1, 'tagline' => 'رباعية الدفع لكل الطرق', 'intro' => 'سيارة لا يوقفها شيء', 'hero' => self::SIDE,
            'sections' => [['title' => 'تصميم خارجي قوي', 'text' => 'مقدمة جديدة وقضبان سقف', 'photo' => self::SIDE], ['title' => '', 'text' => '', 'photo' => '']],
        ]);
    }

    public function test_the_owner_saves_the_showcase_from_the_car_photos_with_a_brochure(): void
    {
        $this->actingAs($this->owner)->get(route('vehicles.show', $this->car))->assertOk()->assertSee('data-panel="showcase"', false)->assertSee(__('صفحة العرض'));
        $this->save(['brochure' => UploadedFile::fake()->create('duster.pdf', 200, 'application/pdf')])->assertSessionHasNoErrors()->assertRedirect();
        $s = Vehicles::showcase($this->car->refresh());
        $this->assertTrue($s['on']);
        $this->assertSame(self::SIDE, $s['hero']);
        $this->assertCount(1, $s['sections']); // القسم الفارغ لا يُحفظ
        $this->assertSame('duster.pdf', $s['brochure_name']);
        Storage::disk('local')->assertExists($s['brochure']);
        // بيانات السيارة الأخرى باقية
        $this->assertSame(['abs', 'carplay', 'sunroof'], Vehicles::data($this->car)['features']);

        // صورة ليست من صور السيارة، أو ملف غير PDF، مرفوضان
        $this->save(['hero' => '9-notmyphoto.webp'])->assertSessionHasErrors('hero');
        $this->save(['brochure' => UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')])->assertSessionHasErrors('brochure');

        // حذف الكتيّب يحذف ملفه
        $path = $s['brochure'];
        $this->save(['remove_brochure' => 1])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($path);
        $this->assertNull(Vehicles::showcase($this->car->refresh())['brochure']);
    }

    public function test_the_store_shows_the_hero_price_from_sections_trims_and_comparison(): void
    {
        $this->page()->assertOk()->assertDontSee('data-veh-hero', false); // مطفأة افتراضيًا
        $this->save(['brochure' => UploadedFile::fake()->create('duster.pdf', 50, 'application/pdf')]);
        $carplay = Vehicles::featureLibrary($this->est)['multimedia']['items']['carplay'][0] ?? collect(Vehicles::featureLibrary($this->est))->flatMap(fn ($g) => $g['items'])['carplay'][0];
        $page = $this->page()->assertOk()
            ->assertSee('data-veh-hero', false)->assertSee('رباعية الدفع لكل الطرق')->assertSee(route('products.image', self::SIDE), false)
            ->assertSeeInOrder([__('يبدأ السعر من'), '69,000']) // 60,000 + 15%
            ->assertSee('data-veh-nav', false)->assertSee('href="#veh-trims"', false)
            ->assertSee('تصميم خارجي قوي')->assertSee('data-veh-sections', false)
            ->assertSee('data-veh-brochure', false)->assertSee('data-veh-lead="quote"', false);
        // الفئتان بسعريهما، وما تزيده LE على PE، وجدول المقارنة
        $page->assertSee('data-veh-trims', false)->assertSeeInOrder(['data-veh-trim', 'PE', '69,000', 'data-veh-trim', 'LE', '86,250'], false)
            ->assertSee('كل مزايا «PE»، وأيضًا:')->assertSee('متوفرة بفئتين')->assertSee($carplay)->assertSee('id="vcDlg"', false);

        $this->get(route('store.vehicle-brochure', [$this->store->slug, $this->car->public_id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // فئة غير معروضة في المتجر لا تظهر بطاقتها
        Product::where('parent_id', $this->car->id)->where('variant_values->الفئة', 'PE')->update(['is_active' => false]);
        $this->page()->assertOk()->assertDontSee('data-veh-trims', false)->assertSeeInOrder([__('يبدأ السعر من'), '86,250']);

        // المطفأة: لا واجهة ولا كتيّب
        $this->save(['on' => 0]);
        $this->page()->assertOk()->assertDontSee('data-veh-hero', false);
        $this->get(route('store.vehicle-brochure', [$this->store->slug, $this->car->public_id]))->assertNotFound();
    }

    public function test_a_customer_requests_a_price_quote(): void
    {
        $this->save();
        $v = Product::where('parent_id', $this->car->id)->firstOrFail();
        $this->postJson(route('store.vehicle-lead', $this->store->slug), ['kind' => 'quote', 'product_id' => $v->id, 'name' => 'سالم', 'phone' => '0551112233'])
            ->assertCreated()->assertJsonPath('message', __('وصل طلب عرض السعر، وسيرسل لك المعرض العرض قريبًا.'));
        $lead = VehicleLead::where('establishment_id', $this->est->id)->sole();
        $this->assertSame('quote', $lead->kind);
        $this->actingAs($this->owner)->get(route('vehicles.leads', ['kind' => 'quote']))->assertOk()->assertSee('سالم');
    }
}
