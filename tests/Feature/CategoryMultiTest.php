<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\DataImport;
use App\Models\OnlineStore;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Loyalty;
use App\Services\TableRequests;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** TAS-3751: المنتج في أكثر من تصنيف، والأساسي يبقى category_id، ويظهر في كل تصنيفاته في كل القنوات */
class CategoryMultiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $est;

    private Category $hair;

    private Category $packs;

    private Category $gifts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->est = $this->owner->establishment_id;
        $this->hair = Category::create(['establishment_id' => $this->est, 'name' => 'عناية بالشعر']);
        $this->packs = Category::create(['establishment_id' => $this->est, 'name' => 'البكجات']);
        $this->gifts = Category::create(['establishment_id' => $this->est, 'name' => 'هدايا', 'parent_id' => $this->packs->id]);
    }

    /** صنف تصنيفه الأساسي «عناية بالشعر» وإضافيه «هدايا» (تحت «البكجات») */
    private function product(string $sku = 'MC-1'): Product
    {
        $p = Product::create(['establishment_id' => $this->est, 'sku' => $sku, 'name' => 'بكج زيت الشعر '.$sku, 'price' => 50, 'category_id' => $this->hair->id, 'type' => 'service', 'is_active' => true]);
        $p->extraCategories()->sync([$this->gifts->id]);

        return $p;
    }

    public function test_product_form_saves_extra_categories_without_the_primary_and_the_list_filters_by_any(): void
    {
        $this->actingAs($this->owner);
        $otherEst = \App\Models\Establishment::where('id', '!=', $this->est)->value('id');
        $this->post(route('products.store'), ['name' => 'زيت أرغان', 'sku' => 'ARG-1', 'type' => 'service', 'unit' => 'حبة', 'price' => 40, 'is_active' => 1,
            'category_id' => $this->hair->id, 'categories_form' => 1, 'extra_category_ids' => [$this->hair->id, $this->gifts->id]])->assertSessionHasNoErrors();
        $p = Product::where('sku', 'ARG-1')->firstOrFail();
        $this->assertSame($this->hair->id, $p->category_id);
        $this->assertSame([$this->gifts->id], $p->extraCategories()->pluck('categories.id')->all());
        $this->assertSame([$this->hair->id, $this->gifts->id], $p->allCategoryIds());
        $this->assertSame([$this->gifts->id], $p->formValues()['extra_category_ids']);

        // الفلتر بالتصنيف الإضافي أو أبيه يجد الصنف، والعمود يعرض «+1»
        $this->get(route('products', ['category' => $this->packs->id]))->assertOk()->assertSee('ARG-1')->assertSee('عناية بالشعر، هدايا');
        $this->get(route('products', ['category' => $this->hair->id]))->assertOk()->assertSee('ARG-1');

        // تعديل بلا قسم التصنيفات (مثل الإضافة السريعة) لا يمسحها، ومعه بلا اختيار يمسحها
        $base = ['name' => $p->name, 'sku' => $p->sku, 'type' => 'service', 'unit' => 'حبة', 'price' => 40, 'is_active' => 1, 'category_id' => $this->hair->id];
        $this->put(route('products.update', $p), $base)->assertSessionHasNoErrors();
        $this->assertSame(1, $p->extraCategories()->count());
        $this->put(route('products.update', $p), $base + ['categories_form' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, $p->extraCategories()->count());

        // تصنيف من منشأة أخرى يُرفض
        if ($otherEst) {
            $foreign = Category::create(['establishment_id' => $otherEst, 'name' => 'تصنيف غريب']);
            $this->put(route('products.update', $p), $base + ['categories_form' => 1, 'extra_category_ids' => [$foreign->id]])->assertSessionHasErrors('extra_category_ids.0');
        }
    }

    public function test_product_shows_in_every_category_in_the_store(): void
    {
        $p = $this->product('STORE-MC');
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['establishment_id' => $this->est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'multi-shop', 'name' => 'متجر التصنيفات', 'is_active' => true, 'pickup' => true]);
        $has = fn (Category $c) => collect($this->get(route('store.products', [$store->slug, 'c' => $c->public_id], false))->assertOk()->viewData('page')->items())
            ->contains(fn ($t) => in_array($p->id, $t['ids'], true));

        $this->assertTrue($has($this->hair));
        $this->assertTrue($has($this->gifts));
        $this->assertTrue($has($this->packs)); // أبو التصنيف الإضافي
        // مسار التنقل في صفحة المنتج من التصنيف الأساسي
        $this->get(route('store.product', [$store->slug, $p->public_id], false))->assertOk()->assertSeeInOrder(['عناية بالشعر', 'بكج زيت الشعر STORE-MC']);
    }

    public function test_pos_menu_and_api_list_the_product_under_each_category(): void
    {
        $p = $this->product('POS-MC');
        $this->actingAs($this->owner);
        $register = CashRegister::whereHas('openSession')->firstOrFail();

        // نقطة البيع: cat_ids لكل التصنيفات وأسلافها، ومسار لكل تصنيف لشرائح اللمس
        $row = collect($this->get(route('pos', ['register' => $register->id]))->assertOk()->viewData('products'))->firstWhere('id', $p->id);
        $this->assertSame($this->hair->id, $row['category_id']);
        $this->assertEqualsCanonicalizing([$this->hair->id, $this->gifts->id, $this->packs->id], $row['cat_ids']);
        $this->assertSame([[[$this->hair->id, 'عناية بالشعر']], [[$this->packs->id, 'البكجات'], [$this->gifts->id, 'هدايا']]], $row['cpaths']);

        // المنيو: الصنف تحت قسميه
        $menu = collect(app(TableRequests::class)->menu($register->branch->fresh()));
        $in = fn (Category $c) => collect($menu->firstWhere('id', $c->id)['items'] ?? [])->contains('id', $p->id);
        $this->assertTrue($in($this->hair));
        $this->assertTrue($in($this->gifts));

        // API v1: category_id للتوافق وcategory_ids لكل التصنيفات، والفلتر بالإضافي يجده
        Sanctum::actingAs($this->owner);
        $api = collect($this->getJson('/api/v1/products?register_id='.$register->id.'&category_id='.$this->packs->id)->assertOk()->json('data'))->firstWhere('id', $p->id);
        $this->assertNotNull($api);
        $this->assertSame($this->hair->id, $api['category_id']);
        $this->assertSame([$this->hair->id, $this->gifts->id], $api['category_ids']);
    }

    public function test_promotions_price_lists_and_loyalty_match_any_category(): void
    {
        $p = $this->product('PROMO-MC');
        $this->assertTrue((new Promotion(['scope' => 'categories', 'category_ids' => [$this->packs->id]]))->appliesTo($p));
        $this->assertTrue((new Promotion(['scope' => 'categories', 'category_ids' => [$this->hair->id]]))->appliesTo($p));
        $this->assertFalse((new Promotion(['scope' => 'categories', 'category_ids' => [Category::create(['establishment_id' => $this->est, 'name' => 'أخرى'])->id]]))->appliesTo($p));

        $list = PriceList::create(['establishment_id' => $this->est, 'name' => 'عرض الهدايا', 'code' => 'GIFT', 'is_active' => true]);
        $list->items()->create(['category_id' => $this->gifts->id, 'adjust_pct' => -20, 'min_quantity' => 1]);
        $this->assertEqualsWithDelta(40.0, $list->fresh('items')->priceFor($p, null, 1, 50.0)['price'], 0.001);

        $s = ['products' => [], 'categories' => [$this->gifts->id => 3], 'earn_rate' => 1];
        $this->assertSame(3.0, (float) Loyalty::rateFor($s, $p->id, $p->allCategoryIds()));
        $this->assertSame(1.0, (float) Loyalty::rateFor($s, $p->id, $this->hair->id));
    }

    public function test_export_and_import_carry_extra_categories(): void
    {
        $this->actingAs($this->owner);
        $h = fopen('php://temp', 'r+');
        foreach ([['الاسم', 'السعر', 'التصنيف', 'تصنيفات إضافية'], ['شامبو', '20', 'عناية بالشعر', 'هدايا | عروض الشتاء']] as $r) {
            fputcsv($h, $r);
        }
        rewind($h);
        $this->post(route('imports.store'), ['type' => 'products', 'file' => UploadedFile::fake()->createWithContent('d.csv', stream_get_contents($h))])->assertRedirect();
        $import = DataImport::latest('id')->firstOrFail();
        $this->put(route('imports.update', $import), ['mode' => 'create', 'mapping' => $import->mapping(), 'location_id' => $import->options['location_id'], 'defaults' => ['type' => 'مخزني']])->assertRedirect();
        $this->post(route('imports.run', $import))->assertRedirect();

        $p = Product::where('establishment_id', $this->est)->where('name', 'شامبو')->firstOrFail();
        $this->assertSame($this->hair->id, $p->category_id);
        $this->assertEqualsCanonicalizing(['هدايا', 'عروض الشتاء'], $p->extraCategories()->pluck('name')->all());

        $csv = $this->get(route('products', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('تصنيفات إضافية', $csv);
        $this->assertMatchesRegularExpression('/هدايا \| عروض الشتاء|عروض الشتاء \| هدايا/u', $csv);
    }
}
