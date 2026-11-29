<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Services\Aging;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReceivablesAgingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    private Party $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->client = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'code' => 'C-AGE', 'name' => 'شركة الأعمار', 'address' => ['city' => 'الرياض', 'district' => 'الملز', 'street' => 'شارع الستين', 'building' => '4512', 'postal_code' => '12611'], 
            'vat_number' => '311111111100003', 'phone' => '0551112233', 'is_customer' => true, 'payment_terms_days' => 30]);
    }

    private function creditSale(float $amount): Invoice
    {
        $p = Product::where('type', 'stock')->first();
        $p->update(['price' => $amount]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 50]);
        $res = $this->actingAs($this->cashier)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'party_id' => $this->client->id, 'type' => 'standard',
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'credit', 'amount' => $amount]]])->assertCreated();

        return Invoice::find($res->json('id'));
    }

    private function backdate(Invoice $invoice, int $days): void
    {
        $when = now()->subDays($days);
        $invoice->update(['issued_at' => $when, 'due_date' => $when->copy()->addDays(30)->toDateString()]);
    }

    public function test_credit_sale_gets_due_date_from_customer_terms(): void
    {
        $invoice = $this->creditSale(100);
        $this->assertSame(now(config('app.display_timezone'))->addDays(30)->toDateString(), $invoice->due_date->toDateString());

        // النقدي ما له استحقاق
        $p = Product::where('type', 'stock')->first();
        $cash = $this->actingAs($this->cashier)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'party_id' => $this->client->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 100]]])->assertCreated();
        $this->assertNull(Invoice::find($cash->json('id'))->due_date);

        $row = Aging::parties($this->owner->establishment_id, 'customers', $this->client->id)->first();
        $this->assertEqualsWithDelta(100, $row['buckets']['current'], 0.001);
        $this->assertEqualsWithDelta(0, $row['overdue'], 0.001);
    }

    public function test_balance_is_aged_fifo_and_payments_close_the_oldest_first(): void
    {
        $old = $this->creditSale(100);
        $this->backdate($old, 130);   // متأخر 100 يوم
        $mid = $this->creditSale(200);
        $this->backdate($mid, 75);    // متأخر 45 يوم
        $this->creditSale(300);       // غير مستحق

        $row = Aging::parties($this->owner->establishment_id, 'customers', $this->client->id)->first();
        $this->assertEqualsWithDelta(100, $row['buckets']['over'], 0.001);
        $this->assertEqualsWithDelta(200, $row['buckets']['d60'], 0.001);
        $this->assertEqualsWithDelta(300, $row['buckets']['current'], 0.001);
        $this->assertEqualsWithDelta(300, $row['overdue'], 0.001);
        $this->assertSame(100, $row['max_days']);

        // سند قبض 150 يقفل الأقدم (100) ونص الثانية
        $this->actingAs($this->owner)->post(route('parties.payment', $this->client), ['direction' => 'in', 'cash_register_id' => $this->register->id, 'method' => 'cash', 'amount' => 150])
            ->assertSessionHasNoErrors();
        $row = Aging::parties($this->owner->establishment_id, 'customers', $this->client->id)->first();
        $this->assertEqualsWithDelta(0, $row['buckets']['over'], 0.001);
        $this->assertEqualsWithDelta(150, $row['buckets']['d60'], 0.001);
        $this->assertEqualsWithDelta(450, $row['total'], 0.001);

        // رصيد بدون مستند (افتتاحي) يظهر غير مرتبط
        $this->client->increment('balance', 200); // 650 مقابل 600 مفتوح في الفواتير
        $this->assertEqualsWithDelta(50, Aging::parties($this->owner->establishment_id, 'customers', $this->client->id)->first()['unlinked'], 0.001);
    }

    public function test_report_party_page_and_alert(): void
    {
        $this->backdate($this->creditSale(120), 130);

        $this->actingAs($this->owner)->get(route('reports.show', ['receivables-aging', 'party_type' => 'customers']))->assertOk()->assertSee('شركة الأعمار')->assertSee('أكثر من 90');
        $this->get(route('reports.show', ['receivables-aging', 'party_type' => 'suppliers']))->assertOk();
        $this->get(route('reports.show', ['receivables-aging', 'party_type' => 'customers', 'export' => 'csv']))->assertOk();
        $this->get(route('parties.show', $this->client))->assertOk()->assertSee('أعمار الرصيد')->assertSee('متأخر 100 يوم')->assertSee('تذكير بالسداد');
        $aging = Aging::forParty($this->client->fresh());
        $this->assertStringContainsString('wa.me/966', Aging::reminderUrl($this->client->fresh(), $aging, 'سبيل') ?? '');
        $this->assertNull(Aging::reminderUrl($this->client->fresh(), ['overdue' => 0] + $aging, 'سبيل'));

        Alerts::forget($this->owner);
        $alert = collect(Alerts::for($this->owner))->firstWhere('key', 'receivables_overdue');
        $this->assertNotNull($alert);
        $this->assertSame('bad', $alert['level']);
    }

    public function test_purchase_due_date_from_supplier_terms_or_manual(): void
    {
        $supplier = Party::where('is_supplier', true)->first();
        $supplier->update(['payment_terms_days' => 45]);
        $warehouse = Location::where('branch_id', $this->register->branch_id)->where('type', 'warehouse')->first();
        $product = Product::where('type', 'stock')->first();
        $base = ['party_id' => $supplier->id, 'location_id' => $warehouse->id, 'purchase_date' => '2026-11-01', 'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 50]]];

        $this->actingAs($this->owner)->post(route('purchases.store'), $base)->assertSessionHasNoErrors();
        $this->assertSame('2026-12-16', Purchase::latest('id')->first()->due_date->toDateString());

        $this->post(route('purchases.store'), $base + ['due_date' => '2026-11-20'])->assertSessionHasNoErrors();
        $this->assertSame('2026-11-20', Purchase::latest('id')->first()->due_date->toDateString());

        Purchase::query()->update(['due_date' => now()->subDays(3)->toDateString()]);
        Alerts::forget($this->owner);
        $this->assertNotNull(collect(Alerts::for($this->owner))->firstWhere('key', 'payables_due'));

        // الشروط من نافذة المورد
        $this->put(route('parties.update', $supplier), ['kind' => $supplier->kind, 'name' => $supplier->name, 'vat_number' => $supplier->vat_number, 'is_supplier' => 1, 'is_customer' => 0, 'payment_terms_days' => 60])
            ->assertSessionHasNoErrors();
        $this->assertSame(60, $supplier->fresh()->payment_terms_days);
    }
}
