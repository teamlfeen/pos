<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** تصدير أوامر الشراء وعروض الأسعار إلى Excel/CSV: القائمة بالتصفية نفسها، وأسطر المستند الواحد */
class DocumentExportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = \App\Models\CashRegister::whereHas('openSession')->first();
        $products = \App\Models\Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->whereNull('parent_id')
            ->where('has_variants', false)->where('track_batches', false)->where('track_serials', false)->take(2)->get();
        $supplier = \App\Models\Party::where('establishment_id', $this->owner->establishment_id)->where('is_supplier', true)->first();
        $customer = \App\Models\Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->first();
        $items = $products->map(fn ($p) => ['product_id' => $p->id, 'quantity' => 3, 'unit_cost' => 10])->all();
        $this->actingAs($this->owner)->post(route('purchase-orders.store'), ['party_id' => $supplier->id, 'location_id' => $register->location_id, 'then' => 'send', 'items' => $items])->assertRedirect();
        $this->post(route('quotations.store'), ['branch_id' => $register->branch_id, 'location_id' => $register->location_id, 'party_id' => $customer->id,
            'valid_until' => now()->addDays(7)->toDateString(), 'items' => $products->map(fn ($p) => ['product_id' => $p->id, 'quantity' => 2])->all()])->assertSessionHasNoErrors();
    }

    private function csv(string $url): array
    {
        $res = $this->actingAs($this->owner)->get($url)->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));

        return array_map('str_getcsv', array_filter(explode("\n", ltrim($res->streamedContent(), "\xEF\xBB\xBF"))));
    }

    public function test_purchase_orders_list_and_document_export(): void
    {
        $po = PurchaseOrder::with('items', 'supplier')->where('establishment_id', $this->owner->establishment_id)->latest('id')->first();
        $rows = $this->csv(route('purchase-orders.index', ['tab' => 'all', 'export' => 'csv']));
        $this->assertSame('الرقم', $rows[0][0]);
        $this->assertContains($po->number, array_column($rows, 0));
        $this->assertCount(PurchaseOrder::where('establishment_id', $this->owner->establishment_id)->count() + 1, $rows);
        // التصفية بالبحث تنطبق على التصدير
        $this->assertCount(2, $this->csv(route('purchase-orders.index', ['tab' => 'all', 'q' => $po->number, 'export' => 'csv'])));

        $lines = $this->csv(route('purchase-orders.show', [$po, 'export' => 'csv']));
        $this->assertSame(['#', 'الصنف'], array_slice($lines[0], 0, 2));
        $this->assertCount($po->items->count() + 1, $lines);
        $this->assertSame($po->items->first()->name, $lines[1][1]);

        $this->get(route('purchase-orders.show', [$po, 'export' => 'xlsx']))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get(route('purchase-orders.index'))->assertSee('تصدير Excel');
    }

    public function test_quotations_list_and_document_export(): void
    {
        $q = Quotation::with('items')->where('establishment_id', $this->owner->establishment_id)->has('items')->latest('id')->first();
        $rows = $this->csv(route('quotations.index', ['tab' => 'all', 'export' => 'csv']));
        $this->assertSame('رقم العرض', $rows[0][0]);
        $this->assertContains($q->number, array_column($rows, 0));

        $lines = $this->csv(route('quotations.show', [$q, 'export' => 'csv']));
        $this->assertCount($q->items->count() + 1, $lines);
        $this->assertEqualsWithDelta((float) $q->items->first()->line_total, (float) $lines[1][10], 0.001);
        $this->get(route('quotations.show', $q))->assertSee('export=xlsx', false);
    }
}
