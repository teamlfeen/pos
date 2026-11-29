<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Product;
use App\Models\ReleaseSlip;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** ورقة الفسح: سطر يُصرف من مستودع أو فرع آخر، يُخصم من هناك ويُطبع له ورقة استلام */
class ReleaseSlipTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Location $warehouse;

    private Product $product;

    private Product $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereHas('branch', fn ($b) => $b->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        $this->warehouse = Location::create(['branch_id' => $this->register->branch_id, 'code' => 'WHX', 'name' => 'المستودع الرئيسي', 'type' => 'warehouse', 'is_sellable' => false, 'is_active' => true]);
        [$this->product, $this->other] = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')
            ->whereNull('parent_id')->where('has_variants', false)->where('track_serials', false)->where('is_active', true)->doesntHave('components')->orderBy('id')->take(2)->get()->all();

        foreach ([$this->product, $this->other] as $p) {
            DB::table('stock_levels')->where('product_id', $p->id)->delete();
            DB::table('stock_levels')->insert([
                ['location_id' => $this->register->location_id, 'product_id' => $p->id, 'quantity' => 10, 'reorder_level' => 0],
                ['location_id' => $this->warehouse->id, 'product_id' => $p->id, 'quantity' => 20, 'reorder_level' => 0],
            ]);
        }
    }

    private function level(Location|int $location, Product $p): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $location instanceof Location ? $location->id : $location, 'product_id' => $p->id])->value('quantity');
    }

    private function sell(array $items)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 100000]],
        ]);
    }

    public function test_line_from_warehouse_is_deducted_there_and_gets_a_release_slip(): void
    {
        $res = $this->sell([
            ['product_id' => $this->product->id, 'quantity' => 3, 'location_id' => $this->warehouse->id],
            ['product_id' => $this->other->id, 'quantity' => 2],
        ])->assertCreated();

        $this->assertEquals(17, $this->level($this->warehouse, $this->product));
        $this->assertEquals(10, $this->level($this->register->location_id, $this->product));
        $this->assertEquals(8, $this->level($this->register->location_id, $this->other));

        $invoice = Invoice::findOrFail($res->json('id') ?? Invoice::latest('id')->value('id'));
        $this->assertSame($this->warehouse->id, $invoice->items->firstWhere('product_id', $this->product->id)->location_id);
        $this->assertNull($invoice->items->firstWhere('product_id', $this->other->id)->location_id);

        $slips = $res->json('release_slips');
        $this->assertCount(1, $slips);
        $this->assertSame($this->warehouse->id, $slips[0]['location_id']);
        $this->assertSame(1, $slips[0]['lines']);
    }

    public function test_sale_from_register_location_only_has_no_slip(): void
    {
        $res = $this->sell([['product_id' => $this->product->id, 'quantity' => 1, 'location_id' => $this->register->location_id]])->assertCreated();

        $this->assertSame([], $res->json('release_slips'));
        $this->assertNull(Invoice::latest('id')->first()->items->first()->location_id);
    }

    public function test_warehouse_stock_is_checked_and_foreign_location_rejected(): void
    {
        $this->sell([['product_id' => $this->product->id, 'quantity' => 25, 'location_id' => $this->warehouse->id]])->assertStatus(422);
        $this->assertEquals(20, $this->level($this->warehouse, $this->product));

        $est = Establishment::first()->replicate();
        $est->save();
        $branch = $this->register->branch->replicate(['code']);
        $branch->forceFill(['establishment_id' => $est->id, 'code' => 'ZZ'.$est->id])->save();
        $foreign = Location::create(['branch_id' => $branch->id, 'code' => 'FX', 'name' => 'خارجي', 'type' => 'warehouse', 'is_active' => true]);
        $this->sell([['product_id' => $this->product->id, 'quantity' => 1, 'location_id' => $foreign->id]])
            ->assertStatus(422)->assertJsonValidationErrors('items');

        $this->warehouse->update(['is_active' => false]);
        $this->sell([['product_id' => $this->product->id, 'quantity' => 1, 'location_id' => $this->warehouse->id]])->assertStatus(422);
    }

    public function test_print_a4_and_thermal_records_number_and_marks_reprints(): void
    {
        $this->sell([
            ['product_id' => $this->product->id, 'quantity' => 3, 'location_id' => $this->warehouse->id],
            ['product_id' => $this->other->id, 'quantity' => 2],
        ])->assertCreated();
        $invoice = Invoice::latest('id')->first();
        $url = route('invoices.release-slip', [$invoice, 'location' => $this->warehouse->id]);

        $this->actingAs($this->owner)->get($url.'&format=a4')->assertOk()
            ->assertSee('ورقة فسح بضاعة')->assertSee($invoice->number)->assertSee('المستودع الرئيسي')
            ->assertSee($this->product->name)->assertDontSee($this->other->name)
            ->assertSee('أمين المستودع')->assertDontSee('نسخة مكررة');

        $slip = ReleaseSlip::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame(1, $slip->prints);
        $this->assertStringStartsWith('RS-', $slip->number);

        // فتحها مرة ثانية خلال دقيقتين (معاينة ثم طباعة) ما تُحسب نسخة
        $this->actingAs($this->owner)->get($url.'&format=thermal&width=58')->assertOk()->assertSee($slip->number)->assertDontSee('نسخة مكررة');
        $this->assertSame(1, $slip->fresh()->prints);

        $this->travel(5)->minutes();
        $this->actingAs($this->owner)->get($url.'&format=thermal')->assertOk()->assertSee('نسخة مكررة (2)');
        $this->assertSame($slip->number, $slip->fresh()->number);

        // الفاتورة تعرض الورقة ومكان الصرف
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()
            ->assertSee('مجمّعة حسب مكان صرفها')->assertSee('تُسلَّم من نقطة البيع')->assertSee($slip->number)->assertSee('بانتظار التسليم');
    }

    public function test_release_group_is_delivered_and_only_approvers_undo_it(): void
    {
        $this->sell([
            ['product_id' => $this->product->id, 'quantity' => 3, 'location_id' => $this->warehouse->id],
            ['product_id' => $this->other->id, 'quantity' => 2],
        ])->assertCreated();
        $invoice = Invoice::latest('id')->first();
        $url = route('invoices.release-deliver', $invoice);

        // التسليم بلا طباعة سابقة ينشئ الورقة برقمها دون أن يُحسب طباعة
        $this->actingAs($this->owner)->post($url, ['location' => $this->warehouse->id, 'delivered' => 1, 'received_by' => 'سالم'])->assertRedirect();
        $slip = ReleaseSlip::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertNotNull($slip->delivered_at);
        $this->assertSame($this->owner->id, $slip->delivered_by);
        $this->assertSame('سالم', $slip->received_by);
        $this->assertSame(0, $slip->prints);
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()
            ->assertSee('سُلّمت كل الأصناف')->assertSee('استلمه سالم')->assertSee('إلغاء التسليم');

        // مكان بلا أصناف للفسح (موقع الصندوق) مرفوض
        $this->actingAs($this->owner)->post($url, ['location' => $this->register->location_id, 'delivered' => 1])->assertNotFound();

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->post($url, ['location' => $this->warehouse->id, 'delivered' => 0])->assertForbidden();

        $this->actingAs($this->owner)->post($url, ['location' => $this->warehouse->id, 'delivered' => 0])->assertRedirect();
        $this->assertNull($slip->fresh()->delivered_at);
        $this->assertNull($slip->fresh()->received_by);
    }

    public function test_accounting_copy_is_off_by_default_and_lists_release_orders_when_enabled(): void
    {
        $this->assertNull($this->sell([['product_id' => $this->product->id, 'quantity' => 1, 'location_id' => $this->warehouse->id]])->assertCreated()->json('accounting_url'));

        $this->actingAs($this->owner)->put(route('manage.invoice-settings'), ['position' => 'front', 'thermal' => 1, 'accounting_copy' => 1])->assertRedirect();
        $this->assertTrue($this->owner->establishment->fresh()->settings['invoice']['accounting_copy']);

        $res = $this->sell([
            ['product_id' => $this->product->id, 'quantity' => 3, 'location_id' => $this->warehouse->id],
            ['product_id' => $this->other->id, 'quantity' => 2],
        ])->assertCreated();
        $invoice = Invoice::latest('id')->first();
        $this->assertNotNull($res->json('accounting_url'));
        $this->actingAs($this->owner)->post(route('invoices.release-deliver', $invoice), ['location' => $this->warehouse->id, 'delivered' => 1, 'received_by' => 'سالم']);

        foreach (['thermal', 'a4'] as $format) {
            $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'copy' => 'accounting', 'format' => $format]))->assertOk()
                ->assertSee('نسخة المحاسبة')->assertSee('أوامر الفسح')->assertSee('المستودع الرئيسي')->assertSee($this->product->name);
        }
        // الطباعة العادية بلا العلامة، ونسخة المحاسبة لا تُحسب طباعة لورقة الفسح
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'thermal']))->assertOk()->assertDontSee('نسخة المحاسبة');
        $this->assertSame(0, ReleaseSlip::where('invoice_id', $invoice->id)->value('prints'));
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('copy=accounting', false);
    }

    public function test_invoice_without_release_lines_has_no_slip_page(): void
    {
        $this->sell([['product_id' => $this->product->id, 'quantity' => 1]])->assertCreated();
        $invoice = Invoice::latest('id')->first();

        $this->actingAs($this->owner)->get(route('invoices.release-slip', $invoice))->assertNotFound();
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertDontSee('أوراق الفسح');
    }

    public function test_return_goes_back_to_release_location_and_slip_shows_remaining(): void
    {
        $this->sell([['product_id' => $this->product->id, 'quantity' => 3, 'location_id' => $this->warehouse->id]])->assertCreated();
        $invoice = Invoice::latest('id')->first();
        $item = $invoice->items->first();

        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]],
            'refund' => ['method' => 'cash'], 'reason' => 'لم يستلمها',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals(18, $this->level($this->warehouse, $this->product));
        $this->assertEquals(10, $this->level($this->register->location_id, $this->product));
        $note = Invoice::where('kind', 'credit_note')->latest('id')->first();
        $this->assertSame($this->warehouse->id, $note->items->first()->location_id);

        // الورقة بالباقي (2)، وبعد إرجاع الكل ما تبقى ورقة
        $this->actingAs($this->owner)->get(route('invoices.release-slip', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('بعد مرتجع 1');
        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 2]],
            'refund' => ['method' => 'cash'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get(route('invoices.release-slip', $invoice))->assertNotFound();
    }

    public function test_sale_from_warehouse_register_prints_slip_for_all_lines(): void
    {
        $this->register->location->update(['type' => 'warehouse']);
        $res = $this->sell([['product_id' => $this->product->id, 'quantity' => 1]])->assertCreated();

        $this->assertCount(1, $res->json('release_slips'));
        $this->assertSame($this->register->location_id, $res->json('release_slips.0.location_id'));
    }

    public function test_pos_has_release_location_picker(): void
    {
        $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('id="locDlg"', false)->assertSee('const REG_LOC = '.$this->register->location_id, false)
            ->assertSee('location_id: l.loc?.id || null', false)->assertSee('id="dRel"', false);
    }

    public function test_other_establishment_cannot_print(): void
    {
        $this->sell([['product_id' => $this->product->id, 'quantity' => 1, 'location_id' => $this->warehouse->id]])->assertCreated();
        $invoice = Invoice::latest('id')->first();
        $est = Establishment::first()->replicate();
        $est->save();
        $stranger = User::factory()->create(['establishment_id' => $est->id, 'role' => 'owner']);

        $this->actingAs($stranger)->get(route('invoices.release-slip', $invoice))->assertNotFound();
    }
}
