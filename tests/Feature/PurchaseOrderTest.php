<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseOrder;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Party $supplier;

    private Location $loc;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->supplier = Party::where('is_supplier', true)->whereNotNull('vat_number')->first();
        $this->loc = Location::orderBy('id')->first();
        [$this->a, $this->b] = Product::where('type', 'stock')->where('track_batches', false)->whereDoesntHave('units')->take(2)->get()->all();
    }

    private function order(array $extra = []): PurchaseOrder
    {
        $this->actingAs($this->owner)->post(route('purchase-orders.store'), $extra + [
            'party_id' => $this->supplier->id, 'location_id' => $this->loc->id, 'expected_on' => now()->addDays(3)->toDateString(), 'then' => 'send',
            'items' => [['product_id' => $this->a->id, 'quantity' => 10, 'unit_cost' => 12], ['product_id' => $this->b->id, 'quantity' => 5, 'unit_cost' => 20]],
        ])->assertRedirect();

        return PurchaseOrder::with('items')->latest('id')->first();
    }

    private function stock(Product $p): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $this->loc->id, 'product_id' => $p->id])->value('quantity');
    }

    public function test_create_send_totals_and_public_link(): void
    {
        $po = $this->order();
        $this->assertSame('sent', $po->status);
        $this->assertStringStartsWith('LPO-', $po->number);
        $this->assertEqualsWithDelta(220, $po->subtotal, 0.001);
        $this->assertEqualsWithDelta(33, $po->vat, 0.001);
        $this->assertEqualsWithDelta(253, $po->total, 0.001);
        $this->assertNotNull($po->public_token);

        $this->get(route('purchase-orders.show', $po))->assertOk()->assertSee($po->number)->assertSee('data-tabs="po"', false)->assertSee('data-panel="receipts"', false);
        $this->get(route('purchase-orders.print', $po))->assertOk()->assertSee('أمر شراء')->assertDontSee('data-made-with-lfeen', false);
        $this->get(route('purchase-orders.pdf', $po))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        auth()->logout();
        // TAS-3191: المورد يرى شارة «صُنع بحب في لفين» في الرابط العام فقط، وتنسبه إلى المتجر
        $this->get(route('purchase-orders.public', $po->public_token))->assertOk()->assertSee($this->a->name)
            ->assertSee('data-made-with-lfeen', false)->assertSee(e(\App\Platform\MadeWithLfeen::url($po->branch->establishment)), false);
        $this->assertNotNull($po->fresh()->supplier_seen_at);
    }

    public function test_partial_then_full_receipt_creates_purchases_and_stock(): void
    {
        $po = $this->order();
        [$ia, $ib] = $po->items->all();
        $sa = $this->stock($this->a);
        $balance = (float) $this->supplier->fresh()->balance;

        $this->post(route('purchase-orders.receive', $po), ['lines' => [$ia->id => 4], 'supplier_invoice_number' => 'S-1'])->assertRedirect();
        $po->refresh();
        $this->assertSame('partial', $po->status);
        $this->assertEqualsWithDelta($sa + 4, $this->stock($this->a), 0.001);
        $p1 = Purchase::with('items')->where('purchase_order_id', $po->id)->first();
        $this->assertEqualsWithDelta(4 * 12 * 1.15, (float) $p1->total, 0.01);
        $this->assertSame($ia->id, $p1->items->first()->purchase_order_item_id);
        $this->assertEqualsWithDelta($balance - (float) $p1->total, (float) $this->supplier->fresh()->balance, 0.01); // آجل

        // أكثر من الباقي ممنوع
        $this->post(route('purchase-orders.receive', $po), ['lines' => [$ia->id => 7]])->assertSessionHasErrors('lines');

        $this->post(route('purchase-orders.receive', $po), ['lines' => [$ia->id => 6, $ib->id => 5]])->assertRedirect();
        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame(2, Purchase::where('purchase_order_id', $po->id)->count());
        $this->post(route('purchase-orders.receive', $po), ['lines' => [$ia->id => 1]])->assertSessionHasErrors('order');
    }

    public function test_edit_only_before_receipt_and_cancel_vs_close(): void
    {
        $po = $this->order();
        $this->get(route('purchase-orders.edit', $po))->assertOk();
        $this->put(route('purchase-orders.update', $po), ['party_id' => $this->supplier->id, 'location_id' => $this->loc->id, 'items' => [['product_id' => $this->a->id, 'quantity' => 3, 'unit_cost' => 10]]])->assertRedirect();
        $this->assertSame(1, $po->items()->count());

        $this->post(route('purchase-orders.receive', $po), ['lines' => [$po->items()->first()->id => 1]])->assertRedirect();
        $this->get(route('purchase-orders.edit', $po))->assertRedirect(route('purchase-orders.show', $po));
        $this->post(route('purchase-orders.cancel', $po), ['reason' => 'المورد ما عنده'])->assertRedirect();
        $this->assertSame('closed', $po->fresh()->status);

        $other = $this->order();
        $this->post(route('purchase-orders.cancel', $other))->assertRedirect();
        $this->assertSame('cancelled', $other->fresh()->status);
        auth()->logout();
        $this->get(route('purchase-orders.public', $other->public_token))->assertNotFound();
    }

    public function test_receipt_with_cash_payment_and_cost_override(): void
    {
        $po = $this->order();
        $register = \App\Models\CashRegister::whereHas('openSession')->where('branch_id', $this->loc->branch_id)->first();
        $ia = $po->items->first();
        $this->post(route('purchase-orders.receive', $po), ['lines' => [$ia->id => 10], 'costs' => [$ia->id => 11], 'pay_method' => 'cash', 'pay_amount' => 50, 'cash_register_id' => $register->id])->assertRedirect();
        $p = Purchase::with('items')->where('purchase_order_id', $po->id)->first();
        $this->assertEquals(11, $p->items->first()->unit_cost);
        $this->assertEqualsWithDelta(50, (float) $p->paid, 0.001);
        $this->assertSame('partial', $p->payment_status);
    }

    public function test_supplier_advance_paid_deducted_on_receipt_then_refunded_and_credited(): void
    {
        $po = $this->order(); // 253
        $register = \App\Models\CashRegister::whereHas('openSession')->where('branch_id', $this->loc->branch_id)->first();
        $bank = \App\Models\FinancialAccount::where('establishment_id', $this->owner->establishment_id)->where('type', 'bank')->first();
        $balance = (float) $this->supplier->fresh()->balance;
        $pay = ['action' => 'pay', 'cash_register_id' => $register->id, 'method' => 'transfer', 'financial_account_id' => $bank->id, 'reference' => 'TRX-9'];

        $this->post(route('purchase-orders.advance', $po), $pay + ['amount' => 300])->assertSessionHasErrors('amount'); // أكثر من قيمة الأمر
        $this->post(route('purchase-orders.advance', $po), $pay + ['amount' => 100])->assertRedirect();
        $this->assertEqualsWithDelta(100, $po->advanceBalance(), 0.001);
        $m = \App\Models\CashMovement::where('category', 'supplier_advance')->latest('id')->first();
        $this->assertSame(['out', 100.0, $bank->id], [$m->direction, (float) $m->amount, $m->financial_account_id]);
        $this->assertEqualsWithDelta($balance, (float) $this->supplier->fresh()->balance, 0.001); // الدفعة المقدمة مو على حساب المورد الجاري

        // استلام 4 × 12 + ضريبة = 55.20 كلها من الدفعة المقدمة
        $ia = $po->items->first();
        $this->post(route('purchase-orders.receive', $po), ['lines' => [$ia->id => 4], 'use_advance' => 1])->assertRedirect();
        $p = Purchase::where('purchase_order_id', $po->id)->first();
        $this->assertEqualsWithDelta(55.2, (float) $p->advance_applied, 0.001);
        $this->assertSame('paid', $p->payment_status);
        $this->assertEqualsWithDelta($balance, (float) $this->supplier->fresh()->balance, 0.001);
        $this->assertEqualsWithDelta(44.8, $po->advanceBalance(), 0.001);
        $this->get(route('purchase-orders.show', $po))->assertOk()->assertSee('الدفعة المقدمة للمورد')->assertSee('44.80');

        // استرداد أكثر من المتبقي ممنوع، ثم استرداد 20 نقدًا وتحويل الباقي لرصيد المورد عند الإغلاق
        $this->post(route('purchase-orders.advance', $po), ['action' => 'refund', 'amount' => 50, 'cash_register_id' => $register->id, 'method' => 'cash'])->assertSessionHasErrors('amount');
        $this->post(route('purchase-orders.advance', $po), ['action' => 'refund', 'amount' => 20, 'cash_register_id' => $register->id, 'method' => 'cash'])->assertRedirect();
        $this->post(route('purchase-orders.cancel', $po))->assertRedirect();
        $this->post(route('purchase-orders.advance', $po), ['action' => 'credit'])->assertRedirect();
        $this->assertEqualsWithDelta(0, $po->advanceBalance(), 0.001);
        $this->assertEqualsWithDelta($balance + 24.8, (float) $this->supplier->fresh()->balance, 0.001);
        $this->get(route('parties.show', $this->supplier))->assertOk()->assertSee('تحويل دفعة مقدمة لرصيد المورد');

        // المحاسبة: حساب الدفعات المقدمة للموردين يتصفّر
        app(\App\Accounting\Ledger::class)->rebuild($this->owner->establishment_id);
        $acc = \App\Models\LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', 'supplier_advances')->firstOrFail();
        $lines = \App\Models\JournalLine::where('ledger_account_id', $acc->id)->where('party_id', $this->supplier->id);
        $this->assertEqualsWithDelta(100, (float) (clone $lines)->sum('debit'), 0.001);
        $this->assertEqualsWithDelta(100, (float) $lines->sum('credit'), 0.001);
    }

    /** طلب آخر على الأمر نفسه يُحفظ بينما هذا الطلب ينتظر القفل: الفحص يجري بعد القفل فيرى ما حفظه */
    private function meanwhile(PurchaseOrder $po, callable $other): void
    {
        $done = false;
        PurchaseOrder::retrieved(function (PurchaseOrder $o) use ($po, $other, &$done) {
            if (! $done && $o->id === $po->id) {
                $done = true;
                $other();
            }
        });
    }

    public function test_concurrent_receipt_cannot_receive_the_order_twice(): void
    {
        $po = $this->order();
        [$ia, $ib] = $po->items->all();
        $this->actingAs($this->owner);
        $this->meanwhile($po, function () use ($po, $ia) {
            DB::table('purchase_order_items')->where('id', $ia->id)->update(['received_quantity' => 10]);
            DB::table('purchase_orders')->where('id', $po->id)->update(['status' => 'partial']);
        });
        try {
            app(\App\Services\PurchaseOrderService::class)->receive($po, [$ia->id => 10], [], $this->owner);
            $this->fail('received twice');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('lines', $e->errors());
        }
        $this->assertSame(0, Purchase::where('purchase_order_id', $po->id)->count());
    }

    public function test_concurrent_refund_or_credit_cannot_spend_the_advance_twice(): void
    {
        $po = $this->order();
        $register = \App\Models\CashRegister::whereHas('openSession')->where('branch_id', $this->loc->branch_id)->first();
        $this->actingAs($this->owner)->post(route('purchase-orders.advance', $po), ['action' => 'pay', 'cash_register_id' => $register->id, 'method' => 'cash', 'amount' => 100])->assertRedirect();
        $balance = (float) $this->supplier->fresh()->balance;
        $service = app(\App\Services\PurchaseOrderService::class);
        foreach ([fn () => $service->creditAdvance($po, 100, null, $this->owner), fn () => $service->refundAdvance($po, ['cash_register_id' => $register->id, 'method' => 'cash', 'amount' => 100], $this->owner)] as $call) {
            // الطلب الآخر استرد الدفعة كلها (ويُلغى مع رفض هذا الطلب لأنه داخل معاملته في الاختبار)
            $this->meanwhile($po, fn () => $po->advances()->create(['establishment_id' => $po->establishment_id, 'party_id' => $po->party_id, 'branch_id' => $po->branch_id, 'kind' => 'refunded', 'amount' => 100, 'user_id' => $this->owner->id]));
            try {
                $call();
                $this->fail('advance spent twice');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertArrayHasKey('amount', $e->errors());
            }
        }
        $this->assertEqualsWithDelta(100, $po->advanceBalance(), 0.001);
        $this->assertEqualsWithDelta($balance, (float) $this->supplier->fresh()->balance, 0.001);
    }

    public function test_low_stock_suggestions_index_tabs_and_permissions(): void
    {
        DB::table('stock_levels')->where(['location_id' => $this->loc->id, 'product_id' => $this->a->id])->update(['quantity' => 2, 'reorder_level' => 10]);
        $this->actingAs($this->owner)->get(route('purchase-orders.create', ['low' => $this->loc->id]))->assertOk()->assertSee(trim(json_encode($this->a->name), '"'), false);
        $s = collect(\App\Services\PurchaseOrderService::suggestions($this->loc->id))->firstWhere('product_id', $this->a->id);
        $this->assertEquals(18, $s['quantity']);

        $late = $this->order(['expected_on' => now()->subDays(2)->toDateString()]);
        $this->get(route('purchase-orders.index', ['tab' => 'late']))->assertOk()->assertSee($late->number);
        $this->get(route('purchase-orders.index', ['tab' => 'all']))->assertOk();
        \App\Support\Alerts::forget($this->owner);
        $this->assertContains('po_late', array_column(\App\Support\Alerts::for($this->owner->fresh()), 'key'));

        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->get(route('purchase-orders.index'))->assertForbidden();
    }

    public function test_supplier_performance_report(): void
    {
        DB::table('purchase_orders')->delete();
        $po = $this->order(['order_date' => now()->subDays(6)->toDateString(), 'expected_on' => now()->subDays(3)->toDateString()]);
        [$ia, $ib] = [$po->items[0], $po->items[1]];
        // استلام متأخر يوم (بعد 4 أيام من الأمر) لكامل البند الأول بتكلفة أعلى بريال، والثاني ما وصل
        $this->post(route('purchase-orders.receive', $po), ['lines' => [$ia->id => 10], 'costs' => [$ia->id => 13],
            'purchase_date' => now()->subDays(2)->toDateString()])->assertRedirect();

        $q = ['from' => now()->subDays(10)->toDateString(), 'to' => now()->toDateString(), 'supplier' => $this->supplier->id];
        $rows = $this->get(route('reports.show', ['supplier-performance'] + $q))->assertOk()->assertSee('أداء الموردين')->viewData('rows');
        $r = $rows->first();
        $this->assertSame(1, $r['orders']);
        $this->assertEqualsWithDelta(220, $r['ordered'], 0.01);
        $this->assertEqualsWithDelta(120, $r['received'], 0.01);
        $this->assertEqualsWithDelta(54.5, $r['fill_rate'], 0.1);
        $this->assertSame([0, 1], [$r['on_time'], $r['late']]);
        $this->assertSame('4.0', $r['lead_days']);
        $this->assertEqualsWithDelta(10, $r['price_diff'], 0.01);
        $this->assertEqualsWithDelta(8.3, $r['price_diff_pct'], 0.1);
        $this->assertStringStartsWith('ضعيف', $r['rating']);
        $this->get(route('reports.export', ['supplier-performance', 'csv'] + $q))->assertOk();
        $this->get(route('parties.show', $this->supplier))->assertOk()->assertSee('أداء المورد')->assertSee('54.5%');
    }

    public function test_last_costs_for_supplier_and_cheaper_alternative(): void
    {
        $po = $this->order();
        $this->post(route('purchase-orders.receive', $po), ['lines' => [$po->items[0]->id => 10, $po->items[1]->id => 5], 'costs' => [$po->items[0]->id => 13]])->assertRedirect();
        $other = Party::create(['establishment_id' => $this->supplier->establishment_id, 'name' => 'مورد بديل', 'is_supplier' => true, 'vat_number' => '311111111100003']);
        $po2 = $this->order(['party_id' => $other->id, 'items' => [['product_id' => $this->a->id, 'quantity' => 2, 'unit_cost' => 11.5]]]);
        $this->post(route('purchase-orders.receive', $po2), ['lines' => [$po2->items[0]->id => 2]])->assertRedirect();

        $j = $this->getJson(route('purchase-orders.last-costs', ['supplier' => $this->supplier->id]))->assertOk()->json();
        $this->assertEqualsWithDelta(13, $j[$this->a->id]['cost'], 0.001);
        $this->assertEqualsWithDelta(11.5, $j[$this->a->id]['best']['cost'], 0.001);
        $this->assertSame($other->name, $j[$this->a->id]['best']['supplier']);
        $this->assertEqualsWithDelta(20, $j[$this->b->id]['cost'], 0.001);
        $this->assertNull($j[$this->b->id]['best']);
        // المورد الآخر: هو الأرخص فما فيه بديل
        $j2 = $this->getJson(route('purchase-orders.last-costs', ['supplier' => $other->id]))->json();
        $this->assertNull($j2[$this->a->id]['best']);
        $this->assertNull($j2[$this->b->id]['cost']);
        $this->getJson(route('purchase-orders.last-costs', ['supplier' => 999999]))->assertNotFound();
        $this->get(route('purchase-orders.create'))->assertOk()->assertSee('آخر سعر من المورد نفسه');
    }

    public function test_order_keeps_the_chosen_supplier_branch(): void
    {
        $jed = \App\Models\PartyAddress::create(['party_id' => $this->supplier->id, 'kind' => 'branch', 'label' => 'فرع جدة', 'city' => 'جدة', 'contact_name' => 'سامي', 'phone' => '0500000001']);
        $po = $this->order(['supplier_branch_id' => $jed->id]);
        $this->assertSame($jed->id, $po->supplier_branch_id);
        $this->assertSame('فرع جدة — جدة — سامي — 0500000001', $po->supplier_branch);
        $this->get(route('purchase-orders.show', $po))->assertOk()->assertSee('فرع جدة');

        // فرع لمورد ثاني يتجاهل
        $other = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'name' => 'مورد ثاني', 'code' => 'S-X9', 'is_supplier' => true]);
        $b = \App\Models\PartyAddress::create(['party_id' => $other->id, 'kind' => 'branch', 'label' => 'غريب']);
        $this->assertNull($this->order(['supplier_branch_id' => $b->id])->supplier_branch_id);
    }

    public function test_cancel_send_and_edit_on_a_stale_copy_respect_a_receipt_saved_meanwhile(): void
    {
        $po = $this->order();
        [$ia] = $po->items->all();
        $stale = PurchaseOrder::with('items')->find($po->id);
        // استُلم الأمر كاملًا بعد أن فُتحت صفحته وقبل الضغط (BUG-4339)
        DB::table('purchase_order_items')->where('purchase_order_id', $po->id)->update(['received_quantity' => DB::raw('quantity')]);
        DB::table('purchase_orders')->where('id', $po->id)->update(['status' => 'received']);
        $service = app(\App\Services\PurchaseOrderService::class);
        $this->actingAs($this->owner);
        foreach ([
            fn () => $service->cancel($stale, 'المورد تأخر'),
            fn () => $service->send($stale),
            fn () => $service->save($stale, ['party_id' => $this->supplier->id, 'location_id' => $this->loc->id, 'items' => [['product_id' => $this->a->id, 'quantity' => 1, 'unit_cost' => 12]]], $this->owner),
        ] as $race) {
            try {
                $race();
                $this->fail('تغيّر أمر شراء مستلَم');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertArrayHasKey('order', $e->errors());
            }
        }
        $this->assertSame('received', $po->fresh()->status);
        $this->assertSame(2, $po->items()->count());
        $this->assertEqualsWithDelta(10, (float) $ia->fresh()->received_quantity, 0.001);
    }
}
