<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\PartyAddress;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartyAddressesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->actingAs($this->owner);
    }

    public function test_individual_customer_ignores_vat_and_gets_default_delivery_address(): void
    {
        $this->post(route('parties.store'), [
            'role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'نورة الفرد', 'phone' => '0551234567',
            'vat_number' => '123', 'cr_number' => '999', 'address' => ['city' => 'الرياض'],
            'primary' => ['label' => 'البيت', 'city' => 'الرياض', 'district' => 'النرجس', 'phone' => '+966559998877'],
        ])->assertSessionHasNoErrors();

        $p = Party::where('name', 'نورة الفرد')->firstOrFail();
        $this->assertNull($p->vat_number);
        $this->assertNull($p->cr_number);
        $this->assertNull($p->address);
        $a = $p->addresses()->sole();
        $this->assertSame(['address', 'البيت', true, '0559998877'], [$a->kind, $a->label, $a->is_default, $a->phone]);

        // تعديل من النافذة يحدّث نفس العنوان الافتراضي ولا ينشئ ثاني
        $this->put(route('parties.update', $p), ['role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'نورة الفرد', 'primary' => ['label' => 'البيت', 'city' => 'جدة']])->assertSessionHasNoErrors();
        $this->assertSame('جدة', $p->addresses()->sole()->city);
        $this->put(route('parties.update', $p), ['role' => 'customer', 'is_customer' => 1, 'kind' => 'individual', 'name' => 'نورة الفرد', 'primary' => ['label' => 'البيت', 'city' => 'جدة', 'district' => '']])->assertSessionHasNoErrors();
        $this->assertNull($p->addresses()->sole()->district); // تفريغ الحقل يمسحه

        // الشركة لازم رقم ضريبي
        $this->post(route('parties.store'), ['role' => 'customer', 'is_customer' => 1, 'kind' => 'company', 'name' => 'شركة'])->assertSessionHasErrors('vat_number');
    }

    public function test_customer_has_many_addresses_with_one_default(): void
    {
        $p = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->firstOrFail();
        $p->addresses()->delete();

        $this->post(route('parties.addresses.store', $p), ['kind' => 'address', 'label' => 'البيت', 'city' => 'الرياض'])->assertRedirect();
        $this->post(route('parties.addresses.store', $p), ['kind' => 'address', 'label' => 'العمل', 'city' => 'الرياض'])->assertRedirect();
        $home = $p->addresses()->where('label', 'البيت')->first();
        $work = $p->addresses()->where('label', 'العمل')->first();
        $this->assertTrue($home->is_default); // الأول افتراضي تلقائيًا
        $this->assertFalse($work->is_default);

        $this->put(route('parties.addresses.update', [$p, $work]), ['label' => 'العمل', 'city' => 'الخبر', 'is_default' => 1])->assertRedirect();
        $this->assertFalse($home->fresh()->is_default);
        $this->assertTrue($work->fresh()->is_default);
        $this->assertSame(1, $p->addresses()->where('is_default', true)->count());

        // حذف الافتراضي ينقل الافتراضي للباقي
        $this->delete(route('parties.addresses.destroy', [$p, $work]))->assertRedirect();
        $this->assertTrue($home->fresh()->is_default);

        $this->get(route('parties.show', $p))->assertOk()->assertSee('data-tab="addresses"', false)->assertSee('البيت')->assertSee('dlg-customer', false);

        // عنوان طرف من منشأة ثانية ممنوع
        $est = \App\Models\Establishment::create(['name' => 'منشأة أخرى']);
        $other = Party::create(['establishment_id' => $est->id, 'kind' => 'individual', 'code' => 'X1', 'name' => 'غريب', 'is_customer' => true]);
        $this->post(route('parties.addresses.store', $other), ['kind' => 'address', 'label' => 'x'])->assertNotFound();
        $this->delete(route('parties.addresses.destroy', [$p, PartyAddress::create(['party_id' => $other->id, 'label' => 'y'])]))->assertNotFound();
    }

    public function test_supplier_dialog_saves_main_branch_iban_and_keeps_credit_limit(): void
    {
        $this->post(route('parties.store'), [
            'role' => 'supplier', 'is_supplier' => 1, 'is_customer' => 0, 'kind' => 'company', 'name' => 'مورد الفروع', 'vat_number' => '300000000000003',
            'iban' => 'sa03 8000 0000 6080 1016 7519', 'payment_terms_days' => 30,
            'primary' => ['label' => 'فرع الرياض', 'city' => 'الرياض', 'contact_name' => 'خالد', 'phone' => '0501231231'],
        ])->assertSessionHasNoErrors();
        $s = Party::where('name', 'مورد الفروع')->firstOrFail();
        $this->assertSame('SA0380000000608010167519', $s->iban);
        $this->assertTrue($s->is_supplier);
        $this->assertFalse($s->is_customer);
        $this->assertSame(['branch', 'فرع الرياض', 'خالد'], [$s->branches()->sole()->kind, $s->branches()->sole()->label, $s->branches()->sole()->contact_name]);

        $this->post(route('parties.addresses.store', $s), ['kind' => 'branch', 'label' => 'فرع جدة', 'city' => 'جدة'])->assertRedirect();
        $this->assertSame(2, $s->branches()->count());

        // تعديل المورد من نافذته (بدون حقل حد الائتمان) ما يصفّر الحد
        $s->update(['credit_limit' => 5000]);
        $this->put(route('parties.update', $s), ['role' => 'supplier', 'is_supplier' => 1, 'is_customer' => 0, 'kind' => 'company', 'name' => 'مورد الفروع', 'vat_number' => '300000000000003'])->assertSessionHasNoErrors();
        $this->assertSame('5000.00', $s->fresh()->credit_limit);

        $this->post(route('parties.store'), ['role' => 'supplier', 'is_supplier' => 1, 'kind' => 'individual', 'name' => 'مورد', 'iban' => 'GB123'])->assertSessionHasErrors('iban');
        $this->get(route('suppliers'))->assertOk()->assertSee('dlg-supplier', false)->assertDontSee('dlg-customer', false);
        $this->get(route('customers'))->assertOk()->assertSee('dlg-customer', false)->assertDontSee('dlg-supplier', false);
        $csv = $this->get(route('suppliers', ['export' => 'csv', 'q' => 'مورد الفروع']))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString('SA0380000000608010167519', $csv);
        $this->assertSame(2, substr_count(trim($csv), "\n") + 1); // العنوان + المورد فقط
        $this->assertStringContainsString('الرصيد', $this->get(route('customers', ['export' => 'csv']))->assertOk()->streamedContent());
        $this->get(route('parties.show', $s))->assertOk()->assertSee('data-tab="branches"', false)->assertSee('فرع جدة')->assertDontSee('data-tab="addresses"', false);
    }
}
