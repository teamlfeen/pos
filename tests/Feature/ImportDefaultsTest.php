<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DataImport;
use App\Models\Employee;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** القيم الافتراضية في الاستيراد: تملأ الخلايا الفارغة أو الحقل الغائب، وتمر بقواعد التحقق نفسها */
class ImportDefaultsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
    }

    private function upload(string $type, array $rows): DataImport
    {
        $h = fopen('php://temp', 'r+');
        foreach ($rows as $r) {
            fputcsv($h, $r);
        }
        rewind($h);
        $this->actingAs($this->owner)->post(route('imports.store'), ['type' => $type, 'file' => UploadedFile::fake()->createWithContent('d.csv', stream_get_contents($h))])->assertRedirect();

        return DataImport::latest('id')->firstOrFail();
    }

    public function test_product_defaults_fill_empty_cells_and_missing_columns(): void
    {
        $import = $this->upload('products', [['الاسم', 'السعر', 'التصنيف'], ['جبن أبيض', '18', ''], ['قهوة عربية', '45', 'مشروبات'], ['تغليف هدايا', '5', '']]);
        $this->get(route('imports.show', $import))->assertOk()->assertSee('قيم افتراضية')->assertSee('name="defaults[type]"', false)->assertDontSee('name="defaults[name]"', false);

        $this->put(route('imports.update', $import), ['mode' => 'create', 'mapping' => $import->mapping(), 'location_id' => $import->options['location_id'],
            'defaults' => ['type' => 'مخزني', 'category' => 'أغذية', 'is_weighed' => 'نعم', 'name' => 'تجاهل', 'unit' => '', 'is_active' => 'ربما']])->assertRedirect();
        $this->assertSame(['type' => 'مخزني', 'category' => 'أغذية', 'is_weighed' => 'نعم'], $import->fresh()->options['defaults']);

        $this->post(route('imports.run', $import))->assertRedirect();
        $this->assertSame(3, $import->fresh()->created_count);
        $estId = $this->owner->establishment_id;
        $cheese = Product::where('establishment_id', $estId)->where('name', 'جبن أبيض')->firstOrFail();
        $this->assertSame(['stock', true, 'أغذية'], [$cheese->type, (bool) $cheese->is_weighed, Category::find($cheese->category_id)?->name]);
        $this->assertSame('مشروبات', Category::find(Product::where('establishment_id', $estId)->where('name', 'قهوة عربية')->value('category_id'))?->name);
    }

    public function test_weight_column_imports_the_shipping_weight(): void
    {
        // عمود «الوزن» (TAS-3774): يُحفظ بالكيلوجرام، والقيمة خارج المدى تحذير ويُضاف الصنف بدونها
        $import = $this->upload('products', [['الاسم', 'السعر', 'الوزن'], ['ماسك الوجه', '149', '0.25'], ['عطر', '90', '-3']]);
        $this->put(route('imports.update', $import), ['mode' => 'create', 'mapping' => $import->mapping(), 'location_id' => $import->options['location_id']])->assertRedirect();
        $this->post(route('imports.run', $import))->assertRedirect();
        $this->assertSame(2, $import->fresh()->created_count);
        $estId = $this->owner->establishment_id;
        $this->assertSame(0.25, Product::where('establishment_id', $estId)->where('name', 'ماسك الوجه')->value('weight') + 0.0);
        $this->assertNull(Product::where('establishment_id', $estId)->where('name', 'عطر')->value('weight'));
    }

    public function test_default_can_satisfy_a_required_field_and_employee_choices(): void
    {
        $import = $this->upload('employees', [['الاسم', 'الجنسية'], ['أحمد علي', ''], ['Juan Cruz', 'PH']]);
        $this->put(route('imports.update', $import), ['mode' => 'create', 'mapping' => $import->mapping(), 'defaults' => ['nationality' => 'EG', 'employment_type' => 'part_time', 'basic_salary' => '3000']])->assertRedirect();
        $this->post(route('imports.run', $import))->assertRedirect();

        $ahmad = Employee::where('name', 'أحمد علي')->firstOrFail();
        $this->assertSame(['EG', 'part_time', 'iqama'], [$ahmad->nationality, $ahmad->employment_type, $ahmad->id_type]);
        $this->assertSame('PH', Employee::where('name', 'Juan Cruz')->value('nationality'));
        $this->assertEquals(3000, (float) Employee::where('name', 'Juan Cruz')->value('basic_salary'));

        // سعر البيع مطلوب للأصناف: القيمة الافتراضية تكفي بدل عمود في الملف
        $p = $this->upload('products', [['الاسم'], ['منتج بلا سعر']]);
        $this->assertNotEmpty(app(\App\Services\DataImporter::class)->missingRequired($p));
        $this->put(route('imports.update', $p), ['mode' => 'create', 'mapping' => $p->mapping(), 'location_id' => $p->options['location_id'], 'defaults' => ['price' => '10']])->assertRedirect();
        $this->assertSame([], app(\App\Services\DataImporter::class)->missingRequired($p->fresh()));
    }
}
