<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** نافذة الصنف (TAS-2887): النوع أولًا، وظروف التخزين في البطاقة والتجهيز والمتجر والفلاتر والجرد، والمواصفات جدولًا بالعربية والإنجليزية */
class ProductDialogTypeStorageSpecsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->owner->establishment->update(['addons' => null]); // كل الإضافات
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
    }

    private function save(array $more, ?Product $product = null)
    {
        $product ??= $this->product;
        $base = collect($product->fresh()->formValues())->only(['name', 'sku', 'unit', 'type', 'price'])->all();

        return $this->actingAs($this->owner)->put(route('products.update', $product), array_merge($base, $more));
    }

    public function test_dialog_starts_with_type_cards_storage_cards_and_a_specs_table(): void
    {
        $html = $this->actingAs($this->owner)->get(route('products'))->assertOk()->getContent();
        $this->assertStringContainsString('data-type-cards', $html);
        $this->assertLessThan(strpos($html, 'name="name" class="input"'), strpos($html, 'data-type-cards'));
        foreach (array_keys(Product::TYPES) as $t) {
            $this->assertStringContainsString('type="radio" name="type" value="'.$t.'"', $html);
        }
        foreach (array_keys(Product::STORAGE) as $s) {
            $this->assertStringContainsString('type="radio" name="storage" value="'.$s.'"', $html);
        }
        $this->assertStringContainsString('data-specs-box', $html);
        $this->assertStringContainsString('data-spec-tpl', $html);
        $this->assertStringNotContainsString('id="p-specs"', $html);
    }

    public function test_storage_is_saved_for_stock_items_only_and_kept_by_quick_saves(): void
    {
        $this->save(['storage' => 'chilled', 'storage_public' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $p = $this->product->fresh();
        $this->assertSame('chilled', $p->storage);
        $this->assertTrue($p->storage_public);
        $this->assertSame('مبرد', $p->storageLabel());
        $this->assertSame('chilled', $p->formValues()['storage']);

        // حفظ بلا الحقل (الإضافة السريعة أو API قديم) يبقيه كما هو
        $this->save([])->assertRedirect();
        $this->assertSame('chilled', $this->product->fresh()->storage);

        // «عادي» = بلا قيمة
        $this->save(['storage' => 'ambient'])->assertRedirect();
        $this->assertNull($this->product->fresh()->storage);
        $this->assertNull($this->product->fresh()->storageLabel());

        // الخدمة لا تخزين لها
        $this->save(['storage' => 'frozen', 'type' => 'service'])->assertRedirect();
        $this->assertNull($this->product->fresh()->storage);

        $this->save(['storage' => 'warm'])->assertSessionHasErrors('storage');
    }

    public function test_storage_shows_in_list_peek_and_filters_products(): void
    {
        $this->product->update(['storage' => 'frozen']);
        $other = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->whereNull('parent_id')->where('has_variants', false)->whereKeyNot($this->product->id)->firstOrFail();

        $this->actingAs($this->owner);
        $this->get(route('products'))->assertOk()->assertSee('data-storage-badge', false)->assertSee('مجمّد');
        $this->get(route('products', ['storage' => 'frozen']))->assertOk()->assertSee($this->product->sku)->assertDontSee('#'.$other->sku);
        $this->get(route('products', ['storage' => 'ambient']))->assertOk()->assertSee('#'.$other->sku)->assertDontSee('#'.$this->product->sku);
        $this->withHeader('X-Peek', '1')->get(route('products.show', $this->product))->assertOk()->assertSee('مجمّد');
    }

    public function test_specs_table_rows_keep_order_and_english_and_old_text_still_works(): void
    {
        $this->save(['store_form' => 1, 'specs' => [
            ['label' => 'بلد الصنع', 'value' => 'فرنسا', 'label_en' => 'Country of origin', 'value_en' => 'France'],
            ['label' => 'الحجم', 'value' => ''],
            ['label' => ' الحجم ', 'value' => ' 100 مل ', 'label_en' => '', 'value_en' => ''],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $specs = $this->product->fresh()->specs;
        $this->assertSame([
            ['label' => 'بلد الصنع', 'value' => 'فرنسا', 'label_en' => 'Country of origin', 'value_en' => 'France'],
            ['label' => 'الحجم', 'value' => '100 مل'],
        ], $specs);
        $this->assertSame($specs, $this->product->fresh()->formValues()['spec_rows']);

        app()->setLocale('en');
        $this->assertSame(['Country of origin' => 'France', 'الحجم' => '100 مل'], Product::localizedSpecs($specs));
        app()->setLocale('ar');
        $this->assertSame(['بلد الصنع' => 'فرنسا', 'الحجم' => '100 مل'], Product::localizedSpecs($specs));

        // حذف كل الصفوف يمسح المواصفات
        $this->save(['store_form' => 1])->assertRedirect();
        $this->assertNull($this->product->fresh()->specs);

        // النص القديم ما زال مقبولًا
        $this->save(['store_form' => 1, 'specs' => "الوزن: 1 كجم"])->assertRedirect();
        $this->assertSame([['label' => 'الوزن', 'value' => '1 كجم']], $this->product->fresh()->specs);

        $this->save(['store_form' => 1, 'specs' => [['label' => 'س', 'value' => str_repeat('x', 201)]]])->assertSessionHasErrors('specs.0.value');
    }

    public function test_store_page_shows_english_specs_and_public_storage(): void
    {
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'spec-shop', 'name' => 'متجر المواصفات', 'is_active' => true, 'pickup' => true]);
        $product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $store->location_id)->pluck('product_id'))->firstOrFail();
        $product->update(['specs' => [['label' => 'الخامة', 'value' => 'قطن', 'label_en' => 'Material', 'value_en' => 'Cotton']], 'storage' => 'chilled', 'storage_public' => false]);

        $url = route('store.product', [$store->slug, $product->public_id]);
        $this->get($url)->assertOk()->assertSee('الخامة')->assertSee('قطن')->assertDontSee('من 2 إلى 8');

        $product->update(['storage_public' => true]);
        $this->get($url)->assertOk()->assertSee('مبرد — من 2 إلى 8 °م');
    }

    public function test_stock_count_by_storage_condition(): void
    {
        $location = CashRegister::whereHas('openSession')->first()->location;
        $this->product->update(['storage' => 'chilled']);
        $this->actingAs($this->owner);

        $this->post(route('stock-counts.store'), ['location_id' => $location->id, 'scope' => 'storage', 'storage' => 'frozen'])->assertSessionHasErrors('storage');
        $this->post(route('stock-counts.store'), ['location_id' => $location->id, 'scope' => 'storage'])->assertSessionHasErrors('storage');

        $this->post(route('stock-counts.store'), ['location_id' => $location->id, 'scope' => 'storage', 'storage' => 'chilled'])->assertRedirect()->assertSessionHasNoErrors();
        $count = StockCount::latest('id')->first();
        $this->assertSame('storage', $count->scope);
        $this->assertSame([$this->product->id], $count->items()->pluck('product_id')->all());
        $this->assertSame('التخزين: مبرد', $count->scopeLabel());
        $this->get(route('stock-counts.show', $count))->assertOk()->assertSee('التخزين: مبرد');

        // جرد آخر للظروف نفسها مرفوض، ولظروف أخرى مسموح
        $this->post(route('stock-counts.store'), ['location_id' => $location->id, 'scope' => 'storage', 'storage' => 'chilled'])->assertSessionHasErrors('location_id');
        $this->post(route('stock-counts.store'), ['location_id' => $location->id, 'scope' => 'storage', 'storage' => 'ambient'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotContains($this->product->id, StockCount::latest('id')->first()->items()->pluck('product_id')->all());
    }

    public function test_variants_inherit_storage_from_their_parent(): void
    {
        $parent = Product::withTemplates()->where('establishment_id', $this->owner->establishment_id)->where('has_variants', true)->first();
        if (! $parent) {
            $this->markTestSkipped('لا صنف بمتغيرات في البيانات');
        }
        $parent->update(['storage' => 'fragile']);
        app(\App\Services\VariantService::class)->syncFromParent($parent->fresh());
        $this->assertSame(['fragile'], Product::where('parent_id', $parent->id)->pluck('storage')->unique()->values()->all());
    }
}
