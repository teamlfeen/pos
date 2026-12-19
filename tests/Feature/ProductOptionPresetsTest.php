<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Support\OptionPresets;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-2872: قوالب الخيارات حسب النشاط، وترتيب المقاسات القياسي، ودليل المقاسات، وصف لكل خيار في صفحة المنتج */
class ProductOptionPresetsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $parent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'sizes', 'name' => 'متجر المقاسات', 'is_active' => true]);
        $this->parent = Product::create(['establishment_id' => $this->owner->establishment_id, 'sku' => 'TEE', 'name' => 'قميص قطن', 'price' => 50, 'tax_rate_id' => null, 'vat_rate' => 0, 'type' => 'stock', 'is_active' => true]);
    }

    private function variant(string $color, string $size): Product
    {
        return Product::where('parent_id', $this->parent->id)->get()->first(fn ($v) => $v->variant_values === ['اللون' => $color, 'المقاس' => $size]);
    }

    private function stock(Product $p, float $qty): void
    {
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $p->id], ['quantity' => $qty, 'reorder_level' => 0]);
    }

    public function test_sizes_sort_in_their_standard_order(): void
    {
        $this->assertSame(['XS', 'S', 'M', 'L', 'XL', '2XL', '3XL'], OptionPresets::sortValues(['L', 'S', '3XL', 'M', 'XS', '2XL', 'XL']));
        $this->assertSame(['38', '40', '42.5', '44'], OptionPresets::sortValues(['44', '40', '38', '42.5']));
        $this->assertSame(['64GB', '256GB', '512GB', '1TB'], OptionPresets::sortValues(['1TB', '256GB', '64GB', '512GB']));
        $this->assertSame(['250 غ', '500 غ', '1 كغ', '2 كغ'], OptionPresets::sortValues(['1 كغ', '500 غ', '2 كغ', '250 غ']));
        $this->assertSame(['3–6 أشهر', '6–12 شهرًا', '1–2 سنة', '4–5 سنوات'], OptionPresets::sortValues(['4–5 سنوات', '1–2 سنة', '3–6 أشهر', '6–12 شهرًا']));
        $this->assertSame(['٣٨', '٤٠'], OptionPresets::sortValues(['٤٠', '٣٨']));
        // قيم غير معروفة (الألوان) تبقى بترتيب التاجر
        $this->assertSame(['كحلي', 'أبيض', 'أسود'], OptionPresets::sortValues(['كحلي', 'أبيض', 'أسود']));
        $this->assertSame(['M', 'حسب الطلب', 'S'], OptionPresets::sortValues(['M', 'حسب الطلب', 'S']));
    }

    public function test_presets_follow_the_activity_and_a_preset_adds_its_size_guide(): void
    {
        $est = $this->owner->establishment;
        $est->activities()->update(['is_active' => false]);
        $est->activities()->create(['name' => 'ملابس', 'kind' => 'clothing', 'mode' => 'retail', 'is_active' => true, 'is_primary' => true]);
        $presets = collect(OptionPresets::forEstablishment($est->fresh()->load('activities')));
        $this->assertTrue($presets->firstWhere('key', 'clothing')['suggested']);
        $this->assertTrue($presets->firstWhere('key', 'shoes')['suggested']);
        $this->assertNull($presets->firstWhere('key', 'electronics')); // قوالب الأنشطة الأخرى لا تظهر (TAS-3429)
        $this->assertSame('clothing', $presets->first()['suggested'] ? $presets->firstWhere('suggested', true)['key'] : null);

        $this->actingAs($this->owner)->get(route('products.variants', $this->parent))->assertOk()
            ->assertSee('قوالب جاهزة')->assertSee('data-preset="clothing"', false)->assertSee('ملابس (XS–3XL)')
            ->assertSee('id="addOpt"', false)->assertDontSee('onclick="addOpt()"', false); // داخل النموذج يُقرأ addOpt على أنه الزر لا الدالة

        // التاجر يكتب المقاسات بلا ترتيب، فتُحفظ وتتولد بترتيبها القياسي، ويضاف جدول القالب
        $this->actingAs($this->owner)->put(route('products.variants.options', $this->parent), ['guide_preset' => 'clothing', 'options' => [
            ['name' => 'اللون', 'values' => 'أسود، أبيض'], ['name' => 'المقاس', 'values' => 'XL، S، M'],
        ]])->assertRedirect();
        $p = $this->parent->fresh();
        $this->assertSame(['S', 'M', 'XL'], $p->variant_options[1]['values']);
        $this->assertSame(['أسود / S', 'أسود / M', 'أسود / XL', 'أبيض / S'], Product::where('parent_id', $p->id)->orderBy('variant_sort')->take(4)->get()->map(fn ($v) => implode(' / ', $v->variant_values))->all());
        $this->assertEquals(OptionPresets::guide('tops'), $p->size_guide); // MySQL يرتب مفاتيح JSON

        // قالب آخر لا يستبدل دليلًا موجودًا
        $this->actingAs($this->owner)->put(route('products.variants.options', $this->parent), ['guide_preset' => 'shoes', 'options' => [
            ['name' => 'اللون', 'values' => 'أسود، أبيض'], ['name' => 'المقاس', 'values' => 'S، M، XL'],
        ]])->assertRedirect();
        $this->assertSame('الصدر', $this->parent->fresh()->size_guide['cols'][1]);
    }

    public function test_a_restaurant_sees_food_templates_and_no_size_guide(): void
    {
        // TAS-3429: مطعم أو مقهى لا يرى مقاسات الملابس ولا «دليل المقاسات»، بل الحجم والعدد والنكهة
        $est = $this->owner->establishment;
        $est->activities()->update(['is_active' => false]);
        $est->activities()->create(['name' => 'مقهى', 'kind' => 'cafe', 'mode' => 'restaurant', 'is_active' => true, 'is_primary' => true]);
        $keys = collect(OptionPresets::forEstablishment($est->fresh()->load('activities')))->pluck('key')->all();
        $this->assertSame(['portion', 'pieces', 'drinks', 'flavor'], $keys);
        $this->assertFalse(\App\Support\ProductSections::for($est->fresh())['sizes']);
        $this->actingAs($this->owner)->put(route('products.variants.options', $this->parent), ['options' => [['name' => 'العدد', 'values' => '6 حبات، 12 حبة']]])->assertRedirect();
        $this->actingAs($this->owner)->get(route('products.variants', $this->parent))->assertOk()
            ->assertSee('data-preset="pieces"', false)->assertDontSee('data-preset="clothing"', false)->assertDontSee('قوالب أنشطة أخرى')
            ->assertDontSee('data-tab="guide"', false)->assertDontSee('حفظ الدليل')
            ->assertSee('مثل: الحجم — صغير، وسط، كبير')->assertDontSee('المقاس — 40');

        // ومتجر ملابس يرى الدليل
        $est->activities()->update(['is_active' => false]);
        $est->activities()->create(['name' => 'ملابس', 'kind' => 'clothing', 'mode' => 'retail', 'is_active' => true, 'is_primary' => false]);
        $this->actingAs($this->owner)->get(route('products.variants', $this->parent))->assertOk()->assertSee('data-tab="guide"', false)->assertSee('حفظ الدليل');
    }

    public function test_merchant_edits_the_size_guide_and_only_stock_users_can(): void
    {
        $this->actingAs($this->owner)->put(route('products.variants.options', $this->parent), ['options' => [['name' => 'المقاس', 'values' => 'S، M']]])->assertRedirect();
        $guide = ['cols' => ['المقاس', 'الصدر', ' ملاحظة '], 'measure' => [1, 0, 9], 'rows' => [['S', '90', 'ضيق'], ['', '', ''], ['M', '96']], 'note' => 'قِس الصدر'];
        $this->actingAs($this->owner)->put(route('products.variants.size-guide', $this->parent), ['guide' => json_encode($guide)])->assertRedirect();
        $this->assertEquals(['cols' => ['المقاس', 'الصدر', 'ملاحظة'], 'measure' => [1], 'rows' => [['S', '90', 'ضيق'], ['M', '96', '']], 'note' => 'قِس الصدر'], $this->parent->fresh()->size_guide);

        $this->actingAs($this->owner)->get(route('products.variants', $this->parent))->assertOk()->assertSee('data-tab="guide"', false)->assertSee('حفظ الدليل');

        $this->actingAs($this->owner)->put(route('products.variants.size-guide', $this->parent), ['guide' => ''])->assertRedirect();
        $this->assertNull($this->parent->fresh()->size_guide);

        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other)->put(route('products.variants.size-guide', $this->parent), ['guide' => json_encode($guide)])->assertNotFound();
        }
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->get()->first(fn ($u) => ! $u->can('stock'));
        if ($cashier) {
            $this->actingAs($cashier)->put(route('products.variants.size-guide', $this->parent), ['guide' => json_encode($guide)])->assertForbidden();
        }
    }

    public function test_product_page_has_a_row_per_option_with_sold_out_values_struck_and_last_piece(): void
    {
        $this->actingAs($this->owner)->put(route('products.variants.options', $this->parent), ['guide_preset' => 'clothing', 'options' => [
            ['name' => 'اللون', 'values' => 'أسود، أبيض'], ['name' => 'المقاس', 'values' => 'L، S، M'],
        ]])->assertRedirect();
        $this->stock($this->variant('أسود', 'S'), 1);
        $this->stock($this->variant('أسود', 'M'), 4);
        $this->stock($this->variant('أبيض', 'M'), 3);
        $this->stock($this->variant('أبيض', 'S'), 2);

        $page = $this->get(route('store.product', [$this->store->slug, $this->parent->public_id]))->assertOk();
        $rows = $page->viewData('optRows');
        $this->assertSame(['اللون', 'المقاس'], $rows->pluck('name')->all());
        $this->assertSame(['S', 'M', 'L'], $rows[1]['values']);
        $page->assertSeeInOrder(['data-opt-val="S"', 'data-opt-val="M"', 'data-opt-val="L"'], false)
            ->assertSee('data-open-guide', false)->assertSee('id="sizeGuide"', false)->assertSee('data-cm="87–92"', false)
            ->assertSee('آخر قطعة — اطلبها قبل نفادها');
        // المتغيرات بترتيب القالب (لا بالاسم) وفيها قيمها ليختار VariantPicker التركيبة
        $this->assertSame([['أسود', 'S'], ['أسود', 'M'], ['أسود', 'L']], $page->viewData('variants')->take(3)->map(fn ($v) => array_values($v['vals']))->all());
        $this->assertSame(0.0, (float) $page->viewData('variants')->firstWhere('id', $this->variant('أسود', 'L')->id)['stock']);

        // العرض السريع يأخذ الصفوف نفسها، ولا دليل فيه
        $quick = $this->getJson(route('store.quick', [$this->store->slug, $this->parent->public_id]))->assertOk();
        $this->assertStringContainsString('data-opt-picker', $quick->json('picker'));
        $this->assertStringNotContainsString('data-open-guide', $quick->json('picker'));
        $this->assertSame(['اللون' => 'أسود', 'المقاس' => 'S'], $quick->json('variants.0.vals'));
    }

    public function test_filters_list_sizes_in_order(): void
    {
        $this->actingAs($this->owner)->put(route('products.variants.options', $this->parent), ['options' => [['name' => 'المقاس', 'values' => 'XL، S، M، L']]])->assertRedirect();
        foreach (Product::where('parent_id', $this->parent->id)->get() as $v) {
            $this->stock($v, 5);
        }
        $facets = $this->get('/s/sizes/products?q='.urlencode('قميص'))->assertOk()->viewData('facets');
        $this->assertSame(['S', 'M', 'L', 'XL'], array_keys($facets['options']['المقاس']));
    }
}
