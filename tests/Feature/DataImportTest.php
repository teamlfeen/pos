<?php

namespace Tests\Feature;

use App\Models\DataImport;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Support\Spreadsheet;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DataImportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function csv(array $rows): UploadedFile
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");
        foreach ($rows as $r) {
            fputcsv($h, $r);
        }
        rewind($h);

        return UploadedFile::fake()->createWithContent('data.csv', stream_get_contents($h));
    }

    private function upload(string $type, UploadedFile $file): DataImport
    {
        $this->actingAs($this->owner)->post(route('imports.store'), ['type' => $type, 'file' => $file])->assertRedirect();

        return DataImport::latest('id')->firstOrFail();
    }

    public function test_products_preview_then_import_with_new_category_barcode_and_opening_stock(): void
    {
        $existing = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->first();
        $import = $this->upload('products', $this->csv([
            ['Product Name', 'SKU', 'Barcode', 'Category', 'Price', 'Cost', 'VAT', 'Qty', 'ملاحظة'],
            ['ماوس لاسلكي', 'MS-1', '6280000099991', 'ملحقات كمبيوتر', '٤٩٫٥', '30', '15', '12', 'x'],
            ['', 'MS-2', '', '', '10', '', '', '', ''],          // بدون اسم
            ['مكرر', 'MS-1', '', '', '5', '', '', '', ''],        // رمز مكرر في الملف
            [$existing->name, $existing->sku, '', '', '999', '', '', '', ''], // موجود
        ]));
        $this->assertSame([0 => 'name', 1 => 'sku', 2 => 'barcode', 3 => 'category', 4 => 'price', 5 => 'cost', 6 => 'tax', 7 => 'quantity'], $import->mapping());
        $this->assertNotNull($import->options['location_id']);

        $this->get(route('imports.show', $import))->assertOk()->assertSee('اسم الصنف مطلوب')->assertSee('مكرر في الملف')->assertSee('موجود مسبقًا');
        $this->assertSame(0, Product::where('sku', 'MS-1')->count()); // المعاينة ما تحفظ

        $this->post(route('imports.run', $import))->assertRedirect();
        $import->refresh();
        $this->assertSame(['completed', 1, 0, 3], [$import->status, $import->created_count, $import->updated_count, $import->skipped_count]);
        $p = Product::with('category', 'barcodes')->where('sku', 'MS-1')->firstOrFail();
        $this->assertSame([49.5, 30.0, 'ملحقات كمبيوتر', '6280000099991'], [(float) $p->price, (float) $p->cost, $p->category->name, $p->barcodes->first()->barcode]);
        $this->assertEquals(12, DB::table('stock_levels')->where(['product_id' => $p->id, 'location_id' => $import->options['location_id']])->value('quantity'));
        $this->assertDatabaseHas('stock_movements', ['product_id' => $p->id, 'reason' => 'manual_fill', 'source_type' => 'data_import', 'source_id' => $import->id]);
        $this->assertNotEquals(999, (float) $existing->fresh()->price);

        // التشغيل مرة ثانية مرفوض
        $this->post(route('imports.run', $import))->assertStatus(422);
    }

    public function test_upsert_updates_only_filled_cells_and_matches_by_barcode(): void
    {
        $p = Product::with('barcodes')->where('establishment_id', $this->owner->establishment_id)->whereHas('barcodes')->where('type', 'stock')->first();
        $cost = (float) $p->cost;
        $import = $this->upload('products', $this->csv([['الباركود', 'السعر', 'التكلفة'], [$p->barcodes->first()->barcode, '77.25', '']]));
        $this->put(route('imports.update', $import), ['mode' => 'upsert', 'mapping' => [0 => 'barcode', 1 => 'price', 2 => 'cost'], 'location_id' => $import->options['location_id']])->assertRedirect();
        $this->post(route('imports.run', $import));
        $this->assertSame(1, $import->fresh()->updated_count);
        $this->assertSame([77.25, $cost], [(float) $p->fresh()->price, (float) $p->fresh()->cost]);
    }

    public function test_customers_import_normalizes_phone_and_posts_opening_balance(): void
    {
        $import = $this->upload('customers', $this->csv([
            ['اسم العميل', 'رقم الجوال', 'النوع', 'الرقم الضريبي', 'المدينة', 'الرصيد الافتتاحي', 'تاريخ الميلاد'],
            ['سالم العتيبي', '+966 55 111 2233', 'فرد', '', 'الرياض', '150', '14/05/1990'],
            ['مؤسسة الأفق', '0559998877', 'شركة', '123', '', '', ''],
            ['بدون اسم؟', '12345', '', '', '', '', ''],
        ]));
        $this->post(route('imports.run', $import));
        $import->refresh();
        // الرقم الضريبي الخاطئ يرفض الصف، والجوال الخاطئ تنبيه فقط (يُضاف بلا جوال)
        $this->assertSame([2, 1], [$import->created_count, $import->skipped_count]);
        $this->assertNull(Party::where('name', 'بدون اسم؟')->firstOrFail()->phone);
        $c = Party::where('phone', '0551112233')->firstOrFail();
        $this->assertSame(['individual', true, false, 150.0, 150.0, '1990-05-14'], [$c->kind, (bool) $c->is_customer, (bool) $c->is_supplier, (float) $c->opening_balance, (float) $c->balance, $c->birth_date?->toDateString()]);
        $this->assertSame('الرياض', $c->addresses()->first()?->city);

        // نفس العميل مرة ثانية = تجاهل في وضع الإضافة
        $again = $this->upload('customers', $this->csv([['الاسم', 'الجوال'], ['سالم', '0551112233']]));
        $this->get(route('imports.show', $again))->assertSee('موجود مسبقًا');
    }

    public function test_suppliers_from_xlsx_template_and_existing_customer_becomes_supplier(): void
    {
        $customer = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->where('is_supplier', false)->whereNotNull('phone')->first();
        $bin = Spreadsheet::xlsx(['اسم المورد', 'الجوال', 'الرقم الضريبي', 'الرصيد الافتتاحي', 'مدة السداد'], [
            ['مصنع الخليج', '0501112222', '310000000000003', '2500', '45'],
            [$customer->name, $customer->phone, '', '', ''],
        ]);
        $import = $this->upload('suppliers', UploadedFile::fake()->createWithContent('suppliers.xlsx', $bin));
        $this->assertSame(2, $import->total_rows);
        $this->put(route('imports.update', $import), ['mode' => 'upsert', 'mapping' => $import->mapping()]);
        $this->post(route('imports.run', $import));
        $s = Party::where('vat_number', '310000000000003')->firstOrFail();
        $this->assertSame(['company', true, -2500.0, 45], [$s->kind, (bool) $s->is_supplier, (float) $s->balance, (int) $s->payment_terms_days]);
        $this->assertTrue((bool) $customer->fresh()->is_supplier);
        $this->assertTrue((bool) $customer->fresh()->is_customer);
    }

    public function test_permissions_and_errors_file(): void
    {
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('imports.template', ['products', 'csv']))->assertNotFound();
        $this->actingAs($cashier)->post(route('imports.store'), ['type' => 'products', 'file' => $this->csv([['name'], ['x']])])->assertSessionHasErrors('type');

        $import = $this->upload('products', $this->csv([['name', 'price'], ['صنف', 'abc']]));
        $this->assertStringContainsString('ليس رقمًا صحيحًا', $this->get(route('imports.errors', $import))->assertOk()->streamedContent());
        $this->get(route('imports.template', ['customers', 'xlsx']))->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }
}
