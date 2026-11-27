<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_every_report_renders_and_exports(): void
    {
        $this->actingAs($this->owner)->get(route('reports.index'))->assertOk()->assertSee('إقرار ضريبة القيمة المضافة');
        foreach (ReportController::REPORTS as $class) {
            $this->get(route('reports.show', $class::key()))->assertOk()->assertSee($class::title());
            $csv = $this->get(route('reports.export', [$class::key(), 'csv']))->assertOk();
            $this->assertStringStartsWith("\xEF\xBB\xBF", $csv->streamedContent(), $class);
        }
        $this->get(route('reports.export', ['sales-summary', 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('reports.show', 'nope'))->assertNotFound();
    }

    /** فاتورتين ومرتجع جزئي عشان التقارير يكون فيها بيانات */
    private function makeSales(): void
    {
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->first();
        $products = \App\Models\Product::where('type', 'stock')->take(2)->get();
        \Illuminate\Support\Facades\DB::table('stock_levels')->where('location_id', $register->location_id)->update(['quantity' => 50]);
        foreach ([[3, 1], [1, 2]] as [$q1, $q2]) {
            $this->actingAs($cashier)->postJson(route('pos.store'), [
                'cash_register_id' => $register->id,
                'items' => [['product_id' => $products[0]->id, 'quantity' => $q1], ['product_id' => $products[1]->id, 'quantity' => $q2]],
                'payments' => [['method' => 'cash', 'amount' => 5000]],
            ])->assertSuccessful();
        }
        $invoice = Invoice::where('kind', 'sale')->latest('id')->first();
        $this->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $register->id, 'items' => [['invoice_item_id' => $invoice->items()->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'],
        ])->assertRedirect();
    }

    public function test_sales_reports_agree_with_each_other(): void
    {
        $this->makeSales();
        $this->actingAs($this->owner);
        $q = ['from' => '2020-01-01', 'to' => now()->toDateString()];
        $net = (float) Invoice::where('status', 'issued')->get()->sum(fn ($i) => $i->kind === 'sale' ? $i->total : -$i->total);
        $summary = $this->get(route('reports.show', ['sales-summary'] + $q + ['group_by' => 'month']))->viewData('totals');
        $branch = $this->get(route('reports.show', ['sales-by-branch'] + $q))->viewData('totals');
        $product = $this->get(route('reports.show', ['sales-by-product'] + $q))->viewData('totals');
        $this->assertEqualsWithDelta($net, $summary['net'], 0.01);
        $this->assertEqualsWithDelta($net, $branch['net'], 0.01);
        $this->assertEqualsWithDelta($summary['profit'], $branch['profit'], 0.05);
        $this->assertEqualsWithDelta($summary['net_ex'], $product['net_ex'], 0.05);
        $vat = $this->get(route('reports.show', ['vat-return'] + $q))->viewData('rows')->keyBy('no');
        $this->assertEqualsWithDelta($summary['vat'], $vat['6']['vat'], 0.05);
        $this->assertGreaterThan(0, $summary['returns']);
        $this->assertSame(1, $this->get(route('reports.show', ['sales-returns'] + $q))->viewData('rows')->count());
        $pay = $this->get(route('reports.show', ['sales-by-payment'] + $q))->viewData('totals');
        $this->assertEqualsWithDelta($net, $pay['net'], 0.01);
    }

    public function test_department_profit_uses_register_department_and_manual_expenses(): void
    {
        $register = CashRegister::whereNotNull('department_id')->first() ?? tap(CashRegister::first())->update(['department_id' => Department::first()->id]);
        $dept = $register->fresh()->department_id;
        $this->actingAs($this->owner)->post(route('cash.store'), [
            'cash_register_id' => $register->id, 'direction' => 'in', 'method' => 'cash', 'category' => 'expense',
            'expense_type' => 'rent', 'amount' => 1000, 'description' => 'إيجار',
        ])->assertSessionHasNoErrors();
        $m = CashMovement::latest('id')->first();
        $this->assertSame('out', $m->direction, 'المصروف طالع دائماً');
        $this->assertSame($dept, $m->department_id);

        $this->post(route('cash.store'), ['cash_register_id' => $register->id, 'direction' => 'out', 'method' => 'cash', 'category' => 'expense', 'amount' => 5])
            ->assertSessionHasErrors('expense_type');

        $rows = $this->get(route('reports.show', 'department-profit'))->viewData('rows');
        $row = $rows->firstWhere('name', Department::find($dept)->name);
        $this->assertGreaterThanOrEqual(1000, $row['expenses']);
    }

    public function test_reports_need_permission(): void
    {
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->get(route('reports.index'))->assertForbidden();
    }
}
