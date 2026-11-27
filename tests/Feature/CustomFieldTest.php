<?php

namespace Tests\Feature;

use App\Models\CustomField;
use App\Models\DataImport;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CustomFieldTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        // البداية بدون حقول السيدر التجريبية
        CustomField::query()->delete();
        Product::withTemplates()->update(['custom_fields' => null]);
        Party::query()->update(['custom_fields' => null]);
    }

    private function field(array $data): CustomField
    {
        $this->actingAs($this->owner)->post(route('custom-fields.store'), $data + ['is_active' => 1])->assertSessionHasNoErrors();

        return CustomField::latest('id')->first();
    }

    public function test_owner_defines_fields_and_product_form_validates_and_saves_values(): void
    {
        $origin = $this->field(['entity' => 'product', 'label' => 'بلد المنشأ', 'type' => 'select', 'options_text' => "الصين\nألمانيا، اليابان", 'show_in_list' => 1, 'is_required' => 1]);
        $weight = $this->field(['entity' => 'product', 'label' => 'الوزن (جم)', 'type' => 'number']);
        $this->assertSame(['الصين', 'ألمانيا', 'اليابان'], $origin->options);

        $base = ['sku' => 'CF-1', 'name' => 'مكواة', 'type' => 'stock', 'unit' => 'حبة', 'price' => 90, 'is_active' => 1];
        $this->post(route('products.store'), $base + ['custom' => [$origin->id => 'فرنسا']])->assertSessionHasErrors("custom.{$origin->id}");
        $this->post(route('products.store'), $base + ['custom' => ['_' => '', $weight->id => '250']])->assertSessionHasErrors("custom.{$origin->id}");
        $this->post(route('products.store'), $base + ['custom' => [$origin->id => 'ألمانيا', $weight->id => '250.5']])->assertSessionHasNoErrors();
        $p = Product::where('sku', 'CF-1')->first();
        $this->assertSame([$origin->id => 'ألمانيا', $weight->id => 250.5], $p->custom_fields);
        $this->assertSame('ألمانيا', $p->formValues()["custom[{$origin->id}]"]);
        $this->get(route('products', ['q' => 'CF-1']))->assertSee('بلد المنشأ: ألمانيا');

        // الإضافة السريعة (بدون custom) ما تتعطل بالحقل المطلوب، والتعديل يمسح الفاضي
        $this->postJson(route('products.quick'), ['name' => 'سريع', 'price' => 5])->assertCreated();
        $this->put(route('products.update', $p), $base + ['custom' => [$origin->id => 'الصين', $weight->id => '']])->assertSessionHasNoErrors();
        $this->assertSame([$origin->id => 'الصين'], $p->fresh()->custom_fields);
    }

    public function test_customer_and_supplier_fields_are_separate_and_kept_when_party_is_both(): void
    {
        $member = $this->field(['entity' => 'customer', 'label' => 'رقم العضوية', 'type' => 'text', 'show_in_list' => 1]);
        $vip = $this->field(['entity' => 'customer', 'label' => 'عميل مميز', 'type' => 'checkbox']);
        $rep = $this->field(['entity' => 'supplier', 'label' => 'المندوب', 'type' => 'text']);

        $this->post(route('parties.store'), ['role' => 'customer', 'kind' => 'individual', 'name' => 'نورة', 'is_customer' => 1, 'is_supplier' => 1, 'custom' => [$member->id => 'M-77', $vip->id => '1']])->assertSessionHasNoErrors();
        $p = Party::where('name', 'نورة')->first();
        $this->assertSame([$member->id => 'M-77', $vip->id => true], $p->custom_fields);

        // التعديل من نافذة المورد يحفظ حقوله بس ويبقي حقول العميل
        $this->put(route('parties.update', $p), ['role' => 'supplier', 'kind' => 'individual', 'name' => 'نورة', 'is_customer' => 1, 'is_supplier' => 1, 'custom' => [$rep->id => 'خالد']])->assertSessionHasNoErrors();
        $this->assertSame([$member->id => 'M-77', $vip->id => true, $rep->id => 'خالد'], $p->fresh()->custom_fields);
        $this->get(route('parties.show', $p))->assertSee('رقم العضوية')->assertSee('M-77')->assertSee('المندوب');
        $this->get(route('customers', ['q' => 'نورة']))->assertSee('رقم العضوية: M-77');
    }

    public function test_type_locked_with_values_delete_clears_values_and_import_column(): void
    {
        $size = $this->field(['entity' => 'product', 'label' => 'المقاس', 'type' => 'select', 'options_text' => "S\nM\nL"]);
        $this->put(route('custom-fields.update', $size), ['label' => 'المقاس', 'type' => 'select', 'options_text' => "S\nM\nL\nXL", 'is_active' => 1])->assertSessionHasNoErrors();

        // الاستيراد: عمود باسم الحقل ينربط لوحده، والقيمة تتحقق من الخيارات
        $csv = "\xEF\xBB\xBFاسم الصنف,سعر البيع,المقاس\nقميص,50,xl\nبنطلون,80,XXL\n";
        $this->post(route('imports.store'), ['type' => 'products', 'file' => UploadedFile::fake()->createWithContent('p.csv', $csv)]);
        $import = DataImport::latest('id')->first();
        $this->assertSame('cf'.$size->id, $import->mapping()[2]);
        $this->post(route('imports.run', $import));
        $this->assertSame([1, 1], [$import->fresh()->created_count, $import->fresh()->skipped_count]);
        $shirt = Product::where('name', 'قميص')->first();
        $this->assertSame([$size->id => 'XL'], $shirt->custom_fields);

        $this->put(route('custom-fields.update', $size), ['label' => 'المقاس', 'type' => 'text', 'is_active' => 1])->assertSessionHasErrors('type');
        $this->delete(route('custom-fields.destroy', $size))->assertRedirect();
        $this->assertNull($shirt->fresh()->custom_fields);
        $this->assertSame(0, CustomField::count());

        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->actingAs($cashier)->get(route('custom-fields.index'))->assertForbidden();
    }

    public function test_lists_filter_by_select_and_checkbox_fields_with_counts_and_export(): void
    {
        $source = $this->field(['entity' => 'customer', 'label' => 'عرفنا من', 'type' => 'select', 'options_text' => "انستقرام\nصديق"]);
        $vip = $this->field(['entity' => 'customer', 'label' => 'عميل مميز', 'type' => 'checkbox']);
        $customers = Party::where('is_customer', true)->orderBy('id')->take(3)->get();
        $customers[0]->update(['custom_fields' => [$source->id => 'انستقرام', $vip->id => true]]);
        $customers[1]->update(['custom_fields' => [$source->id => 'انستقرام']]);
        $customers[2]->update(['custom_fields' => [$source->id => 'صديق']]);

        $this->actingAs($this->owner)->get(route('customers'))->assertOk()->assertSee('عرفنا من: انستقرام (2)')->assertSee('عرفنا من: صديق (1)')->assertSee('عميل مميز: نعم (1)');
        $ids = fn ($cf) => $this->get(route('customers', ['cf' => $cf]))->viewData('parties')->pluck('id')->sort()->values()->all();
        $this->assertSame([$customers[0]->id, $customers[1]->id], $ids([$source->id => 'انستقرام']));
        $this->assertSame([$customers[0]->id], $ids([$source->id => 'انستقرام', $vip->id => '1']));
        $this->assertSame([$customers[1]->id], $ids([$source->id => 'انستقرام', $vip->id => '0']));
        $this->assertNotContains($customers[2]->id, $ids([$source->id => '_none']));

        $csv = $this->get(route('customers', ['cf' => [$source->id => 'صديق'], 'export' => 'csv']))->streamedContent();
        $this->assertStringContainsString('عرفنا من', $csv);
        $this->assertCount(2, explode("\n", trim($csv))); // العنوان + صف «صديق» بس
        $this->assertStringContainsString($customers[2]->name, $csv);

        $origin = $this->field(['entity' => 'product', 'label' => 'بلد المنشأ', 'type' => 'select', 'options_text' => "الصين\nألمانيا"]);
        $p = Product::whereNull('parent_id')->first();
        $p->update(['custom_fields' => [$origin->id => 'ألمانيا']]);
        $this->get(route('products', ['cf' => [$origin->id => 'ألمانيا']]))->assertOk()->assertSee('بلد المنشأ: ألمانيا (1)')->assertViewHas('products', fn ($list) => $list->pluck('id')->all() === [$p->id]);
    }
}
