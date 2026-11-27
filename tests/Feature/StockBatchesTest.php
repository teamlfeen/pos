<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\ReturnService;
use App\Services\StockTransferService;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockBatchesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $supplier;

    private Product $milk;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->supplier = Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->first();
        $this->actingAs($this->owner)->post(route('products.store'), [
            'name' => 'حليب طويل الأجل', 'sku' => 'MILK', 'type' => 'stock', 'unit' => 'علبة', 'price' => 10, 'cost' => 6, 'is_active' => 1, 'track_batches' => 1,
        ])->assertSessionHasNoErrors();
        $this->milk = Product::where('sku', 'MILK')->firstOrFail();
    }

    private function receive(array $lines): void
    {
        app(PurchaseService::class)->create(['party_id' => $this->supplier->id, 'location_id' => $this->register->location_id, 'items' => array_map(fn ($l) => ['product_id' => $this->milk->id, 'unit_cost' => 6] + $l, $lines)], $this->owner);
    }

    private function batch(string $no, ?int $location = null): float
    {
        return (float) StockBatch::where(['product_id' => $this->milk->id, 'batch_no' => $no, 'location_id' => $location ?? $this->register->location_id])->value('quantity');
    }

    private function sell(float $qty)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->milk->id, 'quantity' => $qty]], 'payments' => [['method' => 'cash', 'amount' => $qty * 10]],
        ]);
    }

    public function test_purchase_requires_batch_then_sales_take_earliest_expiry_and_returns_restore_the_same_batch(): void
    {
        $this->assertTrue($this->milk->track_batches);
        $this->expectsValidation(fn () => $this->receive([['quantity' => 5]]), 'items');

        $this->receive([['quantity' => 5, 'batch_no' => 'L-10', 'expires_on' => '2026-12-05'], ['quantity' => 10, 'batch_no' => 'L-60', 'expires_on' => '2027-01-24']]);
        $this->assertEqualsWithDelta(5, $this->batch('L-10'), 0.001);
        $this->assertSame('2026-12-05', StockBatch::where('batch_no', 'L-10')->first()->expires_on->toDateString());

        // البيع: الأقرب انتهاءً أولاً
        $this->sell(7)->assertCreated();
        $this->assertEqualsWithDelta(0, $this->batch('L-10'), 0.001);
        $this->assertEqualsWithDelta(8, $this->batch('L-60'), 0.001);

        // المرتجع يرجع لنفس الدفعة (الأقرب أولاً بحد ما أُخذ منها)
        $inv = Invoice::where('kind', 'sale')->latest('id')->first();
        app(ReturnService::class)->create($inv, $this->register, ['items' => [['invoice_item_id' => $inv->items->first()->id, 'quantity' => 2]], 'refund' => ['method' => 'cash']], $this->owner);
        $this->assertEqualsWithDelta(2, $this->batch('L-10'), 0.001);

        // التحويل: يخرج FEFO ويستلم بنفس الدفعات وتواريخها في الموقع الآخر
        $to = Location::where('branch_id', $this->register->branch_id)->where('id', '!=', $this->register->location_id)->first()
            ?? Location::where('id', '!=', $this->register->location_id)->first();
        $t = app(StockTransferService::class)->transfer(['from_location_id' => $this->register->location_id, 'to_location_id' => $to->id, 'items' => [['product_id' => $this->milk->id, 'quantity' => 4]]], $this->owner);
        $this->assertEqualsWithDelta(0, $this->batch('L-10'), 0.001);
        $this->assertEqualsWithDelta(6, $this->batch('L-60'), 0.001);
        app(StockTransferService::class)->receive($t->fresh(), [], null, $this->owner);
        $this->assertEqualsWithDelta(2, $this->batch('L-10', $to->id), 0.001);
        $this->assertEqualsWithDelta(2, $this->batch('L-60', $to->id), 0.001);
        $this->assertSame('2026-12-05', StockBatch::where(['batch_no' => 'L-10', 'location_id' => $to->id])->first()->expires_on->toDateString());

        // الشاشة والتنبيه (L-10 تنتهي خلال 30 يوم)
        Alerts::forget($this->owner);
        $this->assertContains('batches_soon', array_column(Alerts::for($this->owner), 'key'));
        $this->actingAs($this->owner)->get(route('batches.index', ['state' => 'soon']))->assertOk()->assertSee('L-10')->assertDontSee('L-60');
        $this->actingAs($this->owner)->get(route('batches.index', ['state' => 'all']))->assertOk()->assertSee('L-60');
    }

    public function test_expired_batch_cannot_be_sold_and_is_disposed_as_inventory_loss(): void
    {
        $this->receive([['quantity' => 3, 'batch_no' => 'OLD', 'expires_on' => '2026-11-20']]);
        $this->sell(1)->assertStatus(422)->assertJsonFragment(['items' => ['«حليب طويل الأجل»: الكمية المتبقية منتهية الصلاحية (الدفعة OLD انتهت 2026-11-20) — أتلفها من شاشة الدفعات.']]);

        Alerts::forget($this->owner);
        $this->assertContains('batches_expired', array_column(Alerts::for($this->owner), 'key'));
        $b = StockBatch::where('batch_no', 'OLD')->first();
        $this->actingAs($this->owner)->get(route('batches.index', ['state' => 'expired']))->assertOk()->assertSee('OLD')->assertSee('منتهية منذ 5 يوم');
        $this->actingAs($this->owner)->put(route('batches.dispose', $b), ['quantity' => 3])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(0, (float) $b->fresh()->quantity, 0.001);
        $this->assertEqualsWithDelta(0, (float) DB::table('stock_levels')->where(['product_id' => $this->milk->id, 'location_id' => $this->register->location_id])->value('quantity'), 0.001);
        // (القيد الحي يتسجل بعد الـcommit — داخل معاملة الاختبار نتحقق بإعادة الترحيل)
        $this->artisan('accounting:rebuild')->assertSuccessful();
        $this->assertTrue(DB::table('journal_entries')->where('source_type', 'stock_batch')->exists(), 'الإتلاف يُقيَّد خسارة مخزون');

        // الصنف بدون دفعات (رصيد قبل التفعيل) يبيع عادي من الكمية بدون دفعة
        $this->actingAs($this->owner)->put(route('products.adjust', $this->milk), ['location_id' => $this->register->location_id, 'counted' => 4])->assertSessionHasNoErrors();
        $this->sell(2)->assertCreated();
    }

    private function expectsValidation(\Closure $fn, string $key): void
    {
        try {
            $fn();
            $this->fail('expected validation error');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }
}
