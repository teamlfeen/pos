<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Services\DataImporter;
use App\Support\Spreadsheet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ExcelExportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
    }

    /** يقرا ملف xlsx الراجع بنفس قارئ الاستيراد */
    private function sheet(TestResponse $res): array
    {
        $res->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('.xlsx', (string) $res->headers->get('Content-Disposition'));
        $path = tempnam(sys_get_temp_dir(), 'exp');
        file_put_contents($path, $res->getContent());
        $data = Spreadsheet::read($path, 'x.xlsx');
        @unlink($path);

        return $data;
    }

    public function test_lists_export_xlsx_with_the_same_filters(): void
    {
        $est = $this->owner->establishment_id;
        DB::table('stock_levels')->update(['quantity' => 500]);
        $product = Product::where('type', 'stock')->whereDoesntHave('units')->first();
        foreach ([1, 2] as $qty) {
            $this->actingAs(User::where('email', 'cashier@lfeen.test')->first())->postJson(route('pos.store'), [
                'cash_register_id' => CashRegister::whereHas('openSession')->first()->id,
                'items' => [['product_id' => $product->id, 'quantity' => $qty]], 'payments' => [['method' => 'cash', 'amount' => 99999]],
            ])->assertCreated();
        }
        $this->actingAs($this->owner);

        $products = $this->sheet($this->get(route('products', ['export' => 'xlsx', 'q' => 'شاحن'])));
        $this->assertSame('رمز الصنف', $products['headers'][0]);
        $expected = Product::where('establishment_id', $est)->whereNull('parent_id')->where('name', 'like', '%شاحن%')->count();
        $this->assertGreaterThan(0, $expected);
        $this->assertCount($expected, $products['rows']);

        $invoices = $this->sheet($this->get(route('invoices.index', ['export' => 'xlsx', 'kind' => 'sale'])));
        $this->assertSame('الرقم', $invoices['headers'][0]);
        $this->assertCount(2, $invoices['rows']);
        $this->assertSame(Invoice::latest('id')->first()->number, $invoices['rows'][0][0]);
        $this->assertEqualsWithDelta((float) Invoice::latest('id')->first()->total, (float) $invoices['rows'][0][array_search('الإجمالي', $invoices['headers'], true)], 0.001); // عمود «المصدر» لمن يبيع بأكثر من قناة (TAS-3922)
        $this->assertSame(['بيع'], array_values(array_unique(array_column($invoices['rows'], 2))));

        $this->sheet($this->get(route('purchases.index', ['export' => 'xlsx', 'from' => '2000-01-01', 'to' => now()->toDateString()])));
        $customers = $this->sheet($this->get(route('customers', ['export' => 'xlsx'])));
        $this->assertContains('الجوال', $customers['headers']);
        $this->sheet($this->get(route('reports.export', ['sales-summary', 'xlsx'])));
        $this->sheet($this->get(route('accounting.trial-balance', ['export' => 'xlsx'])));

        // CSV القديم لسه شغال
        $this->get(route('customers', ['export' => 'csv']))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_product_export_maps_back_to_the_import_fields(): void
    {
        $this->actingAs($this->owner);
        $data = $this->sheet($this->get(route('products', ['export' => 'xlsx'])));
        $map = DataImporter::autoMap('products', $data['headers'], $this->owner->establishment_id);
        foreach (['sku', 'name', 'barcode', 'category', 'brand', 'price', 'wholesale_price', 'online_price', 'cost', 'tax', 'is_active', 'is_sellable', 'is_purchasable', 'description'] as $field) {
            $this->assertContains($field, $map, "العمود الخاص بـ {$field} ما اتربطش");
        }
    }
}
