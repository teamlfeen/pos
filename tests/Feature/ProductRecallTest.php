<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductRecall;
use App\Models\User;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ProductRecallTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
        DB::table('stock_levels')->where('location_id', $this->register->location_id)->update(['quantity' => 50]);
    }

    private function sell(Product $p, float $qty = 1, ?int $party = null): TestResponse
    {
        return $this->actingAs($this->cashier)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $party,
            'items' => [['product_id' => $p->id, 'quantity' => $qty]], 'payments' => [['method' => 'cash', 'amount' => 99999]],
        ]);
    }

    public function test_recall_lists_buyers_blocks_sales_and_tracks_contacts(): void
    {
        $p = Product::where('type', 'stock')->whereNull('parent_id')->where('track_batches', false)->where('track_serials', false)->where('has_variants', false)->whereDoesntHave('units')->first();
        $customer = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->whereNotNull('phone')->first();
        $this->sell($p, 2, $customer->id)->assertCreated();
        $this->sell($p, 1)->assertCreated();
        $before = ProductRecall::count();

        $this->actingAs($this->owner)->post(route('recalls.store'), [
            'product_id' => $p->id, 'reason' => 'defect', 'action' => 'replace', 'block_sales' => 1, 'sold_from' => now()->subDay()->toDateString(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $recall = ProductRecall::latest('id')->first();
        $this->assertSame($before + 1, ProductRecall::count());
        $this->assertSame(2, $recall->contacts()->count());
        $this->assertEqualsWithDelta(3, (float) $recall->contacts()->sum('quantity'), 0.001);

        // البيع موقوف
        $this->sell($p)->assertStatus(422)->assertJsonFragment(['items' => ["«{$p->name}» عليه استدعاء مفتوح ({$recall->number}) — البيع موقوف حتى يُغلق الاستدعاء."]]);

        // صفحة الاستدعاء: رابط واتساب برسالة فيها اسم الصنف، وتحديث الحالة
        $contact = $recall->contacts()->where('party_id', $customer->id)->first();
        $this->actingAs($this->owner)->get(route('recalls.show', $recall))->assertOk()->assertSee('https://wa.me/', false)->assertSee($p->name);
        $this->put(route('recalls.contact', [$recall, $contact]), ['status' => 'resolved', 'note' => 'استبدلناها'])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $contact->fresh()->status);
        $this->assertNotNull($contact->fresh()->contacted_at);
        $this->get(route('recalls.index'))->assertOk()->assertSee($recall->number);
        $this->assertContains('recall_pending', collect(Alerts::for($this->owner))->pluck('key')->all());

        // الإغلاق يرجّع البيع
        $this->post(route('recalls.toggle', $recall))->assertSessionHasNoErrors();
        $this->assertSame('closed', $recall->fresh()->status);
        $this->sell($p)->assertCreated();
    }

    public function test_batch_scope_only_matches_sales_from_that_batch(): void
    {
        $dates = Product::where('track_batches', true)->first();
        $this->sell($dates, 1)->assertCreated();
        $invoice = Invoice::latest('id')->first();
        $soldBatch = DB::table('stock_movements as m')->join('stock_batch_moves as bm', 'bm.stock_movement_id', '=', 'm.id')->join('stock_batches as b', 'b.id', '=', 'bm.stock_batch_id')
            ->where('m.source_type', 'invoice')->where('m.source_id', $invoice->id)->value('b.batch_no');
        $this->assertNotNull($soldBatch);

        $this->actingAs($this->owner)->post(route('recalls.store'), ['product_id' => $dates->id, 'reason' => 'quality', 'action' => 'refund', 'batches' => 'NO-SUCH-BATCH', 'block_sales' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, ProductRecall::latest('id')->first()->contacts()->count());

        $this->post(route('recalls.store'), ['product_id' => $dates->id, 'reason' => 'quality', 'action' => 'refund', 'batches' => $soldBatch.', X', 'block_sales' => 0])->assertSessionHasNoErrors();
        $recall = ProductRecall::latest('id')->first();
        $this->assertSame([$soldBatch, 'X'], $recall->batches);
        $this->assertTrue($recall->contacts()->where('invoice_id', $invoice->id)->exists());
        $this->assertSame($soldBatch, $recall->contacts()->where('invoice_id', $invoice->id)->value('batch_no'));
        // بدون إيقاف البيع
        $this->sell($dates, 1)->assertCreated();
    }

    public function test_cashier_can_follow_up_but_not_create(): void
    {
        $p = Product::where('type', 'stock')->whereNull('parent_id')->first();
        $this->actingAs($this->cashier)->post(route('recalls.store'), ['product_id' => $p->id, 'reason' => 'defect', 'action' => 'replace'])->assertForbidden();
        $this->get(route('recalls.index'))->assertOk()->assertDontSee('dlg-recall', false);
    }
}
