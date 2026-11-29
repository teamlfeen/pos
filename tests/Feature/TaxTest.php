<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\TaxRate;
use App\Models\User;
use App\Zatca\XmlBuilder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaxTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        DB::table('stock_levels')->update(['quantity' => 50]);
    }

    private function rate(string $code): TaxRate
    {
        return TaxRate::where('exemption_code', $code)->first();
    }

    private function sell(array $items): Invoice
    {
        $total = collect($items)->sum(fn ($i) => Product::find($i['product_id'])->price * $i['quantity']);
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => $total]],
        ])->assertCreated();

        return Invoice::with('items')->find($res->json('id'));
    }

    public function test_mixed_invoice_charges_each_line_by_its_tax_type_and_xml_carries_reason(): void
    {
        [$a, $b] = Product::where('type', 'stock')->take(2)->get();
        $a->update(['price' => 115, 'tax_rate_id' => null]); // الافتراضي 15%
        $b->update(['price' => 50, 'tax_rate_id' => $this->rate('VATEX-SA-35')->id]); // صفرية أدوية

        $inv = $this->sell([['product_id' => $a->id, 'quantity' => 1], ['product_id' => $b->id, 'quantity' => 2]]);
        $this->assertSame('15.00', $inv->vat);
        $this->assertSame('215.00', $inv->total);
        $zero = $inv->items->firstWhere('product_id', $b->id);
        $this->assertSame(['Z', 'VATEX-SA-35', '0.00'], [$zero->tax_category, $zero->tax_exemption_code, $zero->vat]);
        $this->assertSame('S', $inv->items->firstWhere('product_id', $a->id)->tax_category);

        $xml = XmlBuilder::build($inv, 1, 'x', now());
        $this->assertSame(2, substr_count($xml, '<cac:TaxSubtotal>'));
        $this->assertStringContainsString('<cbc:ID>Z</cbc:ID><cbc:Percent>0.00</cbc:Percent><cbc:TaxExemptionReasonCode>VATEX-SA-35</cbc:TaxExemptionReasonCode><cbc:TaxExemptionReason>الأدوية والمعدات الطبية</cbc:TaxExemptionReason>', $xml);

        $this->get(route('invoices.print', $inv))->assertOk()->assertSee('الأدوية والمعدات الطبية');

        // الإقرار: الصفرية في البند 3
        $vat = $this->get(route('reports.show', ['vat-return', 'from' => '2020-01-01', 'to' => now()->toDateString()]))->viewData('rows')->keyBy('no');
        $this->assertEqualsWithDelta(100, $vat['1']['amount'], 0.01);
        $this->assertEqualsWithDelta(100, $vat['3']['amount'], 0.01);
        $this->assertEqualsWithDelta(15, $vat['6']['vat'], 0.01);
    }

    public function test_unregistered_establishment_sells_without_vat(): void
    {
        $this->owner->establishment->update(['vat_number' => null]);
        $p = Product::where('type', 'stock')->first();
        $p->update(['price' => 100]);

        $inv = $this->sell([['product_id' => $p->id, 'quantity' => 1]]);
        $this->assertSame('0.00', $inv->vat);
        $this->assertSame(['O', 'VATEX-SA-OOS'], [$inv->items[0]->tax_category, $inv->items[0]->tax_exemption_code]);
        $this->get(route('taxes.index'))->assertOk()->assertSee('بدون ضريبة');
    }

    public function test_purchase_from_unregistered_supplier_has_no_input_vat(): void
    {
        $supplier = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'S-9', 'name' => 'مورد صغير', 'is_supplier' => true]);
        $p = Product::where('type', 'stock')->first();
        $this->actingAs($this->owner)->post(route('purchases.store'), [
            'party_id' => $supplier->id, 'location_id' => Location::where('type', 'warehouse')->first()->id,
            'items' => [['product_id' => $p->id, 'quantity' => 2, 'unit_cost' => 50]],
        ])->assertSessionHasNoErrors();

        $purchase = Purchase::where('party_id', $supplier->id)->first();
        $this->assertSame('0.00', $purchase->vat);
        $this->assertSame('O', DB::table('purchase_items')->where('purchase_id', $purchase->id)->value('tax_category'));
    }

    public function test_tax_settings_validate_categories_and_default(): void
    {
        $this->actingAs($this->owner)->get(route('taxes.index'))->assertOk()->assertSee('ضريبة القيمة المضافة')->assertSee('VATEX-SA-35');

        $this->post(route('taxes.store'), ['name' => 'معفى', 'category' => 'E'])->assertSessionHasErrors('exemption_code');
        $this->post(route('taxes.store'), ['name' => 'معفى', 'category' => 'E', 'exemption_code' => 'VATEX-SA-35'])->assertSessionHasErrors('exemption_code');
        $this->post(route('taxes.store'), ['name' => 'أساسية', 'category' => 'S', 'rate' => 0])->assertSessionHasErrors('rate');
        $this->post(route('taxes.store'), ['name' => 'تأمين حياة', 'category' => 'E', 'exemption_code' => 'VATEX-SA-29-7', 'rate' => 15])->assertSessionHasNoErrors();
        $life = TaxRate::where('name', 'تأمين حياة')->first();
        $this->assertSame(['0.00', 'عقود التأمين على الحياة'], [$life->rate, $life->exemption_reason]);

        $default = TaxRate::where('is_default', true)->first();
        $this->put(route('taxes.update', $default), ['name' => $default->name, 'category' => 'S', 'rate' => 15, 'is_active' => 0])->assertSessionHasErrors('is_active');
        $this->put(route('taxes.update', $default), ['name' => $default->name, 'category' => 'S', 'rate' => 5, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('5.00', $this->owner->establishment->fresh()->vat_rate);

        $this->post(route('taxes.default', $life))->assertSessionHasNoErrors();
        $this->assertTrue($life->fresh()->is_default);
        $this->assertFalse($default->fresh()->is_default);
        $this->assertSame('0.00', $this->owner->establishment->fresh()->vat_rate);

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('taxes.index'))->assertForbidden();
    }

    public function test_branch_address_is_the_seller_address_in_zatca_and_print(): void
    {
        $branch = $this->register->branch;
        $est = $branch->establishment;
        $this->assertSame((array) $est->address, $branch->sellerAddress()); // بلا عنوان للفرع: عنوان المنشأة

        $this->actingAs($this->owner)->put(route('manage.update', ['branch', $branch->id]), [
            'activity_id' => $branch->activity_id, 'code' => $branch->code, 'name' => $branch->name, 'is_active' => 1,
            'address' => ['city' => 'جدة', 'district' => 'الروضة', 'street' => 'شارع الأمير سلطان', 'building_number' => '4321', 'postal_code' => '23435', 'short_address' => 'jera1234', 'note' => 'بجوار البنك الأهلي'],
        ])->assertSessionHasNoErrors();
        $branch->refresh();
        $this->assertSame('JERA1234', $branch->address['short_address']);
        $seller = $branch->sellerAddress();
        $this->assertSame(['جدة', 'شارع الأمير سلطان'], [$seller['city'], $seller['street']]);
        $this->assertSame($est->address['business_category_en'] ?? null, $seller['business_category_en'] ?? null); // النشاط للهيئة من المنشأة

        $product = Product::where('type', 'stock')->first();
        $inv = $this->sell([['product_id' => $product->id, 'quantity' => 1]]);
        $xml = XmlBuilder::build($inv, 1, 'x', now());
        $this->assertStringContainsString('<cbc:StreetName>شارع الأمير سلطان</cbc:StreetName>', $xml);
        $this->assertStringContainsString('<cbc:CityName>جدة</cbc:CityName>', $xml);
        $this->actingAs($this->owner)->get(route('invoices.print', $inv))->assertOk()->assertSee('4321 شارع الأمير سلطان')->assertSee('بجوار البنك الأهلي');
        $this->assertNotContains(__('الحي'), \App\Zatca\Onboarding::missing($branch->fresh()));

        // مسح عنوان الفرع يعيد عنوان المنشأة
        $this->actingAs($this->owner)->put(route('manage.update', ['branch', $branch->id]), [
            'activity_id' => $branch->activity_id, 'code' => $branch->code, 'name' => $branch->name, 'is_active' => 1, 'address' => ['city' => '', 'note' => ''],
        ])->assertSessionHasNoErrors();
        $this->assertNull($branch->fresh()->address);
    }

    /** صفحة الربط الضريبي: كل نقص سطر يفتح نافذة الفرع (العنوان) أو المنشأة (الرقم الضريبي) على الخانة نفسها */
    public function test_zatca_page_lists_missing_items_with_the_dialog_to_fix_them(): void
    {
        $branch = $this->register->branch;
        $est = $branch->establishment;
        $est->update(['vat_number' => null, 'address' => ['business_category_en' => 'Retail']]);
        $items = collect(\App\Zatca\Onboarding::missingItems($branch->fresh()));
        $this->assertSame('establishment', $items->firstWhere('field', 'vat_number')['target']);
        $this->assertSame('branch', $items->firstWhere('field', 'address[street]')['target']);
        $this->assertNull($items->firstWhere('field', 'address[business_category_en]'));

        $this->actingAs($this->owner)->get(route('zatca.index'))->assertOk()
            ->assertSee('بيانات الفرع')->assertSee('بيانات المنشأة')->assertSee('id="dlg-branch"', false)->assertSee('id="dlg-est"', false)
            ->assertSee(e(json_encode('address[street]')), false);

        // الحفظ من نافذة الفرع يعود إلى صفحة الربط
        $this->from(route('zatca.index'))->put(route('manage.update', ['branch', $branch->id]), $branch->formValues(true) + [
            'address' => ['city' => 'جدة', 'district' => 'الروضة', 'street' => 'الأمير سلطان', 'building_number' => '4321', 'postal_code' => '23435', 'short_address' => 'JERA1234'],
        ])->assertRedirect(route('zatca.index'));
        $this->assertEmpty(collect(\App\Zatca\Onboarding::missingItems($branch->fresh()))->where('target', 'branch')->all());
    }
}
