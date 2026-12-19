<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PosReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $product;

    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        $this->product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->first();
        $this->product->update(['price' => 50]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 20]);
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 3]],
            'payments' => [['method' => 'cash', 'amount' => 150]],
        ])->assertCreated()->json('id');
        $this->invoice = Invoice::findOrFail($id);
    }

    private function stock(int $locationId): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $locationId, 'product_id' => $this->product->id])->value('quantity');
    }

    public function test_lookup_by_number_barcode_link_or_last_digits(): void
    {
        $n = $this->invoice->number;
        foreach ([$n, strtolower($n), " {$n} ", route('invoices.public', $this->invoice->public_token), preg_replace('/^.*-0*/', '', $n)] as $q) {
            $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $q]))->assertOk()
                ->assertJsonPath('number', $n)->assertJsonPath('items.0.available', 3)->assertJsonPath('items.0.unit_refund', 50);
        }
        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => 'INV-NOPE-1']))->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_cash_return_puts_stock_back_and_reduces_what_is_left(): void
    {
        $before = $this->stock($this->register->location_id);
        $res = $this->actingAs($this->owner)->postJson(route('pos.returns.store'), [
            'cash_register_id' => $this->register->id, 'invoice_id' => $this->invoice->id,
            'items' => [['invoice_item_id' => $this->invoice->items->first()->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'], 'reason' => 'عيب مصنعي',
        ])->assertCreated()->assertJsonPath('exchange', false)->assertJsonPath('credit', null);

        $note = Invoice::findOrFail($res->json('id'));
        $this->assertSame('credit_note', $note->kind);
        $this->assertSame('عيب مصنعي', $note->notes);
        $this->assertEqualsWithDelta(50, (float) $note->total, 0.001);
        $this->assertEqualsWithDelta($before + 1, $this->stock($this->register->location_id), 0.001);

        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $this->invoice->number]))->assertOk()
            ->assertJsonPath('items.0.available', 2)->assertJsonPath('returns.0.number', $note->number);
        // ما يرجع أكثر من المتبقي
        $this->actingAs($this->owner)->postJson(route('pos.returns.store'), [
            'cash_register_id' => $this->register->id, 'invoice_id' => $this->invoice->id,
            'items' => [['invoice_item_id' => $this->invoice->items->first()->id, 'quantity' => 3]], 'refund' => ['method' => 'cash'],
        ])->assertUnprocessable();
        // المرتجع نفسه ما يتسترجع
        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $note->number]))->assertUnprocessable();
    }

    public function test_returning_a_line_in_parts_refunds_its_whole_total_and_vat(): void
    {
        // سطر 3 × 50 بخصم 50 = 100 ﷼: إرجاعه وحدة وحدة يرد 100 وضريبتها كاملة، لا 3 × 33.33
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 3, 'discount' => 50]],
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertCreated()->json('id');
        $invoice = Invoice::with('items')->findOrFail($id);
        $notes = collect(range(1, 3))->map(fn () => Invoice::findOrFail($this->actingAs($this->owner)->postJson(route('pos.returns.store'), [
            'cash_register_id' => $this->register->id, 'invoice_id' => $id,
            'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'],
        ])->assertCreated()->json('id')));

        $this->assertEqualsWithDelta(100, $notes->sum('total'), 0.001);
        $this->assertEqualsWithDelta((float) $invoice->vat, $notes->sum('vat'), 0.001);
        $this->assertEqualsWithDelta(50, $notes->sum('discount'), 0.001);
        $this->assertEqualsWithDelta(100, $notes->sum(fn ($n) => $n->payments->sum('amount')), 0.001);
        // نافذة المرتجع تعرض الرد بالحساب نفسه: قيمة السطر وما رُدّ منها
        $this->actingAs($this->owner)->getJson(route('pos.returns.lookup', ['q' => $invoice->number]))->assertOk()
            ->assertJsonPath('items.0.line_total', 100)->assertJsonPath('items.0.refunded', 100)->assertJsonPath('items.0.available', 0);
    }

    public function test_exchange_turns_refund_into_credit_used_on_the_next_sale(): void
    {
        $res = $this->actingAs($this->owner)->postJson(route('pos.returns.store'), [
            'cash_register_id' => $this->register->id, 'invoice_id' => $this->invoice->id,
            'items' => [['invoice_item_id' => $this->invoice->items->first()->id, 'quantity' => 2]], 'refund' => ['method' => 'exchange'],
        ])->assertCreated()->assertJsonPath('exchange', true)->assertJsonPath('credit.balance', 100);
        $code = $res->json('credit.code');
        $card = GiftCard::where('code', $code)->firstOrFail();
        $this->assertSame('credit', $card->type);

        // البديل أغلى: القسيمة 100 + نقد 50
        $other = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->whereKeyNot($this->product->id)->first();
        $other->update(['price' => 150]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $other->id])->update(['quantity' => 5]);
        $sale = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $other->id, 'quantity' => 1]],
            'payments' => [['method' => 'gift_card', 'amount' => 100, 'gift_card' => $code, 'gift_card_pin' => $res->json('credit.pin')], ['method' => 'cash', 'amount' => 50]],
        ])->assertCreated();
        $this->assertEqualsWithDelta(150, $sale->json('total'), 0.001);
        $this->assertEqualsWithDelta(0, (float) $card->fresh()->balance, 0.001);
    }

    public function test_return_at_another_branch_restocks_that_register_location(): void
    {
        $there = CashRegister::where('branch_id', '!=', $this->invoice->branch_id)->firstOrFail();
        if (! $there->openSession) {
            $this->actingAs($this->owner)->post(route('sessions.open', $there), ['opening_cash' => 0]);
        }
        $before = $this->stock($there->location_id);
        $res = $this->actingAs($this->owner)->postJson(route('pos.returns.store'), [
            'cash_register_id' => $there->id, 'invoice_id' => $this->invoice->id,
            'items' => [['invoice_item_id' => $this->invoice->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'],
        ])->assertCreated();
        $this->assertSame($there->branch_id, Invoice::find($res->json('id'))->branch_id);
        $this->assertEqualsWithDelta($before + 1, $this->stock($there->location_id), 0.001);
    }

    public function test_pos_has_return_dialog_for_users_with_return_permission(): void
    {
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('id="retDlg"', false)->assertSee('مرتجع / استبدال')->assertSee('عيب مصنعي');
    }
}
