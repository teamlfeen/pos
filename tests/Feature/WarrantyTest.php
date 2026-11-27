<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Models\WarrantyAgent;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WarrantyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_sale_snapshots_warranty_and_prints_agent(): void
    {
        $register = CashRegister::whereHas('openSession')->first();
        $headset = Product::where('name', 'سماعة بلوتوث')->first();
        $charger = Product::where('name', 'like', 'شاحن%')->first();
        DB::table('stock_levels')->where('location_id', $register->location_id)->update(['quantity' => 20]);

        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->postJson(route('pos.store'), [
            'cash_register_id' => $register->id,
            'items' => [['product_id' => $headset->id, 'quantity' => 1, 'serial_number' => 'SN-ABC-1'], ['product_id' => $charger->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 500]],
        ])->assertSuccessful();

        $invoice = Invoice::latest('id')->first();
        $h = $invoice->items->firstWhere('product_id', $headset->id);
        $this->assertSame(12, (int) $h->warranty_months);
        $this->assertSame('agent', $h->warranty_by);
        $this->assertSame('SN-ABC-1', $h->serial_number);
        $this->assertSame(now(config('app.display_timezone'))->addMonthsNoOverflow(12)->toDateString(), $h->warranty_ends_on->toDateString());
        $this->assertSame('store', $invoice->items->firstWhere('product_id', $charger->id)->warranty_by);

        // تعديل الصنف بعد البيع ما يغيّر ضمان الفاتورة
        $headset->update(['warranty_months' => null]);
        $this->assertSame(12, (int) $h->fresh()->warranty_months);

        $this->get(route('invoices.public', $invoice->public_token))->assertOk()
            ->assertSee('شركة الإلكترونيات المتحدة')->assertSee('مركز صيانة سامسونج', false)->assertSee('على المحل');
        $this->actingAs(User::where('email', 'admin@sabeel.test')->first())
            ->get(route('warranty.index', ['q' => 'SN-ABC-1']))->assertOk()->assertSee($invoice->number);
    }

    public function test_product_warranty_validation(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $p = Product::where('name', 'شماغ')->first();
        $base = $p->only(['name', 'sku', 'type', 'unit', 'price']) + ['is_active' => 1];
        $this->actingAs($owner)->put(route('products.update', $p), $base + ['warranty_months' => 12, 'warranty_by' => 'agent'])->assertSessionHasErrors('warranty_agent_id');
        $this->put(route('products.update', $p), $base + ['warranty_months' => 12, 'warranty_by' => 'agent', 'warranty_agent_id' => WarrantyAgent::first()->id])->assertSessionHasNoErrors();
        $this->assertSame('agent', $p->fresh()->warranty_by);
        // المدة صفر = بدون ضمان ويتمسح الوكيل
        $this->put(route('products.update', $p), $base + ['warranty_months' => 0, 'warranty_by' => 'agent', 'warranty_agent_id' => WarrantyAgent::first()->id])->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->warranty_agent_id);

        $this->post(route('warranty.agents.store'), ['name' => 'وكيل', 'cr_number' => '123'])->assertSessionHasErrors('cr_number');
        $this->post(route('warranty.agents.store'), ['name' => 'وكيل جديد', 'phone' => '0550000000', 'is_active' => 1])->assertSessionHasNoErrors();
    }

    public function test_agents_page_is_separate_with_linked_products_and_live_warranties(): void
    {
        $register = CashRegister::whereHas('openSession')->first();
        $headset = Product::where('name', 'سماعة بلوتوث')->first();
        $agent = $headset->warrantyAgent;
        DB::table('stock_levels')->where('location_id', $register->location_id)->update(['quantity' => 20]);
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'items' => [['product_id' => $headset->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 500]],
        ])->assertSuccessful();
        WarrantyAgent::create(['establishment_id' => $agent->establishment_id, 'name' => 'وكيل موقوف', 'is_active' => false]);

        $owner = User::where('email', 'admin@sabeel.test')->first();
        $page = $this->actingAs($owner)->get(route('warranty.agents'))->assertOk()->assertSee($agent->name)->assertSee('وكيل موقوف');
        $row = collect($page->viewData('agents')->items())->firstWhere('id', $agent->id);
        $this->assertSame(Product::where('warranty_agent_id', $agent->id)->count(), $row->products_count);
        $this->assertSame(1, $row->live_count);
        $this->assertSame('https://wa.me/966550000001', (new WarrantyAgent(['phone' => '055 000 0001']))->whatsappUrl());

        $this->get(route('warranty.agents', ['tab' => 'active']))->assertOk()->assertDontSee('وكيل موقوف');
        $this->get(route('warranty.agents', ['q' => 'موقوف']))->assertOk()->assertSee('وكيل موقوف')->assertDontSee($agent->name);
        // صفحة الضمانات ما فيها إدارة الوكلاء، وفلتر المسؤول شغال
        $this->get(route('warranty.index'))->assertOk()->assertDontSee('dlg-agent', false)->assertSee(route('warranty.agents'), false);
        $this->get(route('warranty.index', ['by' => 'store']))->assertOk()->assertDontSee($headset->name);
        $this->get(route('products', ['agent' => $agent->id]))->assertOk()->assertSee($headset->name);
    }
}
