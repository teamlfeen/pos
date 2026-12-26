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

        $this->actingAs(User::where('email', 'cashier@lfeen.test')->first())->postJson(route('pos.store'), [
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
        $this->actingAs(User::where('email', 'admin@lfeen.test')->first())
            ->get(route('warranty.index', ['q' => 'SN-ABC-1']))->assertOk()->assertSee($invoice->number);
    }

    /** TAS-3447: جهاز بضمان سنة تعطل بعد ثلاثة أشهر: ضمان جديد من اليوم أو إكمال المتبقي */
    public function test_warranty_claim_restarts_or_continues_the_warranty(): void
    {
        $register = CashRegister::whereHas('openSession')->first();
        $headset = Product::where('name', 'سماعة بلوتوث')->first();
        DB::table('stock_levels')->where('location_id', $register->location_id)->update(['quantity' => 20]);
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        $sell = fn () => $this->actingAs($cashier)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'items' => [['product_id' => $headset->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 500]],
        ])->assertSuccessful();
        $tz = config('app.display_timezone');
        $sold = now($tz);
        $sell();
        $a = Invoice::latest('id')->first();
        $sell();
        $b = Invoice::latest('id')->first();
        $itemA = $a->items->firstWhere('product_id', $headset->id);
        $itemB = $b->items->firstWhere('product_id', $headset->id);
        $original = $sold->copy()->addMonthsNoOverflow(12)->toDateString();

        $this->travel(3)->months();
        $this->actingAs($cashier)->get(route('warranty.index'))->assertOk()->assertSee('مطالبة ضمان')->assertSee(route('warranty.claims.store', [$a, $itemA->id]), false);

        // ضمان جديد من اليوم: سنة كاملة من تاريخ المطالبة
        $this->post(route('warranty.claims.store', [$a, $itemA->id]), ['issue' => 'المروحة لا تعمل', 'resolution' => 'repair', 'term' => 'restart'])->assertRedirect()->assertSessionHasNoErrors();
        $renewed = now($tz)->addMonthsNoOverflow(12)->toDateString();
        $this->assertSame($renewed, $itemA->fresh()->warranty_ends_on->toDateString());
        $claim = $itemA->warrantyClaims()->first();
        $this->assertSame([$original, $renewed, 'restart', $cashier->id], [$claim->previous_ends_on->toDateString(), $claim->ends_on->toDateString(), $claim->term, $claim->user_id]);

        // إكمال المدة المتبقية: التاريخ الأصلي لا يتغير
        $this->post(route('warranty.claims.store', [$b, $itemB->id]), ['issue' => 'الشاشة', 'resolution' => 'agent', 'term' => 'continue'])->assertSessionHasNoErrors();
        $this->assertSame($original, $itemB->fresh()->warranty_ends_on->toDateString());

        $this->get(route('warranty.index', ['q' => $a->number]))->assertOk()->assertSee('ضمان جديد من تاريخ المطالبة')->assertSee($renewed);
        $this->get(route('invoices.public', $a->public_token))->assertOk()->assertSee($renewed);

        // السطر يجب أن يكون من الفاتورة نفسها، والقيم من القوائم
        $this->post(route('warranty.claims.store', [$a, $itemB->id]), ['issue' => 'x', 'resolution' => 'repair', 'term' => 'restart'])->assertNotFound();
        $this->post(route('warranty.claims.store', [$a, $itemA->id]), ['issue' => 'x', 'resolution' => 'repair', 'term' => 'forever'])->assertSessionHasErrors('term');

        // ضمان منتهٍ لا تُسجَّل عليه مطالبة
        $itemB->update(['warranty_ends_on' => now($tz)->subDay()->toDateString()]);
        $this->post(route('warranty.claims.store', [$b, $itemB->id]), ['issue' => 'x', 'resolution' => 'repair', 'term' => 'restart'])->assertSessionHasErrors('term');
        $this->assertSame(1, $itemB->warrantyClaims()->count());

        // إعداد التاجر (سياسات البيع): «إكمال المدة المتبقية» دائمًا، فيُتجاهل ما يرسله الموظف وتظهر الطريقة وحدها
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $this->actingAs($owner)->put(route('sales-policies.update', 'warranty'), ['claim_term' => 'never'])->assertSessionHasErrors('claim_term');
        $this->put(route('sales-policies.update', 'warranty'), ['claim_term' => 'continue'])->assertSessionHasNoErrors();
        $this->get(route('sales-policies.index'))->assertOk()->assertSee('مدة الضمان بعد المطالبة');
        $cashier = $cashier->fresh(); // علاقة المنشأة محمّلة قبل تغيير الإعداد
        $this->actingAs($cashier)->put(route('sales-policies.update', 'warranty'), ['claim_term' => 'restart'])->assertForbidden();
        $before = $itemA->fresh()->warranty_ends_on->toDateString();
        $this->get(route('warranty.index', ['q' => $a->number]))->assertOk()->assertSee('حسب إعداد المتجر في سياسات البيع.')->assertDontSee('value="restart"', false);
        $this->post(route('warranty.claims.store', [$a, $itemA->id]), ['issue' => 'مرة ثانية', 'resolution' => 'replace', 'term' => 'restart'])->assertSessionHasNoErrors();
        $this->assertSame($before, $itemA->fresh()->warranty_ends_on->toDateString());
        $this->assertSame('continue', $itemA->warrantyClaims()->first()->term);
        $this->post(route('warranty.claims.store', [$a, $itemA->id]), ['issue' => 'بلا اختيار', 'resolution' => 'repair'])->assertSessionHasNoErrors();
        $this->assertSame(3, $itemA->warrantyClaims()->count());
    }

    public function test_warranty_text_without_end_date_has_no_dangling_until(): void
    {
        $item = (new \App\Models\InvoiceItem)->forceFill(['warranty_months' => 12, 'warranty_by' => 'shop']);
        $this->assertSame('ضمان سنة — على المحل', $item->warrantyText());
        $item->warranty_ends_on = '2027-12-21';
        $this->assertStringContainsString('حتى', $item->warrantyText());
        $this->assertStringContainsString('2027-12-21', $item->warrantyText());
    }

    public function test_product_warranty_validation(): void
    {
        $owner = User::where('email', 'admin@lfeen.test')->first();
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
        $this->actingAs(User::where('email', 'cashier@lfeen.test')->first())->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'items' => [['product_id' => $headset->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 500]],
        ])->assertSuccessful();
        WarrantyAgent::create(['establishment_id' => $agent->establishment_id, 'name' => 'وكيل موقوف', 'is_active' => false]);

        $owner = User::where('email', 'admin@lfeen.test')->first();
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
