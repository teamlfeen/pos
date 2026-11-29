<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Zatca\XmlBuilder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** العميل الشركة أو المؤسسة: فاتورته ضريبية قياسية (B2B، زاتكا 0100000) في كل القنوات، وبياناته الإلزامية مطلوبة قبل الإصدار */
class B2bInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $product;

    private Party $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->product = Product::where('type', 'stock')->where('is_active', true)->whereDoesntHave('units')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $this->product->id], ['quantity' => 20]);
        DB::table('promotions')->delete();
        $this->company = Party::create([
            'establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'code' => 'C-B2B', 'name' => 'مؤسسة الريادة', 'is_customer' => true,
            'vat_number' => '300000000000003', 'cr_number' => '1010123456',
            'address' => ['city' => 'الرياض', 'district' => 'الملز', 'street' => 'شارع الستين', 'building' => '4512', 'postal_code' => '12611', 'additional_number' => '2233'],
        ]);
    }

    private function sell(array $payload)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 99999]],
        ] + $payload);
    }

    public function test_company_customer_always_gets_a_standard_tax_invoice(): void
    {
        // حتى لو طلبت الشاشة مبسطة
        $id = $this->sell(['party_id' => $this->company->id, 'type' => 'simplified'])->assertCreated()->json('id');
        $invoice = Invoice::with('party', 'items', 'payments')->find($id);
        $this->assertSame('standard', $invoice->type);
        $this->assertSame('300000000000003', $invoice->buyer_vat_number);

        // الفرد يبقى مبسطة
        $person = Party::where('establishment_id', $this->owner->establishment_id)->where('kind', 'individual')->where('is_customer', true)->first();
        $this->assertSame('simplified', Invoice::find($this->sell(['party_id' => $person->id])->assertCreated()->json('id'))->type);
    }

    public function test_zatca_xml_and_a4_carry_the_full_buyer(): void
    {
        $invoice = Invoice::with('party', 'items', 'payments')->find($this->sell(['party_id' => $this->company->id])->assertCreated()->json('id'));

        $xml = XmlBuilder::build($invoice, 1, 'x', now());
        $this->assertStringContainsString('<cbc:InvoiceTypeCode name="0100000">388</cbc:InvoiceTypeCode>', $xml);
        $this->assertStringContainsString('<cbc:ID schemeID="CRN">1010123456</cbc:ID>', $xml);
        $this->assertStringContainsString('<cbc:BuildingNumber>4512</cbc:BuildingNumber>', $xml);
        $this->assertStringContainsString('<cbc:CitySubdivisionName>الملز</cbc:CitySubdivisionName>', $xml);
        $this->assertStringContainsString('<cbc:PostalZone>12611</cbc:PostalZone>', $xml);
        $this->assertStringContainsString('<cbc:CompanyID>300000000000003</cbc:CompanyID>', $xml);
        $this->assertStringContainsString('<cbc:RegistrationName>مؤسسة الريادة</cbc:RegistrationName>', $xml);

        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()
            ->assertSee('فاتورة ضريبية')->assertDontSee('فاتورة ضريبية مبسطة')
            ->assertSee('مؤسسة الريادة')->assertSee('1010123456')->assertSee('4512، شارع الستين، الملز، الرياض، 12611، 2233');
    }

    public function test_missing_buyer_data_blocks_the_invoice_with_a_clear_message(): void
    {
        $this->company->update(['vat_number' => null, 'cr_number' => null, 'address' => ['city' => 'الرياض']]);

        $msg = $this->sell(['party_id' => $this->company->id])->assertJsonValidationErrors('party_id')->json('errors.party_id.0');
        $this->assertStringContainsString('الرقم الضريبي أو السجل التجاري', $msg);
        $this->assertStringContainsString('العنوان الوطني (الحي، الشارع، رقم المبنى، الرمز البريدي)', $msg);
        $this->assertSame(0, Invoice::where('party_id', $this->company->id)->count());

        // السجل التجاري يكفي بدل الرقم الضريبي، مع العنوان الوطني
        $this->company->update(['cr_number' => '1010999888', 'address' => ['city' => 'الرياض', 'district' => 'الملز', 'street' => 'شارع الستين', 'building' => '4512', 'postal_code' => '12611']]);
        $this->assertSame('standard', Invoice::find($this->sell(['party_id' => $this->company->id])->assertCreated()->json('id'))->type);
    }

    public function test_quotation_invoice_for_a_company_is_standard(): void
    {
        $this->actingAs($this->owner)->post(route('quotations.store'), [
            'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id, 'party_id' => $this->company->id,
            'valid_until' => now()->addDays(10)->toDateString(), 'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ])->assertSessionHasNoErrors();
        $q = Quotation::latest('id')->firstOrFail();

        $this->post(route('quotations.confirm', $q))->assertSessionHasNoErrors();
        $this->get(route('quotations.show', $q))->assertOk()->assertSee('فاتورة ضريبية (B2B)');
        $this->post(route('quotations.invoice', $q), ['cash_register_id' => $this->register->id, 'type' => 'simplified', 'method' => 'cash', 'tendered' => 99999])->assertSessionHasNoErrors();
        $this->assertSame('standard', Invoice::where('quotation_id', $q->id)->value('type'));
    }

    public function test_pos_marks_company_gaps_for_the_pay_dialog(): void
    {
        $this->company->update(['cr_number' => null, 'vat_number' => null]);
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('data-gaps="الرقم الضريبي أو السجل التجاري"', false)
            ->assertSee(__('فاتورة ضريبية (B2B)'));
    }
}
