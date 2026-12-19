<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\User;
use App\Rules\ItemName;
use App\Zatca\XmlBuilder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** BUG-4259: اسم الصنف يحقق شرط الهيئة لوصف الصنف (BT-153): ثلاثة أحرف وفيه حرف */
class ZatcaItemNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_forms_reject_names_zatca_warns_about(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $this->actingAs($owner);

        foreach (['jj', '9005', '6977623106348', '  أ '] as $bad) {
            $this->postJson(route('products.quick'), ['name' => $bad, 'price' => 5])->assertJsonValidationErrors('name');
        }
        $this->postJson(route('products.quick'), ['name' => 'شاي', 'price' => 5])->assertCreated();
        $this->postJson(route('products.quick'), ['name' => '7UP', 'price' => 5])->assertCreated();

        $this->assertFalse(ItemName::ok('jj'));
        $this->assertFalse(ItemName::ok('12345'));
        $this->assertTrue(ItemName::ok('بن 1'));
    }

    public function test_xml_completes_old_short_names_without_touching_valid_ones(): void
    {
        $this->seed(DatabaseSeeder::class);
        $estId = User::where('email', 'admin@sabeel.test')->value('establishment_id');
        $cat = Category::where('establishment_id', $estId)->first();
        $cat->update(['name' => 'مشروبات']);

        $item = fn (string $name, ?string $en) => (new InvoiceItem)->forceFill(['name' => $name])
            ->setRelation('product', (new Product)->forceFill(['name' => $name, 'name_en' => $en])->setRelation('category', $cat));

        $this->assertSame('jj — Juice', XmlBuilder::itemName($item('jj', 'Juice')));
        $this->assertSame('9005 — مشروبات', XmlBuilder::itemName($item('9005', null)));
        $this->assertSame('9005 — مشروبات', XmlBuilder::itemName($item('9005', '9005')));
        $this->assertSame('قهوة عربية', XmlBuilder::itemName($item('قهوة عربية', 'jj')));
        $this->assertSame('x — صنف', XmlBuilder::itemName((new InvoiceItem)->forceFill(['name' => 'x'])));
    }
}
