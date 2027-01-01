<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** TAS-2791: عنوان العميل في الكاشير بالعنوان الوطني والخريطة (جلب الموقع من العنوان المختصر، ونافذة الخريطة) */
class PartyGeoAddressTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
    }

    private const ADDR = ['short_address' => 'rdba7938', 'region' => 'الرياض', 'city' => 'الرياض', 'district' => 'الدار البيضاء', 'street' => 'الفتحي',
        'building' => '7938', 'additional_number' => '2836', 'postal_code' => '14519', 'lat' => '24.5512000', 'lng' => '46.8611000'];

    public function test_customer_dialog_saves_national_delivery_address_with_coordinates(): void
    {
        $this->actingAs($this->owner)->post(route('parties.store'), ['role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'عميل العنوان',
            'primary' => self::ADDR + ['label' => 'البيت', 'details' => 'عمارة بيضاء']])->assertSessionHasNoErrors();
        $p = Party::where('name', 'عميل العنوان')->firstOrFail();
        $a = $p->addresses()->where('is_default', true)->firstOrFail();
        $this->assertSame('RDBA7938', $a->short_address);
        $this->assertSame('2836', $a->additional_number);
        $this->assertSame('الرياض', $a->region);
        $this->assertEqualsWithDelta(24.5512, (float) $a->lat, 1e-6);

        // ملف العميل: العنوان برابط الخريطة، ونافذة التعديل تحمل الإحداثيات
        $html = $this->get(route('parties.show', $p))->assertOk()->getContent();
        $this->assertStringContainsString('https://www.google.com/maps?q='.$a->lat.','.$a->lng, $html);
        $this->assertStringContainsString('RDBA7938', $html);

        // إحداثيات ناقصة أو عنوان مختصر بصيغة خاطئة: يُرفض
        $this->post(route('parties.store'), ['role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'خطأ', 'primary' => ['short_address' => 'AB12', 'lat' => '24.5']])
            ->assertSessionHasErrors(['primary.short_address', 'primary.lng']);
    }

    public function test_quick_add_from_pos_keeps_national_address_fields(): void
    {
        $r = $this->actingAs($this->owner)->postJson(route('parties.quick'), ['type' => 'customer', 'kind' => 'individual', 'name' => 'عميل سريع بالخريطة', 'primary' => self::ADDR + ['details' => null]])->assertCreated();
        $a = Party::findOrFail($r->json('party.id'))->addresses()->firstOrFail();
        $this->assertSame(['RDBA7938', '7938', '14519', 'الدار البيضاء'], [$a->short_address, $a->building, $a->postal_code, $a->district]);
        $this->assertNotNull($a->lng);
    }

    // المراجعة 23/12: الخطأ يظهر باسم الحقل «رقم المبنى» لا primary.building
    public function test_address_errors_use_field_names(): void
    {
        $this->actingAs($this->owner)->postJson(route('parties.quick'), ['type' => 'customer', 'kind' => 'individual', 'name' => 'عميل رقم مبنى طويل',
            'primary' => ['building' => '7277 King Fahd Rd, Al Olaya, Riyadh 12212 3333'] + self::ADDR])
            ->assertUnprocessable()->assertJsonPath('errors', fn ($e) => str_contains($e['primary.building'][0], 'رقم المبنى') && ! str_contains($e['primary.building'][0], 'primary'));
    }

    public function test_geo_buttons_show_only_with_maps_key_and_lookup_reads_national_address(): void
    {
        $this->actingAs($this->owner);
        // بلا مفتاح Google: الحقول فقط، والعنوان الوطني للشركة بخريطة OpenStreetMap القديمة
        $html = $this->get(route('customers'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-geo-fetch', $html);
        $this->assertStringNotContainsString('name="maps-key"', $html);
        $this->assertStringContainsString('name="primary[short_address]"', $html);
        $this->assertStringContainsString('data-addr-toggle', $html);

        PlatformSetting::put('maps', ['key' => Crypt::encryptString('AIzaTEST-local')]);
        $html = $this->get(route('customers'))->assertOk()->getContent();
        $this->assertStringContainsString('<meta name="maps-key" content="AIzaTEST-local">', $html);
        $this->assertSame(2, substr_count($html, 'data-geo-fetch data-geo="')); // عنوان التوصيل والعنوان الوطني
        $this->assertStringContainsString('data-geo="primary"', $html);
        $this->assertStringContainsString('data-geo="address"', $html);
        $this->assertStringNotContainsString('data-addr-toggle', $html);
        $this->get(route('suppliers'))->assertOk()->assertSee('data-geo="primary"', false);

        // القراءة العكسية من سُبل: بلا مفتاحها null، ومعه الحقول، وخارج المملكة 422، وتحتاج دخولًا
        $this->getJson(route('parties.address-lookup', ['lat' => 24.55, 'lng' => 46.86]))->assertOk()->assertJsonPath('address', null);
        $this->getJson(route('parties.address-lookup', ['lat' => 51.5, 'lng' => 0.1]))->assertUnprocessable();
        PlatformSetting::put('maps', PlatformSetting::get('maps') + ['national_key' => Crypt::encryptString('spl-test-key')]);
        Http::fake(['apina.address.gov.sa/*' => Http::response(['Addresses' => [['BuildingNumber' => '7938', 'PostCode' => '14519', 'AdditionalNumber' => '2836', 'ShortAddress' => 'rdba7938', 'District' => 'الدار البيضاء']]])]);
        $this->getJson(route('parties.address-lookup', ['lat' => 24.5512, 'lng' => 46.8611]))->assertOk()
            ->assertJsonPath('address.short_address', 'RDBA7938')->assertJsonPath('address.additional_number', '2836');
        auth()->logout();
        $this->getJson(route('parties.address-lookup', ['lat' => 24.5512, 'lng' => 46.8611]))->assertUnauthorized();
    }
}
