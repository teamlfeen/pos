<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\FreeItem;
use App\Models\Invoice;
use App\Models\JournalLine;
use App\Models\KitchenTicket;
use App\Models\LedgerAccount;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\Role;
use App\Models\User;
use App\Services\FreeItems;
use App\Services\RegisterSessionService;
use App\Services\StockService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الإضافة المجانية من الخامات في نقطة البيع (TAS-3965، طلب حسن 26/12): ظرف سكر أو ثلج زيادة بلا سعر يُخصم من المخزون وتدخل تكلفته تكلفة البيع */
class FreeItemsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $coffee;

    private Product $sachet;

    private Product $ice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مقهى الإضافات المجانية', 'owner_name' => 'نورة', 'email' => 'free@cafe.test', 'phone' => '0501113366',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'free@cafe.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->coffee = $this->add('COF', ['name' => 'قهوة اليوم', 'type' => 'service', 'price' => 10]);
        $this->sachet = $this->add('SUG', ['name' => 'ظرف سكر', 'type' => 'stock', 'is_sellable' => 0, 'cost' => 0.04]);
        $this->ice = $this->add('ICE', ['name' => 'ثلج مكعبات', 'type' => 'stock', 'is_sellable' => 0, 'unit' => 'جرام', 'cost' => 0.001]);
        foreach ([[$this->sachet, 100], [$this->ice, 5000]] as [$p, $q]) {
            app(StockService::class)->move($this->register->location_id, $p, $q, 'manual_fill', null, $this->owner, (float) $p->cost);
        }
    }

    private function add(string $sku, array $p): Product
    {
        $this->actingAs($this->owner)->post(route('products.store'), $p + ['sku' => $sku, 'unit' => 'حبة', 'price' => 0, 'is_active' => 1])->assertSessionHasNoErrors();

        return Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => $sku])->firstOrFail();
    }

    private function sell(array $free, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->coffee->id, 'quantity' => 1]],
            'free' => $free, 'payments' => [['method' => 'cash', 'amount' => 50]]] + $extra);
    }

    private function level(Product $p): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->value('quantity');
    }

    private function cogs(): float
    {
        $a = LedgerAccount::where(['establishment_id' => $this->owner->establishment_id, 'system_key' => 'cogs'])->firstOrFail();

        return round((float) JournalLine::where('ledger_account_id', $a->id)->sum('debit') - (float) JournalLine::where('ledger_account_id', $a->id)->sum('credit'), 4);
    }

    public function test_free_extras_are_deducted_at_no_charge_and_shown_on_the_invoice_and_report(): void
    {
        $cogs = $this->cogs();
        $res = $this->sell([['product_id' => $this->sachet->id, 'quantity' => 2, 'line' => 0], ['product_id' => $this->ice->id, 'quantity' => 100]])->assertSuccessful();
        $invoice = Invoice::findOrFail($res->json('invoice.id') ?? $res->json('id') ?? Invoice::latest('id')->value('id'));

        // مبلغ الفاتورة لا يتغير، والمخزون يُخصم، والتكلفة (2 × 0.04 + 100 × 0.001 = 0.18) في تكلفة البيع
        $this->assertEqualsWithDelta(10, (float) $invoice->total, 0.001);
        $this->assertCount(1, $invoice->items);
        $this->assertEqualsWithDelta(98, $this->level($this->sachet), 0.001);
        $this->assertEqualsWithDelta(4900, $this->level($this->ice), 0.001);
        $rows = FreeItem::where('invoice_id', $invoice->id)->orderBy('id')->get();
        $this->assertSame([$invoice->items->first()->id, null], $rows->pluck('invoice_item_id')->all());
        $this->assertFalse($rows->first()->after_issue);
        $this->assertSame(2, DB::table('stock_movements')->where(['reason' => 'free_item', 'source_type' => 'invoice', 'source_id' => $invoice->id])->count());
        $this->assertEqualsWithDelta(0.18, $this->cogs() - $cogs, 0.001);

        // الفاتورة الحرارية وصفحتها تعرضانها ملاحظةً
        $this->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertOk()->assertSee('مجانًا')->assertSee('قهوة اليوم: ظرف سكر ×2', false)->assertSee('ثلج مكعبات 100 جرام');
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('إضافات مجانية')->assertSee('ظرف سكر ×2');

        // التقرير: لكل موظف وفرع وخامة بالتكلفة
        $this->get(route('reports.show', ['free-items', 'range' => 'today', 'free_view' => 'cashier']))->assertOk()->assertSee('نورة')->assertSee('0.18');
        $this->get(route('reports.show', ['free-items', 'range' => 'today', 'free_view' => 'product']))->assertOk()->assertSee('ظرف سكر')->assertSee('ثلج مكعبات');
        $this->get(route('reports.show', ['free-items', 'range' => 'today']))->assertOk()->assertSee($invoice->number);
    }

    public function test_only_ingredient_raw_materials_can_be_given_free(): void
    {
        $cup = $this->add('CUP', ['name' => 'كوب ورقي', 'type' => 'stock', 'is_sellable' => 0, 'material_kind' => 'packaging']);
        $water = $this->add('WAT', ['name' => 'ماء', 'type' => 'stock', 'is_sellable' => 1, 'price' => 2]);
        foreach ([$cup, $water] as $p) {
            $this->sell([['product_id' => $p->id, 'quantity' => 1]])->assertStatus(422)->assertJsonValidationErrors('free');
        }
        $this->assertSame(0, Invoice::count() - Invoice::where('kind', '!=', 'sale')->count());
        $this->assertSame(0, FreeItem::count());
    }

    public function test_a_free_extra_after_issue_keeps_the_amount_and_needs_its_permission(): void
    {
        $this->sell([])->assertSuccessful();
        $invoice = Invoice::where('kind', 'sale')->latest('id')->firstOrFail();
        $cogs = $this->cogs();

        $this->actingAs($this->owner)->postJson(route('invoices.free-items', $invoice), ['free' => [['product_id' => $this->sachet->id, 'quantity' => 3]]])
            ->assertOk()->assertJsonPath('free.0.items.0', 'ظرف سكر ×3');
        $this->assertEqualsWithDelta(10, (float) $invoice->fresh()->total, 0.001);
        $this->assertEqualsWithDelta(97, $this->level($this->sachet), 0.001);
        $this->assertTrue(FreeItem::where('invoice_id', $invoice->id)->sole()->after_issue);
        $this->assertEqualsWithDelta(0.12, $this->cogs() - $cogs, 0.001);
        // قائمة فواتير نقطة البيع تعطي رابط الإضافة للفاتورة الصادرة
        $this->getJson(route('pos.invoices', ['register' => $this->register->id]))->assertOk()->assertJsonPath('items.0.free_url', route('invoices.free-items', $invoice));

        // موظف بلا الصلاحية لا يضيف
        $role = Role::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'بائع', 'permissions' => ['sell']]);
        $seller = User::factory()->create(['establishment_id' => $this->owner->establishment_id, 'role' => 'staff', 'role_id' => $role->id]);
        $this->actingAs($seller)->postJson(route('invoices.free-items', $invoice), ['free' => [['product_id' => $this->sachet->id, 'quantity' => 1]]])->assertForbidden();
        $this->assertSame(1, FreeItem::count());
        // والكاشير الجاهز يملكها
        $this->assertContains('free-items', Role::DEFAULTS['كاشير']);
    }

    public function test_quick_picks_follow_what_the_branch_gives_most(): void
    {
        $this->owner->establishment->forceFill(['settings' => array_merge((array) $this->owner->establishment->settings, ['free_quick' => [[$this->sachet->id, 1], [$this->ice->id, 100]]])])->save();
        $this->assertSame([[$this->sachet->id, 1.0], [$this->ice->id, 100.0]], array_map(fn ($q) => [$q['id'], $q['qty']], FreeItems::quick($this->owner->establishment_id, $this->register->branch_id)));

        $this->sell([['product_id' => $this->ice->id, 'quantity' => 150]])->assertSuccessful();
        $this->sell([['product_id' => $this->ice->id, 'quantity' => 150]])->assertSuccessful();
        $quick = FreeItems::quick($this->owner->establishment_id, $this->register->branch_id);
        $this->assertSame([$this->ice->id, 150.0], [$quick[0]['id'], $quick[0]['qty']]);
        $this->assertSame($this->sachet->id, $quick[1]['id']);

        // صفحة نقطة البيع تحمل الخامات والاختيار السريع
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertViewHas('freeCfg', fn ($c) => collect($c['list'])->pluck('id')->sort()->values()->all() === collect([$this->sachet->id, $this->ice->id])->sort()->values()->all() && $c['after'] === true);
    }

    public function test_a_restaurant_line_keeps_its_free_extra_and_the_kitchen_sees_it(): void
    {
        $items = [['product_id' => $this->coffee->id, 'quantity' => 1, 'free' => [['product_id' => $this->ice->id, 'quantity' => 100]]]];
        $id = $this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), ['cash_register_id' => $this->register->id, 'service' => 'takeaway', 'items' => $items, 'total' => 0])
            ->assertSuccessful()->json('order.id');
        $order = RestaurantOrder::findOrFail($id);
        $this->assertEquals([['id' => $this->ice->id, 'name' => 'ثلج مكعبات', 'unit' => 'جرام', 'qty' => 100]], $order->items[0]['free']); // ترتيب المفاتيح في JSON يختلف في MySQL

        // الدفع يصرفها على السطر، والسفري يصل المطبخ بعد الدفع وملاحظته فيها الإضافة
        $this->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->coffee->id, 'quantity' => 1]],
            'free' => [['product_id' => $this->ice->id, 'quantity' => 100, 'line' => 0]], 'payments' => [['method' => 'cash', 'amount' => 50]],
            'restaurant' => ['order_id' => $order->id, 'service' => 'takeaway', 'revision' => $order->fresh()->revision, 'items' => $items]])->assertSuccessful();
        $this->assertEqualsWithDelta(4900, $this->level($this->ice), 0.001);
        $this->assertSame(1, FreeItem::count());
        $this->assertStringContainsString('مجانًا: ثلج مكعبات 100 جرام', json_encode(KitchenTicket::where('restaurant_order_id', $order->id)->latest('id')->value('items'), JSON_UNESCAPED_UNICODE));
    }
}
