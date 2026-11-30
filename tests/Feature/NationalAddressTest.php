<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Zatca\XmlBuilder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** العنوان الوطني للعميل الشركة بترتيب سبل (العنوان المختصر أولًا) مع الإحداثيات من الخريطة، ويصل كاملًا إلى الفاتورة وزاتكا */
class NationalAddressTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function store(array $address)
    {
        return $this->actingAs($this->owner)->from(route('customers'))->post(route('parties.store'), [
            'role' => 'customer', 'is_customer' => 1, 'kind' => 'company', 'name' => 'شركة العنوان', 'cr_number' => '1010777888', 'address' => $address,
        ]);
    }

    public function test_company_address_is_saved_in_national_order_with_map_coordinates(): void
    {
        $this->store([
            'postal_code' => '12611', 'city' => 'الرياض', 'short_address' => 'rrrd2929 ', 'region' => 'الرياض', 'district' => 'الملز', 'street' => 'شارع الستين',
            'building' => '4512', 'additional_number' => '2233', 'lat' => '24.6633', 'lng' => '46.7381',
        ])->assertSessionHasNoErrors();

        $p = Party::where('name', 'شركة العنوان')->firstOrFail();
        $this->assertEqualsCanonicalizing(['short_address', 'region', 'city', 'district', 'street', 'building', 'additional_number', 'postal_code', 'lat', 'lng'], array_keys($p->address)); // MySQL يرتّب مفاتيح JSON بنفسه، والعرض بالترتيب الرسمي من NationalAddress::line
        $this->assertSame('RRRD2929', $p->address['short_address']);

        $this->get(route('parties.show', $p))->assertOk()
            ->assertSee('4512 شارع الستين، الملز، الرياض 12611-2233، منطقة الرياض، RRRD2929')
            ->assertSee('https://www.google.com/maps?q=24.6633,46.7381', false);
    }

    public function test_invalid_short_address_and_region_are_rejected(): void
    {
        $this->store(['short_address' => 'RR29', 'region' => 'دبي', 'building' => '12'])->assertSessionHasErrors(['address.short_address', 'address.region', 'address.building']);
        $this->assertNull(Party::where('name', 'شركة العنوان')->first());
    }

    public function test_dialog_lists_the_fields_short_address_first_with_the_map(): void
    {
        $html = $this->actingAs($this->owner)->get(route('customers'))->assertOk()->assertSee('onclick="addressMap(this)"', false)->getContent();
        $pos = fn ($n) => strpos($html, 'name="address['.$n.']"');
        $this->assertTrue($pos('short_address') < $pos('region') && $pos('region') < $pos('city') && $pos('city') < $pos('district')
            && $pos('district') < $pos('street') && $pos('street') < $pos('building') && $pos('building') < $pos('additional_number') && $pos('additional_number') < $pos('postal_code'));
    }

    public function test_zatca_xml_carries_additional_number_and_region(): void
    {
        $this->store(['short_address' => 'RRRD2929', 'region' => 'المنطقة الشرقية', 'city' => 'الدمام', 'district' => 'الفيصلية', 'street' => 'شارع الملك فهد', 'building' => '3120', 'additional_number' => '6544', 'postal_code' => '32272']);
        $party = Party::where('name', 'شركة العنوان')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $product = Product::where('type', 'stock')->where('is_active', true)->whereDoesntHave('units')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $product->id], ['quantity' => 5]);

        $id = $this->postJson(route('pos.store'), ['cash_register_id' => $register->id, 'party_id' => $party->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 99999]]])->assertCreated()->json('id');
        $xml = XmlBuilder::build(Invoice::with('party', 'items', 'payments')->find($id), 1, 'x', now());
        $this->assertStringContainsString('<cbc:BuildingNumber>3120</cbc:BuildingNumber><cbc:PlotIdentification>6544</cbc:PlotIdentification>', $xml);
        $this->assertStringContainsString('<cbc:PostalZone>32272</cbc:PostalZone><cbc:CountrySubentity>المنطقة الشرقية</cbc:CountrySubentity>', $xml);
    }
}
