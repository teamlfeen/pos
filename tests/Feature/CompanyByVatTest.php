<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\Party;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** عميل المنشأة بالرقم الضريبي فقط (TAS-2719): من ملفاتنا أو دليل المنصة، جاهزًا للفاتورة الضريبية */
class CompanyByVatTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private const ADDRESS = ['city' => 'الرياض', 'district' => 'العليا', 'street' => 'طريق الملك فهد', 'building' => '1234', 'postal_code' => '12211', 'additional_number' => '5678'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
    }

    private function lookup(string $vat): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->cashier)->postJson(route('parties.by-vat'), ['vat' => $vat]);
    }

    private function otherStore(): Establishment
    {
        return Establishment::query()->whereKeyNot($this->cashier->establishment_id)->first()
            ?? Establishment::create(['name' => 'متجر آخر', 'vat_rate' => 15]);
    }

    public function test_company_from_another_store_is_copied_with_full_data(): void
    {
        $other = $this->otherStore();
        Party::create(['establishment_id' => $other->id, 'kind' => 'company', 'name' => 'شركة الأفق للتجارة', 'vat_number' => '301234567890123', 'cr_number' => '1010101010',
            'address' => self::ADDRESS, 'is_customer' => true, 'balance' => 0]);

        $res = $this->lookup('٣٠١٢٣٤٥٦٧٨٩٠١٢٣')->assertOk()->assertJsonPath('source', 'directory')->assertJsonPath('party.gaps', []);
        $party = Party::find($res->json('party.id'));
        $this->assertSame($this->cashier->establishment_id, $party->establishment_id);
        $this->assertSame(['شركة الأفق للتجارة', 'company', '1010101010', '12211'], [$party->name, $party->kind, $party->cr_number, $party->address['postal_code']]);

        // المرة الثانية من ملفاتنا، بلا تكرار
        $this->lookup('301234567890123')->assertOk()->assertJsonPath('source', 'local')->assertJsonPath('party.id', $party->id);
        $this->assertSame(1, Party::where('establishment_id', $this->cashier->establishment_id)->where('vat_number', '301234567890123')->count());
    }

    public function test_registered_store_on_the_platform_is_found_by_its_vat(): void
    {
        $other = $this->otherStore();
        $other->update(['vat_number' => '311111111111113', 'cr_number' => '2050000000', 'address' => self::ADDRESS]);
        $this->lookup('311111111111113')->assertOk()->assertJsonPath('party.name', $other->name)->assertJsonPath('party.cr_number', '2050000000');
    }

    public function test_incomplete_or_unknown_company_and_invalid_number(): void
    {
        // ملف ناقص العنوان عند متجر آخر لا يُنقل (لا يكفي للفاتورة الضريبية)
        Party::create(['establishment_id' => $this->otherStore()->id, 'kind' => 'company', 'name' => 'ناقصة', 'vat_number' => '312222222222223', 'address' => ['city' => 'جدة'], 'is_customer' => true, 'balance' => 0]);
        $this->lookup('312222222222223')->assertNotFound()->assertJsonPath('vat', '312222222222223');
        $this->lookup('399999999999993')->assertNotFound();
        $this->lookup('123')->assertStatus(422);
        $this->lookup('210000000000003')->assertStatus(422);
    }
}
