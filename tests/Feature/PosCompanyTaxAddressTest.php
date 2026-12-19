<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** عميل الشركة من نافذة العميل في نقطة البيع: العنوان المكتوب عنوانه الوطني (الضريبي) لا عنوان توصيل، والفاتورة الضريبية تعرضه وحده (TAS-3405) */
class PosCompanyTaxAddressTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private const NATIONAL = ['short_address' => 'RRRD2929', 'city' => 'الرياض', 'district' => 'الملز', 'street' => 'شارع الستين', 'building' => '4512', 'additional_number' => '2233', 'postal_code' => '12611', 'lat' => '24.6600000', 'lng' => '46.7300000'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_quick_add_company_saves_the_national_address_not_a_delivery_address(): void
    {
        $r = $this->actingAs($this->owner)->postJson(route('parties.quick'), [
            'type' => 'customer', 'kind' => 'company', 'name' => 'VIP', 'vat_number' => '300000000000003', 'cr_number' => '1010123456', 'address' => self::NATIONAL,
        ])->assertCreated()->assertJsonPath('party.gaps_text', '');
        $p = Party::findOrFail($r->json('party.id'));

        $this->assertSame('RRRD2929', $p->address['short_address']);
        $this->assertSame('4512', $p->address['building']);
        $this->assertSame('2233', $p->address['additional_number']);
        $this->assertSame('24.6600000', (string) $p->address['lat']);
        $this->assertSame(0, $p->addresses()->count(), 'لا يُنشأ عنوان توصيل من العنوان الضريبي');

        // العنوان الوطني يُتحقق منه كعنوان ضريبي (المبنى 4 أرقام)، والخطأ يرجع باسم حقله
        $this->postJson(route('parties.quick'), ['type' => 'customer', 'kind' => 'company', 'name' => 'شركة ناقصة', 'address' => ['building' => '12']])
            ->assertJsonValidationErrors('address.building');

        // شركة بلا عنوان: نواقص الفاتورة الضريبية تصل إلى نقطة البيع فورًا
        $this->assertNotSame('', $this->postJson(route('parties.quick'), ['type' => 'customer', 'kind' => 'company', 'name' => 'شركة بلا عنوان', 'vat_number' => '311111111111113'])
            ->assertCreated()->json('party.gaps_text'));

        // الفرد: العنوان عنوان توصيل افتراضي كما كان، ولا عنوان وطني
        $i = Party::findOrFail($this->postJson(route('parties.quick'), ['type' => 'customer', 'kind' => 'individual', 'name' => 'فرد', 'address' => self::NATIONAL, 'primary' => ['city' => 'جدة', 'district' => 'الروضة']])->assertCreated()->json('party.id'));
        $this->assertNull($i->address);
        $this->assertSame('جدة', $i->addresses()->where('kind', 'address')->value('city'));
    }

    public function test_quick_edit_shows_and_updates_the_company_national_address(): void
    {
        $p = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'name' => 'VIP', 'is_customer' => true, 'vat_number' => '300000000000003', 'address' => ['city' => 'الرياض']]);
        PartyAddress::create(['party_id' => $p->id, 'kind' => 'address', 'label' => 'المستودع', 'city' => 'الخرج', 'district' => 'السلام', 'is_default' => true]);

        $this->actingAs($this->owner)->getJson(route('parties.quick.show', $p))->assertOk()->assertJsonPath('party.address.city', 'الرياض');

        $this->putJson(route('parties.quick.update', $p), ['kind' => 'company', 'name' => 'VIP', 'vat_number' => '300000000000003', 'cr_number' => '1010123456', 'address' => self::NATIONAL])
            ->assertOk()->assertJsonPath('party.gaps_text', '');
        $p->refresh();
        $this->assertSame('الملز', $p->address['district']);
        $this->assertSame('الخرج', $p->addresses()->value('city'), 'عنوان التوصيل لا يتغير بتعديل العنوان الضريبي');

        // تعديل بلا حقل العنوان (نسخة قديمة من الصفحة) يبقيه كما هو
        $this->putJson(route('parties.quick.update', $p), ['kind' => 'company', 'name' => 'VIP 2'])->assertOk();
        $this->assertSame('الملز', $p->fresh()->address['district']);

        // تحويله إلى فرد يمسح العنوان الوطني
        $this->putJson(route('parties.quick.update', $p), ['kind' => 'individual', 'name' => 'VIP 2', 'address' => self::NATIONAL])->assertOk();
        $this->assertNull($p->fresh()->address);
    }

    public function test_tax_invoice_shows_only_the_buyer_national_address(): void
    {
        $register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $product = Product::where('type', 'stock')->where('is_active', true)->whereDoesntHave('units')->firstOrFail();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $product->id], ['quantity' => 20]);
        $p = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'name' => 'VIP', 'is_customer' => true, 'vat_number' => '300000000000003', 'cr_number' => '1010123456', 'address' => self::NATIONAL]);
        PartyAddress::create(['party_id' => $p->id, 'kind' => 'address', 'label' => 'المستودع', 'city' => 'الخرج', 'street' => 'شارع التوصيل', 'is_default' => true]);

        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'party_id' => $p->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 99999]],
        ])->assertCreated()->json('id');
        $invoice = Invoice::findOrFail($id);
        $this->assertSame('standard', $invoice->type);

        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()
            ->assertSee('4512 شارع الستين، الملز، الرياض 12611-2233')->assertDontSee('شارع التوصيل');

        // بلا عنوان وطني: لا يحل عنوان التوصيل محله في الفاتورة الضريبية
        $p->update(['address' => null]);
        $this->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertDontSee('شارع التوصيل');

        // والإنجليزية كذلك
        $p->update(['address' => self::NATIONAL]);
        $this->withSession(['locale' => 'en'])->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()->assertDontSee('شارع التوصيل');
    }
}
