<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** إقفال أمر البيع في نقطة البيع: بكل بنوده أو ببعضها، والفاتورة تتبع الأمر */
class PosSalesOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $customer;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession', 'branch')->whereHas('branch', fn ($b) => $b->where('establishment_id', $this->owner->establishment_id))->whereHas('openSession')->first();
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'عميل الأمر', 'phone' => '0551234567', 'is_customer' => true]);
        [$this->a, $this->b] = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('is_active', true)
            ->where('track_serials', false)->whereDoesntHave('units')->whereDoesntHave('modifierGroups')->where('price', '>', 0)->orderBy('id')->take(2)->get()->all();
        foreach ([$this->a, $this->b] as $p) {
            DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $p->id], ['quantity' => 20]);
        }
        DB::table('promotions')->delete();
    }

    private function order(): Quotation
    {
        $this->actingAs($this->owner)->post(route('quotations.store'), [
            'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id, 'party_id' => $this->customer->id, 'valid_until' => '2026-12-05',
            'items' => [['product_id' => $this->a->id, 'quantity' => 4], ['product_id' => $this->b->id, 'quantity' => 2]],
        ])->assertSessionHasNoErrors();
        $q = Quotation::where('establishment_id', $this->owner->establishment_id)->latest('id')->firstOrFail();
        $this->post(route('quotations.confirm', $q))->assertSessionHasNoErrors();

        return $q->fresh('items');
    }

    private function close(Quotation $q, array $items)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.orders.invoice', $q), [
            'cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 999999]],
        ]);
    }

    public function test_pos_lists_open_orders_of_the_register_branch_and_opens_one_from_the_order_page(): void
    {
        $q = $this->order();
        $res = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk();
        $orders = $res->viewData('salesOrders');
        $o = $orders->firstWhere('key', 'q'.$q->id);
        $this->assertNotNull($o);
        $this->assertCount(2, $o['items']);
        $this->assertSame($q->order_number, $o['number']);

        $this->get(route('quotations.show', $q))->assertSee(route('pos', ['order' => $q->id]), false);
        $this->get(route('pos', ['order' => $q->id]))->assertRedirect(route('pos', ['register' => $this->register->id, 'order' => $q->id]));
        $this->get(route('pos', ['register' => $this->register->id, 'order' => $q->id]))->assertViewHas('autoOrder', $q->id);
        $this->getJson(route('pos.ping', ['register' => $this->register->id]))->assertJsonPath('orders.0.number', $q->order_number);
    }

    public function test_closing_with_all_items_invoices_the_order_at_its_locked_prices(): void
    {
        $q = $this->order();
        $this->a->update(['price' => (float) $this->a->price + 50]); // تغيّر السعر بعد الأمر لا يؤثر
        $res = $this->close($q, [
            ['qid' => $q->items[0]->id, 'product_id' => $this->a->id, 'quantity' => 4],
            ['qid' => $q->items[1]->id, 'product_id' => $this->b->id, 'quantity' => 2],
        ])->assertCreated()->assertJsonPath('order.open', false);

        $inv = Invoice::findOrFail($res->json('id'));
        $this->assertSame($q->id, $inv->quotation_id);
        $this->assertEqualsWithDelta((float) $q->total, (float) $inv->total, 0.01);
        $this->assertSame('invoiced', $q->fresh()->status);
        $this->get(route('invoices.show', $inv))->assertSee($q->order_number);
        $this->get(route('invoices.print', [$inv, 'format' => 'thermal']))->assertSee($q->order_number);
        $this->get(route('quotations.show', $q))->assertSee($inv->number);
    }

    public function test_closing_one_item_keeps_the_rest_open_and_listed(): void
    {
        $q = $this->order();
        $this->close($q, [['qid' => $q->items[1]->id, 'product_id' => $this->b->id, 'quantity' => 2]])->assertCreated()->assertJsonPath('order.open', true);
        $this->close($q, [['product_id' => $this->a->id, 'quantity' => 1]])->assertCreated(); // بلا qid: يُطابق بالصنف

        $q->refresh();
        $this->assertSame('ordered', $q->status);
        $this->assertEqualsWithDelta(1, (float) $q->items[0]->delivered_quantity, 0.001);
        $this->assertEqualsWithDelta(2, (float) $q->items[1]->delivered_quantity, 0.001);
        $this->assertCount(2, $q->invoices);
        $o = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->viewData('salesOrders')->firstWhere('key', 'q'.$q->id);
        $this->assertCount(1, $o['items']);
        $this->assertEqualsWithDelta(3, $o['items'][0]['quantity'], 0.001);
        $this->assertTrue($o['partial']);
    }

    public function test_items_outside_the_order_or_above_the_remaining_are_rejected(): void
    {
        $q = $this->order();
        $other = Product::where('establishment_id', $this->owner->establishment_id)->whereNotIn('id', [$this->a->id, $this->b->id])->where('is_active', true)->firstOrFail();
        $this->close($q, [['product_id' => $other->id, 'quantity' => 1]])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->close($q, [['product_id' => $this->a->id, 'quantity' => 5]])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->assertSame(0, Invoice::where('quotation_id', $q->id)->count());

        $this->post(route('quotations.cancel', $q));
        $this->close($q, [['product_id' => $this->a->id, 'quantity' => 1]])->assertStatus(422)->assertJsonValidationErrors('quotation');
    }

    public function test_cancel_racing_the_invoice_does_not_mark_an_invoiced_order_cancelled(): void
    {
        $q = $this->order();
        // الفوترة في طلب آخر تنتهي بينما الإلغاء ينتظر قفل الأمر: الإلغاء يقرأ الأمر بعدها فيرفض
        $done = false;
        DB::beforeExecuting(function (string $sql) use ($q, &$done) {
            if (! $done && str_starts_with(strtolower($sql), 'select') && str_contains($sql, 'quotations')) {
                $done = true;
                DB::table('quotations')->where('id', $q->id)->update(['status' => 'invoiced']);
            }
        });
        try {
            app(\App\Services\QuotationService::class)->cancel($q, 'race');
            $this->fail('cancelled an invoiced order');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('quotation', $e->errors());
        }
        $this->assertTrue($done);
    }
}
