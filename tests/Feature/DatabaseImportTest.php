<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Support\DatabaseCopier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseImportTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->file = tempnam(sys_get_temp_dir(), 'sabeel').'.sqlite';
        touch($this->file);
        DatabaseCopier::sqlite($this->file);
        Artisan::call('migrate', ['--database' => 'copy_source', '--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('copy_source');
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_copies_every_table_in_foreign_key_order_and_imports_back(): void
    {
        $copier = new DatabaseCopier(DB::connection(), DB::connection('copy_source'));
        $tables = $copier->tables();
        $this->assertLessThan(array_search('invoice_items', $tables), array_search('invoices', $tables));
        $this->assertLessThan(array_search('branches', $tables), array_search('establishments', $tables));
        $this->assertNotContains('migrations', $tables);

        $counts = $copier->copy(chunk: 100);
        $this->assertSame([], array_filter($counts, fn ($c) => $c[0] !== $c[1]));
        $this->assertGreaterThan(0, $counts['products'][1]);

        // تعديل في الملف ثم استيراده إلى القاعدة الحالية
        $product = Product::firstOrFail();
        DB::connection('copy_source')->table('products')->where('id', $product->id)->update(['name' => 'صنف من الملف']);
        $products = Product::withTemplates()->count();

        $this->artisan('db:import-sqlite', ['path' => $this->file, '--force' => true])->assertSuccessful();
        $this->assertSame('صنف من الملف', $product->fresh()->name);
        $this->assertSame($products, Product::withTemplates()->count());
    }

    public function test_refuses_a_file_with_migrations_the_target_lacks(): void
    {
        DB::connection('copy_source')->table('migrations')->insert(['migration' => '2099_01_01_000000_future', 'batch' => 9]);

        $this->expectExceptionMessage('ترحيلات المصدر غير موجودة في الهدف');
        (new DatabaseCopier(DB::connection('copy_source'), DB::connection()))->copy();
    }
}
